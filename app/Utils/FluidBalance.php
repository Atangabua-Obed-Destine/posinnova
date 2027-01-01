<?php

namespace App\Utils;

use App\Admission;
use App\FluidDrip;
use App\FluidEntry;
use App\FluidOrder;
use App\WardMedicine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the fluid balance chart of a patient in a bed (entrées / sorties, bilan hydrique).
 *
 *  - A drip is a bag with a speed: what has run in is counted from the speed, so nobody adds up; when the bag is taken
 *    down the nurse says how much is left and the count follows what really ran in.
 *  - Everything else is a line: in (by mouth, by tube, an injection, blood) or out (urine, vomit, tube, drain, stool,
 *    bleeding). Urine passed without measuring is written too: the balance then says it is not complete.
 *  - The day of the chart runs from the hour set in Clinic settings (7:00) to the same hour the next day.
 *  - The doctor may ask: measure the urine (a urine bag or not), write every ... hours, the most to take in a day, the
 *    least urine an hour (else from the weight and the age: 0.5 ml/kg/h, child 1, baby 2; adult without weight 30 ml/h).
 *  - Alerts: a bag ending or that should have ended, little urine, nothing written for too long, over the day's limit.
 */
class FluidBalance
{
    const IN_WAYS = ['mouth', 'tube', 'iv', 'blood'];

    const OUT_WAYS = ['urine', 'vomit', 'tube_out', 'drain', 'stool', 'bleeding', 'other'];

    const HOWS = ['measured', 'estimated', 'not_measured'];

    const STOPS = ['finished', 'doctor', 'not_running', 'pulled', 'changed', 'other'];

    /** Drops in one ml: ordinary giving set, blood set, child (micro-drop) set. */
    const FACTORS = [20, 15, 60];

    const EVERY = [1, 2, 3, 4, 6, 8, 12];

    const SOON = 30;     // minutes before a bag ends: get the next one ready

    const LATE = 20;     // minutes after its end that a bag still up is "should have ended"

    const WINDOW = 6;    // hours of urine looked at

