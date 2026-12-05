<?php

namespace App\Utils;

use Carbon\Carbon;

/**
 * PosInnova (safety checks, step 1): the refusals shared by the clinical screens (delivery, antenatal care,
 * admission, morgue, consultation and nursing vitals). Each returns why the entry cannot be recorded, as a
 * message for the user, or null when it may be. They refuse only what cannot be true (a date still to come,
 * a male mother, a temperature of 370 °C); what is merely unusual is for the warnings of the later steps.
 */
class ClinicalChecks
{
    /** Minutes a typed time may be ahead of the server clock (clocks of phones and computers differ a little). */
    const CLOCK_SLACK_MINUTES = 15;

    /**
     * The limits of a vital sign that can be true, the same as the triage screen (VisitController::saveVitals).
     * key => [min, max, label key]
     */
    const VITALS = [
        'weight' => [0.5, 400, 'lang_v1.weight_kg'],
        'height' => [20, 260, 'lang_v1.height_cm'],
        'bp_systolic' => [40, 300, 'lang_v1.systolic'],
        'bp_diastolic' => [20, 200, 'lang_v1.diastolic'],
        'temperature' => [30, 45, 'lang_v1.temperature_c'],
        'pulse' => [20, 250, 'lang_v1.pulse_bpm'],
        'resp_rate' => [4, 80, 'checks.resp_rate'],
        'spo2' => [50, 100, 'lang_v1.spo2'],
    ];

    /**
     * A date or date and time typed in a clinical form (Y-m-d, Y-m-d H:i, the browser's 2026-12-05T10:30).
     * Null when empty, false when it cannot be read as a date.
     */
    public static function when($value)
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (! preg_match('/^\d{4}-\d{1,2}-\d{1,2}([ T]\d{1,2}:\d{2}(:\d{2})?)?$/', $value)) {
            return false;
        }
        try {
            $d = Carbon::parse(str_replace('T', ' ', $value));
        } catch (\Exception $e) {
            return false;
        }

        return $d->year < 1900 ? false : $d;
    }

    /**
     * A date that has happened: readable, not still to come and, when $not_before is given, not before it.
     * $what names the date for the message ("the date of death").
     */
    public static function pastDateRefusal($value, string $what, $not_before = null, ?string $before_what = null, bool $date_only = false): ?string
    {
        $d = self::when($value);
        if ($d === null) {
            return null;
        }
        if ($d === false) {
            return __('checks.date_unreadable', ['what' => $what]);
        }
        $limit = $date_only ? now()->endOfDay() : now()->addMinutes(self::CLOCK_SLACK_MINUTES);
        if ($d->gt($limit)) {
            return __('checks.date_future', ['what' => $what]);
        }
        if ($not_before) {
            $nb = $not_before instanceof Carbon ? $not_before->copy() : Carbon::parse($not_before);
            if ($date_only || strlen(trim((string) $value)) <= 10) {
                $nb = $nb->startOfDay();
            }
            if ($d->lt($nb)) {
                return __('checks.date_before', ['what' => $what, 'other' => $before_what]);
            }
        }

        return null;
    }

    /** A number typed in a form: null when empty, false when not a number. */
    public static function number($value)
    {
        if ($value === null || (is_string($value) && trim($value) === '')) {
            return null;
        }
        $value = str_replace(',', '.', trim((string) $value));

        return is_numeric($value) ? (float) $value : false;
    }

    /** A number, if given, between $min and $max ($integer: a whole number). */
    public static function rangeRefusal($value, $min, $max, string $what, bool $integer = false): ?string
    {
        $n = self::number($value);
        if ($n === null) {
            return null;
        }
        if ($n === false || $n < $min || $n > $max || ($integer && floor($n) != $n)) {
            return __('checks.out_of_range', ['what' => $what, 'min' => $min + 0, 'max' => $max + 0]);
        }

        return null;
    }

    /**
     * Vital signs: $values maps the VITALS keys to what was typed (missing keys are skipped). The upper blood
     * pressure must be above the lower one.
     */
    public static function vitalsRefusal(array $values): ?string
    {
        foreach (self::VITALS as $key => [$min, $max, $label]) {
            if (array_key_exists($key, $values)) {
                $integer = in_array($key, ['bp_systolic', 'bp_diastolic', 'pulse', 'resp_rate', 'spo2'], true);
                if ($r = self::rangeRefusal($values[$key], $min, $max, __($label), $integer)) {
                    return $r;
                }
            }
        }
        $sys = self::number($values['bp_systolic'] ?? null);
        $dia = self::number($values['bp_diastolic'] ?? null);
        if ($sys && $dia && $sys <= $dia) {
            return __('checks.bp_order');
        }

        return null;
    }

    /** The patient's sex as recorded ('M', 'F' or null). */
    public static function sexOf($contact): ?string
    {
        $sex = optional(optional($contact)->patientDetails)->sex;

        return in_array($sex, ['M', 'F'], true) ? $sex : null;
    }

    /** The patient's age in whole years on $on, or null when the birth date is not known. */
    public static function ageOn($contact, $on = null): ?int
    {
        $dob = optional(optional($contact)->patientDetails)->date_of_birth;
        if (empty($dob)) {
            return null;
        }

        return Carbon::parse($dob)->diffInYears($on ? Carbon::parse($on) : now(), false);
    }

    /**
     * A pregnancy or a delivery recorded for this patient on $on: not a man, and of an age at which a
     * pregnancy can be true (the message says which record to correct if the age or sex is wrong).
     */
    public static function motherRefusal($mother, $on = null): ?string
    {
        if (self::sexOf($mother) === 'M') {
            return __('checks.mother_male', ['name' => $mother->name]);
        }
        $age = self::ageOn($mother, $on);
        if ($age !== null && ($age < 9 || $age > 60)) {
            return __('checks.mother_age', ['name' => $mother->name, 'age' => $age]);
        }

        return null;
    }

    /** Fees and amounts typed in clinical forms: not below 0. */
    public static function amountRefusal($amount, string $what): ?string
    {
        return $amount !== null && (float) $amount < 0 ? __('checks.amount_negative', ['what' => $what]) : null;
    }
}
