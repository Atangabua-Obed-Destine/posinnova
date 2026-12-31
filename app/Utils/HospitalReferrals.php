<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\ClinicDocument;
use App\Contact;
use App\HospitalReferral;
use App\PatientDetail;
use App\SpecialistGuide;
use App\SpecialistGuidePlace;
use App\User;
use App\Visit;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PosInnova hospital: a patient sent to another hospital.
 *
 *  - The doctor chooses a service and a hospital in the guide of specialists (App\Utils\SpecialistGuides), and,
 *    when that hospital is on this system, a free time of its doctor: the place is kept at once, as a booking
 *    from its public page would be. The referral letter (ClinicDocuments) goes with the request.
 *  - The other hospital finds the patient in its list and its bubble: it gives a time or says no, opens a file,
 *    and writes its answer (counter-referral), which comes back to who sent the patient.
 *  - A hospital that is not on this system gets a link: without the code of the letter it shows who sends, for
 *    which service, age and sex, enough to give a time; the letter opens with the code the patient carries.
 *  - Each hospital reads only what was sent to it or by it: never the file of the other.
 */
class HospitalReferrals
{
    const URGENCY = ['routine', 'urgent', 'emergency'];

    /** Hours without any answer after which who sent the patient is told. */
    const WAIT = ['emergency' => 1, 'urgent' => 4, 'routine' => 48];

    /** States that who sent the patient must see. */
    const NEWS = ['declined', 'missed', 'answered'];

    const LINK_DAYS = 90;

