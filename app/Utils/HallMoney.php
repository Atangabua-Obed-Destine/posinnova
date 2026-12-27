<?php

namespace App\Utils;

use App\Business;
use App\CashRegisterTransaction;
use App\Contact;
use App\Events\TransactionPaymentAdded;
use App\HallBooking;
use App\HallLine;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova halls: the money of a booking (App\Utils\Halls).
 *
 * Before the event nothing is sold: the advance and the refundable deposit are the customer's money (an ordinary advance,
 * in the cash register and in the books, 4191, the day it is received), each payment carrying the booking it was given for
 * (transaction_payments.hall_booking_id) and which of the two it is (hall_part: advance | caution). When the event is over
 * the bill is an ordinary final sale that takes the advance. What a booking holds is always worked out from the payments.
 */
class HallMoney
{
    const SUMS = "hall_booking_id, hall_part,
        SUM(IF(transaction_id IS NULL AND is_advance = 1, amount, 0)) as received,
        SUM(IF(transaction_id IS NOT NULL AND method = 'advance', IF(is_return = 1, -1, 1) * amount, 0)) as used,
        SUM(IF(transaction_id IS NULL AND is_advance = 0 AND payment_type = 'debit', amount, 0)) as refunded";

    /** Set while a bill is taken back by its own page. */
    private static $undoing = null;

    protected $tu;

    public function __construct()
    {
        $this->tu = new TransactionUtil();
    }

    // ------------------------------------------------------------------ the figures

    /** [booking id => ['advance' => [received, used, refunded, held], 'caution' => […]]] */
    public static function sums(array $ids): array
    {
        $none = ['received' => 0.0, 'used' => 0.0, 'refunded' => 0.0, 'held' => 0.0];
        $out = [];
        foreach ($ids as $id) {
            $out[(int) $id] = ['advance' => $none, 'caution' => $none];
        }
        foreach ($out ? TransactionPayment::whereIn('hall_booking_id', array_keys($out))->selectRaw(self::SUMS)->groupBy('hall_booking_id', 'hall_part')->get() : [] as $r) {
            $out[(int) $r->hall_booking_id][$r->hall_part === 'caution' ? 'caution' : 'advance'] = ['received' => round((float) $r->received, 2), 'used' => round((float) $r->used, 2),
                'refunded' => round((float) $r->refunded, 2), 'held' => max(0.0, round((float) $r->received - (float) $r->used - (float) $r->refunded, 2))];
        }

        return $out;
    }

    /**
     * total: what the event costs; paid: received for it and not given back; left: still to pay; back: money of the customer to give back;
     * confirm: what is missing to confirm the date; caution: asked, held, missing.
     */
    public static function figures(HallBooking $b, ?array $s = null): array
    {
        $s = $s ?: self::sums([$b->id])[$b->id];
        $bills = self::bills($b);
        if ($bills->isEmpty() && $b->status !== 'cancelled') {
            $total = Halls::total($b);
            $paid = round($s['advance']['received'] - $s['advance']['refunded'], 2);
        } else {
            $total = round((float) $bills->sum('final_total'), 2);
            $paid = $bills->isEmpty() ? 0.0 : round((float) TransactionPayment::whereIn('transaction_id', $bills->pluck('id'))->sum(DB::raw('IF(is_return = 1, -1, 1) * amount')), 2);
        }
        $left = max(0.0, round($total - $paid, 2));
        $need = in_array($b->status, ['request', 'quote', 'held'], true) ? round($total * (float) Halls::settings($b->business_id)['advance_pct'] / 100) : 0;
        $back = $b->open() ? max(0.0, round($paid - $total, 2)) : $s['advance']['held'];

        return ['total' => $total, 'paid' => $paid, 'left' => $left, 'back' => $back, 'need' => min($need, $total), 'confirm' => max(0.0, round(min($need, $total) - $paid, 2)),
            'caution' => (float) $b->caution, 'caution_held' => $s['caution']['held'], 'caution_left' => $b->status === 'cancelled' || $b->status === 'done' ? 0.0
                : max(0.0, round((float) $b->caution - $s['caution']['received'] + $s['caution']['refunded'], 2)), 'advance_held' => $s['advance']['held'], 'billed' => $bills->isNotEmpty()];
    }

