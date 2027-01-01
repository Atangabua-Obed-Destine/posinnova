<?php

namespace App\Utils;

use App\Admission;
use App\FluidDrip;
use App\FluidEntry;
use App\IcuDay;
use App\IcuHour;
use App\IcuLine;
use App\IcuOrder;
use App\IcuPump;
use App\IcuStay;
use App\NursingVital;
use App\User;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the hourly sheet of intensive care.
 *  - It opens for a patient in a bed and closes by itself when the stay ends (discharge, death).
 *  - An hour written here goes where such things already live: vital signs (nursing_vitals), coma score, urine and drips
 *    (FluidBalance), so the doctor is called by the same rules and nothing is typed twice. The sheet keeps only what had
 *    no place: mean pressure, sedation, breathing machine, tube, care given.
 *  - The doctor says what the machine must do (icu_orders); the nurse writes what it does; a difference is shown.
 *  - Limits: mean pressure 65 (Surviving Sepsis Campaign 2021); 6 ml per kg of the weight for the height, asked above 8,
 *    plateau at most 30 cmH2O (ARDSNet); light sedation 0 to -2 on the Richmond scale; cuff 20 to 30 cmH2O; low sugar
 *    under 70 mg/dl. They warn or ask; the doctor decides, and may set other goals for a patient.
 *  - A medicine on a syringe pump is a drip (its volume counts in the balance); here its dose is counted from the speed.
 */
class IntensiveCare
{
    const EVERY = [15, 30, 60, 120];

    const GRACE = 15;      // minutes after the hour was due before it is called late

    const MODES = ['vc', 'pc', 'simv', 'ps', 'cpap', 'niv'];

    /** What must be said for each way of breathing (and what is shown). */
    const NEEDS = ['vc' => ['vt', 'rate', 'peep', 'fio2'], 'pc' => ['pinsp', 'rate', 'peep', 'fio2'], 'simv' => ['vt', 'rate', 'ps', 'peep', 'fio2'],
        'ps' => ['ps', 'peep', 'fio2'], 'cpap' => ['peep', 'fio2'], 'niv' => ['ps', 'peep', 'fio2'], 'none' => []];

    const SETS = ['vt' => [10, 1000], 'rate' => [4, 80], 'pinsp' => [5, 50], 'ps' => [0, 40], 'peep' => [0, 25], 'fio2' => [21, 100]];

    const SEEN = ['plateau' => [5, 70], 'peak' => [5, 99], 'etco2' => [5, 120], 'cuff' => [0, 120]];

    const CARE = ['turn', 'mouth', 'eyes', 'suck', 'head', 'skin', 'wash'];

    const LINES = ['tube', 'trach', 'central', 'artery', 'bladder', 'stomach', 'drain'];

    const OUTS = ['planned', 'pulled', 'blocked', 'infect'];

    const ENDS = ['better', 'sent', 'stop'];

    /** The list of the day; the second group only with a breathing machine. */
    const DAY = ['food', 'pain', 'clots', 'ulcer', 'lines', 'skin', 'bowel', 'family'];

    const DAY_AIR = ['head', 'wake', 'alone'];

    const UNITS = ['ugkgmin', 'ugmin', 'ugkgh', 'mgkgh', 'mgh', 'iuh'];

    /** Usual medicines: unit, and the dose above which one is asked if it is right. */
    const DRUGS = ['Noradrenaline' => ['ugkgmin', 1], 'Adrenaline' => ['ugkgmin', 1], 'Dopamine' => ['ugkgmin', 20], 'Dobutamine' => ['ugkgmin', 20], 'Midazolam' => ['mgkgh', 0.2],
        'Propofol' => ['mgkgh', 4], 'Ketamine' => ['mgkgh', 4], 'Fentanyl' => ['ugkgh', 10], 'Morphine' => ['mgh', 10], 'Furosemide' => ['mgh', 40], 'Insulin' => ['iuh', 20]];

    const VT_GOAL = 6;

    const VT_MOST = 8;

    const PLATEAU = 30;

    const CUFF = [20, 30];

