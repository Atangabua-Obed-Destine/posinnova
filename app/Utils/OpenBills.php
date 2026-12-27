<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\Events\SellCreatedOrModified;
use App\Events\TransactionPaymentAdded;
use App\Exceptions\OpenBillException;
use App\OpenBillEvent;
use App\Restaurant\ResTable;
use App\Transaction;
use App\TransactionPayment;
use App\TransactionSellLine;
use App\Unit;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Open bills at the till (bars, restaurants): the customer orders, eats and drinks, orders again, and pays when leaving.
 *
 * A bill is an ordinary sale that waits (is_suspend = 1): the goods leave the stock when they are served, not when they
 * are paid. What this adds is the way to use it: a name or a table, a new round put on it from the till without opening
 * it again, items taken off with a reason, moved to another bill, the bill printed, paid at once or in parts, or put on a
 * customer's account. Every round and every item taken off is kept with who and when (open_bill_events).
 *
 * Money, stock and register go through the same functions as an ordinary sale.
 */
class OpenBills
{
    /** The person who put items on a bill may take them off again for so many minutes, while the bill was not printed. */
    const FREE_MINUTES = 5;

    const REASONS = ['mistake', 'returned', 'none_left', 'other'];

    const TINY = 0.001;

    private static array $settings = [];

    // ------------------------------------------------------------------ settings and rights

    /** on: this business uses open bills (restaurants and bars unless they switched it off); own: a waiter sees only their bills; ticket: a paper for each round. */
    public static function settings($business_id): array
    {
        $business_id = (int) $business_id;
        if (! isset(self::$settings[$business_id])) {
            $b = Business::find($business_id);
            $s = $b ? (json_decode($b->pos_settings ?? '', true) ?: []) : [];
            self::$settings[$business_id] = [
                'on' => $b && (isset($s['open_bills']) ? ! empty($s['open_bills']) : BusinessTypes::of($b) === 'restaurant'),
                'own' => ! empty($s['open_bills_own']),
                'ticket' => ! empty($s['open_bills_ticket']),
                'pos' => $s,
            ];
        }

        return self::$settings[$business_id];
    }

    public static function forget(): void
    {
        self::$settings = [];
    }

    public static function on($business_id = null): bool
    {
        return self::settings($business_id ?: session('user.business_id'))['on'];
    }

    private static function admin($u): bool
    {
        return $u->can('superadmin') || $u->can('admin');
    }

    /** Who may put orders on a bill: who sells at the till, unless suspending a sale is closed to them. */
    public static function mayUse($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && $u->can('sell.create') && (! Gate::forUser($u)->check('disable_suspend_sale') || self::admin($u));
    }

    /** Who may take the money: who has a payment button at the till. */
    public static function mayPay($u = null): bool
    {
        $u = $u ?: auth()->user();
        if (! $u || ! $u->can('sell.create')) {
            return false;
        }
        $s = self::settings($u->business_id)['pos'];
        foreach (['disable_pay_checkout', 'disable_express_checkout'] as $k) {
            if (empty($s[$k]) && (! Gate::forUser($u)->check($k) || self::admin($u))) {
                return true;
            }
        }

        return false;
    }

    /** Who may let a customer leave without paying. */
    public static function mayLater($u = null): bool
    {
        $u = $u ?: auth()->user();

        return self::mayPay($u) && empty(self::settings($u->business_id)['pos']['disable_credit_sale_button']) && (! Gate::forUser($u)->check('disable_credit_sale') || self::admin($u));
    }

    /** Who may take anything off at any time, and cancel a bill. */
    public static function mayTakeOff($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ($u->can('sell.update') || $u->can('sell.delete'));
    }

    // ------------------------------------------------------------------ the bills

    private static function seen(int $business_id, $u)
    {
        $places = $u->permitted_locations($business_id);

        return Transaction::where('transactions.business_id', $business_id)->where('type', 'sell')->whereNull('sub_type')
            ->when($places !== 'all', fn ($q) => $q->whereIn('transactions.location_id', $places))
            ->when(self::settings($business_id)['own'] && ! self::mayTakeOff($u), fn ($q) => $q->where(fn ($w) => $w->where('transactions.created_by', $u->id)->orWhere('transactions.res_waiter_id', $u->id)));
    }

    private static function open(int $business_id, $u)
    {
        return self::seen($business_id, $u)->where('status', 'final')->where('is_suspend', 1);
    }

    public static function count(int $business_id, $u, ?int $location_id = null): int
    {
        return self::open($business_id, $u)->when($location_id, fn ($q) => $q->where('transactions.location_id', $location_id))->count();
    }

    /** The bill, locked until the end of what is being done to it. */
    private static function lock(int $business_id, int $id, $u): Transaction
    {
        $t = self::seen($business_id, $u)->where('transactions.id', $id)->lockForUpdate()->first();
        if (! $t || $t->status !== 'final') {
            throw new OpenBillException(__('openbills.e_gone'));
        }
        if (! $t->is_suspend) {
            throw new OpenBillException(__($t->payment_status === 'paid' ? 'openbills.e_paid' : 'openbills.e_closed', ['bill' => self::title($t), 'no' => $t->invoice_no]));
        }
        if (Transaction::where('return_parent_id', $t->id)->exists()) {
            throw new OpenBillException(__('lang_v1.return_exist'));
        }
        AuditTrail::remember($t);

        return $t;
    }

    /** Whose bill it is, in words: the name given, the customer, the table, else its number. */
    public static function title(Transaction $t): string
    {
        return self::who($t) ?: (optional($t->table)->name ?: (trim((string) $t->additional_notes) ?: '#'.$t->invoice_no));
    }

    private static function who(Transaction $t): ?string
    {
        $c = $t->contact;
        if ($c && ! $c->is_default) {
            return trim($c->name) ?: null;
        }

        return trim((string) $t->walk_in_customer_name) ?: null;
    }

    /** The name with the table, for a paper or a list kept later. */
    public static function fullTitle(Transaction $t): string
    {
        $table = optional($t->table)->name;
        $title = self::title($t);

        return $table && $table !== $title ? $title.' · '.$table : $title;
    }

    public static function paid($t): float
    {
        return round((float) TransactionPayment::where('transaction_id', is_object($t) ? $t->id : $t)->selectRaw('COALESCE(SUM(IF(is_return = 1, -amount, amount)), 0) s')->value('s'), 4);
    }

    private static function when($at): string
    {
        $at = Carbon::parse($at);
        $hour = $at->format(session('business.time_format') == 12 ? 'h:i A' : 'H:i');
        if ($at->isToday()) {
            return $hour;
        }

        return $at->isYesterday() ? __('openbills.yesterday', ['time' => $hour]) : $at->format('d/m').' '.$hour;
    }

