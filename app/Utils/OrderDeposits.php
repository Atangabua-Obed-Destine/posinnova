<?php

namespace App\Utils;

use App\CashRegisterTransaction;
use App\Contact;
use App\Events\TransactionPaymentAdded;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: deposits on sales orders (furniture, appliances, anything ordered now and delivered later).
 *
 * The money is a customer advance like any other (in the cash register and the books the day it is received), but the
 * payment carries the order it was given for (transaction_payments.sales_order_id):
 *   received: is_advance, no invoice                -> the customer's advance balance goes up
 *   used:     method "advance" on the order's invoice -> it goes down (apply(), when the invoice is saved)
 *   refund:   payment_type debit, no invoice        -> it goes down, out of the cash register
 * What an order holds is always worked out from these lines, so deleting an invoice or a payment puts it right by itself.
 */
class OrderDeposits
{
    protected $tu;

    public function __construct()
    {
        $this->tu = new TransactionUtil();
    }

    // ---------------------------------------------------------------- the figures

    const SUMS = "sales_order_id,
        SUM(IF(transaction_id IS NULL AND is_advance = 1, amount, 0)) as received,
        SUM(IF(transaction_id IS NOT NULL AND method = 'advance', IF(is_return = 1, -1, 1) * amount, 0)) as used,
        SUM(IF(transaction_id IS NULL AND is_advance = 0 AND payment_type = 'debit', amount, 0)) as refunded";

    /** [order id => ['received', 'used', 'refunded', 'held', 'given']] ("given" = received less given back). */
    public static function sums(array $order_ids): array
    {
        $out = [];
        foreach ($order_ids as $id) {
            $out[(int) $id] = ['received' => 0.0, 'used' => 0.0, 'refunded' => 0.0, 'held' => 0.0, 'given' => 0.0];
        }
        if (! $out) {
            return [];
        }
        foreach (TransactionPayment::whereIn('sales_order_id', array_keys($out))->selectRaw(self::SUMS)->groupBy('sales_order_id')->get() as $r) {
            $out[(int) $r->sales_order_id] = [
                'received' => round((float) $r->received, 4), 'used' => round((float) $r->used, 4), 'refunded' => round((float) $r->refunded, 4),
                'held' => max(0.0, round((float) $r->received - (float) $r->used - (float) $r->refunded, 4)),
                'given' => max(0.0, round((float) $r->received - (float) $r->refunded, 4)),
            ];
        }

        return $out;
    }

    public static function sum($order_id): array
    {
        return self::sums([$order_id])[(int) $order_id];
    }

    /** What the customer's orders hold together: that part of their advance is not free for other purchases. */
    public static function heldByContact($contact_id): float
    {
        if (! $contact_id) {
            return 0.0;
        }
        $halls = HallMoney::heldByContact($contact_id); // PosInnova halls: the advance and the refundable deposit of a hire
        $rows = TransactionPayment::where('payment_for', $contact_id)->whereNotNull('sales_order_id')->selectRaw(self::SUMS)->groupBy('sales_order_id')->get();

        return round($halls + $rows->sum(fn ($r) => max(0, (float) $r->received - (float) $r->used - (float) $r->refunded)), 4);
    }

    /** What is left to pay on the order itself. */
    public static function left(Transaction $order, ?array $s = null): float
    {
        $s = $s ?: self::sum($order->id);

        return max(0.0, round((float) $order->final_total - $s['given'], 4));
    }

    /** Every movement, oldest first, for the window: [kind, date, amount, method, ref, by, note, invoice]. */
    public function lines(Transaction $order): array
    {
        $types = $this->tu->payment_types(null, true, $order->business_id);
        $out = [];
        foreach (TransactionPayment::where('sales_order_id', $order->id)->with(['created_user', 'transaction:id,invoice_no'])->orderBy('id')->get() as $p) {
            $kind = $p->transaction_id ? 'used' : ($p->is_advance ? 'deposit' : 'refund');
            $out[] = [
                'id' => $p->id, 'kind' => $kind, 'date' => $p->paid_on, 'amount' => (float) $p->amount, 'ref' => $p->payment_ref_no,
                'method' => $kind === 'used' ? '' : ($types[$p->method] ?? $p->method), 'note' => $p->note,
                'invoice' => optional($p->transaction)->invoice_no, 'by' => optional($p->created_user)->user_full_name,
            ];
        }

        return $out;
    }

