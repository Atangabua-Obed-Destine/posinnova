<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\CashRegister;
use App\CashRegisterTransaction;
use App\Contact;
use App\InvoiceLayout;
use App\Product;
use App\PurchaseLine;
use App\Transaction;
use App\TransactionPayment;
use App\Unit;
use App\User;
use App\Variation;
use App\VariationLocationDetails;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the shop on a telephone (/simple), as easy as sending a message: today's money, sell by typing an amount
 * or touching products, who owes, the products, and a plain answer to "how is my business doing?". What a Business
 * Lite opens on a phone; any other shop can open it by its address. The full version stays as it is, one touch away.
 *
 * Nothing is saved here in its own way. A sale is the till's own (SellPosController::store: stock, register, books,
 * activity log, the customer's WhatsApp), and spending, goods bought, debts paid, products and prices go through the
 * assistants of the activity bubble. What this class adds: one short answer for the page (state), the cash register
 * opened by itself, a sale of an amount with nothing chosen (one service product, SKU PI-ANY), and the words.
 *
 * The owner (dashboard.data) sees everything; a helper (sell.create only) sees Sell, Customers and their own sales.
 */
class PhoneShop
{
    /** The product behind a sale typed as an amount. */
    const ANY = 'PI-ANY';

    /** Products and customers sent with the page; more than that are searched on the server. */
    const MAX_PRODUCTS = 1200;

    const MAX_CUSTOMERS = 500;

    /** Marks a register this page opened by itself (cash_registers.count_mode while it is open). */
    const REGISTER = 'phone';

    /** How long "All the menus" stays before the phone opens on the simple page again (minutes). */
    const FULL_FOR = 720;

    protected $util;

    public function __construct(Util $util = null)
    {
        $this->util = $util ?: new Util();
    }

    // ------------------------------------------------------------------ who, where

    /** A shop (not a hospital, not a hotel) and a person who sells or looks after it. */
    public static function usable($user, $business_id): bool
    {
        try {
            if (! $user || ! $business_id || Warehouse::here() || $user->user_type !== 'user' || Oversight::isOverseer($user)) {
                return false;
            }
            $mods = (array) (session('business.enabled_modules') ?: []);

            return ! array_intersect(['hospital', 'hotel'], $mods) && ($user->can('sell.create') || $user->can('dashboard.data'));
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Does this telephone open on the simple page? A Business Lite, on a phone, unless "All the menus" was chosen. */
    public static function byDefault($user, $business_id): bool
    {
        return self::onPhone() && request()->cookie('pi_view') !== 'full' && self::usable($user, $business_id) && PlanLevel::lite($business_id);
    }

    /** The way back to the simple page, shown in the full version of a Business Lite. */
    public static function wayBack(): bool
    {
        return auth()->check() && session('business.plan_level') === PlanLevel::LITE && self::usable(auth()->user(), session('user.business_id'));   // on every page: no query
    }

    public static function onPhone(): bool
    {
        return ! empty($_SERVER['HTTP_USER_AGENT']) && isMobile();
    }

    /** "Stay signed in" is ticked beforehand for the staff of a Business Lite on their phone. */
    public static function staySignedIn($business_id): bool
    {
        return $business_id && self::onPhone() && PlanLevel::installed() && PlanLevel::lite($business_id);
    }

    public static function boss($user): bool
    {
        return $user->can('dashboard.data');
    }

    /** The branches this person works in: id => name. */
    public function locations($user, $business_id): array
    {
        $all = BusinessLocation::where('business_id', $business_id)->where('is_active', 1)->orderBy('id')->pluck('name', 'id')->all();
        $permitted = $user->permitted_locations($business_id);

        return $permitted === 'all' ? $all : array_intersect_key($all, array_flip(array_map('intval', (array) $permitted)));
    }

    /** The branch shown: the one chosen, else the first. */
    public function location($user, $business_id): int
    {
        $locs = $this->locations($user, $business_id);
        $chosen = (int) session('pi_simple_loc');

        return isset($locs[$chosen]) ? $chosen : (int) (array_key_first($locs) ?: 0);
    }

    // ------------------------------------------------------------------ made ready once

    /** The product behind "type the amount", made the first time; a Business Lite gets its usual settings with it. */
    public static function any($business_id, $user_id): Variation
    {
        $find = fn () => Variation::whereHas('product', fn ($q) => $q->where('business_id', $business_id)->where('sku', self::ANY))->first();
        if ($v = $find()) {
            return $v;
        }

        return DB::transaction(function () use ($business_id, $user_id, $find) {
            DB::table('business')->where('id', $business_id)->lockForUpdate()->value('id');   // two phones opening at once make one
            if ($v = $find()) {
                return $v;
            }
            $v = ServiceSale::product($business_id, self::ANY, __('simple.any_name'), 0, $user_id);
            if (PlanLevel::installed() && PlanLevel::lite($business_id)) {
                self::usual($business_id);
            }

            return $v;
        });
    }

    /**
     * What a small shop needs set, once: "Mobile Money" as a way to pay (the ways to pay beyond cash have no name in a
     * new business), and selling even when the count says there is none left (the page asks first).
     */
    private static function usual($business_id): void
    {
        $b = Business::find($business_id);
        $labels = json_decode((string) $b->custom_labels, true) ?: [];
        $pays = (array) ($labels['payments'] ?? []);
        if (! array_filter($pays, [self::class, 'isMomo'])) {
            for ($i = 1; $i <= 7; $i++) {
                if (empty($pays['custom_pay_'.$i])) {
                    $labels['payments']['custom_pay_'.$i] = 'Mobile Money';
                    foreach (BusinessLocation::where('business_id', $business_id)->get() as $loc) {
                        $acc = json_decode((string) $loc->default_payment_accounts, true) ?: ['cash' => ['is_enabled' => 1, 'account' => null]];
                        $acc['custom_pay_'.$i] = array_merge(['account' => null], (array) ($acc['custom_pay_'.$i] ?? []), ['is_enabled' => 1]);
                        $loc->default_payment_accounts = json_encode($acc);
                        $loc->save();
                    }
                    break;
                }
            }
            $b->custom_labels = json_encode($labels);
        }
        $pos = json_decode((string) $b->pos_settings, true) ?: (new BusinessUtil())->defaultPosSettings();
        $b->pos_settings = json_encode(array_merge($pos, ['allow_overselling' => 1]));
        $b->save();
        self::inFrench($b);
        PlanLevel::refreshSessions($business_id);
        if ((int) session('user.business_id') === (int) $business_id) {
            session(['business' => $b->fresh(), 'business_at' => microtime(true)]);
        }
    }

    /** A shop held in French: the words of its receipts too, where they are still the English ones it was created with. */
    private static function inFrench(Business $b): void
    {
        if (User::where('id', $b->owner_id)->value('language') !== 'fr') {
            return;
        }
        foreach (InvoiceLayout::where('business_id', $b->id)->get() as $il) {
            foreach (__('simple.receipt_words', [], 'fr') as $field => $w) {
                if ($il->$field === $w[0]) {
                    $il->$field = $w[1];
                }
            }
            $il->save();
        }
        Contact::where('business_id', $b->id)->where('is_default', 1)->where('name', 'Walk-In Customer')->update(['name' => __('simple.walk_in', [], 'fr')]);
    }

    private static function isMomo($name): bool
    {
        return (bool) preg_match('/momo|mobile|mtn|orange/i', (string) $name);
    }

    /** cash / momo => the way of paying it is at this branch (momo: null when the shop has none). */
    public function methods($business_id, $location_id): array
    {
        $all = $this->util->payment_types($location_id, false, $business_id);
        $momo = null;
        foreach ($all as $k => $name) {
            if (str_starts_with($k, 'custom_pay_') && self::isMomo($name)) {
                $momo = $k;
                break;
            }
        }

        return ['cash' => isset($all['cash']) ? 'cash' : null, 'momo' => $momo, 'names' => $all];
    }

    /** cash / momo as the page says it, into the shop's own way of paying; cash when it is not one of them. */
    private function method($how, $business_id, $location_id): ?string
    {
        $m = $this->methods($business_id, $location_id);

        return $how === 'momo' && $m['momo'] ? $m['momo'] : $m['cash'];
    }

    /**
     * The person's cash register, opened by itself with nothing in it. One this page opened on an earlier day is
     * closed first, "not counted" (that is what the register report says), so that each day has its own.
     */
    public function register($user, $business_id, $location_id): CashRegister
    {
        return DB::transaction(function () use ($user, $business_id, $location_id) {
            DB::table('users')->where('id', $user->id)->lockForUpdate()->value('id');
            $r = ClinicCashier::openRegister($user->id);
            if ($r && ! ($r->count_mode === self::REGISTER && Carbon::parse($r->created_at)->lt(today()))) {
                return $r;
            }
            if ($r) {
                $r->fill(['status' => 'close', 'closed_at' => now()->format('Y-m-d H:i:s'), 'closing_amount' => 0, 'closing_note' => __('simple.reg_note')]);
                $r->forceFill(CashCount::closing($r->id, null, false));
                $r->save();
                AuditLog::write($r, 'register_closed', __('lang_v1.al_register_not_counted', ['expected' => AuditLog::money($r->expected_cash)]).' · '.__('simple.reg_note'), ['level' => 1]);
            }
            $r = CashRegister::create(['business_id' => $business_id, 'user_id' => $user->id, 'status' => 'open', 'location_id' => $location_id,
                'created_at' => now()->format('Y-m-d H:i:00')]);
            $r->forceFill(['count_mode' => self::REGISTER])->save();
            AuditLog::write($r, 'register_opened', __('lang_v1.al_register_opened', ['amount' => AuditLog::money(0),
                'location' => (string) BusinessLocation::where('id', $location_id)->value('name')]).' · '.__('simple.reg_note'));

            return $r;
        });
    }

    // ------------------------------------------------------------------ numbers and words

    public static function num($n): string
    {
        $n = round((float) $n, 2);

        return number_format(abs($n), floor($n) == $n ? 0 : 2, ',', "\u{a0}");
    }

    public static function money($n): string
    {
        return ($n < 0 ? '−' : '').self::num($n)."\u{a0}".(session('currency.symbol') ?: 'FCFA');
    }

    public static function qty($q): string
    {
        return rtrim(rtrim(number_format((float) $q, 2, ',', ''), '0'), ',');
    }

    /** A number as the full version's own forms send it (read back with num_uf). */
    private static function in($n): string
    {
        $s = rtrim(rtrim(number_format((float) $n, 6, '.', ''), '0'), '.');

        return str_replace('.', session('currency.decimal_separator') ?: '.', $s === '' ? '0' : $s);
    }

    /** What was typed, as a number: "12 500", "12.500", "1,5"; null for nothing. */
    public static function read($v): ?float
    {
        if ($v === null || trim((string) $v) === '') {
            return null;
        }
        if (is_int($v) || is_float($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.,\-]/u', '', (string) $v);
        if (preg_match('/^-?\d{1,3}([.,]\d{3})+$/', $s)) {
            $s = preg_replace('/[.,]/', '', $s);
        }
        $s = str_replace(',', '.', $s);

        return is_numeric($s) ? (float) $s : null;
    }

    /** A name to compare: no accents, no capitals, single spaces. */
    public static function plain($s): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(\Illuminate\Support\Str::ascii((string) $s))));
    }

