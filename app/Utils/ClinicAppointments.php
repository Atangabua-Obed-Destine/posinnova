<?php

namespace App\Utils;

use App\ClinicAppointment;
use App\ClinicDoctorDayOff;
use App\ClinicDoctorHour;
use App\Contact;
use App\PatientDetail;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova clinic: appointments.
 *
 * Each doctor has hours (ClinicDoctorHour; which days: VisitingDays) cut into fixed slots; a day
 * off removes the day. A slot is held by at most one open appointment, which
 * the database enforces (clinic_appointments.slot_key is unique and cleared
 * when a booking is cancelled or declined). Patients ask from the portal
 * (status requested) and reception confirms; reception can book directly
 * (confirmed). Nothing is charged at booking: the check-in bills as usual.
 * Reminders are WhatsApp links the receptionist opens (no SMS gateway).
 */
class ClinicAppointments
{
    const MAX_OPEN_PER_PATIENT = 3;

    /** Open online requests one phone number may hold for its whole family. */
    const MAX_OPEN_PER_NUMBER = 8;

    public static function enabled($business_id)
    {
        return (bool) ClinicSettings::get($business_id, 'appointments_enabled');
    }

    public static function portalBooking($business_id)
    {
        return self::enabled($business_id) && (bool) ClinicSettings::get($business_id, 'appointments_portal');
    }

    /**
     * Doctors who have consulting hours: [user_id => name].
     */
    public static function doctorsWithHours($business_id)
    {
        $with_hours = ClinicDoctorHour::forBusiness($business_id)->distinct()->pluck('user_id')->all();

        return array_intersect_key(ClinicQueue::doctors($business_id), array_flip($with_hours));
    }

    /**
     * What a user may do with appointments:
     *  - see_all / manage_all: appointment.view|manage, every doctor's column;
     *  - own: the user's id when they are a doctor who may see and act on their
     *    own appointments (appointment.manage_own), else null;
     *  - see: may open the diary at all;
     *  - mine_first: a doctor who does not work the front desk starts on their
     *    own column (the same rule as their home page counts);
     *  - schedule_all / schedule_own: hours and days off of every doctor, or of
     *    themselves only (clinic_schedule.manage_own).
     * Admins pass every permission check but are doctors only when ticked in
     * Clinic settings.
     */
    public static function access($business_id, $user)
    {
        // once per request (the doctor list checks every user's role)
        $key = 'clinic_appt_access_'.$business_id.'_'.$user->id;
        if (request()->attributes->has($key)) {
            return request()->attributes->get($key);
        }
        $is_doctor = isset(ClinicQueue::doctors($business_id)[$user->id]);
        $see_all = $user->can('appointment.view') || $user->can('appointment.manage');
        $own = $is_doctor && ($user->can('appointment.manage_own') || $user->can('appointment.manage')) ? (int) $user->id : null;

        $access = [
            'is_doctor' => $is_doctor,
            'see_all' => $see_all,
            'manage_all' => $user->can('appointment.manage'),
            'own' => $own,
            'see' => $see_all || $own !== null,
            'mine_first' => $is_doctor && ! $user->can('visit.create'),
            'schedule_all' => $user->can('clinic_schedule.manage'),
            'schedule_own' => $is_doctor && $user->can('clinic_schedule.manage_own') ? (int) $user->id : null,
        ];
        request()->attributes->set($key, $access);

        return $access;
    }

    /** May the user book / confirm / cancel / move appointments of this doctor? */
    public static function mayManage(array $access, $doctor_id)
    {
        return $access['manage_all'] || ($access['own'] !== null && (int) $doctor_id === $access['own']);
    }

    /** May the user change this doctor's hours and days off? */
    public static function maySchedule(array $access, $doctor_id)
    {
        return $access['schedule_all'] || ($access['schedule_own'] !== null && (int) $doctor_id === $access['schedule_own']);
    }

    public static function slotKey($doctor_id, $date, $start)
    {
        return $doctor_id.'-'.Carbon::parse($date)->toDateString().'-'.substr($start, 0, 5);
    }

