<?php

namespace App\Utils;

use App\Ledger\Ledger;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: Reports > Month-end & control — what an owner, an accountant or an auditor looks at when a
 * month (or any period) ends.
 *
 *  - the checklist: what is still to do before the month can be called closed, in the shop and in the books;
 *  - the exceptions: everything unusual that happened, with who did it — deletions, sales changed after they
 *    were completed, refunds, large discounts, sales below cost, selling-price changes, stock written off,
 *    cash short or over at closing, registers left open, documents entered long after their date, clinic
 *    overrides;
 *  - per member of staff: the same, added up, so a pattern shows;
 *  - for the accountant: tax of the month, links to the statements and the month pack (Excel).
 *
 * It reads; it never changes anything. Each person sees only the locations they may see; actions logged
 * without a location (a deleted sale) are shown only to people who see every location.
 */
class MonthEndControl
{
    /** Discount (in % of the price before discount) from which a sale is listed. Business settings > Control. */
    const DISCOUNT_PCT = 10;

    /** A document entered more than this many days after its date is listed. */
    const LATE_DAYS = 3;

    /** A register open for longer than this (hours) is "left open". */
    const OPEN_HOURS = 24;

    /** Rows listed per section (the counts and totals are always complete). */
    const MAX_ROWS = 200;

    const DELETIONS = ['sell_deleted' => 'sell', 'purchase_deleted' => 'purchase', 'payment_deleted' => 'payment',
        'expense_deleted' => 'expense', 'stock_adjustment_deleted' => 'stock_adjustment', 'stock_transfer_deleted' => 'stock_transfer'];

    const SENSITIVE = ['pay_first_override', 'checkin_cancelled', 'doctor_fees_changed', 'plan_cancelled', 'contact_deleted', 'portal_pin_reset'];

    /** @var TransactionUtil */
    protected $tu;

    protected $bid;

    protected $loc;

    protected $perm;

    protected $S;

    protected $E;

    protected $users = [];

    public function __construct(TransactionUtil $tu = null)
    {
        $this->tu = $tu ?: new TransactionUtil();
    }

    /** Ready-made periods: the month first. */
    public static function presets(Carbon $today = null)
    {
        $p = BusinessReview::presets($today);

        return ['last_month' => $p['last_month'], 'this_month' => $p['this_month'], 'last_quarter' => $p['last_quarter'],
            'this_quarter' => $p['this_quarter'], 'last_year' => $p['last_year'], 'this_year' => $p['this_year']];
    }

    /** In the first 10 days of a month people close the month before. */
    public static function defaultPreset(Carbon $today = null)
    {
        return ($today ?: Carbon::today())->day <= 10 ? 'last_month' : 'this_month';
    }

    public static function discountPct($business_id)
    {
        $v = CashCount::settings($business_id)['pi_discount_alert'] ?? null;
        $v = is_numeric($v) ? (float) $v : self::DISCOUNT_PCT;

        return $v > 0 && $v <= 100 ? $v : self::DISCOUNT_PCT;
    }

    // ------------------------------------------------------------------ everything

    public function build($business_id, $location_id, Carbon $s, Carbon $e, $permitted = 'all')
    {
        $this->bid = (int) $business_id;
        $this->loc = $location_id ? (int) $location_id : null;
        $this->perm = $permitted;
        $this->S = $s->format('Y-m-d');
        $this->E = $e->format('Y-m-d');
        $pct = self::discountPct($business_id);

        $d = ['start' => $s->copy(), 'end' => $e->copy(), 'days' => $s->diffInDays($e) + 1, 'discount_pct' => $pct, 'late_days' => self::LATE_DAYS,
            'all_locations' => $permitted === 'all'];
        $d['sales'] = $this->sales();
        $d['deleted'] = $this->deleted();
        $d['edited'] = $this->edited();
        $d['returns'] = $this->returns();
        $d['discounts'] = $this->discounts($pct);
        $suspect = [];
        try {
            $chk = (new BusinessInsights($this->tu))->costCheck($business_id, $location_id, $this->S, $this->E, $permitted);
            $suspect = array_column($chk['suspect'], 'vid');
            $d['costs'] = ['zero_cost_value' => $chk['zero_cost_value'], 'zero_cost_products' => $chk['zero_cost_products'], 'uncosted_value' => $chk['uncosted_value'] ?? 0,
                'suspect_products' => $chk['suspect_products'], 'suspect_loss' => $chk['suspect_loss']];
        } catch (\Throwable $ex) {
            $d['costs'] = ['zero_cost_value' => 0, 'zero_cost_products' => 0, 'uncosted_value' => 0, 'suspect_products' => 0, 'suspect_loss' => 0];
        }
        $d['below_cost'] = $this->belowCost($suspect);
        $d['prices'] = $this->priceChanges();
        $d['adjustments'] = $this->adjustments();
        $d['cash'] = $this->cash();
        $d['late'] = $this->late();
        $d['sensitive'] = $this->sensitive();
        $d['tax'] = $this->tax();
        $d['expenses_nocat'] = $this->expensesWithoutCategory();
        $d['balances'] = $this->balances($e);
        $d['books'] = $this->books();
        $d['staff'] = $this->staff($d);
        $d['checklist'] = $this->checklist($d);
        $d['exceptions'] = $d['deleted']['n'] + $d['edited']['n'] + $d['discounts']['n'] + $d['below_cost']['n'] + $d['prices']['decreases']
            + $d['cash']['short_n'] + $d['cash']['over_n'] + $d['cash']['open_n'] + $d['late']['n'] + $d['sensitive']['n'];
        $d['todo'] = count(array_filter($d['checklist'], fn ($c) => $c['state'] !== 'ok'));

        return $d;
    }

    /** A day with nothing to look into, for byDay(). */
    const NO_CHECKS = ['voided' => ['n' => 0, 'total' => 0.0], 'below_cost' => ['n' => 0, 'total' => 0.0], 'big_discounts' => ['n' => 0, 'total' => 0.0],
        'till_short' => ['n' => 0, 'total' => 0.0], 'stock_losses' => ['n' => 0, 'total' => 0.0]];

    /**
     * The same lists as the checklist, counted per day (for the owner of several shops, App\EdutrustPay\Trade):
     * ['2026-12-24' => ['voided' => ['n', 'total'], 'below_cost', 'big_discounts', 'till_short', 'stock_losses']].
     */
    public function byDay($business_id, Carbon $s, Carbon $e): array
    {
        $this->bid = (int) $business_id;
        $this->loc = null;
        $this->perm = 'all';
        $this->S = $s->format('Y-m-d');
        $this->E = $e->format('Y-m-d');
        $out = [];
        $add = function (string $what, $day, $amount) use (&$out) {
            $k = $day->format('Y-m-d');
            $out[$k] ??= self::NO_CHECKS;
            $out[$k][$what]['n']++;
            $out[$k][$what]['total'] += abs((float) $amount);
        };
        foreach ($this->deleted()['all'] as $x) {
            if ($x['kind'] === 'sell') {
                $add('voided', $x['at'], $x['amount']);
            }
        }
        foreach ($this->discounts(self::discountPct($business_id))['all'] as $x) {
            $add('big_discounts', $x['date'], $x['discount']);
        }
        $suspect = [];
        try {
            $suspect = array_column((new BusinessInsights($this->tu))->costCheck($business_id, null, $this->S, $this->E, 'all')['suspect'], 'vid');
        } catch (\Throwable $ex) {
            // the cost check only leaves out mistyped purchase prices
        }
        foreach ($this->belowCost($suspect)['all'] as $x) {
            $add('below_cost', $x['date'], $x['loss']);
        }
        foreach ($this->cash()['all'] as $x) {
            if ($x['state'] === 'short') {
                $add('till_short', $x['closed'], $x['diff']);
            }
        }
        foreach ($this->adjustments()['all'] as $x) {
            if ($x['amount'] - $x['recovered'] > 0.005) {
                $add('stock_losses', $x['date'], $x['amount'] - $x['recovered']);
            }
        }

        return $out;
    }

