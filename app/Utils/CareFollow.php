<?php

namespace App\Utils;

use App\CareCase;
use App\CarePerson;
use App\CareResult;
use App\CareVisit;
use App\Contact;
use App\HivTest;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: people followed for months: those living with HIV (hiv), those treated for tuberculosis (tb), and
 * the children of mothers living with HIV (baby). One file per person and course: visits, medicines, results, the people
 * around them, and how it ended.
 *
 * What it watches, and says by itself (due):
 *   hiv   somebody who did not come (28 days: no longer followed); viral load at 6 months, then each year, after 3 months
 *         when it is 1,000 or more, more often for a pregnant or breastfeeding woman; signs of tuberculosis
 *   tb    sputum at the end of month 2 (month 3 if still positive), month 5 and the last month; the HIV test; the children
 *         under 5 of the house; no medicine for 2 months = lost; "cured" only with the sputum to show it (PNLT guide)
 *   baby  the syrup from birth, PCR at 6 weeks, tested again at 9 months, the last test at 18 months
 */
class CareFollow
{
    const PROGRAMS = ['hiv', 'tb', 'baby'];

    /** The letters before the number. Nothing on a paper says which illness it is. */
    const PREFIX = ['hiv' => 'SC', 'tb' => 'TB', 'baby' => 'SE'];

    const REGIMENS = [
        'hiv' => ['TDF/3TC/DTG', 'ABC/3TC/DTG', 'AZT/3TC/DTG', 'TDF/3TC/EFV', 'ABC/3TC/LPV/r', 'AZT/3TC/LPV/r', 'TDF/3TC/ATV/r', 'TDF/3TC/DRV/r'],
        'tb' => ['2RHEZ/4RH', '2RHZ/4RH', '2RHEZ/10RH', '2RHEZS/1RHEZ/5RHE'],
        'baby' => [],
    ];

    const CAME = ['new', 'transfer', 'before'];

    /** How it can end. */
    const ENDS = ['hiv' => ['transferred', 'died', 'lost', 'stopped', 'wrong'], 'tb' => ['cured', 'completed', 'failed', 'died', 'lost', 'transferred', 'wrong'], 'baby' => ['clear', 'infected', 'died', 'lost', 'transferred', 'wrong']];

    const RESULTS = ['hiv' => ['vl', 'cd4'], 'tb' => ['sputum', 'xpert', 'hiv'], 'baby' => ['pcr', 'final']];

    const SPUTUM = ['neg', 'scanty', 'p1', 'p2', 'p3'];

    const XPERT = ['neg', 'sens', 'res', 'pos'];

    /** tuberculosis: lungs, seen in the sputum | lungs, not seen | elsewhere */
    const FORMS = ['tpp', 'tpn', 'tep'];

    const CATEGORIES = ['new', 'relapse', 'failure', 'return', 'other'];

    const RELATIONS = ['hiv' => ['partner', 'child', 'mother', 'house', 'other'], 'tb' => ['child', 'partner', 'house', 'other'], 'baby' => []];

    const CHECKED = ['hiv' => ['neg', 'pos', 'refused'], 'tb' => ['well', 'signs', 'preventive', 'finished'], 'baby' => []];

    /** Days without coming after which somebody is said to be lost. */
    const LOST = ['hiv' => 28, 'tb' => 60, 'baby' => 28];

    const HIGH = 1000;

    public static function find($business_id, $program, $id): CareCase
    {
        return CareCase::forBusiness($business_id)->where('program', $program)->with(['patient.patientDetails', 'mother.patientDetails', 'visits.by', 'results.by', 'people', 'by'])->findOrFail($id);
    }

    public static function ofPatient($business_id, $contact_id, $program)
    {
        return CareCase::forBusiness($business_id)->valid()->where('program', $program)->where('contact_id', $contact_id)->orderByDesc('id');
    }

    // ------------------------------------------------------------------ who should be in the register and is not

    /** [['contact', 'why', 'on', 'mother' => ..]]: a positive result, a diagnosis, a child born to a mother of the register. */
    public static function toEnter($business_id, string $program): array
    {
        $since = today()->subDays($program === 'tb' ? 120 : 365);
        $found = [];
        $add = function ($contact_id, string $why, Carbon $on, $mother = null) use (&$found) {
            if ($contact_id && (! isset($found[$contact_id]) || $on->gt($found[$contact_id]['on']))) {
                $found[$contact_id] = ['contact_id' => (int) $contact_id, 'why' => $why, 'on' => $on, 'mother' => $mother];
            }
        };
        if ($program === 'hiv') {
            foreach (HivTest::forBusiness($business_id)->valid()->whereNotNull('contact_id')->where('result', 'pos')->where('tested_on', '>=', $since->toDateString())->get() as $t) {
                $later = HivTest::forBusiness($business_id)->valid()->where('contact_id', $t->contact_id)->where('tested_on', '>', $t->tested_on->toDateString())->where('result', 'neg')->exists();
                if (! $later) {
                    $add($t->contact_id, 'test', $t->tested_on);
                }
            }
        }
        if ($program === 'tb') {
            foreach (HivTesting::labLines($business_id, 'sputum', $since) as $l) {
                if (self::sputum($l->text) && self::sputum($l->text) !== 'neg') {
                    $add($l->contact_id, 'sputum', $l->on);
                }
            }
            foreach (HivTesting::labLines($business_id, 'xpert', $since) as $l) {
                if (! in_array(self::xpert($l->text), [null, 'neg'], true)) {
                    $add($l->contact_id, 'xpert', $l->on);
                }
            }
        }
        if ($program === 'baby') {
            $mothers = CareCase::forBusiness($business_id)->valid()->where('program', 'hiv')->pluck('contact_id')->merge(HivTest::forBusiness($business_id)->valid()->whereNotNull('contact_id')->where('result', 'pos')->pluck('contact_id'))
                ->merge(DB::table('antenatal_records')->where('business_id', $business_id)->whereNull('deleted_at')->where('hiv_status', 'positive')->pluck('contact_id'))->unique();
            foreach (DB::table('delivery_records')->where('business_id', $business_id)->whereNull('deleted_at')->whereNotNull('baby_contact_id')->whereIn('mother_contact_id', $mothers)->where('delivery_date', '>=', today()->subMonths(18))->get() as $d) {
                $add($d->baby_contact_id, 'born', Carbon::parse($d->delivery_date)->startOfDay(), $d->mother_contact_id);
            }
        } else {
            foreach (DB::table('consultation_diagnoses')->where('business_id', $business_id)->where('report_group', $program)->where('certainty', 'confirmed')->where('diagnosed_at', '>=', $since)->get(['contact_id', 'diagnosed_at']) as $x) {
                $add($x->contact_id, 'diagnosis', Carbon::parse($x->diagnosed_at)->startOfDay());
            }
        }
        if (! $found) {
            return [];
        }
        $cases = CareCase::forBusiness($business_id)->valid()->where('program', $program)->whereIn('contact_id', array_keys($found))->get()->groupBy('contact_id');
        $passed = DB::table('care_passed')->where('business_id', $business_id)->where('program', $program)->whereIn('contact_id', array_keys($found))->get()->groupBy('contact_id');
        $people = Contact::where('business_id', $business_id)->with('patientDetails')->whereIn('id', array_keys($found))->get()->keyBy('id');
        $out = [];
        foreach ($found as $id => $x) {
            $had = $cases->get($id, collect());
            // tuberculosis can come back: an ended course does not stand for a new positive result
            $covers = $program === 'tb' ? $had->contains(fn ($c) => $c->status === 'open' || $c->ended_on === null || $x['on']->lte($c->ended_on->copy()->addDays(30))) : $had->isNotEmpty();
            $said = $passed->get($id, collect())->contains(fn ($p) => Carbon::parse($p->created_at)->endOfDay()->gte($x['on']));
            if ($covers || $said || ! $people->has($id) || R::dead($people[$id])) {
                continue;
            }
            $out[] = $x + ['contact' => $people[$id]];
        }
        usort($out, fn ($a, $b) => $b['on'] <=> $a['on']);

        return $out;
    }

