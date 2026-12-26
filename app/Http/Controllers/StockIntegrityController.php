<?php

namespace App\Http\Controllers;

use App\Utils\ProductUtil;
use DB;
use Illuminate\Http\Request;

/**
 * PosInnova "Stock Doctor".
 *
 * Detects and repairs stock-ledger drift that blocks POS sales with:
 *   "Mismatch between sold and purchase quantity ..."
 *
 * Background: stock lives in two parallel ledgers —
 *   1. variation_location_details.qty_available  (what the UI/cart shows)
 *   2. purchase_lines remaining                  (what checkout maps against)
 * When (1) > (2) a product looks in-stock but refuses to sell (GHOST stock).
 *
 * scan()  — read-only; lists ghost rows for the current business.
 * heal()  — puts the purchases right for each gap (App\Utils\StockLinks::back) so
 *           the product becomes sellable immediately. It NEVER changes
 *           qty_available, so the numbers cashiers see stay identical.
 *
 * Since December 2026 a sale does the same by itself when it meets such a
 * product (StockLinks::mend), and the screens that made the two ledgers differ
 * are corrected: this button shows what is left of older differences.
 */
class StockIntegrityController extends Controller
{
    protected $productUtil;

    public function __construct(ProductUtil $productUtil)
    {
        $this->productUtil = $productUtil;
    }

    /**
     * Read-only scan for ghost-stock rows in the current business.
     * Returns a small JSON payload used by the POS header badge + modal.
     */
    public function scan(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        $rows = $this->ghostRows($business_id);

        $data = [];
        $total_gap = 0;
        foreach ($rows as $r) {
            $gap = round((float) $r->displayed_stock - (float) $r->real_remaining, 4);
            if ($gap <= 0) {
                continue;
            }
            $total_gap += $gap;
            $data[] = [
                'variation_id' => (int) $r->variation_id,
                'location_id' => (int) $r->location_id,
                'location_name' => $r->location_name,
                'sub_sku' => $r->sub_sku,
                'product' => $r->product_name,
                'display' => (float) $r->displayed_stock,
                'sellable' => (float) $r->real_remaining,
                'gap' => $gap,
            ];
        }

        return response()->json([
            'success' => 1,
            'count' => count($data),
            'total_gap' => $total_gap,
            'rows' => $data,
        ]);
    }

    /**
     * Repair ghost stock by back-filling the gap with opening_stock purchase
     * lines. Optionally limited to a set of variation ids (per-product heal).
     * qty_available is never modified.
     */
    public function heal(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');

        // Optional list of variation ids for a targeted (per-product) heal.
        $only_variations = $request->input('variation_ids', []);
        if (! is_array($only_variations)) {
            $only_variations = array_filter(explode(',', (string) $only_variations));
        }
        $only_variations = array_map('intval', $only_variations);

        $rows = $this->ghostRows($business_id, $only_variations);

        if (empty($rows) || count($rows) === 0) {
            return response()->json([
                'success' => 1,
                'healed_rows' => 0,
                'healed_units' => 0,
                'msg' => __('lang_v1.stock_doctor_nothing_to_heal'),
            ]);
        }

        DB::beginTransaction();
        try {
            $healed_rows = 0;
            $healed_units = 0;

            foreach ($rows as $r) {
                $gap = round((float) $r->displayed_stock - (float) $r->real_remaining, 4);
                if ($gap <= 0) {
                    continue;
                }

                // PosInnova: the same repair as the one a sale makes by itself (App\Utils\StockLinks)
                \App\Utils\StockLinks::back((int) $business_id, (int) $r->location_id, (int) $r->product_id, (int) $r->variation_id, $gap);

                $healed_rows++;
                $healed_units += $gap;
            }

            DB::commit();

            return response()->json([
                'success' => 1,
                'healed_rows' => $healed_rows,
                'healed_units' => $healed_units,
                'msg' => __('lang_v1.stock_doctor_healed', ['rows' => $healed_rows, 'units' => $this->productUtil->num_f($healed_units)]),
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('StockDoctor heal failed. File:'.$e->getFile().' Line:'.$e->getLine().' Message:'.$e->getMessage());

            return response()->json([
                'success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ], 500);
        }
    }

    /**
     * Ghost-stock rows (displayed_stock > real_remaining) for a business.
     * Mirrors StockAudit::baseStockQuery + ghostStockQuery, honouring per-line
     * purchase_lines.location_id overrides.
     *
     * @param  int  $business_id
     * @param  array  $only_variations  optional variation_id filter
     * @return \Illuminate\Support\Collection
     */
    protected function ghostRows($business_id, array $only_variations = [])
    {
        $subSql = '(SELECT pl.variation_id, '.\App\Utils\StockBook::BOUGHT_AT.' AS location_id, '
            .'SUM(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - pl.mfg_quantity_used) AS real_remaining '
            .'FROM purchase_lines pl '
            .'JOIN transactions t ON t.id = pl.transaction_id '
            // PosInnova: only this business's purchases (it summed every business's on each till opening)
            .'WHERE t.business_id = '.(int) $business_id.' '
            .'AND t.type IN ("purchase","opening_stock","purchase_transfer","production_purchase") AND t.status = "received" '
            .'GROUP BY pl.variation_id, '.\App\Utils\StockBook::BOUGHT_AT.')';

        $q = DB::table('variation_location_details as vld')
            ->join('variations as v', 'v.id', '=', 'vld.variation_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->join('business_locations as bl', 'bl.id', '=', 'vld.location_id')
            ->leftJoin(DB::raw($subSql.' as stock_calc'), function ($j) {
                $j->on('stock_calc.variation_id', '=', 'vld.variation_id')
                  ->on('stock_calc.location_id', '=', 'vld.location_id');
            })
            ->where('p.business_id', $business_id)
            ->where('p.enable_stock', 1)
            ->where('vld.qty_available', '>', 0)
            ->whereRaw('IFNULL(stock_calc.real_remaining, 0) + ? <= vld.qty_available', [\App\Utils\StockLinks::TINY])
            ->select(
                'p.business_id',
                'vld.location_id',
                'bl.name as location_name',
                'p.id as product_id',
                'p.name as product_name',
                'v.id as variation_id',
                'v.sub_sku',
                'v.default_purchase_price',
                'vld.qty_available as displayed_stock',
                DB::raw('IFNULL(stock_calc.real_remaining, 0) as real_remaining')
            );

        if (! empty($only_variations)) {
            $q->whereIn('vld.variation_id', $only_variations);
        }

        return $q->orderBy('p.name')->orderBy('v.sub_sku')->get();
    }
}
