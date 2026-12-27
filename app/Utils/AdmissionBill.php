<?php

namespace App\Utils;

use App\Admission;
use App\AdmissionBedDay;
use App\AdmissionMoney;
use App\Bed;
use App\BusinessLocation;
use App\CashRegisterTransaction;
use App\ClinicInsuranceShare;
use App\Contact;
use App\Events\TransactionPaymentAdded;
use App\HospitalService;
use App\Transaction;
use App\TransactionPayment;
use App\VisitCharge;
use App\Ward;
use App\WardTransfer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: the bill of a stay, kept like the hotel folio (App\Utils\HotelFolio).
 *
 *  - Bed days are posted once each (admission_bed_days: unique admission + day), at the rate of the ward
 *    (or the bed's own rate) where the patient spent that day, as ordinary invoices on the patient through
 *    HospitalBillingUtil, so an insured patient's share goes to the insurer like any hospital charge.
 *    Rule (Clinic settings, bed_day_rule): 'nights' = each night spent, a same-day stay counts one;
 *    'days' = each calendar day begun. Posted when the stay is opened, by the nightly job and at discharge.
 *  - The admission fee of the ward, stay services (hospital_services) and the till's ward dispensing
 *    (transactions.admission_id) are on the same bill; lab, imaging and theatre charges of the stay's
 *    visit from the admission date on are too.
 *  - Money received (the deposit, "caution", and later payments) pays the stay's invoices oldest first;
 *    what is left is held as the stay's credit: an advance on the patient's account, used on the next
 *    charges (payment method "advance"). A refund gives credit back in cash.
 *  - The patient owes the balance: what the invoices still owe minus the credit held.
 */
class AdmissionBill
{
    /** @var TransactionUtil */
    protected $tu;

    const CATEGORIES = ['bed', 'admission', 'nursing', 'pharmacy', 'lab', 'imaging', 'procedure', 'blood', 'consultation', 'other'];

    public function __construct()
    {
        $this->tu = new TransactionUtil();
    }

    public static function rule($business_id)
    {
        return ClinicSettings::get($business_id, 'bed_day_rule') === 'days' ? 'days' : 'nights';
    }

    // ---------------------------------------------------------------- bed days

    /**
     * The bed days of a stay up to $until.
     *  nights: the nights already spent (each date before $until's date); when $closing (discharge) and
     *          none was spent, the stay still counts one.
     *  days:   each calendar day begun, $until's date included.
     *
     * @return string[] Y-m-d
     */
    public function dayKeys(Admission $a, Carbon $until, $closing = false)
    {
        $start = Carbon::parse($a->admission_date)->startOfDay();
        $end = $until->copy()->startOfDay();
        $days = [];
        if (self::rule($a->business_id) === 'days') {
            for ($d = $start->copy(); $d->lte($end); $d->addDay()) {
                $days[] = $d->toDateString();
            }
        } else {
            for ($d = $start->copy(); $d->lt($end); $d->addDay()) {
                $days[] = $d->toDateString();
            }
            if ($closing && empty($days)) {
                $days[] = $start->toDateString();
            }
        }

        return $days;
    }

    /** Where the patient was at the end of $day: [ward_id, bed_id] (transfers followed in order). */
    public function placeOn(Admission $a, $day)
    {
        $transfers = WardTransfer::where('admission_id', $a->id)->orderBy('transfer_date')->orderBy('id')->get();
        if ($transfers->isEmpty()) {
            return [$a->ward_id, $a->bed_id];
        }
        $ward = $transfers->first()->from_ward_id;
        $bed = $transfers->first()->from_bed_id;
        $end = Carbon::parse($day)->endOfDay();
        foreach ($transfers as $t) {
            if (Carbon::parse($t->transfer_date)->lte($end)) {
                $ward = $t->to_ward_id;
                $bed = $t->to_bed_id;
            }
        }

        return [$ward, $bed];
    }

    /** The price of a day in this ward and bed: the bed's own rate when it has one, else the ward's. */
    public function rateFor($ward_id, $bed_id)
    {
        if ($bed_id) {
            $bed_rate = Bed::where('id', $bed_id)->value('daily_rate');
            if ($bed_rate !== null) {
                return round((float) $bed_rate, 4);
            }
        }

        return round((float) Ward::where('id', $ward_id)->value('daily_rate'), 4);
    }

    /** The rate the patient is on now (for "tonight" and how long the credit lasts). */
    public function currentRate(Admission $a)
    {
        return $this->rateFor($a->ward_id, $a->bed_id);
    }

    /** Posts one bed day (once). Returns the row, or null when it was already on the bill. */
    public function postDay(Admission $a, $day, $user_id)
    {
        $day = Carbon::parse($day)->toDateString();
        if (AdmissionBedDay::where('admission_id', $a->id)->where('day_key', $day)->exists()) {
            return null;
        }
        [$ward_id, $bed_id] = $this->placeOn($a, $day);
        $rate = $this->rateFor($ward_id, $bed_id);

        try {
            return DB::transaction(function () use ($a, $day, $ward_id, $bed_id, $rate, $user_id) {
                $row = AdmissionBedDay::create([
                    'business_id' => $a->business_id, 'admission_id' => $a->id, 'day_key' => $day,
                    'ward_id' => $ward_id, 'bed_id' => $bed_id, 'rate' => $rate, 'created_by' => $user_id,
                ]);
                if ($rate > 0) {
                    $ward = Ward::find($ward_id);
                    $bed = $bed_id ? Bed::find($bed_id) : null;
                    $label = __('inpatient.line_bed', [
                        'ward' => optional($ward)->name ?: '—',
                        'bed' => $bed ? ' · '.__('inpatient.bed_no', ['no' => $bed->bed_number]) : '',
                        'date' => Carbon::parse($day)->format('d/m/Y'),
                    ]);
                    $v = ClinicServices::generic($a->business_id, 'bed', $user_id);
                    $tx = $this->charge($a, 'bed', [['variation_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => 1, 'unit_price' => $rate, 'note' => $label]], $label, $user_id);
                    $row->transaction_id = optional($tx)->id;
                    $row->save();
                }

                return $row;
            });
        } catch (\Illuminate\Database\QueryException $e) {
            // posted at the same moment by another run (the nightly job, another screen): the unique key kept it single
            if (AdmissionBedDay::where('admission_id', $a->id)->where('day_key', $day)->exists()) {
                return null;
            }
            throw $e;
        }
    }

    /**
     * Posts every bed day not on the bill yet: up to now for a stay in progress, up to the discharge for a
     * stay being closed ($closing_at). A discharged stay is never touched again (nothing billed after the fact).
     * Then the stay's credit is used on what is owed.
     */
    public function catchUp(Admission $a, $user_id, Carbon $closing_at = null)
    {
        if ($closing_at === null && $a->status !== 'active') {
            return 0;
        }
        $until = $closing_at ?: Carbon::now();
        $n = 0;
        foreach ($this->dayKeys($a, $until, $closing_at !== null) as $day) {
            if ($this->postDay($a, $day, $user_id)) {
                $n++;
            }
        }
        OxygenCare::catchUp($a, $user_id, $closing_at);
        $this->applyCredit($a->fresh(), $user_id);

        return $n;
    }

    // ---------------------------------------------------------------- other charges

    /** The ward's admission fee, once per stay. */
    public function chargeAdmissionFee(Admission $a, $user_id)
    {
        if (! empty($a->admission_fee_transaction_id)) {
            return null;
        }
        $fee = round((float) Ward::where('id', $a->ward_id)->value('admission_fee'), 4);
        if ($fee <= 0) {
            return null;
        }
        $label = __('inpatient.line_admission', ['ref' => $a->ref_no]);
        $v = ClinicServices::generic($a->business_id, 'admission', $user_id);
        $tx = $this->charge($a, 'admission', [['variation_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => 1, 'unit_price' => $fee, 'note' => $label]], $label, $user_id);
        if ($tx) {
            Admission::where('id', $a->id)->update(['admission_fee_transaction_id' => $tx->id]);
            $this->applyCredit($a->fresh(), $user_id);
        }

        return $tx;
    }

    /** A stay service (an injection, a dressing...): $qty times its price. */
    public function chargeService(Admission $a, HospitalService $s, $qty, $note, $user_id)
    {
        if ($a->status !== 'active') {
            throw new AdmissionBillException(__('inpatient.err_not_active'));
        }
        $qty = round((float) $qty, 4);
        if ($qty <= 0 || ! $s->is_active || (float) $s->price <= 0 || (int) $s->business_id !== (int) $a->business_id) {
            throw new AdmissionBillException(__('inpatient.err_service'));
        }
        $v = ClinicServices::forHospitalService($s, $user_id);
        $label = $s->name.($note ? ' · '.$note : '');
        $tx = $this->charge($a, 'nursing', [['variation_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => $qty, 'unit_price' => (float) $s->price, 'note' => mb_substr($label, 0, 180)]], $label, $user_id);
        if ($tx) {
            $this->applyCredit($a->fresh(), $user_id);
        }

        return $tx;
    }

    /** One hospital charge on the stay: the patient's invoice (and the insurer's share, when insured). */
    private function charge(Admission $a, $type, array $lines, $description, $user_id)
    {
        return (new HospitalBillingUtil())->chargePatientFee([
            'business_id' => $a->business_id,
            'contact_id' => $a->contact_id,
            'location_id' => $this->locationFor($a),
            'created_by' => $user_id,
            'charge_type' => $type,
            'description' => mb_substr($description, 0, 250),
            'lines' => $lines,
            'visit_id' => $a->visit_id,
            'admission_id' => $a->id,
        ]);
    }

    public function locationFor(Admission $a)
    {
        $loc = Ward::where('id', $a->ward_id)->value('location_id');

        return $loc ?: BusinessLocation::where('business_id', $a->business_id)->orderBy('id')->value('id');
    }

    // ---------------------------------------------------------------- reading the bill

    /**
     * The stay's invoices on the patient, oldest first, each with paid, due, insurer part and category:
     * everything charged with this admission, what its visit was charged (the emergency, the scan before the bed) and
     * everything else charged to the patient while in the bed (medicines from the till, an operation). Before, only the
     * first was counted: a patient left "owing 47,000" who owed 324,000.
     */
    public function invoices(Admission $a)
    {
        $q = Transaction::where('business_id', $a->business_id)->where('contact_id', $a->contact_id)
            ->where('type', 'sell')->where('status', 'final')
            ->where(function ($q) use ($a) {
                $until = $a->discharge_date ?: now();
                $q->where('admission_id', $a->id)
                    ->orWhere(fn ($q) => $q->whereNull('admission_id')->whereBetween('transaction_date', [$a->admission_date, $until]));
                // the visit this stay comes from: on the bill of its first stay only
                if ($a->visit_id && ! Admission::where('visit_id', $a->visit_id)->where('id', '<', $a->id)->exists()) {
                    $q->orWhere(fn ($q) => $q->where('visit_id', $a->visit_id)->whereNull('admission_id')->where('transaction_date', '<=', $until));
                }
            })
            ->orderBy('transaction_date')->orderBy('id');
        $txs = $q->get();
        if ($txs->isEmpty()) {
            return collect();
        }
        $ids = $txs->pluck('id')->all();
        // (reference_id is always the invoice; reference_type only says where it came from: a visit, a lab request, the theatre)
        $types = VisitCharge::where('business_id', $a->business_id)->whereIn('reference_id', $ids)->pluck('charge_type', 'reference_id');
        $insurer = ClinicInsuranceShare::whereIn('patient_transaction_id', $ids)->select('patient_transaction_id', DB::raw('SUM(amount) as amt'))
            ->groupBy('patient_transaction_id')->pluck('amt', 'patient_transaction_id');
        $names = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->whereIn('l.transaction_id', $ids)->whereNull('l.parent_sell_line_id')
            ->select('l.transaction_id', 'p.name', 'l.sell_line_note', 'l.quantity')->get()->groupBy('transaction_id');

        $helped = SocialHelp::offInvoices($ids);

        return $txs->map(function ($t) use ($types, $insurer, $names, $helped) {
            $t->help_amount = $helped[$t->id]['reduction'] ?? 0;
            $t->sponsor_amount = $helped[$t->id]['sponsor'] ?? 0;
            $t->paid_amount = round((float) $this->tu->getTotalPaid($t->id), 4);
            $t->due = round(max(0, (float) $t->final_total - $t->paid_amount), 4);
            $t->insurer_amount = round((float) ($insurer[$t->id] ?? 0), 4);
            $t->category = self::category($types[$t->id] ?? null, $t);
            $lines = $names[$t->id] ?? collect();
            $t->what = $lines->map(function ($l) {
                $label = $l->sell_line_note ?: $l->name;

                return trim($label.((float) $l->quantity != 1 ? ' × '.rtrim(rtrim(number_format((float) $l->quantity, 2, '.', ''), '0'), '.') : ''));
            })->filter()->take(4)->implode(', ') ?: ($t->additional_notes ?: $t->staff_note);

            return $t;
        });
    }

    private static function category($charge_type, $t)
    {
        $map = ['bed' => 'bed', 'admission' => 'admission', 'nursing' => 'nursing', 'oxygen' => 'nursing', 'pharmacy' => 'pharmacy', 'ward_dispense' => 'pharmacy',
            'lab' => 'lab', 'imaging' => 'imaging', 'procedure' => 'procedure', 'blood' => 'blood', 'consultation' => 'consultation', 'registration' => 'other',
            'anc' => 'other', 'report' => 'other', 'vaccine' => 'pharmacy', 'certificate' => 'other', 'morgue' => 'other', 'deposit' => 'other', 'other' => 'other'];
        if ($charge_type !== null) {
            return $map[$charge_type] ?? 'other';
        }

        // no hospital index row: a sale from the till (medicines dispensed to the ward)
        return 'pharmacy';
    }

    /**
     * The bill as the family and the cashier read it.
     *
     * @return array groups (by category: lines, totals), totals (gross, insurer, charges, paid, due),
     *               credit, balance (owed now; negative = money held), money (deposits, payments, refunds),
     *               days (posted), rate_now, tonight (the day running now, not billed yet), covers_days, top_up
     */
    public function statement(Admission $a)
    {
        $invoices = $this->invoices($a);
        $groups = [];
        foreach (self::CATEGORIES as $c) {
            $groups[$c] = ['lines' => [], 'charges' => 0, 'insurer' => 0, 'paid' => 0, 'due' => 0];
        }
        foreach ($invoices as $t) {
            $g = &$groups[$t->category];
            $g['lines'][] = $t;
            $g['charges'] += (float) $t->final_total;
            $g['insurer'] += $t->insurer_amount;
            $g['paid'] += $t->paid_amount;
            $g['due'] += $t->due;
            unset($g);
        }
        $groups = array_filter($groups, fn ($g) => ! empty($g['lines']));

        $charges = round($invoices->sum('final_total'), 4);
        $insurer = round($invoices->sum('insurer_amount'), 4);
        // PosInnova: what a help file took off this bill: given by the hospital, paid by somebody else
        $help = round($invoices->sum('help_amount'), 4);
        $sponsor = round($invoices->sum('sponsor_amount'), 4);
        $paid = round($invoices->sum('paid_amount'), 4);
        $due = round($invoices->sum('due'), 4);
        $credit = round((float) $a->credit, 4);
        $balance = round($due - $credit, 4);
        $older = $this->olderDebt($a, $invoices->pluck('id')->all());

        $rate = $a->status === 'active' ? $this->currentRate($a) : 0;
        $posted = AdmissionBedDay::where('admission_id', $a->id)->count();
        // the day running now and not on the bill yet (nights rule: tonight; days rule: never, today is posted)
        $tonight = ($a->status === 'active' && self::rule($a->business_id) === 'nights'
            && ! AdmissionBedDay::where('admission_id', $a->id)->where('day_key', Carbon::now()->toDateString())->exists()) ? $rate : 0;
        $covers = ($rate > 0 && $balance < 0) ? (int) floor((-$balance) / $rate) : null;

        return [
            'groups' => $groups,
            'charges' => $charges, 'insurer' => $insurer, 'gross' => round($charges + $insurer + $help + $sponsor, 4),
            'help' => $help, 'sponsor' => $sponsor,
            'paid' => $paid, 'due' => $due, 'credit' => $credit, 'balance' => $balance, 'older' => $older,
            'money' => AdmissionMoney::where('admission_id', $a->id)->orderBy('id')->get(),
            'days' => $posted, 'rate_now' => $rate, 'tonight' => $tonight,
            'covers_days' => $covers,
            'top_up' => $balance > 0.004 ? $balance : 0,
        ];
    }

    /** What the patient still owes besides this stay (an earlier visit): said on the bill, not added to it. */
    private function olderDebt(Admission $a, array $of_the_stay)
    {
        return round(Transaction::where('business_id', $a->business_id)->where('contact_id', $a->contact_id)
            ->where('type', 'sell')->where('status', 'final')->where('payment_status', '!=', 'paid')->whereNotIn('id', $of_the_stay ?: [0])
            ->get(['id', 'final_total'])->sum(fn ($t) => max(0, (float) $t->final_total - (float) $this->tu->getTotalPaid($t->id))), 4);
    }

    /** What the patient owes now (positive) or what is held for them (negative). */
    public function balance(Admission $a)
    {
        return round($this->invoices($a)->sum('due') - (float) $a->credit, 4);
    }

    // ---------------------------------------------------------------- money

    /**
     * Money received for the stay ($kind 'deposit' or 'payment'): pays the stay's invoices oldest first,
     * the rest is held as the stay's credit (an advance on the patient's account). Into the open register.
     *
     * @return array ['paid' => on invoices, 'credit' => held, 'ref' => payment refs]
     */
    public function receive(Admission $a, $amount, $method, $note, $user_id, $kind = 'payment', array $extra = [])
    {
        $amount = round((float) $amount, 4);
        if ($amount <= 0) {
            throw new AdmissionBillException(__('inpatient.err_amount'));
        }
        if (! array_key_exists($method, $this->tu->payment_types(null, false, $a->business_id)) || $method === 'advance') {
            throw new AdmissionBillException(__('inpatient.err_method'));
        }

        return DB::transaction(function () use ($a, $amount, $method, $note, $user_id, $kind, $extra) {
            $a = Admission::lockForUpdate()->findOrFail($a->id);
            $alloc = [];
            $left = $amount;
            foreach ($this->invoices($a)->filter(fn ($t) => $t->due > 0.004) as $t) {
                $take = round(min($left, $t->due), 4);
                if ($take <= 0.004) {
                    break;
                }
                $alloc[$t->id] = $take;
                $left = round($left - $take, 4);
            }
            $refs = [];
            $label = __('inpatient.money_'.$kind).' · '.$a->ref_no.($note ? ' · '.$note : '');
            $paid = round($amount - $left, 4);
            $payment_id = null;
            if (! empty($alloc)) {
                $req = new Request(array_merge(['contact_id' => $a->contact_id, 'method' => $method, 'note' => mb_substr($label, 0, 180),
                    'paid_on' => now()->toDateTimeString()], $extra));
                $parent = $this->tu->payContactByInvoices($req, $alloc, false);
                foreach (TransactionPayment::where('parent_id', $parent->id)->get() as $child) {
                    ClinicCashier::postToRegister($user_id, $child->transaction_id, $child->method, $child->amount);
                }
                $refs[] = $parent->payment_ref_no;
                $payment_id = $parent->id;
            }
            if ($left > 0.004) {
                $p = $this->recordAdvance($a, $left, $method, $label, $user_id, $extra);
                ClinicCashier::postToRegister($user_id, null, $method, $left);
                $a->credit = round((float) $a->credit + $left, 4);
                $a->save();
                $refs[] = $p->payment_ref_no;
                $payment_id = $payment_id ?: $p->id;
            } else {
                $left = 0;
            }
            AdmissionMoney::create([
                'business_id' => $a->business_id, 'admission_id' => $a->id, 'kind' => $kind, 'amount' => $amount, 'method' => $method,
                'transaction_payment_id' => $payment_id, 'ref' => implode(', ', $refs), 'note' => $note ? mb_substr($note, 0, 255) : null,
                'created_by' => $user_id,
            ]);
            if ($kind === 'deposit') {
                Admission::where('id', $a->id)->update(['deposit_amount' => DB::raw('deposit_amount + '.(float) $amount)]);
            }

            return ['paid' => $paid, 'credit' => $left, 'ref' => implode(', ', $refs)];
        });
    }

    private function recordAdvance(Admission $a, $amount, $method, $note, $user_id, array $extra)
    {
        return $this->holdMoney($a->business_id, $a->contact_id, $amount, $method, $note, $user_id, $extra);
    }

    /** Money held before it can pay an invoice: an advance on the patient's contact (as Contacts › Pay does). */
    public function holdMoney($business_id, $contact_id, $amount, $method, $note, $user_id, array $extra = [])
    {
        $contact = Contact::findOrFail($contact_id);
        $ref_count = $this->tu->setAndGetReferenceCount('sell_payment', $business_id);
        $inputs = array_merge(array_intersect_key($extra, array_flip(['card_number', 'card_transaction_number', 'cheque_number', 'bank_account_number', 'account_id', 'transaction_no'])), [
            'amount' => $amount, 'method' => $method, 'note' => mb_substr($note, 0, 180),
            'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id, 'payment_for' => $contact->id,
            'business_id' => $business_id, 'is_advance' => 1, 'payment_type' => 'credit',
            'payment_ref_no' => $this->tu->generateReferenceNumber('sell_payment', $ref_count, $business_id),
        ]);
        $p = TransactionPayment::create($inputs);
        event(new TransactionPaymentAdded($p, array_merge($inputs, ['transaction_type' => 'sell'])));
        $this->tu->updateContactBalance($contact, $amount, 'add');

        return $p;
    }

    /** Uses the stay's credit on its unpaid invoices, oldest first (payment method "advance"). */
    public function applyCredit(Admission $a, $user_id)
    {
        if ((float) $a->credit <= 0.004) {
            return 0;
        }
        $used = 0;
        foreach ($this->invoices($a)->filter(fn ($t) => $t->due > 0.004) as $tx) {
            $credit = round((float) $a->credit - $used, 4);
            $balance = (float) Contact::where('id', $a->contact_id)->value('balance');
            $take = round(min($credit, $tx->due, $balance), 4);
            if ($take <= 0.004) {
                break;
            }
            $this->payFromHeld($tx, $take, $a->ref_no, $user_id);
            $used = round($used + $take, 4);
        }
        if ($used > 0) {
            Admission::where('id', $a->id)->update(['credit' => DB::raw('GREATEST(0, credit - '.(float) $used.')')]);
            $a->credit = round((float) $a->credit - $used, 4);
            $a->syncOriginalAttribute('credit');
        }

        return $used;
    }

    /** Pays an invoice with money held on the patient's account (payment method "advance"). */
    public function payFromHeld($tx, $amount, $note, $user_id)
    {
        $ref_count = $this->tu->setAndGetReferenceCount('sell_payment', $tx->business_id);
        $p = TransactionPayment::create([
            'transaction_id' => $tx->id, 'business_id' => $tx->business_id, 'amount' => $amount, 'method' => 'advance',
            'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id, 'payment_for' => $tx->contact_id,
            'note' => $note, 'payment_ref_no' => $this->tu->generateReferenceNumber('sell_payment', $ref_count, $tx->business_id),
        ]);
        event(new TransactionPaymentAdded($p, ['transaction_type' => 'sell', 'amount' => $amount]));
        $this->tu->updatePaymentStatus($tx->id, $tx->final_total);

        return $p;
    }

    /** Money held given back: out of the open register, off the patient's account. */
    public function giveBack($business_id, Contact $contact, $amount, $method, $note, $user_id)
    {
        $ref_count = $this->tu->setAndGetReferenceCount('sell_payment', $business_id);
        $p = TransactionPayment::create([
            'business_id' => $business_id, 'payment_for' => $contact->id, 'amount' => $amount, 'method' => $method,
            'paid_on' => now()->toDateTimeString(), 'created_by' => $user_id, 'is_advance' => 0, 'payment_type' => 'debit',
            'note' => mb_substr($note, 0, 180),
            'payment_ref_no' => $this->tu->generateReferenceNumber('sell_payment', $ref_count, $business_id),
        ]);
        $this->tu->updateContactBalance($contact, $amount, 'deduct');
        $register = ClinicCashier::openRegister($user_id);
        if ($register) {
            CashRegisterTransaction::create([
                'cash_register_id' => $register->id, 'amount' => $amount, 'pay_method' => $method,
                'type' => 'debit', 'transaction_type' => 'refund', 'transaction_id' => null,
            ]);
        }

        return $p;
    }

    /**
     * Gives held credit back to the family (at discharge): out of the open register, off the patient's
     * advance. Never more than the stay holds, nor than the patient's advance balance.
     */
    public function refund(Admission $a, $amount, $method, $note, $user_id)
    {
        $amount = round((float) $amount, 4);
        if ($amount <= 0) {
            throw new AdmissionBillException(__('inpatient.err_amount'));
        }
        if (! array_key_exists($method, $this->tu->payment_types(null, false, $a->business_id)) || $method === 'advance') {
            throw new AdmissionBillException(__('inpatient.err_method'));
        }

        return DB::transaction(function () use ($a, $amount, $method, $note, $user_id) {
            $a = Admission::lockForUpdate()->findOrFail($a->id);
            $contact = Contact::lockForUpdate()->findOrFail($a->contact_id);
            if ($amount > round((float) $a->credit, 4) + 0.004 || $amount > round((float) $contact->balance, 4) + 0.004) {
                throw new AdmissionBillException(__('inpatient.err_refund_more', ['amount' => $this->tu->num_f(min((float) $a->credit, (float) $contact->balance))]));
            }
            $p = $this->giveBack($a->business_id, $contact, $amount, $method, __('inpatient.money_refund').' · '.$a->ref_no.($note ? ' · '.$note : ''), $user_id);
            $a->credit = round((float) $a->credit - $amount, 4);
            $a->save();
            AdmissionMoney::create([
                'business_id' => $a->business_id, 'admission_id' => $a->id, 'kind' => 'refund', 'amount' => $amount, 'method' => $method,
                'transaction_payment_id' => $p->id, 'ref' => $p->payment_ref_no, 'note' => $note ? mb_substr($note, 0, 255) : null,
                'created_by' => $user_id,
            ]);

            return $p;
        });
    }

    /** At discharge, credit not refunded stays on the patient's account (usable at the till as "advance"). */
    public function keepCreditOnAccount(Admission $a)
    {
        $held = round((float) $a->credit, 4);
        if ($held > 0) {
            Admission::where('id', $a->id)->update(['credit' => 0]);
        }

        return $held;
    }

    // ---------------------------------------------------------------- the nightly job

    /** Every stay in progress: bed days up to now. */
    public static function postAllOpen($business_id = null, $user_id = null)
    {
        OxygenCare::sweep($business_id);
        $bill = new self();
        $n = 0;
        $q = Admission::where('status', 'active');
        if ($business_id) {
            $q->where('business_id', $business_id);
        }
        foreach ($q->get() as $a) {
            try {
                $by = $user_id ?: ($a->admitted_by ?: 1);
                $n += $bill->catchUp($a, $by);
            } catch (\Throwable $e) {
                \Log::warning('AdmissionBill nightly: '.$a->id.' '.$e->getMessage());
            }
        }

        return $n;
    }
}
