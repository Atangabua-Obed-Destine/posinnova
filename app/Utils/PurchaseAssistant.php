<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\Exceptions\PurchaseFormException;
use App\Product;
use App\Unit;
use App\Utils\Ai\BusinessAssistant;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Record a purchase" in the activity bubble: who it was bought from, what was bought and what it
 * cost, the selling prices, how it was paid, check and save. For anyone allowed to add purchases, on a phone
 * as well as a computer; the counterpart of "Add a product" (ProductAssistant).
 *
 * The flow sends a DRAFT; check() turns it into what will be saved, with the problems, the warnings and the
 * summary the person ticks; create() saves it through the Purchases screen's own code
 * (PurchaseController::createPurchase), so stock, lots, the supplier's balance, the books and the "looks
 * unusual" checks are exactly those of the Add purchase screen. The AI (when on) only FILLS the draft from
 * what was typed and answers a step's question; it never saves anything.
 *
 * Draft: supplier_id | supplier_new {name, mobile} | market (1: bought at the market, no supplier to name),
 * location_id, date (Y-m-d), lines [{vid, qty, unit_id, cost (for that unit) or total (for the line: kept as typed, the cost worked out), lot, expiry (Y-m-d), price (new
 * selling price of that unit, optional)}], pay (all|part|none), amount, method, ref (the supplier's invoice
 * number), note. Costs are what the business paid for the unit bought (a carton, a box, a bottle).
 */
class PurchaseAssistant
{
    public const PAGE = 'purchase-assistant';

    public const MAX_LINES = 60;

    protected $util;

    public function __construct(Util $util = null)
    {
        $this->util = $util ?: new Util();
    }