    /** The bill of the event, then what was added after it. */
    public static function bills(HallBooking $b)
    {
        $ids = array_filter(array_merge([$b->transaction_id], HallLine::where('booking_id', $b->id)->whereNotNull('transaction_id')->pluck('transaction_id')->all()));

        return $ids ? Transaction::where('business_id', $b->business_id)->whereIn('id', $ids)->orderBy('id')->get() : collect();
    }

    /** What the customer's halls hold together: that part of the advance is not free for other purchases (OrderDeposits). */
    public static function heldByContact($contact_id): float
    {
        if (! $contact_id) {
            return 0.0;
        }

        return round(TransactionPayment::where('payment_for', $contact_id)->whereNotNull('hall_booking_id')->selectRaw(self::SUMS)->groupBy('hall_booking_id', 'hall_part')->get()
            ->sum(fn ($r) => max(0, (float) $r->received - (float) $r->used - (float) $r->refunded)), 2);
    }

    /** Every movement, oldest first, for the page: kind (advance | caution | back | caution_back | used | paid), date, amount, method, ref, by. */
    public function lines(HallBooking $b): array
    {
        $types = $this->tu->payment_types(null, true, $b->business_id);
        $bills = self::bills($b)->pluck('invoice_no', 'id');
        $out = [];
        foreach (TransactionPayment::where(fn ($q) => $q->where('hall_booking_id', $b->id)->when($bills->isNotEmpty(), fn ($x) => $x->orWhereIn('transaction_id', $bills->keys())))
            ->with('created_user')->orderBy('id')->get() as $p) {
            $caution = $p->hall_part === 'caution';
            $kind = $p->transaction_id ? ($p->method === 'advance' ? ($caution ? 'caution_used' : 'used') : 'paid') : ($p->is_advance ? ($caution ? 'caution' : 'advance') : ($caution ? 'caution_back' : 'back'));
            $out[] = ['id' => $p->id, 'kind' => $kind, 'date' => $p->paid_on, 'amount' => (float) $p->amount, 'ref' => $p->payment_ref_no, 'method' => $p->method === 'advance' ? '' : ($types[$p->method] ?? $p->method),
                'note' => $p->note, 'by' => optional($p->created_user)->user_full_name, 'invoice' => $p->transaction_id ? ($bills[$p->transaction_id] ?? null) : null,
                'in' => in_array($kind, ['advance', 'caution', 'paid'], true), 'out' => in_array($kind, ['back', 'caution_back'], true)];
        }

        return $out;
    }

    // ------------------------------------------------------------------ money in

    /**
     * Money received. Before the bill it is held for this booking, and it keeps the date: enough of it confirms.
     * It is refused when the hall was given to somebody else in the meantime. After the bill it pays the bill.
     */
    public function take(HallBooking $b, $amount, $method, $part, $note, $user_id): HallBooking
    {
        $amount = round((float) $amount, 2);
        $part = $part === 'caution' ? 'caution' : 'advance';
        if ($amount <= 0) {
            throw new HallException(__('halls.e_amount'));
        }
        if (! ServiceSale::validMethod($b->business_id, $method)) {
            throw new HallException(__('halls.e_method'));
        }

        return DB::transaction(function () use ($b, $amount, $method, $part, $note, $user_id) {
            $b = Halls::lock($b);
            if (in_array($b->status, ['closed'], true) || ($b->status === 'cancelled' && $part === 'caution')) {
                throw new HallException(__('halls.e_closed_booking'));
            }
            $f = self::figures($b);
            $max = $part === 'caution' ? $f['caution_left'] : $f['left'];
            if ($amount > $max + 0.004) {
                throw new HallException(__($part === 'caution' ? 'halls.e_caution_more' : 'halls.e_more', ['n' => $this->tu->num_f($max, true)]));
            }
            if ($f['billed']) {
                $rest = $amount;
                foreach (self::bills($b) as $t) {
                    $due = round((float) $t->final_total - (float) $this->tu->getTotalPaid($t->id), 2);
                    $n = min($rest, $due);
                    if ($n > 0.004) {
                        ServiceSale::pay($t, $n, $method, $user_id, $this->says('halls.pay_line', $b, $note));
                        $rest = round($rest - $n, 2);
                    }
                }
                Halls::log($b, 'money', ['part' => 'paid', 'n' => $amount], $user_id);

                return $b->fresh();
            }
            $waiting = in_array($b->status, ['request', 'quote', 'held'], true);
            if ($waiting) {
                Halls::keepable($b);
            }
            $this->hold($b, $amount, $method, $part, $note, $user_id);
            Halls::log($b, 'money', ['part' => $part, 'n' => $amount], $user_id);
            if ($waiting) {
                if ($part === 'advance' && $amount + 0.004 >= $f['confirm']) {
                    $b = Halls::confirm($b, null, $user_id);
                } else { // some money: the date is kept, without a last day
                    $b->update(['status' => 'held', 'hold_until' => null]);
                }
            }

            return $b->fresh();
        });
    }

