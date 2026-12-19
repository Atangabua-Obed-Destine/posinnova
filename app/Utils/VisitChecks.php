<?php

namespace App\Utils;

use App\Visit;
use App\VisitCheck;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: repeat checks of the vital signs of a visit (table visit_vital_checks).
 *
 * Before, a second set of vitals was written over the first, so the emergency room could not see a blood pressure
 * falling. Now:
 *  - every save is a check of its own, kept with its time and who took it; a wrong one is crossed out (with why), never
 *    deleted; the visit keeps the latest value of each sign (visits.vitals_*), for the queue and the consultation;
 *  - the nurse says when to check again (visits.check_every_min). An emergency starts with the usual for its triage
 *    colour (red 15 min, orange 30, yellow 1 h, green none). The emergency board and the nurse's bubble say who is
 *    due or late;
 *  - the doctor is called (bubble, key vck{id}) when a check of an emergency or of a patient being watched shows a
 *    danger sign that was not there at the check before, or a fall (blood pressure, oxygen) or a rising pulse. The
 *    limits follow the child's age.
 */
class VisitChecks
{
    /** "Check again in": minutes. */
    const EVERY = [15, 30, 60, 120, 240];

    /** The usual for an emergency of each triage colour (App\Utils\ClinicEmergency). */
    const BY_TRIAGE = [1 => 15, 2 => 30, 3 => 60, 4 => null];

    /** Minutes after the time before a check is "late". */
    const LATE_AFTER = 5;

    /** check column => visit column */
    const FIELDS = [
        'weight' => 'vitals_weight', 'height' => 'vitals_height', 'bp_systolic' => 'vitals_bp_systolic', 'bp_diastolic' => 'vitals_bp_diastolic',
        'temperature' => 'vitals_temperature', 'pulse' => 'vitals_pulse', 'spo2' => 'vitals_spo2', 'resp_rate' => 'vitals_resp_rate',
    ];

    /** Hours a worrying check keeps calling the doctor. */
    const ALERT_HOURS = 12;

