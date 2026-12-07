<?php

namespace App\Utils;

use App\Http\Controllers\InventoryCountController;

/**
 * PosInnova: the stock count's own way of saving a difference, for "Check stock" (StockCheckAssistant): a shortage
 * is one stock adjustment (recount_shortage, the batch decremented when one is given, mapPurchaseSell), extra stock
 * one opening-stock line at the last cost (with the batch's lot and expiry). The methods are the inventory count's
 * (InventoryCountController::createShortageTransaction / createSurplusTransaction / lookupUnitCost), opened here so
 * a quick correction and an approved count save exactly alike.
 */
class StockCheckSaver extends InventoryCountController
{
    public function shortage($business_id, $user_id, $location_id, array $lines, $notes, array $business)
    {
        return $this->createShortageTransaction($business_id, $user_id, $location_id, $lines, $notes, $business, 'routine');
    }

    public function surplus($business_id, $user_id, $location_id, array $lines, $notes)
    {
        return $this->createSurplusTransaction($business_id, $user_id, $location_id, $lines, $notes, '');
    }

    public function unitCost($variation_id, $location_id)
    {
        return $this->lookupUnitCost($variation_id, $location_id);
    }
}