    /** The tills open now and the cash that should be in them. */
    public function openTills($business_id, Carbon $now): array
    {
        $ids = DB::table('cash_registers')->where('business_id', $business_id)->where('status', 'open')->where('created_at', '<=', $now->toDateTimeString())->pluck('id');

        return ['n' => $ids->count(), 'cash' => $ids->sum(fn ($id) => max(0, CashCount::expected($id)))];
    }

    // ------------------------------------------------------------------ helpers

    protected function scoped($q, $col)
    {
        if (! empty($this->perm) && $this->perm !== 'all') {
            $q->whereIn($col, (array) $this->perm);
        }
        if (! empty($this->loc)) {
            $q->where($col, $this->loc);
        }

        return $q;
    }

    protected function inPeriod($q, $col)
    {
        return $q->whereDate($col, '>=', $this->S)->whereDate($col, '<=', $this->E);
    }

    /** May this person see a row of location $loc (null = not known)? */
    protected function visible($loc)
    {
        if ($loc === null || $loc === '') {
            return $this->perm === 'all';
        }
        if (! empty($this->loc) && (int) $loc !== $this->loc) {
            return false;
        }

        return $this->perm === 'all' || in_array((int) $loc, array_map('intval', (array) $this->perm), true);
    }

    public function userName($id)
    {
        if (! $id) {
            return '—';
        }
        if (! array_key_exists($id, $this->users)) {
            $u = DB::table('users')->where('id', $id)->first(['first_name', 'last_name', 'username']);
            $n = $u ? trim(trim((string) $u->first_name) . ' ' . trim((string) $u->last_name)) : '';
            $this->users[$id] = $n !== '' ? $n : ($u->username ?? ('#' . $id));
        }

        return $this->users[$id];
    }

    protected static function props($raw)
    {
        $p = is_array($raw) ? $raw : json_decode((string) $raw, true);

        return is_array($p) ? $p : [];
    }

    protected function cap(array $rows)
    {
        return array_slice($rows, 0, self::MAX_ROWS);
    }

    protected function locationNames()
    {
        static $names = [];
        if (! isset($names[$this->bid])) {
            $names[$this->bid] = DB::table('business_locations')->where('business_id', $this->bid)->pluck('name', 'id')->all();
        }

        return $names[$this->bid];
    }

    // ------------------------------------------------------------------ the sections

    /** Completed sales of the period: count, total, and per member of staff (who recorded them). */
    protected function sales()
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $by = (clone $q)->groupBy('t.created_by')->selectRaw('t.created_by uid, COUNT(*) n, SUM(t.final_total) total')->get();
        $out = ['n' => 0, 'total' => 0.0, 'by' => []];
        foreach ($by as $r) {
            $out['n'] += (int) $r->n;
            $out['total'] += (float) $r->total;
            $out['by'][(int) $r->uid] = ['n' => (int) $r->n, 'total' => (float) $r->total];
        }