    /** Names of what is given on a drip (the medicine chart's lines that are fluids). */
    const FLUIDS = '/\b(s[ée]rum|saline|sal[ée]|nacl|na\s?cl|chlorure de sodium|sodium chloride|ringer|lactate|hartmann|dextrose|glucos[ée]?|d5|d10|d50|sgi|ssi|sgh|g5|g10|g\s?5\s?%|plasma|haemaccel|h[ée]macc?el|gelofusine|g[ée]lofusine|voluven|mannitol|darrow|bicarbonate|perfusion|infusion|drip)\b/iu';

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('fluid_entries');
    }

    // ------------------------------------------------------------------ who

    public static function mayRecord($user = null): bool
    {
        $u = $user ?: auth()->user();

        return $u->can('nursing.chart_vitals') || $u->can('nursing.record_medication');
    }

    public static function mayOrder($user = null): bool
    {
        return ($user ?: auth()->user())->can('consultation.create');
    }

    public static function maySee($user = null): bool
    {
        $u = $user ?: auth()->user();

        return self::mayRecord($u) || $u->can('nursing.view') || ($u->can('admission.view') && self::mayOrder($u));
    }

    /** Takes back a line written by mistake: who wrote it, within a day; or the ward's in-charge (may update a stay). */
    public static function mayVoid($row, $user = null): bool
    {
        $u = $user ?: auth()->user();
        $by = $row instanceof FluidDrip ? $row->started_by : $row->recorded_by;

        return ! $row->voided_at && self::mayRecord($u)
            && ($u->can('admission.update') || ((int) $by === (int) $u->id && $row->created_at && $row->created_at->gte(now()->subDay())));
    }

    // ------------------------------------------------------------------ the day, the patient

    public static function dayStarts($business_id): int
    {
        return max(0, min(23, (int) ClinicSettings::get($business_id, 'fluid_day_starts')));
    }

    /** The start of the chart's day that holds this moment (7:00 today, or 7:00 yesterday before 7:00). */
    public static function dayOf($business_id, $t = null): Carbon
    {
        $t = $t ? Carbon::parse($t) : now();
        $start = $t->copy()->startOfDay()->addHours(self::dayStarts($business_id));

        return $t->lt($start) ? $start->subDay() : $start;
    }

    public static function order(Admission $a): ?FluidOrder
    {
        return FluidOrder::where('admission_id', $a->id)->whereNull('ended_at')->orderByDesc('id')->first();
    }

    /** The last weight known for this stay: ['kg', 'at'] or null. */
    public static function weight(Admission $a): ?array
    {
        $v = DB::table('nursing_vitals')->where('admission_id', $a->id)->whereNotNull('weight')->where('weight', '>', 0)->orderByDesc('observed_at')->first(['weight', 'observed_at']);
        if ($v) {
            return ['kg' => (float) $v->weight, 'at' => Carbon::parse($v->observed_at)];
        }
        $v = DB::table('visits')->where('contact_id', $a->contact_id)->where('business_id', $a->business_id)->whereNotNull('vitals_weight')->where('vitals_weight', '>', 0)
            ->where(fn ($q) => $q->where('id', $a->visit_id)->orWhere('created_at', '>=', Carbon::parse($a->admission_date)->subDays(30)))->orderByDesc('created_at')->first(['vitals_weight', 'created_at']);

        return $v ? ['kg' => (float) $v->vitals_weight, 'at' => Carbon::parse($v->created_at)] : null;
    }

    /** Age in years (with decimals for a baby), or null. */
    public static function age(Admission $a): ?float
    {
        $dob = optional(optional($a->patient)->patientDetails)->date_of_birth;
        if (! $dob) {
            return null;
        }
        try {
            return Carbon::parse($dob)->diffInDays(now()) / 365.25;
        } catch (\Exception $e) {
            return null;
        }
    }

    /** ml/kg/h below which the urine is too little: baby 2, child 1, adult 0.5. */
    public static function perKg(?float $age): float
    {
        return $age !== null && $age < 1 ? 2.0 : ($age !== null && $age < 12 ? 1.0 : 0.5);
    }

    /** The least urine an hour: what the doctor wrote, else from the weight, else 30 ml for an adult; null for a child not weighed. */
    public static function minUrine(?FluidOrder $o, ?array $w, ?float $age): ?float
    {
        if ($o && $o->min_urine_ml_h) {
            return (float) $o->min_urine_ml_h;
        }
        if ($w) {
            return round(self::perKg($age) * $w['kg'], 1);
        }

        return $age === null || $age >= 12 ? 30.0 : null;
    }

    /** What a child needs in a day (Holliday-Segar: 100 ml/kg for the first 10 kg, 50 for the next 10, 20 above). */
    public static function dailyNeed(float $kg): int
    {
        return (int) round(min($kg, 10) * 100 + max(0, min($kg, 20) - 10) * 50 + max(0, $kg - 20) * 20);
    }

    /** A line of the medicine chart that is given on a drip. */
    public static function isFluid($name, $route = ''): bool
    {
        return (bool) preg_match(self::FLUIDS, (string) $name) || (preg_match('/\b(iv|ivd|perf|infusion|drip)\b/i', (string) $route) && preg_match('/\d\s*(ml|l)\b/i', (string) $name));
    }

    /** The bag's volume written in its name: "Ringer 500 ml" = 500, "NaCl 1L" = 1000. */
    public static function volumeIn($text): ?int
    {
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(ml|cc)\b/i', (string) $text, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]));
        }
        if (preg_match('/(\d+(?:[.,]\d+)?)\s*(l|litres?|liters?)\b/i', (string) $text, $m)) {
            return (int) round((float) str_replace(',', '.', $m[1]) * 1000);
        }

        return null;
    }

    // ------------------------------------------------------------------ a drip: what has run in

    /** ml an hour now (0: paused). */
    public static function rate(FluidDrip $d): float
    {
        $r = $d->rates ?: [];

        return $r ? (float) end($r)[1] : 0.0;
    }

    public static function drops(float $ml_h, int $factor): int
    {
        return (int) round($ml_h * $factor / 60);
    }

    /** What the speed says has run in up to $t (never more than the bag). */
    private static function bySpeed(FluidDrip $d, Carbon $t): float
    {
        $t = $d->stopped_at ? $t->copy()->min($d->stopped_at) : $t;
        $rates = array_values($d->rates ?: []);
        $ml = 0.0;
        foreach ($rates as $i => [$at, $mlh]) {
            $from = Carbon::parse($at)->max($d->started_at);
            $to = isset($rates[$i + 1]) ? Carbon::parse($rates[$i + 1][0])->min($t) : $t;
            if ($to->gt($from)) {
                $ml += (float) $mlh * $from->diffInSeconds($to) / 3600;
            }
        }

        return min($ml, (float) $d->volume_ml);
    }

    /** What ran in up to $t: by the speed, or, once taken down, what the nurse said, spread as the speed went. */
    public static function runIn(FluidDrip $d, $t = null): float
    {
        $t = $t ? Carbon::parse($t) : now();
        if ($d->voided_at || $t->lte($d->started_at)) {
            return 0.0;
        }
        if ($d->stopped_at && $d->in_ml !== null) {
            $all = self::bySpeed($d, $d->stopped_at);
            if ($all > 0) {
                return min((float) $d->in_ml, self::bySpeed($d, $t) * $d->in_ml / $all);
            }
            $span = max(1, $d->started_at->diffInSeconds($d->stopped_at));

            return (float) $d->in_ml * min(1, $d->started_at->diffInSeconds($t->copy()->min($d->stopped_at)) / $span);
        }

        return self::bySpeed($d, $t);
    }

    /** When the bag will be empty at the speed it has now; null when paused. */
    public static function endsAt(FluidDrip $d): ?Carbon
    {
        $rates = array_values($d->rates ?: []);
        if (! $rates || ! (float) end($rates)[1]) {
            return null;
        }
        $last = Carbon::parse(end($rates)[0])->max($d->started_at);
        $before = self::bySpeed(new FluidDrip(['started_at' => $d->started_at, 'volume_ml' => $d->volume_ml, 'rates' => array_slice($rates, 0, -1) ?: [[$d->started_at->format('Y-m-d H:i:s'), 0]]]), $last);
        $left = max(0, $d->volume_ml - $before);

        return $last->copy()->addSeconds((int) round($left / (float) end($rates)[1] * 3600));
    }

    /** A drip as the nurse sees it: run in, left, speed, drops, when it ends, and how urgent. */
    public static function dripNow(FluidDrip $d, $now = null): array
    {
        $now = $now ? Carbon::parse($now) : now();
        $in = self::runIn($d, $now);
        $mlh = self::rate($d);
        $end = $d->due_end_at;
        $state = $mlh <= 0 ? 'paused' : ($end && $end->lt($now->copy()->subMinutes(self::LATE)) ? 'over' : ($end && $end->lte($now->copy()->addMinutes(self::SOON)) ? 'soon' : 'running'));

        return ['d' => $d, 'in' => (int) round($in), 'left' => (int) max(0, round($d->volume_ml - $in)), 'pct' => $d->volume_ml ? (int) min(100, round($in * 100 / $d->volume_ml)) : 0,
            'ml_h' => $mlh, 'drops' => self::drops($mlh, (int) $d->drop_factor), 'end' => $end, 'state' => $state];
    }

    // ------------------------------------------------------------------ the totals of a time

    /** In, out and the balance between two moments: ['in' => [way => ml], 'out' => [way => ml], 'not_measured' => [way => n], 'total_in', 'total_out', 'balance', 'estimated' => bool]. */
    public static function totals(Admission $a, Carbon $from, Carbon $to, $drips = null, $entries = null, $blood = null): array
    {
        $drips = $drips ?? self::dripsBetween($a, $from, $to);
        $entries = $entries ?? FluidEntry::valid()->where('admission_id', $a->id)->where('at', '>=', $from)->where('at', '<', $to)->get();
        $blood = $blood ?? self::blood($a, $from, $to);
        $t = ['in' => ['drip' => 0] + array_fill_keys(self::IN_WAYS, 0), 'out' => array_fill_keys(self::OUT_WAYS, 0), 'not_measured' => [], 'estimated' => false, 'has' => false];
        foreach ($drips as $d) {
            $ml = self::runIn($d, $to) - self::runIn($d, $from);
            if ($ml > 0) {
                $t['in']['drip'] += $ml;
                $t['has'] = true;
                $t['estimated'] = $t['estimated'] || ! $d->stopped_at || $d->stopped_at->gt($to);
            }
        }
        foreach ($blood as $b) {
            $ml = $b['ml'] * self::share($b['start'], $b['end'], $from, $to);
            if ($ml > 0) {
                $t['in']['blood'] += $ml;
                $t['has'] = true;
            }
        }
        foreach ($entries as $e) {
            if ($e->at->lt($from) || $e->at->gte($to)) {
                continue;
            }
            $t['has'] = true;
            if ($e->how === 'not_measured' || $e->amount_ml === null) {
                $t['not_measured'][$e->way] = ($t['not_measured'][$e->way] ?? 0) + 1;

                continue;
            }
            $t[$e->dir === 'in' ? 'in' : 'out'][$e->way] = ($t[$e->dir === 'in' ? 'in' : 'out'][$e->way] ?? 0) + $e->amount_ml;
            $t['estimated'] = $t['estimated'] || $e->how === 'estimated';
        }
        $t['in'] = array_map(fn ($v) => (int) round($v), $t['in']);
        $t['out'] = array_map(fn ($v) => (int) round($v), $t['out']);
        $t['total_in'] = array_sum($t['in']);
        $t['total_out'] = array_sum($t['out']);
        $t['balance'] = $t['total_in'] - $t['total_out'];

        return $t;
    }

    /** The share of [start, end] that falls in [from, to]. */
    private static function share(Carbon $start, Carbon $end, Carbon $from, Carbon $to): float
    {
        $span = max(1, $start->diffInSeconds($end));
        $a = $start->copy()->max($from);
        $b = $end->copy()->min($to);

        return $b->gt($a) ? min(1, $a->diffInSeconds($b) / $span) : 0.0;
    }

    public static function dripsBetween(Admission $a, Carbon $from, Carbon $to)
    {
        return FluidDrip::valid()->where('admission_id', $a->id)->where('started_at', '<', $to)->where(fn ($q) => $q->whereNull('stopped_at')->orWhere('stopped_at', '>', $from))->orderBy('started_at')->get();
    }

    /** Blood given from the blood bank during the stay: counted once the bag is finished, over the time it ran. */
    public static function blood(Admission $a, Carbon $from, Carbon $to): array
    {
        if (! Schema::hasTable('blood_issues')) {
            return [];
        }

        return DB::table('blood_issues as i')->leftJoin('blood_bags as b', 'b.id', '=', 'i.bag_id')->where('i.business_id', $a->business_id)->where('i.contact_id', $a->contact_id)
            ->whereIn('i.status', ['done', 'stopped'])->whereNotNull('i.started_at')->whereNotNull('i.ended_at')
            ->where('i.started_at', '>=', Carbon::parse($a->admission_date)->subHours(12))->where('i.started_at', '<', $to)->where('i.ended_at', '>', $from)
            ->get(['i.id', 'i.started_at', 'i.ended_at', 'i.ml', 'b.volume'])
            ->map(fn ($r) => ['id' => $r->id, 'start' => Carbon::parse($r->started_at), 'end' => Carbon::parse($r->ended_at), 'ml' => (int) ($r->ml ?: $r->volume ?: 0)])->filter(fn ($r) => $r['ml'] > 0)->values()->all();
    }

    /** Blood running now (counted when it is finished). */
    public static function bloodRunning(Admission $a)
    {
        if (! Schema::hasTable('blood_issues')) {
            return collect();
        }

        return DB::table('blood_issues')->where('business_id', $a->business_id)->where('contact_id', $a->contact_id)->where('status', 'running')->whereNotNull('started_at')->get(['id', 'started_at']);
    }

    // ------------------------------------------------------------------ urine, alerts

    /** The urine of the last hours: ['ml', 'hours', 'ml_h', 'ml_kg_h', 'min', 'low', 'none', 'unmeasured', 'measured']. null when not asked or too soon to say. */
    public static function urine(Admission $a, ?FluidOrder $o, ?array $w, ?float $age, $now = null): ?array
    {
        $now = $now ? Carbon::parse($now) : now();
        $min = self::minUrine($o, $w, $age);
        $from = $now->copy()->subHours(self::WINDOW)->max(Carbon::parse($a->admission_date));
        if ($o) {
            $from = $from->max($o->created_at);
        }
        $hours = $from->diffInMinutes($now) / 60;
        $rows = FluidEntry::valid()->where('admission_id', $a->id)->where('way', 'urine')->where('at', '>=', $from)->where('at', '<=', $now)->get();
        $ml = (int) $rows->where('how', '!=', 'not_measured')->sum('amount_ml');
        $r = ['ml' => $ml, 'hours' => round($hours, 1), 'ml_h' => $hours > 0 ? round($ml / $hours, 1) : null, 'ml_kg_h' => $w && $hours > 0 ? round($ml / $hours / $w['kg'], 2) : null,
            'min' => $min, 'unmeasured' => $rows->where('how', 'not_measured')->count(), 'measured' => $rows->where('how', '!=', 'not_measured')->count(), 'low' => false, 'none' => false];
        // the doctor asked to measure, for 4 hours at least, nothing passed without measuring: too little?
        if ($o && $o->measure_urine && $min && $hours >= 4 && ! $r['unmeasured'] && $ml < $min * $hours) {
            $r['low'] = true;
            $r['none'] = $r['measured'] === 0;
        }

        return $r;
    }

    /** Alerts of one stay: [['k' => over|soon|low|none|quiet|limit|near, 'text', 'doctor' => bool]]. */
    public static function alerts(Admission $a, ?FluidOrder $o, array $running, ?array $urine, ?array $today, $now = null): array
    {
        $now = $now ? Carbon::parse($now) : now();
        $out = [];
        foreach ($running as $r) {
            if ($r['state'] === 'over') {
                $out[] = ['k' => 'over', 'text' => __('fluid.al_over', ['fluid' => $r['d']->fluid, 'time' => $r['end']->format('H:i')]), 'doctor' => false];
            } elseif ($r['state'] === 'soon') {
                $out[] = ['k' => 'soon', 'text' => __('fluid.al_soon', ['fluid' => $r['d']->fluid, 'time' => $r['end']->format('H:i')]), 'doctor' => false];
            }
        }
        if ($urine && $urine['low']) {
            $out[] = $urine['none'] ? ['k' => 'none', 'text' => __('fluid.al_none', ['h' => self::hours($urine['hours'])]), 'doctor' => $o && $o->catheter]
                : ['k' => 'low', 'text' => __('fluid.al_low', ['ml' => $urine['ml'], 'h' => self::hours($urine['hours']), 'min' => (int) round($urine['min'] * $urine['hours'])]), 'doctor' => true];
        }
        if ($o && $o->every_hours) {
            $last = self::lastWritten($a);
            $since = ($last ?: $o->created_at)->max($o->created_at);
            if ($since->lt($now->copy()->subMinutes($o->every_hours * 60 + 60))) {
                $out[] = ['k' => 'quiet', 'text' => __('fluid.al_quiet', ['h' => self::hours($since->diffInMinutes($now) / 60), 'every' => $o->every_hours]), 'doctor' => false];
            }
        }
        if ($o && $o->max_in_ml && $today) {
            if ($today['total_in'] > $o->max_in_ml) {
                $out[] = ['k' => 'limit', 'text' => __('fluid.al_limit', ['in' => self::ml($today['total_in']), 'max' => self::ml($o->max_in_ml)]), 'doctor' => true];
            } elseif ($today['total_in'] >= 0.9 * $o->max_in_ml) {
                $out[] = ['k' => 'near', 'text' => __('fluid.al_near', ['in' => self::ml($today['total_in']), 'max' => self::ml($o->max_in_ml)]), 'doctor' => false];
            }
        }

        return $out;
    }

    /** The last thing written on the chart (a line, a bag put up or taken down). */
    public static function lastWritten(Admission $a): ?Carbon
    {
        $e = FluidEntry::valid()->where('admission_id', $a->id)->max('at');
        $d = FluidDrip::valid()->where('admission_id', $a->id)->selectRaw('MAX(GREATEST(started_at, IFNULL(stopped_at, started_at))) as t')->value('t');
        $all = array_filter([$e, $d]);

        return $all ? Carbon::parse(max($all)) : null;
    }

    public static function ml($n): string
    {
        return number_format((int) round($n), 0, ',', ' ').' ml';
    }

    public static function hours($h): string
    {
        $m = (int) round($h * 60);

        return intdiv($m, 60).' h'.($m % 60 ? ' '.str_pad($m % 60, 2, '0', STR_PAD_LEFT) : '');
    }

    // ------------------------------------------------------------------ the page of a stay

    /** All the tab needs for one chart day (the day asked for, else today). */
    public static function ofStay(Admission $a, $day = null): array
    {
        $bid = $a->business_id;
        $first = self::dayOf($bid, $a->admission_date);
        $end = $a->status === 'active' || ! $a->discharge_date ? now() : Carbon::parse($a->discharge_date);
        $last = self::dayOf($bid, $end);
        try {
            $from = $day ? self::dayOf($bid, Carbon::parse($day)->startOfDay()->addHours(self::dayStarts($bid))) : $last;
        } catch (\Exception $e) {
            $from = $last;
        }
        $from = $from->max($first)->min($last);
        $to = $from->copy()->addDay();
        $upto = $to->copy()->min($end);
        $o = self::order($a);
        $w = self::weight($a);
        $age = self::age($a);
        $drips = self::dripsBetween($a, $from, $to);
        $entries = FluidEntry::valid()->where('admission_id', $a->id)->where('at', '>=', $from)->where('at', '<', $to)->with('recordedBy')->orderBy('at')->get();
        $totals = self::totals($a, $from, $upto, $drips, $entries);
        $running = $a->status === 'active' ? FluidDrip::valid()->where('admission_id', $a->id)->whereNull('stopped_at')->with('startedBy')->orderBy('started_at')->get()->map(fn ($d) => self::dripNow($d))->all() : [];
        $urine = $a->status === 'active' ? self::urine($a, $o, $w, $age) : null;
        $today = $a->status === 'active' ? ($from->eq($last) ? $totals : self::totals($a, $last, now())) : null;

        // the days before, for the trend
        $days = [];
        for ($d = $last->copy(), $i = 0; $d->gte($first) && $i < 7; $d->subDay(), $i++) {
            $tt = self::totals($a, $d, $d->copy()->addDay()->min($end));
            if ($tt['has'] || $d->eq($last)) {
                $days[] = ['from' => $d->copy(), 'part' => $d->copy()->addDay()->gt($end), 't' => $tt];
            }
        }

        return ['from' => $from, 'to' => $to, 'upto' => $upto, 'first' => $first, 'last' => $last, 'is_today' => $from->eq($last) && $a->status === 'active',
            'order' => $o, 'weight' => $w, 'age' => $age, 'min_urine' => self::minUrine($o, $w, $age), 'need' => $w && $age !== null && $age < 12 ? self::dailyNeed($w['kg']) : null,
            'drips' => $drips, 'entries' => $entries, 'totals' => $totals, 'running' => $running, 'urine' => $urine, 'days' => $days,
            'blood_running' => $a->status === 'active' ? self::bloodRunning($a) : collect(),
            'alerts' => $a->status === 'active' ? self::alerts($a, $o, $running, $urine, $today) : [],
            'rows' => self::rows($drips, $entries, $from, $to),
            'fluids' => self::fluidsOnChart($a), 'may_record' => self::mayRecord(), 'may_order' => self::mayOrder()];
    }

    /** The lines of the day in time order: lines written, bags put up, speed changed, taken down. */
    public static function rows($drips, $entries, Carbon $from, Carbon $to): array
    {
        $rows = [];
        foreach ($entries as $e) {
            $rows[] = ['at' => $e->at, 'type' => 'entry', 'e' => $e];
        }
        foreach ($drips as $d) {
            if ($d->started_at->gte($from) && $d->started_at->lt($to)) {
                $rows[] = ['at' => $d->started_at, 'type' => 'start', 'd' => $d];
            }
            foreach (array_slice(array_values($d->rates ?: []), 1) as $r) {
                $at = Carbon::parse($r[0]);
                if ($at->gte($from) && $at->lt($to)) {
                    $rows[] = ['at' => $at, 'type' => 'speed', 'd' => $d, 'ml_h' => (float) $r[1]];
                }
            }
            if ($d->stopped_at && $d->stopped_at->gte($from) && $d->stopped_at->lt($to)) {
                $rows[] = ['at' => $d->stopped_at, 'type' => 'stop', 'd' => $d];
            }
        }
        usort($rows, fn ($x, $y) => $x['at'] <=> $y['at']);

        return $rows;
    }

    /** The fluids written on the medicine chart of the stay (to put up a bag from), with the bag's volume and hours. */
    public static function fluidsOnChart(Admission $a): array
    {
        if (! Schema::hasTable('ward_medicines')) {
            return [];
        }

        $meds = WardMedicine::where('admission_id', $a->id)->where('status', 'active')->orderBy('id')->get()
            ->filter(fn ($m) => self::isFluid($m->drug_name.' '.$m->dose, $m->route))->values();
        // the dose to give now on the medicine chart: putting up the bag is giving it
        $open = $meds->isEmpty() || ! MedicineChart::ready() ? [] : MedicineChart::doses($meds->whereIn('kind', ['times', 'once']), now()->subMinutes(MedicineChart::CLOSED), now()->addMinutes(MedicineChart::EARLY));

        return $meds->map(function ($m) use ($open) {
            $n = $m->kind === 'times' ? count((array) $m->times) : 0;
            $due = collect($open[$m->id] ?? [])->first(fn ($d) => in_array($d['state'], ['late', 'due'], true));

            return ['id' => $m->id, 'name' => trim($m->drug_name.($m->dose ? ' · '.$m->dose : '')), 'fluid' => $m->drug_name, 'volume' => self::volumeIn($m->dose) ?: self::volumeIn($m->drug_name),
                'hours' => $n ? round(24 / $n / max(1, (int) $m->every_days), 2) : null, 'how' => trim(($m->frequency ?: '').' '.($m->instructions ?: '')),
                'due' => $due ? $due['due']->format('Y-m-d H:i') : '', 'due_at' => $due ? $due['due']->format('H:i') : ''];
        })->values()->all();
    }

    // ------------------------------------------------------------------ the ward: drips and charts of every patient

    /** The patients in a bed with a drip up, a chart asked for, or something written in the last day. */
    public static function board($business_id, $ward_id = null): array
    {
        if (! self::ready()) {
            return [];
        }
        $since = now()->subDay();
        $ids = Admission::forBusiness($business_id)->active()->when($ward_id, fn ($q) => $q->where('ward_id', $ward_id))
            ->where(fn ($q) => $q->whereExists(fn ($e) => $e->select(DB::raw(1))->from('fluid_drips as d')->whereColumn('d.admission_id', 'admissions.id')->whereNull('d.stopped_at')->whereNull('d.voided_at'))
                ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('fluid_orders as o')->whereColumn('o.admission_id', 'admissions.id')->whereNull('o.ended_at'))
                ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('fluid_entries as f')->whereColumn('f.admission_id', 'admissions.id')->whereNull('f.voided_at')->where('f.at', '>=', $since)))
            ->pluck('id');
        $stays = Admission::whereIn('id', $ids)->with(['patient.patientDetails', 'ward', 'bed'])->get();
        $out = [];
        foreach ($stays as $a) {
            $o = self::order($a);
            $w = self::weight($a);
            $age = self::age($a);
            $from = self::dayOf($business_id);
            $running = FluidDrip::valid()->where('admission_id', $a->id)->whereNull('stopped_at')->orderBy('started_at')->get()->map(fn ($d) => self::dripNow($d))->all();
            $today = self::totals($a, $from, now());
            $urine = self::urine($a, $o, $w, $age);
            $out[] = ['adm' => $a, 'order' => $o, 'running' => $running, 'today' => $today, 'urine' => $urine, 'alerts' => self::alerts($a, $o, $running, $urine, $today),
                'last' => self::lastWritten($a), 'from' => $from];
        }
        $place = fn ($p) => [$p['alerts'] ? 0 : 1, (string) optional($p['adm']->ward)->name, str_pad((string) optional($p['adm']->bed)->bed_number, 12, '0', STR_PAD_LEFT), $p['adm']->id];
        usort($out, fn ($x, $y) => $place($x) <=> $place($y));

        return $out;
    }

    // ------------------------------------------------------------------ the activity bubble

    /** For the nurse: bags ending, little urine, charts not written, in their ward. null when nothing. */
    public static function forNurse($business_id, $user): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $ward = $user->clinic_ward_id ?: null;
        $n = ['bags' => 0, 'over' => 0, 'patients' => 0];
        $keys = [];
        foreach (self::board($business_id, $ward) as $p) {
            if (! $p['alerts']) {
                continue;
            }
            $n['patients']++;
            foreach ($p['alerts'] as $al) {
                $n['bags'] += in_array($al['k'], ['soon', 'over'], true) ? 1 : 0;
                $n['over'] += in_array($al['k'], ['over', 'low', 'none', 'limit'], true) ? 1 : 0;
                $keys[] = $p['adm']->id.$al['k'];
            }
        }
        if (! $n['patients']) {
            return null;
        }

        return $n + ['key' => 'flu'.substr(md5(implode(',', $keys).now()->format('ymdH')), 0, 10), 'ward' => $ward ? DB::table('wards')->where('id', $ward)->value('name') : null];
    }

    /** For the doctor: little urine, over the day's limit, for the patients whose chart they asked for or whom they admitted. */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! self::ready()) {
            return [];
        }
        $out = [];
        $orders = FluidOrder::where('business_id', $business_id)->whereNull('ended_at')
            ->whereHas('admission', fn ($a) => $a->where('status', 'active')->where(fn ($w) => $w->where('admitting_doctor_id', $user_id)->orWhereNull('admitting_doctor_id')))
            ->orWhere(fn ($q) => $q->where('business_id', $business_id)->whereNull('ended_at')->where('ordered_by', $user_id)->whereHas('admission', fn ($a) => $a->where('status', 'active')))
            ->with(['admission.patient.patientDetails', 'admission.ward'])->limit(40)->get()->unique('admission_id');
        foreach ($orders as $o) {
            $a = $o->admission;
            $urine = self::urine($a, $o, self::weight($a), self::age($a));
            $today = $o->max_in_ml ? self::totals($a, self::dayOf($business_id), now()) : null;
            foreach (self::alerts($a, $o, [], $urine, $today) as $al) {
                if (! $al['doctor']) {
                    continue;
                }
                $key = ($al['k'] === 'limit' ? 'fux'.$a->id.'x'.self::dayOf($business_id)->format('ymd') : 'fuo'.$a->id.'x'.intdiv(now()->timestamp, self::WINDOW * 3600));
                if (isset($seen[$key])) {
                    continue;
                }
                $out[] = ['key' => $key, 'kind' => 'critical', 'urgent' => true, 'icon' => 'fa-water',
                    'title' => __($al['k'] === 'limit' ? 'fluid.al_doc_limit' : 'fluid.al_doc_low', ['name' => optional($a->patient)->name]),
                    'sub' => $al['text'].' · '.optional($a->ward)->name];
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ writing

    private static function when($at, Admission $a, $not_before = null): Carbon
    {
        try {
            $t = $at ? Carbon::parse($at) : now();
        } catch (\Exception $e) {
            throw new FluidException(__('fluid.time_wrong'));
        }
        if ($t->gt(now()->addMinutes(5))) {
            throw new FluidException(__('fluid.in_future'));
        }
        if ($t->lt(now()->subHours(24))) {
            throw new FluidException(__('fluid.too_old'));
        }
        if ($t->lt(Carbon::parse($a->admission_date)->subMinutes(5))) {
            throw new FluidException(__('fluid.before_stay'));
        }
        if ($not_before && $t->lt($not_before)) {
            throw new FluidException(__('fluid.before_start', ['time' => Carbon::parse($not_before)->format('d/m H:i')]));
        }

        return $t->min(now());
    }

    private static function active(Admission $a): void
    {
        if ($a->status !== 'active') {
            throw new FluidException(__('lang_v1.admission_not_active'));
        }
    }

    /** What the doctor asks; $in['end'] stops asking. */
    public static function setOrder(Admission $a, array $in, $user_id): ?FluidOrder
    {
        self::active($a);
        $int = fn ($k) => isset($in[$k]) && trim((string) $in[$k]) !== '' ? (float) str_replace(',', '.', (string) $in[$k]) : null;
        $max = $int('max_in_ml');
        $min = $int('min_urine_ml_h');
        $every = $int('every_hours');
        if ($max !== null && ($max < 100 || $max > 10000)) {
            throw new FluidException(__('fluid.max_wrong'));
        }
        if ($min !== null && ($min <= 0 || $min > 500)) {
            throw new FluidException(__('fluid.min_wrong'));
        }
        if ($every !== null && ! in_array((int) $every, self::EVERY, true)) {
            throw new FluidException(__('fluid.every_wrong'));
        }

        return DB::transaction(function () use ($a, $in, $user_id, $max, $min, $every) {
            Admission::where('id', $a->id)->lockForUpdate()->first();
            FluidOrder::where('admission_id', $a->id)->whereNull('ended_at')->update(['ended_at' => now(), 'ended_by' => $user_id, 'updated_at' => now()]);
            if (! empty($in['end'])) {
                return null;
            }

            return FluidOrder::create(['business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id, 'measure_urine' => ! empty($in['measure_urine']),
                'catheter' => ! empty($in['catheter']), 'every_hours' => $every ? (int) $every : null, 'max_in_ml' => $max ? (int) round($max) : null, 'min_urine_ml_h' => $min,
                'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 500) ?: null, 'ordered_by' => $user_id]);
        });
    }

    /** The speed asked: ml an hour, or the hours for the volume. */
    private static function speed(array $in, float $volume): float
    {
        $mlh = isset($in['ml_h']) && trim((string) $in['ml_h']) !== '' ? (float) str_replace(',', '.', (string) $in['ml_h']) : null;
        $h = isset($in['hours']) && trim((string) $in['hours']) !== '' ? (float) str_replace(',', '.', (string) $in['hours']) : null;
        if ($mlh === null && $h !== null) {
            if ($h < 0.25 || $h > 72) {
                throw new FluidException(__('fluid.hours_wrong'));
            }
            $mlh = $volume / $h;
        }
        if ($mlh === null) {
            throw new FluidException(__('fluid.speed_needed'));
        }
        if ($mlh < (empty($in['pump']) ? 1 : 0.1) || $mlh > 2000) { // (a syringe pump can go slower: App\Utils\IntensiveCare)
            throw new FluidException(__('fluid.speed_wrong'));
        }

        return round($mlh, 1);
    }

    /** Puts up a bag: $in = fluid, ward_medicine_id, volume_ml, added, hours | ml_h, drop_factor, at, note, token. */
    public static function start(Admission $a, array $in, $user_id): FluidDrip
    {
        self::active($a);
        $m = ! empty($in['ward_medicine_id']) ? WardMedicine::where('admission_id', $a->id)->find((int) $in['ward_medicine_id']) : null;
        $fluid = mb_substr(trim((string) ($in['fluid'] ?? '')), 0, 191) ?: ($m ? $m->drug_name : '');
        if ($fluid === '') {
            throw new FluidException(__('fluid.fluid_needed'));
        }
        $vol = (int) ($in['volume_ml'] ?? 0);
        if ($vol < 10 || $vol > 5000) {
            throw new FluidException(__('fluid.volume_wrong'));
        }
        $factor = (int) ($in['drop_factor'] ?? 20);
        if (! in_array($factor, self::FACTORS, true)) {
            $factor = 20;
        }
        $mlh = self::speed($in, $vol);
        $at = self::when($in['at'] ?? null, $a);

        return DB::transaction(function () use ($a, $in, $user_id, $m, $fluid, $vol, $factor, $mlh, $at) {
            Admission::where('id', $a->id)->lockForUpdate()->first();
            $d = new FluidDrip(['business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id, 'ward_medicine_id' => $m ? $m->id : null,
                'fluid' => $fluid, 'added' => mb_substr(trim((string) ($in['added'] ?? '')), 0, 191) ?: null, 'volume_ml' => $vol, 'drop_factor' => $factor,
                'rates' => [[$at->format('Y-m-d H:i:s'), $mlh]], 'started_at' => $at, 'started_by' => $user_id,
                'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 255) ?: null, 'token' => ! empty($in['token']) ? mb_substr((string) $in['token'], 0, 40) : null]);
            $d->due_end_at = self::endsAt($d);
            $d->save();

            return $d;
        });
    }

    /** Another speed from now (or the time said): a doctor's word, the drip running too fast or too slow. */
    public static function changeSpeed(FluidDrip $d, array $in, $user_id): FluidDrip
    {
        $a = $d->admission;
        self::active($a);
        if ($d->stopped_at || $d->voided_at) {
            throw new FluidException(__('fluid.already_down'));
        }
        $rates = array_values($d->rates ?: []);
        $at = self::when($in['at'] ?? null, $a, Carbon::parse(end($rates)[0]));
        $left = max(1, $d->volume_ml - self::runIn($d, $at));
        $mlh = ! empty($in['pause']) ? 0.0 : self::speed($in, $left);

        return DB::transaction(function () use ($d, $rates, $at, $mlh) {
            $rates[] = [$at->format('Y-m-d H:i:s'), $mlh];
            $d->rates = $rates;
            $d->due_end_at = self::endsAt($d);
            $d->save();

            return $d;
        });
    }

    /** Takes the bag down: finished (all ran in), or stopped with what is left. */
    public static function stop(FluidDrip $d, array $in, $user_id): FluidDrip
    {
        $a = $d->admission;
        self::active($a);
        if ($d->stopped_at || $d->voided_at) {
            throw new FluidException(__('fluid.already_down'));
        }
        $reason = (string) ($in['reason'] ?? '');
        if (! in_array($reason, self::STOPS, true)) {
            throw new FluidException(__('fluid.reason_needed'));
        }
        $at = self::when($in['at'] ?? null, $a, $d->started_at);
        if ($reason === 'finished') {
            $ml = $d->volume_ml;
        } else {
            if (! isset($in['left_ml']) || trim((string) $in['left_ml']) === '') {
                throw new FluidException(__('fluid.left_needed'));
            }
            $left = (int) $in['left_ml'];
            if ($left < 0 || $left > $d->volume_ml) {
                throw new FluidException(__('fluid.left_wrong', ['ml' => $d->volume_ml]));
            }
            $ml = $d->volume_ml - $left;
        }
        if ($reason === 'other' && trim((string) ($in['note'] ?? '')) === '') {
            throw new FluidException(__('fluid.say_why'));
        }

        return DB::transaction(function () use ($d, $in, $user_id, $reason, $at, $ml) {
            FluidDrip::where('id', $d->id)->lockForUpdate()->first();
            $d->fill(['stopped_at' => $at, 'stopped_by' => $user_id, 'stop_reason' => $reason, 'in_ml' => $ml, 'due_end_at' => null,
                'note' => trim(implode(' · ', array_filter([$d->note, mb_substr(trim((string) ($in['note'] ?? '')), 0, 120)]))) ?: null])->save();

            return $d;
        });
    }

    /** A line in or out: $in = dir, way, amount_ml, how, at, note, token. */
    public static function add(Admission $a, array $in, $user_id): FluidEntry
    {
        self::active($a);
        $dir = ($in['dir'] ?? '') === 'out' ? 'out' : 'in';
        $way = (string) ($in['way'] ?? '');
        if (! in_array($way, $dir === 'in' ? self::IN_WAYS : self::OUT_WAYS, true)) {
            throw new FluidException(__('fluid.way_needed'));
        }
        $how = in_array($in['how'] ?? '', self::HOWS, true) ? $in['how'] : 'measured';
        if ($how === 'not_measured' && $dir === 'in') {
            throw new FluidException(__('fluid.in_needs_ml'));
        }
        $ml = null;
        if ($how !== 'not_measured') {
            $ml = (int) round((float) str_replace(',', '.', (string) ($in['amount_ml'] ?? 0)));
            if ($ml < 1 && ! ($ml === 0 && ! empty($in['zero']))) { // ('zero': no urine in this hour, looked at)
                throw new FluidException(__('fluid.amount_needed'));
            }
            if ($ml > 5000) {
                throw new FluidException(__('fluid.amount_wrong'));
            }
        }
        if ($way === 'other' && trim((string) ($in['note'] ?? '')) === '') {
            throw new FluidException(__('fluid.say_what'));
        }
        $at = self::when($in['at'] ?? null, $a);

        return FluidEntry::create(['business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id, 'dir' => $dir, 'way' => $way, 'amount_ml' => $ml, 'how' => $how,
            'at' => $at, 'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 255) ?: null, 'recorded_by' => $user_id,
            'token' => ! empty($in['token']) ? mb_substr((string) $in['token'], 0, 40) : null]);
    }

    /** Written by mistake: kept, crossed out, with why. */
    public static function void($row, $why, $user_id): void
    {
        $why = trim((string) $why);
        if ($why === '') {
            throw new FluidException(__('fluid.void_why'));
        }
        if ($row->voided_at) {
            throw new FluidException(__('fluid.already_void'));
        }
        $row->fill(['voided_at' => now(), 'voided_by' => $user_id, 'void_reason' => mb_substr($why, 0, 255)])->save();
    }

    /** For the doctor writing a ward round: the last 24 hours in one line, and the bags up. */
    public static function summary(Admission $a): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $o = self::order($a);
        $t = self::totals($a, now()->subDay(), now());
        $running = FluidDrip::valid()->where('admission_id', $a->id)->whereNull('stopped_at')->get()->map(fn ($d) => self::dripNow($d))->all();
        if (! $o && ! $t['has'] && ! $running) {
            return null;
        }
        $w = self::weight($a);

        return ['order' => $o, 't' => $t, 'running' => $running, 'urine' => self::urine($a, $o, $w, self::age($a)), 'weight' => $w];
    }
}
