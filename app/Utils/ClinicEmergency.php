<?php

namespace App\Utils;

use App\Contact;
use App\PatientDetail;
use App\Visit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: emergency arrivals.
 *
 * An emergency is a visit of type 'emergency' with a triage level (1 red immediate, 2 orange very urgent,
 * 3 yellow urgent, 4 green standard). It is treated first and paid after: its fee is billed at once, and the
 * clinic's pay-first rule never holds it back (ClinicQueue::payGateBlocks). It goes to the top of the doctor
 * queue by colour (ClinicQueue::orderKey); one without a doctor is in every doctor's queue, and the doctor who
 * calls it in takes it. A patient who cannot be identified gets a file at once (is_unidentified) and is
 * identified later on the patient file.
 */
class ClinicEmergency
{
    const LEVELS = [1, 2, 3, 4];

    const COLOURS = [1 => '#b42318', 2 => '#c4320a', 3 => '#a15c07', 4 => '#067647'];

    const BG = [1 => '#fee4e2', 2 => '#ffead5', 3 => '#fef0c7', 4 => '#dcfae6'];

    const ARRIVALS = ['walk_in', 'moto', 'car', 'ambulance', 'police', 'referred', 'other'];

    public static function label($level)
    {
        return in_array((int) $level, self::LEVELS, true) ? __('emergency.triage_short_'.(int) $level) : '';
    }

    public static function isEmergency($visit)
    {
        return $visit && $visit->type === 'emergency';
    }

    /** The emergency fee: the clinic's setting, else the doctor's (or the clinic's) consultation price. */
    public static function fee($business_id, $doctor_id)
    {
        $set = (float) ClinicSettings::get($business_id, 'emergency_fee');

        return $set > 0 ? $set : (float) ClinicFees::price($business_id, $doctor_id, null);
    }

    /**
     * Registers an arrival. $in: contact_id | unknown (sex M/F/U, age, description); triage_level, complaint,
     * arrival_mode, doctor_id, location_id, vitals_* .
     *
     * @return Visit
     */
    public static function register($business_id, array $in, $user_id)
    {
        $level = (int) ($in['triage_level'] ?? 0);
        if (! in_array($level, self::LEVELS, true)) {
            throw new AdmissionBillException(__('emergency.err_triage'));
        }

        return DB::transaction(function () use ($business_id, $in, $user_id, $level) {
            $patient = null;
            if (! empty($in['unknown'])) {
                $sex = in_array($in['sex'] ?? '', ['M', 'F'], true) ? $in['sex'] : null;
                if (! $sex && ($in['sex'] ?? '') !== 'U') {
                    throw new AdmissionBillException(__('emergency.err_unknown'));
                }
                $patient = self::unidentifiedPatient($business_id, $sex, $in['age'] ?? null, $in['description'] ?? null, $user_id);
            } elseif (! empty($in['contact_id'])) {
                $patient = Contact::where('business_id', $business_id)->onlyPatients()->find($in['contact_id']);
            }
            if (! $patient) {
                throw new AdmissionBillException(__('emergency.err_patient'));
            }

            $doctors = ClinicQueue::doctors($business_id);
            $doctor_id = ! empty($in['doctor_id']) && isset($doctors[(int) $in['doctor_id']]) ? (int) $in['doctor_id'] : null;
            $today = Carbon::today()->toDateString();
            $fields = [
                'type' => 'emergency',
                'triage_level' => $level, 'triage_at' => now(), 'triage_by' => $user_id,
                'chief_complaint' => mb_substr(trim((string) ($in['complaint'] ?? '')), 0, 250) ?: null,
                'arrival_mode' => in_array($in['arrival_mode'] ?? '', self::ARRIVALS, true) ? $in['arrival_mode'] : null,
                // treated first, paid after
                'pay_override_by' => $user_id, 'pay_override_at' => now(),
            ];
            foreach (Visit::VITALS as $k) {
                if (isset($in[$k]) && $in[$k] !== '' && is_numeric(str_replace(',', '.', $in[$k]))) {
                    $fields[$k] = (float) str_replace(',', '.', $in[$k]);
                }
            }
            if (count(array_intersect_key($fields, array_flip(Visit::VITALS)))) {
                $fields['vitals_taken_by'] = $user_id;
                $fields['vitals_taken_at'] = now();
            }

            // already checked in today (in the waiting room): it becomes the emergency, not a second visit
            $visit = ClinicQueue::activeCheckIn($business_id, $patient->id, $today);
            if ($visit) {
                if ($doctor_id) {
                    $fields['doctor_id'] = $doctor_id;
                }
                // PosInnova: here for a procedure only, now an emergency: the doctor consults, at the price of an emergency
                $was_only = $visit->procedureOnly();
                $visit->fill($fields + ($was_only ? ['purpose' => null] : []));
                $visit->save();
                if ($was_only && ! $visit->fee_transaction_id) {
                    self::billFee($visit, $user_id);
                }

                return $visit;
            }

            $location_id = ! empty($in['location_id']) ? (int) $in['location_id'] : \App\BusinessLocation::where('business_id', $business_id)->orderBy('id')->value('id');
            $util = new Util();
            $ref_count = $util->setAndGetReferenceCount('visit', $business_id);
            $visit = Visit::create($fields + [
                'business_id' => $business_id, 'contact_id' => $patient->id, 'location_id' => $location_id,
                'doctor_id' => $doctor_id, 'queue_no' => ClinicQueue::nextQueueNo($business_id, $today),
                'queue_status' => 'waiting', 'checked_in_at' => now(), 'status' => 'open', 'visit_date' => $today,
                'ref_no' => $util->generateReferenceNumber('visit', $ref_count, $business_id, 'VIS-'), 'opened_by' => $user_id,
            ]);

            self::billFee($visit, $user_id);

            return $visit;
        });
    }