    /** Money of the customer kept for this booking. */
    private function hold(HallBooking $b, float $amount, $method, $part, $note, $user_id): TransactionPayment
    {
        $contact = Contact::lockForUpdate()->findOrFail($b->contact_id);
        $inputs = ['amount' => $amount, 'method' => $method, 'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id, 'payment_for' => $contact->id, 'business_id' => $b->business_id,
            'is_advance' => 1, 'payment_type' => 'credit', 'hall_booking_id' => $b->id, 'hall_part' => $part, 'payment_ref_no' => $this->ref($b->business_id), 'account_id' => $this->account($b, $method),
            'note' => $this->says($part === 'caution' ? 'halls.caution_line' : 'halls.advance_line', $b, $note)];
        $p = TransactionPayment::create($inputs);
        event(new TransactionPaymentAdded($p, array_merge($inputs, ['transaction_type' => 'sell'])));
        $this->tu->updateContactBalance($contact, $amount, 'add');
        ClinicCashier::postToRegister($user_id, null, $method, $amount);

        return $p;
    }

    /** Money given back: the refundable deposit, what was paid too much, the rest of a cancelled booking. */
    public function giveBack(HallBooking $b, $amount, $method, $part, $note, $user_id, bool $manage = false): HallBooking
    {
        $amount = round((float) $amount, 2);
        $part = $part === 'caution' ? 'caution' : 'advance';
        if ($amount <= 0) {
            throw new HallException(__('halls.e_amount'));
        }
        if (! ServiceSale::validMethod($b->business_id, $method)) {
            throw new HallException(__('halls.e_method'));
        }

        return DB::transaction(function () use ($b, $amount, $method, $part, $note, $user_id, $manage) {
            $b = Halls::lock($b);
            $contact = Contact::lockForUpdate()->findOrFail($b->contact_id);
            $f = self::figures($b);
            $max = $part === 'caution' ? $f['caution_held'] : ($manage ? $f['advance_held'] : $f['back']);
            $max = min($max, round((float) $contact->balance, 2));
            if ($amount > $max + 0.004) {
                throw new HallException(__('halls.e_back_more', ['n' => $this->tu->num_f(max(0, $max), true)]));
            }
            $in = ['business_id' => $b->business_id, 'payment_for' => $contact->id, 'amount' => $amount, 'method' => $method, 'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id,
                'is_advance' => 0, 'payment_type' => 'debit', 'hall_booking_id' => $b->id, 'hall_part' => $part, 'payment_ref_no' => $this->ref($b->business_id), 'account_id' => $this->account($b, $method),
                'note' => $this->says($part === 'caution' ? 'halls.caution_back_line' : 'halls.back_line', $b, $note)];
            $p = TransactionPayment::create($in);
            // no TransactionPaymentAdded: it would tell the customer that a payment was received
            if ($p->account_id && (new ModuleUtil())->isModuleEnabled('account', $b->business_id)) {
                \App\AccountTransaction::createAccountTransaction(['amount' => $amount, 'account_id' => $p->account_id, 'type' => 'debit', 'operation_date' => $p->paid_on, 'created_by' => $user_id, 'transaction_payment_id' => $p->id]);
            }
            $this->tu->updateContactBalance($contact, $amount, 'deduct');
            if ($register = ClinicCashier::openRegister($user_id)) {
                CashRegisterTransaction::create(['cash_register_id' => $register->id, 'amount' => $amount, 'pay_method' => $method, 'type' => 'debit', 'transaction_type' => 'refund', 'transaction_id' => null]);
            }
            Halls::log($b, 'back', ['part' => $part, 'n' => $amount], $user_id);

            return $b->fresh();
        });
    }