    private static function lineName($name, $var, $note, $sku): string
    {
        if ($sku === self::ANY) {
            return trim((string) $note);
        }

        return trim($name.($var && $var !== 'DUMMY' ? ' '.$var : ''));
    }

    // ------------------------------------------------------------------ what the page shows

    /** Everything the page needs, in one answer; sent again after each thing saved. */
    public function state($user, $business_id): array
    {
        $loc = $this->location($user, $business_id);
        $boss = self::boss($user);
        $owing = $this->owing($user, $business_id);
        $out = [
            'day' => ['dow' => (int) now()->dayOfWeek, 'date' => now()->format('d/m/Y'), 'ymd' => now()->toDateString(), 'hour' => (int) now()->format('G')],
            'boss' => $boss, 'loc' => $loc,
            'events' => $this->events($user, $business_id, $loc, $boss),
            'products' => $this->products($user, $business_id, $loc),
            'customers' => $this->customers($user, $business_id, $owing),
        ];
        $out['more_products'] = count($out['products']) > self::MAX_PRODUCTS;
        $out['products'] = array_slice($out['products'], 0, self::MAX_PRODUCTS);
        if ($boss) {
            $out['today'] = $this->today($business_id, $loc);
            $out['owed'] = ['n' => $owing->count(), 'total' => round((float) $owing->sum('due'), 2)];
        }

        return $out;
    }