    /** The name and the quantity of a line as it was sold (a crate stays a crate). */
    private static function asSold(TransactionSellLine $l): array
    {
        $x = $l->sub_unit_id ? (float) (optional(Unit::find($l->sub_unit_id))->base_unit_multiplier ?: 1) : 1;
        $p = $l->product;
        $v = $l->variations;
        $name = $p ? trim($p->name.($v && $v->name !== 'DUMMY' ? ' '.$v->name : '')) : '?';
        if ($p && $p->sku === PhoneShop::ANY) {
            $name = trim((string) $l->sell_line_note) ?: $name;
        }

        return ['id' => (int) $l->id, 'n' => $name, 'q' => round($l->quantity / $x, 3), 'u' => round($l->unit_price_inc_tax * $x, 4), 't' => round($l->quantity * $l->unit_price_inc_tax, 4), 'x' => $x];
    }

    private static function q(float $q): string
    {
        return rtrim(rtrim(number_format($q, 3, '.', ''), '0'), '.');
    }

    /** The bills waiting at a place, the last one served first. */
    public static function board(int $business_id, $u, ?int $location_id = null): array
    {
        $bills = self::open($business_id, $u)->when($location_id, fn ($q) => $q->where('transactions.location_id', $location_id))
            ->with(['contact', 'table', 'sell_lines' => fn ($q) => $q->whereNull('parent_sell_line_id')->with(['product', 'variations'])])->orderByDesc('transactions.updated_at')->limit(300)->get();
        $ids = $bills->pluck('id')->all();
        $paid = TransactionPayment::whereIn('transaction_id', $ids)->groupBy('transaction_id')->selectRaw('transaction_id, SUM(IF(is_return = 1, -amount, amount)) s')->pluck('s', 'transaction_id');
        $printed = OpenBillEvent::whereIn('transaction_id', $ids)->where('kind', 'print')->groupBy('transaction_id')->selectRaw('transaction_id, MAX(created_at) s')->pluck('s', 'transaction_id');
        $by = \App\User::whereIn('id', $bills->pluck('created_by')->unique())->get()->keyBy('id');

        return $bills->map(function ($t) use ($paid, $printed, $by, $u) {
            $items = [];
            foreach ($t->sell_lines as $l) {
                $s = self::asSold($l);
                $items[$s['n']] = ($items[$s['n']] ?? 0) + $s['q'];
            }
            $last = $t->sell_lines->max('created_at');
            $total = (float) $t->final_total;
            $p = (float) ($paid[$t->id] ?? 0);

            return ['id' => (int) $t->id, 'title' => self::title($t), 'name' => (string) self::who($t), 'table' => (string) optional($t->table)->name, 'no' => $t->invoice_no,
                'total' => $total, 'paid' => $p, 'left' => max(0, round($total - $p, 4)), 'since' => self::when($t->created_at), 'by' => trim((string) optional($by->get($t->created_by))->first_name),
                'mine' => (int) $t->created_by === (int) $u->id, 'old' => Carbon::parse($t->created_at)->lt(now()->subHours(12)), 'printed' => isset($printed[$t->id]) && (! $last || $last <= $printed[$t->id]),
                'items' => collect($items)->map(fn ($q, $n) => self::q($q).' '.$n)->take(6)->implode(', ').(count($items) > 6 ? '…' : ''), ];
        })->all();
    }

    /** One bill: its rounds, what was paid, what may be done. */
    public static function card(int $business_id, $u, int $id): array
    {
        $t = self::seen($business_id, $u)->with(['contact', 'table'])->find($id);
        if (! $t || $t->status !== 'final' || ! $t->is_suspend) {
            throw new OpenBillException($t && $t->status === 'final' ? __($t->payment_status === 'paid' ? 'openbills.e_paid' : 'openbills.e_closed', ['bill' => self::title($t), 'no' => $t->invoice_no]) : __('openbills.e_gone'));
        }
        $lines = $t->sell_lines()->whereNull('parent_sell_line_id')->with(['product', 'variations', 'modifiers.product', 'modifiers.variations'])->orderBy('id')->get()->keyBy('id');
        $events = OpenBillEvent::where('transaction_id', $t->id)->with('user')->orderBy('id')->get();
        $any = self::mayTakeOff($u);
        $of = [];
        foreach ($events as $e) {
            foreach (in_array($e->kind, ['open', 'add', 'in'], true) ? ($e->items ?: []) : [] as $x) {
                $of[$x['id']] = $e->id;
            }
        }
        $rounds = [];
        foreach ($lines as $l) {
            $e = isset($of[$l->id]) ? $events->firstWhere('id', $of[$l->id]) : null;
            $k = $e ? 'e'.$e->id : 't'.Carbon::parse($l->created_at)->format('YmdHi');
            $rounds[$k] ??= ['at' => (string) ($e ? $e->created_at : $l->created_at), 'time' => self::when($e ? $e->created_at : $l->created_at), 'who' => $e ? trim((string) optional($e->user)->first_name) : '',
                'moved' => $e && $e->kind === 'in', 'lines' => [], ];
            $s = self::asSold($l);
            $s['note'] = $l->product && $l->product->sku === PhoneShop::ANY ? '' : trim((string) $l->sell_line_note);
            $s['with'] = $l->modifiers->map(fn ($m) => trim(($m->variations->name ?? '').((float) $m->unit_price_inc_tax ? ' +'.(new Util())->num_f($m->quantity * $m->unit_price_inc_tax) : '')))->implode(', ');
            $s['off'] = $any || self::free($e, $u, $events);
            $rounds[$k]['lines'][] = $s;
        }
        usort($rounds, fn ($a, $b) => strcmp($a['at'], $b['at']));
        $types = (new Util())->payment_types($t->location_id, true, $business_id);
        $paid = self::paid($t);
        $said = $events->filter(fn ($e) => in_array($e->kind, ['off', 'out', 'print', 'name', 'edit'], true))->map(fn ($e) => ['time' => self::when($e->created_at), 'text' => self::say($e)])->values()->all();
        $sub = (float) $t->total_before_tax;

        return ['id' => (int) $t->id, 'title' => self::title($t), 'name' => (string) $t->walk_in_customer_name, 'customer' => $t->contact && ! $t->contact->is_default ? $t->contact->name : '', 'phone' => $t->contact && ! $t->contact->is_default ? (string) $t->contact->mobile : '',
            'table' => (string) optional($t->table)->name, 'table_id' => (int) $t->res_table_id, 'no' => $t->invoice_no, 'since' => self::when($t->created_at), 'by' => trim((string) optional(\App\User::find($t->created_by))->first_name),
            'note' => trim((string) $t->additional_notes), 'sub' => $sub, 'extra' => round((float) $t->final_total - $sub, 4), 'total' => (float) $t->final_total, 'paid' => $paid, 'left' => max(0, round((float) $t->final_total - $paid, 4)),
            'rounds' => array_values($rounds), 'story' => $said,
            'payments' => TransactionPayment::where('transaction_id', $t->id)->orderBy('id')->get()->map(fn ($p) => ['time' => self::when($p->created_at), 'how' => $types[$p->method] ?? $p->method, 'amount' => ($p->is_return ? -1 : 1) * (float) $p->amount])->all(),
            'can' => ['pay' => self::mayPay($u), 'later' => self::mayLater($u), 'cancel' => $any && $paid < self::TINY, 'till' => $u->can('sell.update'), 'print' => $u->can('print_invoice')], ];
    }