    // ------------------------------------------------------------------ the bill

    /** The event took place: its bill, which takes the advance. A hall lent without money has none. */
    public function bill(HallBooking $b, $user_id): HallBooking
    {
        return DB::transaction(function () use ($b, $user_id) {
            $b = Halls::lock($b);
            if ($b->status !== 'confirmed' || $b->transaction_id) {
                throw new HallException(__('halls.e_status'));
            }
            if ($b->starts_at->gt(now())) {
                throw new HallException(__('halls.e_not_yet'));
            }
            $total = Halls::total($b);
            if ($total > 0.004) {
                $lines = [];
                if ((float) $b->hall_price > 0.004) {
                    $lines[] = [ServiceSale::product($b->business_id, 'HALL-R-'.$b->hall_id, __('halls.product_hall', ['hall' => $b->hall->name], $b->lang), (float) $b->hall_price, $user_id), 1.0, (float) $b->hall_price,
                        Halls::when($b, $b->lang).($b->title ? ' · '.$b->title : '')];
                }
                foreach (HallLine::where('booking_id', $b->id)->where('kind', 'extra')->orderBy('id')->get() as $l) {
                    $n = Halls::billed($l, $b);
                    if ($n > 0) {
                        $lines[] = [ServiceSale::product($b->business_id, 'HALL-X-'.$l->extra_id, $l->name, (float) $l->price, $user_id), $n, (float) $l->price,
                            $l->per === 'event' || $b->days < 2 ? '' : __('halls.line_days', ['q' => $l->quantity + 0, 'd' => $b->days], $b->lang)];
                    }
                }
                $t = $this->sale($b, $lines, (float) $b->discount, $user_id);
                $b->transaction_id = $t->id;
                $this->useHeld($b, $t, 'advance', $user_id);
            }
            $b->status = 'done';
            $b->done_at = now();
            $b->save();
            Halls::log($b, 'billed', ['n' => $total, 'no' => isset($t) ? $t->invoice_no : null], $user_id);

            return $b->fresh();
        });
    }

    /** Added after the event: two hours more, ten chairs broken. Paid from the refundable deposit when asked. */
    public function charge(HallBooking $b, $name, $amount, bool $from_caution, $user_id): HallBooking
    {
        $name = trim(strip_tags((string) $name));
        $amount = round((float) $amount, 2);
        if ($name === '' || $amount <= 0) {
            throw new HallException(__('halls.e_charge'));
        }

        return DB::transaction(function () use ($b, $name, $amount, $from_caution, $user_id) {
            $b = Halls::lock($b);
            if ($b->status !== 'done') {
                throw new HallException(__('halls.e_charge_status'));
            }
            $v = ServiceSale::product($b->business_id, 'HALL-CHARGE', __('halls.product_charge', [], $b->lang), 0, $user_id);
            $t = $this->sale($b, [[$v, 1.0, $amount, $name]], 0, $user_id);
            HallLine::create(['booking_id' => $b->id, 'kind' => 'charge', 'name' => mb_substr($name, 0, 150), 'per' => 'event', 'quantity' => 1, 'price' => $amount, 'transaction_id' => $t->id, 'created_by' => $user_id]);
            $this->useHeld($b, $t, 'advance', $user_id);
            if ($from_caution) {
                $this->useHeld($b, $t->fresh(), 'caution', $user_id);
            }
            Halls::log($b, 'charge', ['name' => $name, 'n' => $amount, 'caution' => $from_caution ? 1 : null], $user_id);

            return $b->fresh();
        });
    }

