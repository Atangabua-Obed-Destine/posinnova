<?php

namespace App\Utils;

use App\Admission;
use App\BusinessLocation;
use App\NursingVital;
use App\OxygenCharge;
use App\OxygenCourse;
use App\OxygenFlow;
use App\OxygenReading;
use App\OxygenSource;
use App\Visit;
use App\Ward;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: oxygen.
 *
 *  - Each full bottle received is a line with a number written on it; the machines (concentrators) and the wall outlets are
 *    lines too. A bottle goes from the store to a ward, to a patient, then empty, back to the supplier.
 *  - A patient on oxygen is a course; each change of flow, of mask or of bottle begins another line of it (OxygenFlow). So
 *    what a bottle still holds is known between two readings of its gauge: litres = bar x litres of water it would hold, less
 *    flow x minutes since the reading. The hour it ends follows, and the nurse is told before.
 *  - The oxygen in the blood is written with the vital signs of the ward (or of the emergency visit), nowhere else: the calls
 *    to the doctor for a dangerous value are theirs. Here only what oxygen adds: under what was asked, too much for a newborn.
 *  - The bill: by the hour, the day or the 1000 litres, once a day and at the stop. Nothing is billed until a price is set.
 *
 * Targets: WHO: 90 % and more; 92 to 95 pregnant; 94 and more with danger signs; 88 to 95 born too early.
 */
class OxygenCare
{
    const KINDS = ['bottle', 'machine', 'wall'];

    const DEVICES = ['nasal', 'mask', 'bag', 'cpap', 'other'];

    /** Who is it: [least, most] oxygen in the blood asked for. The doctor may change the figures. */
    const GOALS = ['usual' => [90, 96], 'danger' => [94, 98], 'pregnant' => [92, 95], 'lungs' => [88, 92], 'newborn' => [90, 95], 'early' => [88, 95]];

    const END = ['better', 'moved', 'refused', 'died', 'mistake', 'other'];

    const GONE = ['back', 'lost', 'faulty', 'mistake'];

    const BILL = ['none', 'hour', 'day', 'm3'];

    const EVERY = [1, 2, 4, 6, 8, 12];

    /** A bottle is changed before it is flat: below this gauge reading nothing is counted on (200 psi). */
    const RESERVE = 15;

    /** A gauge this much lower than the flows explain: a leak, or somebody not written. */
    const LEAK = 15;