    // ---------------------------------------------------------------- the money

    /** Money received for the order. */
    public function take(Transaction $order, $amount, $method, $note, $user_id, array $extra = []): TransactionPayment
    {
        $amount = round((float) $amount, 4);
        if ($amount <= 0) {
            throw new OrderDepositException(__('shopkit.e_amount'));
        }
        $this->checkMethod($order, $method);

        return DB::transaction(function () use ($order, $amount, $method, $note, $user_id, $extra) {
            $order = $this->lock($order);
            if ($order->status === 'completed') {
                throw new OrderDepositException(__('shopkit.e_done'));
            }
            $contact = Contact::lockForUpdate()->findOrFail($order->contact_id);
            if ($contact->is_default) {
                throw new OrderDepositException(__('shopkit.e_walkin'));
            }
            $left = self::left($order);
            if ($amount > $left + 0.004) {
                throw new OrderDepositException(__('shopkit.e_more', ['left' => $this->tu->num_f($left, true)]));
            }
            $inputs = array_merge(array_intersect_key($extra, array_flip(['card_number', 'card_transaction_number', 'cheque_number', 'bank_account_number', 'transaction_no', 'account_id'])), [
                'amount' => $amount, 'method' => $method, 'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id,
                'payment_for' => $contact->id, 'business_id' => $order->business_id, 'is_advance' => 1, 'payment_type' => 'credit',
                'sales_order_id' => $order->id, 'payment_ref_no' => $this->ref($order),
                'note' => mb_substr(__('shopkit.dep_note_line', ['no' => $order->invoice_no]).($note ? ' · '.$note : ''), 0, 180),
            ]);
            $p = TransactionPayment::create($inputs);
            event(new TransactionPaymentAdded($p, array_merge($inputs, ['transaction_type' => 'sell'])));
            $this->tu->updateContactBalance($contact, $amount, 'add');
            ClinicCashier::postToRegister($user_id, null, $method, $amount);
            $this->tu->activityLog($order, 'payment_edited', $order->replicate(), ['update_note' => $p->note.' · '.$this->tu->num_f($amount, true)]);

            return $p;
        });
    }

    /** Gives held money back: out of the open register, off the customer's advance. */
    public function refund(Transaction $order, $amount, $method, $note, $user_id): TransactionPayment
    {
        $amount = round((float) $amount, 4);
        if ($amount <= 0) {
            throw new OrderDepositException(__('shopkit.e_amount'));
        }
        $this->checkMethod($order, $method);

        return DB::transaction(function () use ($order, $amount, $method, $note, $user_id) {
            $order = $this->lock($order);
            $contact = Contact::lockForUpdate()->findOrFail($order->contact_id);
            $max = min(self::sum($order->id)['held'], round((float) $contact->balance, 4));
            if ($amount > $max + 0.004) {
                throw new OrderDepositException(__('shopkit.e_back_more', ['max' => $this->tu->num_f(max(0, $max), true)]));
            }
            $p = TransactionPayment::create([
                'business_id' => $order->business_id, 'payment_for' => $contact->id, 'amount' => $amount, 'method' => $method,
                'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id, 'is_advance' => 0, 'payment_type' => 'debit',
                'sales_order_id' => $order->id, 'payment_ref_no' => $this->ref($order),
                'note' => mb_substr(__('shopkit.dep_note_back', ['no' => $order->invoice_no]).($note ? ' · '.$note : ''), 0, 180),
            ]);
            $this->tu->updateContactBalance($contact, $amount, 'deduct');
            if ($register = ClinicCashier::openRegister($user_id)) {
                CashRegisterTransaction::create(['cash_register_id' => $register->id, 'amount' => $amount, 'pay_method' => $method,
                    'type' => 'debit', 'transaction_type' => 'refund', 'transaction_id' => null]);
            }
            $this->tu->activityLog($order, 'payment_edited', $order->replicate(), ['update_note' => $p->note.' · '.$this->tu->num_f($amount, true)]);

            return $p;
        });
    }