    /** An event in words, for the bill and for the page of what was taken off. */
    public static function say(OpenBillEvent $e): string
    {
        $items = collect($e->items ?: [])->map(fn ($x) => self::q((float) $x['q']).' '.$x['n'])->implode(', ');
        $who = trim((string) optional($e->user)->first_name);
        $why = $e->reason ? __('openbills.r_'.$e->reason) : '';
        if ($e->note) {
            $why = $e->reason === 'other' ? $e->note : trim($why.': '.$e->note, ': ');
        }

        return __('openbills.s_'.$e->kind, ['items' => $items, 'who' => $who, 'why' => $why, 'note' => $e->note, 'bill' => $e->note]);
    }

    /** Put on by the same person a few minutes ago, and the customer has not been given the paper since. */
    private static function free(?OpenBillEvent $e, $u, $events): bool
    {
        return $e && in_array($e->kind, ['open', 'add'], true) && (int) $e->user_id === (int) $u->id && $e->created_at->gt(now()->subMinutes(self::FREE_MINUTES))
            && ! $events->contains(fn ($x) => $x->kind === 'print' && $x->id > $e->id);
    }

    private static function note(Transaction $t, $user_id, string $kind, array $items = [], array $more = []): OpenBillEvent
    {
        return OpenBillEvent::create($more + ['business_id' => $t->business_id, 'location_id' => $t->location_id, 'transaction_id' => $t->id, 'user_id' => $user_id, 'kind' => $kind,
            'items' => $items ?: null, 'amount' => round(array_sum(array_column($items, 't')), 4), 'bill' => mb_substr(self::fullTitle($t), 0, 191), 'invoice_no' => $t->invoice_no, ]);
    }

    // ------------------------------------------------------------------ orders put on a bill from the till

    /** A new bill needs something to find it by. */
    public static function nameRefusal(array $input): ?string
    {
        $walkin = Contact::where('id', $input['contact_id'] ?? 0)->value('is_default');
        if ($walkin && blank($input['walk_in_customer_name'] ?? null) && empty($input['res_table_id']) && blank($input['additional_notes'] ?? null)) {
            return __('openbills.e_name');
        }

        return null;
    }

    /** A sale was saved as a new bill (SellPosController@store, or a draft opened and kept as a bill). */
    public static function opened(Transaction $t, $user_id): OpenBillEvent
    {
        $t->unsetRelations();
        $items = $t->sell_lines()->whereNull('parent_sell_line_id')->with(['product', 'variations'])->orderBy('id')->get()->map(fn ($l) => self::asSold($l))->all();

        return self::note($t, $user_id, 'open', $items, ['amount' => (float) $t->final_total]);
    }

    /** What the till is told when a round is on a bill. */
    public static function tillAnswer(Transaction $t, OpenBillEvent $e): array
    {
        $new = $e->kind === 'open';
        $out = ['success' => 1, 'msg' => __($new ? 'openbills.ok_open' : 'openbills.ok_add', ['bill' => self::fullTitle($t), 'total' => (new Util())->num_f($t->final_total, true)]), 'receipt' => '', 'invoice_no' => $t->invoice_no,
            'open_bill' => ['id' => (int) $t->id, 'title' => self::title($t), 'event' => (int) $e->id, 'total' => (float) $t->final_total], ];
        if (self::settings($t->business_id)['ticket']) {
            $out['receipt'] = ['is_enabled' => true, 'print_type' => 'browser', 'printer_config' => [], 'data' => [], 'print_title' => $t->invoice_no,
                'html_content' => view('open_bills.ticket', ['t' => $t, 'e' => $e, 'lines' => $t->sell_lines()->whereIn('id', array_column($e->items ?: [], 'id'))->with(['product', 'variations', 'modifiers.variations'])->get()->map(fn ($l) => self::asSold($l) + ['note' => $l->sell_line_note, 'with' => $l->modifiers->map(fn ($m) => $m->variations->name ?? '')->implode(', ')])])->render(), ];
        }

        return $out;
    }

    /** The same round sent again (the answer was lost on the way): nothing is added twice. */
    public static function replay(int $business_id, string $key): ?array
    {
        $e = $key === '' ? null : OpenBillEvent::where('business_id', $business_id)->where('idempotency_key', $key)->first();
        $t = $e ? Transaction::where('business_id', $business_id)->find($e->transaction_id) : null;

        return $t ? array_merge(self::tillAnswer($t, $e), ['duplicate_submission' => true, 'final_total' => (float) $e->amount]) : null;
    }