    /** The money of a day at a branch: came in, sold, left on credit, went out. */
    public function today($business_id, $location_id, Carbon $day = null): array
    {
        $a = ($day ?: today())->copy()->startOfDay();
        $z = $a->copy()->endOfDay();
        $sales = fn ($from, $to) => DB::table('transactions')->where('business_id', $business_id)->where('location_id', $location_id)
            ->where('type', 'sell')->where('status', 'final')->whereBetween('transaction_date', [$from, $to]);
        $s = $sales($a, $z)->selectRaw('COUNT(*) n, COALESCE(SUM(final_total), 0) total')->first();
        $back = (float) DB::table('transactions')->where('business_id', $business_id)->where('location_id', $location_id)->where('type', 'sell_return')
            ->whereBetween('transaction_date', [$a, $z])->sum('final_total');
        $credit = (float) $sales($a, $z)->where('payment_status', '!=', 'paid')
            ->selectRaw('COALESCE(SUM(GREATEST(final_total - (SELECT COALESCE(SUM(IF(p.is_return = 1, -p.amount, p.amount)), 0) FROM transaction_payments p WHERE p.transaction_id = transactions.id), 0)), 0) x')->value('x');
        $pays = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
            ->where('t.business_id', $business_id)->where('t.location_id', $location_id)->whereBetween('p.paid_on', [$a, $z])->where('p.method', '!=', 'advance')
            ->selectRaw("COALESCE(SUM(IF(t.type = 'sell' OR (t.type = 'opening_balance' AND c.type IN ('customer', 'both')) OR t.type = 'sales_order', IF(p.is_return = 1, -p.amount, p.amount), 0)), 0) came,
                COALESCE(SUM(IF(t.type IN ('expense', 'purchase'), IF(p.is_return = 1, -p.amount, p.amount), 0)), 0)
                - COALESCE(SUM(IF(t.type IN ('expense_refund', 'purchase_return'), p.amount, 0)), 0) went")->first();
        $week = $a->copy()->subWeek();

        return [
            'in' => round((float) $pays->came, 2), 'n' => (int) $s->n, 'sold' => round((float) $s->total - $back, 2), 'credit' => round($credit, 2), 'out' => round((float) $pays->went, 2),
            'last' => (float) $sales($week, $week->copy()->endOfDay())->sum('final_total'),
        ];
    }

    /** What happened today, oldest first: sales, debts paid, money spent, goods bought. A helper: their own sales. */
    public function events($user, $business_id, $location_id, $boss = true): array
    {
        $a = today()->toDateTimeString();
        $z = now()->endOfDay()->toDateTimeString();
        $m = $this->methods($business_id, $location_id);
        $how = fn ($k) => $k === 'cash' ? 'cash' : ($k === $m['momo'] ? 'momo' : 'other');
        $may = ['sale' => $user->can('sell.delete') || $user->can('direct_sell.delete'), 'paid' => $user->can('delete_sell_payment'),
            'spend' => $user->can('expense.delete'), 'buy' => $user->can('purchase.delete')];
        $out = [];

        $q = DB::table('transactions as t')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')->where('t.business_id', $business_id)
            ->whereIn('t.type', $boss ? ['sell', 'expense', 'purchase'] : ['sell'])->where('t.location_id', $location_id)
            ->where(fn ($w) => $w->where('t.type', '!=', 'sell')->orWhere('t.status', 'final'))->whereBetween('t.transaction_date', [$a, $z]);
        if (! $boss) {
            $q->where('t.created_by', $user->id);
        }
        $rows = $q->leftJoin('expense_categories as x', 'x.id', '=', 't.expense_category_id')->orderByDesc('t.id')->limit(150)
            ->get(['t.id', 't.type', 't.final_total', 't.transaction_date', 't.additional_notes', 't.created_by', 'c.name as cname', 'c.is_default', 'x.name as xname']);
        $ids = $rows->pluck('id')->all() ?: [0];
        $paid = DB::table('transaction_payments')->whereIn('transaction_id', $ids)->orderBy('id')->get(['transaction_id', 'method', 'amount', 'is_return'])->groupBy('transaction_id');
        $lines = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->whereIn('l.transaction_id', $ids)->whereNull('l.parent_sell_line_id')->orderBy('l.id')->get(['l.transaction_id', 'l.quantity', 'l.sell_line_note', 'p.name', 'p.sku', 'v.name as vname'])->groupBy('transaction_id');
        $bought = $boss ? DB::table('purchase_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->whereIn('l.transaction_id', $ids)->orderBy('l.id')->get(['l.transaction_id', 'l.quantity', 'p.name', 'p.sku', 'v.name as vname'])->groupBy('transaction_id') : collect();
        foreach ($rows as $r) {
            $ps = $paid[$r->id] ?? collect();
            $got = round((float) $ps->sum(fn ($p) => $p->is_return ? -$p->amount : $p->amount), 2);
            $what = ($r->type === 'purchase' ? $bought : $lines)[$r->id] ?? collect();
            $what = $what->map(function ($l) {
                $n = self::lineName($l->name, $l->vname, $l->sell_line_note ?? '', $l->sku);

                return $l->sku === self::ANY ? $n : $n.' x'.self::qty($l->quantity);
            })->filter()->implode(', ');
            $k = ['sell' => 'sale', 'expense' => 'spend', 'purchase' => 'buy'][$r->type];
            if ($k === 'spend') {
                $what = trim($r->xname.($r->additional_notes ? ' · '.$r->additional_notes : ''), ' ·');
            }
            $due = round((float) $r->final_total - $got, 2);
            $out[] = ['k' => $k, 'id' => (int) $r->id, 'at' => $r->transaction_date, 't' => substr($r->transaction_date, 11, 5), 'a' => round((float) $r->final_total, 2), 'p' => $got,
                'h' => $k === 'sale' && $due > 0.004 ? 'credit' : $how(optional($ps->first())->method), 'w' => mb_strimwidth($what, 0, 140, '…'),
                'c' => $k === 'sale' && ! $r->is_default ? (string) $r->cname : '', 'u' => $may[$k] ? 1 : 0];
        }

        if ($boss) {
            $pays = DB::table('transaction_payments as p')->join('transactions as t', 't.id', '=', 'p.transaction_id')->leftJoin('contacts as c', 'c.id', '=', 't.contact_id')
                ->where('t.business_id', $business_id)->where('t.location_id', $location_id)->whereIn('t.type', ['sell', 'opening_balance'])->whereIn('c.type', ['customer', 'both'])
                ->where('p.is_return', 0)->where('p.method', '!=', 'advance')->whereBetween('p.paid_on', [$a, $z])
                ->where(fn ($w) => $w->whereNotNull('p.parent_id')->orWhere('t.transaction_date', '<', $a))
                ->groupByRaw('COALESCE(p.parent_id, p.id)')->selectRaw('COALESCE(p.parent_id, p.id) id, SUM(p.amount) a, MAX(p.method) m, MAX(p.paid_on) d, MAX(c.name) c')->get();
            foreach ($pays as $p) {
                $out[] = ['k' => 'paid', 'id' => (int) $p->id, 'at' => $p->d, 't' => substr($p->d, 11, 5), 'a' => round((float) $p->a, 2), 'p' => round((float) $p->a, 2),
                    'h' => $how($p->m), 'w' => '', 'c' => (string) $p->c, 'u' => $may['paid'] ? 1 : 0];
            }
        }
        usort($out, fn ($x, $y) => [$x['at'], $x['id']] <=> [$y['at'], $y['id']]);

        return array_map(function ($e) {
            unset($e['at']);

            return $e;
        }, $out);
    }

    /** The products that can be sold at this branch. */
    private function productQuery($business_id, $location_id)
    {
        $group = (int) BusinessLocation::where('id', $location_id)->value('selling_price_group_id');

        return DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->join('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('variation_location_details as s', fn ($j) => $j->on('s.variation_id', '=', 'v.id')->where('s.location_id', $location_id))
            ->leftJoin('variation_group_prices as g', fn ($j) => $j->on('g.variation_id', '=', 'v.id')->where('g.price_group_id', $group))
            ->where('p.business_id', $business_id)->where('p.is_inactive', 0)->where('p.not_for_selling', 0)->whereIn('p.type', ['single', 'variable'])->whereNull('v.deleted_at')
            ->whereExists(fn ($q) => $q->selectRaw('1')->from('product_locations as pl')->whereColumn('pl.product_id', 'p.id')->where('pl.location_id', $location_id))
            ->select('v.id', 'v.product_id', 'v.name as vname', 'v.dpp_inc_tax', 'v.default_sell_price', 'p.name', 'p.sku', 'p.type', 'p.enable_stock', 'p.alert_quantity', 'p.tax', 'p.unit_id',
                'u.short_name', 'u.allow_decimal', DB::raw('COALESCE(s.qty_available, 0) as stock'),
                DB::raw("COALESCE(IF(g.price_type = 'percentage', v.sell_price_inc_tax * g.price_inc_tax / 100, g.price_inc_tax), v.sell_price_inc_tax) as price"));
    }

    /** The products, the ones sold most in the last 30 days first; $q: those whose name has these words. */
    public function products($user, $business_id, $location_id, $q = null): array
    {
        $sold = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $business_id)->where('t.location_id', $location_id)->where('t.type', 'sell')->where('t.status', 'final')
            ->where('t.transaction_date', '>=', today()->subDays(30))->groupBy('l.variation_id')->selectRaw('l.variation_id vid, SUM(l.quantity) n');
        $x = $this->productQuery($business_id, $location_id)->leftJoinSub($sold, 'o', 'o.vid', '=', 'v.id')->addSelect('o.n as sold');
        if ($q !== null) {
            foreach (array_slice(array_filter(preg_split('/\s+/u', trim(mb_substr((string) $q, 0, 80)))), 0, 4) as $word) {
                $x->whereRaw("CONCAT(p.name, ' ', COALESCE(v.name, ''), ' ', p.sku) LIKE ?", ['%'.addcslashes($word, '%_\\').'%']);
            }
        }
        $cost = $user->can('view_purchase_price');

        return $x->orderByRaw('COALESCE(o.n, 0) DESC')->orderBy('p.name')->orderBy('v.id')->limit($q !== null ? 60 : self::MAX_PRODUCTS + 1)->get()->map(function ($r) use ($cost) {
            $left = $r->enable_stock ? round((float) $r->stock, 2) : null;
            $sold = (float) $r->sold;
            // nearly finished: under the shop's own warning number, else less than a week at the pace of the last 30 days
            $low = $left === null ? 0 : ($left <= 0 ? 2 : (((float) $r->alert_quantity > 0 ? $left <= (float) $r->alert_quantity : ($sold > 0 && $left <= $sold * 7 / 30)) ? 1 : 0));

            return ['id' => (int) $r->id, 'n' => self::lineName($r->name, $r->vname, '', ''), 'p' => round((float) $r->price, 2), 'q' => $left,
                'c' => $cost && (float) $r->dpp_inc_tax > 0 ? round((float) $r->dpp_inc_tax, 2) : null, 'd' => $r->allow_decimal ? 1 : 0, 'l' => $low, 'one' => $r->type === 'single' ? 1 : 0];
        })->all();
    }

    /** What each customer owes (contact_id => due, oldest), for those who may see it. */
    private function owing($user, $business_id)
    {
        return $user->can('sell.payments') || self::boss($user) ? (new CustomerPaymentAssistant($this->util))->owing($user, $business_id) : collect();
    }

    /** The customers: those who owe first (the most first), then by name. */
    private function customers($user, $business_id, $owing): array
    {
        if (! $user->can('customer.view') && ! $user->can('customer.view_own') && ! $user->can('sell.payments')) {
            return [];
        }
        $rows = Contact::where('business_id', $business_id)->whereIn('type', ['customer', 'both'])->where('is_default', 0)->where('contact_status', 'active')
            ->when(! $user->can('customer.view'), fn ($q) => $q->where('created_by', $user->id))
            ->when($owing->isNotEmpty(), fn ($q) => $q->orderByRaw('contacts.id IN ('.implode(',', $owing->keys()->map(fn ($k) => (int) $k)->all()).') DESC'))
            ->orderBy('name')->limit(self::MAX_CUSTOMERS)->get(['id', 'business_id', 'type', 'is_default', 'name', 'supplier_business_name', 'mobile']);

        return $rows->map(function ($c) use ($owing) {
            $o = $owing[$c->id] ?? null;

            return ['id' => $c->id, 'n' => trim($c->name ?: $c->supplier_business_name) ?: '?', 'o' => $o ? round((float) $o->due, 2) : 0,
                'd' => $o && $o->oldest ? (int) Carbon::parse($o->oldest)->startOfDay()->diffInDays(today()) : 0, 'm' => (string) $c->mobile, 'wa' => (string) CustomerWhatsApp::number($c)];
        })->sortByDesc('o')->values()->all();
    }

    // ------------------------------------------------------------------ how is my business doing?

    /** The last 7 days against the 7 before (up to the same time of day), in sentences. */
    public function week($user, $business_id, $location_id): array
    {
        $from = today()->subDays(6);
        $prev = fn ($q) => $q->whereBetween('transaction_date', [$from->copy()->subWeek(), now()->subWeek()]);
        $sales = fn () => DB::table('transactions')->where('business_id', $business_id)->where('location_id', $location_id)->where('type', 'sell')->where('status', 'final');
        $days = $sales()->where('transaction_date', '>=', $from)->groupByRaw('DATE(transaction_date)')->selectRaw('DATE(transaction_date) d, SUM(final_total) x')->pluck('x', 'd');
        $before = (float) $prev($sales())->sum('final_total');
        $bars = [];
        for ($i = 0; $i < 7; $i++) {
            $d = $from->copy()->addDays($i);
            $bars[] = ['dow' => (int) $d->dayOfWeek, 'v' => round((float) ($days[$d->toDateString()] ?? 0), 2)];
        }
        $sold = array_sum(array_column($bars, 'v'));
        $out = ['bars' => $bars, 'facts' => [], 'ask' => null, 'up' => null];
        if ($sold <= 0) {
            return ['title' => __('simple.w_none_t'), 'say' => __('simple.w_none')] + $out;
        }
        if ($before > 0) {
            $pct = (int) round(abs($sold - $before) / $before * 100);
            $out['up'] = $sold >= $before;
            $title = __($pct < 3 ? 'simple.w_same_t' : ($out['up'] ? 'simple.w_up_t' : 'simple.w_down_t'));
            $say = __($pct < 3 ? 'simple.w_same' : ($out['up'] ? 'simple.w_up' : 'simple.w_down'), ['amount' => self::money($sold), 'pct' => $pct]);
        } else {
            $title = __('simple.w_first_t');
            $say = __('simple.w_first', ['amount' => self::money($sold)]);
        }

        // what went out: to run the shop, and on goods to sell (bought into the stock, or written as spending on goods)
        $goods_cat = [mb_strtolower(__('simple.cat_goods', [], 'en')), mb_strtolower(__('simple.cat_goods', [], 'fr'))];
        $spent = DB::table('transactions as t')->leftJoin('expense_categories as c', 'c.id', '=', 't.expense_category_id')->where('t.business_id', $business_id)->where('t.location_id', $location_id)
            ->whereIn('t.type', ['expense', 'purchase'])->where('t.transaction_date', '>=', $from)->get(['t.type', 't.final_total', 'c.name']);
        $isGoods = fn ($r) => $r->type === 'purchase' || in_array(mb_strtolower((string) $r->name), $goods_cat, true);
        $goods = (float) $spent->filter($isGoods)->sum('final_total');
        $run = (float) $spent->reject($isGoods)->sum('final_total');

        // what the goods sold had cost, where the shop said it
        $lines = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')->where('t.business_id', $business_id)->where('t.location_id', $location_id)->where('t.type', 'sell')->where('t.status', 'final')
            ->where('t.transaction_date', '>=', $from)->whereNull('l.parent_sell_line_id')->groupBy('l.variation_id', 'p.name', 'p.sku', 'v.name', 'v.dpp_inc_tax', 'v.sell_price_inc_tax')
            ->selectRaw('l.variation_id id, p.name, p.sku, v.name vname, v.dpp_inc_tax cost, v.sell_price_inc_tax price, SUM(l.quantity - l.quantity_returned) q, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) x')
            ->orderByDesc('x')->get();
        $rev = (float) $lines->sum('x');
        $known = $lines->filter(fn ($l) => (float) $l->cost > 0);
        $share = $rev > 0 ? (float) $known->sum('x') / $rev : 0;
        $sees = $user->can('view_purchase_price');

        if ($run > 0 || $goods > 0) {
            $out['facts'][] = __($run > 0 && $goods > 0 ? 'simple.f_spent_both' : ($run > 0 ? 'simple.f_spent_run' : 'simple.f_spent_goods'), ['run' => self::money($run), 'goods' => self::money($goods)]);
        } else {
            $out['facts'][] = __('simple.f_spent_none');
        }
        if ($sees && $share > 0.995) {
            $won = $sold - (float) $known->sum(fn ($l) => $l->q * $l->cost) - $run;
            $out['facts'][] = __($won >= 0 ? 'simple.f_won' : 'simple.f_lost', ['amount' => self::money(abs($won))]);
        } elseif ($sees && $known->isNotEmpty() && $share >= 0.3) {
            $won = (float) $known->sum(fn ($l) => $l->x - $l->q * $l->cost);
            $out['facts'][] = __($won >= 0 ? 'simple.f_part' : 'simple.f_part_lost', ['amount' => self::money(abs($won)), 'pct' => (int) round($share * 100)]);
        } elseif ($run > 0) {
            $left = $sold - $run;
            $out['facts'][] = __($left >= 0 ? 'simple.f_left' : 'simple.f_over', ['amount' => self::money(abs($left))]);
        }
        if (count(array_filter(array_column($bars, 'v'))) > 1) {
            $best = collect($bars)->sortByDesc('v')->first();
            $out['facts'][] = __('simple.f_best', ['day' => __('simple.days')[$best['dow']], 'amount' => self::money($best['v'])]);
        }
        $named = $lines->filter(fn ($l) => $l->sku !== self::ANY && $l->x > 0);
        if ($top = $named->first()) {
            $name = self::lineName($top->name, $top->vname, '', '');
            $earn = (float) $top->price - (float) $top->cost;
            $out['facts'][] = __('simple.f_top', ['name' => $name, 'amount' => self::money($top->x)])
                .($sees && (float) $top->cost > 0 && $earn > 0 ? ' '.__('simple.f_earn', ['amount' => self::money($earn)]) : '');
        }
        if ($user->can('product.update') && $sees && ($no = $named->first(fn ($l) => (float) $l->cost <= 0))) {
            $out['ask'] = ['id' => (int) $no->id, 'n' => self::lineName($no->name, $no->vname, '', '')];
        }
        $owed = $this->owing($user, $business_id);
        if ($owed->isNotEmpty()) {
            $out['facts'][] = trans_choice('simple.f_owed', $owed->count(), ['n' => $owed->count(), 'amount' => self::money($owed->sum('due'))]);
        }

        return ['title' => $title, 'say' => $say] + $out;
    }

    // ------------------------------------------------------------------ a sale

    /**
     * d: key, items [{id, qty}], amount (typed), what (its words), total (the price agreed), how cash|momo|credit,
     * contact_id | name, phone, paid, paid_how, over (sell even with none left), ack + reason (unusual).
     */
    public function sell($user, $business_id, array $d): array
    {
        $loc = $this->location($user, $business_id);
        $key = (string) ($d['key'] ?? '');
        if (! $user->can('sell.create') || ! $loc) {
            return self::no(__('simple.e_right'));
        }
        if (! preg_match('/^[A-Za-z0-9-]{10,60}$/', $key)) {
            return self::no(__('simple.e_wrong'));
        }
        if ($t = $this->byKey($business_id, $key)) {
            return $this->sold($user, $t);
        }
        if (! (new ModuleUtil())->isSubscribed($business_id)) {
            return ['ok' => false, 'ended' => true, 'msg' => __('simple.e_ended')];
        }

        // what was sold
        $lines = [];
        $sum = 0.0;
        $short = [];
        $in = array_slice(array_values(array_filter((array) ($d['items'] ?? []), 'is_array')), 0, 100);
        $rows = $in ? $this->productQuery($business_id, $loc)->whereIn('v.id', array_map(fn ($i) => (int) ($i['id'] ?? 0), $in))->get()->keyBy('id') : collect();
        $rates = $rows->pluck('tax')->filter()->unique()->isEmpty() ? collect() : DB::table('tax_rates')->where('business_id', $business_id)->whereIn('id', $rows->pluck('tax')->filter()->unique())->pluck('amount', 'id');
        foreach ($in as $i) {
            $r = $rows[(int) ($i['id'] ?? 0)] ?? null;
            $q = self::read($i['qty'] ?? null);
            if (! $r) {
                return self::no(__('simple.e_product'));
            }
            $name = self::lineName($r->name, $r->vname, '', '');
            if (! $q || $q <= 0 || (! $r->allow_decimal && floor($q) != $q)) {
                return self::no(__('simple.e_qty', ['name' => $name]));
            }
            if ($r->enable_stock && $q > (float) $r->stock) {
                $short[] = __((float) $r->stock > 0 ? 'simple.short' : 'simple.short_none', ['name' => $name, 'n' => self::qty($r->stock)]);
            }
            $lines[] = $this->line($r, $q, (float) $r->price, (float) ($rates[$r->tax] ?? 0));
            $sum += $q * (float) $r->price;
        }
        $typed = self::read($d['amount'] ?? null);
        if ($typed !== null && $typed > 0) {
            $any = self::any($business_id, $user->id);
            $lines[] = $this->anyLine($any, $typed, trim(mb_substr(strip_tags((string) ($d['what'] ?? '')), 0, 180)));
            $sum += $typed;
        }
        $sum = round($sum, 4);
        if (! $lines || $sum <= 0) {
            return self::no(__('simple.e_empty'));
        }

        // the price agreed with the customer
        $total = self::read($d['total'] ?? null);
        $total = $total === null || $total <= 0 ? $sum : $total;
        $discount = 0.0;
        if ($total < $sum - 0.004) {
            if (! $user->can('edit_product_discount_from_pos_screen') && ! $user->can('edit_product_price_from_pos_screen')) {
                return self::no(__('simple.e_price_right'));
            }
            $discount = round($sum - $total, 4);
        } elseif ($total > $sum + 0.004) {
            if (! $user->can('edit_product_price_from_pos_screen')) {
                return self::no(__('simple.e_price_right'));
            }
            $lines[] = $this->anyLine(self::any($business_id, $user->id), round($total - $sum, 4), __('simple.extra'));
        }

        if ($short && empty($d['over'])) {
            $allowed = ! empty((json_decode((string) DB::table('business')->where('id', $business_id)->value('pos_settings'), true) ?: [])['allow_overselling']);

            return ['ok' => false, 'ask' => $allowed ? 'over' : null, 'msg' => implode("\n", $short).($allowed ? '' : "\n".__('simple.short_fix')), 'yes' => __('simple.over_yes')];
        }

        // who, and how they pay
        $how = in_array($d['how'] ?? '', ['cash', 'momo', 'credit'], true) ? $d['how'] : 'cash';
        $paid = $total;
        if ($how === 'credit') {
            $paid = max(0, (float) self::read($d['paid'] ?? null));
            if ($paid >= $total - 0.004) {
                $paid = $total;   // all of it after all
            }
            $c = $this->customer($user, $business_id, $d);
            if (is_string($c)) {
                return self::no($c);
            }
        } else {
            $c = Contact::where('business_id', $business_id)->where('type', 'customer')->where('is_default', 1)->first();
            if (! $c) {
                return self::no(__('simple.e_wrong'));
            }
        }
        $method = $this->method($how === 'credit' ? ($d['paid_how'] ?? 'cash') : $how, $business_id, $loc);
        if ($paid > 0 && ! $method) {
            return self::no(__('simple.e_wrong'));
        }

        $this->register($user, $business_id, $loc);
        $fields = [
            'location_id' => $loc, 'contact_id' => $c->id, 'status' => 'final', 'products' => $lines, 'expected_product_rows' => count($lines), 'idempotency_key' => $key,
            'discount_type' => 'fixed', 'discount_amount' => self::in($discount), 'tax_rate_id' => null, 'tax_calculation_amount' => 0, 'shipping_charges' => 0,
            'final_total' => self::in($total), 'change_return' => 0, 'price_group' => 0, 'is_credit_sale' => $paid > 0 ? 0 : 1,
            'payment' => $paid > 0 ? [['amount' => self::in($paid), 'method' => $method, 'account_id' => $this->account($loc, $method), 'note' => '']] : [],
            'unusual_ack' => (string) ($d['ack'] ?? ''), 'unusual_reason' => (string) ($d['reason'] ?? ''),
        ];
        $r = $this->asTill($user, $fields);
        if ($t = $this->byKey($business_id, $key)) {
            return $this->sold($user, $t);
        }
        if (! empty($r['unusual']['warnings'])) {
            return self::unusual($r['unusual']);
        }

        return self::no(trim(strip_tags((string) ($r['msg'] ?? ''))) ?: __('simple.e_wrong'));
    }

    private static function no($msg): array
    {
        return ['ok' => false, 'msg' => $msg];
    }

    /** Something looks mistyped: the page shows it and asks before going on (App\Utils\Unusual). */
    private static function unusual(array $u): array
    {
        return ['ok' => false, 'ask' => 'unusual', 'msg' => implode("\n", array_map(fn ($w) => strip_tags((string) $w['text']), $u['warnings'])),
            'token' => $u['token'], 'serious' => (bool) $u['serious'], 'yes' => __('simple.unusual_yes')];
    }

    private function line($r, float $q, float $inc, float $rate): array
    {
        $exc = $rate > 0 ? $this->util->calc_percentage_base($inc, $rate) : $inc;

        return ['product_id' => $r->product_id, 'variation_id' => $r->id, 'quantity' => self::in($q), 'unit_price' => self::in($exc), 'unit_price_inc_tax' => self::in($inc),
            'item_tax' => self::in($inc - $exc), 'tax_id' => $r->tax ?: null, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'enable_stock' => (int) $r->enable_stock,
            'product_type' => $r->type, 'product_unit_id' => $r->unit_id, 'base_unit_multiplier' => 1, 'sell_line_note' => ''];
    }

    private function anyLine(Variation $v, float $amount, string $note): array
    {
        return ['product_id' => $v->product_id, 'variation_id' => $v->id, 'quantity' => 1, 'unit_price' => self::in($amount), 'unit_price_inc_tax' => self::in($amount), 'item_tax' => 0,
            'tax_id' => null, 'line_discount_type' => 'fixed', 'line_discount_amount' => 0, 'enable_stock' => 0, 'product_type' => 'single', 'product_unit_id' => $v->product->unit_id,
            'base_unit_multiplier' => 1, 'sell_line_note' => $note];
    }

    /** The bank or cash account this way of paying goes to at this branch, if the shop uses accounts. */
    private function account($location_id, $method)
    {
        $acc = json_decode((string) BusinessLocation::where('id', $location_id)->value('default_payment_accounts'), true) ?: [];

        return $acc[$method]['account'] ?? null;
    }

    public function byKey($business_id, $key): ?Transaction
    {
        return Transaction::where('business_id', $business_id)->where('type', 'sell')->where('idempotency_key', $key)->first();
    }

    /** The sale saved by the till's own code, as if its form had been sent. */
    private function asTill($user, array $fields): array
    {
        $real = app('request');
        $req = Request::create(url('pos'), 'POST', $fields, [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json',
            'HTTP_USER_AGENT' => (string) $real->userAgent(), 'REMOTE_ADDR' => (string) $real->ip()]);
        $req->setLaravelSession($real->session());
        $req->setUserResolver(fn () => $user);
        app()->instance('request', $req);
        try {
            $r = app(\App\Http\Controllers\SellPosController::class)->store($req);
        } finally {
            app()->instance('request', $real);
        }
        if ($r instanceof JsonResponse) {
            $r = $r->getData(true);
        }

        return is_array($r) ? $r : [];
    }

    /** The customer who takes on credit: one of the shop's, or a new one by name. Returns a sentence when it cannot be. */
    private function customer($user, $business_id, array $d)
    {
        $phone = trim(mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($d['phone'] ?? '')), 0, 30));
        $name = trim(mb_substr(strip_tags((string) ($d['name'] ?? '')), 0, 120));
        $mine = fn () => Contact::where('business_id', $business_id)->whereIn('type', ['customer', 'both'])->where('is_default', 0);
        $c = ! empty($d['contact_id']) ? $mine()->find((int) $d['contact_id']) : null;
        if (! $c && $name !== '') {
            $c = $mine()->where('name', 'like', '%'.addcslashes(mb_substr($name, 0, 3), '%_\\').'%')->get(['id', 'name', 'mobile'])->first(fn ($x) => self::plain($x->name) === self::plain($name));
            $c = $c ? $mine()->find($c->id) : null;
        }
        if ($c) {
            if ($phone !== '' && trim((string) $c->mobile) === '' && $user->can('customer.update')) {
                $c->mobile = $phone;
                $c->save();
            }

            return $c;
        }
        if (mb_strlen($name) < 2) {
            return __('simple.e_name');
        }
        if (! $user->can('customer.create')) {
            return __('simple.e_right');
        }
        $r = (new ContactUtil())->createNewContact(['business_id' => $business_id, 'type' => 'customer', 'name' => $name, 'first_name' => $name, 'mobile' => $phone,
            'created_by' => $user->id, 'contact_status' => 'active']);

        return $r['data'];
    }