    /** The deposit stops belonging to the order: it stays on the customer's account as an ordinary advance. */
    public function keep(Transaction $order, $user_id): float
    {
        return DB::transaction(function () use ($order) {
            $order = $this->lock($order);
            $held = self::sum($order->id)['held'];
            if ($held > 0.004) {
                TransactionPayment::where('sales_order_id', $order->id)->update(['sales_order_id' => null]);
                $this->tu->activityLog($order, 'payment_edited', $order->replicate(), ['update_note' => __('shopkit.dep_keep').' · '.$this->tu->num_f($held, true)]);
            }

            return $held;
        });
    }

    /**
     * The invoice made from one or more orders takes what they hold, up to what it still owes. Called when the
     * invoice is saved, inside its database transaction. Returns what was used.
     */
    public function apply(Transaction $sale, $user_id): float
    {
        if ($sale->type !== 'sell' || $sale->status !== 'final') {
            return 0.0;
        }
        $ids = array_values(array_filter(array_map('intval', (array) $sale->sales_order_ids)));
        $used = 0.0;
        $this->release($sale, $ids);
        foreach (Transaction::where('business_id', $sale->business_id)->where('type', 'sales_order')->where('contact_id', $sale->contact_id)
            ->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get() as $order) {
            // "Advance" chosen by hand on this order's own invoice is its deposit being used
            if (self::sum($order->id)['held'] > 0.004) {
                TransactionPayment::where('transaction_id', $sale->id)->where('method', 'advance')->where('is_return', 0)->whereNull('sales_order_id')
                    ->limit(1)->update(['sales_order_id' => $order->id]);
            }
            $due = round((float) $sale->final_total - (float) $this->tu->getTotalPaid($sale->id), 4);
            $balance = (float) Contact::where('id', $sale->contact_id)->lockForUpdate()->value('balance');
            $take = round(min(self::sum($order->id)['held'], $due, $balance), 4);
            if ($take <= 0.004) {
                continue;
            }
            $p = TransactionPayment::create([
                'transaction_id' => $sale->id, 'business_id' => $sale->business_id, 'amount' => $take, 'method' => 'advance',
                'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id, 'payment_for' => $sale->contact_id, 'sales_order_id' => $order->id,
                'note' => mb_substr(__('shopkit.dep_note_line', ['no' => $order->invoice_no]), 0, 180), 'payment_ref_no' => $this->ref($sale),
            ]);
            event(new TransactionPaymentAdded($p, ['transaction_type' => 'sell', 'amount' => $take]));
            $used = round($used + $take, 4);
        }

        return $used;
    }

    /**
     * The rest paid on the invoice of an order goes in the same cash register as its deposit. ("Add sale" leaves
     * registers alone: the seller's count would have had the deposit but not the balance they took.) Only what
     * changed is written, so saving the invoice again adds nothing; an older invoice is left as it was.
     */
    public static function toRegister(Transaction $sale, $user_id, bool $new)
    {
        $rows = CashRegisterTransaction::where('transaction_id', $sale->id)->get();
        $register = ClinicCashier::openRegister($user_id);
        if (! $register || $sale->status !== 'final' || ($new ? empty($sale->sales_order_ids) : $rows->isEmpty())) {
            return;
        }
        $diff = [];
        foreach (TransactionPayment::where('transaction_id', $sale->id)->where('method', '!=', 'advance')->get() as $p) {
            $diff[$p->method] = ($diff[$p->method] ?? 0) + ($p->is_return ? -1 : 1) * (float) $p->amount;
        }
        foreach ($rows as $r) {
            $diff[$r->pay_method] = ($diff[$r->pay_method] ?? 0) - ($r->type === 'credit' ? 1 : -1) * (float) $r->amount;
        }
        foreach ($diff as $method => $v) {
            if (abs($v) > 0.004) {
                CashRegisterTransaction::create(['cash_register_id' => $register->id, 'amount' => abs($v), 'pay_method' => $method,
                    'type' => $v > 0 ? 'credit' : 'debit', 'transaction_type' => $v > 0 ? 'sell' : 'refund', 'transaction_id' => $sale->id]);
            }
        }
    }

