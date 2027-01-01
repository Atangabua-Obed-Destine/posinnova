<?php

namespace App\Utils;

use App\Contact;
use App\PatientDetail;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the registers a hospital must keep: accidents and violence (App\Utils\InjuryCases), HIV
 * (App\Utils\HivTesting, App\Utils\CareFollow), tuberculosis (App\Utils\CareFollow), vaccination (App\Utils\Vaccines), sickle cell
 * disease (App\Utils\SickleCare), mental health (App\Utils\MindCare: named people only, as for HIV).
 *
 * What belongs to all of them: who may open which, the numbers, the search for a patient, what the bubble says.
 *
 * The HIV register has no permission in the roles: an administrator has every permission, and medical secrecy is not a
 * matter of rank. The people who keep it are named one by one in Clinic settings (hiv_people); nobody else sees a name.
 */
class Registers
{
    const ALL = ['injury', 'hiv', 'tb', 'vaccine', 'sickle', 'mind'];

    const URL = ['injury' => 'registers/accidents', 'hiv' => 'registers/hiv', 'tb' => 'registers/tb', 'vaccine' => 'registers/vaccines', 'sickle' => 'registers/sickle', 'mind' => 'registers/mind'];

    protected static $ready = null;

    public static function available(): bool
    {
        return self::$ready ??= Schema::hasTable('vaccinations');
    }

    public static function on($business_id): bool
    {
        return self::available() && ClinicSettings::sectionOn($business_id, 'registers');
    }

    // ------------------------------------------------------------------ who may

    public static function may($what, $u = null): bool
    {
        $u = $u ?: auth()->user();
        if (! $u) {
            return false;
        }
        switch ($what) {
            case 'injury':
                return $u->can('registers.injury') || $u->can('clinic_document.issue');
            case 'hiv':
                return in_array((int) $u->id, self::hivPeople($u->business_id), true);
            case 'tb':
                return $u->can('registers.tb');
            case 'vaccine':
                return $u->can('registers.vaccine');
            case 'sickle':
                return SickleCare::ready() && $u->can('registers.sickle');
            case 'mind':
                return MindCare::may($u);
        }

        return false;
    }

    public static function hivPeople($business_id): array
    {
        return array_map('intval', (array) ClinicSettings::get($business_id, 'hiv_people'));
    }

    /** The numbers of a register, without any name: the person in charge, the statistics office. */
    public static function mayCount($what, $u = null): bool
    {
        return self::may($what, $u) || ($u ?: auth()->user())->can('registers.figures');
    }

    public static function mayAny($u = null): bool
    {
        foreach (self::ALL as $k) {
            if (self::may($k, $u)) {
                return true;
            }
        }

        return ($u ?: auth()->user())->can('registers.figures');
    }

    /** May write a certificate (a doctor). */
    public static function mayCertify($u = null): bool
    {
        return ($u ?: auth()->user())->can('clinic_document.issue');
    }

    // ------------------------------------------------------------------ numbers

    /** ACC-2026/0001: begins again each year; under a lock, so that two people never get the same. */
    public static function number($business_id, string $table, string $prefix, array $where = []): string
    {
        $start = $prefix.'-'.now()->year.'/';
        $last = DB::table($table)->where('business_id', $business_id)->where($where)->where('number', 'like', $start.'%')->lockForUpdate()
            ->orderByRaw('CAST(SUBSTRING(number, '.(strlen($start) + 1).') AS UNSIGNED) DESC')->value('number');

        return $start.str_pad((string) (((int) substr((string) $last, strlen($start))) + 1), 4, '0', STR_PAD_LEFT);
    }

    // ------------------------------------------------------------------ reading what was typed

    public static function text($in, $k, $n): ?string
    {
        return BloodBank::text($in, $k, $n);
    }

    /** One of these, or null. */
    public static function one($in, $k, array $of): ?string
    {
        $v = $in[$k] ?? null;

        return is_scalar($v) && in_array((string) $v, array_map('strval', $of), true) ? (string) $v : null;
    }