    const SUGAR_LOW = 70;

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('icu_stays');
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'wards');
    }

    /** In the menu: once a patient was watched so, or when a ward is called intensive care. */
    public static function used($business_id): bool
    {
        return self::on($business_id) && (IcuStay::forBusiness($business_id)->exists()
            || DB::table('wards')->where('business_id', $business_id)->where('name', 'regexp', 'intensi|r.?animation|(^|[^a-z])(icu|usi)([^a-z]|$)')->exists());
    }

    public static function mayWrite($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ($u->can('nursing.chart_vitals') || self::mayOrder($u));
    }

    public static function mayOrder($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && $u->can('consultation.create');
    }

    public static function maySee($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ($u->can('nursing.view') || self::mayWrite($u) || self::mayOrder($u));
    }

    /** One's own hour within a day; the doctor any. */
    public static function mayStrike(IcuHour $h, $u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ! $h->struck_at && ($u->can('hospital_charge.void') || self::mayOrder($u) || ((int) $h->written_by === (int) $u->id && $h->created_at->gt(now()->subDay())));
    }

    // ------------------------------------------------------------------ the stay

    public static function find($business_id, $id): IcuStay
    {
        $s = IcuStay::forBusiness($business_id)->whereHas('patient')->with(['patient.patientDetails', 'admission' => fn ($q) => $q->withTrashed()->with(['ward', 'bed', 'admittingDoctor'])])->findOrFail((int) $id);

        return self::settle($s);
    }

    /** The sheet open now for a stay in a bed, or null. */
    public static function of($admission_id): ?IcuStay
    {
        return self::ready() ? IcuStay::where('admission_id', $admission_id)->whereNull('ended_at')->latest('id')->first() : null;
    }

    /** The stay in the bed ended another way: the sheet ends at that hour. */
    public static function settle(IcuStay $s): IcuStay
    {
        $a = $s->admission;
        if ($s->ended_at || ($a && $a->status === 'active' && ! $a->trashed())) {
            return $s;
        }
        $when = Carbon::parse(optional($a)->discharge_date ?: now())->max($s->started_at);
        $s->update(['ended_at' => $when, 'end_why' => optional($a)->discharge_outcome === 'died' ? 'died' : 'left']);
        IcuLine::where('stay_id', $s->id)->whereNull('out_at')->update(['out_at' => $when, 'updated_at' => now()]);

        return $s;
    }

    private static function live(IcuStay $s): void
    {
        self::settle($s);
        if ($s->ended_at) {
            throw new Stop(__('icu.e_ended'));
        }
        if (R::dead($s->patient)) {
            throw new Stop(__('reg.e_dead'));
        }
    }

    private static function signed(array $in, $k, $min, $max, array &$err, string $what): ?int
    {
        $v = str_replace(["\u{2212}", ' '], ['-', ''], trim((string) (is_scalar($in[$k] ?? '') ? ($in[$k] ?? '') : 'x')));
        if ($v === '') {
            return null;
        }
        if (! preg_match('/^[+-]?\d+$/', $v) || (int) $v < $min || (int) $v > $max) {
            $err[$k] = __('theatre.e_value', ['what' => $what, 'min' => $min, 'max' => $max]);

            return null;
        }

        return (int) $v;
    }

    /** @return array the goals and the measures of the patient */
    private static function goals(array $in, array &$err): array
    {
        $d = ['reason' => R::text($in, 'reason', 300), 'goals' => R::text($in, 'goals', 500),
            'every_min' => in_array((int) ($in['every_min'] ?? 0), self::EVERY, true) ? (int) $in['every_min'] : 60,
            'height_cm' => ActBill::num($in, 'height_cm', 40, 220, $err, __('icu.f_height')),
            'kg' => ActBill::num($in, 'kg', 0.5, 300, $err, __('icu.f_kg'), 1),
            'map_min' => ActBill::num($in, 'map_min', 25, 110, $err, __('icu.f_map_min')),
            'spo2_min' => ActBill::num($in, 'spo2_min', 70, 99, $err, __('icu.f_spo2_min')),
            'spo2_max' => ActBill::num($in, 'spo2_max', 80, 100, $err, __('icu.f_spo2_max')),
            'rass_min' => self::signed($in, 'rass_min', -5, 4, $err, __('icu.f_rass_min')),
            'rass_max' => self::signed($in, 'rass_max', -5, 4, $err, __('icu.f_rass_max'))];
        foreach (['spo2', 'rass'] as $k) {
            if (! isset($err[$k.'_min'], $err[$k.'_max']) && $d[$k.'_min'] !== null && $d[$k.'_max'] !== null && $d[$k.'_min'] > $d[$k.'_max']) {
                $err[$k.'_max'] = __('icu.e_order');
            }
        }

        return $d;
    }

    /** What is proposed when the sheet is opened. */
    public static function usual(Admission $a): array
    {
        $age = R::age($a->patient);
        $w = FluidBalance::weight($a);

        return ['every_min' => 60, 'height_cm' => null, 'kg' => $w ? $w['kg'] : null, 'map_min' => $age === null || $age >= 12 ? 65 : null, 'spo2_min' => 92, 'spo2_max' => null, 'rass_min' => null, 'rass_max' => null, 'reason' => null, 'goals' => null];
    }

    public static function begin(Admission $a, array $in, User $by): IcuStay
    {
        if ($a->status !== 'active') {
            throw new Stop(__('lang_v1.admission_not_active'));
        }
        if (! $a->patient || R::dead($a->patient)) {
            throw new Stop(__('reg.e_dead'));
        }
        $err = [];
        $d = self::goals($in, $err);
        if (! $d['reason']) {
            $err['reason'] = __('icu.e_reason');
        }
        if ($err) {
            throw Stop::items($err);
        }

        return ActBill::alone($a->contact_id, function () use ($a, $d, $by) {
            if (self::of($a->id)) {
                throw new Stop(__('icu.e_open'));
            }

            return IcuStay::create($d + ['business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id, 'started_at' => now(), 'started_by' => $by->id]);
        });
    }

    public static function setGoals(IcuStay $s, array $in): void
    {
        self::live($s);
        $err = [];
        $d = self::goals($in, $err);
        if (! $d['reason']) {
            $err['reason'] = __('icu.e_reason');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $s->update($d);
    }

    public static function end(IcuStay $s, array $in, User $by): void
    {
        self::live($s);
        $why = R::one($in, 'end_why', self::ENDS);
        $note = R::text($in, 'end_note', 300);
        if (! $why) {
            throw Stop::items(['end_why' => __('icu.e_end_why')]);
        }
        $ask = [];
        if (($o = $s->orders()->first()) && $o->mode !== 'none') {
            $ask[] = __('icu.a_end_air');
        }
        if ($s->lines()->whereNull('out_at')->whereIn('kind', ['tube', 'trach'])->exists()) {
            $ask[] = __('icu.a_end_tube');
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }
        $s->update(['ended_at' => now(), 'ended_by' => $by->id, 'end_why' => $why, 'end_note' => $note]);
    }

    // ------------------------------------------------------------------ weight and breathing machine

    /** The weight for the height (ARDSNet), for an adult whose height is known: lungs do not grow with fat. */
    public static function lungKg(IcuStay $s): ?float
    {
        $age = R::age($s->patient);
        $sex = R::sex($s->patient);
        if (! $s->height_cm || ! $sex || $age === null || $age < 16 || $s->height_cm < 135) {
            return null;
        }

        return round(($sex === 'M' ? 50 : 45.5) + 0.91 * ($s->height_cm - 152.4), 1);
    }

    /** The weight that one breath is counted with: for the height, or for a child the real weight. */
    public static function breathKg(IcuStay $s): ?float
    {
        $age = R::age($s->patient);

        return self::lungKg($s) ?: ($age !== null && $age < 16 && $s->kg ? (float) $s->kg : null);
    }

    /** "VT 420 ml · 16/min · PEEP 5 · FiO2 40 %" */
    public static function sets($o): string
    {
        return collect(self::NEEDS[$o->mode] ?? [])->filter(fn ($k) => $o->$k !== null)->map(fn ($k) => __('icu.s_'.$k, ['n' => $o->$k]))->implode(' · ');
    }

    /** @return array the mode and its settings, those not asked left empty */
    private static function machine(array $in, array &$err, bool $all): array
    {
        $d = ['mode' => R::one($in, 'mode', array_merge(self::MODES, ['none']))] + array_fill_keys(array_keys(self::SETS), null);
        foreach (self::NEEDS[$d['mode']] ?? [] as $k) {
            $d[$k] = ActBill::num($in, $k, self::SETS[$k][0], self::SETS[$k][1], $err, __('icu.f_'.$k));
            if ($all && $d[$k] === null && ! isset($err[$k])) {
                $err[$k] = __('icu.e_need');
            }
        }

        return $d;
    }

    /** What the doctor asks of the machine; mode "none": the patient breathes alone. */
    public static function order(IcuStay $s, array $in, User $by): IcuOrder
    {
        self::live($s);
        $err = [];
        $d = self::machine($in, $err, true);
        if (! $d['mode']) {
            $err['mode'] = __('icu.e_mode');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $ask = [];
        $kg = self::breathKg($s);
        if ($d['vt'] && $kg && $d['vt'] / $kg > self::VT_MOST + 0.05) {
            $ask[] = __('icu.a_vt', ['n' => round($d['vt'] / $kg, 1), 'kg' => $kg, 'good' => (int) round($kg * self::VT_GOAL)]);
        } elseif ($d['vt'] && ! $kg) {
            $ask[] = __('icu.a_no_height');
        }
        if ($d['pinsp'] && $d['pinsp'] + $d['peep'] > self::PLATEAU) {
            $ask[] = __('icu.a_press', ['n' => $d['pinsp'] + $d['peep']]);
        }
        if ($d['peep'] > 15) {
            $ask[] = __('icu.a_peep', ['n' => $d['peep']]);
        }
        $why = R::text($in, 'why', 190);
        if ($ask && (empty($in['sure']) || mb_strlen((string) $why) < 4)) {
            throw Stop::ask($ask, true);
        }

        return IcuOrder::create($d + ['business_id' => $s->business_id, 'stay_id' => $s->id, 'note' => R::text($in, 'note', 300), 'why' => $ask ? $why : null, 'ordered_by' => $by->id]);
    }

    /** What the machine does differently from what was asked: words, or null. */
    public static function different(?IcuOrder $o, IcuHour $h): ?string
    {
        if (! $o || ! $h->mode) {
            return null;
        }
        $now = $h->mode === 'none' ? __('icu.m_none') : __('icu.m_'.$h->mode);
        if ($o->mode !== $h->mode) {
            return __('icu.d_mode', ['now' => $now, 'asked' => __('icu.m_'.$o->mode)]);
        }
        $out = [];
        foreach (self::NEEDS[$o->mode] as $k) {
            if ($h->$k !== null && $o->$k !== null && abs($h->$k - $o->$k) > ($k === 'vt' ? $o->vt * 0.1 : ($k === 'fio2' ? 5 : 0))) {
                $out[] = __('icu.d_set', ['what' => __('icu.f_'.$k), 'now' => $h->$k, 'asked' => $o->$k]);
            }
        }

        return $out ? implode(' · ', $out) : null;
    }

    /** The order that counted at an hour. */
    public static function orderAt(IcuStay $s, Carbon $at, $orders = null): ?IcuOrder
    {
        return ($orders ?? $s->orders()->get())->first(fn ($o) => $o->created_at->lte($at->copy()->addMinutes(5)));
    }

    // ------------------------------------------------------------------ one hour

    public static function map($sys, $dia): ?int
    {
        return $sys && $dia ? (int) round(($sys + 2 * $dia) / 3) : null;
    }

    /** Blood sugar in mg/dl from what the meter of the ward shows. */
    public static function sugar(array $in, array &$err): ?int
    {
        $unit = R::one($in, 'sugar_unit', ['mgdl', 'gl', 'mmol']) ?: 'mgdl';
        [$min, $max, $x] = ['mgdl' => [10, 900, 1], 'gl' => [0.1, 9, 100], 'mmol' => [0.5, 50, 18.016]][$unit];
        $v = ActBill::num($in, 'sugar', $min, $max, $err, __('icu.f_sugar'), 2);

        return $v === null ? null : (int) round($v * $x);
    }

    private static function when(IcuStay $s, array $in, array &$err): Carbon
    {
        $day = BloodBank::date($in['on'] ?? null) ?: today();
        $t = trim((string) ($in['time'] ?? ''));
        if (! preg_match('/^(\d{1,2})[:hH](\d{2})?$/', $t, $m) || $m[1] > 23 || (int) ($m[2] ?? 0) > 59) {
            $err['time'] = __('icu.e_time');

            return now();
        }
        $at = $day->copy()->startOfDay()->setTime((int) $m[1], (int) ($m[2] ?? 0));
        if ($at->gt(now()->addMinutes(5))) {
            $err['time'] = __('fluid.in_future');
        } elseif ($at->lt(now()->subHours(24))) {
            $err['time'] = __('fluid.too_old');
        } elseif ($at->lt(Carbon::parse($s->admission->admission_date)->startOfMinute())) {
            $err['time'] = __('fluid.before_stay');
        }

        return $at->min(now());
    }

    /** @return array [IcuHour, string[] what the nurse is told at once] */
    public static function hour(IcuStay $s, array $in, User $by): array
    {
        self::live($s);
        $err = [];
        $at = self::when($s, $in, $err);
        $v = ['bp_systolic' => null, 'bp_diastolic' => null, 'pulse' => null, 'respiratory_rate' => null, 'spo2' => null, 'temperature' => null, 'pain_score' => null];
        foreach (['bp_systolic' => [20, 300], 'bp_diastolic' => [10, 200], 'pulse' => [10, 300], 'respiratory_rate' => [0, 120], 'spo2' => [30, 100], 'temperature' => [25, 45], 'pain_score' => [0, 10]] as $k => [$min, $max]) {
            $v[$k] = ActBill::num($in, $k, $min, $max, $err, __('icu.f_'.$k), $k === 'temperature' ? 1 : 0);
        }
        if ($v['bp_systolic'] && ! $v['bp_diastolic'] && ! isset($err['bp_diastolic'])) {
            $err['bp_diastolic'] = __('icu.e_two');
        } elseif ($v['bp_diastolic'] && ! $v['bp_systolic'] && ! isset($err['bp_systolic'])) {
            $err['bp_systolic'] = __('icu.e_two');
        } elseif ($v['bp_systolic'] && $v['bp_systolic'] <= $v['bp_diastolic']) {
            $err['bp_diastolic'] = __('checks.bp_order');
        }
        $v['blood_sugar'] = self::sugar($in, $err);
        $read = ActBill::num($in, 'map', 15, 200, $err, __('icu.f_map'));
        $d = ['map' => $read ?: self::map($v['bp_systolic'], $v['bp_diastolic']), 'map_read' => (bool) $read, 'rass' => self::signed($in, 'rass', -5, 4, $err, __('icu.f_rass')),
            'urine_ml' => ActBill::num($in, 'urine_ml', 0, 3000, $err, __('icu.f_urine')), 'care' => implode(',', array_values(array_intersect(self::CARE, (array) ($in['care'] ?? [])))) ?: null, 'note' => R::text($in, 'note', 500)];
        $d += self::machine($in, $err, false);
        foreach (self::SEEN as $k => [$min, $max]) {
            $d[$k] = $d['mode'] && $d['mode'] !== 'none' ? ActBill::num($in, $k, $min, $max, $err, __('icu.f_'.$k)) : null;
        }
        $coma = ComaScore::ready() ? ComaScore::read($in, $gcs) : null;
        if (! empty($gcs)) {
            $err['gcs'] = $gcs;
        }
        if ($err) {
            throw Stop::items($err);
        }
        $vital = collect($v)->contains(fn ($x) => $x !== null);
        if (! $vital && ! $coma && $d['rass'] === null && $d['urine_ml'] === null && ! $d['care'] && ! $d['note'] && ! collect(self::SEEN)->keys()->contains(fn ($k) => $d[$k] !== null)) {
            throw new Stop(__('icu.e_empty'));
        }

        return ActBill::alone($s->contact_id, function () use ($s, $in, $by, $at, $v, $d, $coma, $vital) {
            $token = R::text($in, 'token', 40);
            if ($token && IcuHour::where('token', $token)->exists()) {
                throw new Stop(__('fluid.just_written'));
            }
            $near = $s->hours()->whereNull('struck_at')->whereBetween('at', [$at->copy()->subMinutes(7), $at->copy()->addMinutes(7)])->first();
            if ($near && empty($in['sure'])) {
                throw Stop::ask([__('icu.a_twice', ['time' => $near->at->format('H:i'), 'who' => trim((string) optional($near->by)->user_full_name)])]);
            }
            $nv = $vital ? NursingVital::create($v + ['business_id' => $s->business_id, 'admission_id' => $s->admission_id, 'contact_id' => $s->contact_id, 'observed_at' => $at, 'recorded_by' => $by->id]) : null;
            $c = $coma ? ComaScore::record($s->business_id, $s->contact_id, $coma, ['admission_id' => $s->admission_id, 'visit_id' => $s->admission->visit_id, 'nursing_vital_id' => optional($nv)->id], $by->id, $at) : null;
            $e = null;
            if ($d['urine_ml'] !== null && FluidBalance::ready()) {
                try {
                    $e = FluidBalance::add($s->admission, ['dir' => 'out', 'way' => 'urine', 'amount_ml' => $d['urine_ml'], 'zero' => 1, 'how' => 'measured', 'at' => $at->format('Y-m-d H:i:s')], $by->id);
                } catch (FluidException $x) {
                    throw Stop::items(['urine_ml' => $x->getMessage()]);
                }
            }
            $h = IcuHour::create($d + ['business_id' => $s->business_id, 'stay_id' => $s->id, 'at' => $at, 'nursing_vital_id' => optional($nv)->id, 'coma_score_id' => optional($c)->id, 'fluid_entry_id' => optional($e)->id, 'written_by' => $by->id, 'token' => $token]);
            $h->setRelation('vital', $nv)->setRelation('coma', $c);

            return [$h, $at->gt(now()->subHours(3)) ? self::worries($s, $h) : []];
        });
    }

    /** What is wrong in an hour: what calls the doctor. Danger in the vital signs comes from the rules of the whole hospital. */
    public static function worries(IcuStay $s, IcuHour $h): array
    {
        $out = [];
        $v = $h->vital;
        if ($v) {
            $age = R::age($s->patient);
            $out = array_values(VisitChecks::signs($v, $age));
            $prev = NursingVital::where('admission_id', $s->admission_id)->where('id', '!=', $v->id)->where('observed_at', '<=', $v->observed_at)->orderByDesc('observed_at')->orderByDesc('id')->first();
            $out = array_merge($out, $prev ? array_values(VisitChecks::falls($v, $prev, $age)) : []);
        }
        if ($h->coma && ($t = ComaScore::tellNow($h->coma))) {
            $out[] = rtrim($t, '. ');
        }

        return array_merge($out, self::own($s, $h));
    }

    /** What only this sheet knows. */
    public static function own(IcuStay $s, IcuHour $h): array
    {
        $out = [];
        $v = $h->vital;
        if ($h->map && $s->map_min && $h->map < $s->map_min) {
            $out[] = __('icu.w_map', ['n' => $h->map, 'min' => $s->map_min]);
        }
        if ($v && $v->spo2 && $v->spo2 >= 90 && $s->spo2_min && $v->spo2 < $s->spo2_min) {
            $out[] = __('icu.w_spo2', ['n' => $v->spo2, 'min' => $s->spo2_min]);
        }
        if ($v && $v->spo2 && $s->spo2_max && $v->spo2 > $s->spo2_max && $h->fio2 > 21) {
            $out[] = __('icu.w_spo2_high', ['n' => $v->spo2, 'max' => $s->spo2_max]);
        }
        if ($v && $v->blood_sugar && $v->blood_sugar < self::SUGAR_LOW) {
            $out[] = __('icu.w_sugar', ['n' => $v->blood_sugar]);
        }
        if ($h->plateau > self::PLATEAU) {
            $out[] = __('icu.w_plateau', ['n' => $h->plateau]);
        }
        $kg = self::breathKg($s);
        if ($h->vt && $kg && $h->vt / $kg > self::VT_MOST + 0.05 && ! (($o = self::orderAt($s, $h->at)) && $o->vt && $h->vt <= $o->vt * 1.1)) { // (not when the doctor asked for it)
            $out[] = __('icu.w_vt', ['n' => round($h->vt / $kg, 1)]);
        }
        if ($h->cuff !== null && ($h->cuff < self::CUFF[0] || $h->cuff > self::CUFF[1])) {
            $out[] = __($h->cuff < self::CUFF[0] ? 'icu.w_cuff_low' : 'icu.w_cuff_high', ['n' => $h->cuff]);
        }
        if ($h->rass !== null && (($s->rass_min !== null && $h->rass < $s->rass_min) || ($s->rass_max !== null && $h->rass > $s->rass_max))) {
            $out[] = __($s->rass_min !== null && $h->rass < $s->rass_min ? 'icu.w_rass_deep' : 'icu.w_rass_light', ['n' => self::plus($h->rass)]);
        }
        if ($x = self::different(self::orderAt($s, $h->at), $h)) {
            $out[] = $x;
        }

        return $out;
    }

    public static function plus($n): string
    {
        return $n > 0 ? '+'.$n : ($n < 0 ? "\u{2212}".abs($n) : '0');
    }

    /** Written by mistake: crossed out on the sheet; its vital signs, coma score and urine are taken out of the patient's charts. */
    public static function strike(IcuStay $s, $id, array $in, User $by): void
    {
        $h = $s->hours()->findOrFail((int) $id);
        if (! self::mayStrike($h, $by)) {
            throw new Stop(__('icu.e_strike'));
        }
        $why = R::text($in, 'why_strike', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['why_strike' => __('theatre.e_why_words')]);
        }
        ActBill::alone($s->contact_id, function () use ($h, $why, $by) {
            $v = $h->vital;
            $c = $h->coma;
            $was = $v ? array_filter($v->only(['bp_systolic', 'bp_diastolic', 'pulse', 'respiratory_rate', 'spo2', 'temperature', 'pain_score', 'blood_sugar']), fn ($x) => $x !== null) : [];
            if ($c) {
                $was['coma'] = ComaScore::short($c);
                $c->delete();
            }
            if ($v) {
                $v->delete();
            }
            if ($h->fluid_entry_id && ($e = FluidEntry::valid()->find($h->fluid_entry_id))) {
                FluidBalance::void($e, $why, $by->id);
            }
            $h->update(['was' => $was, 'struck_at' => now(), 'struck_by' => $by->id, 'struck_why' => $why, 'nursing_vital_id' => null, 'coma_score_id' => null]);
        });
    }

    // ------------------------------------------------------------------ tubes and catheters

    public static function line(IcuStay $s, array $in, User $by): IcuLine
    {
        self::live($s);
        $err = [];
        $kind = R::one($in, 'kind', self::LINES);
        if (! $kind) {
            $err['kind'] = __('icu.e_line');
        }
        $on = BloodBank::date($in['put_on'] ?? null);
        if (! $on || $on->gt(today()) || $on->lt(today()->subDays(365))) {
            $err['put_on'] = __('icu.e_put_on');
        }
        $detail = R::text($in, 'detail', 120);
        if ($kind === 'tube' && ! $detail) {
            $err['detail'] = __('icu.e_tube');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $air = in_array($kind, ['tube', 'trach'], true);
        if ($air && $s->lines()->whereNull('out_at')->whereIn('kind', ['tube', 'trach'])->exists()) {
            throw Stop::items(['kind' => __('icu.e_tube_in')]);
        }

        return IcuLine::create(['business_id' => $s->business_id, 'stay_id' => $s->id, 'kind' => $kind, 'detail' => $detail, 'put_at' => $on->isToday() ? now() : $on, 'put_by' => $by->id]);
    }

    public static function out(IcuStay $s, array $in, User $by): IcuLine
    {
        self::live($s);
        $l = $s->lines()->whereNull('out_at')->findOrFail((int) ($in['line'] ?? 0));
        $why = R::one($in, 'out_why', self::OUTS);
        if (! $why) {
            throw Stop::items(['out_why' => __('icu.e_out')]);
        }
        $l->update(['out_at' => now(), 'out_by' => $by->id, 'out_why' => $why]);

        return $l;
    }

    /** The first day counts as day 1. */
    public static function dayNo(IcuLine $l): int
    {
        return (int) $l->put_at->copy()->startOfDay()->diffInDays(($l->out_at ?: now())->copy()->startOfDay()) + 1;
    }

    // ------------------------------------------------------------------ medicines on a syringe pump

    /** The dose of a speed (ml an hour) for what is in the syringe. */
    public static function dose(float $ml_h, float $amount, float $ml, string $unit, ?float $kg): ?float
    {
        $h = $ml > 0 ? $ml_h * $amount / $ml : 0;   // mg (or units) an hour
        if (in_array($unit, ['ugkgmin', 'ugkgh', 'mgkgh'], true) && ! $kg) {
            return null;
        }

        return ['ugkgmin' => fn () => $h * 1000 / 60 / $kg, 'ugmin' => fn () => $h * 1000 / 60, 'ugkgh' => fn () => $h * 1000 / $kg, 'mgkgh' => fn () => $h / $kg, 'mgh' => fn () => $h, 'iuh' => fn () => $h][$unit]();
    }

    /** The speed for a dose. */
    public static function speed(float $dose, float $amount, float $ml, string $unit, ?float $kg): ?float
    {
        $one = self::dose(1, $amount, $ml, $unit, $kg);

        return $one ? $dose / $one : null;
    }

    public static function doseWords(?float $n, string $unit): string
    {
        return $n === null ? '' : rtrim(rtrim(number_format($n, $n < 1 ? 3 : ($n < 10 ? 2 : 1), app()->getLocale() === 'fr' ? ',' : '.', ''), '0'), '.,').' '.__('icu.u_'.$unit);
    }

    public static function pumpDose(IcuPump $p, ?float $ml_h = null): ?float
    {
        return self::dose($ml_h ?? FluidBalance::rate($p->drip), (float) $p->amount, (float) $p->drip->volume_ml, $p->unit, $p->kg ? (float) $p->kg : null);
    }

    /** The speed typed, or counted from the dose typed; asks when the dose is above the usual most. @return array [ml/h, reason or null] */
    private static function wanted(array $in, string $drug, float $amount, float $ml, string $unit, ?float $kg): array
    {
        $err = [];
        $mlh = ActBill::num($in, 'ml_h', 0.1, 500, $err, __('icu.f_ml_h'), 1);
        $dose = ActBill::num($in, 'dose', 0.001, 9999, $err, __('icu.f_dose'), 3);
        if (! $err && $mlh === null && $dose === null) {
            $err['ml_h'] = __('icu.e_speed');
        }
        if (! $err && $mlh === null) {
            $mlh = round((float) self::speed($dose, $amount, $ml, $unit, $kg), 1);
            if ($mlh < 0.1 || $mlh > 500) {
                $err['dose'] = __('icu.e_dose', ['n' => $mlh]);
            }
        } elseif (! $err && $dose !== null && abs(self::dose($mlh, $amount, $ml, $unit, $kg) - $dose) > $dose * 0.1) {
            $err['dose'] = __('icu.e_both', ['dose' => self::doseWords(self::dose($mlh, $amount, $ml, $unit, $kg), $unit)]);
        }
        if ($err) {
            throw Stop::items($err);
        }
        $d = self::dose($mlh, $amount, $ml, $unit, $kg);
        $most = self::most($drug, $unit);
        $why = R::text($in, 'why', 190);
        if ($most && $d > $most * 1.001) {
            if (empty($in['sure']) || mb_strlen((string) $why) < 4) {
                throw Stop::ask([__('icu.a_dose', ['dose' => self::doseWords($d, $unit), 'most' => self::doseWords($most, $unit), 'drug' => $drug])], true);
            }

            return [$mlh, $why];
        }

        return [$mlh, null];
    }

    /** The usual most of a known medicine, in the unit it is counted here. */
    private static function most(string $drug, string $unit): ?float
    {
        $n = fn ($x) => preg_replace('/e$/', '', SharedTests::norm($x));
        foreach (self::DRUGS as $k => [$u, $max]) {
            if ($u === $unit && str_starts_with($n($drug), $n($k))) {
                return $max;
            }
        }

        return null;
    }

    private static function drip(callable $do)
    {
        try {
            return $do();
        } catch (FluidException $e) {
            throw new Stop($e->getMessage());
        }
    }

    public static function pump(IcuStay $s, array $in, User $by): IcuPump
    {
        self::live($s);
        $err = [];
        $drug = R::text($in, 'drug', 100);
        $unit = R::one($in, 'unit', self::UNITS);
        $amount = ActBill::num($in, 'amount', 0.01, 99999, $err, __('icu.f_amount'), 2);
        $ml = ActBill::num($in, 'ml', 10, 1000, $err, __('icu.f_ml'));
        foreach (['drug' => $drug, 'unit' => $unit, 'amount' => $amount, 'ml' => $ml] as $k => $x) {
            if (! $x && ! isset($err[$k])) {
                $err[$k] = __('icu.e_need');
            }
        }
        $kg = $s->kg ? (float) $s->kg : null;
        if ($unit && ! $kg && in_array($unit, ['ugkgmin', 'ugkgh', 'mgkgh'], true)) {
            $err['unit'] = __('icu.e_kg');
        }
        if ($err) {
            throw Stop::items($err);
        }
        [$mlh, $why] = self::wanted($in, $drug, $amount, $ml, $unit, $kg);

        return ActBill::alone($s->contact_id, function () use ($s, $in, $by, $drug, $unit, $amount, $ml, $kg, $mlh, $why) {
            $token = R::text($in, 'token', 38);
            if ($token && FluidDrip::where('token', 'i'.$token)->exists()) {
                throw new Stop(__('fluid.just_written'));
            }
            $same = $s->pumps()->with('drip')->get()->first(fn ($p) => self::runs($p) && SharedTests::norm($p->drug) === SharedTests::norm($drug));
            if ($same && empty($in['sure'])) {
                throw Stop::ask([__('icu.a_pump_twice', ['drug' => $drug])]);
            }

            return self::syringe($s, compact('drug', 'unit', 'amount', 'kg', 'why'), (int) $ml, $mlh, $by, $token ? 'i'.$token : null);
        });
    }

    private static function syringe(IcuStay $s, array $d, int $ml, float $mlh, User $by, ?string $token = null): IcuPump
    {
        $f = self::drip(fn () => FluidBalance::start($s->admission, ['fluid' => $d['drug'], 'added' => __('icu.in_syringe', ['n' => $d['amount'] + 0, 'u' => __($d['unit'] === 'iuh' ? 'icu.iu' : 'icu.mg'), 'ml' => $ml]), 'volume_ml' => $ml, 'ml_h' => $mlh, 'pump' => 1, 'drop_factor' => 60, 'token' => $token], $by->id));

        return IcuPump::create($d + ['business_id' => $s->business_id, 'stay_id' => $s->id, 'fluid_drip_id' => $f->id, 'created_by' => $by->id]);
    }

    public static function runs(IcuPump $p): bool
    {
        return $p->drip && ! $p->drip->stopped_at && ! $p->drip->voided_at;
    }

    /** speed: another speed or dose | new: the next syringe, at the same speed | stop */
    public static function movePump(IcuStay $s, array $in, string $what, User $by): void
    {
        self::live($s);
        $p = $s->pumps()->with('drip')->findOrFail((int) ($in['pump'] ?? 0));
        if (! self::runs($p)) {
            throw new Stop(__('fluid.already_down'));
        }
        $d = $p->drip;
        ActBill::alone($s->contact_id, function () use ($s, $p, $d, $in, $what, $by) {
            if ($what === 'speed') {
                [$mlh, $why] = self::wanted($in, $p->drug, (float) $p->amount, (float) $d->volume_ml, $p->unit, $p->kg ? (float) $p->kg : null);
                self::drip(fn () => FluidBalance::changeSpeed($d, ['ml_h' => $mlh, 'pump' => 1], $by->id));
                if ($why) {
                    $p->update(['why' => $why]);
                }

                return;
            }
            $err = [];
            $left = ActBill::num($in, 'left_ml', 0, $d->volume_ml, $err, __('icu.f_left'));
            if ($err) {
                throw Stop::items($err);
            }
            $left = $left ?? ($what === 'new' ? 0 : null);
            if ($left === null) {
                throw Stop::items(['left_ml' => __('icu.e_left')]);
            }
            $mlh = FluidBalance::rate($d);
            self::drip(fn () => FluidBalance::stop($d, $left > 0 ? ['reason' => $what === 'new' ? 'changed' : 'doctor', 'left_ml' => $left] : ['reason' => 'finished'], $by->id));
            if ($what === 'new') {
                if ($mlh <= 0) {
                    throw new Stop(__('icu.e_paused'));
                }
                self::syringe($s, ['drug' => $p->drug, 'unit' => $p->unit, 'amount' => (float) $p->amount, 'kg' => $p->kg, 'why' => $p->why], (int) $d->volume_ml, $mlh, $by);
            }
        });
    }

    // ------------------------------------------------------------------ the list of the day

    public static function ventilated(IcuStay $s): bool
    {
        $o = $s->orders()->first();

        return $o ? $o->mode !== 'none' : (bool) $s->hours()->whereNull('struck_at')->whereNotNull('mode')->where('mode', '!=', 'none')->where('at', '>=', now()->subHours(6))->exists();
    }

    public static function dayItems(IcuStay $s): array
    {
        return array_merge(self::DAY, self::ventilated($s) ? self::DAY_AIR : []);
    }

    public static function day(IcuStay $s, array $in, User $by): void
    {
        self::live($s);
        $items = [];
        foreach (self::dayItems($s) as $k) {
            if ($x = R::one($in, 'd_'.$k, ['yes', 'no', 'na'])) {
                $items[$k] = $x;
            }
        }
        $plan = R::text($in, 'plan', 1000);
        if (! $items && ! $plan) {
            throw new Stop(__('icu.e_empty'));
        }
        ActBill::alone($s->contact_id, fn () => IcuDay::updateOrCreate(['stay_id' => $s->id, 'day' => today()->toDateString()], ['business_id' => $s->business_id, 'items' => $items, 'plan' => $plan, 'written_by' => $by->id]));
    }

    // ------------------------------------------------------------------ late, lists, alerts

    /** When the next hour is due, and by how many minutes it is late (0: in time). */
    public static function due(IcuStay $s, ?IcuHour $last): array
    {
        $at = ($last ? $last->at : $s->started_at)->copy()->addMinutes($last ? $s->every_min : self::GRACE);

        return [$at, $at->copy()->addMinutes(self::GRACE)->lt(now()) ? (int) $at->diffInMinutes(now()) : 0];
    }

    public static function last(IcuStay $s): ?IcuHour
    {
        return $s->hours()->whereNull('struck_at')->with(['vital', 'coma', 'by'])->first();
    }

    /** Everybody watched so now: [stay, last, due, late, worries, order, day]. */
    public static function board($business_id, $ward_id = null): Collection
    {
        foreach (IcuStay::forBusiness($business_id)->whereNull('ended_at')->whereDoesntHave('admission', fn ($q) => $q->where('status', 'active'))->with(['admission' => fn ($q) => $q->withTrashed()])->get() as $s) {
            self::settle($s);
        }

        return IcuStay::forBusiness($business_id)->whereNull('ended_at')->whereHas('patient')->whereHas('admission', fn ($q) => $q->where('status', 'active')->when($ward_id, fn ($w) => $w->where('ward_id', $ward_id)))
            ->with(['patient.patientDetails', 'admission.ward', 'admission.bed', 'orders', 'days'])->orderBy('started_at')->get()->map(function ($s) {
                $last = self::last($s);
                [$due, $late] = self::due($s, $last);

                return ['s' => $s, 'last' => $last, 'due' => $due, 'late' => $late, 'bad' => $last && $last->at->gt(now()->subHours(6)) ? self::worries($s, $last) : [], 'order' => $s->orders->first(),
                    'day' => $s->days->contains(fn ($d) => $d->day->isToday())];
            });
    }

    public static function past($business_id)
    {
        return IcuStay::forBusiness($business_id)->whereNotNull('ended_at')->whereHas('patient')->with('patient.patientDetails')->orderByDesc('ended_at');
    }

    /** For the nurse: hours not written. */
    public static function forNurse($business_id, $u): ?array
    {
        if (! self::ready() || ! $u->can('nursing.chart_vitals') || ! IcuStay::forBusiness($business_id)->whereNull('ended_at')->exists()) {
            return null;
        }
        $l = self::board($business_id, $u->clinic_ward_id ?: null)->filter(fn ($x) => $x['late']);
        if ($l->isEmpty()) {
            return null;
        }

        return ['key' => 'icul'.substr(md5($l->map(fn ($x) => $x['s']->id.$x['due']->format('dH'))->implode(',')), 0, 10), 'title' => trans_choice('icu.al_late', $l->count(), ['n' => $l->count()]), 'sub' => $l->map(fn ($x) => $x['s']->patient->name)->take(3)->implode(', '),
            'url' => $l->count() === 1 ? url('icu/'.$l->first()['s']->id) : url('icu')];
    }

    /** For the doctor: what only this sheet knows, and a machine running without an order. */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! self::ready() || ! IcuStay::forBusiness($business_id)->whereNull('ended_at')->exists()) {
            return [];
        }
        $out = [];
        foreach (self::board($business_id) as $x) {
            $s = $x['s'];
            $h = $x['last'];
            $doc = $s->admission->admitting_doctor_id;
            if (! $h || $h->at->lt(now()->subHours(6)) || ($doc && (int) $doc !== (int) $user_id && (int) optional($x['order'])->ordered_by !== (int) $user_id && (int) $s->started_by !== (int) $user_id)) {
                continue;
            }
            $sub = ' · '.optional($s->admission->ward)->name.' · '.$h->at->format('H:i');
            $none = $h->mode && $h->mode !== 'none' && ! $x['order'];
            $bad = self::own($s, $h);
            if (($none || $bad) && ! isset($seen['icuh'.$h->id])) {
                $out[] = ['key' => 'icuh'.$h->id, 'kind' => 'critical', 'urgent' => true, 'icon' => 'fa-procedures', 'title' => __($none ? 'icu.al_no_order' : 'icu.al_doc', ['name' => $s->patient->name]), 'sub' => implode(' · ', $bad ?: [__('icu.m_'.$h->mode)]).$sub];
            }
        }

        return $out;
    }

    public static function openUrl($business_id, $key): ?string
    {
        $id = preg_match('/^icuh(\d+)$/', (string) $key, $m) ? IcuHour::forBusiness($business_id)->where('id', (int) $m[1])->value('stay_id') : null;

        return $id ? url('icu/'.$id) : null;
    }

    // ------------------------------------------------------------------ the sheet of 24 hours

    /** @return array {from, to, cols: hour => Carbon, rows: [[label, [hour => words], head?]], t: balance of the day, hours} */
    public static function sheet(IcuStay $s, ?Carbon $day = null): array
    {
        $bid = $s->business_id;
        $from = FluidBalance::dayOf($bid, $day ? $day->copy()->setTime(FluidBalance::dayStarts($bid), 0) : null);
        $to = $from->copy()->addDay();
        $a = $s->admission;
        $hours = $s->hours()->whereNull('struck_at')->where('at', '>=', $from)->where('at', '<', $to)->with(['vital', 'coma'])->get()->reverse()->values();
        $cols = collect(range(0, 23))->map(fn ($i) => $from->copy()->addHours($i));
        $slot = fn (Carbon $t) => intdiv((int) $from->diffInMinutes($t), 60);
        // vital signs typed on the nurses' chart in the same time show too
        $seen = $hours->pluck('nursing_vital_id')->filter()->all();
        $loose = NursingVital::where('admission_id', $a->id)->where('observed_at', '>=', $from)->where('observed_at', '<', $to)->whereNotIn('id', $seen ?: [0])->orderBy('observed_at')->get();
        $set = [];
        $put = function ($k, $i, $x) use (&$set) {
            if ($x !== null && $x !== '') {
                $set[$k][$i] = isset($set[$k][$i]) ? $set[$k][$i].' / '.$x : (string) $x;
            }
        };
        $vit = function ($v, $i) use ($put) {
            $put('bp', $i, $v->bp_systolic ? $v->bp_systolic.'/'.$v->bp_diastolic : null);
            foreach (['pulse', 'respiratory_rate', 'spo2', 'pain_score', 'blood_sugar'] as $k) {
                $put($k, $i, $v->$k);
            }
            $put('temperature', $i, $v->temperature !== null ? $v->temperature + 0 : null);
        };
        foreach ($loose as $v) {
            $vit($v, $slot($v->observed_at));
            $put('map', $slot($v->observed_at), self::map($v->bp_systolic, $v->bp_diastolic));
        }
        foreach ($hours as $h) {
            $i = $slot($h->at);
            if ($h->vital) {
                $vit($h->vital, $i);
            }
            $put('map', $i, $h->map);
            $put('rass', $i, $h->rass !== null ? self::plus($h->rass) : null);
            $put('coma', $i, $h->coma ? ComaScore::short($h->coma) : null);
            $put('mode', $i, $h->mode ? __('icu.m_'.$h->mode.'_s') : null);
            foreach (array_merge(array_keys(self::SETS), array_keys(self::SEEN)) as $k) {
                $put($k, $i, $h->$k);
            }
            $put('care', $i, $h->care ? collect(explode(',', $h->care))->map(fn ($c) => __('icu.cs_'.$c))->implode(' ') : null);
        }
        $rows = [];
        $add = function ($head, array $keys) use (&$rows, &$set) {
            $l = array_filter($keys, fn ($k) => ! empty($set[$k]));
            if ($l) {
                $rows[] = [__('icu.g_'.$head), null];
                foreach ($l as $k) {
                    $rows[] = [__('icu.r_'.$k), $set[$k]];
                }
            }
        };
        $add('signs', ['bp', 'map', 'pulse', 'respiratory_rate', 'spo2', 'temperature', 'blood_sugar', 'pain_score', 'rass', 'coma']);
        $add('air', array_merge(['mode'], array_keys(self::SETS), array_keys(self::SEEN)));
        foreach ($s->pumps()->with('drip')->get()->reverse() as $p) {
            $d = $p->drip;
            if (! $d || $d->voided_at || $d->started_at->gte($to) || ($d->stopped_at && $d->stopped_at->lte($from))) {
                continue;
            }
            $cells = [];
            foreach ($cols as $i => $c) {
                $end = $c->copy()->addHour()->min(now());
                if ($end->lte($c) || $d->started_at->gte($end) || ($d->stopped_at && $d->stopped_at->lte($c))) {
                    continue;
                }
                $r = null;
                foreach ($d->rates ?: [] as [$t, $x]) {
                    $r = Carbon::parse($t)->lt($end) ? (float) $x : $r;
                }
                $cells[$i] = ($r ?? 0) + 0;
            }
            if ($cells) {
                $name = $p->drug.' ('.__('icu.ml_h').')';
                $at = collect($rows)->search(fn ($x) => $x[0] === $name);
                if ($at !== false) {
                    $rows[$at][1] = $cells + $rows[$at][1];     // the next syringe of the same medicine goes on in the same line
                } else {
                    if (empty($pumps)) {
                        $rows[] = [__('icu.g_pumps'), null];
                        $pumps = true;
                    }
                    $rows[] = [$name, $cells];
                }
            }
        }
        $drips = FluidBalance::dripsBetween($a, $from, $to);
        $entries = FluidEntry::valid()->where('admission_id', $a->id)->where('at', '>=', $from)->where('at', '<', $to)->get();
        $blood = FluidBalance::blood($a, $from, $to);
        $io = ['in' => [], 'urine' => [], 'out' => []];
        foreach ($cols as $i => $c) {
            if ($c->gte(now())) {
                break;
            }
            $t = FluidBalance::totals($a, $c, $c->copy()->addHour()->min(now()), $drips, $entries, $blood);
            $io['in'][$i] = $t['total_in'] ?: null;
            $wrote = $entries->contains(fn ($e) => $e->way === 'urine' && $e->amount_ml !== null && $e->at->gte($c) && $e->at->lt($c->copy()->addHour()));
            $io['urine'][$i] = $wrote ? (string) $t['out']['urine'] : null;
            $io['out'][$i] = $t['total_out'] - $t['out']['urine'] ?: null;
        }
        $io = array_filter(array_map(fn ($l) => array_filter($l, fn ($x) => $x !== null), $io));
        if ($io) {
            $rows[] = [__('icu.g_fluids'), null];
            foreach ($io as $k => $l) {
                $rows[] = [__('icu.r_'.$k), $l];
            }
        }
        $add('care', ['care']);

        return ['from' => $from, 'to' => $to, 'cols' => $cols, 'rows' => $rows, 't' => FluidBalance::totals($a, $from, $to->copy()->min(now())->max($from), $drips, $entries, $blood), 'hours' => $hours];
    }

    /** The numbers of a time: patients, days, on a machine, how it ended. */
    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        $l = IcuStay::forBusiness($business_id)->where('started_at', '<', $to->copy()->addDay()->startOfDay())->where(fn ($q) => $q->whereNull('ended_at')->orWhere('ended_at', '>=', $from->copy()->startOfDay()))->get();
        $ids = $l->pluck('id');
        $air = IcuHour::whereIn('stay_id', $ids)->whereNull('struck_at')->whereNotNull('mode')->where('mode', '!=', 'none')->distinct()->count('stay_id');
        $done = $l->filter(fn ($s) => $s->ended_at && $s->ended_at->lt($to->copy()->addDay()->startOfDay()));

        return ['all' => $l->count(), 'air' => $air, 'ended' => $done->count(), 'died' => $done->where('end_why', 'died')->count(),
            'days' => $done->count() ? round($done->avg(fn ($s) => $s->started_at->diffInMinutes($s->ended_at) / 1440), 1) : null,
            'pulled' => IcuLine::whereIn('stay_id', $ids)->where('kind', 'tube')->where('out_why', 'pulled')->count()];
    }
}
