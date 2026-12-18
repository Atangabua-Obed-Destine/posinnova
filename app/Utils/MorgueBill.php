<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Contact;
use App\MorgueRecord;
use App\TransactionPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: the morgue fees as a real invoice (they used to be computed and never billed).
 * Days in storage (at least one) × the record's daily storage fee + the preparation fee, billed once at
 * release (morgue_records.transaction_id), to the deceased's account when they were our patient, else to a
 * customer account for the family (bill_contact_id). Insurance is not applied.
 */
class MorgueBill
{
    /** ['days' => n, 'total' => x] up to $at. */
    public static function fee(MorgueRecord $r, $at = null)
    {
        $at = $at ? Carbon::parse($at) : Carbon::now();
        $days = max(1, Carbon::parse($r->received_at)->diffInDays($at));
        $total = round($days * (float) $r->daily_storage_fee + (float) $r->preparation_fee, 4);

        return ['days' => $days, 'total' => $total];
    }

    /** Who pays: the deceased's own account, else the family's (created once, from the family contact on file). */
    public static function contactFor(MorgueRecord $r, $user_id)
    {
        if ($r->contact_id) {
            return (int) $r->contact_id;
        }
        if ($r->bill_contact_id && Contact::where('id', $r->bill_contact_id)->exists()) {
            return (int) $r->bill_contact_id;
        }
        $name = trim((string) $r->family_contact_name) !== '' ? $r->family_contact_name.' ('.$r->deceased_name.')' : $r->deceased_name;
        $ref_count = (new Util())->setAndGetReferenceCount('contacts', $r->business_id);
        $c = Contact::create([
            'business_id' => $r->business_id, 'type' => 'customer', 'name' => mb_substr($name, 0, 190),
            'first_name' => mb_substr($name, 0, 190), 'mobile' => $r->family_contact_phone ?: '-', 'created_by' => $user_id,
            'contact_id' => (new Util())->generateReferenceNumber('contacts', $ref_count, $r->business_id),
            'contact_status' => 'active',
        ]);
        $r->bill_contact_id = $c->id;
        $r->save();

        return (int) $c->id;
    }

    /** The invoice of the fees (once). Returns the transaction, or null when there is nothing to bill. */
    public static function bill(MorgueRecord $r, $at, $user_id)
    {
        if ($r->transaction_id) {
            self::billMoreDays($r, $at, $user_id);   // PosInnova: the fees were billed earlier (paid at the cashier): the days since

            return \App\Transaction::find($r->transaction_id);
        }
        $fee = self::fee($r, $at);
        $r->total_fee_charged = $fee['total'];
        $r->save();
        if ($fee['total'] <= 0) {
            return null;
        }
        $contact_id = self::contactFor($r, $user_id);
        $v = ClinicServices::generic($r->business_id, 'morgue', $user_id);
        $label = __('inpatient.line_morgue', ['name' => $r->deceased_name, 'days' => $fee['days']]);
        $tx = (new HospitalBillingUtil())->chargePatientFee([
            'business_id' => $r->business_id, 'contact_id' => $contact_id,
            'location_id' => BusinessLocation::where('business_id', $r->business_id)->orderBy('id')->value('id'),
            'created_by' => $user_id, 'charge_type' => 'morgue', 'description' => mb_substr($label, 0, 250),
            'lines' => [['variation_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => 1, 'unit_price' => $fee['total'], 'note' => mb_substr($label, 0, 180)]],
            'no_insurance' => true,
        ]);
        if ($tx) {
            $r->transaction_id = $tx->id;
            $r->save();
        }

        return $tx;
    }

    /** Fees not billed yet: the days since the fees were billed (once billed, the body may stay longer). */
    public static function notBilled(MorgueRecord $r, $at = null): float
    {
        if (! $r->transaction_id) {
            return (float) self::fee($r, $at)['total'];
        }

        return max(0.0, round(self::fee($r, $at)['total'] - (float) $r->total_fee_charged, 4));
    }

    /** An invoice for the days in storage after the fees were billed. */
    private static function billMoreDays(MorgueRecord $r, $at, $user_id)
    {
        $more = self::notBilled($r, $at);
        if ($more <= 0.004) {
            return null;
        }
        $days = (float) $r->daily_storage_fee > 0 ? (int) round($more / (float) $r->daily_storage_fee) : 0;
        $v = ClinicServices::generic($r->business_id, 'morgue', $user_id);
        $label = __('morgue.line_more_days', ['name' => $r->deceased_name, 'days' => $days]);
        $tx = (new HospitalBillingUtil())->chargePatientFee([
            'business_id' => $r->business_id, 'contact_id' => self::contactFor($r, $user_id),
            'location_id' => BusinessLocation::where('business_id', $r->business_id)->orderBy('id')->value('id'),
            'created_by' => $user_id, 'charge_type' => 'morgue', 'description' => mb_substr($label, 0, 250),
            'lines' => [['variation_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => 1, 'unit_price' => $more, 'note' => mb_substr($label, 0, 180)]],
            'no_insurance' => true,
        ]);
        $r->total_fee_charged = round((float) $r->total_fee_charged + $more, 4);
        $r->save();

        return $tx;
    }

    /** What the fees invoice still owes. */
    public static function due(MorgueRecord $r)
    {
        if (! $r->transaction_id) {
            return 0;
        }
        $tx = \App\Transaction::find($r->transaction_id);
        if (! $tx) {
            return 0;
        }

        return round(max(0, (float) $tx->final_total - (float) (new TransactionUtil())->getTotalPaid($tx->id)), 4);
    }

    /** Money received for the fees, at most what they owe; into the open register. */
    public static function pay(MorgueRecord $r, $amount, $method, $user_id, array $extra = [])
    {
        $due = self::due($r);
        $amount = round(min((float) $amount, $due), 4);
        if ($amount <= 0) {
            return null;
        }
        $tu = new TransactionUtil();
        $tx = \App\Transaction::findOrFail($r->transaction_id);
        $req = new Request(array_merge(['contact_id' => $tx->contact_id, 'method' => $method, 'note' => mb_substr($r->ref_no.' · '.$r->deceased_name, 0, 180),
            'paid_on' => now()->toDateTimeString()], $extra));
        $parent = $tu->payContactByInvoices($req, [$tx->id => $amount], false);
        foreach (TransactionPayment::where('parent_id', $parent->id)->get() as $child) {
            ClinicCashier::postToRegister($user_id, $child->transaction_id, $child->method, $child->amount);
        }

        return $parent;
    }
}