    /** Not followed here (already followed in another hospital, refuses...): said once, with the reason. */
    public static function pass($business_id, string $program, array $in, $user_id): void
    {
        $why = R::text($in, 'pass_why', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['pass_why' => __('theatre.e_why_words')]);
        }
        if (! ($p = R::patient($business_id, $in['contact_id'] ?? null))) {
            throw new Stop(__('reg.e_patient'));
        }
        DB::table('care_passed')->insert(['business_id' => $business_id, 'program' => $program, 'contact_id' => $p->id, 'why' => $why, 'created_by' => $user_id, 'created_at' => now(), 'updated_at' => now()]);
    }

    // ------------------------------------------------------------------ entering the register

    public static function open($business_id, string $program, array $in, $user_id): CareCase
    {
        $err = $ask = [];
        $p = R::patient($business_id, $in['contact_id'] ?? null);
        if (! $p) {
            $err['contact_id'] = __('reg.e_patient');
        } elseif (R::dead($p)) {
            $err['contact_id'] = __('reg.e_dead');
        }
        $born = R::born($p);
        $came = R::one($in, 'came', self::CAME);
        if (! $came) {
            $err['came'] = __('theatre.e_answer');
        }
        $from = $came === 'transfer' ? R::text($in, 'from_facility', 150) : null;
        if ($came === 'transfer' && ! $from) {
            $err['from_facility'] = __('reg.e_from');
        }
        $entered = R::past($in, 'entered_on', $err, false, $born) ?: today();
        $treat = R::past($in, 'treatment_on', $err, false, $born);
        $regimen = R::text($in, 'regimen', 60);
        $next = R::coming($in, 'next_on', $err);
        $no = R::text($in, 'number', 40);
        $d = ['helper_name' => R::text($in, 'helper_name', 120), 'helper_phone' => R::text($in, 'helper_phone', 40), 'may_call' => R::one($in, 'may_call', ['yes', 'no'])];
        $mother = null;

        if ($program === 'hiv') {
            $d['confirmed_on'] = optional(R::past($in, 'confirmed_on', $err, false, $born))->toDateString();
            $d['stage'] = R::one($in, 'stage', [1, 2, 3, 4]);
            $d['state'] = $p && R::sex($p) === 'M' ? null : R::one($in, 'state', ['none', 'pregnant', 'breast']);
            if ($p && $came === 'new' && ! HivTest::forBusiness($business_id)->valid()->where('contact_id', $p->id)->where('result', 'pos')->exists()) {
                $ask[] = __('reg.q_no_positive', ['name' => $p->name]);
            }
        }
        if ($program === 'tb') {
            $d['form'] = R::one($in, 'form', self::FORMS);
            if (! $d['form']) {
                $err['form'] = __('theatre.e_answer');
            }
            $d['site'] = $d['form'] === 'tep' ? R::text($in, 'site', 80) : null;
            if ($d['form'] === 'tep' && ! $d['site']) {
                $err['site'] = __('reg.e_site');
            }
            $d['category'] = $came === 'new' || $came === 'before' ? R::one($in, 'category', self::CATEGORIES) : null;
            if ($came && $came !== 'transfer' && ! $d['category']) {
                $err['category'] = __('theatre.e_answer');
            }
            $d['hiv'] = R::one($in, 'hiv', ['neg', 'pos', 'no']);
            $d['art'] = $d['hiv'] === 'pos' ? R::one($in, 'art', ['yes', 'no']) : null;
            $d['ctx'] = $d['hiv'] === 'pos' ? R::one($in, 'ctx', ['yes', 'no']) : null;
            $d['near'] = R::text($in, 'near', 120);
            if ($p && in_array($d['category'], ['new', 'relapse'], true) && ($old = self::ofPatient($business_id, $p->id, 'tb')->first())) {
                $ask[] = __('reg.q_tb_before', ['no' => $old->number, 'how' => __('reg.end_'.$old->status)]);
            }
        }
        if ($program === 'baby') {
            $mother = R::patient($business_id, $in['mother_contact_id'] ?? null);
            if (! $mother) {
                $err['mother_contact_id'] = __('reg.e_mother');
            } elseif ($p && $mother->id === $p->id) {
                $err['mother_contact_id'] = __('reg.e_same');
            }
            if ($p && ! $born) {
                $err['contact_id'] = __('reg.e_no_birth');
            } elseif ($p && $born->lt(today()->subMonths(24))) {
                $ask[] = __('reg.q_old_child', ['age' => R::ageWords($born)]);
            }
            $d['syrup_on'] = optional(R::past($in, 'syrup_on', $err, false, $born))->toDateString();
            $d['feeding'] = R::one($in, 'feeding', ['breast', 'formula', 'mixed', 'stopped']);
            $d['mother_treated'] = R::one($in, 'mother_treated', ['yes', 'no', 'unknown']);
        }
        if ($treat && ! $regimen && $program !== 'baby') {
            $err['regimen'] = __('reg.e_regimen');
        }
        if ($no && CareCase::forBusiness($business_id)->where('program', $program)->where('number', $no)->exists()) {
            $err['number'] = __('reg.e_number');
        }
        if ($p && ($had = self::ofPatient($business_id, $p->id, $program)->where('status', 'open')->first())) {
            $err['contact_id'] = __('reg.e_already', ['no' => $had->number]);
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }
        $c = DB::transaction(fn () => CareCase::create(['business_id' => $business_id, 'program' => $program, 'number' => $no ?: R::number($business_id, 'care_cases', self::PREFIX[$program], ['program' => $program]), 'contact_id' => $p->id, 'mother_contact_id' => optional($mother)->id,
            'entered_on' => $entered, 'came' => $came, 'from_facility' => $from, 'treatment_on' => $treat, 'regimen' => $regimen, 'next_on' => $next, 'data' => array_filter($d, fn ($v) => $v !== null) ?: null, 'created_by' => $user_id, ]));
        self::sync($business_id, $program, $c);

        return $c;
    }

    protected static function live(CareCase $c, bool $open = true): void
    {
        if ($c->voided_at) {
            throw new Stop(__('reg.e_voided'));
        }
        if ($open && $c->status !== 'open') {
            throw new Stop(__('reg.e_ended', ['how' => __('reg.end_'.$c->status)]));
        }
    }

    protected static function put(CareCase $c, array $d): void
    {
        $c->data = array_filter(array_merge((array) $c->data, $d), fn ($v) => $v !== null) ?: null;
    }

    /** What was written at the beginning, put right. */
    public static function change(CareCase $c, array $in): void
    {
        self::live($c, false);
        $err = [];
        $born = R::born($c->patient);
        $treat = R::past($in, 'treatment_on', $err, false, $born);
        $next = $c->status === 'open' && trim((string) ($in['next_on'] ?? '')) !== optional($c->next_on)->toDateString() ? R::coming($in, 'next_on', $err) : $c->next_on;
        $no = R::text($in, 'number', 40);
        if (! $no) {
            $err['number'] = __('reg.e_no_number');
        } elseif (CareCase::forBusiness($c->business_id)->where('program', $c->program)->where('number', $no)->where('id', '!=', $c->id)->exists()) {
            $err['number'] = __('reg.e_number');
        }
        $d = ['helper_name' => R::text($in, 'helper_name', 120), 'helper_phone' => R::text($in, 'helper_phone', 40), 'may_call' => R::one($in, 'may_call', ['yes', 'no'])];
        if ($c->program === 'hiv') {
            $d += ['stage' => R::one($in, 'stage', [1, 2, 3, 4]), 'state' => R::sex($c->patient) === 'M' ? null : R::one($in, 'state', ['none', 'pregnant', 'breast']), 'confirmed_on' => optional(R::past($in, 'confirmed_on', $err, false, $born))->toDateString()];
        }
        if ($c->program === 'tb') {
            $form = R::one($in, 'form', self::FORMS) ?: $c->d('form');
            $hiv = R::one($in, 'hiv', ['neg', 'pos', 'no']);
            $d += ['form' => $form, 'site' => $form === 'tep' ? R::text($in, 'site', 80) : null, 'category' => R::one($in, 'category', self::CATEGORIES) ?: $c->d('category'), 'hiv' => $hiv, 'art' => $hiv === 'pos' ? R::one($in, 'art', ['yes', 'no']) : null, 'ctx' => $hiv === 'pos' ? R::one($in, 'ctx', ['yes', 'no']) : null, 'near' => R::text($in, 'near', 120)];
        }
        if ($c->program === 'baby') {
            $d += ['syrup_on' => optional(R::past($in, 'syrup_on', $err, false, $born))->toDateString(), 'feeding' => R::one($in, 'feeding', ['breast', 'formula', 'mixed', 'stopped']), 'mother_treated' => R::one($in, 'mother_treated', ['yes', 'no', 'unknown'])];
        }
        if ($err) {
            throw Stop::items($err);
        }
        self::put($c, $d);
        $c->fill(['number' => $no, 'treatment_on' => $treat, 'regimen' => R::text($in, 'regimen', 60), 'next_on' => $next])->save();
    }

    // ------------------------------------------------------------------ a visit, a call, a result

    public static function visit(CareCase $c, array $in, $user_id): CareVisit
    {
        self::live($c);
        $err = $ask = [];
        $on = R::past($in, 'seen_on', $err, true, $c->program === 'baby' ? R::born($c->patient) : null);
        $small = $c->program === 'baby' || (R::age($c->patient) ?? 99) < 6;
        $w = R::amount($in, 'weight', $small ? 1 : 10, $small ? 40 : 250, $err, 1);
        $days = R::amount($in, 'days', 1, 365, $err);
        $next = R::coming($in, 'next_on', $err, $on);
        if (! $next && empty($err['next_on'])) {
            $err['next_on'] = __('reg.e_next');
        }
        $regimen = R::text($in, 'regimen', 60);
        if ($days && $c->program !== 'baby' && ! $regimen && ! $c->regimen) {
            $err['regimen'] = __('reg.e_regimen');
        }
        $d = ['missed' => R::one($in, 'missed', ['none', 'few', 'many']), 'unwell' => R::text($in, 'unwell', 240)];
        $up = [];
        if ($c->program === 'hiv') {
            $d += ['stage' => R::one($in, 'stage', [1, 2, 3, 4]), 'tb_signs' => R::one($in, 'tb_signs', ['yes', 'no']), 'ctx' => R::one($in, 'ctx', ['yes', 'no']), 'tpt' => R::one($in, 'tpt', ['no', 'runs', 'done'])];
            if (! $d['tb_signs']) {
                $err['tb_signs'] = __('theatre.e_answer');
            }
            $up = ['stage' => $d['stage'] ?: $c->d('stage')] + (R::sex($c->patient) === 'M' ? [] : ['state' => R::one($in, 'state', ['none', 'pregnant', 'breast']) ?: $c->d('state')]);
        }
        if ($c->program === 'baby') {
            $d += ['syrup' => R::one($in, 'syrup', ['yes', 'no', 'done']), 'ctx' => R::one($in, 'ctx', ['yes', 'no'])];
            $up = ['feeding' => R::one($in, 'feeding', ['breast', 'formula', 'mixed', 'stopped']) ?: $c->d('feeding')];
            if ($d['syrup'] === 'yes' && ! $c->d('syrup_on')) {
                $up['syrup_on'] = optional($on)->toDateString();
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($days && $next->gt($on->copy()->addDays($days + 2))) {
            $ask[] = __('reg.q_runs_out', ['out' => $on->copy()->addDays($days)->format('d/m/Y'), 'next' => $next->format('d/m/Y')]);
        }
        $last = $c->visits->whereNotNull('weight')->first();
        if ($w && $last && $on->diffInDays($last->seen_on) < 200 && abs($w - $last->weight) > 0.2 * $last->weight && $c->program !== 'baby') {
            $ask[] = __('reg.q_weight', ['was' => (float) $last->weight, 'now' => $w]);
        }
        if ($c->visits->where('kind', 'visit')->contains(fn ($v) => $v->seen_on->isSameDay($on))) {
            $ask[] = __('reg.q_same_day');
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return DB::transaction(function () use ($c, $in, $user_id, $on, $w, $days, $next, $regimen, $d, $up) {
            $v = CareVisit::create(['business_id' => $c->business_id, 'case_id' => $c->id, 'kind' => 'visit', 'seen_on' => $on, 'weight' => $w, 'regimen' => $regimen ?: $c->regimen, 'days' => $days, 'next_on' => $next, 'data' => array_filter($d, fn ($x) => $x !== null) ?: null, 'note' => R::text($in, 'note', 480), 'created_by' => $user_id]);
            if ($c->visits->where('kind', 'visit')->every(fn ($x) => $x->seen_on->lte($on))) {   // an older visit copied from the paper changes nothing of today
                $c->next_on = $next;
                $c->regimen = $regimen ?: $c->regimen;
                self::put($c, $up);
            }
            if ($days && ! $c->treatment_on && $c->program !== 'baby') {   // the first medicines: the treatment begins
                $c->treatment_on = $on;
            }
            $c->save();

            return $v;
        });
    }

    /** They did not come: somebody called or went to the house. */
    public static function call(CareCase $c, array $in, $user_id): CareVisit
    {
        self::live($c);
        $err = [];
        $how = R::one($in, 'how', ['phone', 'message', 'home', 'family']);
        if (! $how) {
            $err['how'] = __('theatre.e_answer');
        }
        $said = R::one($in, 'said', ['comes', 'no_answer', 'refuses', 'moved', 'died']);
        if (! $said) {
            $err['said'] = __('theatre.e_answer');
        }
        $next = $said === 'comes' ? R::coming($in, 'call_next', $err, today()->subDay()) : null;
        if ($said === 'comes' && ! $next && empty($err['call_next'])) {
            $err['call_next'] = __('reg.e_next');
        }
        if ($err) {
            throw Stop::items($err);
        }

        return DB::transaction(function () use ($c, $in, $user_id, $how, $said, $next) {
            $v = CareVisit::create(['business_id' => $c->business_id, 'case_id' => $c->id, 'kind' => 'call', 'seen_on' => today(), 'next_on' => $next, 'data' => ['how' => $how, 'said' => $said], 'note' => R::text($in, 'note', 480), 'created_by' => $user_id]);
            if ($next) {
                $c->update(['next_on' => $next]);
            }

            return $v;
        });
    }

    public static function removeVisit(CareCase $c, $id): void
    {
        self::live($c, false);
        $v = $c->visits->firstWhere('id', (int) $id);
        if (! $v || $v->created_at->lt(now()->subDays(2))) {
            throw new Stop(__('reg.e_old'));
        }
        DB::transaction(function () use ($c, $v) {
            $v->delete();
            $last = CareVisit::where('case_id', $c->id)->whereNotNull('next_on')->orderByDesc('seen_on')->orderByDesc('id')->first();
            if ($c->status === 'open') {
                $c->update(['next_on' => optional($last)->next_on]);
            }
        });
    }

    public static function result(CareCase $c, array $in, $user_id): CareResult
    {
        self::live($c);
        $err = $ask = [];
        $kind = R::one($in, 'kind', self::RESULTS[$c->program]);
        if (! $kind) {
            $err['kind'] = __('theatre.e_answer');
        }
        $on = R::past($in, 'done_on', $err, true, R::born($c->patient));
        $res = $val = null;
        if ($kind === 'vl') {
            $res = ! empty($in['undetected']) ? 'und' : null;
            $val = $res ? 0 : R::amount($in, 'value', 0, 99999999, $err);
            if ($val === null && empty($err['value'])) {
                $err['value'] = __('reg.e_value');
            }
        } elseif ($kind === 'cd4') {
            $val = R::amount($in, 'value', 0, 5000, $err);
            if ($val === null && empty($err['value'])) {
                $err['value'] = __('reg.e_value');
            }
        } elseif ($kind) {
            $res = R::one($in, 'result', $kind === 'sputum' ? self::SPUTUM : ($kind === 'xpert' ? self::XPERT : ['neg', 'pos']));
            if (! $res) {
                $err['result'] = __('reg.e_result');
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($c->results->contains(fn ($r) => $r->kind === $kind && $r->done_on->isSameDay($on))) {
            $ask[] = __('reg.q_same_result');
        }
        if ($kind === 'final' && R::born($c->patient) && R::born($c->patient)->diffInMonths($on) < 17) {
            $ask[] = __('reg.q_final_early');
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return DB::transaction(function () use ($c, $in, $user_id, $kind, $on, $res, $val) {
            $r = CareResult::create(['business_id' => $c->business_id, 'case_id' => $c->id, 'kind' => $kind, 'done_on' => $on, 'result' => $res, 'value' => $val, 'note' => R::text($in, 'note', 190), 'created_by' => $user_id]);
            if ($kind === 'hiv') {
                self::put($c, ['hiv' => $res]);
                $c->save();
            }

            return $r;
        });
    }

    public static function removeResult(CareCase $c, $id): void
    {
        self::live($c, false);
        $r = $c->results->firstWhere('id', (int) $id);
        if (! $r || $r->lab_line_id || $r->created_at->lt(now()->subDays(2))) {
            throw new Stop(__($r && $r->lab_line_id ? 'reg.e_from_lab' : 'reg.e_old'));
        }
        $r->delete();
    }

    // ------------------------------------------------------------------ the people around

    public static function person(CareCase $c, array $in, $user_id): CarePerson
    {
        self::live($c, false);
        $err = [];
        $name = R::text($in, 'name', 150);
        if (! $name) {
            $err['name'] = __('reg.e_name');
        }
        $rel = R::one($in, 'relation', self::RELATIONS[$c->program]);
        if (! $rel) {
            $err['relation'] = __('theatre.e_answer');
        }
        $age = R::amount($in, 'age', 0, 110, $err);
        $x = self::readCheck($c, $in, $err);
        if ($err) {
            throw Stop::items($err);
        }

        return CarePerson::create($x + ['business_id' => $c->business_id, 'case_id' => $c->id, 'name' => $name, 'relation' => $rel, 'sex' => R::one($in, 'sex', ['M', 'F']), 'age' => $age, 'phone' => R::text($in, 'phone', 40), 'created_by' => $user_id]);
    }

    protected static function readCheck(CareCase $c, array $in, array &$err): array
    {
        $res = R::one($in, 'check', self::CHECKED[$c->program]);

        return ['result' => $res, 'checked_on' => $res ? (R::past($in, 'checked_on', $err) ?: today()) : null, 'note' => R::text($in, 'note', 190)];
    }

    public static function checkPerson(CareCase $c, $id, array $in): void
    {
        self::live($c, false);
        $p = $c->people->firstWhere('id', (int) $id) ?: abort(404);
        $err = [];
        $x = self::readCheck($c, $in, $err);
        if (! $x['result']) {
            $err['check'] = __('theatre.e_answer');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $p->update($x);
    }

    /** Somebody of the house still to test (HIV) or to check (tuberculosis). */
    public static function personWaits(CareCase $c, CarePerson $p): bool
    {
        return ! $p->result || ($c->program === 'tb' && $p->result === 'well' && $p->age !== null && $p->age < 5);
    }

    // ------------------------------------------------------------------ the end

    public static function end(CareCase $c, array $in, $user_id): void
    {
        self::live($c);
        $err = $ask = [];
        $how = R::one($in, 'status', self::ENDS[$c->program]);
        if (! $how) {
            $err['status'] = __('theatre.e_answer');
        }
        $on = R::past($in, 'ended_on', $err, true, $c->entered_on->min($c->treatment_on ?: $c->entered_on));
        $to = $how === 'transferred' ? R::text($in, 'to_facility', 150) : null;
        if ($how === 'transferred' && ! $to) {
            $err['to_facility'] = __('reg.e_to');
        }
        $note = R::text($in, 'end_note', 240);
        if (in_array($how, ['stopped', 'wrong'], true) && mb_strlen((string) $note) < 4) {
            $err['end_note'] = __('theatre.e_why_words');
        }
        if (! $err && $c->program === 'tb') {
            $neg = $c->results->where('kind', 'sputum')->where('result', 'neg');
            $months = $c->treatment_on ? (int) $c->treatment_on->diffInMonths($on) : 0;
            if ($how === 'cured') {
                $last = $c->results->where('kind', 'sputum')->first();
                if ($c->d('form') !== 'tpp') {
                    $err['status'] = __('reg.e_cured_form');
                } elseif (! $last || $last->result !== 'neg' || $last->done_on->lt($on->copy()->subDays(45)) || $neg->count() < 2) {
                    $err['status'] = __('reg.e_cured');
                }
            }
            if (in_array($how, ['cured', 'completed'], true) && $months < 5) {
                $ask[] = __('reg.q_short', ['months' => $months]);
            }
            if ($how === 'failed' && $c->results->where('kind', 'sputum')->filter(fn ($r) => $r->result !== 'neg' && self::month($c, $r->done_on) >= 5)->count() < 2) {
                $ask[] = __('reg.q_failed');
            }
        }
        if (! $err && $c->program === 'baby') {
            $final = $c->results->whereIn('kind', ['final', 'pcr'])->first();
            if ($how === 'clear' && (! $final || $final->kind !== 'final' || $final->result !== 'neg')) {
                $err['status'] = __('reg.e_clear');
            }
            if ($how === 'infected' && ! $c->results->whereIn('kind', ['final', 'pcr'])->contains('result', 'pos')) {
                $err['status'] = __('reg.e_infected');
            }
        }
        if (! $err && $how === 'lost') {
            $away = $c->next_on ? (int) $c->next_on->diffInDays(today(), false) : 0;
            if ($away < self::LOST[$c->program]) {
                $ask[] = __('reg.q_lost', ['days' => max(0, $away), 'min' => self::LOST[$c->program]]);
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }
        $c->update(['status' => $how, 'ended_on' => $on, 'to_facility' => $to, 'end_note' => $note, 'next_on' => null]);
    }

    /** They came back, or it was closed by mistake. */
    public static function reopen(CareCase $c, array $in): void
    {
        self::live($c, false);
        if ($c->status === 'open') {
            throw new Stop(__('reg.e_is_open'));
        }
        if ($had = self::ofPatient($c->business_id, $c->contact_id, $c->program)->where('status', 'open')->first()) {
            throw new Stop(__('reg.e_already', ['no' => $had->number]));
        }
        $err = [];
        $next = R::coming($in, 'next_on', $err, today()->subDay());
        if (! $next && ! $err) {
            $err['next_on'] = __('reg.e_next');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($c->program === 'tb' && $c->status === 'lost' && empty($in['sure'])) {
            throw Stop::ask([__('reg.q_tb_back')]);
        }
        $c->update(['status' => 'open', 'ended_on' => null, 'end_note' => null, 'to_facility' => null, 'next_on' => $next]);
    }

    /** Written for the wrong person: it stays, and counts nowhere. */
    public static function void(CareCase $c, array $in, $user_id): void
    {
        self::live($c, false);
        $why = R::text($in, 'void_reason', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['void_reason' => __('theatre.e_why_words')]);
        }
        $c->update(['voided_at' => now(), 'voided_by' => $user_id, 'void_reason' => $why, 'next_on' => null]);
    }

    // ------------------------------------------------------------------ the laboratory's results come by themselves

    /** "Scanty", "1+", "++", "Négatif", "3 BAAR/100 champs" */
    public static function sputum(string $t): ?string
    {
        $t = mb_strtolower(trim($t));
        if (preg_match('/\bneg|\bnég|absen|not seen|no afb|aucun|^(-|0)$/u', $t)) {
            return 'neg';
        }
        if (preg_match('/scanty|rare|[1-9]\s*(baar|afb)?\s*\/\s*100/u', $t)) {
            return 'scanty';
        }
        if (preg_match('/([123])\s*\+|\+\s*([123])/u', $t, $m)) {
            return 'p'.($m[1] ?: $m[2]);
        }
        if (preg_match('/\+{1,3}/u', $t, $m)) {
            return 'p'.strlen($m[0]);
        }

        return preg_match('/\bpos|seen|pr[ée]sen/u', $t) ? 'p1' : null;
    }

    /** "MTB detected – RIF resistance not detected" → sens */
    public static function xpert(string $t): ?string
    {
        $x = preg_split('/rif/iu', $t, 2);
        $a = HivTesting::sign($x[0]);
        if ($a !== 'pos') {
            return $a;
        }
        $b = mb_strtolower($x[1] ?? '');
        if ($b === '') {
            return 'pos';
        }

        return preg_match('/not|non|neg|nég|abs|sens/u', $b) ? 'sens' : (preg_match('/ind[ée]/u', $b) ? 'pos' : (preg_match('/detect|d[ée]tect|resist|r[ée]sist|pos|\+/u', $b) ? 'res' : 'pos'));
    }

    /** The results of the laboratory for those who are followed. */
    public static function sync($business_id, string $program, ?CareCase $only = null): void
    {
        $cases = $only ? collect([$only]) : CareCase::forBusiness($business_id)->valid()->where('program', $program)->where('status', 'open')->get();
        if ($cases->isEmpty()) {
            return;
        }
        $of = $cases->keyBy('contact_id');
        foreach (['hiv' => ['vl', 'cd4'], 'tb' => ['sputum', 'xpert'], 'baby' => ['pcr']][$program] as $kind) {
            $lines = HivTesting::labLines($business_id, $kind, $only ? now()->subDays(400) : now()->subDays(120), $of->keys()->all());
            $had = $lines->isEmpty() ? [] : CareResult::whereIn('lab_line_id', $lines->pluck('id'))->pluck('id', 'lab_line_id')->all();
            foreach ($lines as $l) {
                $c = $of[$l->contact_id];
                if (isset($had[$l->id]) || ($program === 'tb' && $l->on->lt(($c->treatment_on ?: $c->entered_on)->copy()->subDays(60)))) {
                    continue;
                }
                $res = $val = null;
                if (in_array($kind, ['vl', 'cd4'], true)) {
                    $n = preg_replace('/(?<=\d)[ ,.](?=\d{3})/', '', $l->text);
                    if ($kind === 'vl' && (preg_match('/ind[ée]tect|undetect|not detect|non d[ée]tect|^\s*</iu', $l->text))) {
                        [$res, $val] = ['und', 0];
                    } elseif (preg_match('/\d+/', $n, $m)) {
                        $val = (int) min(4000000000, (int) $m[0]);
                    } else {
                        continue;
                    }
                } else {
                    $res = $kind === 'sputum' ? self::sputum($l->text) : ($kind === 'xpert' ? self::xpert($l->text) : HivTesting::sign($l->text));
                    if (! $res) {
                        continue;
                    }
                }
                try {
                    CareResult::create(['business_id' => $business_id, 'case_id' => $c->id, 'kind' => $kind, 'done_on' => $l->on, 'result' => $res, 'value' => $val, 'lab_line_id' => $l->id, 'created_by' => $l->by]);
                } catch (\Illuminate\Database\QueryException $e) {
                    // opened twice at the same moment
                }
            }
        }
        if ($program === 'tb') {   // the HIV test of somebody treated for tuberculosis, from the register of tests: yes or no, and only for this file
            foreach ($cases as $c) {
                if (in_array($c->d('hiv'), [null, 'no'], true)) {
                    $t = HivTest::forBusiness($business_id)->valid()->where('contact_id', $c->contact_id)->whereIn('result', ['neg', 'pos'])->where('tested_on', '>=', $c->entered_on->copy()->subDays(180)->toDateString())->orderByDesc('tested_on')->first();
                    if ($t) {
                        self::put($c, ['hiv' => $t->result]);
                        $c->save();
                    }
                }
            }
        }
    }

    // ------------------------------------------------------------------ what is due

    /** Whole months of treatment on a day. */
    public static function month(CareCase $c, $on = null): int
    {
        return $c->treatment_on ? max(0, (int) round($c->treatment_on->diffInDays($on ? Carbon::parse($on) : today(), false) / 30.44)) : 0;
    }

    /** When the next viral load is to be taken; null: no treatment yet. */
    public static function viralLoadOn(CareCase $c): ?Carbon
    {
        if (! $c->treatment_on) {
            return null;
        }
        $mother = in_array($c->d('state'), ['pregnant', 'breast'], true);
        $last = $c->results->where('kind', 'vl')->first();
        if (! $last) {
            return $c->treatment_on->copy()->addMonths($mother ? 3 : 6);
        }

        return $last->done_on->copy()->addMonths($last->value >= self::HIGH ? 3 : ($mother ? 6 : 12));
    }

    /** The length of the treatment in months: the first numbers of the regimen added up ("2RHEZ/4RH" = 6). */
    public static function length(?string $regimen): int
    {
        return $regimen && preg_match_all('/(?:^|\/)(\d+)/', $regimen, $m) ? min(24, array_sum($m[1])) : 6;
    }

    /** The sputum controls: [month => ['on' => day, 'done' => result|null]] */
    public static function controls(CareCase $c): array
    {
        if (! $c->treatment_on || $c->d('form') !== 'tpp') {
            return [];
        }
        $end = self::length($c->regimen);
        $months = array_values(array_unique([2, 5, $end]));
        $at = function ($m) use ($c) {
            return $c->results->where('kind', 'sputum')->reverse()->first(fn ($r) => abs($c->treatment_on->copy()->addMonths($m)->diffInDays($r->done_on, false)) <= ($m <= 3 ? 14 : 21));
        };
        if (($r = $at(2)) && $r->result !== 'neg') {
            $months[] = 3;
            sort($months);
        }
        $out = [];
        foreach ($months as $m) {
            $out[$m] = ['on' => $c->treatment_on->copy()->addMonths($m), 'done' => $at($m)];
        }

        return $out;
    }

    /** What is to be done for this person: [['k', 't' => words, 'on' => day|null, 'hot' => bool]], the most pressing first. */
    public static function due(CareCase $c): array
    {
        $out = [];
        $add = function ($k, $t, $hot = false, $on = null) use (&$out) {
            $out[] = ['k' => $k, 't' => $t, 'hot' => $hot, 'on' => $on];
        };
        if ($c->voided_at || $c->status !== 'open') {
            if (! $c->voided_at && $c->status === 'infected' && ! self::ofPatient($c->business_id, $c->contact_id, 'hiv')->exists()) {
                $add('link', __('reg.du_link'), true);
            }

            return $out;
        }
        if (R::dead($c->patient)) {
            $add('dead', __('reg.du_dead'), true);

            return $out;
        }
        $soon = today()->addDays(14);
        $away = $c->next_on ? (int) $c->next_on->diffInDays(today(), false) : 0;
        if ($away > 0) {
            $add('late', trans_choice($away >= self::LOST[$c->program] ? 'reg.du_lost' : 'reg.du_late', $away, ['n' => $away, 'date' => $c->next_on->format('d/m/Y')]), true, $c->next_on);
        } elseif (! $c->next_on) {
            $add('no_next', __('reg.du_no_next'));
        }
        $last = $c->visits->where('kind', 'visit')->first();

        if ($c->program === 'hiv') {
            if (! $c->treatment_on) {
                $add('start', __('reg.du_start'), $c->entered_on->lt(today()->subDays(7)));
            } elseif (($vl = self::viralLoadOn($c)) && $vl->lte($soon)) {
                $high = optional($c->results->where('kind', 'vl')->first())->value >= self::HIGH;
                $add('vl', __($high ? 'reg.du_vl_high' : 'reg.du_vl', ['date' => $vl->format('d/m/Y')]), $vl->lt(today()->subDays(30)) || $high, $vl);
            }
            if ($last && $last->d('tb_signs') === 'yes' && ! self::ofPatient($c->business_id, $c->contact_id, 'tb')->where('entered_on', '>=', $last->seen_on->toDateString())->exists()
                && ! HivTesting::labLines($c->business_id, 'xpert', $last->seen_on->copy(), [$c->contact_id])->count() && ! HivTesting::labLines($c->business_id, 'sputum', $last->seen_on->copy(), [$c->contact_id])->count()) {
                $add('tb', __('reg.du_tb'), true);
            }
            if ($last && $last->d('missed') === 'many') {
                $add('missed', __('reg.du_missed'));
            }
        }
        if ($c->program === 'tb') {
            if ($c->results->where('kind', 'xpert')->contains('result', 'res')) {
                $add('res', __('reg.du_res'), true);
            }
            if (! $c->treatment_on) {
                $add('start', __('reg.du_start'), $c->entered_on->lt(today()->subDays(3)));
            }
            $bad = $c->results->where('kind', 'sputum')->filter(fn ($r) => $r->result !== 'neg' && self::month($c, $r->done_on) >= 5);
            if ($bad->count() >= 2) {
                $add('failed', __('reg.du_failed'), true);
            }
            foreach (self::controls($c) as $m => $x) {
                if (! $x['done'] && $x['on']->lte(today()->addDays(7)) && ! ($x['on']->lt(today()->subDays(45)) && self::month($c) > $m + 1)) {
                    $add('sputum', __('reg.du_sputum', ['n' => $m, 'date' => $x['on']->format('d/m/Y')]), $x['on']->lt(today()), $x['on']);
                }
            }
            if ($c->treatment_on && ($end = $c->treatment_on->copy()->addMonths(self::length($c->regimen)))->lte(today())) {
                $add('over', __('reg.du_over', ['date' => $end->format('d/m/Y')]), true, $end);
            }
            if (in_array($c->d('hiv'), [null, 'no'], true)) {
                $add('hiv', __('reg.du_hiv_test'));
            } elseif ($c->d('hiv') === 'pos' && $c->d('art') !== 'yes') {
                $add('art', __('reg.du_art'), true);
            }
        }
        if ($c->program === 'baby' && ($born = R::born($c->patient))) {
            $weeks = (int) floor($born->diffInDays(today()) / 7);
            if (! $c->d('syrup_on') && $weeks < 6) {
                $add('syrup', __('reg.du_syrup'), true);
            }
            $pos = $c->results->firstWhere('result', 'pos');
            if ($pos) {
                $add('pos', __('reg.du_baby_pos'), true);
            } else {
                foreach (['six' => [$born->copy()->addWeeks(6), 4, 7], 'nine' => [$born->copy()->addMonths(9), 7, 13]] as $k => [$on, $a, $b]) {
                    $done = $c->results->contains(fn ($r) => $r->done_on->between($k === 'six' ? $born->copy()->addWeeks(4) : $born->copy()->addMonths($a), $born->copy()->addMonths($b)));
                    if (! $done && $on->lte($soon) && $born->copy()->addMonths($b)->gt(today())) {
                        $add('pcr', __('reg.du_'.$k, ['date' => $on->format('d/m/Y')]), $on->lt(today()), $on);
                    }
                }
                $end = $born->copy()->addMonths(18);
                $final = $c->results->where('kind', 'final')->first();
                if (! $final && $end->lte($soon)) {
                    $add('final', __('reg.du_final', ['date' => $end->format('d/m/Y')]), $end->lt(today()), $end);
                } elseif ($final && $final->result === 'neg') {
                    $add('over', __('reg.du_clear'));
                }
            }
            if ($weeks >= 6 && $last && $last->d('ctx') !== 'yes' && $born->gt(today()->subMonths(18))) {
                $add('ctx', __('reg.du_ctx'));
            }
        }
        $wait = $c->people->filter(fn ($p) => self::personWaits($c, $p))->count();
        if ($wait) {
            $add('people', trans_choice('reg.du_people_'.$c->program, $wait, ['n' => $wait]));
        } elseif ($c->program !== 'baby' && $c->people->isEmpty()) {
            $add('no_people', __('reg.du_no_people_'.$c->program));
        }
        usort($out, fn ($a, $b) => $b['hot'] <=> $a['hot']);

        return $out;
    }

    // ------------------------------------------------------------------ the day

    /** Those whose day has passed without a visit. */
    public static function late($business_id, string $program)
    {
        return CareCase::forBusiness($business_id)->valid()->where('program', $program)->where('status', 'open')->where('next_on', '<', today()->toDateString())
            ->whereDoesntHave('patient.patientDetails', fn ($q) => $q->whereNotNull('deceased_at'));
    }

    public static function board($business_id, string $program): array
    {
        self::sync($business_id, $program);
        $open = CareCase::forBusiness($business_id)->valid()->where('program', $program)->where('status', 'open')->with(['patient.patientDetails', 'visits', 'results', 'people'])->orderBy('next_on')->get();
        $late = $open->filter(fn ($c) => $c->next_on && $c->next_on->lt(today()) && ! R::dead($c->patient))->values();
        $do = [];
        foreach ($open as $c) {
            $x = array_values(array_filter(self::due($c), fn ($d) => ! in_array($d['k'], ['late', 'people', 'no_people', 'hiv', 'missed', 'ctx', 'no_next'], true)));
            if ($x) {
                $do[] = ['c' => $c, 'due' => $x];
            }
        }
        usort($do, fn ($a, $b) => $b['due'][0]['hot'] <=> $a['due'][0]['hot']);

        return ['open' => $open->count(), 'today' => $open->filter(fn ($c) => $c->next_on && $c->next_on->isToday())->values(), 'soon' => $open->filter(fn ($c) => $c->next_on && $c->next_on->gt(today()) && $c->next_on->lte(today()->addDays(7)))->values(), 'late' => $late, 'do' => $do, 'enter' => self::toEnter($business_id, $program)];
    }

    public static function page($business_id, string $program, array $f)
    {
        $st = $f['status'] ?? 'open';

        return CareCase::forBusiness($business_id)->where('program', $program)->with(['patient.patientDetails', 'mother', 'results'])
            ->when($st === 'void', fn ($q) => $q->whereNotNull('voided_at'), fn ($q) => $q->valid())->when(! in_array($st, ['all', 'void'], true), fn ($q) => $q->where('status', $st))
            ->when(trim((string) ($f['q'] ?? '')), fn ($q, $x) => $q->where(fn ($w) => $w->where('number', 'like', "%$x%")->orWhereHas('patient', fn ($c) => $c->where('name', 'like', "%$x%")->orWhere('mobile', 'like', "%$x%"))))
            ->when($f['from'] ?? null, fn ($q, $x) => $q->where('entered_on', '>=', $x))->when($f['to'] ?? null, fn ($q, $x) => $q->where('entered_on', '<=', $x))
            ->orderByDesc('entered_on')->orderByDesc('id');
    }

    // ------------------------------------------------------------------ the numbers, without names

    public static function figures($business_id, string $program, Carbon $from, Carbon $to): array
    {
        $all = CareCase::forBusiness($business_id)->valid()->where('program', $program)->where('status', '!=', 'wrong')->with(['patient.patientDetails', 'results'])->get();
        $in = fn ($d) => $d && $d->between($from->copy()->startOfDay(), $to->copy()->endOfDay());
        $new = $all->filter(fn ($c) => $in($c->entered_on));
        $there = $all->filter(fn ($c) => $c->entered_on->lte($to) && (! $c->ended_on || $c->ended_on->gt($to)));
        $out = ['new' => $new->count(), 'there' => $there->count(), 'came' => $new->countBy('came'), 'ended' => $all->filter(fn ($c) => $in($c->ended_on))->countBy('status')];
        if ($program === 'hiv') {
            $treated = $there->whereNotNull('treatment_on');
            $vl = $treated->map(fn ($c) => $c->results->where('kind', 'vl')->first(fn ($r) => $r->done_on->lte($to) && $r->done_on->gt($to->copy()->subMonths(12))))->filter();
            $age = fn ($c) => ($a = R::age($c->patient, $to)) === null ? 'no_age' : ($a < 15 ? 'a0' : ($a < 25 ? 'a15' : ($a < 50 ? 'a25' : 'a50')));

            return $out + ['treated' => $treated->count(), 'started' => $all->filter(fn ($c) => $in($c->treatment_on) && $c->came !== 'before')->count(), 'lost' => $there->filter(fn ($c) => $c->status === 'open' && $c->next_on && $c->next_on->lt(today()->subDays(self::LOST['hiv'])))->count(),
                'vl' => $vl->count(), 'low' => $vl->filter(fn ($r) => $r->value < self::HIGH)->count(), 'pregnant' => $there->filter(fn ($c) => $c->d('state') === 'pregnant')->count(),
                'ages' => collect(['a0', 'a15', 'a25', 'a50', 'no_age'])->mapWithKeys(fn ($a) => [$a => $treated->filter(fn ($c) => $age($c) === $a)->countBy(fn ($c) => R::sex($c->patient) ?: 'U')])->filter(fn ($x) => $x->sum()), ];
        }
        if ($program === 'baby') {
            $early = $new->filter(fn ($c) => ($b = R::born($c->patient)) && $c->results->contains(fn ($r) => $r->done_on->lte($b->copy()->addMonths(2))))->count();

            return $out + ['syrup' => $new->filter(fn ($c) => $c->d('syrup_on'))->count(), 'early' => $early, 'pos' => $all->flatMap->results->filter(fn ($r) => $in($r->done_on) && $r->result === 'pos')->count()];
        }
        // tuberculosis: as the quarterly reports of the national programme; those who came from another centre are counted there
        $mine = $new->where('came', '!=', 'transfer');
        $fresh = $mine->filter(fn ($c) => $c->d('form') === 'tpp' && $c->d('category') === 'new');
        $band = fn ($c) => ($a = R::age($c->patient, $c->entered_on)) === null ? 'no_age' : ($a < 5 ? '0–4' : ($a < 15 ? '5–14' : ($a >= 65 ? '65+' : (intdiv($a - 5, 10) * 10 + 5).'–'.(intdiv($a - 5, 10) * 10 + 14))));
        $cohort = $mine->filter(fn ($c) => $c->d('form') === 'tpp');

        return $out + ['table' => ['tpp_new' => $fresh->count(), 'tpp_relapse' => $mine->filter(fn ($c) => $c->d('form') === 'tpp' && $c->d('category') === 'relapse')->count(), 'tpp_failure' => $mine->filter(fn ($c) => $c->d('form') === 'tpp' && $c->d('category') === 'failure')->count(),
            'tpp_return' => $mine->filter(fn ($c) => $c->d('form') === 'tpp' && $c->d('category') === 'return')->count(), 'tpn_new' => $mine->filter(fn ($c) => $c->d('form') === 'tpn' && $c->d('category') === 'new')->count(), 'tep_new' => $mine->filter(fn ($c) => $c->d('form') === 'tep' && $c->d('category') === 'new')->count(),
            'others' => $mine->filter(fn ($c) => $c->d('category') === 'other' || ($c->d('form') !== 'tpp' && $c->d('category') !== 'new'))->count(), ],
            'bands' => collect(['0–4', '5–14', '15–24', '25–34', '35–44', '45–54', '55–64', '65+', 'no_age'])->mapWithKeys(fn ($b) => [$b => $fresh->filter(fn ($c) => $band($c) === $b)->countBy(fn ($c) => R::sex($c->patient) ?: 'U')]),
            'hiv_known' => $mine->filter(fn ($c) => in_array($c->d('hiv'), ['neg', 'pos'], true))->count(), 'hiv_pos' => $mine->filter(fn ($c) => $c->d('hiv') === 'pos')->count(), 'hiv_art' => $mine->filter(fn ($c) => $c->d('hiv') === 'pos' && $c->d('art') === 'yes')->count(), 'hiv_ctx' => $mine->filter(fn ($c) => $c->d('hiv') === 'pos' && $c->d('ctx') === 'yes')->count(), 'mine' => $mine->count(),
            'cohort' => ['new' => self::outcomes($cohort->filter(fn ($c) => $c->d('category') === 'new')), 'again' => self::outcomes($cohort->filter(fn ($c) => $c->d('category') !== 'new'))], ];
    }

    protected static function outcomes($l): array
    {
        $x = $l->countBy('status');

        return ['all' => $l->count()] + collect(['cured', 'completed', 'failed', 'died', 'lost', 'transferred', 'open'])->mapWithKeys(fn ($s) => [$s => $x->get($s, 0)])->all();
    }
}