    public static function available($user, $business_id)
    {
        try {
            if (! $user || ! $business_id || ! $user->can('purchase.create')) {
                return false;
            }
            $mods = session('business.enabled_modules');

            return ! is_array($mods) || in_array('purchases', $mods, true);
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ------------------------------------------------------------------ what the flow needs

    public function setup($user, $business_id)
    {
        $biz = Business::find($business_id);
        $locs = $this->locations($user, $business_id);
        $methods = [];
        foreach (array_keys($locs) as $lid) {
            $methods[$lid] = collect($this->methods($lid, $business_id))->map(fn ($n, $k) => ['id' => $k, 'name' => $n])->values()->all();
        }

        return [
            'type' => $biz ? BusinessTypes::of($biz) : 'other',
            'locations' => collect($locs)->map(fn ($n, $id) => ['id' => $id, 'name' => $n])->values()->all(),
            'methods' => $methods,
            'lots' => (bool) session('business.enable_lot_number'),
            'expiry' => (bool) session('business.enable_product_expiry'),
            'today' => now()->toDateString(),
            'can' => [
                'supplier' => $user->can('supplier.create'),
                'product' => ProductAssistant::available($user, $business_id),
            ],
            'recent' => $this->suppliers($user, $business_id, ''),
            'ai' => ProductAssistant::aiOn($business_id),
            'currency' => session('currency.symbol') ?: 'FCFA',
        ];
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

    /** The ways of paying set up at that branch (cash, Mobile Money…), as on the Add purchase screen. */
    protected function methods($location_id, $business_id)
    {
        try {
            return $this->util->payment_types($location_id, false, $business_id);
        } catch (\Throwable $e) {
            return ['cash' => __('lang_v1.cash')];
        }
    }

    /** The suppliers this person may see: all of them, or (supplier.view_own / no view right) the ones they added. */
    protected function supplierQuery($user, $business_id)
    {
        $q = Contact::where('contacts.business_id', $business_id)->whereIn('contacts.type', ['supplier', 'both'])->where('contacts.contact_status', 'active');
        if (! $user->can('supplier.view')) {
            $q->where('contacts.created_by', $user->id);
        }

        return $q;
    }

    /** Suppliers by name, company or phone; with nothing typed, the ones bought from most recently. */
    public function suppliers($user, $business_id, $q)
    {
        $q = trim(mb_substr((string) $q, 0, 80));
        $base = $this->supplierQuery($user, $business_id);
        if ($q === '') {
            $ids = DB::table('transactions')->where('business_id', $business_id)->where('type', 'purchase')
                ->whereIn('contact_id', (clone $base)->select('contacts.id'))
                ->groupBy('contact_id')->orderByRaw('MAX(transaction_date) DESC')->limit(6)->pluck('contact_id')->all();
            $rows = $ids ? (clone $base)->whereIn('contacts.id', $ids)->get(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.mobile'])
                ->sortBy(fn ($c) => array_search($c->id, $ids))->values() : collect();
        } else {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $rows = (clone $base)->where(function ($w) use ($like) {
                $w->where('contacts.name', 'like', $like)->orWhere('contacts.supplier_business_name', 'like', $like)->orWhere('contacts.mobile', 'like', $like);
            })->orderBy('contacts.name')->limit(8)->get(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.mobile']);
        }

        return $rows->map(fn ($c) => $this->supplierRow($business_id, $c))->all();
    }

    protected function supplierRow($business_id, $c)
    {
        $owed = $this->owed($business_id, $c->id);

        return [
            'id' => $c->id, 'name' => $this->supplierName($c), 'mobile' => (string) $c->mobile,
            'owed' => $owed > 0.004 ? $this->util->num_f($owed) : null,
        ];
    }

    protected function supplierName($c)
    {
        $n = trim((string) $c->name);
        $b = trim((string) $c->supplier_business_name);

        return $b !== '' && $n !== '' && mb_strtolower($b) !== mb_strtolower($n) ? $b . ' (' . $n . ')' : ($b !== '' ? $b : $n);
    }

    /** What the business still owes this supplier: purchases and opening balance not yet paid, less returns not yet refunded. */
    public function owed($business_id, $contact_id)
    {
        $row = DB::table('transactions as t')->where('t.business_id', $business_id)->where('t.contact_id', $contact_id)
            ->whereIn('t.type', ['purchase', 'opening_balance', 'purchase_return'])
            ->selectRaw("SUM(CASE WHEN t.type = 'purchase_return' THEN -1 ELSE 1 END * (t.final_total - COALESCE((SELECT SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)) FROM transaction_payments tp WHERE tp.transaction_id = t.id), 0))) due")
            ->first();

        return (float) ($row->due ?? 0);
    }

    /** Products to buy (counted in stock), by the words of their name or their code/barcode exactly. */
    public function products($user, $business_id, $q, $location_id)
    {
        $q = trim(mb_substr((string) $q, 0, 120));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower($q)), fn ($w) => mb_strlen($w) >= 2));
        $vids = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $business_id)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->where('p.type', '!=', 'modifier')
            ->whereNull('v.deleted_at')
            ->where(function ($w) use ($words, $q) {
                $w->where(function ($a) use ($words) {
                    foreach (array_slice($words, 0, 4) as $word) {
                        $a->whereRaw("LOWER(CONCAT(p.name, ' ', COALESCE(v.name, ''))) LIKE ?", ['%' . addcslashes($word, '%_\\') . '%']);
                    }
                })->orWhere('p.sku', $q)->orWhere('v.sub_sku', $q);
            })
            ->orderByRaw('CASE WHEN v.sub_sku = ? OR p.sku = ? THEN 0 WHEN LOWER(p.name) LIKE ? THEN 1 ELSE 2 END', [$q, $q, addcslashes(mb_strtolower($q), '%_\\') . '%'])
            ->orderBy('p.name')->limit(8)->pluck('v.id')->all();

        return $this->items($business_id, $vids, $location_id);
    }

    /**
     * What the flow shows of each item: name, the units it can be bought in (its own unit and the packs ticked
     * on the product), the stock at that branch, the last cost and the selling price of each unit.
     */
    public function items($business_id, array $vids, $location_id)
    {
        $vids = array_values(array_unique(array_filter(array_map('intval', $vids))));
        if (! $vids) {
            return [];
        }
        $rows = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $business_id)->whereIn('v.id', $vids)->whereNull('v.deleted_at')
            ->get(['v.id', 'v.product_id', 'v.name as vname', 'v.sub_sku', 'v.sell_price_inc_tax', 'v.dpp_inc_tax', 'v.default_purchase_price',
                'p.name', 'p.type', 'p.unit_id', 'p.enable_stock', 'u.actual_name as unit_name', 'u.allow_decimal'])->keyBy('id');
        $stock = DB::table('variation_location_details')->whereIn('variation_id', $vids)->where('location_id', (int) $location_id)->pluck('qty_available', 'variation_id');
        $packPrices = DB::table('variation_unit_prices')->whereIn('variation_id', $vids)->where('price_inc_tax', '>', 0)->get()->groupBy('variation_id');
        $out = [];
        foreach ($vids as $vid) {
            $r = $rows[$vid] ?? null;
            if (! $r) {
                continue;
            }
            $units = [];
            try {
                foreach ($this->util->getSubUnits($business_id, $r->unit_id, false, $r->product_id) as $uid => $u) {
                    $units[] = ['id' => (int) $uid, 'name' => $u['name'], 'size' => (float) $u['multiplier'], 'decimal' => (bool) $u['allow_decimal']];
                }
            } catch (\Throwable $e) {
                $units = [];
            }
            if (! collect($units)->contains(fn ($u) => $u['id'] === (int) $r->unit_id)) {
                array_unshift($units, ['id' => (int) $r->unit_id, 'name' => $r->unit_name, 'size' => 1.0, 'decimal' => (bool) $r->allow_decimal]);
            }
            $last = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
                ->where('t.business_id', $business_id)->where('t.type', 'purchase')->where('pl.variation_id', $vid)->where('pl.purchase_price_inc_tax', '>', 0)
                ->orderByDesc('t.transaction_date')->orderByDesc('pl.id')->value('pl.purchase_price_inc_tax');
            $cost = $last !== null ? (float) $last : ((float) $r->dpp_inc_tax > 0 ? (float) $r->dpp_inc_tax : null);
            $prices = [];
            foreach ($units as $u) {
                $own = ($packPrices[$vid] ?? collect())->firstWhere('unit_id', $u['id']);
                $prices[$u['id']] = $own && $u['size'] != 1 ? (float) $own->price_inc_tax : (float) $r->sell_price_inc_tax * $u['size'];
            }
            $name = trim($r->name . ($r->type === 'variable' && $r->vname && $r->vname !== 'DUMMY' ? ' ' . $r->vname : ''));
            $out[] = [
                'vid' => (int) $vid, 'pid' => (int) $r->product_id, 'name' => $name, 'sku' => $r->sub_sku,
                'unit_id' => (int) $r->unit_id, 'units' => $units,
                'stock' => $r->enable_stock ? (float) ($stock[$vid] ?? 0) : null,
                'cost' => $cost, 'prices' => $prices,
            ];
        }

        return $out;
    }

