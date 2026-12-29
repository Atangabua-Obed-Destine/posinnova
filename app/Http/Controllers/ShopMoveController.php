<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\Models\SisterMove;
use App\EdutrustPay\OutboxService;
use App\EdutrustPay\Trade\Advice;
use App\EdutrustPay\Trade\Doc;
use App\EdutrustPay\Trade\MoveRefused;
use App\EdutrustPay\Trade\Moves;
use App\EdutrustPay\Trade\Sender;
use App\EdutrustPay\Trade\SisterStock;
use App\EdutrustPay\Trade\TradeFigures;
use App\Transaction;
use App\Utils\BranchTransfers;
use App\Utils\Warehouse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * "Between our shops": goods sent to, asked of and received from the owner's other shops, each with its own install.
 * The rules are in App\EdutrustPay\Trade\Moves. The page never waits for the Internet: it shows what is known here, then
 * asks for news in the background (sync).
 */
class ShopMoveController extends Controller
{
    public static function allowed(): bool
    {
        $u = auth()->user();

        return $u && ($u->can('stock_transfer.view') || $u->can('stock_transfer.view_own') || $u->can('stock_transfer.create') || $u->can('stock_transfer.update'));
    }

    private function bid(?string $right = null): int
    {
        abort_unless(self::allowed() && ($right === null || auth()->user()->can($right)), 403, __('messages.unauthorized_action'));

        return (int) request()->session()->get('user.business_id');
    }

    private function move(int $bid, $id): SisterMove
    {
        return SisterMove::where('business_id', $bid)->findOrFail((int) $id);
    }

    public function index(Request $request)
    {
        $bid = $this->bid();
        // opened on one movement: from the bubble (record), or from the accounting, which knows the stock record (tx)
        $record = (int) ($request->input('record') ?: ($request->input('tx') ? SisterMove::where('business_id', $bid)->where('transaction_id', (int) $request->input('tx'))->value('id') : 0));

        // "Send to Yaoundé" on the warehouse's home page: the sheet opens with what that shop needs
        $fill = null;
        if (Warehouse::here() && ($ref = (string) $request->input('fill')) !== '' && isset(Moves::sisters($bid)[$ref])) {
            $rows = array_values(array_filter(Warehouse::needs($bid)['send'], fn ($r) => $r['ref'] === $ref && $r['n'] > 0));
            $fill = ['ref' => $ref, 'items' => array_map(fn ($r) => ['id' => $r['variation_id'], 'name' => $r['item'], 'max' => $r['have'], 'qty' => $r['n']], $rows)];
        }

        return view('shop_moves.index', ['fill' => $fill, 'open' => in_array($request->input('do'), ['send', 'ask'], true) ? $request->input('do') : null, 'sisters' => array_values(Moves::sisters($bid)), 'on' => Moves::on($bid), 'record' => $record] + $this->common($bid));
    }

    private function common(int $bid): array
    {
        $u = auth()->user();

        return ['can' => ['create' => $u->can('stock_transfer.create'), 'update' => $u->can('stock_transfer.update'), 'product' => $u->can('product.create')],
            'places' => BusinessLocation::forDropdown($bid)->toArray(), 'lists' => $this->lists($bid)];
    }

    /** The movements as they stand, ready for the page. */
    private function lists(int $bid): array
    {
        $open = SisterMove::where('business_id', $bid)->whereIn('state', ['asked', 'sent', 'early'])->orderBy('id')->get();
        $done = SisterMove::where('business_id', $bid)->whereNotIn('state', ['asked', 'sent', 'early'])->orderByDesc('updated_at')->limit(30)->get();
        $late = $done->filter(fn ($m) => $m->closed_at && $m->closed_at->gt(now()->subDays(14)) && Moves::late($m))->values();
        $done = $done->diff($late)->values();
        // what this shop holds of the items it is asked for, and the names it gives them
        $skus = $open->concat($late)->flatMap(fn ($m) => array_column((array) $m->lines, 'sku'))->unique()->values()->all();
        $here = [];
        if ($skus) {
            $rows = Moves::products($bid)->whereIn('v.sub_sku', $skus)->addSelect(DB::raw('(SELECT SUM(d.qty_available) FROM variation_location_details d WHERE d.variation_id = v.id) as qty'))->get();
            foreach ($rows as $r) {
                $here[strtolower($r->sub_sku)] = ['name' => TradeFigures::name($r), 'qty' => Doc::qty($r->qty ?? 0), 'price' => (float) $r->sell_price_inc_tax, 'off' => (bool) $r->is_inactive];
            }
        }
        $people = DB::table('users')->where('business_id', $bid)->get(['username', 'first_name', 'last_name'])->mapWithKeys(fn ($u) => [$u->username => trim($u->first_name.' '.$u->last_name)])->all();

        return [
            'receive' => $open->where('direction', 'in')->where('state', 'sent')->values(), 'asked' => $open->where('direction', 'out')->where('state', 'asked')->values(),
            'way' => $open->where('direction', 'out')->where('state', 'sent')->values(), 'waiting' => $open->where('direction', 'in')->where('state', 'asked')->whereNull('early')->values(),
            'early' => $open->filter(fn ($m) => $m->early && $m->state !== 'sent')->values(),
            'late' => $late, 'done' => $done, 'here' => $here, 'people' => $people,
        ];
    }