    const WITH = ['patient.patientDetails', 'admission.ward', 'admission.bed', 'visit', 'flows.source', 'doctor', 'starter', 'charges'];

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('oxygen_charges');
    }

    public static function on($business_id): bool
    {
        $mods = session('business.enabled_modules', []);

        return self::ready() && is_array($mods) && in_array('hospital', $mods);
    }

    /** The hospital wrote at least one bottle or machine: then only are the nurses reminded and the buttons shown. */
    public static function used($business_id): bool
    {
        static $c = [];

        return self::ready() && (! empty($c[$business_id]) || ($c[$business_id] = OxygenSource::forBusiness($business_id)->exists()));
    }

    // ------------------------------------------------------------------ who may

    private static function u($u)
    {
        return $u ?: auth()->user();
    }

    /** Puts on oxygen, changes, checks, stops. */
    public static function mayGive($u = null): bool
    {
        $u = self::u($u);

        return $u && ($u->can('nursing.chart_vitals') || $u->can('consultation.create') || $u->can('theatre.record_procedure'));
    }

    public static function mayOrder($u = null): bool
    {
        $u = self::u($u);

        return $u && $u->can('consultation.create');
    }

    /** The bottles and the machines: received, moved, sent back. */
    public static function mayKeep($u = null): bool
    {
        return WardStock::mayManage($u) || self::mayMoney($u);
    }

    /** The price and the warnings; what it cost. */
    public static function mayMoney($u = null): bool
    {
        $u = self::u($u);

        return $u && $u->can('hospital_service.manage');
    }

    public static function maySee($u = null): bool
    {
        return self::mayGive($u) || self::mayKeep($u);
    }

    // ------------------------------------------------------------------ small things

    private static function clean($v, $max): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** A number between two others (comma or point), null when empty, false when it is not one. */
    private static function num($v, $min, $max)
    {
        $v = str_replace([',', ' '], ['.', ''], trim((string) $v));
        if ($v === '') {
            return null;
        }

        return is_numeric($v) && (float) $v >= $min && (float) $v <= $max ? (float) $v : false;
    }

    /** 2 | 0.5: no useless zeros, the decimal sign of the reader. */
    public static function n($v): string
    {
        $s = rtrim(rtrim(number_format((float) $v, 2, '.', ''), '0'), '.');

        return app()->getLocale() === 'fr' ? str_replace('.', ',', $s) : $s;
    }

    public static function label(OxygenSource $s): string
    {
        return $s->kind === 'bottle' ? __('oxygen.bottle_n', ['n' => $s->name]) : $s->name;
    }

    /** "03:20", "tomorrow 03:20", "29/12 03:20" */
    public static function clock(Carbon $t): string
    {
        if ($t->isToday()) {
            return $t->format('H:i');
        }

        return $t->isTomorrow() ? __('oxygen.tomorrow', ['time' => $t->format('H:i')]) : ($t->isYesterday() ? __('oxygen.yesterday', ['time' => $t->format('H:i')]) : $t->format('d/m H:i'));
    }

    /** "40 min", "5 h 20", "3 days" */
    public static function span($minutes): string
    {
        $m = max(0, (int) round($minutes));
        if ($m < 60) {
            return $m.' min';
        }
        if ($m < 2880) {
            $h = intdiv($m, 60);
            $r = $m % 60;

            return $h.' h'.($r ? ' '.sprintf('%02d', $r) : '');
        }

        return trans_choice('oxygen.days', (int) floor($m / 1440), ['n' => (int) floor($m / 1440)]);
    }

    public static function litres($l): string
    {
        return number_format(round($l), 0, '', ' ').' L';
    }

    // ------------------------------------------------------------------ what a bottle holds

    /** Litres the flows took from a bottle between two times. */
    private static function drawn(OxygenSource $s, Carbon $from, Carbon $to): float
    {
        $l = 0;
        foreach ($s->flows as $f) {
            $a = $f->from_at->max($from);
            $b = ($f->to_at ?: $to)->min($to);
            if ($b->gt($a)) {
                $l += $f->lpm * $a->diffInSeconds($b) / 60;
            }
        }

        return $l;
    }

    /** What the gauge should show now; null when it was never read. */
    public static function gauge(OxygenSource $s, ?Carbon $at = null): ?float
    {
        if ($s->kind !== 'bottle' || $s->bar === null || ! $s->size_l) {
            return null;
        }

        return max(0, $s->bar - self::drawn($s, $s->bar_at ?: now(), $at ?: now()) / $s->size_l);
    }

    /** Litres that can still be counted on (the last bars are not); null for what does not run out. */
    public static function left(OxygenSource $s, ?Carbon $at = null): ?float
    {
        if ($s->kind !== 'bottle') {
            return null;
        }
        if ($s->empty_at) {
            return 0.0;
        }

        return max(0, ((self::gauge($s, $at) ?? 0) - self::RESERVE) * $s->size_l);
    }

    /** The flow leaving it now, all patients together. */
    public static function flowNow(OxygenSource $s): float
    {
        return (float) $s->flows->whereNull('to_at')->sum('lpm');
    }

    /** When it ends at the flow of now; null when nobody is on it, or it does not run out. */
    public static function endsAt(OxygenSource $s): ?Carbon
    {
        $lpm = self::flowNow($s);
        $l = self::left($s);

        return $l === null || $lpm <= 0 ? null : now()->addMinutes((int) floor($l / $lpm));
    }

    /** gone | broken | empty | using | part | full | ok (a machine, free) */
    public static function sourceState(OxygenSource $s): string
    {
        if ($s->gone_at) {
            return 'gone';
        }
        if ($s->broken_at) {
            return 'broken';
        }
        if ($s->empty_at) {
            return 'empty';
        }
        if (self::flowNow($s) > 0) {
            return 'using';
        }

        return $s->kind !== 'bottle' ? 'ok' : ($s->opened_at ? 'part' : 'full');
    }

    /** All that is still here, bottles and machines. */
    public static function sources($business_id)
    {
        return OxygenSource::forBusiness($business_id)->whereNull('gone_at')->with(['ward', 'flows' => fn ($q) => $q->where(fn ($w) => $w->whereNull('to_at')->orWhere('to_at', '>=', now()->subDays(60))), 'flows.course.patient'])
            ->orderByRaw("FIELD(kind, 'bottle', 'machine', 'wall')")->orderBy('id')->get();
    }

    /**
     * What there is for the days to come: full and started bottles, litres, until when at the flow of now, how many days at the
     * pace of the last week, and until when if the machines stop (a power cut).
     */
    public static function stock($business_id, $all = null): array
    {
        $all = $all ?? self::sources($business_id);
        $st = $all->groupBy(fn ($s) => self::sourceState($s));
        $bottles = $all->filter(fn ($s) => $s->kind === 'bottle' && ! $s->empty_at && ! $s->broken_at);
        $l = $bottles->sum(fn ($s) => self::left($s));
        $lpm = $bottles->sum(fn ($s) => self::flowNow($s));
        $mach = $all->where('kind', 'machine')->sum(fn ($s) => self::flowNow($s));
        $first = OxygenFlow::where('business_id', $business_id)->min('from_at');
        $days = $first ? min(7, max(1, Carbon::parse($first)->diffInHours(now()) / 24)) : 0;
        $week = $days ? self::given($business_id, now()->subDays((int) ceil($days)), now(), 'bottle')['litres'] / $days : 0;
        $low = (int) ClinicSettings::get($business_id, 'oxy_low');
        $full = $bottles->filter(fn ($s) => ! $s->opened_at)->count();

        return ['full' => $full, 'part' => $bottles->count() - $full, 'empty' => count($st['empty'] ?? []), 'litres' => $l, 'lpm' => $lpm, 'machine_lpm' => $mach,
            'until' => $lpm > 0 ? now()->addMinutes((int) min(5256000, $l / $lpm)) : null,
            'cut' => $mach > 0 ? now()->addMinutes((int) min(5256000, $l / ($lpm + $mach))) : null,
            'days' => $week > 0 ? $l / $week : null,
            'low' => $all->contains('kind', 'bottle') && $full < $low, 'min' => $low];
    }

    // ------------------------------------------------------------------ the patients

    public static function running($business_id)
    {
        return OxygenCourse::forBusiness($business_id)->whereNull('ended_at')->with(self::WITH)->orderBy('started_at')->get();
    }

    /** Those of one patient: the one running first, then the past ones of this stay or visit. */
    public static function ofPatient($business_id, $contact_id, $admission_id = null, $visit_id = null)
    {
        return OxygenCourse::forBusiness($business_id)->where('contact_id', $contact_id)
            ->where(fn ($q) => $q->whereNull('ended_at')->when($admission_id, fn ($w) => $w->orWhere('admission_id', $admission_id))->when($visit_id, fn ($w) => $w->orWhere('visit_id', $visit_id)))
            ->where(fn ($q) => $q->whereNull('end_why')->orWhere('end_why', '!=', 'mistake'))
            ->with(self::WITH)->orderByRaw('ended_at IS NULL DESC')->orderByDesc('started_at')->get();
    }

    public static function place(OxygenCourse $c): string
    {
        $a = $c->admission;
        if ($a) {
            return trim(optional($a->ward)->name.($a->bed ? ' · '.__('medchart.bed', ['bed' => $a->bed->bed_number]) : ''));
        }

        return $c->visit && $c->visit->type === 'emergency' ? __('oxygen.emergency') : __('oxygen.at_visit');
    }

    public static function url(OxygenCourse $c): string
    {
        return url($c->admission_id ? 'admissions/'.$c->admission_id : ($c->visit_id ? 'visits/'.$c->visit_id : 'oxygen')).'#oxygen';
    }

    public static function flow(OxygenCourse $c): ?OxygenFlow
    {
        return $c->flows->whereNull('to_at')->last();
    }

    /** The oxygen in the blood since it began (and the last hour before), newest first: [['v', 'at' => Carbon, 'by']]. */
    public static function spo2(OxygenCourse $c, $limit = 60): array
    {
        $from = $c->started_at->copy()->subHour();
        $to = $c->ended_at ? $c->ended_at->copy()->addHours(6) : now()->addMinutes(5);
        $r = collect();
        if ($c->admission_id) {
            $r = DB::table('nursing_vitals')->where('admission_id', $c->admission_id)->whereNotNull('spo2')->whereBetween('observed_at', [$from, $to])->orderByDesc('observed_at')->orderByDesc('id')->limit($limit)->get(['id', 'spo2', 'observed_at', 'recorded_by']);
        }
        if ($c->visit_id && VisitChecks::ready()) {
            $r = $r->concat(DB::table('visit_vital_checks')->where('visit_id', $c->visit_id)->whereNull('struck_at')->whereNotNull('spo2')->whereBetween('observed_at', [$from, $to])->orderByDesc('observed_at')->orderByDesc('id')->limit($limit)->get(['id', 'spo2', 'observed_at', 'recorded_by']));
        }

        // (the vital signs of a visit are copied to the stay: once is enough)
        return $r->sortBy([['observed_at', 'desc'], ['id', 'desc']])->unique(fn ($x) => $x->observed_at.'|'.$x->spo2)->take($limit)->map(fn ($x) => ['v' => (int) $x->spo2, 'at' => Carbon::parse($x->observed_at), 'by' => $x->recorded_by])->values()->all();
    }

    public static function warnMin($business_id): int
    {
        return max(15, (int) ClinicSettings::get($business_id, 'oxy_warn'));
    }

    /** Since when the patient breathes this flow through this device (another bottle alone changes nothing for them). */
    private static function newFlowAt(OxygenCourse $c): Carbon
    {
        $at = $c->started_at; $was = null;
        foreach ($c->flows->sortBy('id') as $f) {
            if ($was && ($was->lpm != $f->lpm || $was->device !== $f->device)) {
                $at = $f->from_at;
            }
            $was = $f;
        }

        return $at;
    }

    /**
     * Where a course stands: [flow, source, left (litres), end, spo2 => last or null, due => next check, late, alerts, tip].
     * alerts: [k, text, red]: out, soon, low, high, late, power, told most urgent first.
     */
    public static function state(OxygenCourse $c): array
    {
        $f = self::flow($c);
        $s = $f ? self::bottleOf($f) : null;
        $list = self::spo2($c, 1);
        $last = $list[0] ?? null;
        $end = $s ? self::endsAt($s) : null;
        $out = ['flow' => $f, 'source' => $s, 'left' => $s ? self::left($s) : null, 'end' => $end, 'spo2' => $last, 'due' => null, 'late' => false, 'alerts' => [], 'tip' => null];
        if ($c->ended_at) {
            return $out;
        }
        $al = [];
        if ($end) {
            $min = now()->diffInMinutes($end, false);
            if ($min <= 0) {
                $al[] = ['k' => 'out', 'red' => true, 'text' => __('oxygen.a_out', ['bottle' => self::label($s)])];
            } elseif ($min <= self::warnMin($c->business_id)) {
                $next = self::nextBottle($c, $s);
                $al[] = ['k' => 'soon', 'red' => ! $next || $min <= 20, 'text' => __('oxygen.a_soon', ['bottle' => self::label($s), 'span' => self::span($min), 'time' => self::clock($end)]).' '
                    .($next ? __('oxygen.a_next', ['bottle' => self::label($next), 'place' => $next->ward ? $next->ward->name : __('oxygen.store')]) : __('oxygen.a_none'))];
            }
        } elseif ($s && $s->kind === 'machine' && ! self::nextBottle($c, $s)) {
            $al[] = ['k' => 'power', 'red' => false, 'text' => __('oxygen.a_power')];
        }
        $fresh = $last && $last['at']->gte($c->started_at); // (a value from before the oxygen says why it was given, not how it goes)
        if ($fresh && $last['v'] < $c->target_min) {
            $al[] = ['k' => 'low', 'red' => true, 'text' => __('oxygen.a_low', ['v' => $last['v'], 'min' => $c->target_min])];
        } elseif ($fresh && $last['v'] > $c->target_max) {
            if (in_array($c->goal, ['newborn', 'early'], true)) {
                $al[] = ['k' => 'high', 'red' => true, 'text' => __('oxygen.a_high', ['v' => $last['v'], 'max' => $c->target_max])];
            } else {
                $out['tip'] = __($c->goal === 'lungs' ? 'oxygen.tip_lungs' : 'oxygen.tip_high', ['v' => $last['v'], 'max' => $c->target_max]);
            }
        }
        // soon after it began, after another flow, and as long as it is under what is asked; else as often as the doctor said
        $new = self::newFlowAt($c);
        $out['due'] = ! $fresh || ($new->gt($c->started_at) && $last['at']->lte($new)) ? $new->copy()->addMinutes(30)
            : ($last['v'] < $c->target_min ? $last['at']->copy()->addMinutes(30) : $last['at']->copy()->addHours($c->every_h));
        if ($out['due']->lt(now()->subMinutes(15))) {
            $out['late'] = true;
            $al[] = ['k' => 'late', 'red' => false, 'text' => $fresh ? __('oxygen.a_late', ['time' => self::clock($last['at'])]) : __('oxygen.a_never')];
        }
        $out['alerts'] = collect($al)->sortByDesc('red')->values()->all();

        return $out;
    }

    /** The bottle of a flow with everybody who breathes from it. */
    private static function bottleOf(OxygenFlow $f): ?OxygenSource
    {
        return OxygenSource::with(['flows', 'ward'])->find($f->source_id);
    }

    /** The bottle to have ready: started or full, in the ward first, then the store, then elsewhere. */
    private static function nextBottle(OxygenCourse $c, OxygenSource $now): ?OxygenSource
    {
        $w = (int) optional($c->admission)->ward_id;

        return OxygenSource::forBusiness($c->business_id)->where('kind', 'bottle')->whereNull('gone_at')->whereNull('empty_at')->whereNull('broken_at')->where('id', '!=', $now->id)
            ->with(['flows', 'ward'])->get()->filter(fn ($s) => self::flowNow($s) <= 0 && self::left($s) > 0)
            ->sortBy(fn ($s) => ((int) $s->ward_id === $w && $w ? 0 : ($s->ward_id ? 2 : 1)) * 1000000 - min(900000, self::left($s)))->first();
    }

    /** Whoever can be put on oxygen: ['a12' => [name, place, ward]] in a bed; 'v34' an open emergency or visit. */
    public static function inCare($business_id): array
    {
        $have = OxygenCourse::forBusiness($business_id)->whereNull('ended_at')->pluck('contact_id')->flip();
        $out = [];
        foreach (Admission::forBusiness($business_id)->where('status', 'active')->with(['patient', 'ward', 'bed'])->orderBy('ward_id')->limit(400)->get() as $a) {
            if ($a->patient && ! isset($have[$a->contact_id])) {
                $out['a'.$a->id] = ['name' => $a->patient->name, 'place' => trim(optional($a->ward)->name.($a->bed ? ' · '.$a->bed->bed_number : '')), 'ward' => (int) $a->ward_id];
                $have[$a->contact_id] = 1;
            }
        }
        foreach (Visit::forBusiness($business_id)->where('status', 'open')->where('visit_date', '>=', today()->subDays(3)->toDateString())->with('patient')->orderByRaw("type = 'emergency' DESC")->orderByDesc('id')->limit(200)->get() as $v) {
            if ($v->patient && ! isset($have[$v->contact_id])) {
                $out['v'.$v->id] = ['name' => $v->patient->name, 'place' => $v->type === 'emergency' ? __('oxygen.emergency') : __('oxygen.at_visit'), 'ward' => 0];
                $have[$v->contact_id] = 1;
            }
        }

        return $out;
    }

    /** 'a12' or 'v34' => [contact_id, admission, visit]; what is refused is said. */
    private static function who($business_id, $key): array
    {
        $a = $v = null;
        if (preg_match('/^a(\d+)$/', (string) $key, $m)) {
            $a = Admission::forBusiness($business_id)->where('status', 'active')->find($m[1]);
        } elseif (preg_match('/^v(\d+)$/', (string) $key, $m)) {
            $v = Visit::forBusiness($business_id)->whereIn('status', ['open', 'admitted'])->find($m[1]);
            $a = $v ? WardCare::activeAdmission($business_id, $v->contact_id) : null;
        }
        if (! $a && ! $v) {
            throw TheatreException::items(['who' => __('oxygen.e_who')]);
        }

        return [$a ? $a->contact_id : $v->contact_id, $a, $v ?: ($a->visit_id ? Visit::find($a->visit_id) : null)];
    }

    /** What is asked for by itself: from the age, a pregnancy followed here. */
    public static function goalFor($business_id, $contact_id): string
    {
        $born = DB::table('patient_details')->where('contact_id', $contact_id)->value('date_of_birth');
        if ($born && Carbon::parse($born)->gt(now()->subDays(29))) {
            return 'newborn';
        }

        return Vaccines::pregnant($business_id, $contact_id) ? 'pregnant' : 'usual';
    }

    /** What is unusual in a flow for this device and this age. */
    private static function odd($contact_id, $device, $lpm): array
    {
        $born = DB::table('patient_details')->where('contact_id', $contact_id)->value('date_of_birth');
        $days = $born ? Carbon::parse($born)->diffInDays(now()) : 20000;
        $out = [];
        if ($device === 'nasal') {
            [$max, $who] = $days < 29 ? [1, 'newborn'] : ($days < 366 ? [2, 'infant'] : ($days < 4383 ? [4, 'child'] : [6, 'adult']));
            if ($lpm > $max) {
                $out[] = __('oxygen.o_nasal', ['lpm' => self::n($lpm), 'max' => $max, 'who' => __('oxygen.is_'.$who)]);
            }
        }
        if ($device === 'mask' && $lpm < 5) {
            $out[] = __('oxygen.o_mask');
        }
        if ($device === 'bag' && $lpm < 10) {
            $out[] = __('oxygen.o_bag');
        }

        return $out;
    }

    // ------------------------------------------------------------------ what is done

    private static function time($in, ?Carbon $not_before = null): Carbon
    {
        try {
            $t = TheatreSafety::time($in['at'] ?? null);
        } catch (TheatreException $e) {
            throw TheatreException::items(['at' => $e->getMessage()]);
        }
        if ($not_before && $t->copy()->second(59)->lt($not_before)) {
            throw TheatreException::items(['at' => __('oxygen.e_before', ['time' => self::clock($not_before)])]);
        }

        return $not_before ? $t->max($not_before) : $t;
    }

    /** The bottle or machine chosen, kept for us until the end of the transaction. */
    private static function take($business_id, $id): OxygenSource
    {
        $s = $id ? OxygenSource::forBusiness($business_id)->whereNull('gone_at')->lockForUpdate()->find((int) $id) : null;
        if (! $s) {
            throw TheatreException::items(['source_id' => __('oxygen.e_source')]);
        }
        if ($s->empty_at || $s->broken_at) {
            throw TheatreException::items(['source_id' => __($s->empty_at ? 'oxygen.e_empty' : 'oxygen.e_broken', ['name' => self::label($s)])]);
        }

        return $s->load('flows');
    }

    /** Reads what was typed of the device and the flow. */
    private static function setting(array $in): array
    {
        $bad = [];
        $lpm = self::num($in['lpm'] ?? '', 0.1, 60);
        if (! $lpm) {
            $bad['lpm'] = __('oxygen.e_lpm');
        }
        if (! in_array($in['device'] ?? '', self::DEVICES, true)) {
            $bad['device'] = __('oxygen.e_device');
        }
        if (empty($in['source_id'])) {
            $bad['source_id'] = __('oxygen.e_source');
        }

        return [$in['device'] ?? null, $lpm, $bad];
    }

    /** Puts a course on a bottle or a machine from a time on. $bar: the gauge, when it was read. */
    private static function connect(OxygenCourse $c, OxygenSource $s, $device, $lpm, Carbon $at, $ward_id, $user_id, $bar = null, bool $sure = false): OxygenFlow
    {
        if ($s->kind === 'machine' && $s->max_lpm) {
            $free = $s->max_lpm - $s->flows->whereNull('to_at')->where('course_id', '!=', $c->id)->sum('lpm');
            if ($lpm > $free + 0.001) {
                throw TheatreException::items(['lpm' => $free > 0 ? __('oxygen.e_max', ['name' => $s->name, 'max' => self::n($free)]) : __('oxygen.e_busy', ['name' => $s->name])]);
            }
        }
        if ($s->kind === 'bottle') {
            if ($bar !== null) {
                self::read($s, $bar, $at, $user_id, $sure, 'bar');
            } elseif ($s->bar === null) {
                throw TheatreException::items(['bar' => __('oxygen.e_bar_first')]);
            }
            if (self::left($s, $at) <= 0) {
                throw TheatreException::items(['bar' => __('oxygen.e_flat', ['bar' => self::RESERVE])]);
            }
            $s->opened_at = $s->opened_at ?: $at;
            $s->ward_id = $ward_id ?: $s->ward_id;
            $s->save();
        }

        return OxygenFlow::create(['business_id' => $c->business_id, 'course_id' => $c->id, 'source_id' => $s->id, 'ward_id' => $ward_id, 'device' => $device, 'lpm' => $lpm, 'from_at' => $at, 'set_by' => $user_id]);
    }

    /** The bar typed in a window: null when empty; refused when it cannot be. */
    private static function bar($v, $field, bool $needed = false): ?float
    {
        $b = self::num($v, 0, 350);
        if ($b === false || ($needed && $b === null)) {
            throw TheatreException::items([$field => __('oxygen.e_bar')]);
        }

        return $b;
    }

    /** [the course, what must be told to the doctor at once or null] */
    public static function start($business_id, array $in, $user, bool $sure = false): array
    {
        [$contact_id, $a, $v] = self::who($business_id, $in['who'] ?? '');
        if (OxygenCourse::forBusiness($business_id)->where('contact_id', $contact_id)->whereNull('ended_at')->exists()) {
            throw TheatreException::items(['who' => __('oxygen.e_already')]);
        }
        if (DB::table('patient_details')->where('contact_id', $contact_id)->whereNotNull('deceased_at')->exists()) {
            throw TheatreException::items(['who' => __('oxygen.e_dead')]);
        }
        [$device, $lpm, $bad] = self::setting($in);
        $o2 = self::whole($in['spo2'] ?? '', 30, 100);
        if ($o2 === false) {
            $bad['spo2'] = __('oxygen.e_spo2');
        }
        $goal = isset(self::GOALS[$in['goal'] ?? '']) ? $in['goal'] : self::goalFor($business_id, $contact_id);
        if ($bad) {
            throw TheatreException::items($bad);
        }
        $at = self::time($in, $a ? Carbon::parse($a->admission_date) : Carbon::parse($v->created_at));
        $ask = self::odd($contact_id, $device, $lpm);
        if ($ask && ! $sure) {
            throw TheatreException::ask($ask);
        }

        return DB::transaction(function () use ($business_id, $contact_id, $a, $v, $in, $user, $sure, $device, $lpm, $o2, $goal, $at) {
            $s = self::take($business_id, $in['source_id']);
            $order = self::mayOrder($user);
            $how = ClinicSettings::get($business_id, 'oxy_bill');
            $price = (float) ClinicSettings::get($business_id, 'oxy_price');
            $c = OxygenCourse::create(['business_id' => $business_id, 'contact_id' => $contact_id, 'admission_id' => optional($a)->id, 'visit_id' => optional($v)->id,
                'goal' => $goal, 'target_min' => self::GOALS[$goal][0], 'target_max' => self::GOALS[$goal][1], 'every_h' => (int) ClinicSettings::get($business_id, 'oxy_every') ?: 4,
                'ordered_by' => $order ? $user->id : null, 'ordered_at' => $order ? now() : null, 'started_at' => $at, 'started_by' => $user->id,
                'bill' => $price > 0 && in_array($how, self::BILL, true) ? $how : 'none', 'price' => $price]);
            self::connect($c, $s, $device, $lpm, $at, optional($a)->ward_id, $user->id, $s->kind === 'bottle' ? self::bar($in['bar'] ?? '', 'bar') : null, $sure);
            $tell = $o2 ? self::writeVital($c, ['spo2' => $o2], $at->copy()->subMinute(), $user->id) : null; // (before it: why it was given)

            return [$c, $tell];
        });
    }

    private static function whole($v, $min, $max)
    {
        $n = self::num($v, $min, $max);

        return $n === null || $n === false ? $n : (floor($n) == $n ? (int) $n : false);
    }

    private static function live(OxygenCourse $c): OxygenFlow
    {
        $f = $c->ended_at ? null : self::flow($c);
        if (! $f) {
            throw new TheatreException(__('oxygen.e_ended'));
        }

        return $f;
    }

    /** Another flow, another mask, another bottle. */
    public static function change(OxygenCourse $c, array $in, $user, bool $sure = false): string
    {
        $f = self::live($c);
        $at = self::time($in, $f->from_at);
        [$device, $lpm, $bad] = self::setting($in);
        $other = (int) ($in['source_id'] ?? 0) !== (int) $f->source_id;
        $old = $f->source;
        $was = $in['old'] ?? '';
        if ($other && $old->kind === 'bottle' && ! in_array($was, ['empty', 'some'], true)) {
            $bad['old'] = __('oxygen.e_old', ['name' => self::label($old)]);
        }
        if ($bad) {
            throw TheatreException::items($bad);
        }
        if (! $other && $device === $f->device && abs($lpm - $f->lpm) < 0.001) {
            throw TheatreException::items(['lpm' => __('oxygen.e_same')]);
        }
        $ask = self::odd($c->contact_id, $device, $lpm);
        $with = $other && $was === 'empty' ? OxygenFlow::where('source_id', $old->id)->whereNull('to_at')->where('course_id', '!=', $c->id)->with('course.patient')->get() : collect();
        if ($with->isNotEmpty()) {
            $ask[] = __('oxygen.o_with', ['bottle' => self::label($old), 'names' => $with->map(fn ($x) => optional(optional($x->course)->patient)->name)->implode(', ')]);
        }
        if ($ask && ! $sure) {
            throw TheatreException::ask($ask);
        }

        return DB::transaction(function () use ($c, $in, $user, $sure, $f, $at, $device, $lpm, $other, $old, $was, $with) {
            $s = self::take($c->business_id, $in['source_id']);
            $ward = optional($c->admission)->ward_id;
            $msg = __('oxygen.ok_change');
            if ($other && $old->kind === 'bottle') {
                $o = OxygenSource::lockForUpdate()->find($old->id)->load('flows');
                $said = $was === 'empty' ? self::flat($o, $at, $user->id) : self::read($o, self::bar($in['old_bar'] ?? '', 'old_bar'), $at, $user->id, $sure, 'old_bar');
                $msg .= $said ? ' '.$said : '';
            }
            $f->update(['to_at' => $at]);
            self::connect($c, $s->load('flows'), $device, $lpm, $at, $ward, $user->id, $other && $s->kind === 'bottle' ? self::bar($in['bar'] ?? '', 'bar') : null, $sure);
            foreach ($with as $w) { // the others who breathed from the empty bottle
                $from = $at->copy()->max($w->from_at);
                $w->update(['to_at' => $from]);
                self::connect($w->course, $s->load('flows'), $w->device, $w->lpm, $from, optional($w->course->admission)->ward_id, $user->id);
            }

            return $msg;
        });
    }

    /** Looked at: the oxygen in the blood, the gauge. [words, is it worrying] */
    public static function check(OxygenCourse $c, array $in, $user, bool $sure = false): array
    {
        $f = self::live($c);
        $at = self::time($in, $c->started_at);
        $v = ['spo2' => self::whole($in['spo2'] ?? '', 30, 100), 'pulse' => self::whole($in['pulse'] ?? '', 20, 260), 'respiratory_rate' => self::whole($in['rr'] ?? '', 4, 120)];
        $bad = [];
        foreach (['spo2' => 'spo2', 'pulse' => 'pulse', 'respiratory_rate' => 'rr'] as $k => $field) {
            if ($v[$k] === false) {
                $bad[$field] = __('oxygen.e_'.$field);
            }
        }
        if ($v['spo2'] === null && $v['pulse'] === null && $v['respiratory_rate'] === null && trim((string) ($in['bar'] ?? '')) === '') {
            $bad['spo2'] = __('oxygen.e_spo2');
        }
        if ($bad) {
            throw TheatreException::items($bad);
        }

        return DB::transaction(function () use ($c, $in, $user, $sure, $f, $at, $v) {
            $said = [];
            $worry = false;
            if ($f->source->kind === 'bottle' && ($bar = self::bar($in['bar'] ?? '', 'bar')) !== null) {
                $said[] = self::read(OxygenSource::lockForUpdate()->find($f->source_id)->load('flows'), $bar, $at, $user->id, $sure, 'bar');
            }
            if (array_filter($v)) {
                $tell = self::writeVital($c, $v, $at, $user->id);
                if ($tell) {
                    $said[] = $tell;
                    $worry = true;
                } elseif ($v['spo2'] && $v['spo2'] < $c->target_min) {
                    $said[] = __('oxygen.say_low', ['v' => $v['spo2'], 'min' => $c->target_min]);
                    $worry = true;
                } elseif ($v['spo2'] && $v['spo2'] > $c->target_max) {
                    $said[] = in_array($c->goal, ['newborn', 'early'], true) ? __('oxygen.a_high', ['v' => $v['spo2'], 'max' => $c->target_max]) : __($c->goal === 'lungs' ? 'oxygen.tip_lungs' : 'oxygen.tip_high', ['v' => $v['spo2'], 'max' => $c->target_max]);
                    $worry = in_array($c->goal, ['newborn', 'early'], true);
                }
            }

            return [trim(__('oxygen.ok_check').' '.implode(' ', array_filter($said))), $worry];
        });
    }

    /** Written with the vital signs of the stay, or of the visit; what must be told to the doctor at once, or null. */
    private static function writeVital(OxygenCourse $c, array $v, Carbon $at, $user_id): ?string
    {
        $age = VisitChecks::ageOf($c->contact_id);
        if ($c->admission_id) {
            $n = NursingVital::create(['business_id' => $c->business_id, 'admission_id' => $c->admission_id, 'contact_id' => $c->contact_id, 'observed_at' => $at, 'recorded_by' => $user_id,
                'spo2' => $v['spo2'] ?? null, 'pulse' => $v['pulse'] ?? null, 'respiratory_rate' => $v['respiratory_rate'] ?? null]);
            $signs = array_values(VisitChecks::signs($n, $age));

            return $signs ? __('vchecks.tell_now', ['what' => implode(' · ', $signs)]) : null;
        }
        $visit = $c->visit;
        if (! $visit || ! VisitChecks::ready()) {
            return null;
        }
        VisitChecks::keepOld($visit);
        $k = VisitChecks::record($visit, ['vitals_spo2' => $v['spo2'] ?? null, 'vitals_pulse' => $v['pulse'] ?? null, 'vitals_resp_rate' => $v['respiratory_rate'] ?? null], null, null, $user_id, $at);
        VisitChecks::applyToVisit($visit);
        $visit->save();

        return VisitChecks::tellNow($k, $age);
    }

    /** What the doctor asks for. */
    public static function order(OxygenCourse $c, array $in, $user): void
    {
        self::live($c);
        $min = self::whole($in['target_min'] ?? '', 80, 98);
        $max = self::whole($in['target_max'] ?? '', 85, 100);
        $bad = [];
        if (! isset(self::GOALS[$in['goal'] ?? ''])) {
            $bad['goal'] = __('oxygen.e_goal');
        }
        if (! $min || ! $max || $min >= $max) {
            $bad['target_min'] = __('oxygen.e_target');
        }
        if ($bad) {
            throw TheatreException::items($bad);
        }
        $c->update(['goal' => $in['goal'], 'target_min' => $min, 'target_max' => $max, 'every_h' => in_array((int) ($in['every_h'] ?? 0), self::EVERY, true) ? (int) $in['every_h'] : $c->every_h,
            'order_note' => self::clean($in['order_note'] ?? '', 300), 'ordered_by' => $user->id, 'ordered_at' => now()]);
    }

    public static function stop(OxygenCourse $c, array $in, $user, bool $sure = false): string
    {
        $f = self::live($c);
        $why = $in['end_why'] ?? '';
        $note = self::clean($in['end_note'] ?? '', 250);
        $o2 = self::whole($in['spo2'] ?? '', 30, 100);
        $bad = [];
        if (! in_array($why, self::END, true)) {
            $bad['end_why'] = __('oxygen.e_why');
        } elseif ($why === 'other' && ! $note) {
            $bad['end_note'] = __('oxygen.e_say');
        }
        if ($o2 === false) {
            $bad['spo2'] = __('oxygen.e_spo2');
        }
        if ($bad) {
            throw TheatreException::items($bad);
        }
        if ($why === 'mistake' && $c->charges->isNotEmpty()) {
            throw TheatreException::items(['end_why' => __('oxygen.e_billed')]);
        }
        $at = self::time($in, $f->from_at);
        $low = $o2 ?: (self::state($c)['spo2']['v'] ?? null);
        if ($why === 'better' && $low && $low < $c->target_min && ! $sure) {
            throw TheatreException::ask([__('oxygen.o_stop', ['v' => $low, 'min' => $c->target_min])]);
        }

        return DB::transaction(function () use ($c, $in, $user, $sure, $f, $why, $note, $o2, $at) {
            $said = null;
            if ($f->source->kind === 'bottle') {
                $s = OxygenSource::lockForUpdate()->find($f->source_id)->load('flows');
                if (! empty($in['flat'])) {
                    $said = self::flat($s, $at, $user->id);
                } elseif (($bar = self::bar($in['bar'] ?? '', 'bar')) !== null) {
                    $said = self::read($s, $bar, $at, $user->id, $sure, 'bar');
                }
            }
            $f->update(['to_at' => $at]);
            if ($o2) {
                self::writeVital($c, ['spo2' => $o2], $at, $user->id);
            }
            $c->update(['ended_at' => $at, 'ended_by' => $user->id, 'end_why' => $why, 'end_note' => $note]);
            $n = self::post($c->fresh(['flows', 'charges']), $user->id);

            return trim(__('oxygen.ok_stop').' '.($n ? __('oxygen.ok_billed', ['what' => self::units($c->bill, $n[0]), 'amount' => TheatreCosts::money($n[1])]) : '').' '.$said);
        });
    }

    // ------------------------------------------------------------------ the bill

    /** "14 hours", "2 days", "3.5 m³" */
    public static function units($how, $n): string
    {
        return $how === 'm3' ? self::n($n).' m³' : trans_choice($how === 'day' ? 'oxygen.days' : 'oxygen.hours', (int) $n, ['n' => (int) $n]);
    }

    /** What was used so far, in what is billed: whole units while it runs, the one begun too when it is over (5 minutes are let go). */
    public static function due(OxygenCourse $c, ?Carbon $to = null): float
    {
        $end = $c->ended_at ?: ($to ?: now());
        $min = $l = 0;
        foreach ($c->flows as $f) {
            $m = max(0, $f->from_at->diffInSeconds(($f->to_at ?: $end)->min($end), false) / 60);
            $min += $m;
            $l += $m * $f->lpm;
        }
        if ($min <= 0) {
            return 0;
        }
        if ($c->bill === 'm3') {
            return $c->ended_at ? max(0.1, ceil(round($l / 100, 3)) / 10) : floor($l / 100) / 10;
        }
        $of = $c->bill === 'day' ? 1440 : 60;

        return $c->ended_at ? max(1, ceil(($min - 5) / $of)) : floor($min / $of);
    }

    /** Puts on the bill what is not there yet: [units, amount], or null. */
    public static function post(OxygenCourse $c, $user_id): ?array
    {
        if ($c->bill === 'none' || $c->price <= 0 || $c->end_why === 'mistake') {
            return null;
        }

        return DB::transaction(function () use ($c, $user_id) {
            OxygenCourse::where('id', $c->id)->lockForUpdate()->first();
            $n = round(self::due($c) - (float) OxygenCharge::where('course_id', $c->id)->sum('units'), 2);
            if ($n <= 0) {
                return null;
            }
            $from = OxygenCharge::where('course_id', $c->id)->max('upto_at');
            $to = $c->ended_at ?: now();
            $what = __('oxygen.line', ['from' => ($from ? Carbon::parse($from) : $c->started_at)->format('d/m H:i'), 'to' => $to->format('d/m H:i')]);
            $a = $c->admission_id ? Admission::find($c->admission_id) : null;
            $loc = $a ? (new AdmissionBill())->locationFor($a) : (optional($c->visit)->location_id ?: BusinessLocation::where('business_id', $c->business_id)->orderBy('id')->value('id'));
            $v = ClinicServices::generic($c->business_id, 'oxygen', $user_id);
            $t = (new HospitalBillingUtil())->chargePatientFee(['business_id' => $c->business_id, 'contact_id' => $c->contact_id, 'location_id' => $loc, 'created_by' => $user_id, 'charge_type' => 'oxygen',
                'description' => $what, 'visit_id' => $c->visit_id, 'admission_id' => $c->admission_id, 'keep_admission' => (bool) $a,
                'lines' => [['variation_id' => $v->id, 'product_id' => $v->product_id, 'quantity' => $n, 'unit_price' => $c->price, 'note' => $what.' ('.self::units($c->bill, $n).')']]]);
            OxygenCharge::create(['business_id' => $c->business_id, 'course_id' => $c->id, 'units' => $n, 'price' => $c->price, 'transaction_id' => optional($t)->id, 'upto_at' => $to]);

            return [$n, $n * $c->price];
        });
    }

    /** The stay's bill is being brought up to date: the oxygen of the days before today; all of it when the stay closes. */
    public static function catchUp(Admission $a, $user_id, ?Carbon $closing = null): void
    {
        if (! self::ready()) {
            return;
        }
        foreach (OxygenCourse::where('admission_id', $a->id)->whereNull('ended_at')->with(['flows', 'charges'])->get() as $c) {
            if ($closing) {
                self::end($c, $closing, $user_id, request()->input('discharge_outcome') === 'died' ? 'died' : 'left');
            } elseif (($c->charges->max('upto_at') ?: $c->started_at)->lt(today())) {
                self::post($c, $user_id);
            }
        }
    }

    /** Closed because the patient is gone (discharged, dead, visit closed), not by the nurse. */
    private static function end(OxygenCourse $c, Carbon $when, $user_id, $why): void
    {
        $when = $when->copy()->min(now());
        foreach ($c->flows->whereNull('to_at') as $f) {
            $f->update(['to_at' => $when->copy()->max($f->from_at)]);
        }
        $c->update(['ended_at' => $when->copy()->max($c->started_at), 'ended_by' => $user_id, 'end_why' => $why]);
        self::post($c->fresh(['flows', 'charges']), $user_id);
    }

    /** Admitted while on oxygen: it goes on, on the bill of the stay. */
    public static function toStay(Admission $a): void
    {
        if (self::ready() && $a->status === 'active') {
            OxygenCourse::where('business_id', $a->business_id)->where('contact_id', $a->contact_id)->whereNull('ended_at')->whereNull('admission_id')->get()->each->update(['admission_id' => $a->id]);
        }
    }

    /** Courses still running for patients who left another way (visit closed, stay ended elsewhere): closed at that hour. */
    public static function sweep($business_id = null): int
    {
        if (! self::ready()) {
            return 0;
        }
        $n = 0;
        foreach (OxygenCourse::whereNull('ended_at')->when($business_id, fn ($q) => $q->where('business_id', $business_id))->with(['flows', 'charges', 'admission' => fn ($q) => $q->withTrashed(), 'visit'])->get() as $c) {
            try {
                if ($c->admission_id) {
                    $a = $c->admission;
                    if ($a && $a->status === 'active' && ! $a->trashed()) {
                        continue;
                    }
                    self::end($c, Carbon::parse(optional($a)->discharge_date ?: now()), $c->started_by, optional($a)->discharge_outcome === 'died' ? 'died' : 'left');
                    $n++;
                } elseif (! $c->visit || in_array($c->visit->status, ['closed', 'cancelled'], true)) {
                    self::end($c, Carbon::parse(optional($c->visit)->closed_at ?: now()), $c->started_by, 'left');
                    $n++;
                }
            } catch (\Throwable $e) {
                \Log::warning('OxygenCare sweep '.$c->id.': '.$e->getMessage());
            }
        }

        return $n;
    }

    /** Before a discharge: the oxygen must be written as stopped (its last hours are on the bill); null when it is. */
    public static function dischargeRefusal(Admission $a, $outcome): ?string
    {
        return self::ready() && ! in_array($outcome, ['died', 'absconded'], true) && OxygenCourse::where('admission_id', $a->id)->whereNull('ended_at')->exists() ? __('oxygen.e_discharge') : null;
    }

    // ------------------------------------------------------------------ the bottles

    /** The gauge was read. What must be said of it (a leak), or null. */
    private static function read(OxygenSource $s, ?float $bar, Carbon $at, $user_id, bool $sure, $field): ?string
    {
        if ($bar === null) {
            return null;
        }
        if ($s->full_bar && $bar > $s->full_bar * 1.15) {
            throw TheatreException::items([$field => __('oxygen.e_over', ['bar' => $s->full_bar])]);
        }
        if ($s->bar_at && $at->copy()->second(59)->lt($s->bar_at)) {
            throw TheatreException::items(['at' => __('oxygen.e_later', ['time' => self::clock($s->bar_at)])]);
        }
        $was = self::gauge($s, $at);
        if ($was !== null && $s->opened_at && $bar > $was + 25 && ! $sure) {
            throw TheatreException::ask([__('oxygen.o_more', ['bottle' => self::label($s), 'bar' => self::n($bar), 'was' => self::n(round($was))])]);
        }
        $lost = $was === null ? 0 : ($was - $bar) * $s->size_l;
        OxygenReading::create(['business_id' => $s->business_id, 'source_id' => $s->id, 'bar' => $bar, 'lost_l' => round($lost, 1), 'read_at' => $at, 'read_by' => $user_id]);
        $s->fill(['bar' => $bar, 'bar_at' => $at])->save();

        return $was !== null && $was - $bar >= self::LEAK ? __('oxygen.say_leak', ['bottle' => self::label($s), 'litres' => self::litres($lost)]) : null;
    }

    private static function flat(OxygenSource $s, Carbon $at, $user_id): ?string
    {
        if ($s->bar_at && $at->copy()->second(59)->lt($s->bar_at)) {
            throw TheatreException::items(['at' => __('oxygen.e_later', ['time' => self::clock($s->bar_at)])]);
        }
        $left = self::left($s, $at);
        OxygenReading::create(['business_id' => $s->business_id, 'source_id' => $s->id, 'bar' => 0, 'lost_l' => round($left, 1), 'read_at' => $at, 'read_by' => $user_id]);
        $s->fill(['bar' => 0, 'bar_at' => $at, 'empty_at' => $at, 'opened_at' => $s->opened_at ?: $at])->save();

        return $left >= self::LEAK * $s->size_l ? __('oxygen.say_leak', ['bottle' => self::label($s), 'litres' => self::litres($left)]) : null;
    }

    /** Full bottles arrived: each gets the next number. */
    public static function receive($business_id, array $in, $user): array
    {
        $n = self::whole($in['count'] ?? '', 1, 200);
        $size = self::num($in['size_l'] ?? '', 0.5, 100);
        $bar = self::num($in['full_bar'] ?? '', 50, 300);
        $cost = self::num($in['cost'] ?? '', 0, 100000000);
        $day = OutsideTests::date($in['received_on'] ?? '') ?: today();
        $bad = array_filter(['count' => $n ? null : __('oxygen.e_count'), 'size_l' => $size ? null : __('oxygen.e_size'), 'full_bar' => $bar ? null : __('oxygen.e_full'),
            'cost' => $cost === false ? __('oxygen.e_cost') : null, 'received_on' => $day->gt(today()) ? __('theatre.e_future') : null]);
        if ($bad) {
            throw TheatreException::items($bad);
        }
        $ward = self::ward($business_id, $in['ward_id'] ?? null);

        return DB::transaction(function () use ($business_id, $in, $user, $n, $size, $bar, $cost, $day, $ward) {
            DB::table('business')->where('id', $business_id)->lockForUpdate()->first(); // (two deliveries at once: no number twice)
            $last = (int) OxygenSource::forBusiness($business_id)->where('kind', 'bottle')->selectRaw('MAX(CAST(name AS UNSIGNED)) m')->value('m');
            $key = now()->format('ymdHis');
            foreach (range(1, $n) as $i) {
                OxygenSource::create(['business_id' => $business_id, 'kind' => 'bottle', 'name' => (string) ($last + $i), 'size_l' => $size, 'full_bar' => $bar, 'bar' => $bar, 'bar_at' => now(), 'ward_id' => $ward,
                    'received_on' => $day, 'delivery' => $key, 'supplier' => self::clean($in['supplier'] ?? '', 120), 'cost' => $cost, 'created_by' => $user->id]);
            }

            return [$last + 1, $last + $n];
        });
    }

    private static function ward($business_id, $id): ?int
    {
        return $id ? (Ward::forBusiness($business_id)->where('id', (int) $id)->value('id') ?: null) : null;
    }

    /** A machine or a wall outlet: new, or corrected. */
    public static function machine($business_id, ?OxygenSource $s, array $in, $user): void
    {
        $name = self::clean($in['name'] ?? '', 60);
        $kind = ($in['kind'] ?? '') === 'wall' ? 'wall' : 'machine';
        $max = self::num($in['max_lpm'] ?? '', 0.5, 100);
        $bad = array_filter(['name' => $name ? null : __('oxygen.e_name'), 'max_lpm' => $kind === 'machine' && ! $max ? __('oxygen.e_max_lpm') : null]);
        if ($bad) {
            throw TheatreException::items($bad);
        }
        $row = ['name' => $name, 'kind' => $kind, 'max_lpm' => $kind === 'machine' ? $max : null, 'ward_id' => self::ward($business_id, $in['ward_id'] ?? null)];
        $s ? $s->update($row) : OxygenSource::create($row + ['business_id' => $business_id, 'created_by' => $user->id]);
    }

    /** What is done to one bottle or machine: read, place, gone, broken, works. */
    public static function step(OxygenSource $s, $what, array $in, $user, bool $sure = false): string
    {
        $s->load('flows');
        $on = self::flowNow($s) > 0;
        $msg = __('oxygen.ok_'.$what);
        switch ($what) {
            case 'read':
                if ($s->kind !== 'bottle' || $s->empty_at) {
                    throw new TheatreException(__('oxygen.e_source'));
                }

                return DB::transaction(function () use ($s, $in, $user, $sure, $on, $msg) {
                    if (! empty($in['flat'])) {
                        if ($on) {
                            throw new TheatreException(__('oxygen.e_on'));
                        }

                        return trim($msg.' '.self::flat($s, now(), $user->id));
                    }
                    $said = self::read($s, self::bar($in['bar'] ?? '', 'bar', true), now(), $user->id, $sure, 'bar');
                    $s->opened_at || $s->bar >= $s->full_bar * 0.9 ? null : $s->update(['opened_at' => now()]); // (used without a patient written: theatre...)

                    return trim($msg.' '.$said);
                });
            case 'place':
                if ($on) {
                    throw new TheatreException(__('oxygen.e_on'));
                }
                $s->update(['ward_id' => self::ward($s->business_id, $in['ward_id'] ?? null)]);
                break;
            case 'gone':
                $why = $in['gone_why'] ?? '';
                if (! in_array($why, self::GONE, true)) {
                    throw TheatreException::items(['gone_why' => __('oxygen.e_why')]);
                }
                if ($on) {
                    throw new TheatreException(__('oxygen.e_on'));
                }
                if ($why === 'mistake' && $s->flows()->exists()) {
                    throw TheatreException::items(['gone_why' => __('oxygen.e_was_used')]);
                }
                $note = self::clean($in['gone_note'] ?? '', 250);
                if (in_array($why, ['lost', 'faulty'], true) && ! $note) {
                    throw TheatreException::items(['gone_note' => __('oxygen.e_say')]);
                }
                $s->update(['gone_at' => now(), 'gone_why' => $why, 'gone_note' => $note, 'gone_by' => $user->id]);
                break;
            case 'broken':
                if ($on) {
                    throw new TheatreException(__('oxygen.e_on'));
                }
                $s->update(['broken_at' => now()]);
                break;
            case 'works':
                $s->update(['broken_at' => null]);
                break;
        }

        return $msg;
    }

    /** The empty bottles leave with the supplier. */
    public static function sendBack($business_id, array $ids, $note, $user): int
    {
        $l = OxygenSource::forBusiness($business_id)->where('kind', 'bottle')->whereNull('gone_at')->whereNotNull('empty_at')->whereIn('id', array_map('intval', $ids))->get();
        if ($l->isEmpty()) {
            throw new TheatreException(__('oxygen.e_none'));
        }
        $l->each->update(['gone_at' => now(), 'gone_why' => 'back', 'gone_note' => self::clean($note, 250), 'gone_by' => $user->id]);

        return $l->count();
    }

    public static function settings($business_id, array $in): void
    {
        $price = self::num($in['oxy_price'] ?? '', 0, 100000000);
        $how = in_array($in['oxy_bill'] ?? '', self::BILL, true) ? $in['oxy_bill'] : 'none';
        if ($how !== 'none' && ! $price) {
            throw TheatreException::items(['oxy_price' => __('oxygen.e_price')]);
        }
        $low = self::whole($in['oxy_low'] ?? '', 0, 200);
        if ($low === false || $low === null) {
            throw TheatreException::items(['oxy_low' => __('oxygen.e_low')]);
        }
        ClinicSettings::put($business_id, ['oxy_bill' => $how, 'oxy_price' => $price ?: 0, 'oxy_low' => $low, 'oxy_warn' => in_array((int) ($in['oxy_warn'] ?? 0), [30, 60, 120, 180], true) ? (int) $in['oxy_warn'] : 60,
            'oxy_every' => in_array((int) ($in['oxy_every'] ?? 0), self::EVERY, true) ? (int) $in['oxy_every'] : 4]);
    }

    /** What the windows offer: [{id, name, kind, left, free, ward, place, state, bar, lpm}]. */
    public static function choices($business_id): array
    {
        return self::sources($business_id)->filter(fn ($s) => ! in_array(self::sourceState($s), ['empty', 'broken'], true))->map(function ($s) {
            $lpm = self::flowNow($s);

            return ['id' => $s->id, 'name' => self::label($s), 'kind' => $s->kind, 'left' => $s->kind === 'bottle' ? round(self::left($s)) : null, 'free' => $s->kind === 'machine' && $s->max_lpm ? round(max(0, $s->max_lpm - $lpm), 2) : null, 'max' => $s->max_lpm,
                'ward' => (int) $s->ward_id, 'place' => $s->ward ? $s->ward->name : ($s->kind === 'bottle' ? __('oxygen.store') : ''), 'state' => self::sourceState($s), 'bar' => $s->kind === 'bottle' ? round(self::gauge($s) ?? 0) : null, 'size' => $s->size_l, 'lpm' => $lpm,
                'who' => $s->flows->whereNull('to_at')->map(fn ($f) => optional(optional($f->course)->patient)->name)->filter()->implode(', ')];
        })->values()->all();
    }

    // ------------------------------------------------------------------ who is called

    /** For the nurse: what calls in the ward (or everywhere): {count, red, names, title} or null. */
    public static function forNurse($business_id, $user): ?array
    {
        if (! self::used($business_id)) {
            return null;
        }
        $ward = (int) $user->clinic_ward_id;
        $l = self::running($business_id)->filter(fn ($c) => ! $ward || ! $c->admission || (int) $c->admission->ward_id === $ward)
            ->map(fn ($c) => ['c' => $c, 'al' => self::state($c)['alerts']])->filter(fn ($x) => collect($x['al'])->contains(fn ($a) => $a['k'] !== 'power'))->values();
        if ($l->isEmpty()) {
            return null;
        }
        $first = $l->flatMap(fn ($x) => array_map(fn ($a) => $a + ['name' => optional($x['c']->patient)->name], $x['al']))->sortByDesc('red')->first();

        return ['count' => $l->count(), 'red' => $l->contains(fn ($x) => collect($x['al'])->contains('red', true)), 'title' => $l->count() === 1 ? $first['name'].': '.$first['text'] : trans_choice('oxygen.bubble', $l->count(), ['n' => $l->count()]),
            'names' => $l->count() === 1 ? self::place($l[0]['c']) : $l->take(3)->map(fn ($x) => optional($x['c']->patient)->name)->implode(', '),
            'key' => 'oxy'.substr(md5($l->map(fn ($x) => $x['c']->id.collect($x['al'])->pluck('k')->implode(''))->implode(',').now()->format('ymdH')), 0, 10), 'url' => $l->count() === 1 ? self::url($l[0]['c']) : url('oxygen')];
    }

    /** For whoever keeps the bottles: too few full ones, or less than a day left at the flow of now. */
    public static function forKeeper($business_id): ?array
    {
        if (! self::used($business_id)) {
            return null;
        }
        $s = self::stock($business_id);
        $short = $s['until'] && $s['until']->lt(now()->addDay());
        if (! $s['low'] && ! $short) {
            return null;
        }

        return ['red' => $s['full'] === 0 || $short, 'title' => trans_choice('oxygen.b_full', $s['full'], ['n' => $s['full']]), 'sub' => $s['until'] ? __('oxygen.b_until', ['time' => self::clock($s['until'])]) : __('oxygen.b_order')];
    }

    /** For the doctor: under what was asked though not in danger (danger is called with the vital signs); started without their word. */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! self::used($business_id)) {
            return [];
        }
        $out = [];
        foreach (self::running($business_id) as $c) {
            $d = optional($c->admission)->admitting_doctor_id;
            $e = optional($c->visit)->doctor_id;
            if (($d || $e) && (int) $d !== (int) $user_id && (int) $e !== (int) $user_id) {
                continue;
            }
            $name = optional($c->patient)->name;
            $s = self::state($c);
            $al = collect($s['alerts'])->first(fn ($a) => ($a['k'] === 'low' && $s['spo2']['v'] >= 90) || $a['k'] === 'high');
            if ($al) {
                $key = 'oxl'.$c->id.'x'.$s['spo2']['at']->timestamp;
                if (! isset($seen[$key])) {
                    $out[] = ['key' => $key, 'kind' => 'vitals', 'urgent' => true, 'icon' => 'fa-lungs', 'title' => $name.': '.$al['text'], 'sub' => self::line($c, $s).' · '.self::place($c)];
                }
            }
            if (! $c->ordered_by && ! isset($seen['oxo'.$c->id])) {
                $out[] = ['key' => 'oxo'.$c->id, 'kind' => 'vitals', 'urgent' => false, 'icon' => 'fa-lungs', 'title' => __('oxygen.al_order', ['name' => $name]), 'sub' => self::line($c, $s).' · '.self::place($c)];
            }
        }

        return $out;
    }

    public static function openUrl($business_id, $key): ?string
    {
        $c = preg_match('/^ox[lo](\d+)(x\d+)?$/', (string) $key, $m) ? OxygenCourse::forBusiness($business_id)->find((int) $m[1]) : null;

        return $c ? self::url($c) : null;
    }

    /** "5 L/min, mask" */
    public static function line(OxygenCourse $c, ?array $s = null): string
    {
        $f = $s['flow'] ?? self::flow($c);

        return $f ? self::n($f->lpm).' L/min · '.__('oxygen.d_'.$f->device) : '';
    }

    // ------------------------------------------------------------------ the month

    /** Litres and minutes given to patients in a period, from bottles only or from all. */
    public static function given($business_id, Carbon $from, Carbon $to, $kind = null): array
    {
        $r = ['litres' => 0.0, 'minutes' => 0.0, 'patients' => [], 'wards' => [], 'kinds' => []];
        $flows = OxygenFlow::where('oxygen_flows.business_id', $business_id)->where('from_at', '<', $to)->where(fn ($q) => $q->whereNull('to_at')->orWhere('to_at', '>', $from))
            ->whereHas('course', fn ($q) => $q->whereNull('end_why')->orWhere('end_why', '!=', 'mistake'))->when($kind, fn ($q) => $q->whereHas('source', fn ($s) => $s->where('kind', $kind)))->with(['course:id,contact_id', 'source:id,kind'])->get();
        foreach ($flows as $f) {
            $m = $f->from_at->max($from)->diffInSeconds(($f->to_at ?: now())->min($to)->min(now()), false) / 60;
            if ($m <= 0) {
                continue;
            }
            $l = $m * $f->lpm;
            $r['litres'] += $l;
            $r['minutes'] += $m;
            $r['patients'][$f->course->contact_id] = 1;
            $w = (int) $f->ward_id;
            $r['wards'][$w] = ['litres' => ($r['wards'][$w]['litres'] ?? 0) + $l, 'minutes' => ($r['wards'][$w]['minutes'] ?? 0) + $m, 'patients' => ($r['wards'][$w]['patients'] ?? []) + [$f->course->contact_id => 1]];
            $r['kinds'][$f->source->kind] = ($r['kinds'][$f->source->kind] ?? 0) + $l;
        }

        return $r;
    }

    public static function month($business_id, Carbon $from, Carbon $to): array
    {
        $end = $to->copy()->endOfDay();
        $got = OxygenSource::forBusiness($business_id)->where('kind', 'bottle')->where(fn ($q) => $q->whereNull('gone_why')->orWhere('gone_why', '!=', 'mistake'))->whereBetween('received_on', [$from->toDateString(), $to->toDateString()])->get();
        $g = self::given($business_id, $from, $end);
        $names = Ward::withTrashed()->whereIn('id', array_keys($g['wards']))->pluck('name', 'id');
        $lost = (float) OxygenReading::where('business_id', $business_id)->whereBetween('read_at', [$from, $end])->whereHas('source', fn ($q) => $q->whereNull('gone_why')->orWhere('gone_why', '!=', 'mistake'))->sum('lost_l');
        $charges = OxygenCharge::where('business_id', $business_id)->whereBetween('upto_at', [$from, $end])->where(fn ($q) => $q->whereNull('transaction_id')->orWhereHas('transaction'))->get();
        $flows = $g['kinds']['bottle'] ?? 0;

        return ['from' => $from, 'to' => $to, 'patients' => count($g['patients']), 'hours' => $g['minutes'] / 60, 'litres' => $g['litres'], 'from_bottles' => $flows, 'from_machines' => $g['litres'] - $flows,
            'received' => $got->count(), 'cost' => (float) $got->sum('cost'), 'no_cost' => $got->whereNull('cost')->count(), 'received_l' => $got->sum(fn ($s) => $s->full_bar * $s->size_l),
            'emptied' => OxygenSource::forBusiness($business_id)->whereBetween('empty_at', [$from, $end])->count(), 'sent' => OxygenSource::forBusiness($business_id)->where('gone_why', 'back')->whereBetween('gone_at', [$from, $end])->count(),
            'missing' => OxygenSource::forBusiness($business_id)->whereIn('gone_why', ['lost', 'faulty'])->whereBetween('gone_at', [$from, $end])->with('ward')->get(),
            'lost' => max(0, $lost), 'lost_pct' => $flows + max(0, $lost) > 0 ? round(100 * max(0, $lost) / ($flows + max(0, $lost))) : 0,
            'billed' => (float) $charges->sum(fn ($c) => $c->units * $c->price),
            'wards' => collect($g['wards'])->map(fn ($w, $id) => ['name' => $names[$id] ?? __('oxygen.emergency'), 'patients' => count($w['patients']), 'hours' => $w['minutes'] / 60, 'litres' => $w['litres']])->sortByDesc('litres')->values()->all()];
    }
}