    const TRIES = 20;

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ?? (self::$ready = Schema::hasTable('hospital_referrals') && SpecialistGuides::ready());
    }

    /* ---------------- who ---------------- */

    public static function maySend($user): bool
    {
        return $user && $user->can('clinic_document.issue');
    }

    /** Receives patients: gives times, opens files. */
    public static function mayReceive($user): bool
    {
        return $user && ($user->can('appointment.manage') || $user->can('visit.create') || $user->can('clinic_document.issue'));
    }

    public static function mayLook($user): bool
    {
        return $user && (self::maySend($user) || self::mayReceive($user));
    }

    /** Reading the letter is reading a medical paper: the same people as in the file of a patient. */
    public static function mayRead($user): bool
    {
        return $user && ($user->can('clinic_document.issue') || $user->can('patient.view'));
    }

    /** In the menu only for a hospital of a guide, or that has sent or received somebody. */
    public static function used($business_id): bool
    {
        return self::ready() && (SpecialistGuidePlace::where('business_id', $business_id)->exists()
            || HospitalReferral::where('business_id', $business_id)->orWhere('to_business_id', $business_id)->exists());
    }

    /* ---------------- where to ---------------- */

    /** The guides a hospital chooses in: those it belongs to, else those that are published. */
    public static function guides($business_id): Collection
    {
        $mine = SpecialistGuide::whereIn('id', SpecialistGuidePlace::where('business_id', $business_id)->pluck('guide_id'))->get();

        return $mine->isNotEmpty() ? $mine : SpecialistGuide::where('is_public', 1)->get();
    }

    /** Every place a patient can be sent to: key => [key, service, own, name, place, town, doctor, doctor_id, bid, pid, guide_id, says, next, phone, note]. */
    public static function targets($business_id): array
    {
        $out = [];
        foreach (self::guides($business_id) as $g) {
            foreach (SpecialistGuides::page($g) as $s) {
                foreach ($s['rows'] as $r) {
                    if ((int) ($r['bid'] ?? 0) === (int) $business_id) {
                        continue;
                    }
                    $k = $r['pid'].'_'.(int) ($r['doctor_id'] ?? 0).'_'.$s['key'];
                    $says = array_map(fn ($w) => trim($w['days'].' '.$w['times']), $r['says']);
                    if (isset($out[$k])) {
                        $out[$k]['says'] = array_values(array_unique(array_merge($out[$k]['says'], $says)));

                        continue;
                    }
                    $out[$k] = ['key' => $k, 'service' => $r['service'], 'own' => $r['own'], 'skey' => $s['key'], 'name' => $s['name'], 'place' => $r['place'], 'town' => $r['town'], 'doctor' => $r['doctor'],
                        'doctor_id' => (int) ($r['doctor_id'] ?? 0) ?: null, 'bid' => $r['bid'] ?? null, 'pid' => $r['pid'], 'guide_id' => $g->id, 'says' => $says, 'next' => $r['next_words'], 'phone' => $r['phone'], 'note' => $r['note']];
                }
            }
        }

        return $out;
    }

    /** The days and free times of a doctor of another hospital: only what its public page offers. */
    public static function times(array $t, ?string $date): array
    {
        if (empty($t['doctor_id']) || ! $t['bid'] || ! SpecialistGuides::shows($t['bid'])) {
            return ['days' => [], 'slots' => []];
        }
        $slots = [];
        if ($date && ($d = BloodBank::date($date)) && VisitingDays::openOnline($t['bid'], $t['doctor_id'], $d) && ClinicAppointments::dayHasRoom($t['bid'], $t['doctor_id'], $d)) {
            $slots = collect(ClinicAppointments::slots($t['bid'], $t['doctor_id'], $d, (int) ClinicSettings::get($t['bid'], 'appointments_min_notice_hours')))->where('state', 'free')->pluck('start')->values()->all();
        }

        return ['days' => array_map(fn ($x) => ['date' => $x['date']->toDateString(), 'label' => VisitingDays::dayWords($x['date']), 'free' => $x['free']], VisitingDays::onlineDays($t['bid'], $t['doctor_id'], 10)), 'slots' => $slots];
    }

    /** The letter filled in from the consultation, with the results of the last month. An HIV test is never written by itself. */
    public static function defaults(array $ctx, $business_id): array
    {
        $d = ClinicDocuments::defaults('referral', $ctx, $business_id);
        $d['investigations'] = DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->where('r.business_id', $business_id)->where('r.contact_id', $ctx['contact']->id)
            ->where('r.status', 'validated')->whereNull('r.deleted_at')->where('l.resulted_at', '>=', now()->subDays(30))->whereNotNull('l.result_value')->orderByDesc('l.id')->limit(25)->get(['l.test_name', 'l.result_value', 'l.unit', 'l.resulted_at'])
            ->reject(fn ($l) => preg_match('/\bhiv\b|\bvih\b|retrovir|\bcd4\b|viral load|charge virale/i', $l->test_name.' '.$l->result_value))
            ->unique(fn ($l) => $l->test_name)->map(fn ($l) => $l->test_name.': '.mb_substr(trim($l->result_value.' '.$l->unit), 0, 160).' ('.Carbon::parse($l->resulted_at)->format('d/m').')')->implode("\n");
        $rx = $ctx['consultation'] ? $ctx['consultation']->prescriptions()->with('product')->get()->map(fn ($x) => trim(implode(' ', array_filter([$x->drug_name ?: optional($x->product)->name, $x->strength, $x->dosage, $x->frequency, $x->duration]))))->filter()->implode("\n") : '';
        $d['treatment'] = trim(($d['treatment'] ?? '')."\n".$rx);
        // whoever treats the patient next must read it
        $al = ClinicAllergies::summary(PatientDetail::where('contact_id', $ctx['contact']->id)->first());
        $d['history'] = trim(($al['text'] !== '' && $al['status'] !== 'none' ? __('refer.allergies', ['what' => $al['text']]) : ($al['status'] === 'none' ? __('refer.no_allergy') : ''))."\n".($d['history'] ?? ''));

        return $d;
    }

    /* ---------------- sending ---------------- */

    private static function text($v, int $max): ?string
    {
        return is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
    }

    private static function digits(int $n): string
    {
        $c = '';
        for ($i = 0; $i < $n; $i++) {
            $c .= 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)];
        }

        return $c;
    }

    /** $in: to (a key of targets, or "other"), to_name, to_phone, own_service, date, start, phone, agree, sure, f[...] (the letter). */
    public static function send($business_id, array $ctx, array $in, User $by): HospitalReferral
    {
        $p = $ctx['contact'];
        if ($why = Deceased::refusal((int) $business_id, $p->id)) {
            throw new TheatreException($why);
        }
        $e = [];
        $f = (array) ($in['f'] ?? []);
        $urgency = in_array($f['urgency'] ?? null, self::URGENCY, true) ? $f['urgency'] : null;
        $urgency ?: $e['urgency'] = __('refer.e_urgency');
        $t = null;
        if (($in['to'] ?? '') === 'other') {
            $t = ['service' => null, 'own' => self::text($in['own_service'] ?? null, 100), 'name' => self::text($in['own_service'] ?? null, 100), 'place' => self::text($in['to_name'] ?? null, 150), 'town' => null, 'phone' => self::text($in['to_phone'] ?? null, 40),
                'doctor' => null, 'doctor_id' => null, 'bid' => null, 'pid' => null, 'guide_id' => null];
            if (mb_strlen((string) $t['place']) < 3) {
                $e['to_name'] = __('refer.e_to_name');
            }
            if ($t['phone'] && ! SpecialistGuides::dial($t['phone'])) {
                $e['to_phone'] = __('sguide.e_phone');
            }
        } else {
            $t = self::targets($business_id)[(string) ($in['to'] ?? '')] ?? null;
            $t ?: $e['to'] = __('refer.e_to');
        }
        $phone = self::text($in['phone'] ?? null, 40);
        if ($phone && ! SpecialistGuides::dial($phone)) {
            $e['phone'] = __('sguide.e_phone');
        }
        if (empty($in['agree']) && $urgency !== 'emergency') {
            $e['agree'] = __('refer.e_agree');
        }
        $timed = $t && ! empty($t['doctor_id']) && $urgency !== 'emergency' && ! empty($in['start']);
        if ($t && ! empty($t['doctor_id']) && $urgency !== 'emergency' && ! empty($in['date']) && empty($in['start'])) {
            $e['start'] = __('refer.e_start');
        }
        $pd = PatientDetail::where('contact_id', $p->id)->first();
        if ($timed) {
            $gaps = PatientProfile::missing((int) $business_id, $p->id);
            if ($gaps) {
                $e['start'] = __('refer.e_file');
            }
            if (! $phone) {
                $e['phone'] = __('refer.e_phone');
            }
        }
        [$data, $why] = ClinicDocuments::clean('referral', ['to_facility' => $t ? trim($t['place'].($t['town'] ? ', '.$t['town'] : '')) : '-', 'to_department' => $t ? trim(($t['name'] ?? '').($t['doctor'] ? ' ('.$t['doctor'].')' : '')) : null, 'urgency' => $urgency ?? 'routine'] + $f);
        if ($why) {
            $e['ref_reason'] = $why;
        }
        if ($e) {
            throw TheatreException::items($e);
        }
        if (empty($in['sure'])) {
            $old = HospitalReferral::where('business_id', $business_id)->where('contact_id', $p->id)->where('created_at', '>=', now()->subDays(30))->get()
                ->first(fn ($r) => $r->service === $t['service'] && SpecialistGuides::plain($r->own_name) === SpecialistGuides::plain($t['own']) && in_array(self::state($r), ['sent', 'received', 'asked', 'booked'], true));
            if ($old) {
                throw TheatreException::ask([__('refer.ask_twice', ['place' => $old->to_name, 'date' => $old->created_at->format('d/m/Y')])]);
            }
        }
        $r = DB::transaction(function () use ($business_id, $ctx, $p, $pd, $t, $in, $by, $data, $urgency, $phone, $timed) {
            $doc = ClinicDocuments::issue($business_id, 'referral', $ctx, $data, $by->id);
            $appt = null;
            if ($timed) {
                $other = $pd && $pd->contact_person_name;
                [$appt, $why] = ClinicAppointments::bookGuest($t['bid'], $t['doctor_id'], (string) ($in['date'] ?? ''), (string) $in['start'], $p->name, $phone,
                    __('refer.appt_reason', ['place' => Business::where('id', $business_id)->value('name'), 'no' => $doc->number]), null,
                    ['sex' => $pd->sex, 'dob' => Carbon::parse($pd->date_of_birth)->toDateString(), 'whatsapp' => ! ($pd->whatsapp_opt_out_at && ! $pd->whatsapp_opt_in), 'language' => $pd->whatsapp_language ?: app()->getLocale()]
                    + ($other ? ['other' => true, 'booked_by_name' => $pd->contact_person_name, 'relationship' => $pd->contact_person_relationship] : []));
                if ($why) {
                    throw TheatreException::items(['start' => $why]);
                }
                if (! empty($pd->dob_estimated)) {
                    $appt->update(['guest_dob_estimated' => 1]);
                }
            }

            return HospitalReferral::create([
                'business_id' => $business_id, 'contact_id' => $p->id, 'document_id' => $doc->id, 'sent_by' => $by->id, 'patient_phone' => $phone, 'guide_id' => $t['guide_id'], 'place_id' => $t['pid'],
                'to_business_id' => $t['bid'], 'to_name' => mb_substr(trim($t['place'].($t['town'] ? ', '.$t['town'] : '')), 0, 150), 'to_phone' => $t['phone'], 'service' => $t['service'], 'own_name' => $t['own'], 'urgency' => $urgency,
                'doctor_id' => $t['doctor_id'], 'appointment_id' => optional($appt)->id, 'token' => $t['bid'] ? null : Str::random(40), 'code' => $t['bid'] ? null : self::digits(6),
            ]);
        });
        if ($r->appointment_id) {
            ClinicWhatsApp::notifyDoctorRequest($r->appointment);
        }

        return $r;
    }

    /* ---------------- where it stands ---------------- */

    public static function serviceName(HospitalReferral $r): ?string
    {
        return $r->service ? SpecialistGuides::serviceName($r->service, $r->own_name) : $r->own_name;
    }

    /** sent | received | asked | booked | came | missed | declined | answered | cancelled */
    public static function state(HospitalReferral $r): string
    {
        if ($r->cancelled_at) {
            return 'cancelled';
        }
        if ($r->answered_at) {
            return 'answered';
        }
        if (self::came($r)) {
            return 'came';
        }
        if ($r->declined_at) {
            return 'declined';
        }
        if ($a = $r->appointment) {
            if (in_array($a->status, ['cancelled', 'declined'], true)) {
                return 'declined';
            }
            if ($a->status === 'no_show' || $a->date->lt(today())) {
                return 'missed';
            }

            return $a->status === 'requested' ? 'asked' : 'booked';
        }
        if ($r->given_at) {
            return 'booked';
        }

        return $r->received_at ? 'received' : 'sent';
    }

    /** Arrived: said so, checked in from the appointment, or a visit opened on the file there after the letter. */
    public static function came(HospitalReferral $r): bool
    {
        return (bool) self::arrival($r);
    }

    public static function arrival(HospitalReferral $r): ?Carbon
    {
        if ($r->came_at) {
            return $r->came_at;
        }
        $a = $r->appointment;
        $file = $r->to_contact_id ?: optional($a)->contact_id;
        $v = $file && $r->to_business_id ? Visit::where('business_id', $r->to_business_id)->where('contact_id', $file)->where('created_at', '>=', $r->created_at)->orderBy('id')->value('created_at') : null;

        return $v ? Carbon::parse($v) : ($a && $a->status === 'checked_in' ? $a->updated_at : null);
    }

    /** When the patient is expected there, or null. */
    public static function when(HospitalReferral $r): ?Carbon
    {
        $a = $r->appointment;

        return $a && ! in_array($a->status, ['cancelled', 'declined'], true) ? Carbon::parse($a->date->toDateString().' '.$a->start) : ($r->declined_at ? null : $r->given_at);
    }

    public static function whenWords(HospitalReferral $r): ?string
    {
        $w = self::when($r);

        return $w ? __('refer.at_time', ['date' => VisitingDays::dayWords($w), 'time' => $w->format('H:i')]) : null;
    }

    public static function why(HospitalReferral $r): ?string
    {
        return $r->cancelled_at ? $r->cancel_reason : ($r->declined_at ? $r->declined_reason : optional($r->appointment)->cancel_reason);
    }

    /** Nobody there has answered for too long. */
    public static function late(HospitalReferral $r, ?string $state = null): bool
    {
        return in_array($state ?? self::state($r), ['sent', 'asked'], true) && $r->created_at->lt(now()->subHours(self::WAIT[$r->urgency] ?? 48));
    }

    /** Sex and age, without a name: "F, 34 years". */
    public static function who(HospitalReferral $r): string
    {
        $pd = PatientDetail::where('contact_id', $r->contact_id)->first();
        $dob = $pd && $pd->date_of_birth ? Carbon::parse($pd->date_of_birth) : null;

        return collect([$pd && in_array($pd->sex, ['M', 'F'], true) ? __('emergency.sex_'.$pd->sex) : null, $dob ? ($dob->age >= 2 ? __('hdocs.age_years', ['n' => $dob->age]) : __('refer.months', ['n' => $dob->diffInMonths(now())])) : null])->filter()->implode(', ');
    }

    /** Sent by or to this hospital, or not found. */
    public static function find($business_id, $id): HospitalReferral
    {
        return HospitalReferral::where(fn ($q) => $q->where('business_id', $business_id)->orWhere('to_business_id', $business_id))->with(['appointment', 'document', 'sender', 'patient'])->findOrFail($id);
    }

    public static function mine(HospitalReferral $r, $business_id): bool
    {
        return (int) $r->business_id === (int) $business_id;
    }

    private static function open(HospitalReferral $r): void
    {
        $s = self::state($r);
        if (in_array($s, ['cancelled', 'answered'], true)) {
            throw new TheatreException(__('refer.e_closed'));
        }
    }

    /* ---------------- the hospital that receives ---------------- */

    /** The files on this telephone here, to choose from: [id => name]. */
    public static function files(HospitalReferral $r): array
    {
        return $r->patient_phone ? ClinicFamily::members($r->to_business_id, $r->patient_phone)->mapWithKeys(fn ($m) => [$m->id => ClinicFamily::memberLabel($m)])->all() : [];
    }

    /** The file the system would take, when nobody chooses: the same name on the same telephone. */
    public static function likely(HospitalReferral $r): ?int
    {
        return $r->to_contact_id ?: ($r->patient_phone ? optional(ClinicFamily::match(ClinicFamily::members($r->to_business_id, $r->patient_phone), optional($r->patient)->name))->id : null);
    }

    /** The patient's file here: chosen, recognised, or made from what the other hospital knows (name, telephone, sex, age). */
    public static function file(HospitalReferral $r, User $by, $choice = null): Contact
    {
        self::open($r);
        $a = $r->appointment;
        if ($r->to_contact_id || ($a && $a->contact_id)) {
            return Contact::where('business_id', $r->to_business_id)->findOrFail($r->to_contact_id ?: $a->contact_id);
        }
        $c = DB::transaction(function () use ($r, $by, $choice, $a) {
            $r = HospitalReferral::lockForUpdate()->find($r->id);
            if ($r->to_contact_id) {
                return Contact::find($r->to_contact_id);
            }
            $pd = PatientDetail::where('contact_id', $r->contact_id)->first();
            [$c] = ClinicAppointments::fileFor((int) $r->to_business_id, ['name' => $r->patient->name, 'phone' => (string) $r->patient_phone, 'sex' => optional($pd)->sex, 'dob' => optional($pd)->date_of_birth ? Carbon::parse($pd->date_of_birth)->toDateString() : null,
                'dob_estimated' => ! empty(optional($pd)->dob_estimated), 'by_name' => optional($pd)->contact_person_name, 'by_relationship' => optional($pd)->contact_person_relationship], $by->id, $choice);
            $r->update(['to_contact_id' => $c->id, 'received_at' => $r->received_at ?: now(), 'received_by' => $r->received_by ?: $by->id]);

            return $c;
        });
        $r->refresh();

        return $c;
    }

    public static function received(HospitalReferral $r, User $by): void
    {
        self::open($r);
        $r->update(['received_at' => $r->received_at ?: now(), 'received_by' => $r->received_by ?: $by->id, 'declined_at' => null, 'declined_reason' => null]);
    }

    /** A time given by reception: a confirmed appointment on the patient's file here. */
    public static function giveTime(HospitalReferral $r, array $in, User $by): void
    {
        self::open($r);
        $old = $r->appointment;
        if ($old && in_array($old->status, ['requested', 'confirmed', 'checked_in'], true) && ! $old->date->lt(today())) {
            throw new TheatreException(__('refer.e_has_time'));
        }
        $e = [];
        empty($in['doctor_id']) ? $e['doctor_id'] = __('clinic.choose_doctor') : null;
        empty($in['date']) ? $e['date'] = __('refer.e_date') : (empty($in['start']) ? $e['start'] = __('refer.e_start') : null);
        if ($e) {
            throw TheatreException::items($e);
        }
        DB::transaction(function () use ($r, $in, $by) {
            $c = self::file($r, $by, $in['patient'] ?? null);
            [$a, $why] = ClinicAppointments::book($r->to_business_id, $c->id, (int) $in['doctor_id'], (string) $in['date'], (string) $in['start'], 'reception', $by->id,
                __('refer.appt_reason', ['place' => $r->from->name, 'no' => $r->document->number]));
            if ($why) {
                throw TheatreException::items(['start' => $why]);
            }
            $r->update(['appointment_id' => $a->id, 'doctor_id' => $a->doctor_id, 'to_contact_id' => $c->id, 'declined_at' => null, 'declined_reason' => null, 'noted' => null]);
        });
        $r->refresh();
        ClinicWhatsApp::notify($r->appointment->load(['patient.patientDetails', 'doctor']), 'confirmation', $by->id);
    }

    public static function decline(HospitalReferral $r, ?string $why, ?User $by): void
    {
        self::open($r);
        $why = self::text($why, 300);
        if (! $why) {
            throw TheatreException::items(['reason' => __('refer.e_why')]);
        }
        if (self::came($r)) {
            throw new TheatreException(__('refer.e_came'));
        }
        DB::transaction(function () use ($r, $why, $by) {
            $a = $r->appointment;
            if ($a && in_array($a->status, ['requested', 'confirmed'], true)) {
                ClinicAppointments::release($a, 'declined', optional($by)->id, $why);
            }
            $r->update(['declined_at' => now(), 'declined_reason' => $why, 'given_at' => null, 'received_at' => $r->received_at ?: now(), 'received_by' => $r->received_by ?: optional($by)->id]);
        });
    }

    /** The answer filled in from the last consultation here. */
    public static function answerDefaults($business_id, $id, array $ctx): array
    {
        $r = HospitalReferral::where('to_business_id', $business_id)->with('from')->find((int) $id);
        if (! $r) {
            return [];
        }
        $c = \App\Consultation::where('business_id', $business_id)->where('contact_id', $ctx['contact']->id)->where('created_at', '>=', $r->created_at)->orderByDesc('id')->first();

        return ['from_facility' => Business::where('id', $business_id)->value('name'), 'date_seen' => ($c ? $c->created_at : now())->toDateString(), 'cr_diagnosis' => $c ? (string) $c->diagnosis : '', 'cr_treatment' => $c ? (string) $c->management_plan : ''];
    }

    /** The counter-referral written in the hospital that received: it goes back by itself. */
    public static function answered(ClinicDocument $doc, $referral_id): ?HospitalReferral
    {
        if (! $referral_id || ! self::ready() || $doc->type !== 'counter_referral') {
            return null;
        }
        $r = HospitalReferral::where('to_business_id', $doc->business_id)->whereNull('cancelled_at')->with('appointment')->find((int) $referral_id);
        if (! $r || (int) ($r->to_contact_id ?: optional($r->appointment)->contact_id) !== (int) $doc->contact_id) {
            return null;
        }
        $r->update(['answer_document_id' => $doc->id, 'answered_at' => now(), 'answer_by' => optional($doc->issuer)->user_full_name, 'came_at' => $r->came_at ?: (self::arrival($r) ?: now()), 'noted' => null]);

        return $r;
    }

    /* ---------------- the hospital that sent ---------------- */

    public static function cancel(HospitalReferral $r, ?string $why, User $by): void
    {
        self::open($r);
        $why = self::text($why, 300);
        if (! $why) {
            throw TheatreException::items(['reason' => __('refer.e_why')]);
        }
        if (self::came($r)) {
            throw new TheatreException(__('refer.e_came'));
        }
        DB::transaction(function () use ($r, $why) {
            $a = $r->appointment;
            if ($a && in_array($a->status, ['requested', 'confirmed'], true)) {
                ClinicAppointments::release($a, 'cancelled', null, __('refer.cancelled_by', ['place' => $r->from->name, 'why' => $why]));
            }
            $r->update(['cancelled_at' => now(), 'cancel_reason' => $why]);
        });
    }

    public static function url(HospitalReferral $r): ?string
    {
        return $r->token ? url('ref/'.$r->token) : null;
    }

    /** To the hospital that is not on this system: the link, never the name nor the illness, never the code. */
    public static function hospitalLink(HospitalReferral $r): ?string
    {
        return $r->token && ! $r->cancelled_at ? SpecialistGuides::whatsapp($r->to_phone, __('refer.wa_hospital', ['from' => $r->from->name, 'service' => self::serviceName($r) ?: __('refer.a_service'),
            'urgency' => __('hdocs.urg_'.$r->urgency), 'url' => self::url($r)])) : null;
    }

    public static function patientLink(HospitalReferral $r): ?string
    {
        $when = self::whenWords($r);
        $phone = $r->patient_phone ?: optional($r->patient)->mobile;

        return $phone ? SpecialistGuides::whatsapp($phone, __($when ? 'refer.wa_patient_time' : 'refer.wa_patient', ['name' => ClinicFamily::firstName(optional($r->patient)->name), 'from' => $r->from->name, 'place' => $r->to_name,
            'phone' => $r->to_phone ?: '-', 'when' => $when, 'doctor' => $r->doctor ? ' ('.trim($r->doctor->user_full_name).')' : '']).(self::when($r) && $r->appointment && $r->appointment->status === 'requested' ? ' '.__('refer.wa_not_sure') : '')) : null;
    }

    /* ---------------- the page of the link ---------------- */

    public static function byToken(string $token): ?HospitalReferral
    {
        return self::ready() && strlen($token) === 40 ? HospitalReferral::where('token', $token)->whereNull('to_business_id')->where('created_at', '>=', now()->subDays(self::LINK_DAYS))->with(['document', 'from', 'patient', 'sender'])->first() : null;
    }

    public static function opens(HospitalReferral $r, ?string $code): bool
    {
        if ($r->tries >= self::TRIES) {
            throw new TheatreException(__('refer.e_locked', ['phone' => optional(BusinessLocation::where('business_id', $r->business_id)->orderBy('id')->first())->mobile ?: $r->from->name]));
        }
        if (hash_equals((string) $r->code, strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code)))) {
            $r->received_at ?: $r->update(['received_at' => now()]);

            return true;
        }
        $r->increment('tries');

        throw TheatreException::items(['code' => __('refer.e_code')]);
    }

    public static function giveByLink(HospitalReferral $r, array $in): void
    {
        self::open($r);
        $d = BloodBank::date($in['date'] ?? null);
        $e = [];
        if (! $d || $d->lt(today()) || $d->gt(today()->addDays(VisitingDays::LOOK))) {
            $e['date'] = __('refer.e_date');
        }
        if (! preg_match('/^([01]\d|2[0-3]):[0-5]\d/', (string) ($in['time'] ?? ''))) {
            $e['time'] = __('refer.e_start');
        }
        if ($e) {
            throw TheatreException::items($e);
        }
        $r->update(['given_at' => $d->toDateString().' '.substr($in['time'], 0, 5).':00', 'given_note' => self::text($in['note'] ?? null, 300), 'declined_at' => null, 'declined_reason' => null, 'received_at' => $r->received_at ?: now(), 'noted' => null]);
    }

    public static function answerByLink(HospitalReferral $r, array $in): void
    {
        if ($r->cancelled_at) {
            throw new TheatreException(__('refer.e_closed'));
        }
        $e = [];
        $t = self::text($in['answer'] ?? null, 4000);
        $n = self::text($in['name'] ?? null, 150);
        mb_strlen((string) $t) < 5 ? $e['answer'] = __('refer.e_answer') : null;
        mb_strlen((string) $n) < 3 ? $e['name'] = __('refer.e_name') : null;
        if ($e) {
            throw TheatreException::items($e);
        }
        $r->update(['answer' => $t, 'answer_by' => $n, 'answered_at' => now(), 'came_at' => $r->came_at ?: now(), 'noted' => null]);
    }

    /* ---------------- told in the bubble ---------------- */

    public static function alerts($business_id, User $user): array
    {
        $out = [];
        if (self::mayReceive($user)) {
            foreach (HospitalReferral::where('to_business_id', $business_id)->whereNull('received_at')->whereNull('appointment_id')->whereNull('cancelled_at')->whereNull('answered_at')->where('created_at', '>=', now()->subDays(30))->with('from')->orderByDesc('id')->limit(6)->get() as $r) {
                $em = $r->urgency === 'emergency';
                $out[] = ['key' => 'refin'.$r->id, 'urgent' => $em, 'url' => url('referrals/'.$r->id), 'title' => __($em ? 'refer.al_emergency' : 'refer.al_in', ['from' => $r->from->name, 'who' => self::who($r), 'service' => self::serviceName($r) ?: __('refer.a_service')])];
            }
        }
        if (self::maySend($user)) {
            foreach (HospitalReferral::where('business_id', $business_id)->where('sent_by', $user->id)->whereNull('cancelled_at')->where('created_at', '>=', now()->subDays(120))->with(['appointment', 'patient'])->orderByDesc('id')->limit(60)->get() as $r) {
                $s = self::state($r);
                $late = self::late($r, $s) && $r->to_business_id;
                if (count($out) < 10 && ((in_array($s, self::NEWS, true) && $r->noted !== $s) || ($late && $r->noted !== 'late'))) {
                    $out[] = ['key' => 'refout'.$r->id.$s, 'urgent' => $s === 'declined' && $r->urgency !== 'routine' || ($late && $r->urgency === 'emergency'), 'url' => url('referrals/'.$r->id),
                        'title' => __('refer.al_'.($late ? 'late' : $s), ['name' => optional($r->patient)->name, 'place' => $r->to_name])];
                }
            }
        }

        return $out;
    }

    /** Who sent the patient has opened the page: this news is no longer new. */
    public static function note(HospitalReferral $r, User $user): void
    {
        $s = self::state($r);
        $s = self::late($r, $s) ? 'late' : $s;
        if ((int) $r->sent_by === (int) $user->id && $r->noted !== $s) {
            HospitalReferral::where('id', $r->id)->update(['noted' => $s]);
        }
    }

    /** For who keeps a guide: patients sent through it in the last 90 days, by service: [name => [sent, came, answered]]. No patient is named. */
    public static function counts(SpecialistGuide $g): array
    {
        if (! self::ready()) {
            return [];
        }
        $out = [];
        foreach (HospitalReferral::where('guide_id', $g->id)->whereNull('cancelled_at')->where('created_at', '>=', now()->subDays(90))->with('appointment')->get() as $r) {
            $k = self::serviceName($r);
            $out[$k] = $out[$k] ?? [0, 0, 0];
            $out[$k][0]++;
            $s = self::state($r);
            $out[$k][1] += in_array($s, ['came', 'answered'], true) ? 1 : 0;
            $out[$k][2] += $s === 'answered' ? 1 : 0;
        }
        arsort($out);

        return $out;
    }
}