    private function html(int $bid): string
    {
        return view('shop_moves.lists', $this->common($bid))->render();
    }

    /** News from the other shops, and ours to them. Called by the page itself, after it is shown and after each action. */
    public function sync(Sender $sender, OutboxService $outbox)
    {
        $bid = $this->bid();
        $out = $outbox->flush($bid, ['move']);
        $before = $this->mark($bid);
        $state = $sender->listen($bid, 8);
        // the Internet has just returned: what was waiting for its next try goes at once
        $late = $outbox->flush($bid, ['move']);
        $out = ['attempted' => $out['attempted'] + $late['attempted'], 'deferred' => $late['attempted'] ? $late['deferred'] : $out['deferred']];
        $set = Setting::forBusiness($bid);
        $heard = $set->group_checked_at && $set->group_checked_at->gt(now()->subSeconds(30));

        return response()->json(['online' => $heard && ! $out['deferred'], 'state' => $state, 'changed' => $out['attempted'] > 0 || $before !== $this->mark($bid), 'html' => $this->html($bid), 'sisters' => $this->asOf($bid)]);
    }

    private function mark(int $bid): string
    {
        return (string) SisterMove::where('business_id', $bid)->selectRaw("CONCAT(COUNT(*), '|', COALESCE(MAX(updated_at), ''), '|', COALESCE(SUM(synced), 0)) m")->value('m');
    }

    private function asOf(int $bid): array
    {
        $set = Setting::forBusiness($bid);

        return $set->group_state === 'on' ? array_values(array_map(fn ($s) => ['ref' => $s['ref'], 'name' => $s['name'], 'ware' => ($s['role'] ?? '') === 'warehouse', 'text' => self::stockWords($s)], (array) $set->sisters)) : [];
    }

    /** "Yaoundé: stock as of 24/12 10:15" */
    public static function stockWords(array $s): string
    {
        if (empty($s['as_of'])) {
            return __('shopmoves.no_stock_yet', ['shop' => $s['name']]);
        }

        return __('shopmoves.stock_of', ['shop' => $s['name'], 'when' => \Carbon\Carbon::parse($s['as_of'])->setTimezone(config('app.timezone'))->format('d/m H:i')]);
    }