    /** A number within its limits, or an error on its field. */
    public static function amount($in, $k, $min, $max, array &$err, $dec = 0)
    {
        $v = str_replace([',', ' '], ['.', ''], trim((string) ($in[$k] ?? '')));
        if ($v === '') {
            return null;
        }
        if (! is_numeric($v) || $v < $min || $v > $max) {
            $err[$k] = __('theatre.e_value', ['what' => __('reg.f_'.$k), 'min' => $min, 'max' => $max]);

            return null;
        }

        return $dec ? round((float) $v, $dec) : (int) round((float) $v);
    }

    /** A day that has come (or an error on its field). */
    public static function past($in, $k, array &$err, bool $needed = false, ?Carbon $from = null, ?string $why = null): ?Carbon
    {
        $raw = trim((string) ($in[$k] ?? ''));
        $d = BloodBank::date($raw);
        if ($raw === '') {
            if ($needed) {
                $err[$k] = __('reg.e_date_needed');
            }
        } elseif (! $d || $d->year < 1900) {
            $err[$k] = __('reg.e_date');
        } elseif ($d->gt(today())) {
            $err[$k] = __('reg.e_future');
        } elseif ($from && $d->lt($from->copy()->startOfDay())) {
            $err[$k] = $why ?: __('reg.e_before', ['date' => $from->format('d/m/Y')]);
        } else {
            return $d;
        }

        return null;
    }

    /** A day to come (an appointment): after a given day, within a year and a half. */
    public static function coming($in, $k, array &$err, ?Carbon $after = null): ?Carbon
    {
        $raw = trim((string) ($in[$k] ?? ''));
        if ($raw === '') {
            return null;
        }
        $d = BloodBank::date($raw);
        $after = $after ?: today();
        if (! $d) {
            $err[$k] = __('reg.e_date');
        } elseif ($d->lte($after)) {
            $err[$k] = __('reg.e_after', ['date' => $after->format('d/m/Y')]);
        } elseif ($d->gt(today()->addMonths(18))) {
            $err[$k] = __('reg.e_far');
        } else {
            return $d;
        }

        return null;
    }

    // ------------------------------------------------------------------ patients

    public static function patient($business_id, $id): ?Contact
    {
        return $id ? Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find((int) $id) : null;
    }

    public static function sex(?Contact $c): ?string
    {
        $s = optional(optional($c)->patientDetails)->sex;

        return in_array($s, ['M', 'F'], true) ? $s : null;
    }

    public static function born(?Contact $c): ?Carbon
    {
        $d = optional(optional($c)->patientDetails)->date_of_birth;

        return $d ? Carbon::parse($d)->startOfDay() : null;
    }

    public static function age(?Contact $c, $on = null): ?int
    {
        $b = self::born($c);

        return $b ? (int) $b->diffInYears($on ? Carbon::parse($on) : today()) : null;
    }

    /** "3 months", "2 years" */
    public static function ageWords(?Carbon $born, $on = null): string
    {
        if (! $born) {
            return '';
        }
        $on = $on ? Carbon::parse($on) : today();
        $days = (int) $born->diffInDays($on);
        $months = (int) $born->diffInMonths($on);
        [$w, $n] = $days < 14 ? ['n_days', $days] : ($days < 92 ? ['n_weeks', intdiv($days, 7)] : ($months < 24 ? ['n_months', $months] : ['n_years', intdiv($months, 12)]));

        return trans_choice('reg.'.$w, $n, ['n' => $n]);
    }

    /** Under a name: file number, sex, age, phone. */
    public static function line(?Contact $c, bool $phone = true): string
    {
        if (! $c) {
            return '';
        }
        $sex = self::sex($c);

        return collect([optional($c->patientDetails)->file_number, $sex ? __('reg.sex_'.$sex) : null, self::ageWords(self::born($c)) ?: null, $phone ? self::phone($c) : null])->filter()->implode(' · ');
    }

    public static function phone(?Contact $c): ?string
    {
        return $c && strlen(preg_replace('/\D/', '', (string) $c->mobile)) >= 8 ? $c->mobile : null;
    }

    public static function dead(?Contact $c): bool
    {
        return (bool) optional(optional($c)->patientDetails)->deceased_at;
    }