    /** The emergency's fee on the bill, when the clinic asks one. */
    private static function billFee(Visit $visit, $user_id): void
    {
        $fee = self::fee($visit->business_id, $visit->doctor_id);
        if ($fee <= 0 || ! $visit->location_id) {
            return;
        }
        $doctor_name = $visit->doctor_id ? (ClinicQueue::doctors($visit->business_id)[$visit->doctor_id] ?? null) : null;
        $tx = (new HospitalBillingUtil())->chargePatientFee([
            'business_id' => $visit->business_id, 'contact_id' => $visit->contact_id, 'amount' => $fee,
            'charge_type' => 'consultation',
            'description' => implode(' · ', array_filter([__('emergency.fee_line'), $doctor_name, $visit->ref_no])),
            'location_id' => $visit->location_id, 'visit_id' => $visit->id, 'created_by' => $user_id, 'reference_type' => 'visit',
        ]);
        if ($tx) {
            $visit->fee_transaction_id = $tx->id;
            $visit->save();
        }
    }

    /** A patient who cannot be identified: a file now ("Unidentified male, about 30"), identified later. */
    /**
     * PosInnova: the same unknown person registered twice? An unidentified patient of the same sex and about the same
     * age (7 years either way, or no age on either) brought in during the last two hours and still in care. Two staff
     * (the gate, reception, a nurse) registering one arrival made two files, two queue lines and two fees.
     * Returns the earlier emergency visit, or null.
     */
    public static function possibleDuplicate($business_id, $sex, $age)
    {
        $age = is_numeric($age) ? (int) $age : null;
        $rows = Visit::forBusiness($business_id)->where('type', 'emergency')->where('status', 'open')
            ->whereIn('queue_status', ['waiting', 'with_doctor'])
            ->where('created_at', '>=', Carbon::now()->subHours(2))
            ->whereHas('patient.patientDetails', fn ($q) => $q->where('is_unidentified', 1)->whereNull('identified_at')
                ->where(fn ($w) => $sex ? $w->where('sex', $sex) : $w->whereNull('sex')))
            ->with('patient.patientDetails')->orderByDesc('id')->get();
        foreach ($rows as $v) {
            $dob = optional($v->patient->patientDetails)->date_of_birth;
            $their = $dob ? Carbon::parse($dob)->age : null;
            if ($age === null || $their === null || abs($their - $age) <= 7) {
                return $v;
            }
        }

        return null;
    }

    public static function unknownName($sex, $age)
    {
        $sex_label = mb_strtolower(__('emergency.sex_'.strtolower($sex ?: 'U')));
        $name = $age !== null ? __('emergency.unknown_name', ['sex' => $sex_label, 'age' => $age]) : __('emergency.unknown_name_noage', ['sex' => $sex_label]);

        return mb_strtoupper(mb_substr($name, 0, 1)).mb_substr($name, 1);
    }

    public static function unidentifiedPatient($business_id, $sex, $age, $description, $user_id)
    {
        $age = is_numeric($age) ? max(0, min(120, (int) $age)) : null;
        $name = self::unknownName($sex, $age);
        $out = (new ContactUtil())->createNewContact([
            'type' => 'customer', 'is_patient' => 1, 'contact_type' => 'individual', 'business_id' => $business_id,
            'created_by' => $user_id, 'name' => $name, 'first_name' => $name, 'mobile' => '-',
        ]);
        $contact = $out['data'];
        PatientDetail::create([
            'contact_id' => $contact->id, 'business_id' => $business_id,
            'file_number' => PatientDetail::generateFileNumber($business_id),
            'sex' => $sex ?: null,
            'date_of_birth' => $age !== null ? Carbon::today()->subYears($age)->startOfYear()->toDateString() : null,
            'dob_estimated' => $age !== null ? 1 : 0,
            'is_unidentified' => 1,
            'unidentified_note' => $description ? mb_substr(trim($description), 0, 250) : null,
        ]);

        return $contact;
    }
}