    /**
     * The cart of the till goes on a bill that is open already. The caller (SellPosController@store) has checked the cart
     * as it checks any sale. Only new lines are written: what others put on the bill is never touched.
     */
    public static function add(Request $request, array $input, int $business_id, $u): array
    {
        $key = mb_substr(trim((string) $request->input('idempotency_key')), 0, 64);
        if ($done = self::replay($business_id, $key)) {
            return $done;
        }
        $tu = new TransactionUtil();
        $pu = new ProductUtil();
        $products = array_map(function ($p) {
            unset($p['transaction_sell_lines_id'], $p['so_line_id']); // new lines only

            return $p;
        }, array_values((array) ($input['products'] ?? [])));
        $level = DB::transactionLevel();
        try {
            if (! self::on($business_id) || ! self::mayUse($u)) {
                throw new OpenBillException(__('openbills.e_right'));
            }
            foreach (['channel_order_id', 'shop_order_id', 'hotel_charge_reservation_id', 'prescription_consultation_id', 'ward_dispense_admission_id', 'sales_order_ids'] as $k) {
                if (! empty($input[$k])) {
                    throw new OpenBillException(__('openbills.e_own_sale'));
                }
            }
            if (! $products) {
                throw new OpenBillException(__('lang_v1.no_products_added'));
            }
            StockLinks::begin($products, [(int) $request->input('open_bill_id')]);
            $t = self::lock($business_id, (int) $request->input('open_bill_id'), $u);
            if ((int) ($input['location_id'] ?? 0) !== (int) $t->location_id) {
                throw new OpenBillException(__('openbills.e_place', ['place' => optional(BusinessLocation::find($t->location_id))->name]));
            }
            // a discount or a charge typed on this cart would be lost: it belongs to the whole bill
            $sent = $pu->num_uf($input['final_total'] ?? 0);
            $step = max(1, (float) (self::settings($business_id)['pos']['amount_rounding_method'] ?? 0));
            $plain = $pu->calculateInvoiceTotal($products, $input['tax_rate_id'] ?? null, ['discount_type' => 'fixed', 'discount_amount' => 0])['final_total'];
            $like = $t->discount_type === 'percentage' ? $pu->calculateInvoiceTotal($products, $input['tax_rate_id'] ?? null, ['discount_type' => 'percentage', 'discount_amount' => $pu->num_f($t->discount_amount, false, null, true)])['final_total'] : $plain;
            if (! empty($input['final_total']) && abs($sent - $plain) > $step && abs($sent - $like) > $step) {
                throw new OpenBillException(__('openbills.e_discount'));
            }
            $before = $t->replicate();
            $last = (int) TransactionSellLine::where('transaction_id', $t->id)->max('id');
            $tu->createOrUpdateSellLines($t, $products, $t->location_id, false, null, [], true, true);
            foreach ($products as $p) {
                $at = ! empty($p['location_id']) ? (int) $p['location_id'] : (int) $t->location_id;
                if (! empty($p['enable_stock'])) {
                    $pu->decreaseProductQuantity($p['product_id'], $p['variation_id'], $at, $pu->lineQuantity($p));
                }
                if (($p['product_type'] ?? '') === 'combo') {
                    $pu->decreaseProductQuantityCombo($p['combo'] ?? [], $at);
                }
            }
            $new = TransactionSellLine::where('transaction_id', $t->id)->where('id', '>', $last)->with(['product', 'variations'])->orderBy('id')->get();
            $tu->mapPurchaseSell(self::books($t), $new, 'purchase');
            // the kitchen sees the bill again, with only the new dishes to make
            if ($t->res_order_status === 'served') {
                TransactionSellLine::where('transaction_id', $t->id)->where('id', '<=', $last)->update(['res_line_order_status' => 'served']);
                $t->res_order_status = null;
            }
            if (! empty($input['is_kitchen_order'])) {
                $t->is_kitchen_order = 1;
            }
            self::recalc($t);
            $e = self::note($t, $u->id, 'add', $new->whereNull('parent_sell_line_id')->map(fn ($l) => self::asSold($l))->values()->all(),
                ['idempotency_key' => $key ?: null, 'amount' => round((float) $t->final_total - (float) $before->final_total, 4)]);
            $tu->activityLog($t, 'edited', $before, ['update_note' => __('openbills.log_add', ['bill' => self::fullTitle($t)])]);
            DB::commit();
        } catch (\Throwable $x) {
            if (DB::transactionLevel() > $level) {
                DB::rollBack();
            }
            if ($x instanceof \Illuminate\Database\QueryException && str_contains($x->getMessage(), 'open_bill_events_key_unique') && $done = self::replay($business_id, $key)) {
                return $done; // the same round sent twice at the same moment: the first one is on the bill
            }

            return ['success' => 0, 'msg' => self::words($x)];
        }
        SellCreatedOrModified::dispatch($t);

        return self::tillAnswer($t, $e);
    }

    // ------------------------------------------------------------------ the money of the bill

    private static function books(Transaction $t): array
    {
        $b = Business::find($t->business_id);

        return ['id' => $t->business_id, 'accounting_method' => $b->accounting_method, 'location_id' => $t->location_id, 'pos_settings' => json_decode($b->pos_settings ?? '', true) ?: []];
    }

    /** The totals follow the lines; the discount (in %), the tax and any charge written on the bill stay as they were given. */
    private static function recalc(Transaction $t): void
    {
        $off = fn ($sub) => $t->discount_type === 'percentage' ? $sub * (float) $t->discount_amount / 100 : min((float) $t->discount_amount, $sub);
        $was = (float) $t->total_before_tax;
        $charges = round((float) $t->final_total - (float) $t->round_off_amount - ($was - $off($was) + (float) $t->tax_amount), 4);
        $sub = (float) TransactionSellLine::where('transaction_id', $t->id)->where('children_type', '!=', 'combo')->selectRaw('COALESCE(SUM(quantity * unit_price_inc_tax), 0) s')->value('s');
        $rate = $t->tax_id ? (float) \App\TaxRate::where('id', $t->tax_id)->value('amount') : 0;
        $tax = $rate / 100 * ($sub - $off($sub));
        $total = $sub - $off($sub) + $tax + (abs($charges) < 0.01 ? 0 : $charges);
        $step = (float) (self::settings($t->business_id)['pos']['amount_rounding_method'] ?? 0);
        $round = $step > 0 ? round($total / $step) * $step : $total;

        $t->total_before_tax = round($sub, 4);
        $t->tax_amount = round($tax, 4);
        $t->round_off_amount = round($round - $total, 4);
        $t->final_total = round($round, 4);
        $paid = self::paid($t);
        if ($paid > $t->final_total + 0.01) {
            throw new OpenBillException(__('openbills.e_paid_more', ['paid' => (new Util())->num_f($paid, true)]));
        }
        $tu = new TransactionUtil();
        if (session('business.enable_rp') == 1) {
            $points = $tu->calculateRewardPoints($t->business_id, $t->final_total);
            $tu->updateCustomerRewardPoints($t->contact_id, $points, $t->rp_earned, $t->rp_redeemed, $t->rp_redeemed);
            $t->rp_earned = $points;
        }
        $t->payment_status = $paid > 0.0001 ? ($t->final_total - $paid > 0.001 ? 'partial' : 'paid') : 'due';
        $t->save();
        $t->unsetRelations();
    }

    /** What went wrong, in words; anything unexpected is written in the log. */
    public static function words(\Throwable $x): string
    {
        if ($x instanceof OpenBillException || $x instanceof \App\Exceptions\PurchaseSellMismatch || $x instanceof \App\Exceptions\RefusedEntry) {
            return $x->getMessage();
        }
        \Log::emergency('Open bill: '.$x->getMessage().' '.$x->getFile().':'.$x->getLine());

        return __('messages.something_went_wrong');
    }

