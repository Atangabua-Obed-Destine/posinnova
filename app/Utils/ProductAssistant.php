<?php

namespace App\Utils;

use App\Brands;
use App\Business;
use App\BusinessLocation;
use App\Category;
use App\Exceptions\ProductFormException;
use App\Product;
use App\TaxRate;
use App\Unit;
use App\Utils\Ai\AiSettings;
use App\Utils\Ai\BusinessAssistant;
use App\Utils\Ai\ProviderUnavailable;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Add a product" in the activity bubble — a short guided flow (what it is, how it is sold,
 * prices, stock, check) for anyone allowed to create products, on a phone as well as a computer.
 *
 * The flow sends a DRAFT (plain fields, below); check() turns it into what will be saved, with the problems
 * and the warnings, and the summary the person ticks before creating; create() saves it through the Products
 * screen's own code (ProductController::createProduct), so every check of that screen applies, and adds the
 * opening stock in the same transaction. The AI (when on) only FILLS the draft from what was typed (read())
 * and answers questions about a step (answer()); it never saves anything.
 *
 * Draft: name, kind (stock|service), category_id | category_new, brand_id | brand_new, unit_id | unit_new,
 * single (sold one by one: 1|0), packs [{unit_id | name + size, price}], price (one unit), cost + cost_per
 * ('u' = one unit, 'p0', 'p1'… = that pack), tax_id, sku, location_id, qty + qty_per, alert + alert_per,
 * lot, expiry (Y-m-d). Prices are what the customer pays (tax included), the cost what the business pays.
 */
class ProductAssistant
{
    public const PAGE = 'product-assistant';

    protected $util;

    public function __construct(Util $util = null)
    {
        $this->util = $util ?: new Util();
    }