    /** Products to choose from: with what is here, and what the chosen shop has. */
    public function products(Request $request)
    {
        $bid = $this->bid($request->input('kind') === 'early' ? 'stock_transfer.update' : 'stock_transfer.create'); // who receives need not be allowed to send
        $ref = strtolower((string) $request->input('ref'));
        $ask = $request->input('kind') === 'ask';
        $q = trim((string) $request->input('q'));
        $loc = (int) $request->input('location_id');
        $like = fn ($query, array $cols) => $q === '' ? $query : $query->where(function ($w) use ($q, $cols) {
            foreach (preg_split('/\s+/', $q) as $word) {
                $w->where(function ($x) use ($word, $cols) {
                    foreach ($cols as $c) {
                        $x->orWhere($c, 'like', '%'.addcslashes($word, '%_\\').'%');
                    }
                });
            }
        });
        if ($ask) {
            $rows = $like(DB::table('sister_stock')->where('business_id', $bid)->where('ref', $ref)->where('qty', '>', 0), ['sku', 'name'])->orderBy('name')->limit(40)->get(['sku', 'name', 'qty']);
            $mine = Moves::products($bid)->whereIn('v.sub_sku', $rows->pluck('sku'))->addSelect(DB::raw('(SELECT SUM(d.qty_available) FROM variation_location_details d WHERE d.variation_id = v.id) as qty'))->get()->keyBy(fn ($r) => strtolower($r->sub_sku));

            return response()->json($rows->map(fn ($r) => ['id' => $r->sku, 'name' => $r->name ?: $r->sku, 'sku' => $r->sku, 'there' => Doc::qty($r->qty), 'max' => (float) $r->qty,
                'here' => isset($mine[strtolower($r->sku)]) ? Doc::qty($mine[strtolower($r->sku)]->qty ?? 0) : null])->values());
        }
        if ($request->input('kind') === 'early') { // from a delivery note: anything this shop knows, also what is finished here
            $rows = $like(Moves::products($bid)->where('p.enable_stock', 1)->where('p.is_inactive', 0), ['v.sub_sku', 'p.name', 'v.name'])
                ->addSelect(DB::raw('(SELECT SUM(d.qty_available) FROM variation_location_details d WHERE d.variation_id = v.id) as qty'))->orderBy('p.name')->limit(40)->get();

            return response()->json($rows->map(fn ($r) => ['id' => $r->id, 'name' => TradeFigures::name($r), 'sku' => $r->sub_sku, 'here' => Doc::qty($r->qty ?? 0), 'max' => 99999, 'there' => null])->values());
        }
        $rows = $like(Moves::products($bid)->join('variation_location_details as d', 'd.variation_id', '=', 'v.id')->where('p.enable_stock', 1)->where('p.is_inactive', 0)->where('d.qty_available', '>', 0)
            ->where('d.location_id', $loc), ['v.sub_sku', 'p.name', 'v.name'])->addSelect('d.qty_available as qty')->orderBy('p.name')->limit(40)->get();
        $theirs = DB::table('sister_stock')->where('business_id', $bid)->where('ref', $ref)->whereIn('sku', $rows->pluck('sub_sku'))->pluck('qty', 'sku')->mapWithKeys(fn ($v, $k) => [strtolower($k) => $v]);

        return response()->json($rows->map(fn ($r) => ['id' => $r->id, 'name' => TradeFigures::name($r), 'sku' => $r->sub_sku, 'here' => Doc::qty($r->qty), 'max' => (float) $r->qty,
            'there' => isset($theirs[strtolower($r->sub_sku)]) ? Doc::qty($theirs[strtolower($r->sub_sku)]) : null])->values());
    }

    public function advice()
    {
        $bid = $this->bid('stock_transfer.create');
        $out = [];
        foreach (Advice::for($bid) as $a) {
            $vid = $a['kind'] === 'asleep' ? Moves::products($bid)->where('v.sub_sku', $a['sku'])->value('v.id') : null;
            $out[] = ['text' => SisterStock::words($a),
                'button' => __($a['kind'] === 'asleep' ? 'shopmoves.adv_offer' : 'shopmoves.adv_ask', ['n' => $a['n']]), 'kind' => $a['kind'] === 'asleep' ? 'send' : 'ask', 'ref' => $a['ref'], 'name' => $a['item'], 'sku' => $a['sku'],
                'id' => $vid ?: $a['sku'], 'n' => $a['n'], 'max' => (float) ($a['kind'] === 'asleep' ? $a['left'] : $a['have']), 'icon' => $a['kind'] === 'asleep' ? 'fa-bed' : 'fa-exclamation-circle'];
        }

        return response()->json($out);
    }

    // ------------------------------------------------------------------ the actions

