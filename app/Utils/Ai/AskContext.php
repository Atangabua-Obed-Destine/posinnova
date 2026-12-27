<?php

namespace App\Utils\Ai;

use App\Business;
use App\Utils\BusinessReview;
use App\Utils\ReportGuide;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: what makes the AI assistant aware of the situation it is asked in —
 *  - the business's profile (kind, modules, locations, how many products, categories, staff: counts only),
 *  - today and the last 7 days,
 *  - the products named in the question (price, cost, margin, stock, recent sales, expiry),
 *  - the page the person is on (which report, the period and location shown, and that period's figures),
 *  - who is asking (their role and the reports they may open — never their name).
 */
class AskContext
{
    protected $tu;

    protected $bid;

    protected $perm;

    public function __construct($business_id, $permitted, TransactionUtil $tu = null)
    {
        $this->bid = (int) $business_id;
        $this->perm = $permitted;
        $this->tu = $tu ?: new TransactionUtil();
    }

    protected function scoped($q, $col)
    {
        if (! empty($this->perm) && $this->perm !== 'all') {
            $q->whereIn($col, (array) $this->perm);
        }

        return $q;
    }

    protected static function r($n)
    {
        return $n === null ? null : (int) round((float) $n);
    }

    // ------------------------------------------------------------------ the business

    public function profile()
    {
        $biz = Business::find($this->bid);
        $locs = DB::table('business_locations')->where('business_id', $this->bid)->where('is_active', 1);
        if ($this->perm !== 'all') {
            $locs->whereIn('id', (array) $this->perm);
        }
        $first = $this->scoped(DB::table('transactions')->where('business_id', $this->bid)->where('type', 'sell')->where('status', 'final'), 'location_id')->min('transaction_date');
        $s = \App\Utils\CashCount::settings($this->bid);

        return [
            'kind' => \App\Utils\BusinessTypes::of($biz),
            'modules' => array_values((array) $biz->enabled_modules),
            'locations' => $locs->pluck('name')->all(),
            'products_active' => DB::table('products')->where('business_id', $this->bid)->where('is_inactive', 0)->count(),
            'products_with_stock_tracking' => DB::table('products')->where('business_id', $this->bid)->where('is_inactive', 0)->where('enable_stock', 1)->count(),
            'categories' => DB::table('categories')->where('business_id', $this->bid)->whereNull('deleted_at')->where('parent_id', 0)->count(),
            'staff_accounts' => DB::table('users')->where('business_id', $this->bid)->where('status', 'active')->whereNull('deleted_at')->count(),
            'customers' => DB::table('contacts')->where('business_id', $this->bid)->whereIn('type', ['customer', 'both'])->count(),
            'suppliers' => DB::table('contacts')->where('business_id', $this->bid)->whereIn('type', ['supplier', 'both'])->count(),
            'selling_since' => $first ? substr($first, 0, 10) : null,
            'currency' => optional($biz->currency)->code ?: 'XAF',
            'settings' => ['blind_cash_count' => ! empty($s['pi_blind_cash_count']), 'reminders' => empty($s['pi_reminders_off']),
                'product_expiry' => (bool) $biz->enable_product_expiry, 'lot_numbers' => (bool) $biz->enable_lot_number],
        ];
    }

    /** Sales and gross profit between two dates (and a location), the Profit / Loss way. */
    public function totals(Carbon $s, Carbon $e, $location_id = null)
    {
        $q = $this->scoped(DB::table('transactions')->where('business_id', $this->bid)->where('type', 'sell')->where('status', 'final'), 'location_id')
            ->whereDate('transaction_date', '>=', $s->format('Y-m-d'))->whereDate('transaction_date', '<=', $e->format('Y-m-d'));
        if ($location_id) {
            $q->where('location_id', $location_id);
        }
        $row = (clone $q)->selectRaw('COALESCE(SUM(final_total), 0) sales, COUNT(*) n')->first();
        $x = $this->scoped(DB::table('transactions')->where('business_id', $this->bid)->whereIn('type', ['expense', 'expense_refund']), 'location_id')
            ->whereDate('transaction_date', '>=', $s->format('Y-m-d'))->whereDate('transaction_date', '<=', $e->format('Y-m-d'));
        if ($location_id) {
            $x->where('location_id', $location_id);
        }
        $gp = (float) $this->tu->getGrossProfit($this->bid, $s->format('Y-m-d'), $e->format('Y-m-d'), $location_id ?: null, null, $this->perm);

        return ['from' => $s->format('Y-m-d'), 'to' => $e->format('Y-m-d'), 'sales' => self::r($row->sales), 'number_of_sales' => (int) $row->n,
            'gross_profit' => self::r($gp), 'expenses' => self::r($x->sum(DB::raw('IF(type = "expense_refund", -1, 1) * final_total')))];
    }

    public function recent()
    {
        $t = Carbon::today();

        return ['today' => $this->totals($t, $t), 'yesterday' => $this->totals($t->copy()->subDay(), $t->copy()->subDay()),
            'last_7_days' => $this->totals($t->copy()->subDays(6), $t), 'the_7_days_before' => $this->totals($t->copy()->subDays(13), $t->copy()->subDays(7))];
    }

    /** Clinic activity of the last 30 days (counts and money by service; no patient or doctor names). */
    public function clinic()
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('visits')) {
            return null;
        }
        $from = Carbon::today()->subDays(29)->format('Y-m-d');
        $visits = DB::table('visits')->where('business_id', $this->bid)->whereDate('created_at', '>=', $from);
        $out = ['last_30_days' => ['visits' => (clone $visits)->count(), 'new_patients' => DB::table('contacts')->where('business_id', $this->bid)
            ->whereDate('created_at', '>=', $from)->whereIn('type', ['customer', 'both'])->count(),
            'doctors_seeing_patients' => (clone $visits)->whereNotNull('doctor_id')->distinct()->count('doctor_id')]];
        if (\Illuminate\Support\Facades\Schema::hasTable('visit_charges')) {
            $out['last_30_days']['billed_by_service'] = DB::table('visit_charges')->where('business_id', $this->bid)->whereDate('created_at', '>=', $from)
                ->where('charge_type', '!=', 'deposit')->groupBy('charge_type')->selectRaw('charge_type, ROUND(SUM(amount)) amount')->pluck('amount', 'charge_type')->all();
        }

        return $out;
    }

    /**
     * A hotel or a guest house: how full, what a night brings in, what each part of the house earned, where bookings come
     * from, the nights to come, the gym and the pressing, what guests think. Figures only, no guest's name.
     */
    public function hotel()
    {
        if (! \App\Utils\Hotel::enabled($this->bid)) {
            return null;
        }
        $F = \App\Utils\HotelFigures::class;
        $I = \App\Utils\HotelIncome::class;
        $t = Carbon::today();
        $mods = (array) json_decode((string) DB::table('business')->where('id', $this->bid)->value('enabled_modules'), true);
        $names = ['rooms' => 'rooms', 'food' => 'restaurant', 'bar' => 'bar', 'hall' => 'hire of the halls', 'gym' => 'gym', 'pressing' => 'pressing (laundry)', 'stay' => 'other services to guests', 'tax' => 'tourist tax (belongs to the council)', 'other' => 'other sales'];
        $span = function (Carbon $a, Carbon $b) use ($F, $I, $mods, $names) {
            $o = ($d = $F::nightsOver($this->bid, $a, $b)) ? $F::occupancy($this->bid, $d[0], $d[1]) : null;
            $parts = $I::totals($I::rows($this->bid, $a->format('Y-m-d'), $b->format('Y-m-d'), null, $this->perm));
            $x = ['from' => $a->format('Y-m-d'), 'to' => $b->format('Y-m-d'), 'nights_counted_until' => $d ? $d[1]->format('Y-m-d') : null,
                'occupancy_pct' => $o['kpi']['occupancy'] ?? null, 'nights_sold' => $o['kpi']['sold'] ?? 0, 'average_price_of_a_night' => self::r($o['kpi']['adr'] ?? null), 'earned_per_room_per_night' => self::r($o['kpi']['revpar'] ?? null),
                'sales_by_part_of_the_house' => array_combine(array_map(fn ($k) => $names[$k], array_keys($parts)), array_map(fn ($v) => self::r($v), $parts)),
                'bookings' => $F::bookings($this->bid, $a, $b), 'halls_gym_and_pressing' => $F::services($this->bid, $a, $b, $mods)];
            if ($o) {
                $x['room_types'] = $o['by_type']->map(fn ($r) => ['name' => $r['name'], 'rooms' => $r['rooms'], 'nights_sold' => $r['nights'], 'occupancy_pct' => $r['pct'], 'brought_in' => self::r($r['revenue'])])->all();
                $x['nights_by_booking_source'] = $o['sources']->pluck('nights', 'source')->all();
            }

            return $x;
        };
        $lm = $t->copy()->subMonthNoOverflow();
        [$owed, $stays] = $F::owed($this->bid);
        $rooms = DB::table('hotel_rooms')->where('business_id', $this->bid)->where('is_active', 1);
        $res = fn () => DB::table('hotel_reservations')->where('business_id', $this->bid);
        $rate = $res()->whereNotNull('wa_rating')->where('wa_rated_at', '>=', $t->copy()->subDays(89));

        return [
            'now' => ['rooms' => (clone $rooms)->count(), 'rooms_to_clean' => (clone $rooms)->where('hk_status', 'dirty')->count(), 'guests_in_the_house' => $res()->where('status', 'checked_in')->count(),
                'arrivals_expected_today' => $res()->whereIn('status', ['confirmed', 'tentative'])->whereDate('arrival', $t->format('Y-m-d'))->count(), 'leaving_today' => $res()->where('status', 'checked_in')->whereDate('departure', '<=', $t->format('Y-m-d'))->count(),
                'bookings_waiting_for_an_answer' => $res()->where('status', 'tentative')->count(), 'guests_owe' => self::r($owed), 'stays_not_paid' => $stays],
            'this_month_so_far' => $span($t->copy()->startOfMonth(), $t), 'last_month' => $span($lm->copy()->startOfMonth(), $lm->copy()->endOfMonth()->startOfDay()), 'last_7_days' => $span($t->copy()->subDays(6), $t),
            'next_14_nights' => array_map(fn ($d) => ['night' => $d['date']->format('Y-m-d D'), 'rooms_taken' => $d['taken'], 'of' => $d['sellable']], $F::ahead($this->bid)),
            'guest_ratings_last_90_days' => ['answers' => (clone $rate)->count(), 'average' => round((float) (clone $rate)->avg('wa_rating'), 1)],
        ];
    }

    /** What was spent, by kind of expense, this month and last month. */
    public function spending()
    {
        $rv = new BusinessReview($this->tu);
        $t = Carbon::today();
        $lm = $t->copy()->subMonthNoOverflow();
        $of = fn ($a, $b) => array_map(fn ($r) => ['kind' => $r['name'] !== '' ? $r['name'] : 'no category', 'amount' => self::r($r['amount'])], array_slice($rv->expensesByCategory($this->bid, null, $a, $b, $this->perm)['rows'], 0, 15));

        return ['this_month_so_far' => $of($t->copy()->startOfMonth(), $t), 'last_month' => $of($lm->copy()->startOfMonth(), $lm->copy()->endOfMonth())];
    }

    /** Money in each cash box, Mobile Money and bank account now: only for people who may see the accounts. */
    public function accounts($user)
    {
        if (! $user->can('account.access') || ! \Illuminate\Support\Facades\Schema::hasTable('accounts')) {
            return null;
        }

        return DB::table('accounts as a')->leftJoin('account_transactions as x', fn ($j) => $j->on('x.account_id', '=', 'a.id')->whereNull('x.deleted_at'))->where('a.business_id', $this->bid)->where('a.is_closed', 0)->whereNull('a.deleted_at')
            ->groupBy('a.id', 'a.name')->selectRaw("a.name, COALESCE(SUM(IF(x.type = 'credit', x.amount, -1 * x.amount)), 0) balance")->limit(20)->get()->map(fn ($r) => ['name' => $r->name, 'balance' => self::r($r->balance)])->all();
    }

    // ------------------------------------------------------------------ the question

    const STOP = ['what', 'which', 'when', 'where', 'much', 'many', 'does', 'have', 'with', 'from', 'that', 'this', 'about', 'stock', 'sell', 'sold', 'sales',
        'price', 'prices', 'margin', 'profit', 'should', 'could', 'would', 'there', 'their', 'month', 'week', 'year', 'today', 'business', 'product', 'products',
        'quel', 'quelle', 'quels', 'combien', 'pour', 'dans', 'avec', 'mois', 'semaine', 'année', 'produit', 'produits', 'vente', 'ventes', 'marge', 'bénéfice',
        'stocker', 'acheter', 'commander', 'order', 'buy', 'best', 'worst', 'more', 'less', 'last', 'next', 'faire', 'est-ce', 'comment', 'pourquoi', 'why', 'how',
        'category', 'categories', 'catégorie', 'catégories', 'brand', 'marque', 'customers', 'clients', 'doing', 'going', 'well', 'investir', 'invest'];

    /** The products named in the question: price, cost, margin, stock, sales of the last 30 and 90 days, next expiry. */
    public function products($question)
    {
        $words = array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($question)),
            fn ($w) => mb_strlen($w) >= 4 && ! in_array($w, self::STOP, true) && ! ctype_digit($w))));
        if (! $words) {
            return [];
        }
        $q = DB::table('products as p')->join('variations as v', 'v.product_id', '=', 'p.id')->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->where('p.business_id', $this->bid)->whereNull('v.deleted_at')
            ->where(function ($w) use ($words) {
                foreach (array_slice($words, 0, 6) as $word) {
                    $w->orWhere('p.name', 'like', '%' . $word . '%')->orWhere('v.sub_sku', $word);
                }
            })
            ->select('v.id as vid', 'p.id as pid', 'p.name', 'v.name as vname', 'p.type', 'c.name as category', 'v.sell_price_inc_tax', 'v.dpp_inc_tax', 'p.alert_quantity', 'p.enable_stock', 'p.is_inactive')
            ->limit(8)->get();
        if ($q->isEmpty()) {
            return [];
        }
        $vids = $q->pluck('vid')->all();
        $stock = $this->scoped(DB::table('variation_location_details')->whereIn('variation_id', $vids), 'location_id')
            ->groupBy('variation_id')->selectRaw('variation_id, SUM(qty_available) q')->pluck('q', 'variation_id');
        $sold = function ($days) use ($vids) {
            return $this->scoped(DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
                ->where('t.business_id', $this->bid)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('l.variation_id', $vids)
                ->whereDate('t.transaction_date', '>=', Carbon::today()->subDays($days - 1)->format('Y-m-d')), 't.location_id')
                ->groupBy('l.variation_id')->selectRaw('l.variation_id, SUM(l.quantity - l.quantity_returned) q, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) v')
                ->get()->keyBy('variation_id');
        };
        $s30 = $sold(30);
        $s90 = $sold(90);
        $last = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $this->bid)
            ->where('t.type', 'sell')->where('t.status', 'final')->whereIn('l.variation_id', $vids)->groupBy('l.variation_id')
            ->selectRaw('l.variation_id, MAX(t.transaction_date) d')->pluck('d', 'variation_id');
        $exp = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')->where('t.business_id', $this->bid)
            ->whereIn('pl.variation_id', $vids)->whereNotNull('pl.exp_date')
            ->whereRaw('(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned) > 0')
            ->groupBy('pl.variation_id')->selectRaw('pl.variation_id, MIN(pl.exp_date) d')->pluck('d', 'variation_id');
        $shops = [];
        try {
            $shops = \App\EdutrustPay\Trade\SisterStock::of($this->bid, $vids, true); // the owner's other shops, each on its own install
        } catch (\Throwable $e) {
            $shops = [];
        }
        $out = [];
        foreach ($q as $p) {
            $price = (float) $p->sell_price_inc_tax;
            $cost = (float) $p->dpp_inc_tax;
            $out[] = ['name' => $p->name . ($p->type === 'variable' && $p->vname && strtoupper($p->vname) !== 'DUMMY' ? ' - ' . $p->vname : ''),
                'category' => $p->category, 'active' => ! $p->is_inactive, 'selling_price' => self::r($price), 'purchase_price' => self::r($cost),
                'margin_pct' => $price > 0 && $cost > 0 ? round(($price - $cost) / $price * 100, 1) : null,
                'stock_now' => $p->enable_stock ? round((float) ($stock[$p->vid] ?? 0), 1) : 'not tracked', 'alert_quantity' => $p->alert_quantity === null ? null : (float) $p->alert_quantity,
                'sold_last_30_days' => ['qty' => round((float) ($s30[$p->vid]->q ?? 0), 1), 'sales' => self::r($s30[$p->vid]->v ?? 0)],
                'sold_last_90_days' => ['qty' => round((float) ($s90[$p->vid]->q ?? 0), 1), 'sales' => self::r($s90[$p->vid]->v ?? 0)],
                'last_sold' => isset($last[$p->vid]) ? substr($last[$p->vid], 0, 10) : null, 'next_expiry' => $exp[$p->vid] ?? null]
                + (isset($shops[$p->vid]) ? ['stock_in_other_shops' => array_column($shops[$p->vid], 'qty', 'name')] : []);
        }

        return $out;
    }

    const NAME_STOP = ['the', 'and', 'for', 'how', 'who', 'why', 'are', 'his', 'her', 'she', 'him', 'has', 'did', 'buy', 'buys', 'not', 'was', 'can', 'you',
        'our', 'any', 'all', 'les', 'des', 'une', 'est', 'qui', 'que', 'elle', 'lui', 'son', 'ses', 'usually', 'always', 'customer', 'client', 'cliente',
        'mr', 'mrs', 'mme', 'madame', 'monsieur', 'mister', 'mama', 'papa', 'often', 'what', 'does', 'from', 'with', 'that', 'this', 'when', 'much', 'many',
        'achète', 'achete', 'habitude', 'toujours', 'souvent', 'combien', 'quand', 'pourquoi', 'comment'];

    /**
     * The customers named in the question (by name, business name or phone): what each buys over the last 180 days,
     * how often, what is due again, what they stopped buying, what they owe. Up to three when several match.
     */
    public function customers($question, Carbon $today = null)
    {
        $today = ($today ?: Carbon::today())->copy();
        $q = mb_strtolower($question);
        $words = array_values(array_unique(array_filter(preg_split('/[^\p{L}\p{N}]+/u', $q),
            fn ($w) => (mb_strlen($w) >= 3 || ctype_digit($w)) && ! in_array($w, self::NAME_STOP, true) && ! in_array($w, self::STOP, true))));
        if (! $words) {
            return [];
        }
        $cands = DB::table('contacts')->where('business_id', $this->bid)->whereIn('type', ['customer', 'both'])->where('is_default', 0)->whereNull('deleted_at')
            ->where(function ($w) use ($words) {
                foreach (array_slice($words, 0, 8) as $word) {
                    if (ctype_digit($word) && strlen($word) >= 6) {
                        $w->orWhere('mobile', 'like', '%' . $word . '%');
                    } elseif (! ctype_digit($word)) {
                        $w->orWhere('name', 'like', '%' . $word . '%')->orWhere('supplier_business_name', 'like', '%' . $word . '%');
                    }
                }
            })->limit(60)->get(['id', 'name', 'supplier_business_name', 'mobile', 'type']);
        $scored = [];
        foreach ($cands as $c) {
            $hay = mb_strtolower(' ' . $c->name . ' ' . $c->supplier_business_name . ' ');
            $score = 0;
            foreach ($words as $w) {
                if (ctype_digit($w) ? str_contains((string) $c->mobile, $w) : preg_match('/(^|[^\p{L}])' . preg_quote($w, '/') . '([^\p{L}]|$)/u', $hay)) {
                    $score++;
                }
            }
            if ($score > 0) {
                $scored[] = [$score, $c];
            }
        }
        if (! $scored) {
            return [];
        }
        usort($scored, fn ($a, $b) => $b[0] <=> $a[0]);
        $best = $scored[0][0];
        $pick = array_slice(array_values(array_filter($scored, fn ($x) => $x[0] === $best)), 0, 3);
        $cb = new \App\Utils\CustomerBuying($this->bid, $this->perm);
        $out = [];
        foreach ($pick as [$score, $c]) {
            $d = $cb->customer($c->id, $today->copy()->subDays(179), $today, $today);
            $out[] = ['name' => trim($c->supplier_business_name ?: '') !== '' ? $c->supplier_business_name . ' (' . $c->name . ')' : $c->name,
                'phone' => $c->mobile, 'matches_question_words' => $score, 'period' => 'last 180 days',
                'visits' => $d['visits'], 'spent' => self::r($d['spent']), 'per_visit' => self::r($d['basket']), 'spent_change_vs_previous_180_days_pct' => $d['change'] === null ? null : round($d['change'], 1),
                'usually_comes_every_days' => $d['visit_every'], 'last_visit' => $d['last'] ? $d['last']->format('Y-m-d') : null, 'days_since_last_visit' => $d['since_visit'],
                'visit_later_than_usual' => $d['visit_state'] === 'late', 'customer_since' => $d['first'] ? $d['first']->format('Y-m-d') : null,
            ] + $this->owed($c->id) + [
                'buys_most' => array_map(fn ($p) => ['product' => $p['name'], 'times' => $p['times'], 'qty' => round($p['qty'], 1), 'amount' => self::r($p['amount']),
                    'every_days' => $p['every'], 'next_expected' => $p['next'] ? $p['next']->format('Y-m-d') : null, 'status' => $p['state']], array_slice($d['products'], 0, 12)),
                'categories' => array_map(fn ($x) => ['category' => $x['name'] ?: 'no category', 'amount' => self::r($x['amount'])], array_slice($d['categories'], 0, 5)),
                'stopped_buying' => array_map(fn ($p) => ['product' => $p['name'], 'used_to_buy_every_days' => $p['every'], 'last_bought' => $p['last']->format('Y-m-d')], array_slice($d['stopped'], 0, 6))];
        }

        return $out;
    }

    /**
     * What a customer owes the business: finished sales and the opening balance not yet paid (as "Receive a payment"
     * counts it), split by the year each invoice is dated, so "what do they owe for 2026 invoices" has an answer.
     * For a contact who is also a supplier, what the business owes them for purchases is given apart, never added:
     * Util::getContactDue nets both sides into one ledger figure, which read as a huge debt for such contacts.
     */
    public function owed($contact_id)
    {
        $paid = '(SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id)';
        $rows = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.contact_id', $contact_id)
            ->where(fn ($w) => $w->where(fn ($x) => $x->where('t.type', 'sell')->where('t.status', 'final'))->orWhere('t.type', 'opening_balance'))
            ->selectRaw("YEAR(t.transaction_date) y, t.type, COUNT(*) n, SUM(t.final_total) total, SUM(LEAST(" . $paid . ", t.final_total)) paid,
                SUM(IF(t.payment_status = 'paid', 0, GREATEST(t.final_total - " . $paid . ", 0))) due,
                SUM(IF(t.payment_status != 'paid' AND t.final_total - " . $paid . " > 0.004, 1, 0)) open_n,
                MIN(IF(t.payment_status != 'paid' AND t.final_total - " . $paid . " > 0.004, t.transaction_date, NULL)) oldest")
            ->groupBy('y', 't.type')->orderBy('y')->get();
        $years = [];
        $opening = 0.0;
        $oldest = null;
        foreach ($rows as $r) {
            if ($r->oldest && (! $oldest || $r->oldest < $oldest)) {
                $oldest = $r->oldest;
            }
            if ($r->type === 'opening_balance') {
                $opening += (float) $r->due;
                continue;
            }
            $years[] = ['year' => (int) $r->y, 'invoices' => (int) $r->n, 'invoiced' => self::r($r->total), 'paid' => self::r($r->paid),
                'still_owed' => self::r($r->due), 'invoices_not_fully_paid' => (int) $r->open_n];
        }
        $out = ['owes_now' => self::r(array_sum(array_column($years, 'still_owed')) + $opening),
            'owes_now_means' => 'unpaid part of finished sales plus unpaid opening balance (customer side only)',
            'sales_by_year' => $years, 'opening_balance_still_owed' => self::r($opening),
            'oldest_unpaid_invoice_date' => $oldest ? substr($oldest, 0, 10) : null];
        $type = DB::table('contacts')->where('id', $contact_id)->value('type');
        if ($type === 'both') {
            $sup = DB::table('transactions as t')->where('t.business_id', $this->bid)->where('t.contact_id', $contact_id)->where('t.type', 'purchase')
                ->where('t.payment_status', '!=', 'paid')->selectRaw('COALESCE(SUM(GREATEST(t.final_total - ' . $paid . ', 0)), 0) due')->value('due');
            $out['also_a_supplier'] = true;
            $out['business_owes_them_for_purchases'] = self::r($sup);
        }

        return $out;
    }

    // ------------------------------------------------------------------ documents named by number

    /** Words that announce a document number, and the kind of document they point to first. */
    const DOC_WORDS = [
        'invoice' => 'sell', 'inv' => 'sell', 'receipt' => 'sell', 'sale' => 'sell', 'bill' => 'sell', 'ticket' => 'sell',
        'facture' => 'sell', 'reçu' => 'sell', 'recu' => 'sell', 'vente' => 'sell',
        'return' => 'sell_return', 'retour' => 'sell_return', 'avoir' => 'sell_return',
        'purchase' => 'purchase', 'achat' => 'purchase', 'po' => 'purchase', 'delivery' => 'purchase', 'livraison' => 'purchase',
        'expense' => 'expense', 'dépense' => 'expense', 'depense' => 'expense',
        'ref' => null, 'reference' => null, 'référence' => null, 'number' => null, 'numéro' => null, 'numero' => null, 'n°' => null,
    ];

    /**
     * The numbers the question names: "invoice 297", "facture n° 297", "purchase PO2026/0045", "#297".
     * Returns [[number, kind or null], ...] (at most three).
     */
    public static function docRefs($question)
    {
        $q = mb_strtolower((string) $question);
        $words = implode('|', array_map(fn ($w) => preg_quote($w, '/'), array_keys(self::DOC_WORDS)));
        $out = [];
        // a word, then perhaps "no." / "number" / "n°" / "#", then the number (it must hold a digit)
        if (preg_match_all('/(?<![\p{L}])(' . $words . ')\.?\s*(?:(?:no|n°|nº|number|numéro|numero|num|#)\.?\s*)?#?\s*([a-z]{0,6}[\/\-]?[0-9][a-z0-9\/\-]*)/u', $q, $m, PREG_SET_ORDER)) {
            foreach ($m as $x) {
                $out[] = [rtrim($x[2], '/-'), self::DOC_WORDS[$x[1]] ?? null];
            }
        }
        if (preg_match_all('/#\s*([a-z0-9][a-z0-9\/\-]*[0-9][a-z0-9\/\-]*|[0-9]+)/u', $q, $m)) {
            foreach ($m[1] as $n) {
                $out[] = [rtrim($n, '/-'), null];
            }
        }
        $seen = [];
        $res = [];
        foreach ($out as [$n, $k]) {
            if ($n === '' || isset($seen[$n]) || ! preg_match('/[0-9]/', $n)) {
                continue;
            }
            $seen[$n] = true;
            $res[] = [$n, $k];
        }

        return array_slice($res, 0, 3);
    }

    /** Which documents of each kind this person may see: 'all', 'own' or null (none). */
    protected static function docRights($user)
    {
        return \App\Utils\DocumentFinder::rights($user);
    }

    /**
     * The documents (sales, returns, purchases, expenses) the question names by number, with what is on them:
     * date, customer/supplier, place, status, total, paid, due, the items and the payments. Only what this person may see.
     * Returns ['searched' => [numbers], 'found' => [documents], 'links' => [[label, url, 'modal'|'page']]].
     */
    public function documents($question, $user)
    {
        $refs = self::docRefs($question);
        if (! $refs) {
            return null;
        }
        $rights = self::docRights($user);
        $types = array_keys(array_filter($rights));
        $res = ['searched' => array_column($refs, 0), 'found' => [], 'links' => []];
        if (! $types) {
            $res['not_allowed'] = true;

            return $res;
        }
        $ptypes = null;
        foreach ($refs as [$num, $kind]) {
            $digits = preg_match('/([0-9]+)$/', $num, $dm) ? $dm[1] : null;
            $q = DB::table('transactions as t')->where('t.business_id', $this->bid)->whereIn('t.type', $types)
                ->where(function ($w) use ($num, $digits) {
                    $w->where('t.invoice_no', $num)->orWhere('t.ref_no', $num);
                    if ($digits !== null) {
                        $w->orWhere('t.invoice_no', 'like', '%' . $digits)->orWhere('t.ref_no', 'like', '%' . $digits);
                    }
                });
            $this->scoped($q, 't.location_id');
            $rows = $q->orderByDesc('t.transaction_date')->limit(40)
                ->get(['t.id', 't.type', 't.status', 't.sub_type', 't.invoice_no', 't.ref_no', 't.transaction_date', 't.final_total', 't.payment_status',
                    't.contact_id', 't.location_id', 't.created_by', 't.expense_for', 't.return_parent_id', 't.is_suspend', 't.additional_notes', 't.expense_category_id']);
            // the same number: exactly, or the same digits at the end ("297" finds "INV2026/0297", not "15297")
            $same = function ($v) use ($num, $digits) {
                $v = mb_strtolower(trim((string) $v));
                if ($v === '') {
                    return false;
                }
                if ($v === $num) {
                    return true;
                }

                return $digits !== null && preg_match('/(^|[^0-9])0*' . preg_quote(ltrim($digits, '0') ?: '0', '/') . '$/', $v);
            };
            $hits = [];
            foreach ($rows as $r) {
                $field = in_array($r->type, ['purchase', 'expense']) ? ($r->ref_no ?: $r->invoice_no) : ($r->invoice_no ?: $r->ref_no);
                if (! $same($field)) {
                    continue;
                }
                $own = $rights[$r->type] === 'own';
                if ($own && (int) $r->created_by !== (int) $user->id && ! ($r->type === 'expense' && (int) $r->expense_for === (int) $user->id)) {
                    continue;
                }
                $hits[] = $r;
            }
            // the kind the question names first (an "invoice" is a sale before a purchase)
            if ($kind) {
                usort($hits, fn ($a, $b) => ($b->type === $kind) <=> ($a->type === $kind));
            }
            foreach (array_slice($hits, 0, 3) as $r) {
                if (count($res['found']) >= 4) {
                    break;
                }
                $ptypes = $ptypes ?? $this->tu->payment_types(null, true, $this->bid);
                [$doc, $link] = $this->document($r, $ptypes, $user);
                $res['found'][] = $doc;
                if ($link) {
                    $res['links'][] = $link;
                }
            }
        }

        return $res;
    }

    /** One document as the assistant sees it, and the link that opens it. */
    protected function document($r, $ptypes, $user)
    {
        $number = in_array($r->type, ['purchase', 'expense']) ? ($r->ref_no ?: $r->invoice_no) : ($r->invoice_no ?: $r->ref_no);
        $kind = ['sell' => 'sale invoice', 'sell_return' => 'sale return', 'purchase' => 'purchase', 'expense' => 'expense'][$r->type];
        $status = $r->status;
        if ($r->type === 'sell' && $r->status === 'draft') {
            $status = $r->sub_type === 'quotation' ? 'quotation' : 'draft (not a final sale)';
        } elseif ($r->is_suspend) {
            $status = 'suspended (parked, not paid yet)';
        }
        $contact = $r->contact_id ? DB::table('contacts')->where('id', $r->contact_id)->where('business_id', $this->bid)->first(['name', 'supplier_business_name', 'mobile']) : null;
        $pay = DB::table('transaction_payments')->where('transaction_id', $r->id)->whereNull('parent_id')
            ->orderBy('paid_on')->get(['amount', 'method', 'is_return', 'paid_on']);
        $paid = 0;
        foreach ($pay as $p) {
            $paid += $p->is_return ? -$p->amount : $p->amount;
        }
        $doc = ['kind' => $kind, 'number' => $number, 'date' => Carbon::parse($r->transaction_date)->format('Y-m-d H:i'), 'status' => $status,
            'location' => DB::table('business_locations')->where('id', $r->location_id)->value('name'),
            'total' => self::r($r->final_total), 'paid' => self::r($paid), 'due' => self::r(max(0, $r->final_total - $paid)), 'payment_status' => $r->payment_status,
            'payments' => $pay->take(8)->map(fn ($p) => ['date' => Carbon::parse($p->paid_on)->format('Y-m-d'), 'method' => $ptypes[$p->method] ?? $p->method,
                'amount' => self::r($p->is_return ? -$p->amount : $p->amount)])->values()->all()];
        if ($contact) {
            $name = trim($contact->supplier_business_name ?: '') !== '' ? $contact->supplier_business_name . ' (' . $contact->name . ')' : $contact->name;
            $doc[$r->type === 'purchase' ? 'supplier' : 'customer'] = $name;
            $doc['contact_phone'] = $contact->mobile;
        }
        if (in_array($r->type, ['sell', 'sell_return'])) {
            $lines = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
                ->where('l.transaction_id', $r->id)->whereNull('l.parent_sell_line_id')->limit(15)
                ->get(['p.name', 'p.type as ptype', 'v.name as vname', 'l.quantity', 'l.quantity_returned', 'l.unit_price_inc_tax']);
            $doc['items'] = $lines->map(fn ($l) => ['product' => $l->name . ($l->ptype === 'variable' && $l->vname ? ' - ' . $l->vname : ''), 'qty' => round($l->quantity, 2),
                'unit_price' => self::r($l->unit_price_inc_tax), 'amount' => self::r($l->quantity * $l->unit_price_inc_tax)]
                + ($l->quantity_returned > 0 ? ['qty_returned' => round($l->quantity_returned, 2)] : []))->values()->all();
            if ($r->type === 'sell') {
                $ret = DB::table('transactions')->where('business_id', $this->bid)->where('type', 'sell_return')->where('return_parent_id', $r->id)->first(['invoice_no', 'final_total']);
                if ($ret) {
                    $doc['returned'] = ['return_number' => $ret->invoice_no, 'amount' => self::r($ret->final_total)];
                }
            } elseif ($r->return_parent_id) {
                $doc['return_of_invoice'] = DB::table('transactions')->where('id', $r->return_parent_id)->value('invoice_no');
            }
        } elseif ($r->type === 'purchase') {
            $lines = DB::table('purchase_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
                ->where('l.transaction_id', $r->id)->limit(15)->get(['p.name', 'p.type as ptype', 'v.name as vname', 'l.quantity', 'l.purchase_price_inc_tax']);
            $doc['items'] = $lines->map(fn ($l) => ['product' => $l->name . ($l->ptype === 'variable' && $l->vname ? ' - ' . $l->vname : ''), 'qty' => round($l->quantity, 2),
                'unit_cost' => self::r($l->purchase_price_inc_tax), 'amount' => self::r($l->quantity * $l->purchase_price_inc_tax)])->values()->all();
        } else {
            $doc['category'] = $r->expense_category_id ? DB::table('expense_categories')->where('id', $r->expense_category_id)->value('name') : null;
            $doc['note'] = $r->additional_notes ? mb_substr(strip_tags($r->additional_notes), 0, 200) : null;
        }
        // the link that opens it (the same window the lists open)
        $label = trans('ai.open_doc_' . $r->type, ['no' => $number]);
        $link = null;
        if ($r->type === 'sell') {
            $link = [$label, url('sells/' . $r->id), 'modal'];
        } elseif ($r->type === 'sell_return') {
            $link = [$label, url('sell-return/' . $r->return_parent_id), 'modal'];   // the return's window opens by its sale
        } elseif ($r->type === 'purchase') {
            $link = [$label, url('purchases/' . $r->id), 'modal'];
        } elseif ($user->can('expense.edit')) {
            $link = [$label, url('expenses/' . $r->id . '/edit'), 'page'];
        }

        return [$doc, $link];
    }

    /**
     * The page the question is asked from: which report, the period and location shown, and the figures of that period.
     * $url: the page's path and query (e.g. /reports/profit-loss?start_date=2026-11-01&end_date=2026-11-15).
     */
    public function page($url, $user)
    {
        $url = (string) $url;
        if ($url === '') {
            return null;
        }
        $parts = parse_url($url);
        $path = trim($parts['path'] ?? '', '/');
        $path = preg_replace('#^.*?(reports/|clinic/|accounting/|home|sells|pos|purchases|products|contacts|expenses|stock-adjustments)#', '$1', $path);
        parse_str($parts['query'] ?? '', $q);
        $out = ['path' => '/' . $path];
        $key = ReportGuide::keyForPath($path);
        if ($key && ReportGuide::allowed($user, $key)) {
            $out['report'] = trans('rguide.r.' . $key . '.name', [], 'en');
            $out['report_answers'] = trans('rguide.r.' . $key . '.q', [], 'en');
        }
        // the period shown
        $s = $e = null;
        $ok = fn ($d) => is_string($d) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $d);
        if ($ok($q['start_date'] ?? null) && $ok($q['end_date'] ?? null)) {
            [$s, $e] = [Carbon::parse($q['start_date']), Carbon::parse($q['end_date'])];
        } elseif ($ok($q['start'] ?? null) && $ok($q['end'] ?? null)) {
            [$s, $e] = [Carbon::parse($q['start']), Carbon::parse($q['end'])];
        } elseif (! empty($q['period'])) {
            $presets = BusinessReview::presets() + \App\Utils\BusinessInsights::presets();
            if (isset($presets[$q['period']])) {
                [$s, $e] = $presets[$q['period']];
            }
        }
        $loc = isset($q['location_id']) && ctype_digit((string) $q['location_id']) ? (int) $q['location_id'] : null;
        if ($loc && ($this->perm === 'all' || in_array($loc, array_map('intval', (array) $this->perm), true))) {
            $out['location'] = DB::table('business_locations')->where('business_id', $this->bid)->where('id', $loc)->value('name');
        } else {
            $loc = null;
        }
        if ($s && $e && $e->gte($s) && $s->diffInDays($e) <= 1100 && $user->can('profit_loss_report.view')) {
            $out['period_shown'] = $this->totals($s, $e, $loc);
        }
        if (! empty($q['plan']) && ctype_digit((string) $q['plan'])) {
            $out['month_being_planned'] = Carbon::create(2026, max(1, min(12, (int) $q['plan'])), 1)->locale('en')->isoFormat('MMMM');
        }

        return $out;
    }

    /** Who is asking: role and the reports they may open (never their name). */
    public static function person($user, $business_id)
    {
        $role = optional($user->roles()->first())->name;

        return ['role' => $role ? preg_replace('/#\d+$/', '', $role) : null, 'language' => app()->getLocale()];
    }
}
