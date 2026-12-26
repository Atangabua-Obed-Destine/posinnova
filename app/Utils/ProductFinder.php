<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Find a product" in the activity bubble (layouts/partials/product_finder, public/js/product-finder.js).
 * Finds products by their name (every word, in any order, the variation's name too), barcode / SKU, brand,
 * category, the generic name or other details kept in the custom fields, or a selling price. For each: its price,
 * the stock at each branch this person works at (low / out of stock), the nearest expiry of what is left, and the
 * cost for those allowed to see it. Exact barcode / SKU first, then names that start with the words, then the rest.
 */
class ProductFinder
{
    public static function available($user, $business_id)
    {
        try {
            return $user && $business_id && $user->can('product.view');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Search. $q: words, a barcode / SKU or a price ('' = the latest added). Returns up to $limit products.
     */
    public static function search($user, $business_id, $permitted, $q, $limit = 15)
    {
        if (! self::available($user, $business_id)) {
            return [];
        }
        $q = trim(mb_substr((string) $q, 0, 80));
        $ql = mb_strtolower($q);
        $words = array_values(array_filter(preg_split('/\s+/u', $ql), fn ($w) => mb_strlen($w) >= 2 || ctype_digit($w)));
        if (! $words && $ql !== '') {
            $words = [$ql]; // one letter typed: still something to show (names starting with it first)
        }
        $amount = $q !== '' ? DocumentFinder::amountOf($q) : null;
        $like = fn ($w) => '%' . addcslashes($w, '%_\\') . '%';

        $p = DB::table('products as p')
            ->leftJoin('brands as b', 'b.id', '=', 'p.brand_id')
            ->leftJoin('categories as c', 'c.id', '=', 'p.category_id')
            ->leftJoin('categories as sc', 'sc.id', '=', 'p.sub_category_id')
            ->where('p.business_id', $business_id)->where('p.type', '!=', 'modifier');
        if ($q !== '') {
            $hay = "LOWER(CONCAT_WS(' ', p.name, p.sku, b.name, c.name, sc.name, p.product_custom_field1, p.product_custom_field2, p.product_custom_field3, p.product_custom_field4,"
                . " (SELECT GROUP_CONCAT(CONCAT_WS(' ', v.name, v.sub_sku) SEPARATOR ' ') FROM variations v WHERE v.product_id = p.id AND v.deleted_at IS NULL)))";
            $p->where(function ($w) use ($q, $words, $amount, $hay, $like) {
                // a barcode / SKU, exactly
                $w->where('p.sku', $q)->orWhereExists(function ($v) use ($q) {
                    $v->select(DB::raw(1))->from('variations as v')->whereColumn('v.product_id', 'p.id')->whereNull('v.deleted_at')->where('v.sub_sku', $q);
                });
                // every word somewhere in the name, codes, brand, category or custom fields
                if ($words) {
                    $w->orWhere(function ($a) use ($words, $hay, $like) {
                        foreach (array_slice($words, 0, 5) as $word) {
                            $a->whereRaw($hay . ' LIKE ?', [$like($word)]);
                        }
                    });
                }
                // a selling price
                if ($amount !== null) {
                    $w->orWhereExists(function ($v) use ($amount) {
                        $v->select(DB::raw(1))->from('variations as v')->whereColumn('v.product_id', 'p.id')->whereNull('v.deleted_at')
                            ->whereBetween('v.sell_price_inc_tax', [$amount - 0.005, $amount + 0.005]);
                    });
                }
            });
            $first = $words ? $like($words[0]) : '%';
            // the same code first, then (a price typed) those sold at that price, then names starting with the word
            $at = $amount !== null ? ' WHEN EXISTS (SELECT 1 FROM variations v WHERE v.product_id = p.id AND v.deleted_at IS NULL AND v.sell_price_inc_tax BETWEEN ? AND ?) THEN 1' : '';
            $bind = $amount !== null ? [$q, $q, $amount - 0.005, $amount + 0.005, ltrim($first, '%'), $first] : [$q, $q, ltrim($first, '%'), $first];
            $p->orderByRaw('CASE WHEN p.sku = ? THEN 0 WHEN EXISTS (SELECT 1 FROM variations v WHERE v.product_id = p.id AND v.deleted_at IS NULL AND v.sub_sku = ?) THEN 0'
                . $at . ' WHEN LOWER(p.name) LIKE ? THEN 2 WHEN LOWER(p.name) LIKE ? THEN 3 ELSE 4 END', $bind)
                ->orderBy('p.is_inactive')->orderBy('p.name');
        } else {
            $p->where('p.is_inactive', 0)->orderByDesc('p.id');
        }
        $rows = $p->limit($limit)->get(['p.id', 'p.name', 'p.sku', 'p.type', 'p.enable_stock', 'p.is_inactive', 'p.not_for_selling', 'p.alert_quantity', 'p.image',
            'p.unit_id', 'b.name as brand', 'c.name as category', 'sc.name as sub_category']);
        if ($rows->isEmpty()) {
            return [];
        }
        $ids = $rows->pluck('id')->all();

        // prices (and costs) per product, over its variations
        $vars = DB::table('variations')->whereIn('product_id', $ids)->whereNull('deleted_at')
            ->get(['id', 'product_id', 'name', 'sub_sku', 'sell_price_inc_tax', 'dpp_inc_tax'])->groupBy('product_id');
        // stock at the branches this person works at
        $locs = DB::table('business_locations')->where('business_id', $business_id)->where('is_active', 1);
        if (! empty($permitted) && $permitted !== 'all') {
            $locs->whereIn('id', (array) $permitted);
        }
        $locs = $locs->orderBy('id')->pluck('name', 'id');
        $stock = DB::table('variation_location_details')->whereIn('product_id', $ids)->whereIn('location_id', $locs->keys()->all())
            ->groupBy('product_id', 'location_id')->selectRaw('product_id, location_id, SUM(qty_available) as q')->get()->groupBy('product_id');
        $units = DB::table('units')->whereIn('id', $rows->pluck('unit_id')->unique()->all())->pluck('short_name', 'id');
        // the nearest expiry of what is left (any branch this person works at)
        $exp = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->whereIn('pl.product_id', $ids)->where('t.business_id', $business_id)->whereIn(DB::raw(StockBook::BOUGHT_AT), $locs->keys()->all())->where('t.status', 'received')
            ->whereIn('t.type', ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'])->whereNotNull('pl.exp_date')
            ->whereRaw('(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned) > 0')
            ->groupBy('pl.product_id')->selectRaw('pl.product_id, MIN(pl.exp_date) as e')->pluck('e', 'product_id');
        $show_cost = $user->can('view_purchase_price');
        $can_stock = StockCheckAssistant::available($user, $business_id);
        $can_price = PriceAssistant::available($user, $business_id);
        $can_rename = $user->can('product.update');
        $media = \App\Product::with('media')->whereIn('id', $ids)->get()->keyBy('id');
        $pg = 0;
        try {
            $pg = \App\SellingPriceGroup::countSellingPriceGroups($business_id);
        } catch (\Throwable $e) {
            $pg = 0;
        }
        $today = Carbon::today();
        // the owner's other shops, each with its own install: what they hold (Trade\SisterStock)
        $sis = [];
        try {
            $sis = \App\EdutrustPay\Trade\SisterStock::of((int) $business_id, $vars->flatten(1)->pluck('id')->all());
        } catch (\Throwable $e) {
            $sis = [];
        }
        $out = [];
        foreach ($rows as $r) {
            $vs = $vars[$r->id] ?? collect();
            $prices = $vs->pluck('sell_price_inc_tax')->map(fn ($x) => (float) $x)->filter(fn ($x) => $x > 0);
            $costs = $vs->pluck('dpp_inc_tax')->map(fn ($x) => (float) $x)->filter(fn ($x) => $x > 0);
            $by = [];
            $total = null;
            if ($r->enable_stock) {
                $total = 0.0;
                foreach (($stock[$r->id] ?? collect()) as $s) {
                    $total += (float) $s->q;
                    $by[(int) $s->location_id] = (float) $s->q;
                }
            }
            $shops = [];
            foreach ($vs as $v) {
                foreach ($sis[$v->id] ?? [] as $x) {
                    $shops[$x['name']] = ($shops[$x['name']] ?? 0) + $x['qty'];
                }
            }
            $e = $exp[$r->id] ?? null;
            $code = $vs->count() === 1 ? ($vs->first()->sub_sku ?: $r->sku) : $r->sku;
            $row = [
                'price_hit' => $amount !== null && $prices->contains(fn ($x) => abs($x - $amount) < 0.005),
                'id' => (int) $r->id, 'name' => $r->name, 'sku' => $code, 'type' => $r->type,
                'variations' => $r->type === 'variable' ? $vs->count() : null,
                'category' => trim(implode(' › ', array_filter([$r->category, $r->sub_category]))) ?: null, 'brand' => $r->brand,
                'unit' => $units[$r->unit_id] ?? null,
                'price' => $prices->isEmpty() ? null : round($prices->min(), 2), 'price_max' => $prices->isEmpty() ? null : round($prices->max(), 2),
                'cost' => $show_cost && $costs->isNotEmpty() ? round($costs->min(), 2) : null,
                'stock' => $total === null ? null : round($total, 2),
                'by_location' => $r->enable_stock && count($locs) > 1 ? $locs->map(fn ($n, $id) => ['name' => $n, 'qty' => round($by[$id] ?? 0, 2)])->values()->all() : null,
                'other_shops' => $shops ? collect($shops)->map(fn ($n, $k) => ['name' => $k, 'qty' => round($n, 2)])->values()->all() : null,
                'state' => ! $r->enable_stock ? 'no_stock' : ($total <= 0 ? 'out' : ((float) $r->alert_quantity > 0 && $total <= (float) $r->alert_quantity ? 'low' : 'ok')),
                'expires' => $e ? Carbon::parse($e)->format('Y-m-d') : null,
                'expiry' => $e ? (Carbon::parse($e)->lt($today) ? 'expired' : (Carbon::parse($e)->lte($today->copy()->addDays(90)) ? 'soon' : 'ok')) : null,
                'inactive' => (bool) $r->is_inactive, 'not_for_selling' => (bool) $r->not_for_selling,
                'image' => $r->image ? asset('/uploads/img/' . rawurlencode($r->image)) : null,
                'open' => url('products/view/' . $r->id),
                'actions' => self::actions($media[$r->id] ?? null, $r, $pg),
                'check_stock' => $can_stock && $r->enable_stock && ! $r->is_inactive,
                'change_price' => $can_price && ! $r->is_inactive,
                'rename' => $can_rename,
            ];
            $out[] = $row;
        }

        return $out;
    }

    /**
     * "Change the name", from the finder. The name is tidied (spaces), must not be empty or longer than the column;
     * another product of the business with the very same name is a warning: saved only when $anyway. Saved through
     * the model, so the product's history (ProductChangeObserver) records "name: before -> after".
     * Returns ['ok' => true, 'name' => ..] | ['ok' => false, 'error' => ..] | ['ok' => false, 'same' => [names]].
     */
    public static function rename($user, $business_id, $id, $name, $anyway = false)
    {
        if (! $user || ! $user->can('product.update')) {
            return ['ok' => false, 'error' => __('pfprod.no_right')];
        }
        $product = \App\Product::where('business_id', $business_id)->where('id', (int) $id)->first();
        if (! $product) {
            return ['ok' => false, 'error' => __('pfprod.not_found')];
        }
        $name = trim(preg_replace('/\s+/u', ' ', (string) $name));
        if ($name === '') {
            return ['ok' => false, 'error' => __('pfprod.name_empty')];
        }
        if (mb_strlen($name) > 191) {
            return ['ok' => false, 'error' => __('pfprod.name_long')];
        }
        if ($name === $product->name) {
            return ['ok' => true, 'name' => $name, 'unchanged' => true];
        }
        if (! $anyway) {
            $same = DB::table('products')->where('business_id', $business_id)->where('id', '!=', $product->id)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->limit(3)->get(['name', 'sku'])
                ->map(fn ($x) => $x->name . ($x->sku ? ' (' . $x->sku . ')' : ''))->all();
            if ($same) {
                return ['ok' => false, 'same' => $same];
            }
        }
        DB::transaction(function () use ($product, $name) {
            $product->name = $name;
            $product->save();
        });
        try {
            event(new \App\Events\ProductsCreatedOrModified($product, 'updated'));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Find a product: rename event failed', ['id' => $product->id, 'error' => $e->getMessage()]);
        }

        return ['ok' => true, 'name' => $name];
    }

    /**
     * The Products list's own "Actions" menu (App\Utils\ListActions::product), for the finder: "View" opens in the
     * window the finder uses; delete and reactivate go through the finder (the list's handlers belong to its table).
     */
    protected static function actions($model, $r, $pg)
    {
        try {
            $row = (object) ['id' => $r->id, 'is_inactive' => $r->is_inactive, 'enable_stock' => $r->enable_stock, 'media' => $model ? $model->media : collect()];
            $html = ListActions::product($row, $pg);
            $html = preg_replace('#<a href="([^"]+)" class="view-product">#', '<a href="#" data-href="$1" class="btn-modal" data-container=".view_modal">', $html);
            $html = str_replace(['class="delete-product"', 'class="activate-product"'], ['class="pi-fp-delete"', 'class="pi-fp-activate"'], $html);

            return $html;
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Find a product: actions failed', ['id' => $r->id, 'error' => $e->getMessage()]);

            return '';
        }
    }
}