    public static function available($user, $business_id)
    {
        try {
            return $user && $business_id && $user->can('product.create');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The AI part (filling from a description, answering questions): on when the assistant is set up and the business has it on. */
    public static function aiOn($business_id)
    {
        try {
            return AiSettings::ready($business_id) && ! BusinessAssistant::businessOff($business_id);
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ------------------------------------------------------------------ what the flow needs

    public function setup($user, $business_id)
    {
        $biz = Business::find($business_id);
        $units = Unit::where('business_id', $business_id)->whereNull('base_unit_id')->orderBy('actual_name')->get(['id', 'actual_name', 'short_name', 'allow_decimal']);
        $subs = Unit::where('business_id', $business_id)->whereNotNull('base_unit_id')->where('base_unit_multiplier', '>', 1)
            ->orderBy('base_unit_multiplier')->get(['id', 'actual_name', 'base_unit_id', 'base_unit_multiplier']);
        $unit_list = $units->map(fn ($u) => [
            'id' => $u->id, 'name' => $u->actual_name, 'short' => $u->short_name, 'decimal' => (bool) $u->allow_decimal,
            'packs' => $subs->where('base_unit_id', $u->id)->map(fn ($s) => ['id' => $s->id, 'name' => $s->actual_name, 'size' => (float) $s->base_unit_multiplier])->values()->all(),
        ])->values()->all();
        $taxes = TaxRate::where('business_id', $business_id)->where('is_tax_group', 0)->get(['id', 'name', 'amount'])
            ->map(fn ($t) => ['id' => $t->id, 'name' => $t->name . ' (' . (float) $t->amount . ' %)'])->values()->all();
        $locations = $this->locations($user, $business_id);
        $type = $biz ? BusinessTypes::of($biz) : 'other';

        return [
            'type' => $type,
            'kind' => in_array($type, ['clinic', 'hotel'], true) ? '' : 'stock',
            'units' => $unit_list,
            'categories' => Category::forDropdown($business_id, 'product')->map(fn ($n, $id) => ['id' => $id, 'name' => $n])->values()->all(),
            'brands' => Brands::where('business_id', $business_id)->orderBy('name')->get(['id', 'name'])->toArray(),
            'taxes' => $taxes,
            'locations' => collect($locations)->map(fn ($n, $id) => ['id' => $id, 'name' => $n])->values()->all(),
            'lots' => (bool) session('business.enable_lot_number'),
            'expiry' => (bool) session('business.enable_product_expiry'),
            'can' => [
                'unit' => $user->can('unit.create'), 'category' => $user->can('category.create'), 'brand' => $user->can('brand.create'),
                'stock_price' => $user->can('view_purchase_price') || $user->can('purchase.create') || $user->can('product.opening_stock'),
            ],
            'ai' => self::aiOn($business_id),
            'quota' => $this->quotaOk($business_id),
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

    protected function quotaOk($business_id)
    {
        try {
            return (new ModuleUtil())->isQuotaAvailable('products', $business_id);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /** Products that may be the same one: the name's words, or the code/barcode exactly. */
    public function find($business_id, $q)
    {
        $q = trim(mb_substr((string) $q, 0, 120));
        if (mb_strlen($q) < 3) {
            return [];
        }
        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower($q)), fn ($w) => mb_strlen($w) >= 2));
        $rows = Product::where('products.business_id', $business_id)
            ->leftJoin('variations as v', 'v.product_id', '=', 'products.id')
            ->leftJoin('units as u', 'u.id', '=', 'products.unit_id')
            ->where(function ($w) use ($words, $q) {
                $w->where(function ($a) use ($words) {
                    foreach (array_slice($words, 0, 4) as $word) {
                        $a->whereRaw('LOWER(products.name) LIKE ?', ['%' . addcslashes($word, '%_\\') . '%']);
                    }
                })->orWhere('products.sku', $q)->orWhere('v.sub_sku', $q);
            })
            ->whereNull('v.deleted_at')
            ->groupBy('products.id', 'products.name', 'products.sku', 'u.actual_name', 'products.enable_stock', 'products.is_inactive')
            ->selectRaw('products.id, products.name, products.sku, u.actual_name unit, products.enable_stock, products.is_inactive, MAX(v.sell_price_inc_tax) price, MAX(v.id) vid')
            ->limit(5)->get();

        return $rows->map(function ($r) {
            $stock = $r->enable_stock ? (float) DB::table('variation_location_details')->where('product_id', $r->id)->sum('qty_available') : null;

            return [
                'id' => $r->id, 'name' => $r->name, 'sku' => $r->sku, 'unit' => $r->unit,
                'stock' => $stock === null ? null : $this->util->num_f($stock, false, null, true), 'price' => $this->util->num_f((float) $r->price),
                'inactive' => (bool) $r->is_inactive, 'url' => url('products/' . $r->id . '/edit'),
            ];
        })->all();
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
        // "8,000" / "8 000" / "12,5" (a comma as the decimal mark when it is followed by 1-2 digits only)
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $s)) {
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    /**
     * ['ok', 'errors' => [..], 'warnings' => [..], 'summary' => [sections], 'plan' => what create() saves].
     */
    public function check($user, $business_id, array $d)
    {
        $errors = [];
        $warnings = [];
        $f = fn ($n) => $this->util->num_f($n);
        $fq = fn ($n) => $this->util->num_f($n, false, null, true);

        $name = trim(mb_substr(strip_tags((string) ($d['name'] ?? '')), 0, 190));
        if ($name === '') {
            $errors[] = ['step' => 1, 'msg' => __('padd.e_name')];
        }
        $kind = ($d['kind'] ?? 'stock') === 'service' ? 'service' : 'stock';

        // category / brand: one of the business's, or a new one (when allowed)
        $category = $this->pick($business_id, 'categories', $d['category_id'] ?? null, $d['category_new'] ?? null, 'category', $user, $errors, 1, fn ($q) => $q->where('category_type', 'product'));
        $brand = $this->pick($business_id, 'brands', $d['brand_id'] ?? null, $d['brand_new'] ?? null, 'brand', $user, $errors, 1);

        // the unit it is counted in
        $unit = null;
        if (! empty($d['unit_id'])) {
            $u = Unit::where('business_id', $business_id)->whereNull('base_unit_id')->find((int) $d['unit_id']);
            if ($u) {
                $unit = ['id' => $u->id, 'name' => $u->actual_name, 'new' => false, 'decimal' => (bool) $u->allow_decimal];
            }
        }
        if (! $unit && trim((string) ($d['unit_new'] ?? '')) !== '') {
            $nm = trim(mb_substr(strip_tags($d['unit_new']), 0, 60));
            $u = Unit::where('business_id', $business_id)->whereNull('base_unit_id')->whereRaw('LOWER(actual_name) = ?', [mb_strtolower($nm)])->first();
            if ($u) {
                $unit = ['id' => $u->id, 'name' => $u->actual_name, 'new' => false, 'decimal' => (bool) $u->allow_decimal];
            } elseif ($user->can('unit.create')) {
                $unit = ['id' => null, 'name' => $nm, 'new' => true, 'decimal' => false];
            } else {
                $errors[] = ['step' => 2, 'msg' => __('padd.e_unit_perm', ['name' => $nm])];
            }
        }
        if (! $unit && ! array_filter($errors, fn ($e) => $e['step'] === 2)) {
            $errors[] = ['step' => 2, 'msg' => __('padd.e_unit')];
        }

        // the packs it is also sold in (goods only)
        $packs = [];
        if ($kind === 'stock' && $unit) {
            foreach (array_slice((array) ($d['packs'] ?? []), 0, 6) as $i => $p) {
                if (! is_array($p)) {
                    continue;
                }
                $pk = null;
                if (! empty($p['unit_id']) && ! $unit['new']) {
                    $s = Unit::where('business_id', $business_id)->where('base_unit_id', $unit['id'])->find((int) $p['unit_id']);
                    if ($s && (float) $s->base_unit_multiplier > 1) {
                        $pk = ['id' => $s->id, 'name' => $s->actual_name, 'size' => (float) $s->base_unit_multiplier, 'new' => false];
                    }
                }
                if (! $pk) {
                    $nm = trim(mb_substr(strip_tags((string) ($p['name'] ?? '')), 0, 50));
                    $size = self::num($p['size'] ?? null);
                    if ($nm === '' && ! $size) {
                        continue;
                    }
                    if ($nm === '' || ! $size || $size <= 1 || $size > 100000) {
                        $errors[] = ['step' => 2, 'msg' => __('padd.e_pack', ['name' => $nm ?: '?'])];

                        continue;
                    }
                    $s = $unit['new'] ? null : Unit::where('business_id', $business_id)->where('base_unit_id', $unit['id'])
                        ->whereRaw('LOWER(actual_name) = ?', [mb_strtolower($nm)])->where('base_unit_multiplier', $size)->first();
                    if ($s) {
                        $pk = ['id' => $s->id, 'name' => $s->actual_name, 'size' => (float) $s->base_unit_multiplier, 'new' => false];
                    } elseif ($user->can('unit.create')) {
                        $pk = ['id' => null, 'name' => $nm, 'size' => (float) $size, 'new' => true];
                    } else {
                        $errors[] = ['step' => 2, 'msg' => __('padd.e_unit_perm', ['name' => $nm])];

                        continue;
                    }
                }
                if (collect($packs)->contains(fn ($x) => $x['size'] == $pk['size'] && mb_strtolower($x['name']) === mb_strtolower($pk['name']))) {
                    continue;
                }
                $pk['key'] = 'p' . $i;
                $pk['price'] = self::num($p['price'] ?? null);
                $packs[] = $pk;
            }
        }
        $single = $kind === 'service' || ! $packs || ! empty($d['single']);

        // prices (what the customer pays) and the cost (what the business pays)
        $price = self::num($d['price'] ?? null);
        if ($single && (! $price || $price <= 0)) {
            $errors[] = ['step' => 3, 'msg' => __('padd.e_price', ['unit' => $unit['name'] ?? ''])];
        }
        foreach ($packs as $pk) {
            if ($pk['price'] !== null && $pk['price'] <= 0) {
                $errors[] = ['step' => 3, 'msg' => __('padd.e_pack_price', ['name' => $pk['name']])];
            } elseif (! $single && ! $pk['price']) {
                $errors[] = ['step' => 3, 'msg' => __('padd.e_pack_price', ['name' => $pk['name']])];
            }
        }
        if (! $single && $packs) {
            // not sold one by one: the single-unit price is the cheapest pack's price per unit (the till's fall-back)
            $per = collect($packs)->filter(fn ($p) => $p['price'] > 0)->map(fn ($p) => $p['price'] / $p['size'])->min();
            $price = $per ?: $price;
        }
        $sizeOf = function ($key) use ($packs) {
            foreach ($packs as $p) {
                if ($p['key'] === $key) {
                    return $p['size'];
                }
            }

            return 1;
        };
        $cost = self::num($d['cost'] ?? null);
        $cost_unit = $cost !== null && $cost >= 0 ? $cost / $sizeOf($d['cost_per'] ?? 'u') : null;

        $tax = null;
        if (! empty($d['tax_id'])) {
            $t = TaxRate::where('business_id', $business_id)->find((int) $d['tax_id']);
            if ($t) {
                $tax = ['id' => $t->id, 'name' => $t->name, 'rate' => (float) $t->amount];
            }
        }

        $sku = trim(mb_substr(strip_tags((string) ($d['sku'] ?? '')), 0, 60));
        if ($sku !== '') {
            $taken = Product::where('business_id', $business_id)->where('sku', $sku)->exists()
                || DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $business_id)->where('v.sub_sku', $sku)->whereNull('v.deleted_at')->exists();
            if ($taken) {
                $errors[] = ['step' => 1, 'msg' => __('padd.e_sku', ['sku' => $sku])];
            }
        }

        // stock on the shelf now (goods only)
        $stock = null;
        $alert = null;
        if ($kind === 'stock') {
            $qty = self::num($d['qty'] ?? null);
            $alert_n = self::num($d['alert'] ?? null);
            $alert = $alert_n ? $alert_n * $sizeOf($d['alert_per'] ?? 'u') : null;
            if ($qty !== null && $qty < 0) {
                $errors[] = ['step' => 4, 'msg' => __('padd.e_qty')];
            } elseif ($qty) {
                $locs = $this->locations($user, $business_id);
                $loc = (int) ($d['location_id'] ?? 0);
                if (! isset($locs[$loc])) {
                    $errors[] = ['step' => 4, 'msg' => __('padd.e_location')];
                } else {
                    $exp = null;
                    if (! empty($d['expiry']) && session('business.enable_product_expiry')) {
                        try {
                            $exp = \Carbon\Carbon::createFromFormat('Y-m-d', substr((string) $d['expiry'], 0, 10))->startOfDay();
                        } catch (\Throwable $e) {
                            $errors[] = ['step' => 4, 'msg' => __('padd.e_expiry')];
                        }
                    }
                    $stock = [
                        'location_id' => $loc, 'location' => $locs[$loc], 'qty' => $qty * $sizeOf($d['qty_per'] ?? 'u'),
                        'lot' => session('business.enable_lot_number') ? trim(mb_substr(strip_tags((string) ($d['lot'] ?? '')), 0, 100)) : '',
                        'expiry' => $exp,
                    ];
                    if ($exp && $exp->lt(now()->startOfDay())) {
                        $warnings[] = ['step' => 4, 'msg' => __('padd.w_expired', ['date' => $exp->format('d/m/Y')])];
                    } elseif ($exp && $exp->lt(now()->addDays(90))) {
                        $warnings[] = ['step' => 4, 'msg' => __('padd.w_expires_soon', ['date' => $exp->format('d/m/Y')])];
                    }
                }
            }
        }

        // warnings: below cost, a pack dearer than its singles, no cost, a product of that name already there
        if ($cost_unit !== null && $cost_unit > 0) {
            if ($single && $price && $price < $cost_unit) {
                $warnings[] = ['step' => 3, 'msg' => __('padd.w_below_cost', ['unit' => $unit['name'] ?? '', 'price' => $f($price), 'cost' => $f($cost_unit)])];
            }
            foreach ($packs as $pk) {
                if ($pk['price'] && $pk['price'] < $cost_unit * $pk['size']) {
                    $warnings[] = ['step' => 3, 'msg' => __('padd.w_below_cost', ['unit' => $pk['name'], 'price' => $f($pk['price']), 'cost' => $f($cost_unit * $pk['size'])])];
                }
            }
        } elseif ($kind === 'stock') {
            $warnings[] = ['step' => 3, 'msg' => __('padd.w_no_cost')];
        }
        if ($single && $price) {
            foreach ($packs as $pk) {
                if ($pk['price'] && $pk['price'] > $price * $pk['size'] + 0.001) {
                    $warnings[] = ['step' => 3, 'msg' => __('padd.w_pack_dearer', ['pack' => $pk['name'], 'price' => $f($pk['price']), 'n' => $fq($pk['size']), 'unit' => $unit['name'], 'singles' => $f($price * $pk['size'])])];
                }
            }
        }
        if ($name !== '' && Product::where('business_id', $business_id)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->exists()) {
            $warnings[] = ['step' => 1, 'msg' => __('padd.w_same_name', ['name' => $name])];
        }
        if (! $this->quotaOk($business_id)) {
            $errors[] = ['step' => 5, 'msg' => (new ModuleUtil())->quotaMessage('products', $business_id)];
        }

        $plan = compact('name', 'kind', 'category', 'brand', 'unit', 'packs', 'single', 'price', 'cost_unit', 'tax', 'sku', 'stock', 'alert');

        return ['ok' => ! $errors, 'errors' => $errors, 'warnings' => $warnings, 'summary' => $errors ? [] : $this->summary($plan), 'plan' => $plan];
    }

    /** A category or brand: the business's own one (by id), else a new one by name when the person may add them. */
    protected function pick($business_id, $table, $id, $new, $what, $user, array &$errors, $step, callable $extra = null)
    {
        if (! empty($id)) {
            $q = DB::table($table)->where('business_id', $business_id)->whereNull('deleted_at')->where('id', (int) $id);
            if ($extra) {
                $extra($q);
            }
            $row = $q->first(['id', 'name']);
            if ($row) {
                return ['id' => $row->id, 'name' => $row->name, 'new' => false];
            }
        }
        $nm = trim(mb_substr(strip_tags((string) $new), 0, 120));
        if ($nm === '') {
            return null;
        }
        $q = DB::table($table)->where('business_id', $business_id)->whereNull('deleted_at')->whereRaw('LOWER(name) = ?', [mb_strtolower($nm)]);
        if ($extra) {
            $extra($q);
        }
        $row = $q->first(['id', 'name']);
        if ($row) {
            return ['id' => $row->id, 'name' => $row->name, 'new' => false];
        }
        if (! $user->can($what . '.create')) {
            $errors[] = ['step' => $step, 'msg' => __('padd.e_' . $what . '_perm', ['name' => $nm])];

            return null;
        }

        return ['id' => null, 'name' => $nm, 'new' => true];
    }

    /** The check screen: what it is, how it is sold, cost and profit, stock; and one line on what happens at the till. */
    protected function summary(array $p)
    {
        $f = fn ($n) => $this->util->num_f($n);
        $fq = fn ($n) => $this->util->num_f($n, false, null, true);
        $cur = session('currency.symbol') ?: 'FCFA';
        $new = ' (' . __('padd.new') . ')';
        $u = $p['unit']['name'];

        $what = [[__('padd.s_name'), $p['name']], [__('padd.s_kind'), __('padd.kind_' . $p['kind'])]];
        if ($p['category']) {
            $what[] = [__('padd.s_category'), $p['category']['name'] . ($p['category']['new'] ? $new : '')];
        }
        if ($p['brand']) {
            $what[] = [__('padd.s_brand'), $p['brand']['name'] . ($p['brand']['new'] ? $new : '')];
        }
        $what[] = [__('padd.s_sku'), $p['sku'] !== '' ? $p['sku'] : __('padd.s_sku_auto')];

        $sold = [[__('padd.s_counted'), $u . ($p['unit']['new'] ? $new : '')]];
        if ($p['single']) {
            $sold[] = ['1 ' . $u, $f($p['price']) . ' ' . $cur];
        }
        foreach ($p['packs'] as $pk) {
            $pp = $pk['price'] ?: $p['price'] * $pk['size'];
            $sold[] = [$pk['name'] . ' (' . $fq($pk['size']) . ' ' . $u . ')' . ($pk['new'] ? $new : ''), $f($pp) . ' ' . $cur . ($pk['price'] ? '' : ' · ' . __('padd.s_auto'))];
        }
        if ($p['tax']) {
            $sold[] = [__('padd.s_tax'), $p['tax']['name'] . ' · ' . __('padd.s_tax_inc')];
        }

        $money = [];
        if ($p['cost_unit'] !== null) {
            $money[] = [__('padd.s_cost'), $f($p['cost_unit']) . ' ' . $cur . ' / ' . $u];
            $profits = [];
            if ($p['single']) {
                $profits[] = $f($p['price'] - $p['cost_unit']) . ' / ' . $u;
            }
            foreach ($p['packs'] as $pk) {
                $pp = $pk['price'] ?: $p['price'] * $pk['size'];
                $profits[] = $f($pp - $p['cost_unit'] * $pk['size']) . ' / ' . $pk['name'];
            }
            $money[] = [__('padd.s_profit'), implode(' · ', $profits)];
        } else {
            $money[] = [__('padd.s_cost'), __('padd.s_cost_none')];
        }

        $sections = [
            ['step' => 1, 'title' => __('padd.st1'), 'rows' => $what],
            ['step' => 2, 'title' => __('padd.st2'), 'rows' => $sold],
            ['step' => 3, 'title' => __('padd.st3'), 'rows' => $money],
        ];
        if ($p['kind'] === 'stock') {
            $rows = [];
            if ($p['stock']) {
                $in = '';
                $big = collect($p['packs'])->sortByDesc('size')->first(fn ($pk) => $p['stock']['qty'] >= $pk['size'] && fmod($p['stock']['qty'], $pk['size']) == 0.0);
                if ($big) {
                    $in = ' (' . $fq($p['stock']['qty'] / $big['size']) . ' ' . $big['name'] . ')';
                }
                $rows[] = [$p['stock']['location'], $fq($p['stock']['qty']) . ' ' . $u . $in];
                if ($p['stock']['lot'] !== '' || $p['stock']['expiry']) {
                    $rows[] = [__('padd.s_batch'), trim(($p['stock']['lot'] ?: '—') . ' · ' . ($p['stock']['expiry'] ? $p['stock']['expiry']->format('d/m/Y') : '—'))];
                }
            } else {
                $rows[] = [__('padd.s_stock_now'), __('padd.s_stock_none')];
            }
            $rows[] = [__('padd.s_alert'), $p['alert'] ? $fq($p['alert']) . ' ' . $u : __('padd.s_alert_none')];
            $sections[] = ['step' => 4, 'title' => __('padd.st4'), 'rows' => $rows];
        }

        // at the till
        $pk = $p['packs'][0] ?? null;
        if ($p['kind'] === 'service') {
            $till = __('padd.till_service', ['price' => $f($p['price']) . ' ' . $cur]);
        } elseif ($pk) {
            $till = __('padd.till_pack', ['pack' => $pk['name'], 'price' => $f($pk['price'] ?: $p['price'] * $pk['size']) . ' ' . $cur, 'n' => $fq($pk['size']), 'unit' => $u]);
        } else {
            $till = __('padd.till_single', ['unit' => $u, 'price' => $f($p['price']) . ' ' . $cur]);
        }

        return ['sections' => $sections, 'till' => $till];
    }

    // ------------------------------------------------------------------ create

    /**
     * Saves the draft: new category/brand/units first, then the product through the Products screen's own
     * code, the opening stock in the same transaction. Returns ['ok', 'id', 'name', 'sku', 'links'] or the check's problems.
     */
    public function create($user, $business_id, array $d, UploadedFile $image = null)
    {
        $c = $this->check($user, $business_id, $d);
        if (! $c['ok']) {
            return ['ok' => false, 'errors' => $c['errors'], 'warnings' => $c['warnings']];
        }
        $p = $c['plan'];
        $tu = $this->util;
        $n = fn ($v) => $tu->num_f($v);

        try {
            $product = DB::transaction(function () use ($user, $business_id, $p, $image, $tu, $n) {
                $uid = $user->id;
                $category_id = $p['category'] ? ($p['category']['id'] ?: Category::create(['name' => $p['category']['name'], 'business_id' => $business_id, 'parent_id' => 0,
                    'created_by' => $uid, 'category_type' => 'product'])->id) : null;
                $brand_id = $p['brand'] ? ($p['brand']['id'] ?: Brands::create(['name' => $p['brand']['name'], 'business_id' => $business_id, 'created_by' => $uid])->id) : null;
                $unit_id = $p['unit']['id'] ?: Unit::create(['business_id' => $business_id, 'actual_name' => $p['unit']['name'], 'short_name' => mb_substr($p['unit']['name'], 0, 20),
                    'allow_decimal' => 0, 'created_by' => $uid])->id;
                $sub_ids = [];
                $unit_prices = [];
                foreach ($p['packs'] as $pk) {
                    $pid = $pk['id'] ?: Unit::create(['business_id' => $business_id, 'actual_name' => $pk['name'], 'short_name' => mb_substr($pk['name'], 0, 20),
                        'allow_decimal' => 0, 'base_unit_id' => $unit_id, 'base_unit_multiplier' => $pk['size'], 'created_by' => $uid])->id;
                    $sub_ids[] = $pid;
                    if ($pk['price']) {
                        $unit_prices[$pid] = ['inc' => $n($pk['price']), 'exc' => ''];
                    }
                }
                if ($sub_ids && $p['single']) {
                    array_unshift($sub_ids, $unit_id);
                }

                $rate = $p['tax']['rate'] ?? 0;
                $dsp_inc = (float) $p['price'];
                $dsp = $tu->calc_percentage_base($dsp_inc, $rate);
                $dpp_inc = (float) ($p['cost_unit'] ?? 0);
                $dpp = $tu->calc_percentage_base($dpp_inc, $rate);
                $profit = $dpp > 0 ? ($dsp - $dpp) * 100 / $dpp : 0;
                $locations = array_keys(BusinessLocation::forDropdown($business_id)->toArray());

                $fields = [
                    'name' => $p['name'], 'type' => 'single', 'unit_id' => $unit_id, 'sub_unit_ids' => $sub_ids ?: null,
                    'category_id' => $category_id, 'brand_id' => $brand_id, 'tax' => $p['tax']['id'] ?? null, 'tax_type' => 'inclusive',
                    'barcode_type' => 'C128', 'sku' => $p['sku'], 'enable_stock' => $p['kind'] === 'stock' ? 1 : 0,
                    'alert_quantity' => $p['alert'] ? $tu->num_f($p['alert'], false, null, true) : null,
                    'single_dpp' => $n($dpp), 'single_dpp_inc_tax' => $n($dpp_inc), 'profit_percent' => $n($profit),
                    'single_dsp' => $n($dsp), 'single_dsp_inc_tax' => $n($dsp_inc), 'unit_prices' => $unit_prices,
                    'product_locations' => $locations,
                ];
                $req = Request::create(url('products'), 'POST', $fields, [], $image ? ['image' => $image] : []);
                $req->setLaravelSession(request()->session());
                $req->setUserResolver(fn () => $user);

                $stock = $p['stock'];
                $ctl = app(\App\Http\Controllers\ProductController::class);

                return $ctl->createProduct($req, $business_id, function ($product) use ($stock, $dpp, $tu, $business_id, $uid) {
                    if (! $stock || $product->enable_stock != 1) {
                        return;
                    }
                    $start = session('financial_year.start');
                    $date = $start ? \Carbon\Carbon::createFromFormat('Y-m-d', $start)->toDateTimeString() : now()->toDateTimeString();
                    $product->load('product_tax', 'variations');
                    $tu = new ProductUtil();
                    $tu->addSingleProductOpeningStock($business_id, $product, [$stock['location_id'] => [
                        'purchase_price' => $tu->num_f($dpp), 'quantity' => $tu->num_f($stock['qty'], false, null, true),
                        'exp_date' => $stock['expiry'] ? $stock['expiry']->format('d-m-Y') : null, 'lot_number' => $stock['lot'] ?: null,
                    ]], $date, $uid);
                });
            });
        } catch (ProductFormException $e) {
            return ['ok' => false, 'errors' => [['step' => 5, 'msg' => $e->getMessage()]], 'warnings' => []];
        } catch (\Throwable $e) {
            \Log::emergency('Product assistant: ' . $e->getFile() . ':' . $e->getLine() . ' ' . $e->getMessage());

            return ['ok' => false, 'errors' => [['step' => 5, 'msg' => __('messages.something_went_wrong')]], 'warnings' => []];
        }

        $product->refresh();
        $vid = optional($product->variations()->first())->id;

        return [
            'ok' => true, 'id' => $product->id, 'name' => $product->name, 'sku' => $product->sku,
            'stock' => $p['stock'] ? $this->util->num_f($p['stock']['qty'], false, null, true) . ' ' . $p['unit']['name'] . ' · ' . $p['stock']['location'] : null,
            'links' => array_values(array_filter([
                $user->can('sell.create') || $user->can('direct_sell.access') ? ['pos', url('pos/create')] : null,
                ['labels', url('labels/show') . '?product_id=' . $product->id],
                $user->can('product.update') ? ['edit', url('products/' . $product->id . '/edit')] : null,
            ])),
            'variation_id' => $vid,
        ];
    }

    // ------------------------------------------------------------------ the AI parts

    /** Fills a draft from what the person wrote ("Paracetamol 500mg, tablets, card of 10 at 1,150…"). */
    public function read($user, $business_id, $text, array $setup)
    {
        $text = trim(mb_substr(strip_tags((string) $text), 0, 800));
        if ($text === '') {
            return ['ok' => false, 'error' => 'empty'];
        }
        $units = collect($setup['units'])->map(fn ($u) => $u['name'] . (count($u['packs']) ? ' (packs: ' . implode(', ', array_map(fn ($p) => $p['name'] . ' = ' . $p['size'], $u['packs'])) . ')' : ''))->implode('; ');
        $cats = collect($setup['categories'])->pluck('name')->take(80)->implode('; ');
        $system = 'You turn a shop owner\'s description of ONE new product into JSON for a point-of-sale system (Cameroon, prices in '
            . ($setup['currency'] ?: 'FCFA') . '). Reply with JSON only, no text around it, with these keys (leave out what was not said, never invent prices or quantities): '
            . '{"name": product name as it should appear on receipts (keep strength/size, e.g. "Paracetamol 500mg"), "kind": "stock" (goods that are counted) or "service" (consultation, delivery, labour; never counted), '
            . '"category": a category name (prefer one of the existing ones), "brand": brand name, "unit": the smallest unit it is counted in (prefer an existing unit name), '
            . '"single": true if it is also sold one by one, "packs": [{"name": pack name e.g. "Card", "size": how many units are in it, "price": selling price of the pack}], '
            . '"price": selling price of ONE unit, "cost": what the business pays, "cost_per": "unit" or the pack name the cost is for, '
            . '"qty": quantity on the shelf now, "qty_per": "unit" or the pack name, "alert": warn when stock goes below this, "alert_per": "unit" or pack name, '
            . '"lot": batch number, "expiry": "YYYY-MM-DD", "said": one short sentence in ' . (app()->getLocale() === 'fr' ? 'French' : 'English') . ' saying what you understood and what is still missing}. '
            . 'Numbers as plain numbers (8000 not "8,000").';
        $msg = "BUSINESS TYPE: " . $setup['type'] . "\nEXISTING UNITS: " . ($units ?: 'none') . "\nEXISTING CATEGORIES: " . ($cats ?: 'none') . "\n\nDESCRIPTION: " . $text;

        $r = $this->complete($user, $business_id, $system, $msg, 'read: ' . $text);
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

        return ['ok' => true, 'draft' => $this->draftFrom($j, $setup), 'said' => mb_substr(strip_tags((string) ($j['said'] ?? '')), 0, 300), 'left' => $r['left']];
    }

    /** The AI's answer mapped onto the business's own units, categories and packs. */
    public function draftFrom(array $j, array $setup)
    {
        $lc = fn ($s) => mb_strtolower(trim((string) $s));
        $d = [];
        if (! empty($j['name'])) {
            $d['name'] = mb_substr(strip_tags((string) $j['name']), 0, 190);
        }
        if (isset($j['kind'])) {
            $d['kind'] = $j['kind'] === 'service' ? 'service' : 'stock';
        }
        if (! empty($j['category'])) {
            $hit = collect($setup['categories'])->first(fn ($c) => $lc($c['name']) === $lc($j['category']));
            $hit ? $d['category_id'] = $hit['id'] : $d['category_new'] = mb_substr(strip_tags((string) $j['category']), 0, 120);
        }
        if (! empty($j['brand'])) {
            $hit = collect($setup['brands'])->first(fn ($b) => $lc($b['name']) === $lc($j['brand']));
            $hit ? $d['brand_id'] = $hit['id'] : $d['brand_new'] = mb_substr(strip_tags((string) $j['brand']), 0, 120);
        }
        $unit = null;
        if (! empty($j['unit'])) {
            $want = $lc($j['unit']);
            $unit = collect($setup['units'])->first(fn ($u) => $lc($u['name']) === $want || $lc($u['short']) === $want
                || rtrim($lc($u['name']), 's') === rtrim($want, 's') || preg_replace('/\(s\)$/', '', $lc($u['name'])) === rtrim($want, 's'));
            $unit ? $d['unit_id'] = $unit['id'] : $d['unit_new'] = mb_substr(strip_tags((string) $j['unit']), 0, 60);
        }
        $packs = [];
        foreach (array_slice((array) ($j['packs'] ?? []), 0, 6) as $p) {
            if (! is_array($p)) {
                continue;
            }
            $size = self::num($p['size'] ?? null);
            $nm = trim(strip_tags((string) ($p['name'] ?? '')));
            $hit = $unit ? collect($unit['packs'])->first(fn ($x) => $size && $x['size'] == $size && ($nm === '' || str_contains($lc($x['name']), rtrim($lc($nm), 's')))) : null;
            $packs[] = $hit ? ['unit_id' => $hit['id'], 'name' => $hit['name'], 'size' => $hit['size'], 'price' => self::num($p['price'] ?? null)]
                : ['name' => mb_substr($nm ?: ('Pack ' . $size), 0, 50), 'size' => $size, 'price' => self::num($p['price'] ?? null)];
        }
        if ($packs) {
            $d['packs'] = $packs;
        }
        if (isset($j['single'])) {
            $d['single'] = $j['single'] ? 1 : 0;
        }
        $per = function ($v) use ($packs, $lc) {
            $v = $lc($v);
            if ($v === '' || $v === 'unit') {
                return 'u';
            }
            foreach ($packs as $i => $p) {
                if (str_contains($lc($p['name']), rtrim($v, 's')) || str_contains($v, rtrim($lc($p['name']), 's'))) {
                    return 'p' . $i;
                }
            }

            return 'u';
        };
        foreach (['price', 'cost', 'qty', 'alert'] as $k) {
            if (isset($j[$k]) && self::num($j[$k]) !== null) {
                $d[$k] = self::num($j[$k]);
            }
        }
        foreach (['cost_per', 'qty_per', 'alert_per'] as $k) {
            if (isset($j[$k])) {
                $d[$k] = $per($j[$k]);
            }
        }
        if (! empty($j['lot'])) {
            $d['lot'] = mb_substr(strip_tags((string) $j['lot']), 0, 100);
        }
        if (! empty($j['expiry']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $j['expiry'])) {
            $d['expiry'] = $j['expiry'];
        }

        return $d;
    }

    /** A question asked on one step ("what is a sub-unit?", "should I count it?"). */
    public function answer($user, $business_id, $question, $step, array $draft)
    {
        $question = trim(mb_substr(strip_tags((string) $question), 0, 400));
        if ($question === '') {
            return ['ok' => false, 'error' => 'empty'];
        }
        $lang = app()->getLocale() === 'fr' ? 'French' : 'English';
        $system = 'You help a small business owner in Cameroon add ONE product in I-NNOVA POS, step by step, often on a phone. Answer the question in ' . $lang
            . ', in at most 90 words, plainly, for someone who is not an accountant. Facts about the system: '
            . 'Stock is always counted in one small unit (tablet, bottle, piece); packs (card of 10, box of 100, carton of 24) are sold from it and take their size out of stock. '
            . 'Each unit can have its own selling price; a pack left without price costs the single price times its size. '
            . 'The cost (what the business pays) is what profit is computed from; without it reports show the whole price as profit. '
            . 'A service (consultation, delivery, labour) is never counted. The alert quantity puts the product in the reminders before it runs out. '
            . 'Batch (lot) and expiry let the till sell the oldest batch first and warn before it expires. Prices typed are what the customer pays, tax included. '
            . 'Nothing is saved until the person ticks the check box on the last step and presses Create. '
            . 'Reply with JSON only: {"answer": "..."}.';
        $steps = [1 => 'what it is (name, goods or service, category)', 2 => 'how it is sold (unit and packs)', 3 => 'prices and cost', 4 => 'stock on the shelf', 5 => 'check and create'];
        $msg = 'STEP: ' . ($steps[(int) $step] ?? 'start') . "\nTHE PRODUCT SO FAR (JSON): " . json_encode(array_intersect_key($draft, array_flip(['name', 'kind', 'unit_new', 'packs', 'single', 'price', 'cost', 'qty'])), JSON_UNESCAPED_UNICODE)
            . "\n\nQUESTION: " . $question;
        $r = $this->complete($user, $business_id, $system, $msg, 'ask: ' . $question);
        if (! $r['ok']) {
            return $r;
        }
        $out = BusinessAssistant::parse($r['text']);

        return ['ok' => true, 'html' => BusinessAssistant::html($out['answer']), 'left' => $r['left']];
    }

    /** One call to the AI services (in their order), counted in the day's questions like the assistant's (also used by PurchaseAssistant). */
    public function complete($user, $business_id, $system, $msg, $logged, $page = null)
    {
        if (! self::aiOn($business_id)) {
            return ['ok' => false, 'error' => 'off'];
        }
        if (BusinessAssistant::left($user, $business_id) <= 0) {
            return ['ok' => false, 'error' => 'limit', 'left' => 0];
        }
        $row = ['business_id' => $business_id, 'user_id' => $user->id, 'page' => $page ?: self::PAGE, 'question' => mb_substr($logged, 0, 1000), 'created_at' => now(), 'updated_at' => now()];
        $errors = [];
        foreach (AiSettings::forBusiness($business_id)['providers'] as $p) {
            if (! $p['enabled'] || $p['key'] === '' || Cache::has($p['rest'])) {
                continue;
            }
            $t = microtime(true);
            try {
                $text = AiSettings::client($p['name'])->complete($system, $msg, $p['key'], $p['model']);
                DB::table('ai_questions')->insert($row + ['answer' => mb_substr($text, 0, 4000), 'provider' => $p['name'], 'model' => $p['model'], 'ms' => (int) ((microtime(true) - $t) * 1000), 'ok' => true]);

                return ['ok' => true, 'text' => $text, 'left' => BusinessAssistant::left($user, $business_id)];
            } catch (ProviderUnavailable $e) {
                $errors[] = $e->getMessage();
                Cache::put($p['rest'], true, min(600, max(30, $e->retryAfter)));
            } catch (\Throwable $e) {
                $errors[] = $p['label'] . ': ' . $e->getMessage();
            }
        }
        DB::table('ai_questions')->insert($row + ['ok' => false, 'error' => mb_substr(implode(' | ', $errors) ?: 'no service available', 0, 255)]);

        return ['ok' => false, 'error' => 'busy', 'left' => BusinessAssistant::left($user, $business_id)];
    }
}
