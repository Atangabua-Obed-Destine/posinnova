<?php

namespace App\Utils;

use App\BloodBag;
use App\BloodDonation;
use App\BloodDonor;
use App\BloodIssue;
use App\BloodRequest;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the blood bank: those who give, the bags, the tests, the stock. What happens for a patient
 * (asking, matching, giving out, the bedside) is in App\Utils\BloodCare.
 *
 *   a donor comes → questions and measures → blood taken → the bag waits for its tests → free → kept for a patient → out
 *
 * Rules:
 *   - no bag leaves before HIV, hepatitis B, hepatitis C and syphilis are all negative and its group is known
 *   - a positive test throws the bag away, stops the donor, and asks to call the donor back, quietly
 *   - what would harm the patient or the donor cannot be passed; what is a matter of judgement asks why
 *   - a test result of a donor is seen by the people of the blood bank only, and never written in the activity log
 */
class BloodBank
{
    const GROUPS = ['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'];

    /** product => days it keeps */
    const PRODUCTS = ['whole' => 35, 'red' => 42, 'plasma' => 365, 'platelets' => 5];

    const TESTS = ['hiv', 'hbv', 'hcv', 'syphilis'];

    /** Asked to a donor; "yes" = not today: for how many days (null = never again, 0 = later today). */
    const QUESTIONS = ['ill' => 14, 'empty' => 0, 'cut' => 365, 'risk' => 365, 'pregnant' => 180, 'hepatitis' => null, 'chronic' => null];

    const THROWN = ['past', 'tests', 'warm', 'looks', 'broken', 'reaction', 'other'];

    /** Days between two gifts: a man, a woman. */
    const REST = ['M' => 90, 'F' => 120];

    /** Days before its date when a bag is said to be used first. */
    const SOON = 7;

    /** Hours a bag is kept for a patient. */
    const HOLD = 72;

    /** In the stock of the bank. */
    const HERE = ['to_test', 'free', 'held'];

    protected static $ready = null;

    public static function available(): bool
    {
        return self::$ready ??= Schema::hasTable('blood_readings');
    }

    public static function on($business_id): bool
    {
        return self::available() && ClinicSettings::sectionOn($business_id, 'blood');
    }

    // ------------------------------------------------------------------ who may

    public static function mayWork($u = null): bool
    {
        return ($u ?: auth()->user())->can('blood.work');
    }

    public static function mayFollow($u = null): bool
    {
        return ($u ?: auth()->user())->can('blood.follow');
    }

    /** The stock by group, without the donors: whoever asks for blood looks there first. */
    public static function mayLook($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('blood.work') || $u->can('blood.ask') || $u->can('blood.follow');
    }

    // ------------------------------------------------------------------ which blood for whom

    /**
     * May this bag go to a patient of this group? 'same' | 'ok' | 'ask' (only with a reason) | 'no'.
     * No group known: O red cells, AB plasma, with a reason.
     */
    public static function fits($product, $bag, $patient): string
    {
        if (! in_array($bag, self::GROUPS, true)) {
            return 'no';
        }
        [$b, $bRh] = [rtrim($bag, '+-'), substr($bag, -1)];
        if (! in_array($patient, self::GROUPS, true)) {
            return $product === 'platelets' || ($product === 'plasma' ? $b === 'AB' : $b === 'O') ? 'ask' : 'no';
        }
        [$p, $pRh] = [rtrim($patient, '+-'), substr($patient, -1)];
        $red = $b === $p || $b === 'O' || $p === 'AB';
        $plasma = $b === $p || $b === 'AB' || $p === 'O';
        $rh = $bRh === '-' || $pRh === '+';
        if ($product === 'plasma') {
            return $plasma ? ($b === $p ? 'same' : 'ok') : 'no';
        }
        if ($product === 'platelets') {
            return $bag === $patient ? 'same' : ($plasma && $rh ? 'ok' : 'ask');
        }
        if (! $red) {
            return 'no';
        }
        if (! $rh || ($product === 'whole' && $b !== $p)) {
            return 'ask';
        }

        return $bag === $patient ? 'same' : 'ok';
    }

    /** What is said when it only goes with a reason. */
    public static function fitsWhy($product, $bag, $patient): string
    {
        if (! in_array($patient, self::GROUPS, true)) {
            return __('blood.q_no_group', ['bag' => $bag]);
        }
        if (substr($bag, -1) === '+' && substr($patient, -1) === '-' && $product !== 'plasma') {
            return __('blood.q_rh', ['bag' => $bag, 'patient' => $patient]);
        }

        return __('blood.q_other_group', ['bag' => $bag, 'patient' => $patient]);
    }

    /** The groups to look for, for this patient: without a reason needed. */
    public static function groupsFor($product, $patient): array
    {
        return array_values(array_filter(self::GROUPS, fn ($g) => in_array(self::fits($product, $g, $patient), ['same', 'ok'], true)));
    }