    /** What the rule keeps when a booking is cancelled now. */
    public static function keeps(HallBooking $b): float
    {
        $s = Halls::settings($b->business_id);
        $held = self::sums([$b->id])[$b->id]['advance']['held'];

        return $b->status !== 'confirmed' || now()->startOfDay()->diffInDays($b->starts_at->copy()->startOfDay(), false) >= (int) $s['free_days'] ? 0.0 : (float) round($held * (float) $s['keep_pct'] / 100);
    }

    /** The date is free again. What the house keeps of the advance is a sale; the rest waits to be given back. */
    public function cancel(HallBooking $b, $why, $keep, $user_id, bool $manage = false): HallBooking
    {
        $why = trim(strip_tags((string) $why));
        if ($why === '') {
            throw new HallException(__('halls.e_why'));
        }

        return DB::transaction(function () use ($b, $why, $keep, $user_id, $manage) {
            $b = Halls::lock($b);
            if ($b->status === 'closed') {
                $b->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_why' => mb_substr($why, 0, 190)]);

                return $b;
            }
            if (! $b->open()) {
                throw new HallException(__('halls.e_status'));
            }
            $rule = self::keeps($b);
            $held = self::sums([$b->id])[$b->id]['advance']['held'];
            $keep = $keep === null || $keep === '' ? $rule : round((float) $keep, 2);
            if (abs($keep - $rule) > 0.004 && ! $manage) {
                throw new HallException(__('halls.e_keep_rule', ['n' => $this->tu->num_f($rule, true)]));
            }
            if ($keep < 0 || $keep > $held + 0.004) {
                throw new HallException(__('halls.e_keep_more', ['n' => $this->tu->num_f($held, true)]));
            }
            $b->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancel_why' => mb_substr($why, 0, 190), 'hold_until' => null]);
            if ($keep > 0.004) {
                $v = ServiceSale::product($b->business_id, 'HALL-CANCEL', __('halls.product_cancel', [], $b->lang), 0, $user_id);
                $t = $this->sale($b, [[$v, 1.0, $keep, $b->ref_no.' · '.Halls::when($b, $b->lang)]], 0, $user_id);
                $b->update(['transaction_id' => $t->id]);
                $this->useHeld($b, $t, 'advance', $user_id);
            }
            Halls::log($b, 'cancelled', ['why' => $why, 'keep' => $keep > 0 ? $keep : null], $user_id);

            return $b->fresh();
        });
    }

    /** A bill made by mistake is taken back: the booking is confirmed again and holds its money. Not once somebody paid the bill itself. */
    public function undoBill(HallBooking $b, $why, $user_id): HallBooking
    {
        $why = trim(strip_tags((string) $why));
        if ($why === '') {
            throw new HallException(__('halls.e_why'));
        }

        return DB::transaction(function () use ($b, $why, $user_id) {
            $b = Halls::lock($b);
            if ($b->status !== 'done' || HallLine::where('booking_id', $b->id)->where('kind', 'charge')->exists()) {
                throw new HallException(__('halls.e_undo'));
            }
            if ($b->transaction_id) {
                if (TransactionPayment::where('transaction_id', $b->transaction_id)->where('method', '!=', 'advance')->exists()) {
                    throw new HallException(__('halls.e_undo_paid'));
                }
                self::$undoing = (int) $b->transaction_id;
                try {
                    $r = $this->tu->deleteSale($b->business_id, $b->transaction_id);
                } finally {
                    self::$undoing = null;
                }
                if (empty($r['success'])) {
                    throw new HallException((string) ($r['msg'] ?? __('messages.something_went_wrong')));
                }
            }
            $b->update(['status' => 'confirmed', 'transaction_id' => null, 'done_at' => null]);
            Halls::log($b, 'undone', ['why' => $why], $user_id);

            return $b->fresh();
        });
    }

    // ------------------------------------------------------------------ what other screens may not do

    /** Why this sale cannot be deleted from the sales list, or null. */
    public static function deleteBlocker(Transaction $t): ?string
    {
        if ($t->origin !== 'hall' || self::$undoing === (int) $t->id) {
            return null;
        }
        $b = HallBooking::where('business_id', $t->business_id)->where('transaction_id', $t->id)->first() ?: HallBooking::find(HallLine::where('transaction_id', $t->id)->value('booking_id'));

        return $b ? __('halls.e_delete', ['ref' => $b->ref_no]) : null;
    }