    /** Does something to a bill, alone, all or nothing. $also: the other bills touched. */
    private static function doing(int $business_id, int $id, $u, callable $do, array $also = [])
    {
        StockLinks::begin([], array_merge([$id], $also));
        try {
            $out = $do(self::lock($business_id, $id, $u));
            DB::commit();

            return $out;
        } catch (\Throwable $x) {
            DB::rollBack();
            throw $x;
        }
    }

    /** The bill has nothing on it any more: the sale goes, as a deleted sale does. */
    private static function close(Transaction $t): void
    {
        $r = (new TransactionUtil())->deleteSale($t->business_id, $t->id);
        if (empty($r['success'])) {
            throw new OpenBillException($r['msg'] ?? __('messages.something_went_wrong'));
        }
    }

    // ------------------------------------------------------------------ taken off, moved, renamed

    /** The lines of a dish: itself, what it is made of, its extras. */
    private static function group(Transaction $t, int $line_id): array
    {
        $root = $t->sell_lines()->whereNull('parent_sell_line_id')->with(['product', 'variations'])->find($line_id);
        if (! $root) {
            throw new OpenBillException(__('openbills.e_line'));
        }

        return [$root, $t->sell_lines()->where('parent_sell_line_id', $root->id)->get()];
    }

    /** How much of a line: the whole when nothing is said. Given as sold (crates), answered in the product's own unit. */
    private static function part(TransactionSellLine $root, $q): float
    {
        $s = self::asSold($root);
        $q = $q === null || $q === '' ? $s['q'] : (float) str_replace(',', '.', (string) $q);
        if ($q <= 0 || $q > $s['q'] + self::TINY) {
            throw new OpenBillException(__('openbills.e_qty', ['item' => $s['n'], 'max' => self::q($s['q'])]));
        }

        return min($root->quantity, round($q * $s['x'], 4));
    }

    private static function remove(Transaction $t, TransactionSellLine $root, $children, float $q): void
    {
        $all = $children->prepend($root);
        if ($q >= $root->quantity - self::TINY) {
            $ids = $all->pluck('id')->all();
            (new TransactionUtil())->deleteSellLines($ids, $t->location_id); // back on the shelf
            StockLinks::release($ids);

            return;
        }
        $part = $q / $root->quantity;
        foreach ($all as $l) {
            $n = round($l->quantity * $part, 4);
            (new ProductUtil())->updateProductQuantity(StockBook::lineAt($l, $t->location_id), $l->product_id, $l->variation_id, $n, 0, null, false);
            StockLinks::giveBack($l->id, $n);
            $l->quantity = round($l->quantity - $n, 4);
            $l->save();
        }
    }

    /** An item is taken off. Goods go back to the stock. */
    public static function takeOff(int $business_id, $u, int $id, array $in): array
    {
        $reason = in_array($in['reason'] ?? '', self::REASONS, true) ? $in['reason'] : null;
        $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 191);
        if (! $reason) {
            throw new OpenBillException(__('openbills.e_reason'));
        }
        if ($reason === 'other' && mb_strlen($note) < 3) {
            throw new OpenBillException(__('openbills.e_reason_words'));
        }

