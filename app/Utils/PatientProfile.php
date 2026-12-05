<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the facts every patient file needs - the sex, and the date of birth (or an age when the date is not
 * known, then marked as an estimate). Asked when a new patient books online (the public page), and completed at
 * check-in by reception when a file still lacks them (a booking from before, a patient registered in a hurry).
 * A patient not identified yet (emergency) is never held up.
 */
class PatientProfile
{
    const SEXES = ['M', 'F'];

    const MAX_YEARS = 120;

    const MAX_MONTHS = 60;   // a baby's age may be given in months

    /** What this patient's file still lacks: a list of 'sex', 'dob'. */
    public static function missing(int $bid, $contact_id): array
    {
        $pd = DB::table('patient_details')->where('business_id', $bid)->where('contact_id', (int) $contact_id)->first(['sex', 'date_of_birth', 'is_unidentified']);
        if ($pd && ! empty($pd->is_unidentified)) {
            return [];
        }
        $gaps = [];
        if (! $pd || ! in_array((string) $pd->sex, ['M', 'F', 'Other'], true)) {
            $gaps[] = 'sex';
        }
        if (! $pd || empty($pd->date_of_birth)) {
            $gaps[] = 'dob';
        }

        return $gaps;
    }

    /**
     * The birth date given as a date (YYYY-MM-DD) or as an age (years, or months for a baby).
     * $in: [dob_mode => date|age, date_of_birth, age_value, age_unit => years|months] (keys after $prefix).
     *
     * @return array{0: ?string, 1: bool, 2: ?string} [date, estimated, refusal]
     */
    public static function readDob(array $in, string $prefix = ''): array
    {
        $g = fn ($k) => $in[$prefix.$k] ?? null;
        if ($g('dob_mode') === 'age') {
            $raw = trim((string) $g('age_value'));
            $months = $g('age_unit') === 'months';
            if ($raw === '' || ! ctype_digit($raw)) {
                return [null, false, __('lang_v1.pf_age_invalid', ['max' => self::MAX_YEARS])];
            }
            $n = (int) $raw;
            if ($n > ($months ? self::MAX_MONTHS : self::MAX_YEARS)) {
                return [null, false, $months ? __('lang_v1.pf_age_months_invalid', ['max' => self::MAX_MONTHS]) : __('lang_v1.pf_age_invalid', ['max' => self::MAX_YEARS])];
            }

            return [($months ? Carbon::today()->subMonths($n) : Carbon::today()->subYears($n))->toDateString(), true, null];
        }
        $raw = trim((string) $g('date_of_birth'));
        if ($raw === '') {
            return [null, false, __('lang_v1.pf_dob_required')];
        }
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) || ! checkdate((int) substr($raw, 5, 2), (int) substr($raw, 8, 2), (int) substr($raw, 0, 4))) {
            return [null, false, __('lang_v1.pf_dob_invalid')];
        }
        $d = Carbon::parse($raw);
        if ($d->gt(Carbon::today())) {
            return [null, false, __('lang_v1.pf_dob_future')];
        }
        if ($d->lt(Carbon::today()->subYears(self::MAX_YEARS))) {
            return [null, false, __('lang_v1.pf_dob_old', ['max' => self::MAX_YEARS])];
        }

        return [$raw, false, null];
    }

    public static function sexRefusal($sex): ?string
    {
        return in_array((string) $sex, self::SEXES, true) ? null : __('lang_v1.pf_sex_required');
    }

    /**
     * At check-in: fills what the file lacks from the form (pf_ fields); refuses while something is still missing.
     * Returns null when the file is complete.
     */
    public static function completeAtCheckIn(int $bid, $contact_id, array $in): ?string
    {
        $gaps = self::missing($bid, $contact_id);
        if (! $gaps) {
            return null;
        }
        $set = [];
        if (in_array('sex', $gaps, true)) {
            if ($why = self::sexRefusal($in['pf_sex'] ?? null)) {
                return __('lang_v1.pf_complete_first', ['what' => $why]);
            }
            $set['sex'] = $in['pf_sex'];
        }
        if (in_array('dob', $gaps, true)) {
            [$dob, $est, $why] = self::readDob($in, 'pf_');
            if ($why) {
                return __('lang_v1.pf_complete_first', ['what' => $why]);
            }
            $set['date_of_birth'] = $dob;
            $set['dob_estimated'] = $est ? 1 : 0;
        }
        $exists = DB::table('patient_details')->where('business_id', $bid)->where('contact_id', (int) $contact_id)->exists();
        if ($exists) {
            DB::table('patient_details')->where('business_id', $bid)->where('contact_id', (int) $contact_id)->update($set + ['updated_at' => now()]);
        } else {
            \App\PatientDetail::create($set + ['business_id' => $bid, 'contact_id' => (int) $contact_id, 'file_number' => \App\PatientDetail::generateFileNumber($bid)]);
        }

        return null;
    }
}