    public static function isDayOff($business_id, $doctor_id, $date)
    {
        return ClinicDoctorDayOff::forBusiness($business_id)->where('user_id', $doctor_id)
            ->whereDate('date', Carbon::parse($date)->toDateString())->exists();
    }

    /**
     * The most appointments a doctor takes in a day: the doctor's own override
     * if set, otherwise the clinic-wide default. 0 means no limit.
     */
    public static function dailyCap($business_id, $doctor_id)
    {
        $caps = (array) ClinicSettings::get($business_id, 'appointments_doctor_caps');
        $own = (int) ($caps[(int) $doctor_id] ?? 0);

        return $own > 0 ? $own : (int) ClinicSettings::get($business_id, 'appointments_daily_cap');
    }

    /**
     * Is there still room in the doctor's day? True when there is no cap, or the
     * open (requested + confirmed) appointments already holding a slot that day
     * are fewer than the cap. Blocks online booking only; reception may override.
     */
    public static function dayHasRoom($business_id, $doctor_id, $date)
    {
        $cap = self::dailyCap($business_id, $doctor_id);
        if ($cap <= 0) {
            return true;
        }
        $date = Carbon::parse($date)->toDateString();
        $taken = ClinicAppointment::forBusiness($business_id)->open()
            ->where('doctor_id', $doctor_id)->whereDate('date', $date)
            ->whereNotNull('slot_key')->count();

        return $taken < $cap;
    }

    /**
     * The pending booking requests this user should be loudly alerted about, and
     * whether they are an audience for the alert at all. Honours the clinic's
     * appointments_approval setting (reception | doctor | both): the front desk
     * sees every doctor's requests, a doctor sees their own. Shared by the poll
     * endpoint and the on-page alert bar so both agree. Returns
     * ['can' => bool, 'requests' => [...], 'manage' => bool].
     */
    public static function pendingFor($business_id, $user)
    {
        $access = self::access($business_id, $user);
        $mode = ClinicSettings::get($business_id, 'appointments_approval');
        $front_desk = $access['see_all'] || $access['manage_all'];
        $can = false;
        $scope_doctor = null;
        if (in_array($mode, ['reception', 'both'], true) && $front_desk) {
            $can = true;
        } elseif (in_array($mode, ['doctor', 'both'], true) && $access['own']) {
            $can = true;
            $scope_doctor = (int) $access['own'];
        }
        if (! $can) {
            return ['can' => false, 'requests' => [], 'manage' => false];
        }

        $q = ClinicAppointment::forBusiness($business_id)->where('status', 'requested')
            ->whereDate('date', '>=', Carbon::today()->toDateString());
        if ($scope_doctor) {
            $q->where('doctor_id', $scope_doctor);
        }
        $doctors = ClinicQueue::doctors($business_id);
        $requests = $q->with('patient')->orderBy('date')->orderBy('start_time')->limit(50)->get()
            ->map(fn ($a) => [
                'id' => $a->id,
                'patient' => $a->display_name,
                'guest' => $a->isGuest(),
                'doctor' => $doctors[$a->doctor_id] ?? '',
                'doctor_id' => (int) $a->doctor_id,
                'date' => $a->date->toDateString(),
                'date_label' => $a->date->copy()->locale(app()->getLocale())->isoFormat('ddd D MMM'),
                'start' => $a->start,
                'minutes_ago' => $a->created_at ? $a->created_at->diffInMinutes() : 0,
                'reason' => $a->reason,
            ])->values();

        return ['can' => true, 'requests' => $requests, 'manage' => (bool) $access['manage_all']];
    }