    /** "O positive", "a +", "B Rh neg" written anywhere → O+, A+, B-; null when it is not sure. */
    public static function readGroup($t): ?string
    {
        $t = mb_strtoupper(trim(strip_tags((string) $t)));
        $words = preg_replace('/(RHESUS|RH|GROUPE?|POSITIVE?|POSITIF|NÉGATIF|NEGATIF|NEGATIVE?|POS|NEG|NÉG)/u', ' ', $t);
        if (! preg_match('/(?<![A-Z])(AB|A|B|O|0)(?![A-Z])/u', $words, $m)) {
            return null;
        }
        $neg = (bool) preg_match('/NEG|NÉG|-/u', $t);
        $pos = (bool) preg_match('/POS|\+/u', $t);

        return $neg !== $pos ? ($m[1] === '0' ? 'O' : $m[1]).($pos ? '+' : '-') : null;
    }

    // ------------------------------------------------------------------ reading what was typed

    public static function text($in, $k, $n): ?string
    {
        return ($t = trim((string) ($in[$k] ?? ''))) !== '' ? mb_substr($t, 0, $n) : null;
    }

    /** A number within its limits, or an error on its field. */
    public static function number($in, $k, $min, $max, array &$err, $dec = 0)
    {
        $v = str_replace([',', ' '], ['.', ''], trim((string) ($in[$k] ?? '')));
        if ($v === '') {
            return null;
        }
        if (! is_numeric($v) || $v < $min || $v > $max) {
            $err[$k] = __('theatre.e_value', ['what' => __('blood.f_'.$k), 'min' => $min, 'max' => $max]);

            return null;
        }

        return $dec ? round((float) $v, $dec) : (int) round((float) $v);
    }

    public static function date($v): ?Carbon
    {
        try {
            return preg_match('/^\d{4}-\d\d-\d\d$/', trim((string) $v)) ? Carbon::createFromFormat('Y-m-d', trim($v))->startOfDay() : null;
        } catch (\Exception $e) {
            return null;
        }
    }

    // ------------------------------------------------------------------ a donor comes

    /** From what day may this person give again, after the last time? null = now. */
    public static function restUntil(BloodDonor $d): ?Carbon
    {
        $last = $d->given()->value('came_at');
        $until = $last ? Carbon::parse($last)->startOfDay()->addDays(self::REST[$d->sex] ?? self::REST['F']) : null;

        return $until && $until->gt(today()) ? $until : null;
    }

    /** May they give today? [ok|later|never, from which day, why]. */
    public static function canGive(BloodDonor $d): array
    {
        if ($d->fit === 'never') {
            return ['never', null, $d->fit_why];
        }
        $rest = self::restUntil($d);
        if ($d->fit === 'later' && $d->fit_from && $d->fit_from->gt(today()) && (! $rest || $d->fit_from->gte($rest))) {
            return ['later', $d->fit_from, $d->fit_why];
        }
        if ($rest) {
            return ['later', $rest, __('blood.r_rest')];
        }

        return ['ok', null, null];
    }

    /** What speaks against taking blood: [hard => [[why, days|null|Carbon]], soft => [why]]. */
    private static function against(array $q, array $m, $sex, $age, ?BloodDonor $d): array
    {
        $hard = $soft = [];
        foreach (self::QUESTIONS as $k => $days) {
            if (($q[$k] ?? '') === 'yes') {
                $hard[] = [__('blood.r_'.$k), $days];
            }
        }
        if ($m['weight'] !== null && $m['weight'] < 50) {
            $hard[] = [__('blood.r_weight', ['n' => $m['weight'] + 0]), 90];
        }
        $least = $sex === 'M' ? 13 : 12;
        if ($m['hb'] !== null && $m['hb'] < $least) {
            $hard[] = [__('blood.r_hb', ['n' => $m['hb'] + 0, 'min' => $least]), 90];
        }
        if ($m['temperature'] !== null && $m['temperature'] > 37.5) {
            $hard[] = [__('blood.r_temperature', ['n' => $m['temperature'] + 0]), 14];
        }
        if ($age < 18) {
            $hard[] = [__('blood.r_young'), today()->addYears(18 - $age)->startOfYear()];
        }
        if ($d) {
            [$can, $from, $why] = self::canGive($d);
            if ($can !== 'ok') {
                $hard[] = [$can === 'never' ? __('blood.r_never') : __('blood.r_later', ['date' => $from->format('d/m/Y'), 'why' => $why]), $can === 'never' ? null : $from];
            }
        }
        if ($age > 65) {
            $soft[] = __('blood.r_old', ['n' => $age]);
        }
        if ($m['hb'] === null) {
            $soft[] = __('blood.r_no_hb');
        }
        if ($m['bp_systolic'] !== null && ($m['bp_systolic'] < 100 || $m['bp_systolic'] > 180 || $m['bp_diastolic'] < 50 || $m['bp_diastolic'] > 100)) {
            $soft[] = __('blood.r_bp', ['n' => $m['bp_systolic'].'/'.$m['bp_diastolic']]);
        }
        if ($m['pulse'] !== null && ($m['pulse'] < 50 || $m['pulse'] > 110)) {
            $soft[] = __('blood.r_pulse', ['n' => $m['pulse']]);
        }

        return [$hard, $soft];
    }