    private static $ready;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('visit_vital_checks') && Schema::hasColumn('visits', 'check_every_min');
    }

    /**
     * A visit that had vitals before checks were kept (or before this build) gets them as its first check, so the
     * new one does not hide them.
     */
    public static function keepOld(Visit $visit): void
    {
        if (! self::ready() || ! $visit->vitals_taken_at || VisitCheck::where('visit_id', $visit->id)->exists()) {
            return;
        }
        $row = [];
        foreach (self::FIELDS as $c => $f) {
            $row[$c] = $visit->{$f} ?: null;
        }
        if (! array_filter($row)) {
            return;
        }
        VisitCheck::create($row + ['business_id' => $visit->business_id, 'visit_id' => $visit->id, 'contact_id' => $visit->contact_id,
            'observed_at' => $visit->vitals_taken_at, 'note' => $visit->vitals_note, 'recorded_by' => $visit->vitals_taken_by]);
    }

    /** A new check from what was typed ([visit column => value or null]). */
    public static function record(Visit $visit, array $values, ?string $note, $coma_id, $user_id, $at = null): VisitCheck
    {
        $row = [];
        foreach (self::FIELDS as $c => $f) {
            $row[$c] = isset($values[$f]) && $values[$f] !== '' ? $values[$f] : null;
        }

        return VisitCheck::create($row + ['business_id' => $visit->business_id, 'visit_id' => $visit->id, 'contact_id' => $visit->contact_id,
            'observed_at' => $at ?: now(), 'note' => $note ?: null, 'coma_score_id' => $coma_id ?: null, 'recorded_by' => $user_id]);
    }

    /**
     * The visit shows the latest value of each sign among the checks still standing (a weight taken at the door stays
     * when only the blood pressure is checked again); its time and note are the latest check's. Not saved here.
     */
    public static function applyToVisit(Visit $visit): void
    {
        $live = VisitCheck::where('visit_id', $visit->id)->whereNull('struck_at')->orderByDesc('observed_at')->orderByDesc('id')->get();
        foreach (self::FIELDS as $c => $f) {
            $have = $live->first(fn ($r) => $r->{$c} !== null);
            $visit->{$f} = $have ? $have->{$c} : null;
        }
        // the two numbers of a blood pressure go together
        $bp = $live->first(fn ($r) => $r->bp_systolic !== null);
        $visit->vitals_bp_systolic = $bp ? $bp->bp_systolic : null;
        $visit->vitals_bp_diastolic = $bp ? $bp->bp_diastolic : null;
        $last = $live->first();
        $visit->vitals_taken_at = $last ? $last->observed_at : null;
        $visit->vitals_taken_by = $last ? $last->recorded_by : null;
        $visit->vitals_note = $last ? $last->note : null;
    }

    /** All the checks of a visit, oldest first (crossed-out ones too). */
    public static function forVisit($visit_id)
    {
        return self::ready() && $visit_id
            ? VisitCheck::where('visit_id', $visit_id)->with(['recordedBy', 'struckBy', 'coma'])->orderBy('observed_at')->orderBy('id')->get()
            : collect();
    }

    /** The latest check still standing. */
    public static function latest($visit_id): ?VisitCheck
    {
        return self::ready() && $visit_id ? VisitCheck::where('visit_id', $visit_id)->whereNull('struck_at')->orderByDesc('observed_at')->orderByDesc('id')->first() : null;
    }

    /** The check standing before this one in the same visit. */
    public static function before(VisitCheck $c): ?VisitCheck
    {
        return VisitCheck::where('visit_id', $c->visit_id)->whereNull('struck_at')->where('id', '!=', $c->id)
            ->where(fn ($w) => $w->where('observed_at', '<', $c->observed_at)->orWhere(fn ($s) => $s->where('observed_at', $c->observed_at)->where('id', '<', $c->id)))
            ->orderByDesc('observed_at')->orderByDesc('id')->first();
    }

    /** Age in whole years from a birth date, or null. */
    public static function age($date_of_birth): ?int
    {
        try {
            return $date_of_birth ? Carbon::parse($date_of_birth)->age : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Signs that cannot wait, by age (a baby's pulse of 150 is normal): pulse [low, high], breaths [low, high], the
     * lowest top number of the blood pressure. Oxygen below 90 % and a temperature below 35 or from 40 °C at any age.
     */
    public static function limits(?int $age): array
    {
        if ($age === null || $age >= 12) {
            return ['pulse' => [40, 130], 'rr' => [8, 30], 'sbp' => 90];
        }
        if ($age >= 5) {
            return ['pulse' => [60, 140], 'rr' => [12, 35], 'sbp' => 80];
        }
        if ($age >= 1) {
            return ['pulse' => [70, 160], 'rr' => [15, 45], 'sbp' => 70];
        }

        return ['pulse' => [90, 180], 'rr' => [20, 60], 'sbp' => 60];
    }

    /**
     * "Needs attention" (the yellow line of a chart; not a call): pulse and breaths outside the usual range for the age,
     * the top number of the blood pressure low (an adult's also high). Temperature from 38 or below 35 °C, oxygen below
     * 92 % at any age.
     */
    public static function normal(?int $age): array
    {
        if ($age === null || $age >= 12) {
            return ['pulse' => [50, 110], 'rr' => [10, 24], 'sbp' => [90, 160]];
        }
        if ($age >= 5) {
            return ['pulse' => [70, 120], 'rr' => [18, 30], 'sbp' => [85, null]];
        }
        if ($age >= 1) {
            return ['pulse' => [90, 140], 'rr' => [22, 40], 'sbp' => [80, null]];
        }

        return ['pulse' => [100, 160], 'rr' => [30, 50], 'sbp' => [70, null]];
    }

    /** Breaths per minute, whatever the record calls it (a check: resp_rate; the ward, the theatre: respiratory_rate). */
    private static function rr($c)
    {
        return $c->resp_rate ?? ($c->respiratory_rate ?? null);
    }

    /** Any sign out of the usual range for the age (the chart's yellow line). */
    public static function attention($c, ?int $age): bool
    {
        $l = self::normal($age);
        $t = $c->temperature !== null ? (float) $c->temperature : null;
        $rr = self::rr($c);

        return ($t !== null && $t > 0 && ($t < 35.0 || $t >= 38.0))
            || ($c->pulse !== null && $c->pulse !== '' && ($c->pulse < $l['pulse'][0] || $c->pulse > $l['pulse'][1]))
            || ($rr !== null && $rr !== '' && ($rr < $l['rr'][0] || $rr > $l['rr'][1]))
            || ($c->spo2 !== null && $c->spo2 !== '' && $c->spo2 < 92)
            || ($c->bp_systolic !== null && $c->bp_systolic !== '' && ($c->bp_systolic < $l['sbp'][0] || ($l['sbp'][1] && $c->bp_systolic > $l['sbp'][1])));
    }

    /** The danger signs of a check: [sign key => words]. */
    public static function signs($c, ?int $age): array
    {
        $l = self::limits($age);
        $rr = self::rr($c);
        $n = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
        $out = [];
        if ($c->bp_systolic && $c->bp_systolic < $l['sbp']) {
            $out['bp'] = __('vchecks.s_bp_low', ['v' => $c->bp_systolic.($c->bp_diastolic ? '/'.$c->bp_diastolic : '')]);
        }
        if ($c->spo2 && $c->spo2 < 90) {
            $out['spo2'] = __('vchecks.s_spo2_low', ['v' => $c->spo2]);
        }
        if ($c->pulse && $c->pulse > $l['pulse'][1]) {
            $out['pulse'] = __('vchecks.s_pulse_high', ['v' => $c->pulse]);
        } elseif ($c->pulse && $c->pulse < $l['pulse'][0]) {
            $out['pulse'] = __('vchecks.s_pulse_low', ['v' => $c->pulse]);
        }
        if ($rr && $rr > $l['rr'][1]) {
            $out['rr'] = __('vchecks.s_rr_high', ['v' => $rr]);
        } elseif ($rr && $rr < $l['rr'][0]) {
            $out['rr'] = __('vchecks.s_rr_low', ['v' => $rr]);
        }
        $t = $c->temperature !== null ? (float) $c->temperature : 0;
        if ($t > 0 && $t >= 40) {
            $out['temp'] = __('vchecks.s_temp_high', ['v' => $n($t)]);
        } elseif ($t > 0 && $t < 35) {
            $out['temp'] = __('vchecks.s_temp_low', ['v' => $n($t)]);
        }

        return $out;
    }

    /**
     * What should make the doctor come: danger signs that were not there at the check before (the same low blood
     * pressure again does not call twice), and a fall: the top number of the blood pressure down 20 or more to below
     * the safe line + 10, the oxygen down 4 or more to below 94 %, the pulse up 25 or more to above the fast line − 20.
     * (A blood pressure brought down from 190 by a treatment does not call.)
     */
    public static function worries($c, $before, ?int $age): array
    {
        $now = self::signs($c, $age);
        $was = $before ? self::signs($before, $age) : [];
        $out = array_values(array_diff_key($now, $was));
        if (! $before) {
            return $out;
        }

        return array_merge($out, self::falls($c, $before, $age, $now));
    }

    /**
     * A fall since the reading before (within 24 h): the top number of the blood pressure down 20 or more to below the
     * safe line + 10, the oxygen down 4 or more to below 94 %, the pulse up 25 or more to above the fast line − 20. A sign
     * already in danger is said by signs(), not twice.
     */
    public static function falls($c, $before, ?int $age, ?array $now = null): array
    {
        $now = $now ?? self::signs($c, $age);
        $at = $c->observed_at ?? ($c->taken_at ?? null);
        $was_at = $before->observed_at ?? ($before->taken_at ?? null);
        if ($at && $was_at && Carbon::parse($at)->diffInHours(Carbon::parse($was_at)) > 24) {
            return [];
        }
        $l = self::limits($age);
        $out = [];
        if ($c->bp_systolic && $before->bp_systolic && $before->bp_systolic - $c->bp_systolic >= 20 && $c->bp_systolic < $l['sbp'] + 10 && ! isset($now['bp'])) {
            $out[] = __('vchecks.f_bp', ['from' => $before->bp_systolic.'/'.$before->bp_diastolic, 'to' => $c->bp_systolic.'/'.$c->bp_diastolic]);
        }
        if ($c->spo2 && $before->spo2 && $before->spo2 - $c->spo2 >= 4 && $c->spo2 < 94 && ! isset($now['spo2'])) {
            $out[] = __('vchecks.f_spo2', ['from' => $before->spo2, 'to' => $c->spo2]);
        }
        if ($c->pulse && $before->pulse && $c->pulse - $before->pulse >= 25 && $c->pulse > $l['pulse'][1] - 20 && ! isset($now['pulse'])) {
            $out[] = __('vchecks.f_pulse', ['from' => $before->pulse, 'to' => $c->pulse]);
        }

        return $out;
    }

    /** The age of a patient (cached for the request), or null. */
    public static function ageOf($contact_id): ?int
    {
        static $cache = [];
        if (! $contact_id) {
            return null;
        }
        if (! array_key_exists($contact_id, $cache)) {
            $cache[$contact_id] = self::age(DB::table('patient_details')->where('contact_id', $contact_id)->value('date_of_birth'));
        }

        return $cache[$contact_id];
    }

    /** For the nurse who saved it: "Tell the doctor now: ..." or null. */
    public static function tellNow(VisitCheck $c, ?int $age): ?string
    {
        $w = self::worries($c, self::before($c), $age);

        return $w ? __('vchecks.tell_now', ['what' => implode(' · ', $w)]) : null;
    }

    /** "BP 120/80 · pulse 88 · SpO₂ 97% · 37.5 °C": the signs a nurse re-checks, from the visit (latest of each). */
    public static function shortLine($visit): string
    {
        $p = [];
        if ($visit->vitals_bp_systolic) {
            $p[] = __('wardcare.bp').' '.$visit->vitals_bp_systolic.'/'.$visit->vitals_bp_diastolic;
        }
        if ($visit->vitals_pulse) {
            $p[] = __('wardcare.pulse').' '.$visit->vitals_pulse;
        }
        if ($visit->vitals_spo2) {
            $p[] = 'SpO₂ '.$visit->vitals_spo2.'%';
        }
        if ($visit->vitals_resp_rate) {
            $p[] = __('wardcare.rr').' '.$visit->vitals_resp_rate;
        }
        if ($visit->vitals_temperature) {
            $p[] = rtrim(rtrim(number_format((float) $visit->vitals_temperature, 1, '.', ''), '0'), '.').' °C';
        }

        return implode(' · ', $p);
    }

    /** "every 30 min", "every 2 h" */
    public static function everyLabel($min): string
    {
        $min = (int) $min;

        return $min >= 60 && $min % 60 === 0 ? __('vchecks.every_h', ['n' => $min / 60]) : __('vchecks.every_min', ['n' => $min]);
    }

    /** The usual for an emergency of this triage colour, or null. */
    public static function usualFor($triage_level): ?int
    {
        return self::BY_TRIAGE[(int) $triage_level] ?? null;
    }

    /**
     * When the next check is due, for an open visit where checks are planned: ['at' => Carbon, 'state' => later|now|late,
     * 'min' => minutes to go (later) or past (now, late), 'every' => minutes]; else null.
     */
    public static function due($visit): ?array
    {
        if (! self::ready() || ! $visit->check_every_min || $visit->status !== 'open' || ! $visit->vitals_taken_at) {
            return null;
        }
        $at = Carbon::parse($visit->vitals_taken_at)->addMinutes((int) $visit->check_every_min);
        $past = (int) floor(($at->getTimestamp() - now()->getTimestamp()) / -60);
        if ($at->isFuture()) {
            return ['at' => $at, 'state' => 'later', 'min' => (int) ceil(now()->diffInSeconds($at) / 60), 'every' => (int) $visit->check_every_min];
        }

        return ['at' => $at, 'state' => $past > self::LATE_AFTER ? 'late' : 'now', 'min' => max(0, $past), 'every' => (int) $visit->check_every_min];
    }

    /**
     * For the nurse's bubble: the checks due now or late in open visits of the last two days:
     * {key, due, late, names, url} or null.
     */
    public static function forNurse($business_id, $user): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $visits = Visit::forBusiness($business_id)->where('status', 'open')->whereNotNull('check_every_min')->whereNotNull('vitals_taken_at')
            ->where('vitals_taken_at', '>=', now()->subDays(2))
            ->when(($loc = optional($user)->permitted_locations($business_id)) && $loc !== 'all', fn ($q) => $q->whereIn('location_id', (array) $loc))
            ->with('patient')->orderBy('vitals_taken_at')->limit(80)->get();
        $due = $visits->map(fn ($v) => ['v' => $v, 'd' => self::due($v)])->filter(fn ($x) => $x['d'] && $x['d']['state'] !== 'later')->values();
        if ($due->isEmpty()) {
            return null;
        }
        $late = $due->filter(fn ($x) => $x['d']['state'] === 'late')->count();
        $one = $due->count() === 1 ? $due->first()['v'] : null;
        $em = $due->contains(fn ($x) => $x['v']->type === 'emergency');

        return ['key' => 'vckdue', 'due' => $due->count(), 'late' => $late,
            'names' => $due->take(3)->map(fn ($x) => optional($x['v']->patient)->name)->filter()->implode(', '),
            'url' => $one ? url('visits/'.$one->id.'/vitals?return='.($one->type === 'emergency' ? 'emergency' : 'visit')) : ($em ? url('clinic/emergency') : url('visits')), ];
    }

    /**
     * For the doctor's alerts (WardCare::forDoctor): the latest check of each open emergency, or of a visit where checks
     * are planned, of the last 12 hours, when it worries; only for the visit's doctor (or any doctor when it has none).
     */
    public static function forDoctor($business_id, $user_id, $seen): array
    {
        if (! self::ready()) {
            return [];
        }
        $last = DB::table('visit_vital_checks')->select(DB::raw('MAX(id) as id'))->where('business_id', $business_id)
            ->whereNull('struck_at')->where('observed_at', '>=', now()->subHours(self::ALERT_HOURS))->groupBy('visit_id');
        $rows = VisitCheck::joinSub($last, 'x', 'x.id', '=', 'visit_vital_checks.id')
            ->join('visits as v', 'v.id', '=', 'visit_vital_checks.visit_id')
            ->leftJoin('contacts as c', 'c.id', '=', 'visit_vital_checks.contact_id')
            ->leftJoin('patient_details as pd', 'pd.contact_id', '=', 'visit_vital_checks.contact_id')
            ->where('v.status', 'open')->whereNull('v.deleted_at')
            ->where(fn ($w) => $w->where('v.type', 'emergency')->orWhereNotNull('v.check_every_min'))
            ->where(fn ($w) => $w->whereNull('v.doctor_id')->orWhere('v.doctor_id', $user_id))
            ->select('visit_vital_checks.*', 'c.name', 'pd.date_of_birth', 'v.type as visit_type')->limit(40)->get();
        $out = [];
        foreach ($rows as $r) {
            $key = 'vck'.$r->id;
            if (isset($seen[$key])) {
                continue;
            }
            $w = self::worries($r, self::before($r), self::age($r->date_of_birth));
            if (! $w) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => 'vitals', 'urgent' => true, 'icon' => 'fa-heartbeat',
                'title' => __('vchecks.al_title', ['name' => $r->name]),
                'sub' => implode(' · ', $w).' · '.__($r->visit_type === 'emergency' ? 'vchecks.al_emergency' : 'vchecks.al_waiting').' · '.$r->observed_at->format('H:i')];
        }

        return $out;
    }

    /** Where the doctor's alert leads: the visit's checks. */
    public static function openUrl($business_id, $id): ?string
    {
        $visit = self::ready() ? VisitCheck::where('business_id', $business_id)->where('id', (int) $id)->value('visit_id') : null;

        return $visit ? url('visits/'.$visit).'#visit_checks' : null;
    }

    /** Why this person may not cross out this check, or null. */
    public static function strikeRefusal(VisitCheck $c, $user, $reason): ?string
    {
        if ($c->struck_at) {
            return __('vchecks.err_strike_done');
        }
        $visit = $c->visit;
        if (! $visit || $visit->status !== 'open') {
            return __('vchecks.err_strike_closed');
        }
        if ((int) $c->recorded_by !== (int) $user->id && ! $user->hasRole('Admin#'.$c->business_id)) {
            return __('vchecks.err_strike_who');
        }
        if (mb_strlen(trim((string) $reason)) < 3) {
            return __('vchecks.err_strike_reason');
        }

        return null;
    }

    /**
     * Crossed out (entered by mistake): it stays shown struck through, with who and why; its coma score goes (it was
     * part of the same wrong save); the visit falls back on the checks still standing.
     */
    public static function strike(VisitCheck $c, $user, $reason): void
    {
        DB::transaction(function () use ($c, $user, $reason) {
            $c->struck_at = now();
            $c->struck_by = $user->id;
            $c->struck_reason = mb_substr(trim($reason), 0, 191);
            $c->save();
            if ($c->coma_score_id && ComaScore::ready()) {
                \App\ComaScore::where('id', $c->coma_score_id)->where('business_id', $c->business_id)->delete();
            }
            $visit = $c->visit;
            self::applyToVisit($visit);
            $visit->save();
        });
    }

    /** The checks standing, for the ward's chart when the patient is admitted (oldest first). */
    public static function forWard(Visit $visit)
    {
        return self::ready() ? VisitCheck::where('visit_id', $visit->id)->whereNull('struck_at')->orderBy('observed_at')->orderBy('id')->get() : collect();
    }
}