    /**
     * The doctor's slots on a date, in order:
     * [start 'H:i', end 'H:i', state free|taken|past, appointment (when taken)].
     * Empty on a day off or a day without hours. $notice_hours makes slots
     * starting sooner than that count as past (the portal's minimum notice).
     */
    public static function slots($business_id, $doctor_id, $date, $notice_hours = 0)
    {
        $date = Carbon::parse($date)->startOfDay();
        $held = ClinicAppointment::forBusiness($business_id)->where('doctor_id', $doctor_id)
            ->whereDate('date', $date->toDateString())->whereNotNull('slot_key')
            ->with(['patient.patientDetails', 'whatsappMessages'])->get()
            ->keyBy(fn ($a) => $a->start);

        // a day off (or a day without hours) offers nothing, but bookings already
        // made for it still show so reception can move or cancel them
        $blocks = self::isDayOff($business_id, $doctor_id, $date) ? collect() : VisitingDays::blocks($business_id, $doctor_id, $date);
        $cutoff = Carbon::now()->addHours((int) $notice_hours);

        $out = [];
        foreach ($blocks as $b) {
            $step = max(5, (int) $b->slot_minutes);
            $t = Carbon::parse($date->toDateString().' '.$b->start_time);
            $end = Carbon::parse($date->toDateString().' '.$b->end_time);
            while ($t->copy()->addMinutes($step)->lte($end)) {
                $start = $t->format('H:i');
                if (! isset($out[$start])) {
                    $appt = $held[$start] ?? null;
                    $out[$start] = [
                        'start' => $start,
                        'end' => $t->copy()->addMinutes($step)->format('H:i'),
                        'state' => $appt ? 'taken' : ($t->lt($cutoff) ? 'past' : 'free'),
                        'appointment' => $appt,
                    ];
                }
                $t->addMinutes($step);
            }
        }
        // a booking outside today's hours (hours changed after booking) still shows
        foreach ($held as $start => $appt) {
            if (! isset($out[$start])) {
                $out[$start] = ['start' => $start, 'end' => $appt->end, 'state' => 'taken', 'appointment' => $appt];
            }
        }
        ksort($out);

        return array_values($out);
    }

    /**
     * Books a slot.
     *
     * @return array [ClinicAppointment|null, error message|null]
     */
    public static function book($business_id, $contact_id, $doctor_id, $date, $start, $source, $user_id = null, $reason = null, $notes = null, $location_id = null)
    {
        if (! self::enabled($business_id)) {
            return [null, __('clinic.appt_disabled')];
        }
        $patient = Contact::where('business_id', $business_id)->onlyPatients()->find($contact_id);
        if (! $patient) {
            return [null, __('clinic.appt_choose_patient')];
        }
        if ($why = Deceased::refusal((int) $business_id, $patient->id)) {
            return [null, $why]; // PosInnova (safety step 4)
        }
        if (! isset(ClinicQueue::doctors($business_id)[(int) $doctor_id])) {
            return [null, __('clinic.choose_doctor')];
        }
        try {
            $date = Carbon::parse($date)->startOfDay();
        } catch (\Exception $e) {
            return [null, __('clinic.appt_bad_slot')];
        }
        $days_ahead = (int) ClinicSettings::get($business_id, 'appointments_days_ahead');
        if ($date->lt(Carbon::today()) || ($source == 'portal' && ! VisitingDays::openOnline($business_id, $doctor_id, $date))) {
            return [null, __('clinic.appt_bad_date', ['days' => $days_ahead])];
        }

        $notice = $source == 'portal' ? (int) ClinicSettings::get($business_id, 'appointments_min_notice_hours') : 0;
        $slot = collect(self::slots($business_id, $doctor_id, $date, $notice))->firstWhere('start', substr((string) $start, 0, 5));
        if (! $slot) {
            return [null, __('clinic.appt_bad_slot')];
        }
        if ($slot['state'] == 'taken') {
            return [null, __('clinic.appt_slot_taken')];
        }
        if ($slot['state'] == 'past') {
            return [null, __('clinic.appt_slot_past')];
        }

        $open = ClinicAppointment::forBusiness($business_id)->open()->where('contact_id', $patient->id)->whereDate('date', '>=', Carbon::today()->toDateString());
        if ((clone $open)->whereDate('date', $date->toDateString())->exists()) {
            // the portal speaks to the patient, reception about the patient
            return [null, __($source == 'portal' ? 'clinic.appt_portal_same_day' : 'clinic.appt_same_day')];
        }
        if (in_array($source, ['portal', 'whatsapp'], true) && (clone $open)->count() >= self::MAX_OPEN_PER_PATIENT) {
            return [null, __('clinic.appt_too_many', ['n' => self::MAX_OPEN_PER_PATIENT])];
        }
        // the daily cap holds back patients booking themselves; reception may still add one
        if (in_array($source, ['portal', 'whatsapp'], true) && ! self::dayHasRoom($business_id, $doctor_id, $date)) {
            return [null, __('clinic.appt_day_full')];
        }

        $confirmed = ! in_array($source, ['portal', 'whatsapp'], true);
        try {
            $appt = ClinicAppointment::create([
                'business_id' => $business_id,
                'contact_id' => $patient->id,
                'doctor_id' => (int) $doctor_id,
                'location_id' => $location_id ?: \App\BusinessLocation::where('business_id', $business_id)->value('id'),
                'date' => $date->toDateString(),
                'start_time' => $slot['start'].':00',
                'end_time' => $slot['end'].':00',
                'status' => $confirmed ? 'confirmed' : 'requested',
                'source' => $source,
                'slot_key' => self::slotKey($doctor_id, $date, $slot['start']),
                'reason' => $reason ? mb_substr(trim($reason), 0, 500) : null,
                'notes' => $notes ? mb_substr(trim($notes), 0, 500) : null,
                'created_by' => $user_id,
                'confirmed_at' => $confirmed ? now() : null,
                'confirmed_by' => $confirmed ? $user_id : null,
            ]);
        } catch (QueryException $e) {
            // someone else took the slot a moment ago (unique slot_key)
            if (($e->errorInfo[0] ?? '') == '23000') {
                return [null, __('clinic.appt_slot_taken')];
            }
            throw $e;
        }
        self::tellDoctor($appt, $confirmed ? 'booked' : 'request', $user_id);
        VisitingDays::booked($appt); // no longer on the waiting list of that specialist

        return [$appt, null];
    }

