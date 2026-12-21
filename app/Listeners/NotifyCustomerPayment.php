<?php

namespace App\Listeners;

use App\Events\TransactionPaymentAdded;
use App\Utils\CustomerWhatsApp;

/**
 * PosInnova: a payment received → the customer is told on WhatsApp (App\Utils\CustomerWhatsApp
 * decides after the request's records are saved).
 */
class NotifyCustomerPayment
{
    public function handle(TransactionPaymentAdded $event)
    {
        if ($event->transactionPayment) {
            CustomerWhatsApp::paymentAdded($event->transactionPayment);
        }
    }
}