    // ------------------------------------------------------------------ the draft -> what will be saved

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

    protected static function date($v)
    {
        $v = substr(trim((string) $v), 0, 10);
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('Y-m-d', $v)->startOfDay();

            return $d->toDateString() === $v ? $d : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * ['ok', 'errors' => [[step, msg]], 'warnings' => [[step, msg]], 'unusual' => Unusual::payload,
     *  'summary' => sections, 'plan' => what create() saves].
     */
    public function check($user, $business_id, array $d)
    {
        $errors = [];
        $warnings = [];
        $f = fn ($n) => $this->util->num_f($n);
        $fq = fn ($n) => $this->util->num_f($n, false, null, true);
        $cur = session('currency.symbol') ?: 'FCFA';

        // 1. who it was bought from
        $supplier = null;
        if (! empty($d['supplier_id'])) {
            $c = $this->supplierQuery($user, $business_id)->find((int) $d['supplier_id']);
            if ($c) {
                $supplier = ['id' => $c->id, 'name' => $this->supplierName($c), 'new' => false, 'owed' => $this->owed($business_id, $c->id)];
            } else {
                $errors[] = ['step' => 1, 'msg' => __('pbuy.e_supplier')];
            }
        } elseif (! empty($d['market'])) {
            $name = __('pbuy.market_name');
            $c = Contact::where('business_id', $business_id)->whereIn('type', ['supplier', 'both'])->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->first();
            $supplier = $c ? ['id' => $c->id, 'name' => $c->name, 'new' => false, 'owed' => $this->owed($business_id, $c->id), 'market' => true]
                : ['id' => null, 'name' => $name, 'mobile' => '', 'new' => true, 'owed' => 0, 'market' => true];
        } else {
            $nm = trim(mb_substr(strip_tags((string) ($d['supplier_new']['name'] ?? '')), 0, 120));
            $mobile = trim(mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($d['supplier_new']['mobile'] ?? '')), 0, 30));
            if (mb_strlen($nm) < 2) {
                $errors[] = ['step' => 1, 'msg' => __('pbuy.e_supplier')];
            } else {
                $c = $this->supplierQuery($user, $business_id)->where(function ($w) use ($nm) {
                    $w->whereRaw('LOWER(contacts.name) = ?', [mb_strtolower($nm)])->orWhereRaw('LOWER(contacts.supplier_business_name) = ?', [mb_strtolower($nm)]);
                })->first();
                if ($c) {
                    $supplier = ['id' => $c->id, 'name' => $this->supplierName($c), 'new' => false, 'owed' => $this->owed($business_id, $c->id)];
                } elseif ($user->can('supplier.create')) {
                    $supplier = ['id' => null, 'name' => $nm, 'mobile' => $mobile, 'new' => true, 'owed' => 0];
                } else {
                    $errors[] = ['step' => 1, 'msg' => __('pbuy.e_supplier_perm', ['name' => $nm])];
                }
            }
        }

        // where and when
        $locs = $this->locations($user, $business_id);
        $loc = (int) ($d['location_id'] ?? 0);
        if (! $loc && count($locs) === 1) {
            $loc = (int) array_key_first($locs);
        }
        if (! isset($locs[$loc])) {
            $errors[] = ['step' => 4, 'msg' => __('pbuy.e_location')];
            $loc = 0;
        }
        $date = empty($d['date']) ? now()->startOfDay() : self::date($d['date']);
        if (! $date) {
            $errors[] = ['step' => 4, 'msg' => __('pbuy.e_date')];
        } elseif ($date->gt(now()->startOfDay())) {
            $errors[] = ['step' => 4, 'msg' => __('pbuy.e_date_future')];
            $date = null;
        } elseif ($date->lt(now()->subDays(30)->startOfDay())) {
            $warnings[] = ['step' => 4, 'msg' => __('pbuy.w_old_date', ['date' => $this->util->format_date($date->toDateString())])];
        }