    /** Somebody came to give: blood is taken, or it is written why not and from when to come back. */
    public static function donate($business_id, array $in, $user_id, $sure = false): BloodDonation
    {
        $err = [];
        $donor = ! empty($in['donor_id']) ? BloodDonor::forBusiness($business_id)->find((int) $in['donor_id']) : null;
        $sex = optional($donor)->sex ?: (in_array($in['sex'] ?? '', ['M', 'F'], true) ? $in['sex'] : null);
        $age = optional($donor)->age ?? self::number($in, 'age', 10, 99, $err);
        $who = ['phone' => self::text($in, 'phone', 40), 'id_number' => self::text($in, 'id_number', 60), 'address' => self::text($in, 'address', 190)];
        if (! $donor) {
            $who['name'] = self::text($in, 'name', 150);
            if (mb_strlen((string) $who['name']) < 3) {
                $err['name'] = __('blood.e_name');
            }
        }
        if (! $sex) {
            $err['sex'] = __('blood.e_sex');
        }
        if ($age === null && ! isset($err['age'])) {
            $err['age'] = __('blood.e_age');
        }
        $kind = in_array($in['kind'] ?? '', ['family', 'free'], true) ? $in['kind'] : null;
        if (! $kind) {
            $err['kind'] = __('blood.e_kind');
        }
        $for = null;
        if ($kind === 'family') {
            $for = \App\Contact::where('business_id', $business_id)->onlyPatients()->find((int) ($in['for_contact_id'] ?? 0));
            if (! $for) {
                $err['for_contact_id'] = __('blood.e_for');
            }
        }
        $q = [];
        foreach (self::QUESTIONS as $k => $days) {
            if ($k === 'pregnant' && $sex !== 'F') {
                continue;
            }
            $q[$k] = in_array($in['q'][$k] ?? '', ['yes', 'no'], true) ? $in['q'][$k] : null;
            if (! $q[$k]) {
                $err['q_'.$k] = __('theatre.e_answer');
            }
        }
        $m = ['weight' => self::number($in, 'weight', 20, 250, $err, 1), 'hb' => self::number($in, 'hb', 2, 25, $err, 1), 'bp_systolic' => self::number($in, 'bp_systolic', 50, 280, $err),
            'bp_diastolic' => self::number($in, 'bp_diastolic', 20, 180, $err), 'pulse' => self::number($in, 'pulse', 25, 220, $err), 'temperature' => self::number($in, 'temperature', 33, 43, $err, 1)];
        $decision = in_array($in['decision'] ?? '', ['give', 'later'], true) ? $in['decision'] : null;
        if (! $decision) {
            $err['decision'] = __('blood.e_decision');
        }
        $give = $decision === 'give';
        if ($give) {
            foreach (['weight', 'bp_systolic', 'bp_diastolic', 'pulse'] as $k) {
                if ($m[$k] === null && ! isset($err[$k])) {
                    $err[$k] = __('blood.e_measure');
                }
            }
        }
        $number = self::text($in, 'number', 40);
        if ($give && $number && BloodBag::forBusiness($business_id)->where('number', $number)->exists()) {
            $err['number'] = __('blood.e_number', ['n' => $number]);
        }
        $volume = self::number($in, 'volume', 50, 600, $err);
        $later_why = $decision === 'later' ? self::text($in, 'later_why', 190) : null;
        if ($decision === 'later' && mb_strlen((string) $later_why) < 3 && ! in_array('yes', $q, true)) {
            $err['later_why'] = __('theatre.e_why_words');
        }
        if ($err) {
            throw Stop::items($err);
        }

        [$hard, $soft] = self::against($q, $m, $sex, $age, $donor);
        $why = mb_substr(trim((string) ($in['why'] ?? '')), 0, 190);
        if ($give && $hard && ! $sure) {
            throw Stop::ask(array_merge([__('blood.q_cannot')], array_column($hard, 0)), false, __('blood.record_refused'));
        }
        $refused = ! $give || $hard;
        $need_why = ! $refused && $soft;
        $ask = $refused ? [] : $soft;
        if (! $donor && $who['phone'] && ! $sure && ($same = BloodDonor::forBusiness($business_id)->where('phone', $who['phone'])->first())) {
            $ask[] = __('blood.q_same_phone', ['name' => $same->name]);
        }
        if ($ask && (! $sure || ($need_why && mb_strlen($why) < 3))) {
            throw Stop::ask($ask, (bool) $need_why);
        }

        return DB::transaction(function () use ($business_id, $donor, $who, $sex, $age, $kind, $for, $q, $m, $refused, $hard, $later_why, $in, $why, $soft, $number, $volume, $user_id) {
            $born = today()->subYears($age)->startOfYear(); // few know the day: the year is enough
            $who = array_filter($who, fn ($x) => $x !== null);
            if (! $donor) {
                $donor = BloodDonor::create($who + ['business_id' => $business_id, 'sex' => $sex, 'date_of_birth' => $born,
                    'blood_group' => in_array($in['blood_group'] ?? '', self::GROUPS, true) ? $in['blood_group'] : null, 'fit' => 'ok', 'created_by' => $user_id]);
            } else {
                $donor->update($who + array_filter(['sex' => $donor->sex ? null : $sex, 'date_of_birth' => $donor->date_of_birth ? null : $born]));
            }
            $row = $m + ['business_id' => $business_id, 'donor_id' => $donor->id, 'kind' => $kind, 'for_contact_id' => optional($for)->id, 'came_at' => now(), 'answers' => $q, 'created_by' => $user_id];
            if ($refused) {
                $never = collect($hard)->contains(fn ($h) => $h[1] === null);
                $days = collect($hard)->pluck(1)->filter(fn ($x) => $x !== null)->map(fn ($x) => $x instanceof Carbon ? $x->copy() : today()->addDays($x));
                if (! $hard && ($in['later_days'] ?? '') === 'never') {
                    $never = true;
                } elseif (! $hard && in_array((string) ($in['later_days'] ?? ''), ['14', '30', '90', '180', '365'], true)) {
                    $days = collect([today()->addDays((int) $in['later_days'])]);
                }
                $from = $never || $days->isEmpty() ? null : $days->sortBy(fn ($x) => $x->timestamp)->last();
                $words = mb_substr(implode(' ', array_filter(array_merge(array_column($hard, 0), [$later_why]))), 0, 490);
                $don = BloodDonation::create($row + ['outcome' => 'refused', 'refused_why' => $words, 'back_from' => $from]);
                if ($donor->fit !== 'never') {
                    if ($never) {
                        $donor->update(['fit' => 'never', 'fit_from' => null, 'fit_why' => $words]);
                    } elseif ($from && $from->gt(today())) {
                        $donor->update(['fit' => 'later', 'fit_from' => $from, 'fit_why' => $words]);
                    }
                }

                return $don;
            }
            $don = BloodDonation::create($row + ['outcome' => 'given', 'volume' => $volume ?: 450, 'why_anyway' => $soft ? $why : null, 'donor_unwell' => self::text($in, 'donor_unwell', 250)]);
            $donor->update(['fit' => 'ok', 'fit_from' => null, 'fit_why' => null]);
            BloodBag::create(['business_id' => $business_id, 'number' => $number ?: self::newNumber($business_id), 'product' => 'whole', 'volume' => $volume ?: 450, 'source' => 'own', 'donation_id' => $don->id,
                'collected_on' => today(), 'expires_on' => today()->addDays(self::PRODUCTS['whole']), 'status' => 'to_test', 'created_by' => $user_id]);

            return $don;
        });
    }

