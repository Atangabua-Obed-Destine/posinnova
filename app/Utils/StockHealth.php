<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Product;
use App\VariationLocationDetails;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Check the stock", one button for a whole business (Reports > Check the stock) and, for the platform's
 * administrators, for every business (/superadmin/stock-check).
 *
 * Each product at each place has three figures: the stock shown, what its movements add up to (App\Utils\StockBook) and
 * what its purchases can still give (App\Utils\StockLinks). need() says what a product needs:
 *  'stock'     history and purchases agree against the stock shown: it is set to them;
 *  'purchases' the stock shown is right, but its purchases have less, so that all of it cannot be sold: they are put right;
 *  'count'     the three differ: only the shelf can tell. Somebody counts, and counted() makes the three agree with it;
 *  'below'     less than nothing in stock: something sold was never entered. The missing purchase, or a count;
 *  'kept'      stock and purchases agree, an old line of the history is wrong: nothing to do.
 *
 * fix() does the first two only, one product at a time, each worked out again at that moment and written in the activity
 * log. Checking reads, and changes nothing.
 */
class StockHealth
{
    /** What fix() puts right by itself. */
    const SURE = ['stock', 'purchases'];

    /** The places of a business to check: the ones this person may see, or all of them (administrators of the platform). [id => name] */
    public static function placesOf(int $business_id, bool $mine = true): array
    {
        return BusinessLocation::forDropdown($business_id, false, false, false, $mine)->toArray();
    }

    /** A quantity as the pages show it: no decimals when it has none. */
    public static function q($n): string
    {
        $n = round((float) $n, 3);
        $dec = session('currency.decimal_separator') ?: '.';
        $s = number_format(abs($n), 3, $dec, session('currency.thousand_separator') ?: ' ');

        return ($n < 0 ? '-' : '').rtrim(rtrim($s, '0'), $dec);
    }

    public static function need(array $r): ?string
    {
        if ($r['say'] === 'fix') {
            // stock shown with no movement at all, ever: goods that were on the shelf and never entered? Never emptied without looking
            return $r['stock'] > 0 && ! $r['sums'] ? 'count' : 'stock';
        }
        if ($r['say'] !== 'same') {
            return $r['say'];
        }
        if ($r['stock'] <= -StockLinks::TINY) {
            return 'below';
        }

        return $r['stock'] - $r['left'] >= StockLinks::TINY ? 'purchases' : null;
    }

    /**
     * Every product of the given places [id => name] that needs something: ['products' => how many were checked,
     * 'rows' => ['stock' => [...], 'purchases' => [...], 'count' => [...], 'below' => [...], 'kept' => [...]]].
     * Each row as StockBook::place() gives it, with location_id and place.
     */
    public static function check(int $business_id, array $places): array
    {
        $rows = array_fill_keys(['stock', 'purchases', 'count', 'below', 'kept'], []);
        $seen = [];
        foreach ($places ? StockBook::places($business_id, array_keys($places), null, true) : [] as $l => $list) {
            foreach ($list as $r) {
                $seen[$r['variation_id']] = true;
                if ($need = self::need($r)) {
                    $rows[$need][] = $r + ['location_id' => (int) $l, 'place' => $places[$l]];
                }
            }
        }

        return ['products' => count($seen), 'rows' => $rows];
    }

    /** Puts one product right at one place, when what it needs is certain: 'done', 'counting' (a stock count is going on with it), 'none' (nothing certain to do) or 'failed'. */
    public static function fix(int $business_id, int $location_id, int $variation_id): string
    {
        if (StockBook::blocked($location_id, $variation_id)) {
            return 'counting';
        }
        StockLinks::begin([['variation_id' => $variation_id]]);
        try {
            $r = StockBook::place($business_id, $location_id, $variation_id, true)[0] ?? null;
            $need = $r ? self::need($r) : null;
            $done = 'none';
            if ($need === 'stock') {
                $done = StockBook::correct($business_id, $variation_id, $location_id) ? 'done' : 'none';
            } elseif ($need === 'purchases') {
                $gap = StockLinks::gap($business_id, $location_id, $variation_id);
                $done = $gap >= StockLinks::TINY && StockLinks::back($business_id, $location_id, $r['product_id'], $variation_id, $gap) > 0 ? 'done' : 'none';
            }
            DB::commit();

            return $done;
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('Check the stock, product '.$variation_id.' at '.$location_id.': '.$e->getFile().':'.$e->getLine().' '.$e->getMessage());

            return 'failed';
        }
    }