        return self::doing($business_id, $id, $u, function (Transaction $t) use ($u, $in, $reason, $note) {
            [$root, $children] = self::group($t, (int) ($in['line'] ?? 0));
            if (! self::mayTakeOff($u)) {
                $events = OpenBillEvent::where('transaction_id', $t->id)->orderBy('id')->get();
                $e = $events->filter(fn ($e) => in_array($e->kind, ['open', 'add', 'in'], true) && in_array($root->id, array_column($e->items ?: [], 'id')))->last();
                if (! self::free($e, $u, $events)) {
                    throw new OpenBillException(__('openbills.e_off_right', ['n' => self::FREE_MINUTES]));
                }
            }

            return self::off($t, $u, [[$root, $children, self::part($root, $in['q'] ?? null)]], $reason, $note ?: null);
        });
    }

    private static function off(Transaction $t, $u, array $parts, string $reason, ?string $note): array
    {
        $before = $t->replicate();
        $items = [];
        foreach ($parts as [$root, $children, $q]) {
            $s = self::asSold($root);
            $share = $q / $root->quantity;
            $extras = $children->where('children_type', 'modifier')->sum(fn ($m) => $m->quantity * $m->unit_price_inc_tax);
            $items[] = ['q' => round($s['q'] * $share, 3), 't' => round(($s['t'] + $extras) * $share, 4), 'm' => (int) Carbon::parse($root->created_at)->diffInMinutes(now())] + $s;
            self::remove($t, $root, $children, $q);
        }
        $words = __('openbills.log_off', ['bill' => self::fullTitle($t), 'items' => collect($items)->map(fn ($x) => self::q($x['q']).' '.$x['n'])->implode(', '), 'why' => $note && $reason === 'other' ? $note : __('openbills.r_'.$reason)]);
        self::note($t, $u->id, 'off', $items, ['reason' => $reason, 'note' => $note]);
        if (! $t->sell_lines()->exists()) {
            if (self::paid($t) > self::TINY) {
                throw new OpenBillException(__('openbills.e_paid_more', ['paid' => (new Util())->num_f(self::paid($t), true)]));
            }
            self::close($t);

            return ['msg' => __('openbills.ok_off_all'), 'closed' => true];
        }
        self::recalc($t);
        (new TransactionUtil())->activityLog($t, 'edited', $before, ['update_note' => $words]);

        return ['msg' => __('openbills.ok_off')];
    }

    /** "Undo", right after a round went on the wrong bill. */
    public static function undo(int $business_id, $u, int $id, int $event_id): array
    {
        return self::doing($business_id, $id, $u, function (Transaction $t) use ($u, $event_id) {
            $events = OpenBillEvent::where('transaction_id', $t->id)->orderBy('id')->get();
            $e = $events->firstWhere('id', $event_id);
            if (! self::free($e, $u, $events)) {
                throw new OpenBillException(__('openbills.e_undo'));
            }
            $parts = [];
            foreach ($e->items as $x) {
                $root = $t->sell_lines()->with(['product', 'variations'])->find($x['id']);
                if ($root) {
                    $parts[] = [$root, $t->sell_lines()->where('parent_sell_line_id', $root->id)->get(), $root->quantity];
                }
            }
            if (! $parts) {
                throw new OpenBillException(__('openbills.e_undo'));
            }

            return ['msg' => __('openbills.ok_undo', ['bill' => self::title($t)])] + self::off($t, $u, $parts, 'undo', null);
        });
    }

    /** Cancels a whole bill: nothing was paid on it, the goods go back to the stock. */
    public static function cancel(int $business_id, $u, int $id, array $in): array
    {
        if (! self::mayTakeOff($u)) {
            throw new OpenBillException(__('openbills.e_right'));
        }
        $reason = in_array($in['reason'] ?? '', self::REASONS, true) ? $in['reason'] : null;
        $note = mb_substr(trim((string) ($in['note'] ?? '')), 0, 191);
        if (! $reason || ($reason === 'other' && mb_strlen($note) < 3)) {
            throw new OpenBillException(__($reason ? 'openbills.e_reason_words' : 'openbills.e_reason'));
        }

        return self::doing($business_id, $id, $u, function (Transaction $t) use ($u, $reason, $note) {
            if (self::paid($t) > self::TINY) {
                throw new OpenBillException(__('openbills.e_cancel_paid'));
            }
            $items = $t->sell_lines()->whereNull('parent_sell_line_id')->with(['product', 'variations'])->get()->map(fn ($l) => self::asSold($l) + ['m' => (int) Carbon::parse($l->created_at)->diffInMinutes(now())])->all();
            self::note($t, $u->id, 'cancel', $items, ['reason' => $reason, 'note' => $note ?: null, 'amount' => (float) $t->final_total]);
            $title = self::title($t);
            self::close($t);

            return ['msg' => __('openbills.ok_cancel', ['bill' => $title]), 'closed' => true];
        });
    }

    /** Items go to another bill, or to a new one: friends who pay apart, two tables that join. */
    public static function move(int $business_id, $u, int $id, array $in): array
    {
        $to = (int) ($in['to'] ?? 0);
        $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 191);
        $lines = array_filter((array) ($in['lines'] ?? []), fn ($q) => $q !== null && $q !== '' && (float) str_replace(',', '.', $q) > 0);
        if (! $lines) {
            throw new OpenBillException(__('openbills.e_move_none'));
        }
        if ($to === $id || (! $to && $name === '')) {
            throw new OpenBillException(__('openbills.e_move_to'));
        }

        return self::doing($business_id, $id, $u, function (Transaction $t) use ($business_id, $u, $to, $name, $lines) {
            $b = $to ? self::lock($business_id, $to, $u) : self::another($t, $name, $u);
            if ((int) $b->location_id !== (int) $t->location_id) {
                throw new OpenBillException(__('openbills.e_place', ['place' => optional(BusinessLocation::find($b->location_id))->name]));
            }
            [$was_t, $was_b] = [$t->replicate(), $b->replicate()];
            $moved = $fresh = [];
            foreach ($lines as $line_id => $q) {
                [$root, $children] = self::group($t, (int) $line_id);
                $s = self::asSold($root);
                $n = self::part($root, $q);
                $new_id = $root->id;
                if ($n >= $root->quantity - self::TINY) {
                    TransactionSellLine::whereIn('id', $children->pluck('id')->push($root->id))->update(['transaction_id' => $b->id]);
                } else {
                    $share = $n / $root->quantity;
                    $parent = null;
                    foreach ($children->prepend($root) as $l) {
                        $part = round($l->quantity * $share, 4);
                        StockLinks::giveBack($l->id, $part); // taken again below, for the other bill: the stock does not move
                        $copy = $l->replicate();
                        $copy->fill(['transaction_id' => $b->id, 'quantity' => $part, 'parent_sell_line_id' => $parent]);
                        $copy->created_at = $l->created_at;
                        $copy->save();
                        $parent ??= $copy->id;
                        $fresh[] = $copy;
                        $l->quantity = round($l->quantity - $part, 4);
                        $l->save();
                    }
                    $new_id = $parent;
                }
                $moved[] = ['id' => (int) $new_id, 'q' => round($n / $s['x'], 3), 't' => round($n * $root->unit_price_inc_tax, 4)] + $s;
            }
            $tu = new TransactionUtil();
            if ($fresh) {
                $tu->mapPurchaseSell(self::books($b), $fresh, 'purchase');
            }
            self::recalc($b);
            self::note($b, $u->id, 'in', $moved, ['other_id' => $t->id, 'note' => mb_substr(self::fullTitle($t), 0, 191)]);
            self::note($t, $u->id, 'out', $moved, ['other_id' => $b->id, 'note' => mb_substr(self::fullTitle($b), 0, 191)]);
            $words = ['items' => collect($moved)->map(fn ($x) => self::q($x['q']).' '.$x['n'])->implode(', '), 'from' => self::fullTitle($t), 'to' => self::fullTitle($b)];
            $tu->activityLog($b, 'edited', $was_b, ['update_note' => __('openbills.log_move', $words)]);
            $empty = ! $t->sell_lines()->exists();
            if ($empty) {
                if (self::paid($t) > self::TINY) {
                    throw new OpenBillException(__('openbills.e_paid_more', ['paid' => (new Util())->num_f(self::paid($t), true)]));
                }
                self::close($t);
            } else {
                self::recalc($t);
                $tu->activityLog($t, 'edited', $was_t, ['update_note' => __('openbills.log_move', $words)]);
            }

            return ['msg' => __($empty ? 'openbills.ok_join' : 'openbills.ok_move', ['bill' => self::title($b)]), 'closed' => $empty, 'go' => (int) $b->id];
        }, $to ? [$to] : []);
    }

    /** A new, empty bill beside another one, at the same place and under the same terms. */
    private static function another(Transaction $t, string $name, $u): Transaction
    {
        $walkin = Contact::where('business_id', $t->business_id)->where('is_default', 1)->value('id');

        $b = (new TransactionUtil())->createSellTransaction($t->business_id, ['location_id' => $t->location_id, 'status' => 'final', 'contact_id' => $walkin ?: $t->contact_id, 'walk_in_customer_name' => $name,
            'transaction_date' => now()->toDateTimeString(), 'discount_type' => 'percentage', 'discount_amount' => $t->discount_type === 'percentage' ? (float) $t->discount_amount : 0, 'tax_rate_id' => $t->tax_id, 'is_suspend' => 1,
            'final_total' => 0, 'selling_price_group_id' => $t->selling_price_group_id, 'commission_agent' => $t->commission_agent, 'res_table_id' => $t->res_table_id, 'res_waiter_id' => $t->res_waiter_id, 'is_kitchen_order' => $t->is_kitchen_order,
        ], ['total_before_tax' => 0, 'tax' => 0, 'discount' => 0], $u->id, false);
        if (! empty($t->shift)) {
            $b->shift = $t->shift;
            $b->save();
        }
        $b->round_off_amount = $b->round_off_amount ?? 0;
        (new TransactionUtil())->activityLog($b, 'added');

        return $b;
    }

    /** The name or the table is changed. */
    public static function rename(int $business_id, $u, int $id, array $in): array
    {
        return self::doing($business_id, $id, $u, function (Transaction $t) use ($business_id, $u, $in) {
            $was = self::fullTitle($t);
            $before = $t->replicate();
            if ($t->contact && $t->contact->is_default && array_key_exists('name', $in)) {
                $t->walk_in_customer_name = mb_substr(trim((string) $in['name']), 0, 191) ?: null;
            }
            if (array_key_exists('table', $in)) {
                $table = (int) $in['table'];
                $t->res_table_id = $table && ResTable::where('business_id', $business_id)->where('location_id', $t->location_id)->where('id', $table)->exists() ? $table : null;
            }
            $t->unsetRelation('table');
            if (! self::who($t) && ! $t->res_table_id) {
                throw new OpenBillException(__('openbills.e_name'));
            }
            $t->save();
            if ($was !== self::fullTitle($t)) {
                self::note($t, $u->id, 'name', [], ['note' => mb_substr($was, 0, 191)]);
                (new TransactionUtil())->activityLog($t, 'edited', $before, ['update_note' => __('openbills.log_name', ['from' => $was, 'to' => self::fullTitle($t)])]);
            }

            return ['msg' => __('openbills.ok_name')];
        });
    }

    /** The paper was printed for the customer: from now on nothing comes off without the right to do it. */
    public static function printed(Transaction $t, $user_id): void
    {
        self::note($t, $user_id, 'print', [], ['amount' => (float) $t->final_total]);
    }

    // ------------------------------------------------------------------ the end: paid, or on an account

    /** The ways to pay of the place, as at the till. */
    public static function methods(int $business_id, $location_id): array
    {
        $m = (new Util())->payment_types($location_id, false, $business_id);
        unset($m['advance']);
        foreach (range(1, 7) as $i) {
            if (($m['custom_pay_'.$i] ?? null) === __('lang_v1.custom_payment', ['number' => $i])) {
                unset($m['custom_pay_'.$i]); // nobody gave it a name: "Custom Payment 4" says nothing to a waiter
            }
        }
        if (! empty(self::settings($business_id)['pos']['disable_pay_card'])) {
            unset($m['card']);
        }

        return $m;
    }

    /** Money is taken. All of it closes the bill; a part leaves it open for the rest (several people, several ways to pay). */
    public static function pay(int $business_id, $u, int $id, array $in): array
    {
        $key = mb_substr(trim((string) ($in['key'] ?? '')), 0, 64) ?: null;
        if ($key && $e = OpenBillEvent::where('business_id', $business_id)->where('idempotency_key', $key)->first()) {
            return ['msg' => __('openbills.ok_pay_done')] + (array) (($e->items ?: [])[0] ?? []);
        }
        if (! self::mayPay($u)) {
            throw new OpenBillException(__('openbills.e_pay_right'));
        }
        if (! ClinicCashier::openRegister($u->id)) {
            throw new OpenBillException(__('openbills.e_register'));
        }
        $util = new Util();
        $given = round((float) $util->num_uf($in['amount'] ?? 0), 4);
        $out = self::doing($business_id, $id, $u, function (Transaction $t) use ($business_id, $u, $in, $given, $key, $util) {
            $method = (string) ($in['method'] ?? '');
            if (! isset(self::methods($business_id, $t->location_id)[$method])) {
                throw new OpenBillException(__('openbills.e_method'));
            }
            $before = $t->replicate();
            $left = round((float) $t->final_total - self::paid($t), 4);
            if ($given <= 0 && $left > self::TINY) {
                throw new OpenBillException(__('openbills.e_amount'));
            }
            if ($method !== 'cash' && $given > $left + 0.01) {
                throw new OpenBillException(__('openbills.e_too_much', ['left' => $util->num_f($left, true)]));
            }
            $take = min($given, $left);
            $change = round($given - $take, 4);
            if ($take > self::TINY) {
                $ref = mb_substr(trim((string) ($in['ref'] ?? '')), 0, 100) ?: null;
                $row = ['business_id' => $business_id, 'transaction_id' => $t->id, 'amount' => $take, 'method' => $method, 'paid_on' => now()->toDateTimeString(), 'created_by' => $u->id, 'payment_for' => $t->contact_id,
                    'payment_ref_no' => $util->generateReferenceNumber('sell_payment', $util->setAndGetReferenceCount('sell_payment', $business_id), $business_id), 'account_id' => self::account($t, $method), ];
                $field = ['card' => 'card_transaction_number', 'cheque' => 'cheque_number', 'bank_transfer' => 'bank_account_number'][$method] ?? (str_starts_with($method, 'custom_pay_') ? 'transaction_no' : 'note');
                $row[$field] = $ref;
                $p = TransactionPayment::create($row);
                ClinicCashier::postToRegister($u->id, $t->id, $method, $take);
                event(new TransactionPaymentAdded($p, ['transaction_type' => 'sell'] + $row));
            }
            $status = (new TransactionUtil())->updatePaymentStatus($t->id, $t->final_total);
            $t->payment_status = $status;
            $rest = max(0, round($left - $take, 4));
            if ($status === 'paid' || $rest < self::TINY) {
                $t->is_suspend = 0;
            }
            $t->save();
            $out = ['paid' => ! $t->is_suspend, 'left' => $rest, 'change' => $change, 'took' => $take, 'id' => (int) $t->id, 'no' => $t->invoice_no];
            self::note($t, $u->id, 'paid', [$out], ['amount' => $take, 'idempotency_key' => $key, 'note' => $method]);
            (new TransactionUtil())->activityLog($t, 'payment_edited', $before);

            return $out + ['msg' => $t->is_suspend ? __('openbills.ok_pay_part', ['left' => $util->num_f($rest, true)]) : __('openbills.ok_pay', ['bill' => self::title($t)])];
        });
        if ($out['paid']) {
            self::finished(Transaction::find($id));
        }

        return $out;
    }

    private static function account(Transaction $t, string $method): ?int
    {
        if (! (new ModuleUtil())->isModuleEnabled('account')) {
            return null;
        }
        $d = json_decode((string) optional($t->location)->default_payment_accounts, true) ?: [];

        return ! empty($d[$method]['account']) ? (int) $d[$method]['account'] : null;
    }

    /** The customer leaves and pays another day: the bill becomes a debt on the customer's account. */
    public static function later(int $business_id, $u, int $id, array $in): array
    {
        if (! self::mayLater($u)) {
            throw new OpenBillException(__('openbills.e_later_right'));
        }
        $out = self::doing($business_id, $id, $u, function (Transaction $t) use ($business_id, $u, $in) {
            $before = $t->replicate();
            if (! $t->contact || $t->contact->is_default) {
                $name = mb_substr(trim((string) ($in['name'] ?? '')), 0, 191);
                $digits = preg_replace('/\D/', '', (string) ($in['phone'] ?? ''));
                if (mb_strlen($name) < 2 || strlen($digits) < 8) {
                    throw new OpenBillException(__('openbills.e_later_who'));
                }
                $c = Contact::where('business_id', $business_id)->whereIn('type', ['customer', 'both'])->where('is_default', 0)
                    ->whereRaw("REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(mobile, ''), ' ', ''), '-', ''), '.', ''), '+', '') LIKE ?", ['%'.substr($digits, -9)])->orderBy('id')->first();
                if ($c && empty($in['sure']) && mb_strtolower(trim($c->name)) !== mb_strtolower($name)) {
                    return ['ask' => __('openbills.ask_same_phone', ['name' => $c->name])];
                }
                $c = $c ?: (new ContactUtil())->createNewContact(['business_id' => $business_id, 'type' => 'customer', 'name' => $name, 'first_name' => $name, 'mobile' => trim((string) $in['phone']), 'created_by' => $u->id])['data'];
                $t->contact_id = $c->id;
                $t->walk_in_customer_name = null;
                $t->customer_group_id = $c->customer_group_id;
                TransactionPayment::where('transaction_id', $t->id)->update(['payment_for' => $c->id]);
                $t->unsetRelation('contact');
            }
            $left = round((float) $t->final_total - self::paid($t), 4);
            $tu = new TransactionUtil();
            $over = $tu->isCustomerCreditLimitExeeded(['status' => 'final', 'final_total' => $left, 'is_credit_sale' => 1, 'contact_id' => $t->contact_id], $t->id, false);
            if ($over !== false) {
                throw new OpenBillException(__('lang_v1.cutomer_credit_limit_exeeded', ['credit_limit' => $tu->num_f($over, true)]));
            }
            $t->is_suspend = 0;
            $t->payment_status = $left < (float) $t->final_total - self::TINY ? 'partial' : 'due';
            $t->save();
            self::note($t, $u->id, 'later', [], ['amount' => $left, 'note' => mb_substr($t->contact->name, 0, 191)]);
            $tu->activityLog($t, 'edited', $before, ['update_note' => __('openbills.log_later', ['name' => $t->contact->name, 'amount' => $tu->num_f($left, true)])]);

            return ['msg' => __('openbills.ok_later', ['name' => $t->contact->name, 'amount' => $tu->num_f($left, true)]), 'closed' => true, 'id' => (int) $t->id];
        });
        if (empty($out['ask'])) {
            self::finished(Transaction::find($id));
        }

        return $out;
    }

    private static function finished(Transaction $t): void
    {
        SellCreatedOrModified::dispatch($t);
        CustomerWhatsApp::afterSale($t);
    }

    // ------------------------------------------------------------------ opened in the till, on paper, at the close of the day

    /** A sale as somebody saw it when they opened it: changed by another person meanwhile, their page is out of date. */
    public static function stamp(Transaction $t): string
    {
        $lines = DB::table('transaction_sell_lines')->where('transaction_id', $t->id)->orderBy('id')->get(['id', 'quantity', 'unit_price_inc_tax'])->map(fn ($l) => $l->id.'x'.(float) $l->quantity.'x'.(float) $l->unit_price_inc_tax)->implode(',');

        return md5($t->id.'|'.$t->status.'|'.(int) $t->is_suspend.'|'.self::paid($t).'|'.$lines);
    }

    /** A bill saved from the full till page: kept in its story. */
    public static function edited(Transaction $before, Transaction $t, $user_id): void
    {
        if (! self::on($t->business_id) || $t->type !== 'sell' || $t->is_direct_sale) {
            return;
        }
        if ($t->status === 'final' && $t->is_suspend && ($before->status !== 'final' || ! $before->is_suspend)) {
            self::opened($t, $user_id);
        } elseif ($before->status === 'final' && $before->is_suspend && $t->is_suspend) {
            self::note($t, $user_id, 'edit', [], ['amount' => round((float) $t->final_total - (float) $before->final_total, 4)]);
        } elseif ($before->status === 'final' && $before->is_suspend) {
            self::note($t, $user_id, $t->payment_status === 'paid' ? 'paid' : 'later', [], ['amount' => (float) $t->final_total]);
        }
    }

    /** Was this sale ever a bill that people added to. */
    public static function wasOpen($transaction_id): bool
    {
        return OpenBillEvent::where('transaction_id', $transaction_id)->exists();
    }

    /** On paper three rounds of the same beer are one line. The lines given are never saved. */
    public static function grouped($lines)
    {
        $out = [];
        foreach ($lines as $l) {
            $k = $l->modifiers->isNotEmpty() || $l->warranties->isNotEmpty() ? 'l'.$l->id
                : implode('|', [$l->product_id, $l->variation_id, (float) $l->unit_price_inc_tax, (float) $l->unit_price, $l->line_discount_type, (float) $l->line_discount_amount, $l->tax_id, $l->sub_unit_id, $l->lot_no_line_id, $l->location_id, trim((string) $l->sell_line_note)]);
            if (isset($out[$k])) {
                $out[$k]->quantity += $l->quantity;
                $out[$k]->quantity_returned += $l->quantity_returned;
            } else {
                $out[$k] = clone $l;
            }
        }

        return new \Illuminate\Database\Eloquent\Collection(array_values($out));
    }

    /** The bills still open when a cashier closes the register. */
    public static function atClose(int $business_id, $u, $location_id = null): array
    {
        return self::on($business_id) ? self::board($business_id, $u, $location_id ? (int) $location_id : null) : [];
    }

    /** What was taken off bills, and the bills cancelled, between two days. */
    public static function removed(int $business_id, $u, Carbon $from, Carbon $to, $user_id = null)
    {
        $places = $u->permitted_locations($business_id);

        return OpenBillEvent::where('business_id', $business_id)->whereIn('kind', ['off', 'cancel'])->whereBetween('created_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])
            ->when($places !== 'all', fn ($q) => $q->whereIn('location_id', $places))->when($user_id, fn ($q) => $q->where('user_id', $user_id))->with('user')->orderByDesc('id')->limit(1000)->get();
    }
}