    public static function newNumber($business_id): string
    {
        $util = new Util();
        do {
            $n = now()->format('y').'-'.str_pad($util->setAndGetReferenceCount('blood_bag', $business_id), 4, '0', STR_PAD_LEFT);
        } while (BloodBag::forBusiness($business_id)->where('number', $n)->exists());

        return $n;
    }

    /** The donor's file: who they are; and whether they may give, with the reason. */
    public static function changeDonor(BloodDonor $d, array $in, $user_id): void
    {
        $err = [];
        $name = self::text($in, 'name', 150);
        if (mb_strlen((string) $name) < 3) {
            $err['name'] = __('blood.e_name');
        }
        $age = self::number($in, 'age', 10, 99, $err);
        $fit = in_array($in['fit'] ?? '', ['ok', 'later', 'never'], true) ? $in['fit'] : $d->fit;
        $from = $fit === 'later' ? self::date($in['fit_from'] ?? '') : null;
        $why = self::text($in, 'fit_why', 490);
        if ($fit === 'later' && (! $from || $from->lte(today()))) {
            $err['fit_from'] = __('blood.e_from');
        }
        if ($fit !== $d->fit && mb_strlen((string) $why) < 3) {
            $err['fit_why'] = __('theatre.e_why_words');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $note = $fit !== $d->fit ? now()->format('d/m/Y').' · '.trim((string) optional(\App\User::find($user_id))->user_full_name).' · '.__('blood.fit_'.$fit).' · '.$why : null;
        $d->update(['name' => $name, 'phone' => self::text($in, 'phone', 40), 'id_number' => self::text($in, 'id_number', 60), 'address' => self::text($in, 'address', 190),
            'sex' => in_array($in['sex'] ?? '', ['M', 'F'], true) ? $in['sex'] : $d->sex, 'date_of_birth' => $age !== null && $age !== $d->age ? today()->subYears($age)->startOfYear() : $d->date_of_birth,
            'blood_group' => in_array($in['blood_group'] ?? '', self::GROUPS, true) ? $in['blood_group'] : $d->blood_group,
            'fit' => $fit, 'fit_from' => $from, 'fit_why' => $fit === 'ok' ? null : ($why ?: $d->fit_why), 'notes' => $note ? trim($note."\n".$d->notes) : $d->notes]);
    }

    /** The donor was told, face to face, and advised. */
    public static function told(BloodDonation $d, $user_id): void
    {
        $d->update(['told_at' => now(), 'told_by' => $user_id]);
    }

    // ------------------------------------------------------------------ the bags

    /** Bags from another blood bank (or brought by a family): one line each. */
    public static function receive($business_id, array $in, $user_id): array
    {
        $err = [];
        $facility = self::text($in, 'facility', 150);
        if (mb_strlen((string) $facility) < 3) {
            $err['facility'] = __('blood.e_facility');
        }
        $for = ! empty($in['for_contact_id']) ? \App\Contact::where('business_id', $business_id)->onlyPatients()->find((int) $in['for_contact_id']) : null;
        $tested = in_array($in['tested'] ?? '', ['yes', 'no'], true) ? $in['tested'] : null;
        if (! $tested) {
            $err['tested'] = __('blood.e_tested');
        }
        $rows = $seen = [];
        foreach (array_values((array) ($in['bags'] ?? [])) as $i => $r) {
            $number = self::text($r, 'number', 40);
            $group = in_array($r['group'] ?? '', self::GROUPS, true) ? $r['group'] : null;
            $until = self::date($r['expires_on'] ?? '');
            if (! $number && ! $group && ! $until) {
                continue; // an empty line
            }
            $say = [];
            if (! $number) {
                $say[] = __('blood.e_row_number');
            } elseif (isset($seen[mb_strtolower($number)]) || BloodBag::forBusiness($business_id)->where('number', $number)->exists()) {
                $say[] = __('blood.e_number', ['n' => $number]);
            }
            $seen[mb_strtolower((string) $number)] = 1;
            if (! $group) {
                $say[] = __('blood.e_row_group');
            }
            if (! $until) {
                $say[] = __('blood.e_row_date');
            } elseif ($until->lt(today())) {
                $say[] = __('blood.e_row_past');
            } elseif ($until->gt(today()->addDays(800))) {
                $say[] = __('blood.e_row_far');
            }
            if ($say) {
                $err['bags_'.$i] = implode(' ', $say);
            }
            $rows[] = ['number' => $number, 'blood_group' => $group, 'expires_on' => $until, 'product' => isset(self::PRODUCTS[$r['product'] ?? '']) ? $r['product'] : 'whole',
                'volume' => is_numeric($r['volume'] ?? null) ? max(20, min(1000, (int) $r['volume'])) : null];
        }
        if (! $rows) {
            $err['bags_0'] = __('blood.e_no_bag');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $yes = $tested === 'yes';

        return DB::transaction(fn () => array_map(fn ($r) => BloodBag::create($r + ['business_id' => $business_id, 'source' => 'other', 'facility' => $facility, 'for_contact_id' => optional($for)->id,
            'paid_elsewhere' => $for && ! empty($in['paid_elsewhere']) ? 1 : 0, 'status' => $yes ? 'free' : 'to_test', 'tested_elsewhere' => $yes ? 1 : 0,
            'tested_at' => $yes ? now() : null, 'tested_by' => $yes ? $user_id : null, 'created_by' => $user_id]), $rows));
    }

    /** May the results of this bag still be written, or corrected? */
    public static function testable(BloodBag $bag): bool
    {
        return ! $bag->tested_elsewhere && (in_array($bag->status, ['to_test', 'free'], true) || ($bag->status === 'thrown' && $bag->thrown_why === 'tests' && $bag->thrown_at && $bag->thrown_at->gt(now()->subDay())));
    }

    /** The results: what is known now; the bag is free when all four are negative and its group is known. */
    public static function test(BloodBag $bag, array $in, $user_id, $sure = false): BloodBag
    {
        return DB::transaction(function () use ($bag, $in, $user_id, $sure) {
            $bag = BloodBag::lockForUpdate()->findOrFail($bag->id);
            if (! self::testable($bag)) {
                throw new Stop(__('blood.e_not_testable', ['status' => __('blood.st_'.$bag->status)]));
            }
            $row = [];
            foreach (self::TESTS as $t) {
                $row['t_'.$t] = in_array($in['t'][$t] ?? '', ['neg', 'pos'], true) ? $in['t'][$t] : null;
            }
            $row['blood_group'] = in_array($in['blood_group'] ?? '', self::GROUPS, true) ? $in['blood_group'] : null;
            if (! array_filter($row)) {
                throw new Stop(__('blood.e_no_result'));
            }
            $donation = $bag->donation;
            $donor = optional($donation)->donor;
            $pos = array_keys(array_filter($row, fn ($v) => $v === 'pos'));
            $ask = [];
            $others = collect();
            if ($pos) {
                $ask[] = __('blood.q_pos', ['what' => implode(', ', array_map(fn ($k) => __('blood.'.substr($k, 2)), $pos))]);
                // the other bags of this donor: those still here leave the stock, those given are said at once
                $others = $donor ? BloodBag::where('business_id', $bag->business_id)->where('id', '!=', $bag->id)->whereHas('donation', fn ($q) => $q->where('donor_id', $donor->id))->get() : collect();
                $given = $others->where('donation_id', $bag->donation_id)->whereIn('status', ['out', 'used', 'sent'])->concat($others->where('donation_id', '!=', $bag->donation_id)->whereIn('status', ['out', 'used', 'sent'])
                    ->filter(fn ($x) => $x->collected_on && $x->collected_on->gt(today()->subYear())));
                $others = $others->whereIn('status', self::HERE);
                if ($others->isNotEmpty()) {
                    $ask[] = __('blood.q_pos_more', ['n' => $others->pluck('number')->implode(', ')]);
                }
                if ($given->isNotEmpty()) {
                    $ask[] = __('blood.q_pos_given', ['n' => $given->pluck('number')->implode(', ')]);
                }
            }
            if ($donor && $donor->blood_group && $row['blood_group'] && $donor->blood_group !== $row['blood_group']) {
                $ask[] = __('blood.q_donor_group', ['was' => $donor->blood_group, 'now' => $row['blood_group']]);
            }
            $changed = $bag->status !== 'to_test' && collect($row)->contains(fn ($v, $k) => $v !== $bag->$k);
            if ($changed) {
                $ask[] = __('blood.q_changed');
            }
            $why = mb_substr(trim((string) ($in['why'] ?? '')), 0, 190);
            if ($ask && (! $sure || ($changed && mb_strlen($why) < 3))) {
                throw Stop::ask($ask, $changed, $pos && ! $changed ? __('blood.record_pos') : null);
            }
            $row += ['tested_at' => now(), 'tested_by' => $user_id];
            $all = $row['blood_group'] && ! array_filter(self::TESTS, fn ($t) => $row['t_'.$t] !== 'neg');

            // the parts made from one gift share its tests
            $same = $bag->donation_id ? BloodBag::where('donation_id', $bag->donation_id)->lockForUpdate()->get()->filter(fn ($x) => self::testable($x)) : collect([$bag]);
            foreach ($same as $x) {
                $x->update($row + ($pos
                    ? ['status' => 'thrown', 'thrown_why' => 'tests', 'thrown_at' => now(), 'thrown_by' => $user_id, 'thrown_note' => $why ?: null]
                    : ['status' => $all ? 'free' : 'to_test', 'thrown_why' => null, 'thrown_at' => null, 'thrown_by' => null, 'thrown_note' => $changed ? $why : null]));
            }
            if ($bag->donation_id) { // the bag they were made from: its results follow, for the statistics
                BloodBag::where('donation_id', $bag->donation_id)->where('status', 'split')->get()->each->update($row);
            }
            foreach ($others->whereNotIn('id', $same->pluck('id')) as $x) {
                foreach (BloodIssue::where('bag_id', $x->id)->where('status', 'held')->get() as $i) {
                    $i->update(['status' => 'let_go', 'back_at' => now(), 'back_by' => $user_id, 'back_why' => __('blood.th_tests')]);
                }
                $x->update(['status' => 'thrown', 'thrown_why' => 'tests', 'thrown_at' => now(), 'thrown_by' => $user_id, 'thrown_note' => null]);
            }
            if ($donor) {
                if ($row['blood_group']) {
                    $donor->update(['blood_group' => $row['blood_group']]);
                }
                if ($pos) {
                    $donor->update(['fit' => 'never', 'fit_from' => null, 'fit_why' => __('blood.r_test')]);
                    $donation->update(['call_back' => 1, 'told_at' => null, 'told_by' => null]);
                } elseif ($donation->call_back && ! $donation->told_at) { // corrected: it was not positive
                    $donor->update(['fit' => 'ok', 'fit_from' => null, 'fit_why' => null]);
                    $donation->update(['call_back' => 0]);
                }
            }

            return $bag->refresh();
        });
    }

    public static function throwAway(BloodBag $bag, $reason, $note, $user_id): void
    {
        DB::transaction(function () use ($bag, $reason, $note, $user_id) {
            $bag = BloodBag::lockForUpdate()->findOrFail($bag->id);
            if (! in_array($bag->status, self::HERE, true)) {
                throw new Stop(__('blood.e_not_here', ['status' => __('blood.st_'.$bag->status)]));
            }
            if (! in_array($reason, self::THROWN, true) || $reason === 'tests') {
                throw new Stop(__('theatre.e_why'));
            }
            $note = trim((string) $note);
            if ($reason === 'other' && mb_strlen($note) < 3) {
                throw new Stop(__('theatre.e_why_words'));
            }
            foreach (BloodIssue::where('bag_id', $bag->id)->where('status', 'held')->get() as $i) {
                $i->update(['status' => 'let_go', 'back_at' => now(), 'back_by' => $user_id, 'back_why' => __('blood.th_'.$reason)]);
            }
            $bag->update(['status' => 'thrown', 'thrown_why' => $reason, 'thrown_note' => $note !== '' ? mb_substr($note, 0, 250) : null, 'thrown_at' => now(), 'thrown_by' => $user_id]);
        });
    }

    /** All the bags whose date has passed, at once. */
    public static function throwPast($business_id, $user_id): int
    {
        $l = BloodBag::forBusiness($business_id)->whereIn('status', self::HERE)->where('expires_on', '<', today())->get();
        foreach ($l as $bag) {
            self::throwAway($bag, 'past', null, $user_id);
        }

        return $l->count();
    }

    /** Given to another hospital. */
    public static function send(BloodBag $bag, $facility, $user_id): void
    {
        $facility = trim((string) $facility);
        if (mb_strlen($facility) < 3) {
            throw new Stop(__('blood.e_facility'));
        }
        DB::transaction(function () use ($bag, $facility, $user_id) {
            $bag = BloodBag::lockForUpdate()->findOrFail($bag->id);
            if ($bag->status !== 'free' || $bag->past) {
                throw new Stop(__('blood.e_not_free'));
            }
            $bag->update(['status' => 'sent', 'thrown_note' => mb_substr($facility, 0, 150), 'thrown_at' => now(), 'thrown_by' => $user_id]);
        });
    }

    /** Whole blood separated: red cells, plasma, platelets. */
    public static function split(BloodBag $bag, array $in, $user_id): array
    {
        return DB::transaction(function () use ($bag, $in, $user_id) {
            $bag = BloodBag::lockForUpdate()->findOrFail($bag->id);
            if ($bag->product !== 'whole' || ! in_array($bag->status, ['to_test', 'free'], true) || $bag->past) {
                throw new Stop(__('blood.e_split'));
            }
            $made = array_values(array_intersect(['red', 'plasma', 'platelets'], (array) ($in['parts'] ?? [])));
            if (count($made) < 2) {
                throw new Stop(__('blood.e_parts'));
            }
            $from = $bag->collected_on ?: today();
            $out = [];
            foreach ($made as $p) {
                $number = $bag->number.'-'.['red' => 'R', 'plasma' => 'P', 'platelets' => 'T'][$p];
                $until = $from->copy()->addDays(self::PRODUCTS[$p]);
                if ($until->lt(today())) {
                    throw new Stop(__('blood.e_split_old', ['what' => __('blood.p_'.$p)]));
                }
                if (BloodBag::forBusiness($bag->business_id)->where('number', $number)->exists()) {
                    throw new Stop(__('blood.e_number', ['n' => $number]));
                }
                $out[] = BloodBag::create(['number' => $number, 'product' => $p, 'parent_id' => $bag->id, 'volume' => ['red' => 250, 'plasma' => 200, 'platelets' => 50][$p], 'created_by' => $user_id,
                    'expires_on' => $until, 'paid_elsewhere' => $bag->paid_elsewhere ? 1 : 0, 'tested_elsewhere' => $bag->tested_elsewhere ? 1 : 0]
                    + $bag->only(['business_id', 'blood_group', 'source', 'facility', 'donation_id', 'for_contact_id', 'collected_on', 'status', 't_hiv', 't_hbv', 't_hcv', 't_syphilis', 'tested_at', 'tested_by']));
            }
            $bag->update(['status' => 'split']);

            return $out;
        });
    }

    // ------------------------------------------------------------------ the stock and the work of the day

    /** [product => [group => free bags]] of what may be given today. */
    public static function stock($business_id): array
    {
        $out = [];
        foreach (DB::table('blood_bags')->where('business_id', $business_id)->where('status', 'free')->where('expires_on', '>=', today()->toDateString())->groupBy('product', 'blood_group')
            ->select('product', 'blood_group', DB::raw('COUNT(*) as n'))->get() as $r) {
            $out[$r->product][$r->blood_group] = (int) $r->n;
        }

        return $out;
    }

    public static function board($business_id): array
    {
        $bags = fn () => BloodBag::forBusiness($business_id)->orderBy('expires_on')->orderBy('id');

        return [
            'stock' => self::stock($business_id), 'min' => (int) ClinicSettings::get($business_id, 'blood_min'),
            'requests' => BloodCare::waiting($business_id),
            'to_test' => $bags()->where('status', 'to_test')->where('expires_on', '>=', today())->with('donation.donor')->get(),
            'past' => $bags()->whereIn('status', self::HERE)->where('expires_on', '<', today())->get(),
            'soon' => $bags()->where('status', 'free')->whereBetween('expires_on', [today(), today()->addDays(self::SOON)])->get(),
            'held' => BloodIssue::forBusiness($business_id)->where('status', 'held')->with(['bag', 'patient', 'request'])->orderBy('matched_at')->get(),
            'out' => BloodIssue::forBusiness($business_id)->whereIn('status', ['out', 'running'])->with(['bag', 'patient', 'request.admission.ward'])->orderBy('out_at')->get(),
            'call_back' => BloodDonation::forBusiness($business_id)->where('call_back', 1)->whereNull('told_at')->with('donor')->orderBy('came_at')->get(),
        ];
    }

    /** Donors who could be called: the right group, fit, rested, with a phone. */
    public static function callable($business_id, array $groups, $limit = 30)
    {
        return BloodDonor::forBusiness($business_id)->whereIn('blood_group', $groups)->whereNotNull('phone')->where('fit', '!=', 'never')->orderBy('name')->limit(300)->get()
            ->filter(fn ($d) => self::canGive($d)[0] === 'ok')->take($limit)->values();
    }

    // ------------------------------------------------------------------ the follow-up

    public static function followUp($business_id, Carbon $from, Carbon $to): array
    {
        $in = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $came = BloodDonation::forBusiness($business_id)->whereBetween('came_at', $in)->get();
        $given = $came->where('outcome', 'given');
        $tests = BloodBag::forBusiness($business_id)->whereIn('donation_id', $given->pluck('id'))->whereNull('parent_id')->get();
        $thrown = BloodBag::forBusiness($business_id)->where('status', 'thrown')->whereBetween('thrown_at', $in)->get();
        $req = BloodRequest::forBusiness($business_id)->whereBetween('created_at', $in)->with(['issues', 'patient'])->get();
        $out = BloodIssue::forBusiness($business_id)->whereBetween('out_at', $in)->with(['bag', 'request', 'patient', 'readings', 'starter', 'finder'])->orderBy('out_at')->get();
        $run = $out->whereNotNull('started_at');
        $wait = $req->map(fn ($r) => $r->urgency !== 'planned' && ($f = $r->issues->whereNotNull('out_at')->min('out_at')) ? $r->created_at->diffInMinutes($f) : null)->filter(fn ($x) => $x !== null)->sort()->values();
        $look = $out->map(function ($i) {
            $w = [];
            if ($i->crossmatch === 'none') {
                $w[] = __('blood.w_no_match', ['why' => $i->why_anyway]);
            }
            if ($i->status === 'out' && $i->out_at->lt(now()->subHours(6))) {
                $w[] = __('blood.w_not_written');
            }
            if ($i->started_at && ! $i->second_id && ! $i->second_name) {
                $w[] = __('blood.w_alone', ['why' => $i->start_why]);
            }
            if ($i->started_at && $i->started_at->lt(now()->subMinutes(30)) && ! $i->readings->contains(fn ($r) => $r->taken_at->between($i->started_at->copy()->addMinutes(5), $i->started_at->copy()->addMinutes(30)))) {
                $w[] = __('blood.w_no_15');
            }
            if ($i->started_at && ($n = $i->started_at->diffInMinutes($i->ended_at ?: now())) > BloodCare::LONG + 15) {
                $w[] = __('blood.w_long', ['time' => TheatreSafety::minutes($n)]);
            }

            return ['i' => $i, 'what' => $w];
        })->filter(fn ($x) => $x['what'])->values();

        return [
            'from' => $from, 'to' => $to, 'came' => $came->count(), 'given' => $given->count(), 'family' => $given->where('kind', 'family')->count(), 'free' => $given->where('kind', 'free')->count(),
            'refused' => $came->where('outcome', 'refused')->count(), 'received' => BloodBag::forBusiness($business_id)->where('source', 'other')->whereNull('parent_id')->whereBetween('created_at', $in)->count(),
            'positive' => collect(self::TESTS)->mapWithKeys(fn ($t) => [$t => [$tests->whereNotNull('t_'.$t)->count(), $tests->where('t_'.$t, 'pos')->count()]]),
            'thrown' => $thrown->countBy('thrown_why')->sortDesc(), 'asked' => $req->count(), 'units' => (int) $req->sum('units'),
            'served' => $req->filter(fn ($r) => $r->issues->whereNotNull('out_at')->isNotEmpty())->count(), 'cancelled' => $req->where('status', 'cancelled')->count(),
            'nothing' => $req->where('cancel_reason', 'no_blood')->count(), 'reasons' => $req->countBy('reason')->sortDesc(), 'by_group' => $out->where('status', '!=', 'back')->countBy(fn ($i) => $i->bag->blood_group)->sortDesc(),
            'out' => $out->where('status', '!=', 'back')->count(), 'back' => $out->where('status', 'back')->count(), 'run' => $run->count(), 'patients' => $run->pluck('contact_id')->unique()->count(),
            'wait' => $wait->isEmpty() ? null : $wait[intdiv($wait->count(), 2)], 'reactions' => $out->whereNotNull('reaction_at')->values(), 'look' => $look,
            'call_back' => $came->where('call_back', true)->whereNull('told_at')->count(),
        ];
    }
}
