<?php

namespace App\Utils;

use App\Admission;
use App\BusinessLocation;
use App\ClinicDocument;
use App\Consultation;
use App\Contact;
use App\DeliveryRecord;
use App\MorgueRecord;
use App\User;
use App\Visit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: medical and legal documents.
 *
 * Types, each a list of fields (spec), filled in from where it is issued (a consultation, a visit, a stay,
 * a delivery, a morgue record) and kept as JSON on a clinic_documents row with a number per type and year
 * (CM-2026/0001). A document is never deleted: it is cancelled with a reason, and the print says so.
 */
class ClinicDocuments
{
    const TYPES = ['medical_certificate', 'sick_leave', 'referral', 'counter_referral', 'birth_declaration', 'death_certificate', 'injury_certificate', 'healing_certificate'];

    /** Written in the register of accidents and violence (App\Utils\InjuryCases), with their own form. */
    const OWN_FORM = ['injury_certificate', 'healing_certificate'];

    const PREFIX = ['medical_certificate' => 'CM', 'sick_leave' => 'AT', 'referral' => 'REF', 'counter_referral' => 'CREF',
        'birth_declaration' => 'DN', 'death_certificate' => 'CD', 'injury_certificate' => 'CMI', 'healing_certificate' => 'CGC'];

    /**
     * The fields of a type: key => [kind, required, options|null, option label prefix|null].
     * kinds: text, textarea, date, datetime, number, select, check.
     */
    public static function spec($type)
    {
        $sex = [['M', 'F', 'U'], 'emergency.sex_'];
        switch ($type) {
            case 'medical_certificate':
                return [
                    'examined_on' => ['date', true],
                    'findings' => ['textarea', true],
                    'conclusion' => ['textarea', false],
                    'fitness' => ['select', false, ['none', 'fit', 'unfit', 'restricted'], 'hdocs.fit_'],
                    'restriction' => ['text', false],
                    'purpose' => ['text', false],
                ];
            case 'sick_leave':
                return [
                    'from' => ['date', true],
                    'days' => ['number', true],
                    'show_reason' => ['check', false],
                    'reason' => ['textarea', false],
                ];
            case 'referral':
                return [
                    'to_facility' => ['text', true],
                    'to_department' => ['text', false],
                    'urgency' => ['select', true, ['routine', 'urgent', 'emergency'], 'hdocs.urg_'],
                    'ref_reason' => ['textarea', true],
                    'history' => ['textarea', false],
                    'ref_findings' => ['textarea', false],
                    'investigations' => ['textarea', false],
                    'treatment' => ['textarea', false],
                    'vitals' => ['text', false],
                    'transport' => ['text', false],
                    'accompanied' => ['text', false],
                ];
            case 'counter_referral':
                return [
                    'from_facility' => ['text', true],
                    'date_seen' => ['date', true],
                    'cr_diagnosis' => ['textarea', false],
                    'cr_treatment' => ['textarea', false],
                    'recommendations' => ['textarea', false],
                    'follow_up' => ['textarea', false],
                ];
            case 'birth_declaration':
                return [
                    'child_name' => ['text', false],
                    'child_sex' => ['select', true, $sex[0], $sex[1]],
                    'birth_at' => ['datetime', true],
                    'birth_place' => ['text', true],
                    'birth_weight' => ['number', false],
                    'multiple' => ['select', false, ['single', 'twins', 'more'], 'hdocs.mult_'],
                    'mother_name' => ['text', true],
                    'mother_born' => ['text', false],
                    'mother_job' => ['text', false],
                    'mother_home' => ['text', false],
                    'mother_nation' => ['text', false],
                    'mother_id' => ['text', false],
                    'father_name' => ['text', false],
                    'father_born' => ['text', false],
                    'father_job' => ['text', false],
                    'father_home' => ['text', false],
                    'father_nation' => ['text', false],
                    'father_id' => ['text', false],
                    'attendant' => ['text', true],
                    'attendant_role' => ['text', false],
                    'declarant' => ['text', false],
                    'declarant_rel' => ['text', false],
                ];
            case 'death_certificate':
                return [
                    'deceased' => ['text', true],
                    'sex' => ['select', false, $sex[0], $sex[1]],
                    'born_age' => ['text', false],
                    'home' => ['text', false],
                    'death_at' => ['datetime', true],
                    'death_place' => ['select', true, ['facility', 'home', 'road', 'other'], 'hdocs.place_'],
                    'cause_a' => ['text', true],
                    'cause_b' => ['text', false],
                    'cause_c' => ['text', false],
                    'cause_other' => ['text', false],
                    'manner' => ['select', true, ['natural', 'accident', 'suicide', 'homicide', 'pending', 'unknown'], 'hdocs.man_'],
                    'pregnancy' => ['select', false, ['na', 'yes', 'no', 'unknown'], 'hdocs.preg_'],
                    'autopsy' => ['check', false],
                ];
        }

        return [];
    }