    private function answer(int $bid, callable $do, string $ok)
    {
        try {
            $m = $do();

            return response()->json(['ok' => true, 'msg' => __($ok, ['shop' => $m->sister_name]), 'html' => $this->html($bid)]);
        } catch (MoveRefused $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage(), 'html' => $this->html($bid)]);
        } catch (\App\Exceptions\PurchaseSellMismatch $e) { // stock, or an inventory count under way: said in its own words
            return response()->json(['ok' => false, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            if ($e instanceof \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface || $e instanceof \Illuminate\Database\Eloquent\ModelNotFoundException) {
                throw $e;
            }
            \Log::emergency('Between shops: '.$e->getFile().':'.$e->getLine().' '.$e->getMessage());

            return response()->json(['ok' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /** The only place of a shop, or the one chosen. */
    private function place(Request $request, int $bid): int
    {
        $places = array_keys(BusinessLocation::forDropdown($bid)->toArray());

        return count($places) === 1 ? (int) $places[0] : (int) $request->input('location_id');
    }

    public function store(Request $request, Moves $moves)
    {
        $bid = $this->bid('stock_transfer.create');
        $items = array_slice((array) $request->input('items'), 0, 200);
        $user = auth()->user();
        $loc = $this->place($request, $bid);
        $ref = (string) $request->input('ref');
        $note = (string) $request->input('note');
        if ($request->input('kind') === 'ask') {
            $rows = array_map(fn ($i) => ['sku' => (string) ($i['id'] ?? ''), 'qty' => (float) ($i['qty'] ?? 0)], $items);

            return $this->answer($bid, fn () => $moves->ask($bid, $user, $loc, $ref, $rows, $note), 'shopmoves.ok_asked');
        }
        $qty = [];
        foreach ($items as $i) {
            $qty[(int) ($i['id'] ?? 0)] = (float) ($i['qty'] ?? 0);
        }

        return $this->answer($bid, fn () => $moves->send($bid, $user, $loc, $ref, $qty, $note), 'shopmoves.ok_sent');
    }

    /** The truck is here, the message is not: the goods enter from the code of the delivery note. */
    public function early(Request $request, Moves $moves)
    {
        $bid = $this->bid('stock_transfer.update');
        $qty = [];
        foreach (array_slice((array) $request->input('items'), 0, 200) as $i) {
            $qty[(int) ($i['id'] ?? 0)] = (float) ($i['qty'] ?? 0);
        }

        return $this->answer($bid, fn () => $moves->early($bid, auth()->user(), $this->place($request, $bid), (string) $request->input('ref'), (string) $request->input('code'), $qty, (string) $request->input('note')), 'shopmoves.ok_early');
    }

    public function forget(Moves $moves, $id)
    {
        $bid = $this->bid('stock_transfer.update');

        return $this->answer($bid, fn () => $moves->forgetEarly($this->move($bid, $id), auth()->user()), 'shopmoves.ok_forgotten');
    }

    /** The delivery note that goes with the truck: quantities and its number, never a price. */
    public function note($id)
    {
        $bid = $this->bid();
        $m = $this->move($bid, $id);
        abort_unless($m->direction === 'out' && in_array($m->state, ['sent', 'received'], true), 404);

        return view('shop_moves.note', ['m' => $m, 'from' => session('business.name'), 'place' => BusinessLocation::where('business_id', $bid)->find($m->location_id),
            'who' => trim((string) \App\User::where('id', Transaction::where('id', $m->transaction_id)->value('created_by'))->selectRaw("CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')) n")->value('n'))]);
    }

    /** The same, as a message for the driver or the shop. */
    public static function noteText(SisterMove $m): string
    {
        return __('shopmoves.note_no', ['code' => $m->number()])."\n".session('business.name').' → '.$m->sister_name.(! empty($m->to_place['name']) ? ' ('.$m->to_place['name'].')' : '').' · '.optional($m->sent_at)->format('d/m/Y H:i')."\n"
            .implode("\n", array_map(fn ($l) => '• '.Doc::qty($l['qty']).' × '.$l['name'], (array) $m->lines)).($m->note ? "\n".$m->note : '');
    }

    public function sendAsked(Request $request, Moves $moves, $id)
    {
        $bid = $this->bid('stock_transfer.update');

        return $this->answer($bid, fn () => $moves->answer($this->move($bid, $id), auth()->user(), $this->place($request, $bid), array_map('floatval', $this->bySku($request, 'qty')), (string) $request->input('note')), 'shopmoves.ok_sent');
    }

    public function refuse(Request $request, Moves $moves, $id)
    {
        $bid = $this->bid('stock_transfer.update');

        return $this->answer($bid, fn () => $moves->refuse($this->move($bid, $id), auth()->user(), (string) $request->input('note')), 'shopmoves.ok_refused');
    }

    public function receive(Request $request, Moves $moves, $id)
    {
        $bid = $this->bid('stock_transfer.update');
        $same = array_keys(array_filter($this->bySku($request, 'same')));

        return $this->answer($bid, fn () => $moves->receive($this->move($bid, $id), auth()->user(), $this->place($request, $bid), $this->bySku($request, 'qty'), (string) $request->input('note'), $this->bySku($request, 'price'),
            array_map('strval', $same), $this->bySku($request, 'match')), 'shopmoves.ok_received');
    }

    public function cancel(Moves $moves, $id)
    {
        $bid = $this->bid('stock_transfer.create');

        return $this->answer($bid, fn () => $moves->cancel($this->move($bid, $id), auth()->user()), 'shopmoves.ok_cancelled');
    }

    /** A refusal, or goods lost on the road: read here, the bubble no longer says it. */
    public function seen($id)
    {
        $bid = $this->bid();
        $this->move($bid, $id)->update(['seen_at' => now()]);

        return response()->json(['ok' => true, 'html' => $this->html($bid)]);
    }

    /** [{sku, <field>}] as [sku => value]: a code may hold a dot, which a form field name cannot. */
    private function bySku(Request $request, string $field): array
    {
        $out = [];
        foreach (array_slice((array) $request->input('lines'), 0, 300) as $l) {
            if (isset($l['sku']) && array_key_exists($field, $l) && $l[$field] !== null && $l[$field] !== '') {
                $out[(string) $l['sku']] = $l[$field];
            }
        }

        return $out;
    }
}