        return $out;
    }

    /** Sales, purchases, payments, expenses and stock adjustments deleted during the period. */
    protected function deleted()
    {
        $rows = DB::table('activity_log')->where('business_id', $this->bid)->whereIn('description', array_keys(self::DELETIONS))
            ->whereDate('created_at', '>=', $this->S)->whereDate('created_at', '<=', $this->E)->orderByDesc('created_at')
            ->get(['id', 'description', 'subject_id', 'causer_id', 'created_at', 'properties']);
        $payments = [];
        foreach ($rows as $r) {
            if ($r->description === 'payment_deleted') {
                $tid = self::props($r->properties)['transaction_id'] ?? null;
                if ($tid) {
                    $payments[] = (int) $tid;
                }
            }
        }
        $docs = $payments ? DB::table('transactions')->whereIn('id', array_unique($payments))->get(['id', 'invoice_no', 'ref_no', 'location_id', 'type'])->keyBy('id') : collect();

        $out = [];
        $total = 0.0;
        foreach ($rows as $r) {
            $p = self::props($r->properties);
            $kind = self::DELETIONS[$r->description];
            $attr = $p['attributes'] ?? [];
            $loc = $p['location_id'] ?? null;
            $ref = $p['invoice_no'] ?? ($p['ref_no'] ?? null);
            $amount = $p['final_total'] ?? ($attr['final_total'] ?? ($p['amount'] ?? null));
            $of = null;
            if ($kind === 'payment' && ! empty($p['transaction_id'])) {
                $doc = $docs[(int) $p['transaction_id']] ?? null;
                if ($doc) {
                    $loc = $doc->location_id;
                    $of = $doc->invoice_no ?: $doc->ref_no;
                }
            }
            if (! $this->visible($loc)) {
                continue;
            }
            $amount = $amount === null ? null : (float) $amount;
            $total += (float) $amount;
            $out[] = ['kind' => $kind, 'ref' => $ref, 'of' => $of, 'amount' => $amount, 'at' => Carbon::parse($r->created_at), 'uid' => (int) $r->causer_id,
                'by' => $this->userName($r->causer_id), 'status' => $attr['payment_status'] ?? null, 'method' => $p['method'] ?? null];
        }
        $by_kind = [];
        foreach ($out as $x) {
            $by_kind[$x['kind']] = ($by_kind[$x['kind']] ?? 0) + 1;
        }

        return ['n' => count($out), 'total' => $total, 'by_kind' => $by_kind, 'rows' => $this->cap($out), 'all' => $out];
    }

    /** Completed sales and purchases changed afterwards (the activity log's "edited" with the status before). */
    protected function edited()
    {
        $q = DB::table('activity_log as a')->join('transactions as t', 't.id', '=', 'a.subject_id')
            ->where('a.business_id', $this->bid)->where('a.subject_type', 'like', '%Transaction')->where('a.description', 'edited')
            ->whereIn('t.type', ['sell', 'purchase', 'sell_return'])
            ->whereDate('a.created_at', '>=', $this->S)->whereDate('a.created_at', '<=', $this->E);
        $this->scoped($q, 't.location_id');
        $rows = $q->orderByDesc('a.created_at')->get(['a.id', 'a.causer_id', 'a.created_at', 'a.properties', 't.id as tid', 't.invoice_no', 't.ref_no', 't.type',
            't.transaction_date', 't.created_by']);
        $out = [];
        foreach ($rows as $r) {
            $p = self::props($r->properties);
            $old = $p['old'] ?? [];
            $new = $p['attributes'] ?? [];
            $was = $old['status'] ?? null;
            if (! in_array($was, ['final', 'received'], true)) {
                continue; // a draft or quotation being completed is not a change
            }
            $before = isset($old['final_total']) ? (float) $old['final_total'] : null;
            $after = isset($new['final_total']) ? (float) $new['final_total'] : null;
            $out[] = ['tid' => (int) $r->tid, 'type' => $r->type, 'ref' => $r->invoice_no ?: $r->ref_no, 'date' => Carbon::parse($r->transaction_date),
                'at' => Carbon::parse($r->created_at), 'uid' => (int) $r->causer_id, 'by' => $this->userName($r->causer_id),
                'recorded_by' => $this->userName($r->created_by), 'before' => $before, 'after' => $after,
                'change' => ($before !== null && $after !== null) ? $after - $before : null];
        }
        usort($out, fn ($a, $b) => [abs((float) $b['change']), $b['at']] <=> [abs((float) $a['change']), $a['at']]);
        $down = array_sum(array_map(fn ($x) => min(0, (float) $x['change']), $out));

        return ['n' => count($out), 'lowered' => -$down, 'rows' => $this->cap($out), 'all' => $out];
    }

    /** Refunds (sale returns) of the period, biggest first. */
    protected function returns()
    {
        $q = DB::table('transactions as r')->leftJoin('transactions as s', 's.id', '=', 'r.return_parent_id')
            ->leftJoin('contacts as c', 'c.id', '=', 'r.contact_id')
            ->where('r.business_id', $this->bid)->where('r.type', 'sell_return');
        $this->scoped($q, 'r.location_id');
        $this->inPeriod($q, 'r.transaction_date');
        $rows = $q->orderByDesc('r.final_total')->get(['r.id', 'r.invoice_no', 'r.transaction_date', 'r.final_total', 'r.created_by', 's.invoice_no as of', 's.transaction_date as sold', 'c.name']);
        $out = [];
        $total = 0.0;
        foreach ($rows as $r) {
            $total += (float) $r->final_total;
            $out[] = ['id' => (int) $r->id, 'ref' => $r->invoice_no, 'of' => $r->of, 'date' => Carbon::parse($r->transaction_date), 'sold' => $r->sold ? Carbon::parse($r->sold) : null,
                'amount' => (float) $r->final_total, 'uid' => (int) $r->created_by, 'by' => $this->userName($r->created_by), 'customer' => $r->name];
        }

        return ['n' => count($out), 'total' => $total, 'rows' => $this->cap($out), 'all' => $out];
    }

    /**
     * Discounts: every completed sale with a discount (on its lines or on the whole sale), in money with
     * tax. The sales at or above $pct % of the price before discount are listed.
     */
    protected function discounts($pct)
    {
        $lines = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')->whereNull('l.parent_sell_line_id');
        $this->scoped($lines, 't.location_id');
        $this->inPeriod($lines, 't.transaction_date');
        $lines->groupBy('l.transaction_id')->selectRaw('l.transaction_id tid,
            SUM(GREATEST(l.unit_price_before_discount - l.unit_price, 0) * l.quantity * IF(l.unit_price > 0, l.unit_price_inc_tax / l.unit_price, 1)) ld');

        $q = DB::table('transactions as t')->leftJoinSub($lines, 'ld', 'ld.tid', '=', 't.id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $rows = $q->selectRaw("t.id, t.invoice_no, t.transaction_date, t.created_by, t.final_total, t.total_before_tax, c.name,
                COALESCE(ld.ld, 0) line_disc,
                IF(t.discount_type = 'percentage', t.total_before_tax * COALESCE(t.discount_amount, 0) / 100, COALESCE(t.discount_amount, 0)) order_disc")
            ->havingRaw('(line_disc + order_disc) > 0.005')->get();
        // PosInnova hospital: help with a bill (asked, then approved by somebody else) is not a discount given by who made the invoice
        $helped = SocialHelp::offInvoices($rows->pluck('id')->all());
        $rows = $rows->each(function ($r) use ($helped) {
            $r->order_disc = max(0, round((float) $r->order_disc - array_sum($helped[$r->id] ?? []), 4));
        })->filter(fn ($r) => (float) $r->line_disc + (float) $r->order_disc > 0.005);

        $by = [];
        $flag = [];
        $total = 0.0;
        foreach ($rows as $r) {
            $disc = (float) $r->line_disc + (float) $r->order_disc;
            $gross = (float) $r->total_before_tax + (float) $r->line_disc;
            $p = $gross > 0.005 ? $disc / $gross * 100 : 100.0;
            $total += $disc;
            $uid = (int) $r->created_by;
            $by[$uid] = ($by[$uid] ?? 0) + $disc;
            if ($p + 0.0001 >= $pct) {
                $flag[] = ['id' => (int) $r->id, 'ref' => $r->invoice_no, 'date' => Carbon::parse($r->transaction_date), 'uid' => $uid, 'by' => $this->userName($uid),
                    'customer' => $r->name, 'gross' => $gross, 'discount' => $disc, 'pct' => $p, 'paid' => (float) $r->final_total];
            }
        }
        usort($flag, fn ($a, $b) => $b['discount'] <=> $a['discount']);

        return ['sales' => count($rows), 'total' => $total, 'by' => $by, 'n' => count($flag), 'flag_total' => array_sum(array_column($flag, 'discount')),
            'rows' => $this->cap($flag), 'all' => $flag];
    }

    /** Sales sold below what the goods cost (purchase prices typed far too high are left out: see Business insights). */
    protected function belowCost(array $suspect_vids)
    {
        $q = DB::table('transaction_sell_lines as tsl')->join('transactions as sale', 'tsl.transaction_id', '=', 'sale.id')
            ->join('products as P', 'tsl.product_id', '=', 'P.id')
            ->join('transaction_sell_lines_purchase_lines as TSPL', 'tsl.id', '=', 'TSPL.sell_line_id')
            ->join('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id')
            ->where('sale.business_id', $this->bid)->where('sale.type', 'sell')->where('sale.status', 'final')
            ->where('PL.purchase_price_inc_tax', '>', 0)->whereColumn('tsl.unit_price_inc_tax', '<', 'PL.purchase_price_inc_tax')
            ->whereColumn('TSPL.quantity', '>', 'TSPL.qty_returned');
        if ($suspect_vids) {
            $q->whereNotIn('tsl.variation_id', $suspect_vids);
        }
        $this->scoped($q, 'sale.location_id');
        $this->inPeriod($q, 'sale.transaction_date');
        $rows = $q->groupBy('sale.id', 'sale.invoice_no', 'sale.transaction_date', 'sale.created_by')
            ->selectRaw('sale.id, sale.invoice_no, sale.transaction_date, sale.created_by,
                SUM((TSPL.quantity - TSPL.qty_returned) * (PL.purchase_price_inc_tax - tsl.unit_price_inc_tax)) loss,
                COUNT(DISTINCT tsl.id) nlines, MIN(P.name) product')
            ->orderByDesc('loss')->get();
        $out = [];
        $by = [];
        foreach ($rows as $r) {
            $uid = (int) $r->created_by;
            $by[$uid] = ($by[$uid] ?? 0) + (float) $r->loss;
            $out[] = ['id' => (int) $r->id, 'ref' => $r->invoice_no, 'date' => Carbon::parse($r->transaction_date), 'uid' => $uid, 'by' => $this->userName($uid),
                'loss' => (float) $r->loss, 'lines' => (int) $r->nlines, 'product' => $r->product];
        }

        return ['n' => count($out), 'total' => array_sum(array_column($out, 'loss')), 'by' => $by, 'rows' => $this->cap($out), 'all' => $out];
    }

    /** Selling prices changed during the period (product, price group, per-unit price); decreases first. */
    protected function priceChanges()
    {
        $rows = DB::table('activity_log')->where('business_id', $this->bid)->where('subject_type', 'like', '%Product')
            ->where('description', 'product_edited')->whereDate('created_at', '>=', $this->S)->whereDate('created_at', '<=', $this->E)
            ->orderByDesc('created_at')->get(['id', 'subject_id', 'causer_id', 'created_at', 'properties']);
        $out = [];
        foreach ($rows as $r) {
            $p = self::props($r->properties);
            foreach (($p['changes'] ?? []) as $c) {
                $f = $c['f'] ?? '';
                if (! in_array($f, ['v.sell_price_inc_tax', 'g.price', 'u.price'], true) || ! isset($c['from'], $c['to'])) {
                    continue;
                }
                if (! is_numeric($c['from']) || ! is_numeric($c['to'])) {
                    continue; // a percentage group price
                }
                $from = (float) $c['from'];
                $to = (float) $c['to'];
                $out[] = ['pid' => (int) $r->subject_id, 'name' => $p['name'] ?? '', 'sku' => $p['sku'] ?? '', 'what' => $f, 'variant' => $c['v'] ?? null,
                    'group' => $c['g'] ?? ($c['u'] ?? null), 'from' => $from, 'to' => $to, 'pct' => $from > 0 ? ($to - $from) / $from * 100 : null,
                    'at' => Carbon::parse($r->created_at), 'uid' => (int) $r->causer_id, 'by' => $this->userName($r->causer_id), 'via' => $p['via'] ?? null];
            }
        }
        usort($out, fn ($a, $b) => [($a['to'] < $a['from']) ? 0 : 1, (float) $a['pct']] <=> [($b['to'] < $b['from']) ? 0 : 1, (float) $b['pct']]);

        return ['n' => count($out), 'decreases' => count(array_filter($out, fn ($x) => $x['to'] < $x['from'])), 'rows' => $this->cap($out), 'all' => $out];
    }

    /** Stock written off or corrected (stock adjustments), biggest first. */
    protected function adjustments()
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'stock_adjustment');
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $rows = $q->orderByDesc('t.final_total')->get(['t.id', 't.ref_no', 't.transaction_date', 't.final_total', 't.total_amount_recovered', 't.adjustment_type',
            't.additional_notes', 't.created_by', 't.location_id']);
        $names = $this->locationNames();
        $out = [];
        foreach ($rows as $r) {
            $out[] = ['id' => (int) $r->id, 'ref' => $r->ref_no, 'date' => Carbon::parse($r->transaction_date), 'amount' => (float) $r->final_total,
                'recovered' => (float) $r->total_amount_recovered, 'type' => $r->adjustment_type, 'note' => $r->additional_notes,
                'uid' => (int) $r->created_by, 'by' => $this->userName($r->created_by), 'location' => $names[$r->location_id] ?? ''];
        }
        $total = array_sum(array_column($out, 'amount'));
        $rec = array_sum(array_column($out, 'recovered'));

        return ['n' => count($out), 'total' => $total, 'recovered' => $rec, 'lost' => $total - $rec, 'rows' => $this->cap($out), 'all' => $out];
    }

    /**
     * Registers closed in the period: expected, counted, difference; registers still open at the end.
     * Closes from before the count was kept: counted = the amount entered when it is not 0 (0 = the field
     * was not there), expected worked out from the register's movements.
     */
    protected function cash()
    {
        $has = Schema::hasColumn('cash_registers', 'expected_cash');
        $q = DB::table('cash_registers as r')->where('r.business_id', $this->bid)->where('r.status', 'close');
        $this->scoped($q, 'r.location_id');
        $this->inPeriod($q, 'r.closed_at');
        $cols = ['r.id', 'r.user_id', 'r.location_id', 'r.created_at', 'r.closed_at', 'r.closing_amount', 'r.closing_note'];
        if ($has) {
            $cols = array_merge($cols, ['r.expected_cash', 'r.cash_difference', 'r.count_mode']);
        }
        $rows = $q->orderBy('r.closed_at')->get($cols);
        $legacy = $rows->filter(fn ($r) => ! $has || $r->expected_cash === null)->pluck('id')->all();
        $exp = $legacy ? $this->expectedFor($legacy) : [];
        $names = $this->locationNames();

        $out = [];
        $sum = ['short' => 0.0, 'over' => 0.0, 'short_n' => 0, 'over_n' => 0, 'none_n' => 0, 'blind_n' => 0, 'shown_n' => 0, 'by' => []];
        foreach ($rows as $r) {
            if ($has && $r->expected_cash !== null) {
                $expected = (float) $r->expected_cash;
                $mode = $r->count_mode;
                $diff = $r->cash_difference === null ? null : (float) $r->cash_difference;
                $counted = $mode ? (float) $r->closing_amount : null;
            } else {
                $expected = (float) ($exp[$r->id] ?? 0);
                $counted = (float) $r->closing_amount > 0 ? (float) $r->closing_amount : null;
                $mode = $counted === null ? null : 'old';
                $diff = $counted === null ? null : $counted - $expected;
            }
            $state = CashCount::state($diff);
            $uid = (int) $r->user_id;
            $sum['by'][$uid] = $sum['by'][$uid] ?? ['short' => 0.0, 'over' => 0.0, 'closes' => 0, 'none' => 0];
            $sum['by'][$uid]['closes']++;
            if ($state === 'short') {
                $sum['short'] += -$diff;
                $sum['short_n']++;
                $sum['by'][$uid]['short'] += -$diff;
            } elseif ($state === 'over') {
                $sum['over'] += $diff;
                $sum['over_n']++;
                $sum['by'][$uid]['over'] += $diff;
            } elseif ($state === 'none') {
                $sum['none_n']++;
                $sum['by'][$uid]['none']++;
            }
            if ($mode === 'blind') {
                $sum['blind_n']++;
            } elseif ($mode === 'shown' || $mode === 'old') {
                $sum['shown_n']++;
            }
            $out[] = ['id' => (int) $r->id, 'uid' => $uid, 'by' => $this->userName($uid), 'location' => $names[$r->location_id] ?? '',
                'opened' => Carbon::parse($r->created_at), 'closed' => Carbon::parse($r->closed_at), 'expected' => $expected, 'counted' => $counted,
                'diff' => $diff, 'state' => $state, 'mode' => $mode, 'note' => $r->closing_note];
        }
        // the ones to look at first: short, over, not counted
        $rank = ['short' => 0, 'over' => 1, 'none' => 2, 'ok' => 3];
        usort($out, fn ($a, $b) => [$rank[$a['state']], (float) $a['diff']] <=> [$rank[$b['state']], (float) $b['diff']]);

        // still open at the end of the period
        $o = DB::table('cash_registers as r')->where('r.business_id', $this->bid)->where('r.status', 'open')
            ->where('r.created_at', '<=', $this->E . ' 23:59:59');
        $this->scoped($o, 'r.location_id');
        $open = [];
        $now = Carbon::now();
        foreach ($o->orderBy('r.created_at')->get(['r.id', 'r.user_id', 'r.location_id', 'r.created_at']) as $r) {
            $since = Carbon::parse($r->created_at);
            $hours = $since->diffInHours($now);
            $open[] = ['id' => (int) $r->id, 'uid' => (int) $r->user_id, 'by' => $this->userName($r->user_id), 'location' => $names[$r->location_id] ?? '',
                'opened' => $since, 'hours' => $hours, 'long' => $hours >= self::OPEN_HOURS, 'expected' => CashCount::expected($r->id)];
        }

        return $sum + ['closes' => count($out), 'rows' => $this->cap($out), 'all' => $out, 'open' => $open, 'open_n' => count($open),
            'open_long' => count(array_filter($open, fn ($x) => $x['long']))];
    }

    protected function expectedFor(array $ids)
    {
        $out = [];
        foreach (array_chunk($ids, 500) as $chunk) {
            $rows = DB::table('cash_register_transactions')->whereIn('cash_register_id', $chunk)->groupBy('cash_register_id')->selectRaw("cash_register_id id,
                COALESCE(SUM(IF(transaction_type = 'initial', amount, 0)), 0)
                + COALESCE(SUM(IF(pay_method = 'cash' AND transaction_type = 'sell', amount, 0)), 0)
                - COALESCE(SUM(IF(transaction_type = 'refund' AND pay_method = 'cash', amount, 0)), 0)
                - COALESCE(SUM(IF(pay_method = 'cash' AND transaction_type = 'expense', amount, 0)), 0) AS expected")->get();
            foreach ($rows as $r) {
                $out[(int) $r->id] = (float) $r->expected;
            }
        }

        return $out;
    }

    /** Documents dated in the period but entered more than LATE_DAYS days after their date (back-dated). */
    protected function late()
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)
            ->where(function ($w) {
                $w->where(fn ($s) => $s->where('t.type', 'sell')->where('t.status', 'final'))
                    ->orWhereIn('t.type', ['purchase', 'expense', 'sell_return', 'purchase_return', 'stock_adjustment']);
            })
            ->whereRaw('DATEDIFF(t.created_at, t.transaction_date) > ?', [self::LATE_DAYS]);
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $rows = $q->orderByRaw('DATEDIFF(t.created_at, t.transaction_date) DESC')
            ->get(['t.id', 't.type', 't.invoice_no', 't.ref_no', 't.transaction_date', 't.created_at', 't.final_total', 't.created_by']);
        $end = $this->E . ' 23:59:59';
        $out = [];
        foreach ($rows as $r) {
            $date = Carbon::parse($r->transaction_date);
            $at = Carbon::parse($r->created_at);
            $out[] = ['id' => (int) $r->id, 'type' => $r->type, 'ref' => $r->invoice_no ?: $r->ref_no, 'date' => $date, 'at' => $at,
                'days' => $date->copy()->startOfDay()->diffInDays($at->copy()->startOfDay()), 'after_end' => (string) $r->created_at > $end,
                'amount' => (float) $r->final_total, 'uid' => (int) $r->created_by, 'by' => $this->userName($r->created_by)];
        }

        return ['n' => count($out), 'after_end' => count(array_filter($out, fn ($x) => $x['after_end'])), 'rows' => $this->cap($out), 'all' => $out];
    }

    /** Clinic and other sensitive actions: pay-first overrides, cancelled check-ins, fee changes... */
    protected function sensitive()
    {
        $rows = DB::table('activity_log')->where('business_id', $this->bid)->whereIn('description', self::SENSITIVE)
            ->whereDate('created_at', '>=', $this->S)->whereDate('created_at', '<=', $this->E)->orderByDesc('created_at')
            ->get(['id', 'description', 'causer_id', 'created_at', 'properties']);
        $out = [];
        foreach ($rows as $r) {
            if ($this->perm !== 'all' && in_array($r->description, ['doctor_fees_changed', 'contact_deleted'], true)) {
                continue;
            }
            $p = self::props($r->properties);
            $what = $p['ref_no'] ?? ($p['patient'] ?? ($p['name'] ?? ($p['plan'] ?? '')));
            $out[] = ['what' => $r->description, 'about' => is_scalar($what) ? (string) $what : '', 'reason' => $p['reason'] ?? null,
                'at' => Carbon::parse($r->created_at), 'uid' => (int) $r->causer_id, 'by' => $this->userName($r->causer_id)];
        }
        $by_what = [];
        foreach ($out as $x) {
            $by_what[$x['what']] = ($by_what[$x['what']] ?? 0) + 1;
        }

        return ['n' => count($out), 'by_what' => $by_what, 'rows' => $this->cap($out), 'all' => $out];
    }

    /** Tax on sales (collected) and on purchases and expenses (paid) in the period. */
    protected function tax()
    {
        $sl = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')->whereNull('l.parent_sell_line_id');
        $this->scoped($sl, 't.location_id');
        $this->inPeriod($sl, 't.transaction_date');
        $sales_lines = (float) $sl->sum(DB::raw('l.item_tax * (l.quantity - l.quantity_returned)'));

        $st = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($st, 't.location_id');
        $this->inPeriod($st, 't.transaction_date');
        $sales_order = (float) $st->sum('t.tax_amount');

        $pl = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'purchase')->where('t.status', 'received');
        $this->scoped($pl, 't.location_id');
        $this->inPeriod($pl, 't.transaction_date');
        $purchase_lines = (float) $pl->sum(DB::raw('l.item_tax * (l.quantity - l.quantity_returned)'));

        $pt = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'purchase')->where('t.status', 'received');
        $this->scoped($pt, 't.location_id');
        $this->inPeriod($pt, 't.transaction_date');
        $purchase_order = (float) $pt->sum('t.tax_amount');

        $et = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'expense');
        $this->scoped($et, 't.location_id');
        $this->inPeriod($et, 't.transaction_date');
        $expenses = (float) $et->sum('t.tax_amount');

        $collected = $sales_lines + $sales_order;
        $paid = $purchase_lines + $purchase_order + $expenses;

        return ['collected' => $collected, 'on_purchases' => $purchase_lines + $purchase_order, 'on_expenses' => $expenses, 'paid' => $paid, 'net' => $collected - $paid];
    }

    protected function expensesWithoutCategory()
    {
        $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.type', 'expense')->whereNull('t.expense_category_id');
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $r = $q->selectRaw('COUNT(*) n, COALESCE(SUM(t.final_total), 0) total')->first();

        return ['n' => (int) $r->n, 'total' => (float) $r->total];
    }

    /** What customers owe and what is owed to suppliers at the end of the period, by age. */
    protected function balances(Carbon $e)
    {
        $review = new BusinessReview($this->tu);
        $out = [];
        foreach (['customer', 'supplier'] as $side) {
            try {
                $b = $review->balances($this->bid, $this->loc, $e, $this->perm, $side);
                $out[$side] = ['total' => $b['total'], 'n' => $b['contacts'], 'ages' => $b['ages'], 'top' => array_slice($b['top'], 0, 10), 'all' => $b['top']];
            } catch (\Throwable $ex) {
                $out[$side] = ['total' => 0, 'n' => 0, 'ages' => ['0_30' => 0, '31_60' => 0, '61_90' => 0, '90_plus' => 0], 'top' => [], 'all' => []];
            }
        }

        return $out;
    }

    /**
     * The books (Accounting module), when it is on and set up: entries left as drafts, the ledger's own
     * health check, bank accounts not reconciled to the end, recurring entries due, the month closed or not.
     */
    protected function books()
    {
        if (! class_exists(Ledger::class) || ! Ledger::enabledFor($this->bid) || ! Ledger::isSetUp($this->bid)) {
            return null;
        }
        try {
            return Ledger::forBusiness($this->bid, function () {
                $b = ['items' => []];
                $drafts = \App\Ledger\Models\JournalEntry::whereDate('entry_date', '>=', $this->S)->whereDate('entry_date', '<=', $this->E)->where('is_posted', false)->count();
                $b['drafts'] = $drafts;
                try {
                    $checks = (new \App\Ledger\Services\LedgerHealth())->checks();
                    $b['critical'] = array_values(array_column(array_filter($checks, fn ($c) => $c['state'] === \App\Ledger\Services\LedgerHealth::CRITICAL), 'label'));
                    $b['warnings'] = count(array_filter($checks, fn ($c) => $c['state'] === \App\Ledger\Services\LedgerHealth::WARNING));
                } catch (\Throwable $ex) {
                    $b['critical'] = [];
                    $b['warnings'] = 0;
                }
                try {
                    $b['bank'] = app(\App\Ledger\Services\BankReconciliationService::class)->notReconciledTo($this->S, $this->E);
                } catch (\Throwable $ex) {
                    $b['bank'] = [];
                }
                try {
                    $b['recurring'] = \App\Ledger\Models\RecurringJournalEntry::dueToRun($this->E)->count();
                } catch (\Throwable $ex) {
                    $b['recurring'] = 0;
                }
                // the months of the period that have ended and are still open in the books
                $open = [];
                $c = Carbon::parse($this->S)->startOfMonth();
                $last = Carbon::parse($this->E);
                while ($c->lte($last)) {
                    $p = \App\Ledger\Models\FiscalYear::periodForDate($c->format('Y-m-d'));
                    if ($p && $p->end_date->lt(Carbon::today()) && $p->end_date->format('Y-m-d') <= $this->E && ! $p->is_closed) {
                        $open[] = \App\Ledger\Models\FiscalYear::periodLabel($p);
                    }
                    $c->addMonthNoOverflow()->startOfMonth();
                }
                $b['open_months'] = $open;

                return $b;
            });
        } catch (\Throwable $ex) {
            \Log::warning('MonthEndControl: books failed', ['error' => $ex->getMessage()]);

            return null;
        }
    }

    /** Everything per member of staff, so a pattern shows. Biggest sellers first. */
    protected function staff(array $d)
    {
        $s = [];
        $row = function ($uid) use (&$s) {
            if (! isset($s[$uid])) {
                $s[$uid] = ['uid' => $uid, 'name' => $this->userName($uid), 'sales_n' => 0, 'sales' => 0.0, 'discounts' => 0.0, 'refunds' => 0.0, 'refunds_n' => 0,
                    'deleted' => 0, 'edited' => 0, 'below_cost' => 0.0, 'short' => 0.0, 'over' => 0.0, 'not_counted' => 0, 'late' => 0, 'prices' => 0];
            }

            return $uid;
        };
        foreach ($d['sales']['by'] as $uid => $x) {
            $s[$row($uid)]['sales_n'] = $x['n'];
            $s[$uid]['sales'] = $x['total'];
        }
        foreach ($d['discounts']['by'] as $uid => $v) {
            $s[$row($uid)]['discounts'] += $v;
        }
        foreach ($d['returns']['all'] as $x) {
            $s[$row($x['uid'])]['refunds'] += $x['amount'];
            $s[$x['uid']]['refunds_n']++;
        }
        foreach ($d['deleted']['all'] as $x) {
            $s[$row($x['uid'])]['deleted']++;
        }
        foreach ($d['edited']['all'] as $x) {
            $s[$row($x['uid'])]['edited']++;
        }
        foreach ($d['below_cost']['by'] as $uid => $v) {
            $s[$row($uid)]['below_cost'] += $v;
        }
        foreach ($d['cash']['by'] as $uid => $x) {
            $s[$row($uid)]['short'] += $x['short'];
            $s[$uid]['over'] += $x['over'];
            $s[$uid]['not_counted'] += $x['none'];
        }
        foreach ($d['late']['all'] as $x) {
            $s[$row($x['uid'])]['late']++;
        }
        foreach ($d['prices']['all'] as $x) {
            $s[$row($x['uid'])]['prices']++;
        }
        unset($s[0]);
        foreach ($s as &$x) {
            $x['discount_pct'] = $x['sales'] + $x['discounts'] > 0.005 ? $x['discounts'] / ($x['sales'] + $x['discounts']) * 100 : null;
            $x['refund_pct'] = $x['sales'] > 0.005 ? $x['refunds'] / $x['sales'] * 100 : null;
        }
        unset($x);
        usort($s, fn ($a, $b) => [$b['sales'], $b['deleted'] + $b['edited']] <=> [$a['sales'], $a['deleted'] + $a['edited']]);

        return array_values($s);
    }

    /**
     * What is still to do: key, state (ok / todo / warn), text, anchor (a section of the page) or url.
     * todo = should be done before the month is closed; warn = look at it.
     */
    protected function checklist(array $d)
    {
        $f = fn ($n) => $this->tu->num_f($n, true);
        $o = [];
        $add = function ($key, $state, $text, $anchor = null, $url = null) use (&$o) {
            $o[] = ['key' => $key, 'state' => $state, 'text' => $text, 'anchor' => $anchor, 'url' => $url];
        };
        $c = $d['cash'];

        $add('registers', $c['open_n'] ? 'todo' : 'ok', $c['open_n']
            ? trans_choice('control.chk_registers_todo', $c['open_n'], ['n' => $c['open_n']]) : __('control.chk_registers_ok'), 'me_cash');
        if ($c['closes'] > 0) {
            $counted = $c['closes'] - $c['none_n'];
            if ($c['short_n'] || $c['over_n']) {
                $add('cash_diff', 'warn', __('control.chk_cash_diff', ['short' => $f($c['short']), 'short_n' => $c['short_n'], 'over' => $f($c['over']), 'over_n' => $c['over_n']]), 'me_cash');
            } elseif ($counted > 0) {
                $add('cash_diff', 'ok', trans_choice('control.chk_cash_ok', $counted, ['n' => $counted]), 'me_cash');
            }
            if ($c['none_n'] > 0) {
                $add('cash_none', 'warn', trans_choice('control.chk_not_counted', $c['none_n'], ['n' => $c['none_n'], 'all' => $c['closes']]), 'me_cash');
            }
            // counted with the expected amount on the screen: it proves little
            if ($c['shown_n'] > 0 && ! CashCount::blindOn($this->bid)) {
                $add('cash_blind', 'warn', trans_choice('control.chk_blind', $c['shown_n'], ['n' => $c['shown_n'], 'all' => $c['closes']]), 'me_cash');
            }
        }
        $add('deleted', $d['deleted']['n'] ? 'warn' : 'ok', $d['deleted']['n']
            ? trans_choice('control.chk_deleted', $d['deleted']['n'], ['n' => $d['deleted']['n']]) : __('control.chk_deleted_ok'), 'me_deleted');
        if ($d['edited']['n']) {
            $add('edited', 'warn', trans_choice('control.chk_edited', $d['edited']['n'], ['n' => $d['edited']['n']]), 'me_edited');
        }
        if ($d['discounts']['n']) {
            $add('discounts', 'warn', trans_choice('control.chk_discounts', $d['discounts']['n'], ['n' => $d['discounts']['n'], 'pct' => rtrim(rtrim(number_format($d['discount_pct'], 1), '0'), '.'),
                'amount' => $f($d['discounts']['flag_total'])]), 'me_discounts');
        }
        // PosInnova: procedures, tests and scans billed to one patient at another price than the clinic's
        $pp = PatientPrice::periodSummary((int) $this->bid, (string) $this->S, (string) $this->E);
        if ($pp['n']) {
            $add('patient_prices', 'warn', trans_choice('pprice.me_check', $pp['n'], ['n' => $pp['n'], 'less' => $f($pp['less']), 'more' => $f($pp['more'])]),
                null, url('clinic/patient-prices?from='.$this->S.'&to='.$this->E));
        }
        if ($d['below_cost']['n']) {
            $add('below_cost', 'warn', trans_choice('control.chk_below', $d['below_cost']['n'], ['n' => $d['below_cost']['n'], 'amount' => $f($d['below_cost']['total'])]), 'me_below');
        }
        if ($d['prices']['decreases']) {
            $add('prices', 'warn', trans_choice('control.chk_prices', $d['prices']['decreases'], ['n' => $d['prices']['decreases']]), 'me_prices');
        }
        $k = $d['costs'];
        if ($k['zero_cost_value'] > 0 || $k['suspect_products'] > 0 || $k['uncosted_value'] > 0) {
            $add('costs', 'todo', __('control.chk_costs', ['zero' => $f($k['zero_cost_value']), 'unc' => $f($k['uncosted_value']), 'suspect' => $k['suspect_products']]), null,
                url('reports/business-insights?period=custom&start=' . $this->S . '&end=' . $this->E . ($this->loc ? '&location_id=' . $this->loc : '')) . '#in_checks');
        }
        if ($d['expenses_nocat']['n']) {
            $add('expense_cat', 'todo', trans_choice('control.chk_expense_cat', $d['expenses_nocat']['n'], ['n' => $d['expenses_nocat']['n'], 'amount' => $f($d['expenses_nocat']['total'])]),
                null, url('expenses'));
        }
        if ($d['late']['n']) {
            $add('late', 'warn', trans_choice('control.chk_late', $d['late']['n'], ['n' => $d['late']['n'], 'days' => self::LATE_DAYS])
                . ($d['late']['after_end'] ? ' ' . trans_choice('control.chk_late_after', $d['late']['after_end'], ['n' => $d['late']['after_end']]) : ''), 'me_late');
        }
        try {
            $cr = (new BusinessReview($this->tu))->countReminder($this->bid, $this->perm);
            if ($cr && Carbon::parse($this->E)->gte(Carbon::today()->subDays(31))) {
                $add('stock_count', 'warn', __('control.chk_stock_count', ['q' => $cr['q'], 'year' => $cr['year'], 'locations' => implode(', ', $cr['missing'])]), null,
                    url('reports/stock-control'));
            }
        } catch (\Throwable $ex) {
            // no stock count module
        }
        $cu = $d['balances']['customer'];
        if ($cu['ages']['90_plus'] > 0.005) {
            $add('old_debts', 'warn', __('control.chk_old_debts', ['amount' => $f($cu['ages']['90_plus'])]), 'me_balances');
        }

        $b = $d['books'];
        if ($b !== null) {
            $add('books_drafts', $b['drafts'] ? 'todo' : 'ok', $b['drafts'] ? trans_choice('control.chk_drafts', $b['drafts'], ['n' => $b['drafts']]) : __('control.chk_drafts_ok'),
                null, $this->route('ledger.journal-entries.index'));
            $add('books_health', $b['critical'] ? 'todo' : 'ok', $b['critical'] ? __('control.chk_health', ['list' => implode('; ', array_slice($b['critical'], 0, 3))]) : __('control.chk_health_ok'),
                null, $this->route('ledger.ledger-health'));
            if ($b['bank']) {
                $add('books_bank', 'todo', __('control.chk_bank', ['accounts' => implode(', ', array_map(fn ($a) => $a[0], $b['bank']))]), null, $this->route('ledger.bank-reconciliation.index'));
            } else {
                $add('books_bank', 'ok', __('control.chk_bank_ok'), null, $this->route('ledger.bank-reconciliation.index'));
            }
            if ($b['recurring']) {
                $add('books_recurring', 'todo', trans_choice('control.chk_recurring', $b['recurring'], ['n' => $b['recurring']]), null, $this->route('ledger.recurring-entries.index'));
            }
            if ($b['open_months']) {
                $add('books_close', 'todo', __('control.chk_close_month', ['months' => count($b['open_months']) > 3
                    ? __('control.months_range', ['from' => $b['open_months'][0], 'to' => end($b['open_months']), 'n' => count($b['open_months'])])
                    : implode(', ', $b['open_months'])]), null, $this->route('ledger.fiscal-years.index'));
            }
        }

        // what is to do first, then what to look at, then what is fine
        $rank = ['todo' => 0, 'warn' => 1, 'ok' => 2];
        $i = 0;
        foreach ($o as &$x) {
            $x['i'] = $i++;
        }
        unset($x);
        usort($o, fn ($a, $b) => [$rank[$a['state']], $a['i']] <=> [$rank[$b['state']], $b['i']]);

        return $o;
    }

    protected function route($name)
    {
        try {
            return \Illuminate\Support\Facades\Route::has($name) ? route($name) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ------------------------------------------------------------------ the month pack (Excel)

    /**
     * The journals of the period for the accountant: sales, returns, purchases, expenses, payments in and out.
     * Each a list of rows (arrays of plain values), amounts with tax as recorded.
     */
    public function journals($business_id, $location_id, Carbon $s, Carbon $e, $permitted = 'all')
    {
        $this->bid = (int) $business_id;
        $this->loc = $location_id ? (int) $location_id : null;
        $this->perm = $permitted;
        $this->S = $s->format('Y-m-d');
        $this->E = $e->format('Y-m-d');
        $names = $this->locationNames();
        $paid = '(SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id)';
        $contact = "COALESCE(NULLIF(TRIM(c.supplier_business_name), ''), c.name)";
        $j = [];

        $q = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final');
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $j['sales'] = $q->orderBy('t.transaction_date')->selectRaw("t.transaction_date, t.invoice_no, $contact contact, t.location_id, t.created_by, t.total_before_tax,
            IF(t.discount_type = 'percentage', t.total_before_tax * COALESCE(t.discount_amount, 0) / 100, COALESCE(t.discount_amount, 0)) discount,
            t.tax_amount, COALESCE(t.shipping_charges, 0) shipping, t.final_total, $paid paid, t.payment_status")->get()
            ->map(fn ($r) => [$r->transaction_date, $r->invoice_no, $r->contact, $names[$r->location_id] ?? '', $this->userName($r->created_by),
                (float) $r->total_before_tax, (float) $r->discount, (float) $r->tax_amount, (float) $r->shipping, (float) $r->final_total, (float) $r->paid,
                (float) $r->final_total - (float) $r->paid, $r->payment_status])->all();

        $q = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->leftJoin('transactions as p', 'p.id', '=', 't.return_parent_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'sell_return');
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $j['returns'] = $q->orderBy('t.transaction_date')->selectRaw("t.transaction_date, t.invoice_no, p.invoice_no of_invoice, $contact contact, t.location_id, t.created_by, t.tax_amount, t.final_total, $paid paid")->get()
            ->map(fn ($r) => [$r->transaction_date, $r->invoice_no, $r->of_invoice, $r->contact, $names[$r->location_id] ?? '', $this->userName($r->created_by),
                (float) $r->tax_amount, (float) $r->final_total, (float) $r->paid])->all();

        $q = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $this->bid)->where('t.type', 'purchase');
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $j['purchases'] = $q->orderBy('t.transaction_date')->selectRaw("t.transaction_date, t.ref_no, $contact contact, t.location_id, t.status, t.created_by, t.total_before_tax, t.tax_amount, t.final_total, $paid paid, t.payment_status")->get()
            ->map(fn ($r) => [$r->transaction_date, $r->ref_no, $r->contact, $names[$r->location_id] ?? '', $r->status, $this->userName($r->created_by),
                (float) $r->total_before_tax, (float) $r->tax_amount, (float) $r->final_total, (float) $r->paid, (float) $r->final_total - (float) $r->paid, $r->payment_status])->all();

        $q = DB::table('transactions as t')->leftJoin('expense_categories as ec', 'ec.id', '=', 't.expense_category_id')
            ->leftJoin('expense_categories as esc', 'esc.id', '=', 't.expense_sub_category_id')
            ->where('t.business_id', $this->bid)->whereIn('t.type', ['expense', 'expense_refund']);
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 't.transaction_date');
        $j['expenses'] = $q->orderBy('t.transaction_date')->selectRaw("t.transaction_date, t.ref_no, t.type, ec.name cat, esc.name sub, t.location_id, t.expense_for, t.created_by, t.additional_notes, t.tax_amount, t.final_total, $paid paid")->get()
            ->map(fn ($r) => [$r->transaction_date, $r->ref_no, $r->type === 'expense_refund' ? __('control.x_refund') : '', $r->cat, $r->sub, $names[$r->location_id] ?? '',
                $r->expense_for ? $this->userName($r->expense_for) : '', $this->userName($r->created_by), (string) $r->additional_notes,
                ($r->type === 'expense_refund' ? -1 : 1) * (float) $r->tax_amount, ($r->type === 'expense_refund' ? -1 : 1) * (float) $r->final_total, (float) $r->paid])->all();

        // payments: money in (+) and out (-), by the document they settle
        $q = DB::table('transaction_payments as tp')->join('transactions as t', 't.id', '=', 'tp.transaction_id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $this->bid);
        $this->scoped($q, 't.location_id');
        $this->inPeriod($q, 'tp.paid_on');
        $j['payments'] = $q->orderBy('tp.paid_on')->selectRaw("tp.paid_on, tp.payment_ref_no, tp.method, tp.amount, tp.is_return, tp.created_by, t.type, c.type ctype, t.invoice_no, t.ref_no, $contact contact, t.location_id, tp.note")->get()
            ->map(function ($r) use ($names) {
                $in = in_array($r->type, ['sell', 'purchase_return', 'expense_refund'], true) || ($r->type === 'opening_balance' && $r->ctype !== 'supplier');
                if ($r->is_return) {
                    $in = ! $in;
                }

                return [$r->paid_on, $r->payment_ref_no, __($in ? 'control.x_in' : 'control.x_out'), $r->method, ($in ? 1 : -1) * (float) $r->amount,
                    $r->type, $r->invoice_no ?: $r->ref_no, $r->contact, $names[$r->location_id] ?? '', $this->userName($r->created_by), (string) $r->note];
            })->all();

        return $j;
    }

    // ------------------------------------------------------------------ the activity bubble

    /**
     * What an owner should hear about now (Activity widget, group Reminders): cash closed short in the last
     * two days, deletions since yesterday, registers left open, the month to close. Cheap: no full build.
     */
    public function alerts($business_id, $permitted = 'all', Carbon $today = null)
    {
        $this->bid = (int) $business_id;
        $this->perm = $permitted;
        $this->loc = null;
        $today = ($today ?: Carbon::today())->copy();
        $this->S = $today->copy()->subDay()->format('Y-m-d');
        $this->E = $today->format('Y-m-d');

        $out = [];
        $cash = $this->cash();
        $short = array_values(array_filter($cash['all'], fn ($x) => $x['state'] === 'short'));
        $out['short'] = ['n' => count($short), 'total' => array_sum(array_map(fn ($x) => -$x['diff'], $short)), 'first' => $short[0] ?? null];
        $out['open_long'] = count(array_filter($cash['open'], fn ($x) => $x['long']));
        $del = $this->deleted();
        $out['deleted'] = ['n' => $del['n'], 'total' => $del['total'], 'first' => $del['all'][0] ?? null];

        // the month: its last 3 days, and the first 7 days of the next one
        $out['month'] = null;
        if ($today->day <= 7) {
            $m = $today->copy()->subMonthNoOverflow();
            $out['month'] = ['label' => $m->translatedFormat('F Y'), 'preset' => 'last_month', 'ended' => true];
        } elseif ($today->day > $today->daysInMonth - 3) {
            $out['month'] = ['label' => $today->translatedFormat('F Y'), 'preset' => 'this_month', 'ended' => false, 'days' => $today->daysInMonth - $today->day + 1];
        }

        return $out;
    }
}