        // 2. what was bought
        $in = array_values(array_filter((array) ($d['lines'] ?? []), 'is_array'));
        if (! $in) {
            $errors[] = ['step' => 2, 'msg' => __('pbuy.e_no_lines')];
        } elseif (count($in) > self::MAX_LINES) {
            $errors[] = ['step' => 2, 'msg' => __('pbuy.e_too_many', ['n' => self::MAX_LINES])];
            $in = array_slice($in, 0, self::MAX_LINES);
        }
        $info = collect($this->items($business_id, array_map(fn ($l) => $l['vid'] ?? 0, $in), $loc))->keyBy('vid');
        $lines = [];
        $total = 0.0;
        $seen = [];
        foreach ($in as $i => $l) {
            $it = $info[(int) ($l['vid'] ?? 0)] ?? null;
            if (! $it) {
                $errors[] = ['step' => 2, 'msg' => __('pbuy.e_item')];

                continue;
            }
            $unit = collect($it['units'])->firstWhere('id', (int) ($l['unit_id'] ?? $it['unit_id'])) ?: collect($it['units'])->firstWhere('id', $it['unit_id']);
            $qty = self::num($l['qty'] ?? null);
            $cost = self::num($l['cost'] ?? null);
            // only the line's total known (e.g. 23 bottles for 138,000): the total is kept as typed, the cost of one worked out from it
            $typed = self::num($l['total'] ?? null);
            $label = $it['name'];
            if (! $qty || $qty <= 0) {
                $errors[] = ['step' => 2, 'msg' => __('pbuy.e_qty', ['item' => $label])];

                continue;
            }
            if (! $unit['decimal'] && abs($qty - round($qty)) > 0.00001) {
                $errors[] = ['step' => 2, 'msg' => __('pbuy.e_qty_whole', ['item' => $label, 'unit' => $unit['name']])];

                continue;
            }
            if ($typed !== null) {
                if ($typed < 0) {
                    $errors[] = ['step' => 2, 'msg' => __('pbuy.e_total', ['item' => $label])];

                    continue;
                }
                $cost = round($typed / $qty, 6);
            }
            if ($cost === null || $cost < 0) {
                $errors[] = ['step' => 2, 'msg' => __('pbuy.e_cost', ['item' => $label, 'unit' => $unit['name']])];

                continue;
            }
            $lot = session('business.enable_lot_number') ? trim(mb_substr(strip_tags((string) ($l['lot'] ?? '')), 0, 100)) : '';
            $exp = null;
            if (session('business.enable_product_expiry') && ! empty($l['expiry'])) {
                $exp = self::date($l['expiry']);
                if (! $exp) {
                    $errors[] = ['step' => 2, 'msg' => __('pbuy.e_expiry', ['item' => $label])];

                    continue;
                }
            }
            $price = self::num($l['price'] ?? null);
            if ($price !== null && $price <= 0) {
                $errors[] = ['step' => 3, 'msg' => __('pbuy.e_price', ['item' => $label])];

                continue;
            }
            $now = (float) ($it['prices'][$unit['id']] ?? 0);
            if ($price !== null && abs($price - $now) < 0.005) {
                $price = null;   // the same price: nothing to change
            }
            $sell = $price ?? $now;
            if ($cost == 0) {
                $warnings[] = ['step' => 2, 'msg' => __('pbuy.w_free', ['item' => $label])];
            }
            if ($sell > 0 && $cost > 0 && $sell < $cost) {
                $warnings[] = ['step' => 3, 'msg' => __('pbuy.w_below_cost', ['item' => $label, 'unit' => $unit['name'], 'price' => $f($sell), 'cost' => $f($cost)])];
            }
            if (isset($seen[$it['vid']])) {
                $warnings[] = ['step' => 2, 'msg' => __('pbuy.w_twice', ['item' => $label])];
            }
            $seen[$it['vid']] = true;
            $amount = $typed !== null ? round($typed, 4) : round($qty * $cost, 4);
            $total += $amount;
            $lines[] = ['item' => $it, 'unit' => $unit, 'qty' => $qty, 'cost' => $cost, 'amount' => $amount, 'lot' => $lot, 'expiry' => $exp, 'price' => $price, 'sell' => $sell, 'by_total' => $typed !== null];
        }
        $total = round($total, 4);

        // 4. paid
        $pay = in_array($d['pay'] ?? 'all', ['all', 'part', 'none'], true) ? ($d['pay'] ?? 'all') : 'all';
        $paid = 0.0;
        $method = null;
        if ($pay === 'all') {
            $paid = $total;
        } elseif ($pay === 'part') {
            $paid = (float) self::num($d['amount'] ?? null);
            if ($paid <= 0 || ($total > 0 && $paid >= $total)) {
                $errors[] = ['step' => 4, 'msg' => __('pbuy.e_amount', ['total' => $f($total)])];
            }
        }
        if ($paid > 0 && $loc) {
            $methods = $this->methods($loc, $business_id);
            $method = (string) ($d['method'] ?? '');
            if (! isset($methods[$method])) {
                $method = isset($methods['cash']) && $method === '' ? 'cash' : null;
            }
            if (! $method) {
                $errors[] = ['step' => 4, 'msg' => __('pbuy.e_method')];
            }
        }
        $ref = trim(mb_substr(strip_tags((string) ($d['ref'] ?? '')), 0, 60));
        $note = trim(mb_substr(strip_tags((string) ($d['note'] ?? '')), 0, 500));

        // the same supplier, the same amount, the same day: perhaps recorded already
        if ($supplier && $supplier['id'] && $date && $total > 0
            && DB::table('transactions')->where('business_id', $business_id)->where('type', 'purchase')->where('contact_id', $supplier['id'])
                ->whereDate('transaction_date', $date->toDateString())->whereRaw('ABS(final_total - ?) < 0.01', [$total])->exists()) {
            $warnings[] = ['step' => 5, 'msg' => __('pbuy.w_same_day', ['supplier' => $supplier['name'], 'total' => $f($total) . ' ' . $cur])];
        }
        if ($ref !== '' && $supplier && $supplier['id']
            && DB::table('transactions')->where('business_id', $business_id)->where('type', 'purchase')->where('contact_id', $supplier['id'])->where('ref_no', $ref)->exists()) {
            $errors[] = ['step' => 4, 'msg' => __('pbuy.e_ref_used', ['ref' => $ref])];
        }

        $plan = compact('supplier', 'loc', 'date', 'lines', 'total', 'pay', 'paid', 'method', 'ref', 'note');
        $plan['location'] = $locs[$loc] ?? '';
        $unusual = [];
        if (! $errors) {
            $unusual = MoneyChecks::purchase((int) $business_id, $this->purchaseLines($plan), $this->util->format_date($date->toDateString() . ' ' . now()->format('H:i:s'), true));
        }