    /**
     * Somebody counted $counted of a product on the shelf of a place. The stock shown becomes that, its history gets the
     * line it lacked (goods found, or missing: saved as an approved count saves them), and its purchases follow.
     * $seen: the stock the page showed. When it moved since (a sale, a delivery), nothing is changed: count again.
     * Returns ['ok' => bool, 'msg' => string].
     */
    public static function counted(int $business_id, int $location_id, int $variation_id, float $counted, float $seen, $user): array
    {
        $no = fn ($msg) => ['ok' => false, 'msg' => $msg];
        if ($why = StockBook::blocked($location_id, $variation_id)) {
            return $no($why);
        }
        $f = fn ($n) => self::q($n);
        StockLinks::begin([['variation_id' => $variation_id]]);
        try {
            $r = StockBook::place($business_id, $location_id, $variation_id, true)[0] ?? null;
            if (! $r || ! self::need($r)) { // the others may have become certain since: what somebody counted says more
                DB::rollBack();

                return $no(__('stockbook.h_already'));
            }
            if (abs($r['stock'] - $seen) >= StockLinks::TINY) {
                DB::rollBack();

                return $no(__('stockbook.h_moved', ['was' => $f($seen), 'now' => $f($r['stock'])]));
            }
            $product = Product::with('unit')->find($r['product_id']);
            if ($product->unit && ! $product->unit->allow_decimal && abs($counted - round($counted)) > 0.00001) {
                DB::rollBack();

                return $no(__('pstk.e_whole', ['unit' => $product->unit->actual_name]));
            }

            // from what the history says to what is on the shelf: that difference is what was never written
            $kept = VariationLocationDetails::where('variation_id', $variation_id)->where('location_id', $location_id)->orderBy('id')->lockForUpdate()->get();
            $kept->first()->update(['qty_available' => $r['right']]);
            VariationLocationDetails::whereIn('id', $kept->slice(1)->pluck('id'))->delete();
            $missing = round($r['right'] - $counted, 4);
            $saver = app(StockCheckSaver::class);
            $line = ['product_id' => $r['product_id'], 'variation_id' => $variation_id, 'quantity' => abs($missing), 'unit_cost' => $saver->unitCost($variation_id, $location_id)];
            $note = __('stockbook.h_note', ['who' => trim($user->surname.' '.$user->first_name.' '.$user->last_name)]);
            if ($missing >= StockLinks::TINY) {
                $saver->shortage($business_id, $user->id, $location_id, [$line], $note, ['id' => $business_id, 'accounting_method' => session('business.accounting_method'), 'location_id' => $location_id]);
            } elseif ($missing <= -StockLinks::TINY) {
                $saver->surplus($business_id, $user->id, $location_id, [$line], $note);
            }
            StockLinks::agree($business_id, $location_id, $r['product_id'], $variation_id);
            AuditLog::write($product, 'stock_corrected', __('stockbook.h_log', ['place' => DB::table('business_locations')->where('id', $location_id)->value('name'), 'n' => $f($counted), 'was' => $f($r['stock']), 'history' => $f($r['right'])]),
                ['name' => $product->name, 'sku' => $r['sku'], 'location_id' => $location_id, 'was' => $r['stock'], 'now' => $counted, 'counted' => 1], $business_id);
            DB::commit();

            return ['ok' => true, 'msg' => __('stockbook.h_saved', ['name' => $r['name'], 'n' => trim($f($counted).' '.$r['unit'])])];
        } catch (\Throwable $e) {
            DB::rollBack();
            \Log::emergency('Check the stock, counted '.$variation_id.' at '.$location_id.': '.$e->getFile().':'.$e->getLine().' '.$e->getMessage());

            return $no($e instanceof \App\Exceptions\PurchaseSellMismatch ? $e->getMessage() : __('messages.something_went_wrong'));
        }
    }
}
