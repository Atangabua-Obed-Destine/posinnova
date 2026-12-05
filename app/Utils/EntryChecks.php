<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Unit;
use App\Variation;

/**
 * PosInnova (safety checks): the refusals shared by the screens that take stock OUT of a location
 * (stock adjustment, return to a supplier without a purchase, stock transfer). Each returns why the
 * entry cannot be recorded, as a message for the user, or null when it may be.
 */
class EntryChecks
{
    /**
     * The ids of a list sent by a form (purchase orders linked to a purchase, requisitions linked to an order...)
     * that are transactions of this business and of this type. The rest is dropped: such lists reached code that
     * saves the linked rows (their status) with no business check.
     */
    public static function ownTransactionIds($ids, $business_id, string $type): array
    {
        $ids = array_values(array_filter(array_map('intval', (array) $ids)));
        if (empty($ids)) {
            return [];
        }

        return \App\Transaction::where('business_id', $business_id)->where('type', $type)->whereIn('id', $ids)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
    }

    /**
     * Lines that take stock out of $location_id:
     *  - the location and the products belong to the business;
     *  - each quantity is above 0 (a "-5" line ADDED stock) and its unit price, if any, is not below 0;
     *  - no more than the location holds, for a product whose stock is managed (with selling below zero
     *    allowed, the stock silently went negative).
     * Quantities may be typed in a sub-unit ($line['sub_unit_id']).
     * $already_out (variation id => quantity) is what the record being edited took out already: the edit puts it
     * back before taking the new quantities, so it counts as available.
     */
    public static function stockOutRefusal($lines, $business_id, $location_id, ProductUtil $util, string $price_key = 'unit_price', bool $check_stock = true, array $already_out = []): ?string
    {
        if (empty($lines) || ! is_array($lines)) {
            return null;
        }
        if (empty($location_id) || ! BusinessLocation::where('business_id', $business_id)->where('id', $location_id)->exists()) {
            return __('lang_v1.purchase_location_invalid');
        }
        $wanted = [];
        foreach ($lines as $line) {
            if (! is_array($line) || empty($line['variation_id'])) {
                return __('lang_v1.purchase_line_invalid');
            }
            $multiplier = 1;
            if (! empty($line['sub_unit_id'])) {
                $unit = Unit::where('business_id', $business_id)->find($line['sub_unit_id']);
                $multiplier = ! empty($unit->base_unit_multiplier) ? (float) $unit->base_unit_multiplier : 1;
            } elseif (! empty($line['base_unit_multiplier']) && is_numeric($line['base_unit_multiplier']) && $line['base_unit_multiplier'] > 0) {
                $multiplier = (float) $line['base_unit_multiplier']; // the stock transfer screen sends it as it is
            }
            $qty = (float) $util->num_uf($line['quantity'] ?? 0) * $multiplier;
            if (! ($qty > 0)) {
                return __('lang_v1.adjustment_quantity_invalid');
            }
            if (isset($line[$price_key]) && $line[$price_key] !== '' && (float) $util->num_uf($line[$price_key]) < 0) {
                return __('lang_v1.purchase_price_negative');
            }
            $vid = (int) $line['variation_id'];
            $wanted[$vid] = ($wanted[$vid] ?? 0) + $qty;
        }

        return self::stockShortfall($wanted, $business_id, $location_id, $util, $check_stock, $already_out);
    }

    /**
     * Base-unit quantities wanted out of $location_id (variation id => quantity), already parsed: the products
     * belong to the business and, when $check_stock, a managed product's quantity is no more than the location
     * holds (plus $already_out, what the record being edited took out already).
     */
    public static function stockShortfall(array $wanted, $business_id, $location_id, ProductUtil $util, bool $check_stock = true, array $already_out = []): ?string
    {
        if (empty($wanted)) {
            return null;
        }
        $rows = Variation::join('products as p', 'p.id', '=', 'variations.product_id')
            ->leftJoin('variation_location_details as vld', function ($j) use ($location_id) {
                $j->on('vld.variation_id', '=', 'variations.id')->where('vld.location_id', $location_id);
            })
            ->where('p.business_id', $business_id)
            ->whereIn('variations.id', array_keys($wanted))
            ->get(['variations.id', 'p.name', 'p.enable_stock', 'vld.qty_available']);
        if ($rows->count() !== count($wanted)) {
            return __('lang_v1.sale_product_invalid');
        }
        foreach ($rows as $row) {
            $held = (float) $row->qty_available + (float) ($already_out[$row->id] ?? 0);
            if ($check_stock && $row->enable_stock && $wanted[$row->id] > $held + 0.0001) {
                return __('lang_v1.adjustment_more_than_stock', [
                    'product' => $row->name,
                    'qty' => $util->num_f($held, false, null, true),
                ]);
            }
        }

        return null;
    }
}