    /**
     * A booking from the public clinic page by someone who is not yet a patient:
     * their typed name/phone are kept on the request (contact_id null, source
     * 'public', status requested). Reception registers/links the real patient
     * when they approve it (see ensurePatient). Same slot / notice / daily-cap /
     * race rules as book(), but no Contact.
     *
     * @return array [ClinicAppointment|null, error message|null]
     */
    public static function bookGuest($business_id, $doctor_id, $date, $start, $guest_name, $guest_phone, $reason = null, $location_id = null, array $for = [])
    {
        if (! self::enabled($business_id)) {
            return [null, __('clinic.appt_booking_closed')];
        }
        $guest_name = trim((string) $guest_name);
        $guest_phone = trim((string) $guest_phone);
        if (mb_strlen($guest_name) < 2) {
            return [null, __('clinic.appt_guest_name_required')];
        }
        if (strlen(preg_replace('/\D+/', '', $guest_phone)) < 6) {
            return [null, __('clinic.appt_guest_phone_required')];
        }
        // booked for someone else (a child, a parent…): who books, how related
        $booked_by = null;
        $relationship = null;
        if (! empty($for['other'])) {
            $booked_by = trim(preg_replace('/\s+/u', ' ', (string) ($for['booked_by_name'] ?? '')));
            if (mb_strlen($booked_by) < 2) {
                return [null, __('clinic.cp_booker_required')];
            }
            $relationship = ClinicFamily::cleanRelationship($for['relationship'] ?? null) ?: 'other';
        }
        // the patient's sex and birth date (or age): what reception would ask, so the file is complete
        if ($why = PatientProfile::sexRefusal($for['sex'] ?? null)) {
            return [null, $why];
        }
        [$dob, $dob_estimated, $why] = PatientProfile::readDob([
            'dob_mode' => $for['dob_mode'] ?? 'date', 'date_of_birth' => $for['dob'] ?? null,
            'age_value' => $for['age_value'] ?? null, 'age_unit' => $for['age_unit'] ?? 'years',
        ]);
        if ($why) {
            return [null, $why];
        }
        $doctor_id = (int) $doctor_id;
        if (! isset(ClinicQueue::doctors($business_id)[$doctor_id])) {
            return [null, __('clinic.choose_doctor')];
        }
        try {
            $date = Carbon::parse($date)->startOfDay();
        } catch (\Exception $e) {
            return [null, __('clinic.appt_slot_past')];
        }
        if (! VisitingDays::openOnline($business_id, $doctor_id, $date)) {
            return [null, __('clinic.appt_slot_past')];
        }
        $notice = (int) ClinicSettings::get($business_id, 'appointments_min_notice_hours');
        $slot = collect(self::slots($business_id, $doctor_id, $date, $notice))->firstWhere('start', (string) $start);
        if (! $slot || $slot['state'] == 'taken') {
            return [null, __('clinic.appt_slot_taken')];
        }
        if ($slot['state'] == 'past') {
            return [null, __('clinic.appt_slot_past')];
        }
        if (! self::dayHasRoom($business_id, $doctor_id, $date)) {
            return [null, __('clinic.appt_day_full')];
        }
        // light anti-abuse: so many open guest requests per person, and per number
        // (a parent may book for several children from one phone)
        $tail = substr(preg_replace('/\D+/', '', $guest_phone), -9);
        if (strlen($tail) >= 8) {
            $open = ClinicAppointment::forBusiness($business_id)->open()->whereNull('contact_id')
                ->whereRaw("REPLACE(REPLACE(REPLACE(guest_phone,' ',''),'+',''),'-','') LIKE ?", ['%'.$tail])->get(['guest_name']);
            $same = $open->filter(fn ($a) => ClinicFamily::fold($a->guest_name) === ClinicFamily::fold($guest_name))->count();
            if ($same >= self::MAX_OPEN_PER_PATIENT || $open->count() >= self::MAX_OPEN_PER_NUMBER) {
                return [null, __('clinic.appt_too_many', ['n' => $same >= self::MAX_OPEN_PER_PATIENT ? self::MAX_OPEN_PER_PATIENT : self::MAX_OPEN_PER_NUMBER])];
            }
        }
        try {
            $appt = ClinicAppointment::create([
                'business_id' => $business_id,
                'contact_id' => null,
                'guest_name' => mb_substr($guest_name, 0, 150),
                'guest_phone' => mb_substr($guest_phone, 0, 40),
                'booked_by_name' => $booked_by ? mb_substr($booked_by, 0, 150) : null,
                'booked_by_relationship' => $booked_by ? $relationship : null,
                'guest_dob' => $dob,
                'guest_sex' => $for['sex'],
                'guest_dob_estimated' => $dob_estimated ? 1 : 0,
                // may the clinic answer on WhatsApp (asked on the page when it sends confirmations); null: not asked
                'guest_whatsapp' => array_key_exists('whatsapp', $for) && $for['whatsapp'] !== null ? (! empty($for['whatsapp']) ? 1 : 0) : null,
                'guest_language' => in_array($for['language'] ?? null, ['en', 'fr'], true) ? $for['language'] : null,
                'doctor_id' => $doctor_id,
                'location_id' => $location_id ?: \App\BusinessLocation::where('business_id', $business_id)->value('id'),
                'date' => $date->toDateString(),
                'start_time' => $slot['start'].':00',
                'end_time' => $slot['end'].':00',
                'status' => 'requested',
                'source' => 'public',
                'slot_key' => self::slotKey($doctor_id, $date, $slot['start']),
                'reason' => $reason ? mb_substr(trim($reason), 0, 500) : null,
                'created_by' => null,
            ]);
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? '') == '23000') {
                return [null, __('clinic.appt_slot_taken')];
            }
            throw $e;
        }
        self::tellDoctor($appt, 'request', null);

        return [$appt, null];
    }

    /**
     * Tells the doctor about one of his appointments, in the header bell / My
     * practice and on WhatsApp: booked (or confirmed for him), moved, moved to
     * another doctor, cancelled, or a request he is the one to approve. Never for
     * what the doctor did himself; requests only when the clinic routes approval
     * to doctors (otherwise "booked" follows once reception confirms). Never throws.
     */
    public static function tellDoctor(ClinicAppointment $appt, $kind, $actor_id = null, $doctor_id = null)
    {
        try {
            $doctor_id = (int) ($doctor_id ?: $appt->doctor_id);
            if (! $doctor_id || ($actor_id && (int) $actor_id === $doctor_id)) {
                return;
            }
            $bid = $appt->business_id;
            if ($kind === 'request' && ! in_array(ClinicSettings::get($bid, 'appointments_approval'), ['doctor', 'both'], true)) {
                return;
            }
            $doctor = \App\User::find($doctor_id);
            if (! $doctor || ! ClinicQueue::isDoctor($doctor, $bid)) {
                return;
            }
            $appt->loadMissing('patient');
            $doctor->notify(new \App\Notifications\ClinicAppointmentNotification($appt, $kind));
            if (in_array($kind, ['booked', 'moved', 'cancelled'], true)) {
                ClinicWhatsApp::notifyDoctorUpdate($appt, $kind, $doctor);
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Clinic: telling the doctor failed', ['appointment' => $appt->id, 'kind' => $kind, 'error' => $e->getMessage()]);
        }
    }

    /**
     * Makes sure an appointment points at a real patient. A guest request has
     * none until approved. Several patients may share the typed phone (a mother
     * and her children), so the phone alone never decides: reception's choice
     * ($choice: a patient id on that number, or 'new'), else the family member
     * whose name is the typed one, else a new patient. A new patient booked by
     * someone else gets that person as contact person, and the birth date.
     * Returns the Contact.
     */
    public static function ensurePatient(ClinicAppointment $appt, $user_id = null, $choice = null)
    {
        if ($appt->contact_id) {
            return $appt->patient;
        }
        [$contact] = self::fileFor((int) $appt->business_id, [
            'name' => trim((string) $appt->guest_name) ?: __('clinic.appt_guest'), 'phone' => trim((string) $appt->guest_phone), 'sex' => $appt->guest_sex,
            'dob' => $appt->guest_dob ? $appt->guest_dob->toDateString() : null, 'dob_estimated' => ! empty($appt->guest_dob_estimated),
            'by_name' => $appt->booked_by_name, 'by_relationship' => $appt->booked_by_relationship,
        ], $user_id, $choice);
        $appt->contact_id = $contact->id;
        $appt->save();
        self::bookingConsent($appt, $contact->id);

        return $contact;
    }

    /**
     * The file of somebody known by name, telephone, sex and birth date: the one chosen ($choice: a patient id on
     * that number, or 'new'), else the family member of that name, else a new one.
     * $g: name, phone, sex, dob, dob_estimated, by_name and by_relationship (who answers the telephone).
     *
     * @return array [Contact, bool made now]
     */
    public static function fileFor(int $business_id, array $g, $user_id = null, $choice = null): array
    {
        $sex = in_array((string) $g['sex'], ['M', 'F'], true) ? $g['sex'] : null;
        $existing = null;
        if ($choice !== 'new') {
            $members = $g['phone'] ? ClinicFamily::members($business_id, $g['phone']) : collect();
            $existing = $choice ? $members->firstWhere('id', (int) $choice) : null;
            $existing = $existing ?: ClinicFamily::match($members, $g['name']);
        }
        if ($existing) {
            // what is known fills what the file still lacks (never overwrites)
            $gaps = PatientProfile::missing($business_id, $existing->id);
            $fill = [];
            if (in_array('sex', $gaps, true) && $sex) {
                $fill['sex'] = $sex;
            }
            if (in_array('dob', $gaps, true) && $g['dob']) {
                $fill['date_of_birth'] = $g['dob'];
                $fill['dob_estimated'] = $g['dob_estimated'] ? 1 : 0;
            }
            if ($fill) {
                DB::table('patient_details')->where('business_id', $business_id)->where('contact_id', $existing->id)->update($fill + ['updated_at' => now()]);
            }

            return [$existing, false];
        }
        $by = $user_id ?: \App\Business::where('id', $business_id)->value('owner_id');
        $contact = DB::transaction(function () use ($business_id, $g, $sex, $by) {
            $c = (new ContactUtil())->createNewContact([
                'business_id' => $business_id,
                'type' => 'customer',
                'is_patient' => 1,
                'contact_type' => 'individual',
                'first_name' => mb_substr($g['name'], 0, 150),
                'name' => mb_substr($g['name'], 0, 255),
                'mobile' => mb_substr((string) $g['phone'], 0, 40),
                'created_by' => $by,
            ])['data'];
            PatientDetail::create([
                'contact_id' => $c->id,
                'business_id' => $business_id,
                'file_number' => PatientDetail::generateFileNumber($business_id),
                'date_of_birth' => $g['dob'],
                'dob_estimated' => $g['dob_estimated'] ? 1 : 0,
                'sex' => $sex,
                // somebody else answers this number for the patient
                'contact_person_name' => $g['by_name'] ? mb_substr($g['by_name'], 0, 150) : null,
                'contact_person_relationship' => $g['by_name'] ? ClinicFamily::cleanRelationship($g['by_relationship']) : null,
            ]);

            return $c;
        });

        return [$contact, true];
    }

    /**
     * Every patient gets the appointment messages on WhatsApp: the file an online booking is
     * linked to agrees (with the page's language when it has none) — except a patient who
     * replied STOP, who stays off until he asks again.
     */
    private static function bookingConsent(ClinicAppointment $appt, $contact_id)
    {
        if ($appt->guest_whatsapp === 0 || $appt->guest_whatsapp === false) {
            return;
        }
        $pd = PatientDetail::where('business_id', $appt->business_id)->where('contact_id', $contact_id)->first();
        if (! $pd || ($pd->whatsapp_opt_out_at && ! $pd->whatsapp_opt_in)) {
            return;
        }
        $pd->setWhatsappConsent(true);
        if (! $pd->whatsapp_language && in_array($appt->guest_language, ['en', 'fr'], true)) {
            $pd->whatsapp_language = $appt->guest_language;
        }
        $pd->save();
    }

    /**
     * Moves an open appointment to another free slot (same or another doctor).
     * Staff chose the new time, so a patient's request becomes confirmed, and
     * the reminder has to be sent again.
     *
     * @return array [ClinicAppointment|null, error message|null, ['doctor_id', 'date', 'start'] it came from]
     */
    public static function move(ClinicAppointment $appt, $doctor_id, $date, $start, $user_id = null)
    {
        $business_id = $appt->business_id;
        if (! self::enabled($business_id)) {
            return [null, __('clinic.appt_disabled'), null];
        }
        if (! in_array($appt->status, ClinicAppointment::OPEN)) {
            return [null, __('clinic.appt_not_open'), null];
        }
        if (! isset(ClinicQueue::doctors($business_id)[(int) $doctor_id])) {
            return [null, __('clinic.choose_doctor'), null];
        }
        try {
            $date = Carbon::parse($date)->startOfDay();
        } catch (\Exception $e) {
            return [null, __('clinic.appt_bad_slot'), null];
        }
        if ($date->lt(Carbon::today())) {
            return [null, __('clinic.appt_slot_past'), null];
        }
        $start = substr((string) $start, 0, 5);
        $slot = collect(self::slots($business_id, $doctor_id, $date))->firstWhere('start', $start);
        if (! $slot) {
            return [null, __('clinic.appt_bad_slot'), null];
        }
        if ($slot['state'] == 'taken') {
            $same = $slot['appointment'] && $slot['appointment']->id == $appt->id;

            return [null, __($same ? 'clinic.appt_move_same' : 'clinic.appt_slot_taken'), null];
        }
        if ($slot['state'] == 'past') {
            return [null, __('clinic.appt_slot_past'), null];
        }
        $other = ClinicAppointment::forBusiness($business_id)->open()->where('contact_id', $appt->contact_id)
            ->where('id', '!=', $appt->id)->whereDate('date', $date->toDateString())->exists();
        if ($other) {
            return [null, __('clinic.appt_same_day'), null];
        }

        $from = ['doctor_id' => $appt->doctor_id, 'date' => $appt->date->toDateString(), 'start' => $appt->start];
        $appt->doctor_id = (int) $doctor_id;
        $appt->date = $date->toDateString();
        $appt->start_time = $slot['start'].':00';
        $appt->end_time = $slot['end'].':00';
        $appt->slot_key = self::slotKey($doctor_id, $date, $slot['start']);
        if ($appt->status == 'requested') {
            $appt->status = 'confirmed';
            $appt->confirmed_at = now();
            $appt->confirmed_by = $user_id;
        }
        $appt->reminded_at = null;
        $appt->early_told_at = null;
        try {
            $appt->save();
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? '') == '23000') {
                return [null, __('clinic.appt_slot_taken'), null];
            }
            throw $e;
        }
        if ((int) $from['doctor_id'] !== (int) $appt->doctor_id) {
            // given to another doctor: news for both
            self::tellDoctor($appt, 'moved_away', $user_id, $from['doctor_id']);
            self::tellDoctor($appt, 'booked', $user_id);
        } else {
            self::tellDoctor($appt, 'moved', $user_id);
        }

        return [$appt, null, $from];
    }

    /**
     * Frees the slot: cancelled (by staff, or by the patient when $user_id is
     * null) or declined.
     */
    public static function release(ClinicAppointment $appt, $status, $user_id = null, $reason = null)
    {
        $was = $appt->status;
        $appt->status = $status;
        $appt->slot_key = null;
        $appt->cancelled_at = now();
        $appt->cancelled_by = $user_id;
        $appt->cancel_reason = $reason ? mb_substr(trim($reason), 0, 191) : null;
        $appt->save();
        // the doctor counted on a confirmed one; a request that never was his is not news
        if ($was === 'confirmed' && $status === 'cancelled') {
            self::tellDoctor($appt, 'cancelled', $user_id);
        }

        return $appt;
    }

    /**
     * A wa.me link that opens WhatsApp with the message ready to send, or
     * null without a usable phone number. Local numbers get the clinic's
     * country code.
     */
    public static function whatsappLink($business_id, $phone, $text)
    {
        // the same number the automatic messages use
        $digits = ClinicWhatsApp::waNumber($business_id, $phone);

        return $digits ? 'https://wa.me/'.$digits.'?text='.rawurlencode($text) : null;
    }

    /**
     * The WhatsApp message for an appointment: a confirmation that doubles as
     * the reminder.
     */
    public static function message(ClinicAppointment $appt, $moved = false)
    {
        $util = new Util();

        return __($moved ? 'clinic.appt_whatsapp_moved_text' : 'clinic.appt_whatsapp_text', [
            'name' => ClinicFamily::greetingName($appt->patient),
            'clinic' => \App\Business::where('id', $appt->business_id)->value('name'),
            'doctor' => trim(optional($appt->doctor)->user_full_name),
            'date' => $util->format_date($appt->date->toDateString()),
            'time' => $appt->start,
        ]);
    }

    public static function whatsappFor(ClinicAppointment $appt, $moved = false)
    {
        return self::whatsappLink($appt->business_id, optional($appt->patient)->mobile, self::message($appt, $moved));
    }

    /**
     * A wa.me link telling the patient (or a public-page guest, who has no portal)
     * that their request was declined, and why. Null when there is no phone.
     */
    public static function whatsappDeclined(ClinicAppointment $appt, $reason)
    {
        $util = new Util();
        $appt->loadMissing(['patient', 'doctor']);
        $text = __('clinic.appt_whatsapp_declined_text', [
            'name' => $appt->contact_id ? ClinicFamily::greetingName($appt->patient)
                : ($appt->booked_by_name ? __('clinic.cp_greet_for', ['contact' => ClinicFamily::firstName($appt->booked_by_name), 'patient' => ClinicFamily::firstName($appt->guest_name)]) : $appt->guest_name),
            'clinic' => \App\Business::where('id', $appt->business_id)->value('name'),
            'doctor' => trim(optional($appt->doctor)->user_full_name),
            'date' => $util->format_date($appt->date->toDateString()),
            'time' => $appt->start,
            'reason' => trim((string) $reason),
        ]);

        return self::whatsappLink($appt->business_id, $appt->display_mobile, $text);
    }
}