    // ------------------------------------------------------------------ the receipt

    /** What is shown once a sale is saved, and the message for the customer. */
    public function sold($user, Transaction $t): array
    {
        $t->load('contact');
        $paid = round((float) (new TransactionUtil())->getTotalPaid($t->id), 2);
        $total = round((float) $t->final_total, 2);
        $due = round(max(0, $total - $paid), 2);
        $lines = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->where('l.transaction_id', $t->id)->whereNull('l.parent_sell_line_id')->orderBy('l.id')->get(['l.quantity', 'l.unit_price_inc_tax', 'l.sell_line_note', 'p.name', 'p.sku', 'v.name as vname']);
        $rows = [];
        foreach ($lines as $l) {
            $n = self::lineName($l->name, $l->vname, $l->sell_line_note, $l->sku);
            if ($n !== '') {
                $rows[] = '• '.$n.($l->sku === self::ANY ? '' : ' x'.self::qty($l->quantity)).(count($lines) > 1 ? ' : '.self::num($l->quantity * $l->unit_price_inc_tax) : '');
            }
        }
        $methods = $this->methods($t->business_id, $t->location_id)['names'];
        $m = $paid > 0 ? DB::table('transaction_payments')->where('transaction_id', $t->id)->where('is_return', 0)->where('amount', '>', 0)->orderBy('id')->value('method') : null;
        $text = ['*'.DB::table('business')->where('id', $t->business_id)->value('name').'*'];
        $text = array_merge($text, $rows);
        if ((float) $t->discount_amount > 0 && $t->discount_type === 'fixed') {
            $text[] = __('simple.r_less', ['amount' => self::money((float) $t->discount_amount)]);
        }
        $text[] = __('simple.r_total', ['amount' => self::money($total)]);
        if ($paid > 0) {
            $text[] = __('simple.r_paid', ['amount' => self::money($paid), 'how' => $methods[$m] ?? '']);
        }
        if ($due > 0) {
            $text[] = __($paid > 0 ? 'simple.r_left' : 'simple.r_credit', ['amount' => self::money($due)]);
        }
        $text[] = __('simple.r_no', ['no' => $t->invoice_no, 'date' => Carbon::parse($t->transaction_date)->format('d/m/Y')]);
        try {
            if ($url = CustomerWhatsApp::invoiceUrl($t)) {
                $text[] = $url;
            }
        } catch (\Throwable $e) {
            // the message goes without the link
        }
        $text[] = __('simple.r_thanks');
        $to = CustomerWhatsApp::number($t->contact);

        return ['ok' => true, 'sale' => ['id' => $t->id, 'a' => $total, 'due' => $due, 'c' => $t->contact && ! $t->contact->is_default ? $t->contact->name : '',
            'text' => implode("\n", $text), 'wa' => (string) $to]];
    }