    /** For a list to search in. */
    public static function find($business_id, string $q, ?string $only = null)
    {
        return Contact::leftjoin('patient_details as pd', 'contacts.id', '=', 'pd.contact_id')->where('contacts.business_id', $business_id)->onlyPatients()->whereNull('pd.deceased_at')
            ->when($only === 'young', fn ($w) => $w->where('pd.date_of_birth', '>=', today()->subYears(6)->toDateString()))
            ->when($only === 'women', fn ($w) => $w->where(fn ($x) => $x->where('pd.sex', 'F')->orWhereNull('pd.sex')))
            ->where(fn ($w) => $w->where('contacts.name', 'like', "%$q%")->orWhere('contacts.mobile', 'like', "%$q%")->orWhere('pd.file_number', 'like', "%$q%"))
            ->select('contacts.id', 'contacts.name', 'pd.file_number', 'pd.date_of_birth', 'pd.sex')->orderBy('contacts.name')->limit(20)->get()
            ->map(fn ($p) => ['id' => $p->id, 'text' => $p->name.($p->file_number ? ' ('.$p->file_number.')' : '').($p->date_of_birth ? ' · '.self::ageWords(Carbon::parse($p->date_of_birth)) : '')]);
    }

    /** Somebody without a file yet (a baby brought for a vaccine): a file with the little that is known. */
    public static function newPatient($business_id, array $f, $user_id): Contact
    {
        $name = mb_substr(preg_replace('/\s+/u', ' ', $f['name']), 0, 150);
        $parts = explode(' ', $name, 2);
        $c = (new ContactUtil())->createNewContact(['type' => 'customer', 'is_patient' => 1, 'contact_type' => 'individual', 'business_id' => $business_id, 'created_by' => $user_id,
            'name' => $name, 'first_name' => $parts[0], 'last_name' => $parts[1] ?? null, 'mobile' => ($f['phone'] ?? null) ?: '-', 'address_line_1' => $f['address'] ?? null, ])['data'];
        PatientDetail::create(['contact_id' => $c->id, 'business_id' => $business_id, 'file_number' => PatientDetail::generateFileNumber($business_id), 'sex' => $f['sex'] ?? null, 'date_of_birth' => $f['born'] ?? null,
            'mother_contact_id' => $f['mother_contact_id'] ?? null, 'next_of_kin_name' => $f['guardian'] ?? null, 'next_of_kin_phone' => $f['phone'] ?? null, ]);

        return Contact::with('patientDetails')->find($c->id);
    }

    /** The WhatsApp message ready to send: it never says why the hospital expects the person. */
    public static function whatsapp($business_id, ?string $phone, string $text): ?string
    {
        try {
            return $phone ? ClinicAppointments::whatsappLink($business_id, $phone, $text) : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    // ------------------------------------------------------------------ the bubble

    /** What waits, for this person. Never a name, and for the HIV register not even a disease. */
    public static function alerts($business_id, $u): array
    {
        $out = [];
        $add = function ($key, $n, $word, $url, $urgent = false) use (&$out) {
            if ($n) {
                $out[] = ['key' => $key.$n, 'title' => trans_choice('reg.'.$word, $n, ['n' => $n]), 'url' => url($url), 'urgent' => $urgent];
            }
        };
        if (self::may('injury', $u) && self::mayCertify($u)) {
            $add('reg_paper', InjuryCases::paperWaiting($business_id)->count(), 'al_paper', 'registers/accidents?show=todo', true);
        }
        if (self::may('tb', $u)) {
            $add('reg_tb', CareFollow::late($business_id, 'tb')->count(), 'al_tb', 'registers/tb');
            $add('reg_tbn', count(CareFollow::toEnter($business_id, 'tb')), 'al_tb_new', 'registers/tb', true);
        }
        if (self::may('hiv', $u)) {
            $n = CareFollow::late($business_id, 'hiv')->count() + CareFollow::late($business_id, 'baby')->count() + count(CareFollow::toEnter($business_id, 'hiv')) + HivTesting::toTell($business_id)->count();
            $add('reg_c', $n, 'al_quiet', 'registers/hiv');
        }
        if (self::may('vaccine', $u)) {
            $add('reg_vac', Vaccines::late($business_id)->count(), 'al_vaccine', 'registers/vaccines/late');
        }

        if (self::may('sickle', $u)) {
            $out = array_merge($out, SickleCare::alerts($business_id, $u));
        }
        if (self::may('mind', $u)) {
            $out = array_merge($out, MindCare::alerts($business_id, $u));
        }

        return $out;
    }
}