    /** Why this payment cannot be changed or deleted from the payment lists, or null. */
    public static function paymentBlocker($p): ?string
    {
        return ! empty($p->hall_booking_id) ? __('halls.e_payment', ['ref' => HallBooking::where('id', $p->hall_booking_id)->value('ref_no')]) : null;
    }

    // ------------------------------------------------------------------ helpers

    /** A final sale of service lines: [[variation, how many, price, words], …]. */
    private function sale(HallBooking $b, array $lines, float $discount, $user_id): Transaction
    {
        $sum = round(array_sum(array_map(fn ($l) => $l[1] * $l[2], $lines)), 4);
        $loc = Halls::settings($b->business_id)['location_id'];
        $t = $this->tu->createSellTransaction($b->business_id, ['type' => 'sell', 'status' => 'final', 'contact_id' => $b->contact_id, 'location_id' => $loc, 'transaction_date' => now()->toDateTimeString(),
            'discount_type' => $discount > 0 ? 'fixed' : null, 'discount_amount' => $discount, 'final_total' => $sum - $discount, 'origin' => 'hall',
            'sale_note' => __('halls.sale_note', ['ref' => $b->ref_no], $b->lang)], ['total_before_tax' => $sum, 'tax' => 0, 'discount' => $discount], $user_id, false);
        $this->tu->createOrUpdateSellLines($t, array_map(fn ($l) => ['product_id' => $l[0]->product_id, 'variation_id' => $l[0]->id, 'quantity' => $l[1], 'unit_price' => $l[2], 'unit_price_inc_tax' => $l[2],
            'item_tax' => 0, 'tax_id' => null, 'line_discount_type' => null, 'line_discount_amount' => 0, 'sell_line_note' => mb_substr((string) $l[3], 0, 180)], $lines), $loc, false, null, [], false);
        $this->tu->updatePaymentStatus($t->id, $t->final_total);

        return $t->fresh();
    }

    /** The bill takes what is held, up to what it owes. */
    private function useHeld(HallBooking $b, Transaction $t, $part, $user_id): float
    {
        $balance = (float) Contact::where('id', $b->contact_id)->lockForUpdate()->value('balance');
        $due = round((float) $t->final_total - (float) $this->tu->getTotalPaid($t->id), 2);
        $n = round(min(self::sums([$b->id])[$b->id][$part]['held'], $due, $balance), 2);
        if ($n <= 0.004) {
            return 0.0;
        }
        $p = TransactionPayment::create(['transaction_id' => $t->id, 'business_id' => $b->business_id, 'amount' => $n, 'method' => 'advance', 'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id,
            'payment_for' => $b->contact_id, 'hall_booking_id' => $b->id, 'hall_part' => $part, 'payment_ref_no' => $this->ref($b->business_id), 'note' => $this->says($part === 'caution' ? 'halls.caution_line' : 'halls.advance_line', $b, null)]);
        event(new TransactionPaymentAdded($p, ['transaction_type' => 'sell', 'amount' => $n]));
        $this->tu->updatePaymentStatus($t->id, $t->final_total);

        return $n;
    }

    private function says($key, HallBooking $b, $note): string
    {
        return mb_substr(__($key, ['ref' => $b->ref_no], $b->lang).(trim((string) $note) !== '' ? ' · '.trim(strip_tags((string) $note)) : ''), 0, 180);
    }

    private function ref($business_id): string
    {
        return $this->tu->generateReferenceNumber('sell_payment', $this->tu->setAndGetReferenceCount('sell_payment', $business_id), $business_id);
    }

    /** The payment account of the way of paying, at the place of the halls. */
    private function account(HallBooking $b, $method): ?int
    {
        $d = (array) json_decode((string) DB::table('business_locations')->where('id', Halls::settings($b->business_id)['location_id'])->value('default_payment_accounts'), true);

        return ! empty($d[$method]['is_enabled']) && ! empty($d[$method]['account']) ? (int) $d[$method]['account'] : null;
    }
}