    // ------------------------------------------------------------------ money spent, goods bought, a debt paid

    /** The first sentence of an assistant's refusal. */
    private static function why(array $r): array
    {
        return self::no(trim(implode("\n", array_unique(array_column($r['errors'] ?? [], 'msg')))) ?: __('simple.e_wrong'));
    }

    /** d: amount, what (transport…), note, how */
    public function spend($user, $business_id, array $d): array
    {
        if (! ExpenseAssistant::available($user, $business_id)) {
            return self::no(__('simple.e_right'));
        }
        $loc = $this->location($user, $business_id);
        $this->register($user, $business_id, $loc);
        $r = (new ExpenseAssistant($this->util))->create($user, $business_id, ['category_new' => trim((string) ($d['what'] ?? '')) ?: __('pexp.cat_other'), 'what' => (string) ($d['note'] ?? ''),
            'amount' => self::read($d['amount'] ?? null), 'pay' => 'paid', 'method' => $this->method($d['how'] ?? 'cash', $business_id, $loc), 'location_id' => $loc]);

        return $r['ok'] ? ['ok' => true, 'say' => __('simple.saved')] : self::why($r);
    }

    /**
     * d: id (a product) | what (words), qty, total, how, price (to add it to the products), ack + reason.
     * A product that is counted goes into the stock; one that is not, or something new, is money spent on goods.
     */
    public function buy($user, $business_id, array $d): array
    {
        $loc = $this->location($user, $business_id);
        $total = self::read($d['total'] ?? null);
        $qty = self::read($d['qty'] ?? null);
        $what = trim(mb_substr(strip_tags((string) ($d['what'] ?? '')), 0, 150));
        if ($total === null || $total <= 0) {
            return self::no(__('simple.e_amount'));
        }
        $p = null;
        $rows = $this->productQuery($business_id, $loc);
        if (! empty($d['id'])) {
            $p = $rows->where('v.id', (int) $d['id'])->first();
        } elseif ($what !== '') {
            $p = $rows->where('p.name', 'like', mb_substr($what, 0, 1).'%')->get()->first(fn ($r) => self::plain(self::lineName($r->name, $r->vname, '', '')) === self::plain($what));
        }
        if (! $p && mb_strlen($what) < 2) {
            return self::no(__('simple.e_what'));
        }
        $price = self::read($d['price'] ?? null);
        if (! $p && $price > 0) {
            if (! $qty || $qty <= 0) {
                return self::no(__('simple.e_qty', ['name' => $what]));
            }
            // something new to sell: a product first (counted from now), then the goods
            $n = $this->newProduct($user, $business_id, $loc, ['name' => $what, 'price' => $price, 'count' => 0, 'cost' => $total / $qty]);
            if (! $n['ok']) {
                return $n;
            }
            $p = $this->productQuery($business_id, $loc)->where('v.id', $n['id'])->first();
        }
        $how = $this->method($d['how'] ?? 'cash', $business_id, $loc);
        if ($p && $p->enable_stock) {
            if (! PurchaseAssistant::available($user, $business_id)) {
                return self::no(__('simple.e_right'));
            }
            if (! $qty || $qty <= 0) {
                return self::no(__('simple.e_qty', ['name' => $p->name]));
            }
            $r = (new PurchaseAssistant($this->util))->create($user, $business_id, ['market' => 1, 'location_id' => $loc, 'pay' => 'all', 'method' => $how,
                'lines' => [['vid' => $p->id, 'unit_id' => $p->unit_id, 'qty' => $qty, 'total' => $total]]], $d['ack'] ?? null, $d['reason'] ?? null);
            if (! $r['ok'] && ! empty($r['unusual']['warnings']) && ($d['ack'] ?? '') !== $r['unusual']['token']) {
                return self::unusual($r['unusual']);
            }
            if ($r['ok']) {
                $this->costIs($business_id, $p->id, $total / $qty);
            }

            return $r['ok'] ? ['ok' => true, 'say' => __('simple.bought', ['name' => $p->name, 'n' => self::qty($qty)])] : self::why($r);
        }
        if ($p && $qty > 0) {
            $this->costIs($business_id, $p->id, $total / $qty);
        }
        $name = $p ? self::lineName($p->name, $p->vname, '', '') : $what;

        return $this->spend($user, $business_id, ['what' => __('simple.cat_goods'), 'note' => $name.($qty > 0 ? ' x'.self::qty($qty) : ''), 'amount' => $total, 'how' => $d['how'] ?? 'cash']);
    }