    /** An invoice moved to another customer, or no longer made from the order, gives the order its deposit back. */
    protected function release(Transaction $sale, array $ids)
    {
        foreach (TransactionPayment::where('transaction_id', $sale->id)->whereNotNull('sales_order_id')->get() as $p) {
            $order = Transaction::find($p->sales_order_id);
            if (in_array((int) $p->sales_order_id, $ids, true) && $order && (int) $order->contact_id === (int) $sale->contact_id) {
                continue;
            }
            if ($order) {
                $p->payment_for = $order->contact_id; // editing the invoice had already put the new customer on it
            }
            $p->delete();
            event(new \App\Events\TransactionPaymentDeleted($p));
        }
    }

    /** The advance a customer may spend on this sale: not what other orders of theirs hold. */
    public static function freeAdvance($contact_id, $order_ids = []): float
    {
        $balance = (float) Contact::where('id', $contact_id)->value('balance');
        $held = self::heldByContact($contact_id);
        if ($held <= 0.004) {
            return $balance;
        }
        $own = array_sum(array_column(self::sums(array_map('intval', array_filter((array) $order_ids))), 'held'));

        return round(max(0, $balance - max(0, $held - $own)), 4);
    }

    /** The message when "Advance" asks for more than that. */
    public static function advanceRefusal($contact_id, $free): string
    {
        $balance = (float) Contact::where('id', $contact_id)->value('balance');

        return $balance - $free > 0.004
            ? __('shopkit.e_reserved', ['held' => (new Util())->num_f($balance - $free, true), 'free' => (new Util())->num_f($free, true)])
            : __('lang_v1.required_advance_balance_not_available');
    }

    // ---------------------------------------------------------------- what may not happen while money is held

    /** Why this order cannot be deleted, or null. */
    public static function deleteBlocker(Transaction $order): ?string
    {
        if ($why = HallMoney::deleteBlocker($order)) { // PosInnova halls: the bill of a hire is taken back on its own page
            return $why;
        }
        $held = $order->type === 'sales_order' ? self::sum($order->id)['held'] : 0;

        return $held > 0.004 ? __('shopkit.e_delete', ['amount' => (new Util())->num_f($held, true)]) : null;
    }

    /** Why this order cannot go to another customer, or null. */
    public static function customerBlocker(Transaction $order, $new_contact_id): ?string
    {
        if ($order->type !== 'sales_order' || (int) $order->contact_id === (int) $new_contact_id) {
            return null;
        }
        $held = self::sum($order->id)['held'];

        return $held > 0.004 ? __('shopkit.e_customer', ['amount' => (new Util())->num_f($held, true), 'name' => optional($order->contact)->name]) : null;
    }

    /** Why this payment line cannot be deleted (or changed) from the payment lists, or null. */
    public static function paymentBlocker(TransactionPayment $p, bool $editing = false): ?string
    {
        if ($why = HallMoney::paymentBlocker($p)) {
            return $why;
        }
        if (empty($p->sales_order_id) || ! empty($p->transaction_id)) {
            return null; // an invoice's own line: taking it off puts the money back on the order
        }
        if ($editing || ! $p->is_advance) {
            return __('shopkit.e_payment_edit');
        }

        return self::sum($p->sales_order_id)['held'] + 0.004 < (float) $p->amount ? __('shopkit.e_payment_used') : null;
    }

    // ---------------------------------------------------------------- helpers

    protected function lock(Transaction $order): Transaction
    {
        return Transaction::where('business_id', $order->business_id)->where('type', 'sales_order')->lockForUpdate()->findOrFail($order->id);
    }

    protected function checkMethod(Transaction $order, $method)
    {
        if ($method === 'advance' || ! array_key_exists((string) $method, $this->tu->payment_types(null, false, $order->business_id))) {
            throw new OrderDepositException(__('shopkit.e_method'));
        }
    }

    protected function ref(Transaction $t): string
    {
        return $this->tu->generateReferenceNumber('sell_payment', $this->tu->setAndGetReferenceCount('sell_payment', $t->business_id), $t->business_id);
    }
}