    /** Which types can be issued from a source ('consultation', 'visit', 'admission', 'delivery', 'morgue', 'patient'). */
    public static function typesFor($source)
    {
        switch ($source) {
            case 'delivery':
                return ['birth_declaration'];
            case 'morgue':
                return ['death_certificate'];
            case 'admission':
                return array_merge(['medical_certificate', 'sick_leave', 'referral', 'death_certificate'], self::accident());
            default:
                return array_merge(['medical_certificate', 'sick_leave', 'referral', 'counter_referral', 'death_certificate'], self::accident());
        }
    }

    private static function accident(): array
    {
        return Registers::on(session('user.business_id')) ? ['injury_certificate'] : [];
    }

    /**
     * Resolves the source records of a request (all scoped to the business) into the patient and the links.
     *
     * @return array ['contact' => Contact|null, 'visit' => .., 'consultation' => .., 'admission' => .., 'delivery' => .., 'morgue' => ..]
     */
    public static function context($business_id, array $ids, $user_id)
    {
        $ctx = ['contact' => null, 'visit' => null, 'consultation' => null, 'admission' => null, 'delivery' => null, 'morgue' => null];
        if (! empty($ids['consultation_id'])) {
            $ctx['consultation'] = Consultation::where('business_id', $business_id)->find($ids['consultation_id']);
            if ($ctx['consultation']) {
                $ctx['visit'] = Visit::where('business_id', $business_id)->find($ctx['consultation']->visit_id);
                $ctx['contact'] = Contact::where('business_id', $business_id)->find($ctx['consultation']->contact_id);
            }
        }
        if (! empty($ids['visit_id']) && ! $ctx['visit']) {
            $ctx['visit'] = Visit::where('business_id', $business_id)->find($ids['visit_id']);
            if ($ctx['visit'] && ! $ctx['contact']) {
                $ctx['contact'] = Contact::where('business_id', $business_id)->find($ctx['visit']->contact_id);
            }
        }
        if (! empty($ids['admission_id'])) {
            $ctx['admission'] = Admission::where('business_id', $business_id)->find($ids['admission_id']);
            if ($ctx['admission'] && ! $ctx['contact']) {
                $ctx['contact'] = Contact::where('business_id', $business_id)->find($ctx['admission']->contact_id);
            }
        }
        if (! empty($ids['delivery_id'])) {
            $ctx['delivery'] = DeliveryRecord::where('business_id', $business_id)->find($ids['delivery_id']);
            if ($ctx['delivery'] && ! $ctx['contact']) {
                // the declaration belongs to the child's file when the baby was registered, else the mother's
                $ctx['contact'] = Contact::where('business_id', $business_id)->find($ctx['delivery']->baby_contact_id ?: $ctx['delivery']->mother_contact_id);
            }
        }
        if (! empty($ids['morgue_record_id'])) {
            $ctx['morgue'] = MorgueRecord::where('business_id', $business_id)->find($ids['morgue_record_id']);
            if ($ctx['morgue'] && ! $ctx['contact']) {
                $cid = $ctx['morgue']->contact_id ?: MorgueBill::contactFor($ctx['morgue'], $user_id);
                $ctx['contact'] = Contact::where('business_id', $business_id)->find($cid);
            }
        }
        if (! empty($ids['contact_id']) && ! $ctx['contact']) {
            $ctx['contact'] = Contact::where('business_id', $business_id)->find($ids['contact_id']);
        }

        return $ctx;
    }