    /** d: id (the customer), amount, how */
    public function paid($user, $business_id, array $d): array
    {
        if (! CustomerPaymentAssistant::available($user, $business_id)) {
            return self::no(__('simple.e_right'));
        }
        $loc = $this->location($user, $business_id);
        $this->register($user, $business_id, $loc);
        $a = new CustomerPaymentAssistant($this->util);
        $c = $a->customer($user, $business_id, (int) ($d['id'] ?? 0));
        $amount = self::read($d['amount'] ?? null);
        if (! $c) {
            return self::no(__('simple.e_who'));
        }
        $all = $amount !== null && $amount >= $c['due'] - 0.004 && $amount <= $c['due'] + 0.004;
        $how = $this->method($d['how'] ?? 'cash', $business_id, $loc);
        $r = $a->create($user, $business_id, ['contact_id' => $c['id'], 'mode' => $all ? 'all' : 'part', 'amount' => $amount, 'method' => $how, 'location_id' => $loc]);
        if (! $r['ok']) {
            return self::why($r);
        }
        $left = round(max(0, $c['due'] - $amount), 2);
        $text = ['*'.DB::table('business')->where('id', $business_id)->value('name').'*',
            __('simple.p_got', ['name' => $c['name'], 'amount' => self::money($amount), 'how' => $this->methods($business_id, $loc)['names'][$how] ?? '']),
            $left > 0 ? __('simple.r_left', ['amount' => self::money($left)]) : __('simple.p_clear'), __('simple.r_thanks')];

        return ['ok' => true, 'paid' => ['a' => $amount, 'left' => $left, 'c' => $c['name'], 'text' => implode("\n", $text),
            'wa' => (string) CustomerWhatsApp::number(Contact::find($c['id']))]];
    }

