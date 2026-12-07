<?php

namespace App\Http\Controllers;

use App\Utils\SupplierPaymentAssistant;

/**
 * PosInnova: "Pay a supplier" in the activity bubble (App\Utils\SupplierPaymentAssistant): the same endpoints as
 * "Receive a payment", for what the business owes its suppliers. Everyone allowed to pay for purchases.
 */
class SupplierPaymentAssistantController extends CustomerPaymentAssistantController
{
    protected $cls = SupplierPaymentAssistant::class;
}
