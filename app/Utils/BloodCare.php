<?php

namespace App\Utils;

use App\Admission;
use App\BloodBag;
use App\BloodDonation;
use App\BloodIssue;
use App\BloodReading;
use App\BloodRequest;
use App\NursingVital;
use App\PatientDetail;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: blood for a patient, step by step:
 *
 *   the doctor asks → the laboratory finds the patient's group on a fresh tube → a bag is matched and kept → it is given
 *   out (and billed) → two people check at the bedside → it starts → signs at 15 minutes and every hour → it ends.
 *
 * Rules:
 *   - the wrong group is refused, whatever the reason; O blood without a match is for a life in danger, with the reason
 *   - a group that differs from the patient's file stops everything until somebody says why (a tube from somebody else?)
 *   - at the bedside, one "no" to who / group / date / look and the blood does not start: the bag goes back
 *   - a bag that comes back warm is thrown away; one that comes back cold returns to the stock and leaves the bill
 *   - a reaction tells the doctor and the blood bank at once
 */
class BloodCare
{
    const URGENCY = ['now', 'urgent', 'planned'];

    const REASONS = ['anaemia', 'malaria', 'bleeding', 'delivery', 'operation', 'sickle', 'newborn', 'clotting', 'other'];

    const CANCEL = ['no_need', 'no_blood', 'refused', 'referred', 'died', 'mistake', 'other'];

    /** At the bedside, before it starts. */
    const CHECKS = ['who', 'group', 'date', 'look'];

    const SIGNS = ['fever', 'shivering', 'itching', 'breathless', 'back_pain', 'dark_urine', 'low_bp', 'bleeding', 'other'];

    /** Signs that are never "mild". */
    const GRAVE = ['breathless', 'back_pain', 'dark_urine', 'low_bp', 'bleeding'];

    /** Minutes: the bag out of the fridge before it starts; the first signs; between two signs; the longest transfusion. */
    const WARM = 30;

    const FIRST = 15;

    const EVERY = 60;

    const LONG = 240;

    /** Hours a tube, and the group found on it, is good for. */
    const TUBE = 72;

    const WITH = ['patient.patientDetails', 'admission.ward', 'admission.bed', 'operation', 'issues.bag', 'issues.readings.by', 'by', 'grouper'];

    // ------------------------------------------------------------------ who may

    public static function mayAsk($u = null): bool
    {
        return ($u ?: auth()->user())->can('blood.ask');
    }

    /** At the bedside: the nurses, the theatre, the doctors. */
    public static function mayGive($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('nursing.chart_vitals') || $u->can('theatre.record_procedure') || $u->can('consultation.create');
    }

    public static function maySee($u = null): bool
    {
        $u = $u ?: auth()->user();

        return BloodBank::mayLook($u) || self::mayGive($u);
    }

    // ------------------------------------------------------------------ what is known of the patient

    /** Group on the file (or found by the laboratory before), last haemoglobin, earlier blood and reactions. */
    public static function facts($business_id, $patient): array
    {
        $labs = fn () => DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->where('r.business_id', $business_id)->where('r.contact_id', $patient->id)
            ->whereNull('r.deleted_at')->whereIn('r.status', ['resulted', 'validated'])->whereNotNull('l.result_value')->orderByDesc('r.resulted_at');
        $group = optional($patient->patientDetails)->blood_group;
        if (! in_array($group, BloodBank::GROUPS, true)) {
            $group = BloodBank::readGroup($labs()->where(fn ($q) => $q->where('l.test_name', 'like', '%blood group%')->orWhere('l.test_name', 'like', '%groupe sanguin%')->orWhere('l.test_name', 'like', '%rhesus%')->orWhere('l.test_name', 'like', '%rhésus%'))->value('l.result_value'));
        }
        $hb = $labs()->where(fn ($q) => $q->where('l.test_name', 'like', '%haemoglobin%')->orWhere('l.test_name', 'like', '%hemoglobin%')->orWhere('l.test_name', 'like', '%hémoglobine%'))
            ->where('l.test_name', 'not like', '%electro%')->where('l.test_name', 'not like', '%glyc%')->where('l.test_name', 'not like', '%a1c%')->where('r.resulted_at', '>=', now()->subDays(30))->first(['l.result_value', 'r.resulted_at']);
        $n = $hb && preg_match('/\d+(?:[.,]\d+)?/', $hb->result_value, $m) ? (float) str_replace(',', '.', $m[0]) : null;
        $n = $n !== null && $n > 25 ? $n / 10 : $n; // written in g/l
        $past = BloodIssue::forBusiness($business_id)->where('contact_id', $patient->id)->whereNotNull('started_at')->with('bag')->orderByDesc('started_at')->limit(10)->get();

        return ['group' => $group, 'hb' => $n !== null && $n >= 1 && $n <= 25 ? round($n, 1) : null, 'hb_at' => $hb ? Carbon::parse($hb->resulted_at) : null, 'past' => $past, 'reacted' => $past->whereNotNull('reaction_at')];
    }

    // ------------------------------------------------------------------ asking