    /** The fields filled in from the source, before the doctor edits them. */
    public static function defaults($type, array $ctx, $business_id)
    {
        $c = $ctx['consultation'];
        $p = $ctx['contact'];
        $pd = $p ? \App\PatientDetail::where('contact_id', $p->id)->first() : null;
        $today = Carbon::today()->toDateString();
        $bornAge = function ($pd) {
            if (! $pd || ! $pd->date_of_birth) {
                return '';
            }
            $dob = Carbon::parse($pd->date_of_birth);

            return $pd->dob_estimated ? __('hdocs.age_years', ['n' => $dob->age]) : $dob->format('d/m/Y').' ('.__('hdocs.age_years', ['n' => $dob->age]).')';
        };
        $home = function ($contact) {
            return $contact ? trim(implode(', ', array_filter([$contact->address_line_1, $contact->city]))) : '';
        };
        $place = function () use ($business_id) {
            $b = \App\Business::find($business_id);
            $loc = BusinessLocation::where('business_id', $business_id)->orderBy('id')->first();

            return trim($b->name.($loc && $loc->city ? ', '.$loc->city : ''));
        };
        // the consultation's vitals, else those taken at check-in / triage on the visit
        $vitals = '';
        foreach (array_filter([$c, $ctx['visit'] ?? null]) as $src) {
            $vitals = trim(implode(' · ', array_filter([
                $src->vitals_bp_systolic ? 'TA '.$src->vitals_bp_systolic.'/'.$src->vitals_bp_diastolic : null,
                $src->vitals_pulse ? 'FC '.$src->vitals_pulse : null,
                $src->vitals_temperature ? 'T° '.(float) $src->vitals_temperature : null,
                $src->vitals_spo2 ? 'SpO2 '.$src->vitals_spo2.'%' : null,
            ])));
            if ($vitals !== '') {
                break;
            }
        }
        switch ($type) {
            case 'medical_certificate':
                return ['examined_on' => $c ? Carbon::parse($c->consulted_at ?: $c->created_at)->toDateString() : $today, 'fitness' => 'none'];
            case 'sick_leave':
                return ['from' => $today, 'days' => 3, 'reason' => $c ? (string) $c->diagnosis : ''];
            case 'referral':
                return [
                    'urgency' => $ctx['visit'] && $ctx['visit']->type === 'emergency' ? 'urgent' : 'routine',
                    'ref_reason' => $c ? trim(implode("\n", array_filter([$c->chief_complaint, $c->diagnosis]))) : '',
                    'history' => $c ? (string) $c->history_of_complaint : '',
                    'ref_findings' => $c ? (string) $c->examination_notes : '',
                    'treatment' => $c ? (string) $c->management_plan : '',
                    'vitals' => $vitals,
                ];
            case 'counter_referral':
                return ['date_seen' => $today];
            case 'birth_declaration':
                $d = $ctx['delivery'];
                $mother = $d ? Contact::find($d->mother_contact_id) : null;
                $mpd = $mother ? \App\PatientDetail::where('contact_id', $mother->id)->first() : null;
                $baby = $d && $d->baby_contact_id ? Contact::find($d->baby_contact_id) : null;

                return [
                    'child_name' => $baby ? $baby->name : '',
                    'child_sex' => $d ? ($d->baby_sex === 'Unknown' ? 'U' : $d->baby_sex) : '',
                    'birth_at' => $d ? Carbon::parse($d->delivery_date)->format('Y-m-d H:i') : '',
                    'birth_place' => $place(),
                    'birth_weight' => $d && $d->baby_weight ? (float) $d->baby_weight : '',
                    'multiple' => 'single',
                    'mother_name' => $mother ? $mother->name : '',
                    'mother_born' => $bornAge($mpd),
                    'mother_job' => $mpd ? (string) $mpd->occupation : '',
                    'mother_home' => $home($mother),
                    'mother_nation' => __('hdocs.nation_default'),
                    'attendant' => $d && $d->attended_by ? optional(User::find($d->attended_by))->user_full_name : '',
                ];
            case 'death_certificate':
                $m = $ctx['morgue'];
                $sex = $pd && in_array($pd->sex, ['M', 'F'], true) ? $pd->sex : '';
                if ($m && $m->deceased_sex) {
                    $sex = $m->deceased_sex === 'Unknown' ? 'U' : $m->deceased_sex;
                }

                return [
                    'deceased' => $m ? $m->deceased_name : ($p ? $p->name : ''),
                    'sex' => $sex,
                    'born_age' => $m && $m->deceased_age ? __('hdocs.age_years', ['n' => $m->deceased_age]) : $bornAge($pd),
                    'home' => $home($p),
                    'death_at' => $m ? Carbon::parse($m->date_of_death)->format('Y-m-d H:i') : Carbon::now()->format('Y-m-d H:i'),
                    'death_place' => $m && $m->source === 'external' ? 'other' : 'facility',
                    'cause_a' => $m ? (string) $m->cause_of_death : '',
                    'manner' => 'natural',
                    'pregnancy' => 'na',
                ];
        }

        return [];
    }