    // ------------------------------------------------------------------ products

    /** d: id (none = a new one), name, price, count (empty = not counted / unchanged), cost, hide */
    public function product($user, $business_id, array $d): array
    {
        $loc = $this->location($user, $business_id);
        $price = self::read($d['price'] ?? null);
        $count = self::read($d['count'] ?? null);
        $cost = self::read($d['cost'] ?? null);
        $name = trim(mb_substr(strip_tags((string) ($d['name'] ?? '')), 0, 190));
        if (empty($d['id'])) {
            $r = $this->newProduct($user, $business_id, $loc, ['name' => $name, 'price' => $price, 'count' => $count, 'cost' => $cost]);

            return $r['ok'] ? ['ok' => true, 'say' => __('simple.added', ['name' => $name]), 'id' => $r['id']] : $r;
        }
        $row = $this->productQuery($business_id, $loc)->where('v.id', (int) $d['id'])->first();
        if (! $row) {
            return self::no(__('simple.e_product'));
        }
        if (! $user->can('product.update')) {
            return self::no(__('simple.e_right'));
        }
        if (! empty($d['hide'])) {
            $p = Product::where('business_id', $business_id)->findOrFail($row->product_id);
            $p->is_inactive = 1;
            $p->save();

            return ['ok' => true, 'say' => __('simple.hidden', ['name' => $row->name])];
        }
        $fail = null;
        try {
            DB::transaction(function () use ($user, $business_id, $loc, $row, $name, $price, $count, $cost, &$fail) {
                $p = Product::where('business_id', $business_id)->findOrFail($row->product_id);
                if ($name !== '' && $row->type === 'single' && $name !== $p->name) {
                    if ($this->taken($business_id, $name, $p->id)) {
                        $fail = self::no(__('simple.e_same', ['name' => $name]));
                        throw new \RuntimeException('stop');
                    }
                    $p->name = $name;
                    $p->save();
                }
                if ($price !== null && $price <= 0) {
                    $fail = self::no(__('simple.e_price'));
                    throw new \RuntimeException('stop');
                }
                if ($price !== null && abs($price - (float) $row->price) > 0.004) {
                    $r = (new PriceAssistant($this->util))->create($user, $business_id, ['vid' => $row->id, 'prices' => [$row->unit_id => $price]]);
                    if (! $r['ok']) {
                        $fail = self::why($r);
                        throw new \RuntimeException('stop');
                    }
                }
                if ($cost !== null && $cost >= 0 && $user->can('view_purchase_price') && abs($cost - (float) $row->dpp_inc_tax) > 0.004) {
                    $this->costIs($business_id, $row->id, $cost);
                }
                if ($count !== null) {
                    if (! $p->enable_stock) {
                        $p->enable_stock = 1;   // counted from now on
                        $p->save();
                    }
                    $now = (float) VariationLocationDetails::where('variation_id', $row->id)->where('location_id', $loc)->value('qty_available');
                    if (abs($count - $now) > 0.00001) {
                        $r = (new StockCheckAssistant($this->util))->create($user, $business_id, ['vid' => $row->id, 'location_id' => $loc, 'counted' => $count, 'reason' => 'recount']);
                        if (! $r['ok']) {
                            $fail = self::why($r);
                            throw new \RuntimeException('stop');
                        }
                    }
                }
            });
        } catch (\RuntimeException $e) {
            if ($fail) {
                return $fail;
            }
            throw $e;
        }

        return ['ok' => true, 'say' => __('simple.saved')];
    }

