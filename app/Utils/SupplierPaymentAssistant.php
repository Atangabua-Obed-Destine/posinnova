<?php

namespace App\Utils;

/**
 * PosInnova: "Pay a supplier" in the activity bubble: what the business owes a supplier (purchases on credit or
 * part paid, their opening balance). The same flow as "Receive a payment" (CustomerPaymentAssistant) from the
 * other side: the suppliers owed the most first, everything / part of it (oldest purchases first) / the
 * purchases chosen, how it was paid, check, save. The save is the supplier's own "Pay" per purchase
 * (TransactionUtil::payContactByInvoices with due_payment_type purchase), so purchases, the supplier's balance
 * and the books are as there. Not put into the cash register: the register only counts sales, expenses and
 * refunds (as the supplier's Pay screen, which does not either).
 * For anyone allowed to pay for purchases.
 */
class SupplierPaymentAssistant extends CustomerPaymentAssistant
{
    public const LANG = 'ppay';

    public const PAY_PERM = 'purchase.payments';

    public const VIEW_PERM = 'supplier.view';

    public const TYPES = ['supplier', 'both'];

    public const DOC = 'purchase';

    public const TO_REGISTER = false;
}