    /**
     * Cleans the posted fields of a type. Returns [data, first error message or null].
     */
    public static function clean($type, array $input)
    {
        $data = [];
        foreach (self::spec($type) as $key => $f) {
            [$kind, $required] = $f;
            $v = $input[$key] ?? null;
            if ($kind === 'check') {
                $data[$key] = ! empty($v);

                continue;
            }
            $v = is_string($v) ? trim($v) : $v;
            if ($kind === 'select' && $v !== null && $v !== '' && ! in_array($v, $f[2], true)) {
                $v = null;
            }
            if ($kind === 'number' && $v !== null && $v !== '') {
                $v = is_numeric(str_replace(',', '.', $v)) ? (float) str_replace(',', '.', $v) : null;
            }
            if (in_array($kind, ['date', 'datetime'], true) && $v) {
                try {
                    $v = Carbon::parse($v)->format($kind === 'date' ? 'Y-m-d' : 'Y-m-d H:i');
                } catch (\Throwable $e) {
                    $v = null;
                }
            }
            if (in_array($kind, ['text'], true) && is_string($v)) {
                $v = mb_substr($v, 0, 250);
            }
            if (in_array($kind, ['textarea'], true) && is_string($v)) {
                $v = mb_substr($v, 0, 4000);
            }
            if ($required && ($v === null || $v === '')) {
                return [null, __('hdocs.err_field', ['field' => __('hdocs.f_'.$key)])];
            }
            $data[$key] = $v;
        }
        if ($type === 'sick_leave') {
            $days = max(1, min(365, (int) ($data['days'] ?? 1)));
            $data['days'] = $days;
            $from = Carbon::parse($data['from']);
            $data['to'] = $from->copy()->addDays($days - 1)->toDateString();
            $data['resume'] = $from->copy()->addDays($days)->toDateString();
        }

        return [$data, null];
    }

    /** The next number of a type in this year: PREFIX-YYYY/0001 (under a lock, so two doctors never share one). */
    public static function nextNumber($business_id, $type)
    {
        $year = Carbon::now()->year;
        $prefix = self::PREFIX[$type].'-'.$year.'/';
        $last = ClinicDocument::where('business_id', $business_id)->where('number', 'like', $prefix.'%')->lockForUpdate()
            ->orderByRaw('CAST(SUBSTRING(number, '.(strlen($prefix) + 1).') AS UNSIGNED) DESC')->value('number');
        $n = $last ? ((int) substr($last, strlen($prefix))) + 1 : 1;

        return $prefix.str_pad($n, 4, '0', STR_PAD_LEFT);
    }

    public static function issue($business_id, $type, array $ctx, array $data, $user_id)
    {
        return DB::transaction(function () use ($business_id, $type, $ctx, $data, $user_id) {
            return ClinicDocument::create([
                'business_id' => $business_id, 'type' => $type, 'number' => self::nextNumber($business_id, $type),
                'contact_id' => $ctx['contact']->id,
                'visit_id' => optional($ctx['visit'])->id, 'consultation_id' => optional($ctx['consultation'])->id,
                'admission_id' => optional($ctx['admission'])->id, 'delivery_id' => optional($ctx['delivery'])->id,
                'morgue_record_id' => optional($ctx['morgue'])->id,
                'data' => json_encode($data, JSON_UNESCAPED_UNICODE), 'issued_by' => $user_id, 'issued_at' => now(),
            ]);
        });
    }

    /** A field's value as printed (an option's label, a date in local form, yes/no). */
    public static function show($type, $key, $value)
    {
        $f = self::spec($type)[$key] ?? null;
        if ($f === null || $value === null || $value === '') {
            return '';
        }
        switch ($f[0]) {
            case 'select':
                return __($f[3].$value);
            case 'check':
                return $value ? __('hdocs.yes') : __('hdocs.no');
            case 'date':
                return Carbon::parse($value)->format('d/m/Y');
            case 'datetime':
                return Carbon::parse($value)->format('d/m/Y H:i');
            case 'number':
                return rtrim(rtrim(number_format((float) $value, 2, '.', ''), '0'), '.');
        }

        return (string) $value;
    }
}