    private function taken($business_id, $name, $except = 0): bool
    {
        return Product::where('business_id', $business_id)->where('is_inactive', 0)->where('id', '!=', $except)->where('name', 'like', addcslashes(mb_substr($name, 0, 1), '%_\\').'%')
            ->pluck('name')->contains(fn ($n) => self::plain($n) === self::plain($name));
    }

    private function newProduct($user, $business_id, $location_id, array $d): array
    {
        if (! ProductAssistant::available($user, $business_id)) {
            return self::no(__('simple.e_right'));
        }
        if (mb_strlen((string) $d['name']) < 2) {
            return self::no(__('simple.e_name'));
        }
        if (! $d['price'] || $d['price'] <= 0) {
            return self::no(__('simple.e_price'));
        }
        if ($this->taken($business_id, $d['name'])) {
            return self::no(__('simple.e_same', ['name' => $d['name']]));
        }
        // counted in the shop's own first unit ("Pieces"); not the "service" one made for typed amounts
        $service = DB::table('products')->where('business_id', $business_id)->where('sku', self::ANY)->value('unit_id');
        $unit = Unit::where('business_id', $business_id)->whereNull('base_unit_id')->orderByRaw('id = ? ASC', [(int) $service])->orderBy('id')->value('id');
        $r = (new ProductAssistant($this->util))->create($user, $business_id, ['name' => $d['name'], 'kind' => $d['count'] === null ? 'service' : 'stock', 'unit_id' => $unit, 'unit_new' => $unit ? '' : 'Pieces',
            'price' => $d['price'], 'cost' => $d['cost'], 'qty' => $d['count'] > 0 ? $d['count'] : null, 'location_id' => $location_id]);

        return $r['ok'] ? ['ok' => true, 'id' => (int) $r['variation_id']] : self::why($r);
    }

    /**
     * What one costs the shop. The goods that went into the stock with no cost (typed as a count only) take it too, so
     * the profit of the sales already made from them becomes right.
     */
    public function costIs($business_id, $variation_id, $cost): void
    {
        $v = Variation::with('product.product_tax')->whereHas('product', fn ($q) => $q->where('business_id', $business_id))->findOrFail($variation_id);
        $rate = (float) optional($v->product->product_tax)->amount;
        $exc = $rate > 0 ? $this->util->calc_percentage_base($cost, $rate) : $cost;
        $v->dpp_inc_tax = $cost;
        $v->default_purchase_price = $exc;
        $v->profit_percent = $exc > 0 ? $this->util->get_percent($exc, $v->default_sell_price) : 0;
        $v->save();
        if ($cost <= 0) {
            return;
        }
        $lines = PurchaseLine::where('variation_id', $variation_id)->where('purchase_price_inc_tax', 0)
            ->whereHas('transaction', fn ($q) => $q->where('business_id', $business_id)->where('type', 'opening_stock'))->get();
        foreach ($lines as $l) {
            $l->pp_without_discount = $exc;
            $l->purchase_price = $exc;
            $l->item_tax = $cost - $exc;
            $l->purchase_price_inc_tax = $cost;
            $l->save();
        }
        foreach ($lines->pluck('transaction_id')->unique() as $id) {
            $t = Transaction::find($id);
            $sum = (float) PurchaseLine::where('transaction_id', $id)->selectRaw('SUM(quantity * purchase_price_inc_tax) x')->value('x');
            $t->total_before_tax = $sum;
            $t->final_total = $sum;
            $t->save();
        }
    }

    // ------------------------------------------------------------------ taking back an entry of today

    /** Only what the page shows today, through each screen's own Delete (its rights, its traces). */
    public function undo($user, $business_id, $kind, $id): array
    {
        $loc = $this->location($user, $business_id);
        $e = collect($this->events($user, $business_id, $loc, self::boss($user)))->first(fn ($x) => $x['k'] === $kind && $x['id'] === (int) $id);
        if (! $e || ! $e['u']) {
            return self::no(__('simple.e_undo'));
        }
        if ($kind === 'paid') {
            return $this->undoPayment((int) $id, $business_id);
        }
        $r = match ($kind) {
            'sale' => app(\App\Http\Controllers\SellPosController::class)->destroy($id),
            'spend' => app(\App\Http\Controllers\ExpenseController::class)->destroy($id),
            'buy' => app(\App\Http\Controllers\PurchaseController::class)->destroy($id),
        };

        return ! empty($r['success']) ? ['ok' => true, 'say' => __('simple.undone')] : self::no(trim(strip_tags((string) ($r['msg'] ?? ''))) ?: __('simple.e_wrong'));
    }

    private function undoPayment(int $id, $business_id): array
    {
        $parts = TransactionPayment::where('business_id', $business_id)->where(fn ($q) => $q->where('parent_id', $id)->orWhere(fn ($w) => $w->where('id', $id)->whereNotNull('transaction_id')))
            ->get(['id', 'transaction_id', 'amount', 'method', 'created_by']);
        $r = app(\App\Http\Controllers\TransactionPaymentController::class)->destroy($id);
        if (empty($r['success'])) {
            return self::no(trim(strip_tags((string) ($r['msg'] ?? ''))) ?: __('simple.e_wrong'));
        }
        // the money leaves the drawer it was put in, while that drawer is still open
        foreach ($parts as $p) {
            $row = CashRegisterTransaction::where('transaction_id', $p->transaction_id)->where('transaction_type', 'sell')->where('pay_method', $p->method)->where('amount', $p->amount)
                ->whereIn('cash_register_id', CashRegister::where('business_id', $business_id)->where('user_id', $p->created_by)->where('status', 'open')->pluck('id'))->orderByDesc('id')->first();
            if ($row) {
                $row->delete();
            }
        }

        return ['ok' => true, 'say' => __('simple.undone')];
    }

    // ------------------------------------------------------------------ a helper

    /** An access for the person who sells: d: name, username, password. The ready-made "Salesperson" role. */
    public function helper($user, $business_id, array $d): array
    {
        if (! $user->can('user.create')) {
            return self::no(__('simple.e_right'));
        }
        $name = trim(mb_substr(strip_tags((string) ($d['name'] ?? '')), 0, 60));
        $login = mb_strtolower(trim((string) ($d['username'] ?? '')));
        $pass = (string) ($d['password'] ?? '');
        if (mb_strlen($name) < 2) {
            return self::no(__('simple.e_name'));
        }
        if (! preg_match('/^[a-z0-9._-]{4,40}$/', $login)) {
            return self::no(__('simple.e_login'));
        }
        if (mb_strlen($pass) < 6) {
            return self::no(__('simple.e_pass'));
        }
        $mu = new ModuleUtil();
        if (! $mu->isSubscribed($business_id)) {
            return ['ok' => false, 'ended' => true, 'msg' => __('simple.e_ended')];
        }
        if (! $mu->isQuotaAvailable('users', $business_id)) {
            return self::no(trim(strip_tags((string) $mu->quotaMessage('users', $business_id))));
        }
        $ext = (string) $mu->getUsernameExtension();
        if (User::where('username', $login.$ext)->exists()) {
            return self::no(__('simple.e_login_taken'));
        }
        $role = ReadyRoles::add($business_id, 'seller', $user->language === 'en' ? 'en' : 'fr');
        $req = Request::create(url('users'), 'POST', ['first_name' => $name, 'username' => $login, 'password' => $pass, 'allow_login' => 1, 'is_active' => 'active', 'role' => $role->id,
            'access_all_locations' => 'access_all_locations']);
        $req->setLaravelSession(request()->session());
        $req->setUserResolver(fn () => $user);
        $u = DB::transaction(function () use ($mu, $req, $user) {
            $u = $mu->createUser($req);
            if ($u instanceof \App\User) {
                $u->language = $user->language;
                $u->save();
                event(new \App\Events\UserCreatedOrModified($u, 'added'));
            }

            return $u;
        });

        return $u instanceof \App\User ? ['ok' => true, 'say' => __('simple.helper_ok', ['name' => $name, 'login' => $u->username])] : self::no(__('simple.e_wrong'));
    }
}
