<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Check stock" in the activity bubble: how many of a product there are, at each branch and (lots /
 * expiry on) in each batch, and, for those allowed, correcting it on the spot with a reason (damaged, expired,
 * lost or stolen, counted wrong, found). One product at a time: the planned count of many products stays the
 * Inventory count.
 *
 * Saved at once (the owner chose it so), the way an approved count saves its differences (StockCheckSaver):
 * fewer = a stock adjustment (the batch taken down when one is given), more = an opening-stock line at the last
 * cost (keeping the batch's lot and expiry). The reason, the note and who did it are written on it; shortages
 * show in Month-end > Stock written off.
 *
 * Draft: vid, location_id, batch (purchase_line_id, optional), counted (how many are really there), unit_id (the
 * unit they were counted in), reason (damaged|expired|lost|recount|found), note.
 */
class StockCheckAssistant
{
    public const REASONS = ['damaged', 'expired', 'lost', 'recount', 'found'];

    protected $util;

    public function __construct(Util $util = null)
    {
        $this->util = $util ?: new Util();
    }

    public static function available($user, $business_id)
    {
        try {
            return $user && $business_id && $user->can('product.view');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public static function canCorrect($user)
    {
        return $user->can('stock_adjustment.create') || $user->can('inventory_count.create');
    }

    protected function locations($user, $business_id)
    {
        $all = BusinessLocation::forDropdown($business_id)->toArray();
        $permitted = $user->permitted_locations($business_id);
        if ($permitted !== 'all') {
            $all = array_intersect_key($all, array_flip((array) $permitted));
        }

        return $all;
    }

    protected function lots()
    {
        return (bool) session('business.enable_lot_number') || (bool) session('business.enable_product_expiry');
    }

    public function setup($user, $business_id)
    {
        $locs = $this->locations($user, $business_id);

        return [
            'locations' => collect($locs)->map(fn ($n, $id) => ['id' => $id, 'name' => $n])->values()->all(),
            'lots' => $this->lots(),
            'can_correct' => self::canCorrect($user),
            'can_cost' => $user->can('view_purchase_price'),
            'reasons' => collect(self::REASONS)->map(fn ($r) => ['id' => $r, 'name' => __('pstk.r_' . $r), 'more' => $r === 'found' ? 1 : ($r === 'recount' ? 0 : -1)])->all(),
            'today' => now()->toDateString(),
            'currency' => session('currency.symbol') ?: 'FCFA',
        ];
    }

    /** Products with stock, by name or code. */
    public function products($user, $business_id, $q, $location_id)
    {
        return (new PurchaseAssistant($this->util))->products($user, $business_id, $q, $location_id);
    }

    /** The active batches of a product at a branch (as the count and the sell screen see them), expiring first. */
    protected function batches($business_id, $vid, $location_id)
    {
        $q = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $business_id)->whereRaw('COALESCE(pl.location_id, t.location_id) = ?', [$location_id])
            ->whereIn('t.type', ['purchase', 'purchase_transfer', 'opening_stock', 'production_purchase'])->where('t.status', 'received')
            ->where('pl.variation_id', $vid)
            ->whereRaw('(pl.quantity_sold + pl.quantity_adjusted + pl.quantity_returned) < pl.quantity');
        if (! session('business.enable_product_expiry')) {
            $q->whereNotNull('pl.lot_number');
        }

        return $q->orderByRaw('pl.exp_date IS NULL')->orderBy('pl.exp_date')->orderBy('pl.id')
            ->get(['pl.id', 'pl.lot_number', 'pl.exp_date', 'pl.purchase_price_inc_tax',
                DB::raw('(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned) as qty')])
            ->map(fn ($b) => [
                'id' => (int) $b->id, 'lot' => (string) $b->lot_number, 'exp' => $b->exp_date ? substr($b->exp_date, 0, 10) : null,
                'exp_f' => $b->exp_date ? $this->util->format_date(substr($b->exp_date, 0, 10)) : null,
                'expired' => $b->exp_date && substr($b->exp_date, 0, 10) < now()->toDateString(),
                'qty' => round((float) $b->qty, 4), 'cost' => (float) $b->purchase_price_inc_tax,
            ])->values()->all();
    }

    /** One product: its units, the stock at each branch this person sees, the batches, cost and price. */
    public function item($user, $business_id, $vid)
    {
        $locs = $this->locations($user, $business_id);
        $first = array_key_first($locs);
        $it = (new PurchaseAssistant($this->util))->items($business_id, [(int) $vid], $first)[0] ?? null;
        if (! $it || $it['stock'] === null) {
            return null;
        }
        $stock = DB::table('variation_location_details')->where('variation_id', $it['vid'])->whereIn('location_id', array_keys($locs) ?: [0])->pluck('qty_available', 'location_id');
        $it['at'] = collect($locs)->map(fn ($n, $id) => ['id' => $id, 'name' => $n, 'qty' => round((float) ($stock[$id] ?? 0), 4),
            'batches' => $this->lots() ? $this->batches($business_id, $it['vid'], $id) : []])->values()->all();
        unset($it['stock']);
        if (! $user->can('view_purchase_price')) {
            $it['cost'] = null;
        }

        return $it;
    }

    // ------------------------------------------------------------------ check and save

    protected static function num($v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.,\-]/', '', (string) $v);
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $s)) {
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    public function check($user, $business_id, array $d)
    {
        if (! self::canCorrect($user)) {
            return ['ok' => false, 'errors' => [['step' => 2, 'msg' => __('pstk.e_right')]], 'warnings' => []];
        }
        $errors = [];
        $warnings = [];
        $fq = fn ($n) => $this->util->num_f($n, false, null, true);
        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';

        $it = ! empty($d['vid']) ? $this->item($user, $business_id, (int) $d['vid']) : null;
        if (! $it) {
            return ['ok' => false, 'errors' => [['step' => 1, 'msg' => __('pstk.e_product')]], 'warnings' => []];
        }
        $at = collect($it['at'])->firstWhere('id', (int) ($d['location_id'] ?? 0));
        if (! $at) {
            return ['ok' => false, 'errors' => [['step' => 2, 'msg' => __('pstk.e_location')]], 'warnings' => []];
        }
        $base = collect($it['units'])->firstWhere('id', $it['unit_id']) ?: $it['units'][0];
        $unit = collect($it['units'])->firstWhere('id', (int) ($d['unit_id'] ?? $it['unit_id'])) ?: $base;
        $batch = null;
        if (! empty($d['batch'])) {
            $batch = collect($at['batches'])->firstWhere('id', (int) $d['batch']);
            if (! $batch) {
                $errors[] = ['step' => 2, 'msg' => __('pstk.e_batch')];
            }
        }
        $counted = self::num($d['counted'] ?? null);
        if ($counted === null || $counted < 0) {
            $errors[] = ['step' => 2, 'msg' => __('pstk.e_counted')];
            $counted = 0;
        } elseif (! $unit['decimal'] && abs($counted - round($counted)) > 0.00001) {
            $errors[] = ['step' => 2, 'msg' => __('pstk.e_whole', ['unit' => $unit['name']])];
        }
        $now = $batch ? $batch['qty'] : $at['qty'];
        $real = round($counted * $unit['size'], 4);
        $diff = round($real - $now, 4);
        if (! $errors && abs($diff) < 0.0001) {
            $errors[] = ['step' => 2, 'msg' => __('pstk.e_same', ['n' => $fq($now) . ' ' . $base['name']])];
        }
        $reason = in_array($d['reason'] ?? '', self::REASONS, true) ? $d['reason'] : null;
        if (! $reason) {
            $errors[] = ['step' => 2, 'msg' => __('pstk.e_reason')];
        } elseif ($diff > 0 && in_array($reason, ['damaged', 'expired', 'lost'], true)) {
            $errors[] = ['step' => 2, 'msg' => __('pstk.e_reason_more', ['reason' => __('pstk.r_' . $reason)])];
        } elseif ($diff < 0 && $reason === 'found') {
            $errors[] = ['step' => 2, 'msg' => __('pstk.e_reason_less')];
        }
        $note = trim(mb_substr(strip_tags((string) ($d['note'] ?? '')), 0, 300));
        if ($diff < 0 && $real > 0 && $batch === null && $at['batches'] && $reason === 'expired') {
            $warnings[] = ['step' => 2, 'msg' => __('pstk.w_which_batch')];
        }
        if ($batch && $reason === 'expired' && ! $batch['expired']) {
            $warnings[] = ['step' => 2, 'msg' => __('pstk.w_not_expired', ['date' => $batch['exp_f']])];
        }
        if ($now > 0 && abs($diff) >= 5 && abs($diff) / $now >= 0.5) {
            $warnings[] = ['step' => 2, 'msg' => __('pstk.w_big', ['n' => $fq(abs($diff)) . ' ' . $base['name'], 'pct' => round(abs($diff) / $now * 100)])];
        }

        $saver = app(StockCheckSaver::class);
        $cost = $batch && $batch['cost'] > 0 ? $batch['cost'] : (float) $saver->unitCost($it['vid'], $at['id']);
        $plan = compact('it', 'at', 'base', 'unit', 'batch', 'counted', 'now', 'real', 'diff', 'reason', 'note', 'cost');

        $rows = [[__('pstk.s_product'), $it['name']], [__('pstk.s_branch'), $at['name']]];
        if ($batch) {
            $rows[] = [__('pstk.s_batch'), trim(($batch['lot'] !== '' ? $batch['lot'] : '') . ($batch['exp_f'] ? ' · ' . __('pstk.exp') . ' ' . $batch['exp_f'] : ''), ' ·')];
        }
        $rows[] = [__('pstk.s_before'), $fq($now) . ' ' . $base['name']];
        $rows[] = [__('pstk.s_after'), $fq($real) . ' ' . $base['name'] . ($unit['size'] != 1 ? ' (' . $fq($counted) . ' ' . $unit['name'] . ')' : '')];
        $rows[] = [__('pstk.s_change'), ($diff > 0 ? '+' : '−') . $fq(abs($diff)) . ' ' . $base['name']
            . ($user->can('view_purchase_price') && $cost > 0 ? ' · ' . $f(abs($diff) * $cost) . ' ' . $cur : '')];
        $rows[] = [__('pstk.s_reason'), $reason ? __('pstk.r_' . $reason) : ''];
        if ($note !== '') {
            $rows[] = [__('pstk.s_note'), $note];
        }

        return [
            'ok' => ! $errors, 'errors' => $errors, 'warnings' => $warnings, 'plan' => $plan,
            'summary' => $errors ? [] : ['sections' => [['title' => __('pstk.sec'), 'step' => 2, 'rows' => $rows]],
                'line' => $diff < 0 ? __('pstk.s_line_less') : __('pstk.s_line_more')],
        ];
    }

    public function create($user, $business_id, array $d)
    {
        $c = $this->check($user, $business_id, $d);
        if (! $c['ok']) {
            unset($c['plan']);

            return $c;
        }
        $p = $c['plan'];
        $who = trim($user->surname . ' ' . $user->first_name . ' ' . $user->last_name);
        $notes = __('pstk.note_head', ['reason' => __('pstk.r_' . $p['reason']), 'who' => $who]) . ($p['note'] !== '' ? ': ' . $p['note'] : '');
        $line = [
            'product_id' => $p['it']['pid'], 'variation_id' => $p['it']['vid'], 'quantity' => abs($p['diff']),
            'purchase_line_id' => $p['batch']['id'] ?? null, 'lot_number' => $p['batch'] && $p['batch']['lot'] !== '' ? $p['batch']['lot'] : null,
            'exp_date' => $p['batch']['exp'] ?? null, 'unit_cost' => $p['cost'],
        ];

        try {
            $id = DB::transaction(function () use ($user, $business_id, $p, $line, $notes) {
                $saver = app(StockCheckSaver::class);
                if ($p['diff'] < 0) {
                    [$id] = $saver->shortage($business_id, $user->id, $p['at']['id'], [$line], $notes,
                        ['id' => $business_id, 'accounting_method' => session('business.accounting_method'), 'location_id' => $p['at']['id']]);
                } else {
                    [$id] = $saver->surplus($business_id, $user->id, $p['at']['id'], [$line], $notes);
                }
                $t = Transaction::find($id);
                if ($t) {
                    (new TransactionUtil())->activityLog($t, 'added', null, ['via' => 'stock_check', 'reason' => $p['reason']]);
                }

                return $id;
            });
        } catch (\Throwable $e) {
            \Log::emergency('Stock check: ' . $e->getFile() . ':' . $e->getLine() . ' ' . $e->getMessage());
            $msg = $e instanceof \App\Exceptions\PurchaseSellMismatch ? $e->getMessage() : __('messages.something_went_wrong');

            return ['ok' => false, 'errors' => [['step' => 3, 'msg' => $msg]], 'warnings' => []];
        }
        $fq = fn ($n) => $this->util->num_f($n, false, null, true);
        $now = (float) DB::table('variation_location_details')->where('variation_id', $p['it']['vid'])->where('location_id', $p['at']['id'])->value('qty_available');

        return [
            'ok' => true, 'id' => $id, 'name' => $p['it']['name'], 'branch' => $p['at']['name'],
            'before' => $fq($p['now']) . ' ' . $p['base']['name'], 'after' => $fq($now) . ' ' . $p['base']['name'], 'vid' => $p['it']['vid'],
        ];
    }
}