        return [
            'ok' => ! $errors, 'errors' => $errors, 'warnings' => $warnings, 'unusual' => Unusual::payload($unusual),
            'summary' => $errors ? [] : $this->summary($plan), 'plan' => $plan,
        ];
    }

    /** A number in the purchase form's own format (the screen's fields are read back with num_uf). */
    protected function fmtIn($n)
    {
        $dec = session('currency.decimal_separator') ?: '.';
        $s = number_format((float) $n, 6, '.', '');   // costs keep 6 decimals (purchase_lines), a cost worked out from a total stays exact
        $s = rtrim(rtrim($s, '0'), '.');

        return str_replace('.', $dec, $s === '' || $s === '-0' ? '0' : $s);
    }

    /** The lines as the Add purchase form sends them (purchases[…]). */
    protected function purchaseLines(array $p)
    {
        $out = [];
        foreach ($p['lines'] as $l) {
            $row = [
                'product_id' => $l['item']['pid'], 'variation_id' => $l['item']['vid'], 'location_id' => $p['loc'],
                'quantity' => $this->fmtIn($l['qty']), 'product_unit_id' => $l['item']['unit_id'], 'sub_unit_id' => $l['unit']['id'],
                'pp_without_discount' => $this->fmtIn($l['cost']), 'discount_percent' => '0', 'purchase_price' => $this->fmtIn($l['cost']),
                'purchase_line_tax_id' => null, 'item_tax' => '0', 'purchase_price_inc_tax' => $this->fmtIn($l['cost']),
                'lot_number' => $l['lot'] !== '' ? $l['lot'] : null, 'mfg_date' => null,
                'exp_date' => $l['expiry'] ? $this->util->format_date($l['expiry']->toDateString()) : null,
            ];
            if ($l['price'] !== null) {
                $row['default_sell_price'] = $this->fmtIn($l['price']);
            }
            $out[] = $row;
        }

        return $out;
    }

    /** The check screen: supplier, items, prices changed, payment, where and when. */
    protected function summary(array $p)
    {
        $f = fn ($n) => $this->util->num_f($n);
        $fq = fn ($n) => $this->util->num_f($n, false, null, true);
        $cur = session('currency.symbol') ?: 'FCFA';
        $sp = $p['supplier'];

        $who = [[__('pbuy.s_supplier'), $sp['name'] . ($sp['new'] ? ' (' . __('pbuy.new') . ')' : '')]];
        if ($sp['new'] && ! empty($sp['mobile'])) {
            $who[] = [__('pbuy.s_mobile'), $sp['mobile']];
        }
        if (! $sp['new'] && $sp['owed'] > 0.004) {
            $who[] = [__('pbuy.s_owed_before'), $f($sp['owed']) . ' ' . $cur];
        }

        $items = [];
        $prices = [];
        foreach ($p['lines'] as $l) {
            $u = $l['unit'];
            $sub = [$fq($l['qty']) . ' ' . $u['name'] . ($u['size'] != 1 ? ' (' . $fq($u['size']) . ')' : '') . ' × ' . $f($l['cost'])
                . (! empty($l['by_total']) ? ' (' . __('pbuy.s_from_total') . ')' : '')];
            if ($l['lot'] !== '' || $l['expiry']) {
                $sub[] = trim(($l['lot'] !== '' ? __('pbuy.s_lot') . ' ' . $l['lot'] : '') . ($l['expiry'] ? ' · ' . __('pbuy.s_exp') . ' ' . $this->util->format_date($l['expiry']->toDateString()) : ''), ' ·');
            }
            $items[] = [$l['item']['name'], $f($l['amount']), implode(' · ', $sub)];
            if ($l['price'] !== null) {
                $prices[] = [$l['item']['name'] . ' · 1 ' . $u['name'], $f($l['item']['prices'][$u['id']] ?? 0) . ' → ' . $f($l['price']) . ' ' . $cur];
            }
        }
        $items[] = [__('pbuy.s_total'), $f($p['total']) . ' ' . $cur, ''];

        $money = [];
        if ($p['pay'] === 'none') {
            $money[] = [__('pbuy.s_paid'), __('pbuy.s_paid_none')];
        } else {
            $mname = $this->methods($p['loc'], session('user.business_id'))[$p['method']] ?? $p['method'];
            $money[] = [__('pbuy.s_paid'), $f($p['paid']) . ' ' . $cur . ' · ' . $mname];
        }
        $left = max(0, $p['total'] - $p['paid']);
        if ($left > 0.004) {
            $money[] = [__('pbuy.s_left'), $f($left) . ' ' . $cur];
            $money[] = [__('pbuy.s_owed_after'), $f(($sp['owed'] ?? 0) + $left) . ' ' . $cur];
        }

        $where = [[__('pbuy.s_date'), $this->util->format_date($p['date']->toDateString())], [__('pbuy.s_location'), $p['location']]];
        if ($p['ref'] !== '') {
            $where[] = [__('pbuy.s_ref'), $p['ref']];
        }
        if ($p['note'] !== '') {
            $where[] = [__('pbuy.s_note'), $p['note']];
        }

        $sections = [
            ['step' => 1, 'title' => __('pbuy.st1'), 'rows' => $who],
            ['step' => 2, 'title' => __('pbuy.st2'), 'rows' => $items, 'items' => true],
        ];
        if ($prices) {
            $sections[] = ['step' => 3, 'title' => __('pbuy.s_prices'), 'rows' => $prices];
        }
        $sections[] = ['step' => 4, 'title' => __('pbuy.st4'), 'rows' => array_merge($money, $where)];

        $n = count($p['lines']);
        $line = $left > 0.004
            ? __('pbuy.s_line_owe', ['n' => $n, 'total' => $f($p['total']) . ' ' . $cur, 'paid' => $f($p['paid']) . ' ' . $cur, 'left' => $f($left) . ' ' . $cur, 'supplier' => $sp['name']])
            : __('pbuy.s_line_paid', ['n' => $n, 'total' => $f($p['total']) . ' ' . $cur, 'supplier' => $sp['name']]);

        return ['sections' => $sections, 'line' => $line, 'stock' => __('pbuy.s_stock', ['location' => $p['location']])];
    }

    // ------------------------------------------------------------------ save

    /**
     * Saves the draft: a new supplier first (when there is one), then the purchase through the Add purchase
     * screen's own code, in one transaction. $ack/$reason: the "looks unusual" warnings acknowledged (the token
     * the check gave) and, for a serious one, why. Returns ['ok', 'id', 'ref', 'links'] or the problems.
     */
    public function create($user, $business_id, array $d, $ack = null, $reason = null)
    {
        $c = $this->check($user, $business_id, $d);
        if (! $c['ok']) {
            return ['ok' => false, 'errors' => $c['errors'], 'warnings' => $c['warnings'], 'unusual' => $c['unusual']];
        }
        $p = $c['plan'];
        $mu = new ModuleUtil();
        if (! $mu->isSubscribed($business_id)) {
            return ['ok' => false, 'errors' => [['step' => 5, 'msg' => __('pbuy.e_subscription')]], 'warnings' => []];
        }
        $rate = Business::where('id', $business_id)->value('p_exchange_rate');

        try {
            $t = DB::transaction(function () use ($user, $business_id, $p, $ack, $reason) {
                $sp = $p['supplier'];
                $contact_id = $sp['id'];
                if (! $contact_id) {
                    $res = (new ContactUtil())->createNewContact([
                        'business_id' => $business_id, 'type' => 'supplier', 'name' => $sp['name'], 'first_name' => $sp['name'],
                        'supplier_business_name' => null, 'mobile' => $sp['mobile'] ?? '', 'created_by' => $user->id, 'contact_status' => 'active',
                    ]);
                    $contact_id = $res['data']->id ?? null;
                    if (! $contact_id) {
                        throw new PurchaseFormException(__('pbuy.e_supplier'));
                    }
                }
                $dt = $p['date']->isToday() ? now() : $p['date']->copy()->setTime(12, 0);
                $fields = [
                    'ref_no' => $p['ref'], 'status' => 'received', 'contact_id' => $contact_id,
                    'transaction_date' => $this->util->format_date($dt->toDateTimeString(), true),
                    'total_before_tax' => $this->fmtIn($p['total']), 'location_id' => $p['loc'],
                    'discount_type' => '', 'discount_amount' => '0', 'tax_id' => null, 'tax_amount' => '0',
                    'shipping_details' => '', 'shipping_charges' => '0', 'final_total' => $this->fmtIn($p['total']),
                    'additional_notes' => $p['note'] !== '' ? $p['note'] : null, 'exchange_rate' => 1,
                    'pay_term_number' => null, 'pay_term_type' => null,
                    'purchases' => $this->purchaseLines($p),
                    'payment' => [$this->paymentRow($p, $business_id, $dt)],
                    'unusual_ack' => (string) $ack, 'unusual_reason' => (string) $reason,
                ];
                $req = Request::create(url('purchases'), 'POST', $fields);
                $req->setLaravelSession(request()->session());
                $req->setUserResolver(fn () => $user);
                $editing = collect($p['lines'])->contains(fn ($l) => $l['price'] !== null) ? 1 : null;

                return app(\App\Http\Controllers\PurchaseController::class)->createPurchase($req, $business_id, $user->id, $editing);
            });
        } catch (PurchaseFormException $e) {
            return ['ok' => false, 'errors' => [['step' => 5, 'msg' => $e->getMessage()]], 'warnings' => [], 'unusual' => $c['unusual']];
        } catch (\Throwable $e) {
            \Log::emergency('Purchase assistant: ' . $e->getFile() . ':' . $e->getLine() . ' ' . $e->getMessage());

            return ['ok' => false, 'errors' => [['step' => 5, 'msg' => __('messages.something_went_wrong')]], 'warnings' => []];
        } finally {
            // the Add purchase code keeps the exchange rate it was given as the business's; this flow always buys in the business's own money
            if ($rate !== null && (float) $rate != 1.0) {
                Business::where('id', $business_id)->update(['p_exchange_rate' => $rate]);
            }
        }

        $left = max(0, $p['total'] - $p['paid']);
        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';

        return [
            'ok' => true, 'id' => $t->id, 'ref' => $t->ref_no, 'total' => $f($p['total']) . ' ' . $cur,
            'left' => $left > 0.004 ? $f($left) . ' ' . $cur : null, 'supplier' => $p['supplier']['name'], 'n' => count($p['lines']),
            'links' => array_values(array_filter([
                $user->can('purchase.view') || $user->can('view_own_purchase') ? ['list', url('purchases')] : null,
                $user->can('purchase.update') ? ['edit', url('purchases/' . $t->id . '/edit')] : null,
                $left > 0.004 && $user->can('purchase.payments') ? ['pay', url('purchases')] : null,
            ])),
        ];
    }

    /** The payment as the Add purchase form sends it; nothing paid = an empty row (amount 0 is skipped there). */
    protected function paymentRow(array $p, $business_id, Carbon $dt)
    {
        $row = ['amount' => $this->fmtIn($p['paid']), 'method' => $p['method'] ?: 'cash', 'paid_on' => $this->util->format_date($dt->toDateTimeString(), true), 'note' => ''];
        for ($i = 1; $i < 8; $i++) {
            $row['transaction_no_' . $i] = '';
        }
        if ($p['paid'] > 0 && $p['method']) {
            $acc = json_decode((string) BusinessLocation::where('business_id', $business_id)->where('id', $p['loc'])->value('default_payment_accounts'), true);
            if (! empty($acc[$p['method']]['account'])) {
                $row['account_id'] = $acc[$p['method']]['account'];
            }
        }

        return $row;
    }

    // ------------------------------------------------------------------ the AI parts

    /** Fills a draft from what the person wrote ("10 cartons of Top orange at 7,200 from Mama Brenda, paid 50,000"). */
    public function read($user, $business_id, $text, array $setup)
    {
        $text = trim(mb_substr(strip_tags((string) $text), 0, 1200));
        if ($text === '') {
            return ['ok' => false, 'error' => 'empty'];
        }
        $methods = collect($setup['methods'])->flatten(1)->pluck('name', 'id')->unique()->map(fn ($n, $k) => $k . ' = ' . $n)->implode('; ');
        $system = 'You turn a shop owner\'s description of ONE purchase (goods bought from a supplier) into JSON for a point-of-sale system (Cameroon, money in '
            . ($setup['currency'] ?: 'FCFA') . '). Reply with JSON only, no text around it, with these keys (leave out what was not said, never invent prices or quantities): '
            . '{"supplier": who it was bought from (person or company) or "market" when bought at the market with no supplier to name, "supplier_phone": their phone, '
            . '"lines": [{"product": the product name as said (keep strength/size, e.g. "Paracetamol 500mg"), "qty": how many, "unit": the unit or pack they were bought in as said (e.g. "carton", "box", "bottle"), '
            . '"pack_size": how many single units are in that pack if said, "cost": price paid for ONE of that unit, "total": the line total if only the total was said, "lot": batch number, "expiry": "YYYY-MM-DD"}], '
            . '"paid": "all", "part" or "none" (on credit), "amount": the amount paid when part, "method": one of these ids if said: ' . ($methods ?: 'cash') . ', '
            . '"ref": the supplier\'s invoice number, "date": "YYYY-MM-DD" if a past day was said (today is ' . now()->toDateString() . '), '
            . '"said": one short sentence in ' . (app()->getLocale() === 'fr' ? 'French' : 'English') . ' saying what you understood and what is still missing}. Numbers as plain numbers (7200 not "7,200").';
        $r = (new ProductAssistant())->complete($user, $business_id, $system, 'PURCHASE: ' . $text, 'read: ' . $text, self::PAGE);
        if (! $r['ok']) {
            return $r;
        }
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', trim($r['text']));
        $j = json_decode($t, true);
        if (! is_array($j) && preg_match('/\{.*\}/s', $t, $m)) {
            $j = json_decode($m[0], true);
        }
        if (! is_array($j)) {
            return ['ok' => false, 'error' => 'busy', 'left' => $r['left']];
        }
        [$draft, $missing, $items] = $this->draftFrom($user, $business_id, $j, $setup);

        return ['ok' => true, 'draft' => $draft, 'missing' => $missing, 'items' => $items, 'said' => mb_substr(strip_tags((string) ($j['said'] ?? '')), 0, 300), 'left' => $r['left']];
    }

    /**
     * The AI's answer mapped onto the business's own suppliers and products: [draft, the products not found
     * (to search or add), the items found (for the screen)].
     */
    public function draftFrom($user, $business_id, array $j, array $setup)
    {
        $lc = fn ($s) => mb_strtolower(trim((string) $s));
        $d = [];
        $loc = (int) ($setup['locations'][0]['id'] ?? 0);
        $d['location_id'] = $loc;
        $sup = trim(strip_tags((string) ($j['supplier'] ?? '')));
        if ($sup !== '') {
            if (in_array($lc($sup), ['market', 'marché', 'marche', 'le marché'], true)) {
                $d['market'] = 1;
            } else {
                $hits = $this->suppliers($user, $business_id, $sup);
                $exact = collect($hits)->first(fn ($h) => $lc($h['name']) === $lc($sup) || str_starts_with($lc($h['name']), $lc($sup)));
                $hit = $exact ?: (count($hits) === 1 ? $hits[0] : null);
                if ($hit) {
                    $d['supplier_id'] = $hit['id'];
                    $d['supplier_name'] = $hit['name'];
                    $d['supplier_owed'] = $hit['owed'];
                } else {
                    $d['supplier_new'] = ['name' => mb_substr($sup, 0, 120), 'mobile' => mb_substr(preg_replace('/[^\d+ ]/', '', (string) ($j['supplier_phone'] ?? '')), 0, 30)];
                }
            }
        }
        $lines = [];
        $missing = [];
        $items = [];
        foreach (array_slice((array) ($j['lines'] ?? []), 0, self::MAX_LINES) as $l) {
            if (! is_array($l) || trim((string) ($l['product'] ?? '')) === '') {
                continue;
            }
            $name = mb_substr(strip_tags((string) $l['product']), 0, 120);
            $found = $this->products($user, $business_id, $name, $loc);
            $it = $found[0] ?? null;
            $qty = self::num($l['qty'] ?? null);
            $cost = self::num($l['cost'] ?? null);
            $said_total = $cost === null && $qty ? self::num($l['total'] ?? null) : null;
            if ($said_total !== null) {
                $cost = round($said_total / $qty, 4);
            }
            if (! $it) {
                $missing[] = ['name' => $name, 'qty' => $qty, 'cost' => $cost, 'unit' => mb_substr((string) ($l['unit'] ?? ''), 0, 40)];

                continue;
            }
            // the unit said: one of the item's units by name, else by the pack size said, else its own unit
            $want = rtrim($lc($l['unit'] ?? ''), 's');
            $size = self::num($l['pack_size'] ?? null);
            $unit = null;
            if ($want !== '') {
                $unit = collect($it['units'])->first(fn ($u) => str_contains($lc($u['name']), $want) || str_contains($want, rtrim($lc($u['name']), 's')));
            }
            if (! $unit && $size) {
                $unit = collect($it['units'])->first(fn ($u) => abs($u['size'] - $size) < 0.001);
            }
            $line = ['vid' => $it['vid'], 'unit_id' => ($unit ?: collect($it['units'])->firstWhere('id', $it['unit_id']) ?: $it['units'][0])['id']];
            if ($qty) {
                $line['qty'] = $qty;
            }
            if ($said_total !== null) {
                $line['total'] = $said_total;
                $line['by'] = 'total';
            } elseif ($cost !== null) {
                $line['cost'] = $cost;
            }
            if (! empty($l['lot'])) {
                $line['lot'] = mb_substr(strip_tags((string) $l['lot']), 0, 100);
            }
            if (! empty($l['expiry']) && self::date($l['expiry'])) {
                $line['expiry'] = (string) $l['expiry'];
            }
            $lines[] = $line;
            $items[$it['vid']] = $it;
        }
        $d['lines'] = $lines;
        if (in_array($j['paid'] ?? null, ['all', 'part', 'none'], true)) {
            $d['pay'] = $j['paid'];
        }
        if (self::num($j['amount'] ?? null)) {
            $d['amount'] = self::num($j['amount']);
            $d['pay'] = $d['pay'] ?? 'part';
        }
        $all = collect($setup['methods'][$loc] ?? [])->pluck('id')->all();
        if (! empty($j['method']) && in_array($j['method'], $all, true)) {
            $d['method'] = $j['method'];
        }
        if (! empty($j['ref'])) {
            $d['ref'] = mb_substr(strip_tags((string) $j['ref']), 0, 60);
        }
        if (! empty($j['date']) && ($dt = self::date($j['date'])) && $dt->lte(now())) {
            $d['date'] = $dt->toDateString();
        }

        return [$d, $missing, array_values($items)];
    }

    /** A question asked on one step ("what is a lot?", "what if I paid half?"). */
    public function answer($user, $business_id, $question, $step, array $draft)
    {
        $question = trim(mb_substr(strip_tags((string) $question), 0, 400));
        if ($question === '') {
            return ['ok' => false, 'error' => 'empty'];
        }
        $lang = app()->getLocale() === 'fr' ? 'French' : 'English';
        $system = 'You help a small business owner in Cameroon record ONE purchase (goods bought for the shop) in I-NNOVA POS, step by step, often on a phone. Answer in ' . $lang
            . ', in at most 90 words, plainly, for someone who is not an accountant. Facts about the system: '
            . 'Saving the purchase adds the goods to the stock of the branch chosen. The cost typed is for one of the unit bought (a carton, a box, a bottle); the system divides it to know the cost of each single unit, which profit is worked out from. '
            . 'A selling price can be changed on the prices step; leaving it empty keeps the price. '
            . 'Paid in full, paid part or not paid (on credit): what is not paid is owed to the supplier and shows on the supplier\'s account and in the reports until it is paid from the Purchases list. '
            . 'Bought at the market with no supplier to name: choose "Bought at the market". Batch (lot) and expiry let the till sell the oldest batch first and warn before it expires. '
            . 'Nothing is saved until the person ticks the check box on the last step and presses Save. '
            . 'Reply with JSON only: {"answer": "..."}.';
        $steps = [1 => 'who it was bought from', 2 => 'what was bought (items, quantities, costs)', 3 => 'selling prices', 4 => 'payment, date and branch', 5 => 'check and save'];
        $msg = 'STEP: ' . ($steps[(int) $step] ?? 'start') . "\nTHE PURCHASE SO FAR (JSON): " . json_encode(array_intersect_key($draft, array_flip(['lines', 'pay', 'amount', 'market'])), JSON_UNESCAPED_UNICODE)
            . "\n\nQUESTION: " . $question;
        $r = (new ProductAssistant())->complete($user, $business_id, $system, $msg, 'ask: ' . $question, self::PAGE);
        if (! $r['ok']) {
            return $r;
        }
        $out = BusinessAssistant::parse($r['text']);

        return ['ok' => true, 'html' => BusinessAssistant::html($out['answer']), 'left' => $r['left']];
    }
}
