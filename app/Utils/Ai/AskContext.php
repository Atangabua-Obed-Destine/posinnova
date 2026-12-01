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
                'last_sold' => isset($last[$p->vid]) ? substr($last[$p->vid], 0, 10) : null, 'next_expiry' => $exp[$p->vid] ?? null];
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
            })->limit(60)->get(['id', 'name', 'supplier_business_name', 'mobile']);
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
                'owes_now' => self::r((new TransactionUtil())->getContactDue($c->id, $this->bid)),
                'buys_most' => array_map(fn ($p) => ['product' => $p['name'], 'times' => $p['times'], 'qty' => round($p['qty'], 1), 'amount' => self::r($p['amount']),
                    'every_days' => $p['every'], 'next_expected' => $p['next'] ? $p['next']->format('Y-m-d') : null, 'status' => $p['state']], array_slice($d['products'], 0, 12)),
                'categories' => array_map(fn ($x) => ['category' => $x['name'] ?: 'no category', 'amount' => self::r($x['amount'])], array_slice($d['categories'], 0, 5)),
                'stopped_buying' => array_map(fn ($p) => ['product' => $p['name'], 'used_to_buy_every_days' => $p['every'], 'last_bought' => $p['last']->format('Y-m-d')], array_slice($d['stopped'], 0, 6))];
        }

        return $out;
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