    public static function ask($business_id, array $in, $user_id, $sure = false): BloodRequest
    {
        $err = [];
        $patient = \App\Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find((int) ($in['contact_id'] ?? 0));
        if (! $patient) {
            $err['contact_id'] = __('theatre.e_patient');
        } elseif (optional($patient->patientDetails)->deceased_at) {
            $err['contact_id'] = __('theatre.e_deceased');
        }
        $product = isset(BloodBank::PRODUCTS[$in['product'] ?? '']) ? $in['product'] : null;
        if (! $product) {
            $err['product'] = __('blood.e_product');
        }
        $units = BloodBank::number($in, 'units', 1, 20, $err);
        if (! $units && ! isset($err['units'])) {
            $err['units'] = __('blood.e_units');
        }
        $urgency = in_array($in['urgency'] ?? '', self::URGENCY, true) ? $in['urgency'] : null;
        if (! $urgency) {
            $err['urgency'] = __('blood.e_urgency');
        }
        $reason = in_array($in['reason'] ?? '', self::REASONS, true) ? $in['reason'] : null;
        $note = BloodBank::text($in, 'reason_note', 250);
        if (! $reason) {
            $err['reason'] = __('blood.e_reason');
        } elseif ($reason === 'other' && mb_strlen((string) $note) < 3) {
            $err['reason_note'] = __('theatre.e_why_words');
        }
        $ml = BloodBank::number($in, 'ml', 5, 2000, $err);
        $hb = BloodBank::number($in, 'hb', 1, 25, $err, 1);
        $before = in_array($in['before'] ?? '', ['no', 'yes', 'reacted', 'unknown'], true) ? $in['before'] : null;
        $at = now();
        if ($urgency === 'planned') {
            try {
                $at = Carbon::createFromFormat('Y-m-d H:i', trim(($in['day'] ?? '').' '.($in['hour'] ?? '').':00'))->second(0);
            } catch (\Exception $e) {
                $err['day'] = __('theatre.e_when');
            }
            if (! isset($err['day']) && ($at->lt(now()->subHours(2)) || $at->gt(now()->addDays(90)))) {
                $err['day'] = __('blood.e_day');
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        $op = ! empty($in['theatre_booking_id']) ? \App\TheatreBooking::forBusiness($business_id)->where('contact_id', $patient->id)->find((int) $in['theatre_booking_id']) : null;

        $ask = [];
        $open = BloodRequest::forBusiness($business_id)->where('contact_id', $patient->id)->where('status', 'open')->orderByDesc('id')->first();
        if ($open) {
            $ask[] = __('blood.q_already', ['n' => $open->units, 'what' => __('blood.p_'.$open->product), 'time' => $open->created_at->format('d/m H:i')]);
        }
        if ($hb !== null && $hb >= 10 && ! in_array($reason, ['bleeding', 'delivery', 'operation', 'newborn', 'clotting', 'other'], true)) {
            $ask[] = __('blood.q_hb_fine', ['n' => $hb + 0]);
        }
        $age = optional($patient->patientDetails)->date_of_birth ? Carbon::parse($patient->patientDetails->date_of_birth)->age : null;
        if ($age !== null && $age < 12 && ! $ml) {
            $ask[] = __('blood.q_child_ml', ['n' => $age]);
        }
        if ($ask && ! $sure) {
            throw Stop::ask($ask);
        }

        return DB::transaction(function () use ($business_id, $patient, $product, $units, $urgency, $reason, $note, $ml, $hb, $before, $at, $op, $user_id) {
            $stay = WardCare::activeAdmission($business_id, $patient->id);
            $visit = $stay ? $stay->visit_id : (optional($op)->visit_id ?: optional(WardCare::visitForStay($business_id, $patient->id))->id);
            // the group found on a tube of the last three days still counts
            $known = BloodRequest::forBusiness($business_id)->where('contact_id', $patient->id)->whereNotNull('patient_group')->where('group_at', '>=', now()->subHours(self::TUBE))->orderByDesc('group_at')->first();
            $util = new Util();
            $n = $util->setAndGetReferenceCount('blood_request', $business_id);

            return BloodRequest::create(['business_id' => $business_id, 'ref_no' => $util->generateReferenceNumber('blood_request', $n, $business_id, 'BLD-'), 'contact_id' => $patient->id, 'admission_id' => optional($stay)->id,
                'visit_id' => $visit, 'theatre_booking_id' => optional($op)->id, 'product' => $product, 'units' => $units, 'ml' => $ml, 'urgency' => $urgency, 'needed_at' => $at, 'reason' => $reason, 'reason_note' => $note,
                'hb' => $hb, 'before' => $before, 'status' => 'open', 'requested_by' => $user_id]
                + ($known ? $known->only(['patient_group', 'group_at', 'group_by']) : []));
        });
    }

    /** More bags, or fewer, while it is open. */
    public static function changeUnits(BloodRequest $r, $units, $user_id): void
    {
        $units = (int) $units;
        if ($r->status === 'cancelled') {
            throw new Stop(__('blood.e_closed'));
        }
        if ($units < 1 || $units > 20) {
            throw new Stop(__('blood.e_units'));
        }
        $r->update(['units' => $units]);
        self::settle($r);
    }

    public static function cancel(BloodRequest $r, $reason, $note, $user_id): void
    {
        if ($r->status !== 'open') {
            throw new Stop(__('blood.e_closed'));
        }
        if (! in_array($reason, self::CANCEL, true)) {
            throw new Stop(__('theatre.e_why'));
        }
        $note = trim((string) $note);
        if ($reason === 'other' && mb_strlen($note) < 3) {
            throw new Stop(__('theatre.e_why_words'));
        }
        DB::transaction(function () use ($r, $reason, $note, $user_id) {
            foreach ($r->issues()->where('status', 'held')->get() as $i) {
                self::letGo($i, $user_id);
            }
            $r->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancel_note' => $note !== '' ? mb_substr($note, 0, 250) : null, 'closed_at' => now(), 'closed_by' => $user_id]);
        });
    }

    /** Served: as many bags out as were asked for. */
    private static function settle(BloodRequest $r): void
    {
        $out = $r->issues()->whereIn('status', ['out', 'running', 'done', 'stopped'])->count();
        if ($r->status === 'open' && $out >= $r->units) {
            $r->update(['status' => 'done', 'closed_at' => now()]);
        } elseif ($r->status === 'done' && $out < $r->units) {
            $r->update(['status' => 'open', 'closed_at' => null]);
        }
    }

    /** Where a request stands: [asked, kept, out (or used), still to find]. */
    public static function count(BloodRequest $r): array
    {
        $kept = $r->issues->where('status', 'held')->count();
        $out = $r->issues->whereIn('status', ['out', 'running', 'done', 'stopped'])->count();

        return ['units' => $r->units, 'kept' => $kept, 'out' => $out, 'left' => $r->status === 'open' ? max(0, $r->units - $kept - $out) : 0];
    }

    // ------------------------------------------------------------------ the laboratory: the group, the match

    /** The patient's group, found on the tube of this request. */
    public static function group(BloodRequest $r, array $in, $user_id, $sure = false): void
    {
        if ($r->status === 'cancelled') {
            throw new Stop(__('blood.e_closed'));
        }
        $g = $in['patient_group'] ?? '';
        $err = [];
        if (! in_array($g, BloodBank::GROUPS, true)) {
            $err['patient_group'] = __('blood.e_group');
        }
        if (($in['label'] ?? '') !== 'yes') {
            $err['label'] = __(($in['label'] ?? '') === 'no' ? 'blood.e_label_no' : 'theatre.e_answer');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($r->issues()->whereIn('status', ['held', 'out', 'running', 'done', 'stopped'])->where('crossmatch', '!=', 'none')->exists() && $r->patient_group && $r->patient_group !== $g) {
            throw new Stop(__('blood.e_group_used'));
        }
        $was = $r->patient_group ?: self::facts($r->business_id, $r->patient)['group'];
        $why = mb_substr(trim((string) ($in['why'] ?? '')), 0, 190);
        $differs = $was && $was !== $g;
        if ($differs && (! $sure || mb_strlen($why) < 3)) {
            throw Stop::ask([__('blood.q_group_differs', ['was' => $was, 'now' => $g])], true);
        }
        DB::transaction(function () use ($r, $g, $user_id, $differs, $why) {
            $r->update(['patient_group' => $g, 'group_at' => now(), 'group_by' => $user_id, 'group_why' => $differs ? $why : null]);
            $d = PatientDetail::where('contact_id', $r->contact_id)->first();
            if ($d && $d->blood_group !== $g) {
                $d->update(['blood_group' => $g]);
            }
        });
    }

    /** The bags that could go to this patient: the best first (kept for them, same group, the nearest date). */
    public static function choices(BloodRequest $r): array
    {
        $bad = $r->issues->where('status', 'bad')->pluck('bag_id')->all();
        $rank = ['same' => 0, 'ok' => 1, 'ask' => 2];

        return BloodBag::forBusiness($r->business_id)->where('status', 'free')->where('product', $r->product)->where('expires_on', '>=', today())->whereNotIn('id', $bad)
            ->orderBy('expires_on')->orderBy('id')->limit(400)->get()
            ->map(fn ($b) => ['bag' => $b, 'fit' => BloodBank::fits($b->product, $b->blood_group, $r->patient_group), 'own' => (int) $b->for_contact_id === (int) $r->contact_id, 'other' => $b->for_contact_id && (int) $b->for_contact_id !== (int) $r->contact_id])
            ->filter(fn ($x) => $x['fit'] !== 'no')->sortBy(fn ($x) => [$x['own'] ? 0 : 1, $x['other'] ? 1 : 0, $rank[$x['fit']], $x['bag']->expires_on->timestamp, $x['bag']->id])->values()->take(40)->all();
    }

    /** One bag tried with the patient's tube: it goes together and is kept; or it does not. */
    public static function match(BloodRequest $r, array $in, $user_id, $sure = false): BloodIssue
    {
        return DB::transaction(function () use ($r, $in, $user_id, $sure) {
            $r = BloodRequest::lockForUpdate()->with('issues')->findOrFail($r->id);
            if ($r->status !== 'open') {
                throw new Stop(__('blood.e_closed'));
            }
            $bag = BloodBag::where('business_id', $r->business_id)->lockForUpdate()->find((int) ($in['bag_id'] ?? 0));
            if (! $bag) {
                throw Stop::items(['bag_id' => __('blood.e_bag')]);
            }
            if ($bag->status !== 'free') {
                throw Stop::items(['bag_id' => __($bag->status === 'to_test' ? 'blood.e_bag_tests' : 'blood.e_bag_taken', ['n' => $bag->number])]);
            }
            if ($bag->past) {
                throw Stop::items(['bag_id' => __('blood.e_bag_past', ['n' => $bag->number])]);
            }
            if ($bag->product !== $r->product) {
                throw Stop::items(['bag_id' => __('blood.e_bag_product')]);
            }
            $cells = in_array($r->product, ['whole', 'red'], true);
            $res = $cells ? ($in['crossmatch'] ?? '') : 'na';
            if (! in_array($res, $cells ? ['ok', 'bad', 'none'] : ['na'], true)) {
                throw Stop::items(['crossmatch' => __('blood.e_crossmatch')]);
            }
            $fresh = $r->patient_group && $r->group_at && $r->group_at->gte(now()->subHours(self::TUBE));
            if ($res !== 'none' && ! $fresh) {
                throw new Stop(__($r->patient_group ? 'blood.e_tube_old' : 'blood.e_group_first'));
            }
            $fit = BloodBank::fits($bag->product, $bag->blood_group, $r->patient_group);
            if ($fit === 'no') {
                throw Stop::items(['bag_id' => $r->patient_group ? __('blood.e_wrong_group', ['bag' => $bag->blood_group, 'patient' => $r->patient_group]) : __('blood.e_only_o')]);
            }
            $base = ['business_id' => $r->business_id, 'request_id' => $r->id, 'bag_id' => $bag->id, 'contact_id' => $r->contact_id, 'crossmatch' => $res, 'matched_at' => now(), 'matched_by' => $user_id];
            if ($res === 'bad') {
                return BloodIssue::create($base + ['status' => 'bad']);
            }
            if (self::count($r)['left'] < 1) {
                throw new Stop(__('blood.e_enough', ['n' => $r->units]));
            }
            $ask = [];
            $need = false;
            if ($res === 'none') {
                $ask[] = __('blood.q_no_match');
                $need = true;
            }
            if ($fit === 'ask') {
                $ask[] = BloodBank::fitsWhy($bag->product, $bag->blood_group, $r->patient_group);
                $need = true;
            }
            if ($bag->for_contact_id && (int) $bag->for_contact_id !== (int) $r->contact_id) {
                $ask[] = __('blood.q_other_patient', ['name' => optional($bag->patient)->name]);
                $need = true;
            }
            $why = mb_substr(trim((string) ($in['why'] ?? '')), 0, 190);
            if ($ask && (! $sure || ($need && mb_strlen($why) < 3))) {
                throw Stop::ask($ask, $need);
            }
            $bag->update(['status' => 'held']);

            return BloodIssue::create($base + ['status' => 'held', 'why_anyway' => $ask ? $why : null]);
        });
    }

    /** Kept for a patient who does not need it any more: back among the free bags. */
    public static function letGo(BloodIssue $i, $user_id): void
    {
        DB::transaction(function () use ($i, $user_id) {
            $i = BloodIssue::lockForUpdate()->findOrFail($i->id);
            if ($i->status !== 'held') {
                throw new Stop(__('blood.e_not_held'));
            }
            $i->update(['status' => 'let_go', 'back_at' => now(), 'back_by' => $user_id]);
            BloodBag::where('id', $i->bag_id)->where('status', 'held')->get()->each->update(['status' => 'free']);
        });
    }

    // ------------------------------------------------------------------ given out, and the money

    /** The price of this bag for this patient: [amount, reduced because the family gave]. */
    public static function price(BloodIssue $i): array
    {
        $bag = $i->bag;
        if ($bag->paid_elsewhere) {
            return [0.0, false];
        }
        $f = ((array) ClinicSettings::get($i->business_id, 'blood_fees'))[$bag->product] ?? [];
        $full = (float) ($f['full'] ?? 0);
        $less = $f['less'] ?? null;
        if ($less === null || $less === '' || (float) $less >= $full) {
            return [$full, false];
        }
        $gave = BloodDonation::forBusiness($i->business_id)->where('for_contact_id', $i->contact_id)->where('outcome', 'given')->count();
        $used = BloodIssue::forBusiness($i->business_id)->where('contact_id', $i->contact_id)->where('reduced', 1)->where('status', '!=', 'back')->where('id', '!=', $i->id)->count();

        return $gave > $used ? [(float) $less, true] : [$full, false];
    }

    /** The bag leaves the blood bank: seen again, taken by somebody with a name, billed. */
    public static function giveOut(BloodIssue $i, array $in, $user_id, $sure = false): BloodIssue
    {
        return DB::transaction(function () use ($i, $in, $user_id, $sure) {
            $i = BloodIssue::lockForUpdate()->with(['bag', 'request.patient.patientDetails'])->findOrFail($i->id);
            if ($i->status !== 'held') {
                throw new Stop(__($i->status === 'out' ? 'blood.e_out_already' : 'blood.e_not_held'));
            }
            $err = [];
            $by = BloodBank::text($in, 'taken_by', 150);
            if (mb_strlen((string) $by) < 3) {
                $err['taken_by'] = __('blood.e_taken_by');
            }
            if (($in['seen'] ?? '') !== 'yes') {
                $err['seen'] = __(($in['seen'] ?? '') === 'no' ? 'blood.e_seen_no' : 'theatre.e_answer');
            }
            if ($err) {
                throw Stop::items($err);
            }
            if ($i->bag->past) {
                throw new Stop(__('blood.e_bag_past', ['n' => $i->bag->number]));
            }
            if (optional($i->request->patient->patientDetails)->deceased_at) {
                throw new Stop(__('theatre.e_deceased'));
            }
            if (! $sure && $i->crossmatch !== 'none' && $i->matched_at->lt(now()->subHours(BloodBank::HOLD))) {
                throw Stop::ask([__('blood.q_old_match', ['time' => $i->matched_at->format('d/m H:i')])]);
            }
            [$fee, $less] = self::price($i);
            $i->update(['status' => 'out', 'out_at' => now(), 'out_by' => $user_id, 'taken_by' => $by, 'fee' => $fee, 'reduced' => $less ? 1 : 0]);
            $i->bag->update(['status' => 'out']);
            if ($fee > 0) {
                $r = $i->request;
                $stay = $r->admission_id ? Admission::find($r->admission_id) : WardCare::activeAdmission($r->business_id, $r->contact_id);
                $location_id = $stay ? (new AdmissionBill())->locationFor($stay) : \App\BusinessLocation::where('business_id', $r->business_id)->orderBy('id')->value('id');
                if ($location_id) {
                    $t = (new HospitalBillingUtil())->chargePatientFee(['business_id' => $r->business_id, 'contact_id' => $r->contact_id, 'amount' => $fee, 'charge_type' => 'blood',
                        'description' => __('blood.p_'.$i->bag->product).' '.$i->bag->blood_group.' · '.$i->bag->number.' · '.$r->ref_no, 'location_id' => $location_id, 'visit_id' => optional($stay)->visit_id ?: $r->visit_id,
                        'admission_id' => optional($stay)->id, 'created_by' => $user_id, 'reference_type' => 'blood_issue']);
                    $i->update(['transaction_id' => optional($t)->id]);
                }
            }
            self::settle($i->request);

            return $i;
        });
    }

    /**
     * It comes back without having been started. Still cold and quickly: the stock; else it is thrown away. It leaves the
     * bill, unless it was paid already (then the cash desk gives the money back). Returns what to say about the money.
     */
    public static function takeBack(BloodIssue $i, array $in, $user_id): ?string
    {
        return DB::transaction(function () use ($i, $in, $user_id) {
            $i = BloodIssue::lockForUpdate()->with(['bag', 'request'])->findOrFail($i->id);
            if ($i->status !== 'out') {
                throw new Stop(__($i->started_at ? 'blood.e_started' : 'blood.e_not_out'));
            }
            $err = [];
            if (! in_array($in['cold'] ?? '', ['yes', 'no'], true)) {
                $err['cold'] = __('theatre.e_answer');
            }
            $why = BloodBank::text($in, 'back_why', 190);
            if (mb_strlen((string) $why) < 3) {
                $err['back_why'] = __('theatre.e_why_words');
            }
            if ($err) {
                throw Stop::items($err);
            }
            $cold = $in['cold'] === 'yes';
            $money = self::offTheBill($i);
            $i->update(['status' => 'back', 'back_at' => now(), 'back_by' => $user_id, 'back_why' => $why]);
            $i->bag->update($cold && ! $i->bag->past ? ['status' => 'free'] : ['status' => 'thrown', 'thrown_why' => $cold ? 'past' : 'warm', 'thrown_note' => $why, 'thrown_at' => now(), 'thrown_by' => $user_id]);
            self::settle($i->request);

            return $money;
        });
    }

    private static function offTheBill(BloodIssue $i): ?string
    {
        $t = $i->transaction_id ? \App\Transaction::where('business_id', $i->business_id)->find($i->transaction_id) : null;
        if (! $t) {
            return null;
        }
        $paid = (float) $t->payment_lines()->sum('amount') - ClinicInsurance::legacyInsurerPaid($t->id);
        if ($paid > 0.0001 || ClinicInsurance::voidBlocker($t->id)) {
            return __('blood.money_back', ['invoice' => $t->invoice_no]);
        }
        $res = ClinicInsurance::voidFor($i->business_id, $t->id);
        $res = $res === true ? (new TransactionUtil())->deleteSale($i->business_id, $t->id) : $res;
        if (isset($res['success']) && ! $res['success']) {
            return __('blood.money_back', ['invoice' => $t->invoice_no]);
        }
        \App\VisitCharge::where('business_id', $i->business_id)->where('reference_id', $t->id)->get()->each->delete();
        $i->update(['transaction_id' => null]);

        return null;
    }

    // ------------------------------------------------------------------ at the bedside

    /** Two people check, the signs are taken, it starts. */
    public static function start(BloodIssue $i, array $in, $user_id, $sure = false): BloodIssue
    {
        return DB::transaction(function () use ($i, $in, $user_id, $sure) {
            $i = BloodIssue::lockForUpdate()->with(['bag', 'request.patient.patientDetails'])->findOrFail($i->id);
            if ($i->status !== 'out') {
                throw new Stop(__($i->started_at ? 'blood.e_started' : 'blood.e_not_out'));
            }
            $err = $c = [];
            $no = [];
            foreach (self::CHECKS as $k) {
                $v = $in['c'][$k] ?? '';
                if (! in_array($v, ['yes', 'no'], true)) {
                    $err['c_'.$k] = __('theatre.e_answer');
                } elseif ($v === 'no') {
                    $no[] = __('blood.n_'.$k);
                }
                $c[$k] = $v;
            }
            if (! in_array($in['c']['agree'] ?? '', ['yes', 'urgent', 'no'], true)) {
                $err['c_agree'] = __('theatre.e_answer');
            } elseif ($in['c']['agree'] === 'no') {
                $no[] = __('blood.n_agree');
            }
            $c['agree'] = $in['c']['agree'] ?? '';
            if ($no && ! $err) {
                throw new Stop(__('blood.e_do_not_start', ['why' => implode(' ', $no)]));
            }
            try {
                $v = TheatreSafety::readVitals($in);
            } catch (Stop $e) {
                $err += $e->items;
                $v = [];
            }
            foreach (['temperature', 'pulse'] as $k) {
                if (! isset($v[$k]) && ! isset($err[$k])) {
                    $err[$k] = __('blood.e_measure');
                }
            }
            if ($err) {
                throw Stop::items($err);
            }
            $at = TheatreSafety::time($in['at'] ?? null);
            if ($at->copy()->second(59)->lt($i->out_at)) {
                throw new Stop(__('blood.e_before_out', ['time' => $i->out_at->format('d/m H:i')]));
            }
            $second = ! empty($in['second_id']) && (int) $in['second_id'] !== (int) $user_id ? \App\User::where('business_id', $i->business_id)->where('id', (int) $in['second_id'])->value('id') : null;
            $name = $second ? null : BloodBank::text($in, 'second_name', 150);
            $ask = [];
            if (! $second && mb_strlen((string) $name) < 3) {
                $ask[] = __('blood.q_alone');
                $name = null;
            }
            if ($i->out_at->diffInMinutes($at) > self::WARM) {
                $ask[] = __('blood.q_warm', ['time' => TheatreSafety::minutes($i->out_at->diffInMinutes($at))]);
            }
            if ($v['temperature'] >= 38) {
                $ask[] = __('blood.q_fever', ['n' => $v['temperature'] + 0]);
            }
            $bad = BloodIssue::where('business_id', $i->business_id)->where('contact_id', $i->contact_id)->where('id', '!=', $i->id)->whereNotNull('reaction_at')->with('bag')->orderByDesc('reaction_at')->first();
            if ($bad) {
                $ask[] = __('blood.q_reacted', ['date' => $bad->reaction_at->format('d/m/Y H:i'), 'n' => $bad->bag->number, 'signs' => implode(', ', array_map(fn ($s) => __('blood.s_'.$s), (array) $bad->signs))]);
            }
            if (WardCare::danger($x = (object) ($v + array_fill_keys(array_keys(TheatreSafety::VITALS), null)), VisitChecks::ageOf($i->contact_id)) && $i->request->urgency !== 'now') {
                $ask[] = __('theatre.q_vitals', ['v' => WardCare::vitalsLine($x)]);
            }
            $why = mb_substr(trim((string) ($in['why'] ?? '')), 0, 190);
            if ($ask && (! $sure || mb_strlen($why) < 3)) {
                throw Stop::ask($ask, true);
            }
            $i->update(['status' => 'running', 'started_at' => $at, 'started_by' => $user_id, 'second_id' => $second, 'second_name' => $name, 'checks' => $c, 'start_why' => $ask ? $why : null]);
            self::keep($i, $v, $at, $user_id);

            return $i;
        });
    }

    /** A line of signs, on the sheet of the blood and on the ward's chart, so that nobody writes them twice. */
    private static function keep(BloodIssue $i, array $v, Carbon $at, $user_id): BloodReading
    {
        $r = BloodReading::create($v + ['business_id' => $i->business_id, 'request_id' => $i->request_id, 'issue_id' => $i->id, 'taken_at' => $at, 'recorded_by' => $user_id]);
        $stay = WardCare::activeAdmission($i->business_id, $i->contact_id);
        if ($stay) {
            NursingVital::updateOrCreate(['admission_id' => $stay->id, 'observed_at' => $at, 'notes' => __('blood.vitals_note', ['n' => $i->bag->number])], $v + ['business_id' => $i->business_id, 'contact_id' => $i->contact_id, 'recorded_by' => $user_id]);
        }

        return $r;
    }

    /** Signs while it runs (or in the day after). Returns what they warn about, or null. */
    public static function reading(BloodIssue $i, array $in, $user_id): ?string
    {
        if (! $i->started_at || ($i->ended_at && $i->ended_at->lt(now()->subDay()))) {
            throw new Stop(__('blood.e_not_running'));
        }
        $v = TheatreSafety::readVitals($in);
        if (! $v) {
            throw new Stop(__('theatre.e_empty'));
        }
        $at = TheatreSafety::time($in['at'] ?? null);
        if ($at->copy()->second(59)->lt($i->started_at)) {
            throw new Stop(__('theatre.e_before', ['time' => $i->started_at->format('d/m H:i')]));
        }
        DB::transaction(fn () => self::keep($i, $v, $at, $user_id));

        return self::warning($i->load('readings'));
    }

    /** What the signs say against the first ones: a rise of one degree, or dangerous signs. */
    public static function warning(BloodIssue $i): ?string
    {
        $l = $i->readings->sortBy('taken_at')->values();
        $last = $l->last();
        if ($l->count() < 2 || $i->reaction_at) {
            return null;
        }
        $first = $l->first();
        if ($first->temperature && $last->temperature && $last->temperature >= 37.8 && $last->temperature - $first->temperature >= 1) {
            return __('blood.w_temp', ['from' => $first->temperature, 'to' => $last->temperature]);
        }
        if (WardCare::danger($last, $age = VisitChecks::ageOf($i->contact_id)) && ! WardCare::danger($first, $age)) {
            return __('blood.w_signs', ['v' => WardCare::vitalsLine($last)]);
        }

        return null;
    }

    /** When are the next signs due? null = it does not run. */
    public static function nextReading(BloodIssue $i): ?Carbon
    {
        if ($i->status !== 'running') {
            return null;
        }
        $after = $i->readings->filter(fn ($r) => $r->taken_at->gt($i->started_at->copy()->addMinutes(4)))->max('taken_at');

        return $after ? $after->copy()->addMinutes(self::EVERY) : $i->started_at->copy()->addMinutes(self::FIRST);
    }

    public static function end(BloodIssue $i, array $in, $user_id, $sure = false): BloodIssue
    {
        return DB::transaction(function () use ($i, $in, $user_id, $sure) {
            $i = BloodIssue::lockForUpdate()->with('bag')->findOrFail($i->id);
            if ($i->status !== 'running') {
                throw new Stop(__($i->ended_at ? 'blood.e_ended' : 'blood.e_not_running'));
            }
            $err = [];
            $how = in_array($in['how'] ?? '', ['done', 'stopped'], true) ? $in['how'] : null;
            if (! $how) {
                $err['how'] = __('theatre.e_answer');
            }
            $stop = BloodBank::text($in, 'stop_why', 190);
            if ($how === 'stopped' && mb_strlen((string) $stop) < 3) {
                $err['stop_why'] = __('theatre.e_why_words');
            }
            $ml = BloodBank::number($in, 'ml', 0, 1000, $err);
            if ($how === 'stopped' && $ml === null && ! isset($err['ml'])) {
                $err['ml'] = __('blood.e_ml');
            }
            try {
                $v = TheatreSafety::readVitals($in);
            } catch (Stop $e) {
                $err += $e->items;
                $v = [];
            }
            if ($err) {
                throw Stop::items($err);
            }
            $at = TheatreSafety::time($in['at'] ?? null);
            if ($at->copy()->second(59)->lt($i->started_at)) {
                throw new Stop(__('theatre.e_before', ['time' => $i->started_at->format('d/m H:i')]));
            }
            $ask = [];
            if ($how === 'done' && $i->started_at->diffInMinutes($at) < 20) {
                $ask[] = __('blood.q_fast', ['time' => TheatreSafety::minutes($i->started_at->diffInMinutes($at))]);
            }
            if (! $v) {
                $ask[] = __('blood.q_no_signs');
            }
            if ($ask && ! $sure) {
                throw Stop::ask($ask);
            }
            $i->update(['status' => $how, 'ended_at' => $at, 'ended_by' => $user_id, 'ml' => $ml ?? $i->bag->volume, 'stop_why' => $how === 'stopped' ? $stop : null]);
            $i->bag->update(['status' => 'used']);
            if ($v) {
                self::keep($i, $v, $at, $user_id);
            }

            return $i;
        });
    }

    /** Something goes wrong, while it runs or in the week after: the doctor and the blood bank know at once. */
    public static function reaction(BloodIssue $i, array $in, $user_id): BloodIssue
    {
        return DB::transaction(function () use ($i, $in, $user_id) {
            $i = BloodIssue::lockForUpdate()->with(['bag', 'request'])->findOrFail($i->id);
            if (! $i->started_at || ($i->ended_at && $i->ended_at->lt(now()->subDays(14)))) {
                throw new Stop(__('blood.e_not_running'));
            }
            $err = [];
            $signs = array_values(array_intersect(self::SIGNS, (array) ($in['signs'] ?? [])));
            if (! $signs) {
                $err['signs'] = __('blood.e_signs');
            }
            $done = BloodBank::text($in, 'reaction_done', 1000);
            if (in_array('other', $signs, true) && mb_strlen((string) $done) < 3) {
                $err['reaction_done'] = __('blood.e_other_sign');
            }
            $sev = in_array($in['severity'] ?? '', ['mild', 'serious'], true) ? $in['severity'] : null;
            if (! $sev) {
                $err['severity'] = __('theatre.e_answer');
            }
            $stopped = $i->status === 'running' ? ($in['stopped'] ?? '') : 'yes';
            if (! in_array($stopped, ['yes', 'no'], true)) {
                $err['stopped'] = __('theatre.e_answer');
            }
            $grave = array_intersect($signs, self::GRAVE);
            if ($grave) {
                $sev = 'serious';
            }
            if ($stopped === 'no' && $sev === 'serious' && ! isset($err['stopped'])) {
                $err['stopped'] = __('blood.e_must_stop');
            }
            try {
                $v = TheatreSafety::readVitals($in);
            } catch (Stop $e) {
                $err += $e->items;
                $v = [];
            }
            if ($err) {
                throw Stop::items($err);
            }
            $at = TheatreSafety::time($in['at'] ?? null);
            if ($at->copy()->second(59)->lt($i->started_at)) {
                throw new Stop(__('theatre.e_before', ['time' => $i->started_at->format('d/m H:i')]));
            }
            if ($v) {
                self::keep($i, $v, $at, $user_id);
            }
            $i->update(['signs' => array_values(array_unique(array_merge((array) $i->signs, $signs))), 'severity' => $i->severity === 'serious' ? 'serious' : $sev, 'reaction_at' => $i->reaction_at ?: $at, 'reaction_by' => $i->reaction_by ?: $user_id,
                'reaction_done' => mb_substr(trim($i->reaction_done."\n".$done), 0, 1000) ?: null]
                + ($i->status === 'running' && $stopped === 'yes' ? ['status' => 'stopped', 'ended_at' => $at, 'ended_by' => $user_id, 'stop_why' => __('blood.reaction')] : []));
            if ($i->status === 'stopped') {
                $i->bag->update(['status' => 'used']);
            }

            return $i;
        });
    }

    /** What the blood bank found after a reaction. */
    public static function finding(BloodIssue $i, $text, $user_id): void
    {
        $text = trim((string) $text);
        if (! $i->reaction_at) {
            throw new Stop(__('blood.e_no_reaction'));
        }
        if (mb_strlen($text) < 3) {
            throw new Stop(__('theatre.e_why_words'));
        }
        $i->update(['finding' => mb_substr($text, 0, 1000), 'finding_by' => $user_id, 'finding_at' => now()]);
    }

    // ------------------------------------------------------------------ lists, and who is told

    /** Open requests, the most pressing first. */
    public static function waiting($business_id)
    {
        $rank = ['now' => 0, 'urgent' => 1, 'planned' => 2];

        return BloodRequest::forBusiness($business_id)->where('status', 'open')->with(['patient.patientDetails', 'admission.ward', 'issues', 'by', 'operation'])->get()
            ->sortBy(fn ($r) => [$rank[$r->urgency] ?? 2, $r->urgency === 'planned' ? $r->needed_at->timestamp : $r->created_at->timestamp])->values();
    }

    /** For the stay, the patient and the operation: what is open, what runs, and the latest. */
    public static function ofPatient($business_id, $contact_id, $days = 3)
    {
        return BloodRequest::forBusiness($business_id)->where('contact_id', $contact_id)->with(['issues.bag', 'issues.readings', 'operation'])
            ->where(fn ($q) => $q->where('status', 'open')->orWhereHas('issues', fn ($i) => $i->whereIn('status', ['out', 'running']))->orWhere('created_at', '>=', now()->subDays($days)))
            ->orderByDesc('id')->get();
    }

    /** For the blood bank: what is asked and not served yet, then the bags to test. */
    public static function forBank($business_id): array
    {
        if (! BloodBank::on($business_id)) {
            return [];
        }
        $out = [];
        foreach (self::waiting($business_id) as $r) {
            $c = self::count($r);
            if (! $c['left'] || count($out) >= 6 || ($r->urgency === 'planned' && $r->needed_at->gt(now()->addDay()))) {
                continue;
            }
            $out[] = ['key' => 'bld'.$r->id.'-'.$c['left'], 'urgent' => $r->urgency !== 'planned', 'title' => __('blood.al_asked', ['name' => optional($r->patient)->name]), 'url' => url('blood-bank/requests/'.$r->id),
                'sub' => implode(' · ', array_filter([__('blood.urg_'.$r->urgency), trans_choice('blood.bags', $c['left'], ['n' => $c['left']]), __('blood.p_'.$r->product), $r->patient_group, optional(optional($r->admission)->ward)->name, $r->created_at->format($r->created_at->isToday() ? 'H:i' : 'd/m H:i')]))];
        }

        return $out;
    }

    /** For the ward: blood ready to collect, blood out and not started, signs due, a transfusion too long. */
    public static function forWard($business_id, $user): array
    {
        if (! BloodBank::on($business_id)) {
            return [];
        }
        $ward = $user->clinic_ward_id ? (int) $user->clinic_ward_id : null;
        $out = [];
        $l = BloodIssue::forBusiness($business_id)->whereIn('status', ['held', 'out', 'running'])->with(['patient', 'bag', 'readings', 'request.admission.ward'])
            ->when($ward, fn ($q) => $q->whereHas('request.admission', fn ($a) => $a->where('ward_id', $ward)))->orderBy('matched_at')->limit(30)->get();
        foreach ($l as $i) {
            $where = optional(optional($i->request->admission)->ward)->name;
            $one = null;
            if ($i->status === 'running') {
                $next = self::nextReading($i);
                $ran = $i->started_at->diffInMinutes(now());
                if ($ran >= self::LONG) {
                    $one = ['blood.al_long', TheatreSafety::minutes($ran), true, 'L'];
                } elseif ($next->lte(now()->addMinutes(2))) {
                    $one = ['blood.al_signs', __('theatre.since', ['time' => $i->started_at->format('H:i')]), true, $next->format('dHi')];
                }
            } elseif ($i->status === 'out' && $i->out_at->lt(now()->subMinutes(20)) && $i->out_at->gt(now()->subDay())) {
                $one = ['blood.al_start', __('blood.al_out_since', ['time' => $i->out_at->format('H:i')]), true, 'S'];
            } elseif ($i->status === 'held' && $i->request->status === 'open' && ($i->request->urgency !== 'planned' || $i->request->needed_at->lt(now()->addHours(3)))) {
                $one = ['blood.al_ready', $i->bag->blood_group.' · '.$i->bag->number, false, 'R'];
            }
            if ($one && count($out) < 6) {
                $out[] = ['key' => 'blw'.$i->id.$one[3], 'urgent' => $one[2], 'title' => __($one[0], ['name' => optional($i->patient)->name]), 'sub' => implode(' · ', array_filter([$one[1], $where])), 'url' => url('blood-bank/requests/'.$i->request_id)];
            }
        }

        return $out;
    }

    /** For the doctor: a reaction; a request that ended for lack of blood (shape of WardCare::forDoctor). */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! BloodBank::on($business_id)) {
            return [];
        }
        $out = [];
        $mine = fn ($q) => $q->where('requested_by', $user_id)->orWhereHas('admission', fn ($a) => $a->where('status', 'active')->where('admitting_doctor_id', $user_id));
        foreach (BloodIssue::forBusiness($business_id)->where('reaction_at', '>=', now()->subHours(48))->whereHas('request', fn ($q) => $q->where($mine))->with(['patient', 'bag'])->orderByDesc('reaction_at')->limit(5)->get() as $i) {
            if (! isset($seen['blr'.$i->id])) {
                $out[] = ['key' => 'blr'.$i->id, 'kind' => 'vitals', 'urgent' => true, 'icon' => 'fa-tint', 'title' => __('blood.al_reaction', ['name' => optional($i->patient)->name]),
                    'sub' => implode(', ', array_map(fn ($s) => __('blood.s_'.$s), (array) $i->signs)).' · '.$i->reaction_at->format('H:i')];
            }
        }
        foreach (BloodRequest::forBusiness($business_id)->where('status', 'cancelled')->where('closed_at', '>=', now()->subHours(24))->where('closed_by', '!=', $user_id)->where($mine)->with('patient')->limit(4)->get() as $r) {
            if (! isset($seen['blc'.$r->id])) {
                $out[] = ['key' => 'blc'.$r->id, 'kind' => 'result', 'urgent' => $r->cancel_reason === 'no_blood', 'icon' => 'fa-tint', 'title' => __('blood.al_cancelled', ['name' => optional($r->patient)->name]),
                    'sub' => __('blood.c_'.$r->cancel_reason).' · '.$r->closed_at->format('H:i')];
            }
        }

        return $out;
    }
}
