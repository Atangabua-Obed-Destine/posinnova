<?php

namespace App\EdutrustPay\Indicators;

use App\Utils\ClinicIcd10;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Counts an indicator for one business and one month (or quarter) from what the hospital records
 * day to day: consultations, diagnoses, lab results, dispensing, stock, maternity, admissions,
 * theatre, deaths, staff and the accounts.
 *
 * A rule gives either people-events (so the figure can be split by sex, age group and pregnancy,
 * age taken on the day of the event), or a plain figure. When a rule cannot be counted here
 * (unknown kind, tags not matched yet, not recorded in PosInnova) the indicator is filled by hand,
 * and the reason is shown to the person filling it.
 *
 * Rules: contract 1.6 (rule_version 1, free-form) and 1.7 (rule_version 2, the registry in the
 * contract package: kinds and params checked on both sides). Tags (lab tests, disciplines,
 * products, accounts) are codes chosen by the console; the hospital matches its own lab tests,
 * products, accounts and roles to them on the Matching page.
 */
class Engine
{
    private string $from;

    private string $to;

    private string $d1;

    private string $d2;

    private array $people = [];

    private array $pregnancies = [];

    private array $cache = [];

    /** Per product tag: matched products, their movements, today's stock (the 8 measures of one medicine share them). */
    private array $stockCache = [];

    private array $matchCache = [];

    /** @param int $months 1 for a month, 3 for the quarter that ends with $period */
    public function __construct(private int $b, private string $period, private int $months = 1)
    {
        $end = Carbon::createFromFormat('!Y-m', $period);
        $start = $end->copy()->subMonths(max(1, $months) - 1);
        $this->d1 = $start->toDateString();
        $this->d2 = $end->copy()->endOfMonth()->toDateString();
        $this->from = $this->d1.' 00:00:00';
        $this->to = $this->d2.' 23:59:59';
    }

    /**
     * Any run of days (the statistics pages the diocesan console links to: App\Http\Controllers\OversightController),
     * with the very same rules: flows counted between the two dates, opening stock at the start of the first day,
     * closing stock and what expires within 3 months at the close of the last, staff and beds on the last day,
     * the average monthly use over the 3 calendar months ending with the last day's month, rates over the run itself.
     */
    public static function between(int $b, string $d1, string $d2): self
    {
        $e = new self($b, substr($d2, 0, 7));
        $e->d1 = $d1;
        $e->d2 = $d2;
        $e->from = $d1.' 00:00:00';
        $e->to = $d2.' 23:59:59';

        return $e;
    }

    /**
     * @return array{mode: string, value: int|string|null, by: ?array, hint: ?string}
     *   mode auto: counted here (value, by); mode manual: to fill by hand (hint says why).
     */
    public function evaluate(array $indicator): array
    {
        $rule = $indicator['rule'] ?? [];
        $kind = (string) ($rule['kind'] ?? 'none');
        if (! in_array((int) ($rule['rule_version'] ?? 1), [1, 2], true)) {
            return self::manual('rule_newer');
        }
        if ($kind === 'none' || ($indicator['value_type'] ?? 'integer') === 'option') {
            return self::manual('by_hand');
        }
        if ($kind === 'sum') {
            return $this->sum($indicator, (array) ($rule['of'] ?? []));
        }
        $method = 'rule_'.$kind;
        if (! method_exists($this, $method)) {
            return self::manual('rule_unknown');
        }
        $key = md5(json_encode($rule));
        $res = $this->cache[$key] ??= $this->$method($rule);
        if (isset($res['manual'])) {
            return self::manual($res['manual']);
        }
        $split = Breakdown::of($indicator) !== null;

        if (array_key_exists('events', $res)) {
            $events = $res['events'];
            // contract 1.8: only some people (newborns, pregnant women, one sex, an age range)
            if (is_array($rule['who'] ?? null) && $rule['who']) {
                $events = array_values(array_filter($events, fn ($e) => Breakdown::fits($e, $rule['who'])));
            }
            if (isset($rule['age_max_months'])) {
                $max = (int) $rule['age_max_months'];
                $events = array_values(array_filter($events, fn ($e) => $e['months'] !== null && $e['months'] <= $max));
            }

            return ['mode' => 'auto', 'value' => count($events), 'by' => Breakdown::split($indicator, $events), 'hint' => null];
        }
        if ($split) {
            return self::manual('cannot_split');
        }
        if (($indicator['value_type'] ?? 'integer') === 'number') {
            $scale = (int) ($indicator['scale'] ?? 2);

            return ['mode' => 'auto', 'value' => number_format((float) $res['value'], $scale, '.', ''), 'by' => null, 'hint' => null];
        }

        return ['mode' => 'auto', 'value' => (int) round((float) $res['value']), 'by' => null, 'hint' => null];
    }

    /**
     * Contract 1.9: a line that adds up several counts (each part a full rule, the parts never counting the same
     * person or event twice), cell by cell when it is broken down. A part that cannot be worked out makes the
     * whole line one to type by hand, with that part's reason.
     */
    private function sum(array $indicator, array $parts): array
    {
        if (count($parts) < 2) {
            return self::manual('rule_unknown');
        }
        $value = 0;
        $by = null;
        foreach ($parts as $part) {
            if (! is_array($part) || ($part['kind'] ?? '') === 'sum') {
                return self::manual('rule_unknown');
            }
            $res = $this->evaluate(['rule' => $part] + $indicator);
            if ($res['mode'] !== 'auto') {
                return self::manual($res['hint'] ?? 'by_hand');
            }
            $value += (int) $res['value'];
            if (is_array($res['by'])) {
                foreach ($res['by'] as $cell => $n) {
                    $by[$cell] = ($by[$cell] ?? 0) + (int) $n;
                }
            }
        }

        return ['mode' => 'auto', 'value' => $value, 'by' => $by, 'hint' => null];
    }

    private static function manual(string $hint): array
    {
        return ['mode' => 'manual', 'value' => null, 'by' => null, 'hint' => $hint];
    }

    /** 1.6 compatibility: a complete breakdown by a fixed disaggregation. */
    public static function split(array $events, string $dis): ?array
    {
        return Breakdown::split(['disaggregation' => $dis], $events);
    }

    // ------------------------------------------------------------------ people

    private function loadPeople(array $ids): void
    {
        $ids = array_values(array_diff(array_unique(array_filter($ids)), array_keys($this->people)));
        foreach (array_chunk($ids, 1000) as $chunk) {
            foreach (DB::table('patient_details')->where('business_id', $this->b)->whereIn('contact_id', $chunk)->get(['contact_id', 'sex', 'date_of_birth']) as $p) {
                $this->people[$p->contact_id] = $p;
            }
            foreach ($chunk as $id) {
                $this->people[$id] ??= null;
            }
        }
    }

    /** Pregnancies followed here (antenatal register): [contact => [[from, to], ...]]. */
    private function loadPregnancies(array $ids): void
    {
        $ids = array_values(array_diff(array_unique(array_filter($ids)), array_keys($this->pregnancies)));
        if (! $ids || ! Schema::hasTable('antenatal_records')) {
            return;
        }
        foreach (array_chunk($ids, 1000) as $chunk) {
            $rows = DB::table('antenatal_records as ar')->where('ar.business_id', $this->b)->whereNull('ar.deleted_at')->whereIn('ar.contact_id', $chunk)
                ->select('ar.contact_id', 'ar.lmp', 'ar.edd', 'ar.created_at',
                    DB::raw('(SELECT MIN(d.delivery_date) FROM delivery_records d WHERE d.antenatal_record_id = ar.id AND d.deleted_at IS NULL) as delivered'))
                ->get();
            foreach ($rows as $r) {
                $from = $r->lmp ?: substr((string) $r->created_at, 0, 10);
                $to = $r->delivered ? substr($r->delivered, 0, 10) : ($r->edd ? Carbon::parse($r->edd)->addDays(14)->toDateString() : Carbon::parse($from)->addDays(300)->toDateString());
                $this->pregnancies[$r->contact_id][] = [$from, $to];
            }
            foreach ($chunk as $id) {
                $this->pregnancies[$id] ??= [];
            }
        }
    }

    /**
     * One event: a person on a day. sex m|f|x, age in completed days and months on that day (null when unknown),
     * pregnant true|false|null: what the consultation says, else the antenatal register, else not known
     * (men and children under 10 are never pregnant).
     */
    private function event($contactId, $on, $sex = null, $months = false, $preg = null): array
    {
        $p = $contactId ? ($this->people[$contactId] ?? null) : null;
        $sex = $sex ?? ($p->sex ?? null);
        $s = in_array($sex, ['M', 'm', 'male'], true) ? 'm' : (in_array($sex, ['F', 'f', 'female'], true) ? 'f' : 'x');
        $days = null;
        if ($months === false) {
            $months = null;
            if ($p && $p->date_of_birth) {
                $months = ClinicIcd10::ageMonths($p->date_of_birth, $on);
                $days = (int) Carbon::parse($p->date_of_birth)->startOfDay()->diffInDays(Carbon::parse($on)->startOfDay(), false);
                if ($days < 0) {
                    $days = $months = null;
                }
            }
        } elseif ($months === 0) {
            $days = 0;
        }
        if ($preg === null && $contactId && $s !== 'm') {
            $d = substr((string) $on, 0, 10);
            foreach ($this->pregnancies[$contactId] ?? [] as [$a, $z]) {
                if ($d >= $a && $d <= $z) {
                    $preg = true;
                    break;
                }
            }
        }
        if ($s === 'm' || ($months !== null && $months < 120)) {
            $preg = false;
        }

        return ['contact' => $contactId, 'on' => $on, 'sex' => $s, 'days' => $days, 'months' => $months, 'preg' => $preg === null ? null : (bool) $preg];
    }

    private function events($rows, string $contactCol, string $dateCol, ?string $pregCol = null): array
    {
        $ids = collect($rows)->pluck($contactCol)->all();
        $this->loadPeople($ids);
        $this->loadPregnancies($ids);

        return collect($rows)->map(fn ($r) => $this->event($r->$contactCol, $r->$dateCol, null, false,
            $pregCol !== null && isset($r->$pregCol) && $r->$pregCol !== null ? (bool) $r->$pregCol : null))->values()->all();
    }

    /** Tagged items the hospital matched (lab tests, products, accounts, roles...): ids by tag. */
    private function matched(string $kind, string $tag): array
    {
        return $this->matchCache[$kind.'|'.$tag] ??= DB::table('health_indicator_mappings')->where('business_id', $this->b)->where('kind', $kind)
            ->where('tag', $tag)->pluck('ref_id')->map(fn ($v) => (int) $v)->all();
    }

    private static function prefixes(array $r): array
    {
        return array_values(array_filter(array_map(fn ($p) => strtoupper(trim((string) $p)), (array) ($r['icd10_prefixes'] ?? []))));
    }

    private static function likeAny($q, string $col, array $prefixes): void
    {
        $q->where(function ($w) use ($col, $prefixes) {
            foreach ($prefixes as $p) {
                $w->orWhere($col, 'like', str_replace(['%', '_'], ['\%', '\_'], $p).'%');
            }
        });
    }

    // ------------------------------------------------------------------ consultations and diagnoses

    private function rule_consultations(array $r): array
    {
        $rows = DB::table('consultations as co')->where('co.business_id', $this->b)->whereNull('co.deleted_at')->where('co.status', 'final')
            ->whereBetween(DB::raw('COALESCE(co.consulted_at, co.created_at)'), [$this->from, $this->to])
            ->select('co.id', 'co.contact_id', DB::raw('COALESCE(co.consulted_at, co.created_at) as created_at'), Schema::hasColumn('consultations', 'pregnant') ? 'co.pregnant' : DB::raw('NULL as pregnant'),
                DB::raw('(SELECT MIN(x.id) FROM consultations x WHERE x.contact_id = co.contact_id AND x.business_id = co.business_id AND x.deleted_at IS NULL) as first_id'))
            ->get();
        if (($r['case'] ?? 'all') === 'new') {
            $rows = $rows->filter(fn ($c) => (int) $c->first_id === (int) $c->id);
        }

        return ['events' => $this->events($rows, 'contact_id', 'created_at', 'pregnant')];
    }

    /**
     * Cases of a diagnosis (ICD-10 prefixes): one per consultation, or one per admission when the setting is
     * "admission" (a stay whose visit's consultation gave that diagnosis).
     */
    private function rule_diagnosis(array $r): array
    {
        $prefixes = self::prefixes($r);
        if (! $prefixes || ! Schema::hasTable('consultation_diagnoses')) {
            return ['manual' => 'rule_unknown'];
        }
        if (($r['setting'] ?? 'any') === 'admission') {
            if (isset($r['test_tag'])) {
                return ['manual' => 'rule_unknown']; // a stay "with or without a test" is not defined
            }

            return $this->admittedWith($prefixes, $r);
        }
        $q = DB::table('consultation_diagnoses as d')->join('consultations as co', 'co.id', '=', 'd.consultation_id')
            ->where('d.business_id', $this->b)->whereNull('co.deleted_at')->where('co.status', 'final')
            ->whereBetween('d.diagnosed_at', [$this->from, $this->to]);
        self::likeAny($q, 'd.code', $prefixes);
        if (($r['case'] ?? 'all') === 'new') {
            $q->where('d.is_new_case', 1);
        }
        if (in_array($r['certainty'] ?? 'any', ['confirmed', 'suspected'], true)) {
            $q->where('d.certainty', $r['certainty']);
        }
        if (isset($r['test_tag'], $r['tested'])) {
            $tests = $this->matched('lab_test', (string) $r['test_tag']);
            if (! $tests) {
                return ['manual' => 'map_tests'];
            }
            $this->testedInEpisode($q, $tests, $r['tested'] === 'yes');
        }
        // One case per consultation, even if two matching codes were written.
        $rows = $q->select('d.consultation_id', DB::raw('MIN(d.contact_id) as contact_id'), DB::raw('MIN(d.diagnosed_at) as diagnosed_at'),
            DB::raw(Schema::hasColumn('consultations', 'pregnant') ? 'MIN(co.pregnant) as pregnant' : 'NULL as pregnant'))
            ->groupBy('d.consultation_id')->get();

        return ['events' => $this->events($rows, 'contact_id', 'diagnosed_at', 'pregnant')];
    }

    /**
     * Contract 1.9: only diagnoses whose patient did (or did not) have one of these tests in the same episode:
     * a request on the same visit or, for a request with no visit, for the same patient within 3 days of the
     * diagnosis. ($q has the consultation as "co" and the diagnosis as "d".)
     */
    private function testedInEpisode($q, array $tests, bool $tested): void
    {
        $outside = Schema::hasTable('clinic_outside_tests');
        $q->where(function ($any) use ($tests, $tested, $outside) {
            $any->{$tested ? 'whereExists' : 'whereNotExists'}(function ($x) use ($tests) {
                $x->select(DB::raw(1))->from('lab_requests as lr')->join('lab_request_lines as ll', 'll.lab_request_id', '=', 'lr.id')
                    ->where('lr.business_id', $this->b)->whereNull('lr.deleted_at')->whereIn('ll.lab_test_id', $tests)
                    ->where(function ($w) {
                        $w->where(function ($v) {
                            $v->whereNotNull('lr.visit_id')->whereColumn('lr.visit_id', 'co.visit_id');
                        })->orWhere(function ($v) {
                            $v->whereNull('lr.visit_id')->whereColumn('lr.contact_id', 'd.contact_id')
                                ->whereRaw('ABS(TIMESTAMPDIFF(MINUTE, COALESCE(lr.requested_at, lr.created_at), d.diagnosed_at)) <= 4320');
                        });
                    });
            });
            // a test asked to be done in another facility counts as tested too (same visit, or within 3 days)
            if ($outside) {
                $other = function ($x) use ($tests) {
                    $x->select(DB::raw(1))->from('clinic_outside_tests as ot')->where('ot.business_id', $this->b)->where('ot.status', '!=', 'cancelled')
                        ->whereIn('ot.lab_test_id', $tests)
                        ->where(function ($w) {
                            $w->where(function ($v) {
                                $v->whereNotNull('ot.visit_id')->whereColumn('ot.visit_id', 'co.visit_id');
                            })->orWhere(function ($v) {
                                $v->whereColumn('ot.contact_id', 'd.contact_id')
                                    ->whereRaw('ABS(TIMESTAMPDIFF(MINUTE, ot.requested_at, d.diagnosed_at)) <= 4320');
                            });
                        });
                };
                $tested ? $any->orWhereExists($other) : $any->whereNotExists($other);
            }
        });
    }

    private function admittedWith(array $prefixes, array $r): array
    {
        $q = DB::table('admissions as a')->where('a.business_id', $this->b)->whereNull('a.deleted_at')
            ->whereBetween('a.admission_date', [$this->from, $this->to])
            ->whereExists(function ($x) use ($prefixes, $r) {
                $x->select(DB::raw(1))->from('consultation_diagnoses as d')->join('consultations as co', 'co.id', '=', 'd.consultation_id')
                    ->whereColumn('co.visit_id', 'a.visit_id')->whereNull('co.deleted_at');
                self::likeAny($x, 'd.code', $prefixes);
                if (in_array($r['certainty'] ?? 'any', ['confirmed', 'suspected'], true)) {
                    $x->where('d.certainty', $r['certainty']);
                }
            });

        return ['events' => $this->events($q->get(['a.contact_id', 'a.admission_date']), 'contact_id', 'admission_date')];
    }

    private function rule_notifiable(array $r): array
    {
        $key = (string) ($r['disease_key'] ?? '');
        if ($key === '' || ! Schema::hasColumn('consultation_diagnoses', 'mape')) {
            return ['manual' => 'rule_unknown'];
        }
        $rows = DB::table('consultation_diagnoses as d')->join('consultations as co', 'co.id', '=', 'd.consultation_id')
            ->where('d.business_id', $this->b)->whereNull('co.deleted_at')->where('co.status', 'final')->where('d.mape', $key)
            ->where('d.is_new_case', 1)->whereBetween('d.diagnosed_at', [$this->from, $this->to])
            ->select('d.consultation_id', DB::raw('MIN(d.contact_id) as contact_id'), DB::raw('MIN(d.diagnosed_at) as diagnosed_at'))
            ->groupBy('d.consultation_id')->get();

        return ['events' => $this->events($rows, 'contact_id', 'diagnosed_at')];
    }

    // ------------------------------------------------------------------ laboratory

    private function rule_lab_tests(array $r): array
    {
        $tests = $this->matched('lab_test', (string) ($r['test_tag'] ?? ''));
        if (! $tests) {
            return ['manual' => 'map_tests'];
        }
        $rows = DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')
            ->where('r.business_id', $this->b)->whereIn('l.lab_test_id', $tests)
            ->whereNotNull('l.resulted_at')->whereBetween('l.resulted_at', [$this->from, $this->to])
            ->get(['r.contact_id', 'l.resulted_at', 'l.result_value', 'l.result_flag']);
        // a result brought back from another facility counts as the patient being tested (never as this lab's work)
        if (Schema::hasTable('clinic_outside_tests')) {
            $rows = $rows->concat(DB::table('clinic_outside_tests')->where('business_id', $this->b)->where('status', 'received')
                ->whereIn('lab_test_id', $tests)->whereBetween('result_date', [substr($this->from, 0, 10), substr($this->to, 0, 10)])
                ->get(['contact_id', DB::raw('result_date as resulted_at'), DB::raw("CONCAT_WS(' ', result_flag, result_text) as result_value"), 'result_flag']));
        }
        // contract 1.8: the number at the start of the result (Hb < 9 g/dl), the malaria species read in it
        if (isset($r['value_below']) || isset($r['value_at_least'])) {
            $rows = $rows->filter(function ($l) use ($r) {
                $n = self::leadingNumber($l->result_value);

                return $n !== null && (! isset($r['value_below']) || $n < (float) $r['value_below']) && (! isset($r['value_at_least']) || $n >= (float) $r['value_at_least']);
            });
        }
        if (! empty($r['species'])) {
            $rows = $rows->filter(fn ($l) => self::positiveResult($l) && self::speciesIs($l->result_value.' '.$l->result_flag, $r['species']));
        }
        $result = $r['result'] ?? 'any';
        if ($result === 'positive') {
            $rows = $rows->filter(fn ($l) => self::positiveResult($l));
        } elseif ($result === 'negative') {
            $rows = $rows->filter(fn ($l) => self::isNegative($l->result_value));
        }
        if (($r['measure'] ?? 'tests') === 'patients') {
            $rows = $rows->unique('contact_id');
        }

        return ['events' => $this->events($rows->values(), 'contact_id', 'resulted_at')];
    }

    /** Same reading as the MINSANTE report: positive / + / parasites seen, and not "negative" or "absent". */
    public static function isPositive($value, $flag): bool
    {
        $v = (string) $value;

        // a parasite species named on a slide ("P. vivax seen") is a positive result too
        return (bool) preg_match('/pos|\+|trophoz|present|présent|reactive|réactif|falcip|vivax|malariae|ovale/iu', $v.' '.(string) $flag)
            && ! preg_match('/neg|nég|absent|non[- ]?r[ée]acti/iu', $v);
    }

    /** Positive as the MINSANTE report reads it, or a parasite species named on the slide ("P.f and P.m seen"), unless it says negative. */
    private static function positiveResult($l): bool
    {
        return ! self::isNegative($l->result_value)
            && (self::isPositive($l->result_value, $l->result_flag) || array_diff(self::speciesIn((string) $l->result_value), ['pan']) !== []);
    }

    /** "8.5 g/dl" -> 8.5, "8,5" -> 8.5, "Hb: 10" -> 10; null when the result has no number. */
    public static function leadingNumber($value): ?float
    {
        return preg_match('/(\d+(?:[.,]\d+)?)/', (string) $value, $m) ? (float) str_replace(',', '.', $m[1]) : null;
    }

    /** Malaria species in a result: P. falciparum (Pf), vivax, malariae, ovale; "Pan" on an RDT is a non-falciparum line. */
    public static function speciesIn(string $text): array
    {
        $t = mb_strtolower($text);
        $found = [];
        if (preg_match('/falcip|\bp\.?\s?f\b|\bpf\b/u', $t)) {
            $found[] = 'pf';
        }
        foreach (['vivax' => '/vivax|\bp\.?\s?v\b/u', 'malariae' => '/malariae|\bp\.?\s?m\b/u', 'ovale' => '/ovale|\bp\.?\s?o\b/u', 'pan' => '/\bpan\b/u'] as $k => $re) {
            if (preg_match($re, $t)) {
                $found[] = $k;
            }
        }

        return $found;
    }

    public static function speciesIs(string $text, string $want): bool
    {
        $sp = self::speciesIn($text);
        $pf = in_array('pf', $sp, true);
        $others = array_values(array_diff($sp, ['pf']));
        $named = array_values(array_diff($others, ['pan']));

        return match ($want) {
            'pf' => $pf && ! $others,
            'pf_mixed' => $pf && (bool) $others,
            'non_pf' => ! $pf && (bool) $others,
            'vivax', 'malariae', 'ovale' => ! $pf && $named === [$want],
            'mixed' => count(array_unique(array_merge($pf ? ['pf'] : [], $named))) >= 2,
            default => false,
        };
    }

    public static function isNegative($value): bool
    {
        return (bool) preg_match('/neg|nég|absent|non[- ]?r[ée]acti/iu', (string) $value);
    }

    /** Laboratory activity: samples (requests), exams asked, results given; all tests or one discipline's. */
    private function rule_lab_activity(array $r): array
    {
        $tests = null;
        if (! empty($r['discipline_tag'])) {
            $tests = $this->matched('lab_discipline', (string) $r['discipline_tag']);
            if (! $tests) {
                return ['manual' => 'map_tests'];
            }
        }
        $measure = $r['measure'] ?? 'exams';
        $q = DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->where('r.business_id', $this->b);
        if ($tests !== null) {
            $q->whereIn('l.lab_test_id', $tests);
        }
        if ($measure === 'results') {
            $q->whereNotNull('l.resulted_at')->whereBetween('l.resulted_at', [$this->from, $this->to]);

            return ['value' => $q->count()];
        }
        $q->whereBetween('l.created_at', [$this->from, $this->to]);

        return ['value' => $measure === 'samples' ? $q->distinct()->count('l.lab_request_id') : $q->count()];
    }

    // ------------------------------------------------------------------ medicines

    /** Final sale lines of the products matched to a tag (a recipe's ingredients are not counted twice). */
    private function soldLines(string $tag)
    {
        $products = $this->matched('product', $tag);
        if (! $products) {
            return null;
        }

        return DB::table('transaction_sell_lines as tsl')->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->where('t.business_id', $this->b)->where('t.type', 'sell')->where('t.status', 'final')
            ->whereNull('tsl.parent_sell_line_id')->whereIn('tsl.product_id', $products);
    }

    /**
     * Patients given a tagged product (one per sale), or the quantity given. With ICD-10 prefixes, only patients
     * diagnosed with them in the period (for example confirmed malaria treated with an ACT).
     */
    private function rule_dispensing(array $r): array
    {
        $q = $this->soldLines((string) ($r['product_tag'] ?? ''));
        if (! $q) {
            return ['manual' => 'map_products'];
        }
        $q->whereBetween('t.transaction_date', [$this->from, $this->to]);
        if ($prefixes = self::prefixes($r)) {
            $q->whereExists(function ($x) use ($prefixes) {
                $x->select(DB::raw(1))->from('consultation_diagnoses as d')->whereColumn('d.contact_id', 't.contact_id')
                    ->where('d.business_id', $this->b)->whereBetween('d.diagnosed_at', [$this->from, $this->to]);
                self::likeAny($x, 'd.code', $prefixes);
            });
        }
        if (! empty($r['free'])) {
            // given at no charge: a zero price, or a sale whose total is nothing (an exemption)
            $q->where(fn ($w) => $w->where('tsl.unit_price_inc_tax', '<=', 0)->orWhere('t.final_total', '<=', 0));
        }
        if (($r['measure'] ?? 'patients') === 'quantity') {
            return ['value' => (float) $q->sum(DB::raw('tsl.quantity - tsl.quantity_returned'))];
        }
        $rows = $q->select('t.id', 't.contact_id', 't.transaction_date')->distinct()->get();
        if (! empty($r['dose'])) {
            $rows = $this->nthDose($rows, (string) $r['product_tag'], (string) $r['dose']);
        }

        return ['events' => $this->events($rows, 'contact_id', 'transaction_date')];
    }

    /**
     * Contract 1.8 "dose": keep the sales that were this woman's 1st, 2nd, 3rd or 4th-and-later of that tag during the
     * current pregnancy (from the antenatal register; without one, the last 300 days).
     */
    private function nthDose($rows, string $tag, string $dose)
    {
        $products = $this->matched('product', $tag);
        $contacts = $rows->pluck('contact_id')->filter()->unique()->values()->all();
        if (! $contacts) {
            return collect();
        }
        $this->loadPregnancies($contacts);
        $all = DB::table('transaction_sell_lines as tsl')->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->where('t.business_id', $this->b)->where('t.type', 'sell')->where('t.status', 'final')->whereNull('tsl.parent_sell_line_id')
            ->whereIn('tsl.product_id', $products)->whereIn('t.contact_id', $contacts)
            ->where('t.transaction_date', '>=', Carbon::parse($this->d1)->subDays(300)->toDateString())->where('t.transaction_date', '<=', $this->to)
            ->select('t.id', 't.contact_id', 't.transaction_date')->distinct()->orderBy('t.transaction_date')->orderBy('t.id')->get()->groupBy('contact_id');
        $want = $dose === '4p' ? 4 : (int) $dose;

        return $rows->filter(function ($x) use ($all, $want, $dose) {
            $on = substr((string) $x->transaction_date, 0, 10);
            $from = Carbon::parse($on)->subDays(300)->toDateString();
            foreach ($this->pregnancies[$x->contact_id] ?? [] as [$a, $z]) {
                if ($on >= $a && $on <= $z) {
                    $from = $a;
                    break;
                }
            }
            $n = collect($all[$x->contact_id] ?? [])->filter(fn ($y) => substr((string) $y->transaction_date, 0, 10) >= $from
                && ((string) $y->transaction_date < (string) $x->transaction_date || ((string) $y->transaction_date === (string) $x->transaction_date && (int) $y->id <= (int) $x->id)))->count();

            return $dose === '4p' ? $n >= $want : $n === $want;
        })->values();
    }

    /**
     * The tracer-medicine table of the RMA for the products matched to a tag, all the hospital's locations together:
     * opening, received, consumed, losses, expiring within 3 months, average monthly use, closing, days out of stock.
     * Balances at a date = today's stock less every recorded movement since.
     */
    private function rule_stock(array $r): array
    {
        $tag = (string) ($r['product_tag'] ?? '');
        $products = $this->matched('product', $tag);
        if (! $products) {
            return ['manual' => 'map_products'];
        }
        $measure = $r['measure'] ?? 'closing';
        $this->stockCache[$tag] ??= [
            'mv' => $this->movements($products),
            'now' => (float) DB::table('variation_location_details')->whereIn('product_id', $products)->sum('qty_available'),
        ];
        ['mv' => $mv, 'now' => $now] = $this->stockCache[$tag];
        $balanceAt = function (string $t) use ($mv, $now) {
            $after = 0.0;
            foreach ($mv as $m) {
                if ($m['at'] > $t) {
                    $after += $m['qty'];
                }
            }

            return $now - $after;
        };
        $in = fn ($types) => array_sum(array_map(fn ($m) => $m['qty'], array_filter($mv, fn ($m) => in_array($m['type'], $types, true) && $m['at'] >= $this->from && $m['at'] <= $this->to)));
        switch ($measure) {
            case 'opening': return ['value' => $balanceAt(Carbon::parse($this->from)->subSecond()->toDateTimeString())];
            case 'closing': return ['value' => $balanceAt($this->to)];
            case 'received': return ['value' => $in(['purchase'])];
            case 'consumed': return ['value' => -$in(['sell', 'sell_return'])];
            case 'losses': return ['value' => -$in(['stock_adjustment'])];
            case 'cmm':
                $from3 = Carbon::parse($this->d2)->startOfMonth()->subMonths(2)->toDateString().' 00:00:00';
                $used = -array_sum(array_map(fn ($m) => $m['qty'], array_filter($mv, fn ($m) => in_array($m['type'], ['sell', 'sell_return'], true) && $m['at'] >= $from3 && $m['at'] <= $this->to)));

                return ['value' => $used / 3];
            case 'expiring_3m':
                $limit = Carbon::parse($this->d2)->addMonths(3)->toDateString();

                return ['value' => (float) DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
                    ->where('t.business_id', $this->b)->whereIn('pl.product_id', $products)
                    ->whereNotNull('pl.exp_date')->where('pl.exp_date', '>', $this->d2)->where('pl.exp_date', '<=', $limit)
                    ->sum(DB::raw('pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - COALESCE(pl.mfg_quantity_used, 0)'))];
            case 'stockout_days':
                $days = 0;
                for ($d = Carbon::parse($this->d1); $d->toDateString() <= $this->d2; $d->addDay()) {
                    if ($balanceAt($d->toDateString().' 23:59:59') <= 0) {
                        $days++;
                    }
                }

                return ['value' => $days];
        }

        return ['manual' => 'rule_unknown'];
    }

    /** Stock movements of some products after the start of the period: [type, at, qty (+ in, - out)]. Transfers cancel out. */
    private function movements(array $products): array
    {
        // from the start of the period, or of the 3 months the average monthly use looks at, whichever is earlier
        $since = min($this->from, Carbon::parse($this->d2)->startOfMonth()->subMonths(2)->toDateString().' 00:00:00');
        $out = [];
        $add = function ($rows, string $type, int $sign) use (&$out) {
            foreach ($rows as $x) {
                $out[] = ['type' => $type, 'at' => (string) $x->at, 'qty' => $sign * (float) $x->q];
            }
        };
        $add(DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $this->b)->whereIn('pl.product_id', $products)->where('t.transaction_date', '>=', $since)
            ->where('t.type', 'purchase')->where('t.status', 'received')->get(['t.transaction_date as at', 'pl.quantity as q']), 'purchase', 1);
        $add(DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $this->b)->whereIn('pl.product_id', $products)->where('t.transaction_date', '>=', $since)->where('t.type', 'opening_stock')
            ->get(['t.transaction_date as at', 'pl.quantity as q']), 'opening_stock', 1);
        $add(DB::table('transaction_sell_lines as tsl')->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->where('t.business_id', $this->b)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('tsl.product_id', $products)
            ->where('t.transaction_date', '>=', $since)->get(['t.transaction_date as at', 'tsl.quantity as q']), 'sell', -1);
        // returns: the quantity returned on the sale's lines, dated with the return
        $add(DB::table('transactions as rt')->join('transaction_sell_lines as tsl', 'tsl.transaction_id', '=', 'rt.return_parent_id')
            ->where('rt.business_id', $this->b)->where('rt.type', 'sell_return')->whereIn('tsl.product_id', $products)->where('tsl.quantity_returned', '>', 0)
            ->where('rt.transaction_date', '>=', $since)->get(['rt.transaction_date as at', 'tsl.quantity_returned as q']), 'sell_return', 1);
        if (Schema::hasTable('stock_adjustment_lines')) {
            $add(DB::table('stock_adjustment_lines as sal')->join('transactions as t', 't.id', '=', 'sal.transaction_id')
                ->where('t.business_id', $this->b)->where('t.type', 'stock_adjustment')->whereIn('sal.product_id', $products)
                ->where('t.transaction_date', '>=', $since)->get(['t.transaction_date as at', 'sal.quantity as q']), 'stock_adjustment', -1);
        }
        $add(DB::table('transactions as rt')->join('purchase_lines as pl', 'pl.transaction_id', '=', 'rt.return_parent_id')
            ->where('rt.business_id', $this->b)->where('rt.type', 'purchase_return')->whereIn('pl.product_id', $products)->where('pl.quantity_returned', '>', 0)
            ->where('rt.transaction_date', '>=', $since)->get(['rt.transaction_date as at', 'pl.quantity_returned as q']), 'purchase_return', -1);

        return $out;
    }

    // ------------------------------------------------------------------ admissions, theatre, emergencies

    private function rule_admissions(array $r): array
    {
        if ($prefixes = self::prefixes($r)) {
            return $this->admittedWith($prefixes, $r);
        }
        $rows = DB::table('admissions')->where('business_id', $this->b)->whereNull('deleted_at')
            ->whereBetween('admission_date', [$this->from, $this->to])->get(['contact_id', 'admission_date']);

        return ['events' => $this->events($rows, 'contact_id', 'admission_date')];
    }

    /** Average stay, in days, of the patients discharged in the period. */
    private function rule_avg_stay(array $r): array
    {
        $rows = DB::table('admissions')->where('business_id', $this->b)->whereNull('deleted_at')->whereNotNull('discharge_date')
            ->whereBetween('discharge_date', [$this->from, $this->to])->get(['admission_date', 'discharge_date']);
        if ($rows->isEmpty()) {
            return ['value' => 0];
        }
        $days = $rows->map(fn ($a) => max(1, Carbon::parse($a->admission_date)->startOfDay()->diffInDays(Carbon::parse($a->discharge_date)->startOfDay())));

        return ['value' => $days->sum() / $days->count()];
    }

    private function bedDays(): ?int
    {
        if (! Schema::hasTable('admission_bed_days')) {
            return null;
        }

        return DB::table('admission_bed_days')->where('business_id', $this->b)->whereBetween('day_key', [$this->d1, $this->d2])->count();
    }

    private function beds(): int
    {
        return Schema::hasTable('beds') ? DB::table('beds as bd')->join('wards as w', 'w.id', '=', 'bd.ward_id')->where('bd.business_id', $this->b)
            ->whereNull('w.deleted_at')->where('w.is_active', 1)->where('bd.status', '!=', 'maintenance')->count() : 0;
    }

    private function rule_bed_days(array $r): array
    {
        $n = $this->bedDays();

        return $n === null ? ['manual' => 'not_tracked'] : ['value' => $n];
    }

    private function rule_beds_available(array $r): array
    {
        return Schema::hasTable('beds') ? ['value' => $this->beds()] : ['manual' => 'not_tracked'];
    }

    private function rule_bed_occupancy(array $r): array
    {
        $beds = $this->beds();
        $days = $this->bedDays();
        if (! $beds || $days === null) {
            return ['manual' => 'not_tracked'];
        }
        $inPeriod = Carbon::parse($this->d1)->diffInDays(Carbon::parse($this->d2)) + 1;

        return ['value' => round($days * 100 / ($beds * $inPeriod), 4)];
    }

    /**
     * Operations done in theatre (completed bookings). Each procedure is major unless the hospital marked it minor
     * (Matching); minor ones also include the services matched to "minor_surgery" (sutures, dressings, incisions...).
     */
    private function rule_surgeries(array $r): array
    {
        $size = $r['size'] ?? 'all';
        $minor = $this->matched('procedure', 'minor');
        $events = [];
        if (Schema::hasTable('theatre_bookings')) {
            $q = DB::table('theatre_bookings')->where('business_id', $this->b)->whereNull('deleted_at')->where('status', 'completed')
                ->when(Schema::hasColumn('theatre_bookings', 'outcome'), fn ($w) => $w->where(fn ($o) => $o->whereNull('outcome')->orWhere('outcome', '!=', 'stopped'))) // stopped before the end: not an operation done
                ->whereBetween(DB::raw('COALESCE(ended_at, started_at, scheduled_at)'), [$this->from, $this->to]);
            if ($size === 'major') {
                $q->where(fn ($w) => $w->whereNull('procedure_id')->orWhereNotIn('procedure_id', $minor ?: [0]));
            } elseif ($size === 'minor') {
                $q->whereIn('procedure_id', $minor ?: [0]);
            }
            $events = $this->events($q->get(['contact_id', DB::raw('COALESCE(ended_at, started_at, scheduled_at) as on_date')]), 'contact_id', 'on_date');
        }
        if ($size !== 'major' && ($lines = $this->soldLines('minor_surgery'))) {
            $rows = $lines->whereBetween('t.transaction_date', [$this->from, $this->to])->get(['t.contact_id', 't.transaction_date', 'tsl.quantity']);
            $this->loadPeople($rows->pluck('contact_id')->all());
            foreach ($rows as $x) {
                for ($i = 0; $i < max(1, (int) round((float) $x->quantity)); $i++) {
                    $events[] = $this->event($x->contact_id, $x->transaction_date);
                }
            }
        }

        return ['events' => $events];
    }

    private function rule_emergencies(array $r): array
    {
        $rows = DB::table('visits')->where('business_id', $this->b)->where('type', 'emergency')
            ->whereBetween('checked_in_at', [$this->from, $this->to])->get(['contact_id', 'checked_in_at']);

        return ['events' => $this->events($rows, 'contact_id', 'checked_in_at')];
    }

    private function rule_referrals_out(array $r): array
    {
        if (! Schema::hasTable('clinic_documents')) {
            return ['manual' => 'not_tracked'];
        }
        $rows = DB::table('clinic_documents')->where('business_id', $this->b)->where('type', 'referral')->whereNull('voided_at')
            ->whereBetween('issued_at', [$this->from, $this->to])->get(['contact_id', 'issued_at']);

        return ['events' => $this->events($rows, 'contact_id', 'issued_at')];
    }

    // ------------------------------------------------------------------ maternity

    private function deliveries()
    {
        return Schema::hasTable('delivery_records') ? DB::table('delivery_records')->where('business_id', $this->b)->whereNull('deleted_at')
            ->whereBetween('delivery_date', [$this->from, $this->to]) : null;
    }

    private function hasOutcome(): bool
    {
        return Schema::hasColumn('delivery_records', 'baby_outcome');
    }

    /** Deliveries, counted on the mother (her age on the day). Caesarean = "cs"; vaginal = every other way. */
    private function rule_deliveries(array $r): array
    {
        $q = $this->deliveries();
        if (! $q) {
            return ['manual' => 'not_tracked'];
        }
        $type = $r['type'] ?? 'all';
        if ($type === 'caesarean' || $type === 'cs') {
            $q->where('delivery_type', 'cs');
        } elseif ($type === 'vaginal') {
            $q->where('delivery_type', '!=', 'cs');
        } elseif (! in_array($type, ['all', 'any'], true)) {
            $q->where('delivery_type', $type);
        }
        // twins are two records on the same day: one delivery per mother per day
        $rows = $q->select('mother_contact_id', DB::raw('MIN(delivery_date) as delivery_date'))->groupBy('mother_contact_id', DB::raw('DATE(delivery_date)'))->get();

        return ['events' => $this->events($rows, 'mother_contact_id', 'delivery_date')];
    }

    /** Babies born alive (each delivery record is one baby). */
    private function rule_live_births(array $r): array
    {
        $q = $this->deliveries();
        if (! $q) {
            return ['manual' => 'not_tracked'];
        }
        if ($this->hasOutcome()) {
            $q->where('baby_outcome', 'alive');
        }

        return ['events' => $q->get(['baby_sex', 'delivery_date'])
            ->map(fn ($d) => $this->event(null, $d->delivery_date, $d->baby_sex, 0))->values()->all()];
    }

    /** Babies born alive weighing under 2.5 kg. */
    private function rule_low_birth_weight(array $r): array
    {
        $q = $this->deliveries();
        if (! $q) {
            return ['manual' => 'not_tracked'];
        }
        if ($this->hasOutcome()) {
            $q->where('baby_outcome', 'alive');
        }

        return ['events' => $q->whereNotNull('baby_weight')->where('baby_weight', '>', 0)->where('baby_weight', '<', 2.5)->get(['baby_sex', 'delivery_date'])
            ->map(fn ($d) => $this->event(null, $d->delivery_date, $d->baby_sex, 0))->values()->all()];
    }

    /** Stillbirths recorded on the delivery form (fresh or macerated). */
    private function rule_stillbirths(array $r): array
    {
        $q = $this->deliveries();
        if (! $q || ! $this->hasOutcome()) {
            return ['manual' => 'not_tracked'];
        }
        $type = $r['type'] ?? 'all';
        $type === 'fresh' ? $q->where('baby_outcome', 'stillbirth_fresh')
            : ($type === 'macerated' ? $q->where('baby_outcome', 'stillbirth_macerated') : $q->whereIn('baby_outcome', ['stillbirth_fresh', 'stillbirth_macerated']));

        return ['events' => $q->get(['baby_sex', 'delivery_date'])
            ->map(fn ($d) => $this->event(null, $d->delivery_date, $d->baby_sex, 0))->values()->all()];
    }

    /** Antenatal visits, counted on the mother: visit number 1, 2, 3, 4, 5 and over, or all; "before N weeks". */
    private function rule_antenatal_visits(array $r): array
    {
        if (! Schema::hasTable('antenatal_visits')) {
            return ['manual' => 'not_tracked'];
        }
        $q = DB::table('antenatal_visits as av')->join('antenatal_records as ar', 'ar.id', '=', 'av.antenatal_record_id')
            ->where('ar.business_id', $this->b)->whereBetween('av.visit_date', [$this->d1, $this->d2]);
        $visit = (string) ($r['visit'] ?? 'all');
        if ($visit === 'first') {
            $visit = '1';
        } elseif ($visit === 'fourth_plus') {
            $q->where('av.visit_number', '>=', 4);
        }
        if (in_array($visit, ['1', '2', '3', '4'], true)) {
            $q->where('av.visit_number', (int) $visit);
        } elseif ($visit === '5p') {
            $q->where('av.visit_number', '>=', 5);
        }
        if (isset($r['before_weeks'])) {
            $q->whereNotNull('av.gestational_age_weeks')->where('av.gestational_age_weeks', '<', (int) $r['before_weeks']);
        }
        if (isset($r['from_weeks'])) {
            $q->whereNotNull('av.gestational_age_weeks')->where('av.gestational_age_weeks', '>=', (int) $r['from_weeks']);
        }
        if (! empty($r['bp_high'])) {
            $q->where(fn ($w) => $w->where('av.bp_systolic', '>=', 140)->orWhere('av.bp_diastolic', '>=', 90));
        }
        $rows = $q->get(['ar.contact_id', 'av.visit_date']);
        $this->loadPeople($rows->pluck('contact_id')->all());

        // the mother is pregnant at her antenatal visit
        return ['events' => $rows->map(fn ($x) => $this->event($x->contact_id, $x->visit_date, null, false, true))->values()->all()];
    }

    // ------------------------------------------------------------------ deaths

    /**
     * Deaths in the facility: died in a bed, or a hospital death in the morgue register, each person once
     * (as the monthly health activity). Groups: under 5, newborn (first 28 days), maternal (a mother who died
     * within 42 days of giving birth here). Newborn deaths can be cut by day of life (first 24 hours, day 1 to 6,
     * day 7 to 27), timed from the delivery when the baby was born here.
     */
    private function rule_deaths(array $r): array
    {
        if (($r['place'] ?? 'any') === 'arrived_dead') {
            return ['manual' => 'not_tracked'];
        }
        $died = DB::table('admissions')->where('business_id', $this->b)->whereNull('deleted_at')->where('discharge_outcome', 'died')
            ->whereBetween('discharge_date', [$this->from, $this->to])->get(['contact_id', 'discharge_date as on']);
        $morgue = Schema::hasTable('morgue_records')
            ? DB::table('morgue_records')->where('business_id', $this->b)->whereNull('deleted_at')->where('source', 'hospital')
                ->whereBetween('date_of_death', [$this->from, $this->to])->get(['contact_id', 'date_of_death as on', 'deceased_sex', 'deceased_age'])
            : collect();
        $this->loadPeople(array_merge($died->pluck('contact_id')->all(), $morgue->pluck('contact_id')->all()));

        $events = [];
        foreach ($died as $d) {
            $events['c'.$d->contact_id] = $this->event($d->contact_id, $d->on);
        }
        foreach ($morgue as $m) {
            if ($m->contact_id) {
                $events['c'.$m->contact_id] ??= $this->event($m->contact_id, $m->on);
            } else {
                $sex = in_array($m->deceased_sex, ['M', 'F'], true) ? $m->deceased_sex : null;
                $months = is_numeric($m->deceased_age) ? (int) $m->deceased_age * 12 : null;
                $events[] = $this->event(null, $m->on, $sex, $months);
            }
        }
        $events = array_values($events);

        $group = $r['group'] ?? 'all';
        if ($group === 'under5') {
            $events = array_values(array_filter($events, fn ($e) => $e['months'] !== null && $e['months'] < 60));
        } elseif ($group === 'neonatal' || ! empty($r['neonatal_window'])) {
            $born = Schema::hasTable('delivery_records') ? DB::table('delivery_records')->where('business_id', $this->b)->whereNull('deleted_at')
                ->whereIn('baby_contact_id', array_filter(array_column($events, 'contact')))->pluck('delivery_date', 'baby_contact_id')->all() : [];
            $hours = function ($e) use ($born) {
                if ($e['contact'] && isset($born[$e['contact']])) {
                    return Carbon::parse($born[$e['contact']])->diffInMinutes(Carbon::parse($e['on']), false) / 60;
                }

                return $e['days'] !== null ? $e['days'] * 24 + 12 : null;
            };
            $window = $r['neonatal_window'] ?? null;
            $events = array_values(array_filter($events, function ($e) use ($hours, $window) {
                $h = $hours($e);
                if ($h === null || $h < 0 || $h >= 28 * 24) {
                    return false;
                }

                return match ($window) {
                    '0_24h' => $h < 24,
                    '1_6d' => $h >= 24 && $h < 7 * 24,
                    '7_27d' => $h >= 7 * 24,
                    default => true,
                };
            }));
        } elseif ($group === 'maternal') {
            $mothers = Schema::hasTable('delivery_records') ? DB::table('delivery_records')->where('business_id', $this->b)->whereNull('deleted_at')
                ->whereIn('mother_contact_id', array_filter(array_column($events, 'contact')))
                ->where('delivery_date', '>=', Carbon::parse($this->d1)->subDays(42)->toDateString())
                ->pluck('mother_contact_id')->unique()->all() : [];
            $events = array_values(array_filter($events, fn ($e) => $e['contact'] && in_array($e['contact'], $mothers)));
        }

        return ['events' => $events];
    }

    // ------------------------------------------------------------------ staff and money

    /**
     * Staff (no supplier support accounts) by category: each role is put in a category by the hospital
     * (Matching). "other" = staff whose role is in no other category. Measures: in post, joined or left in the
     * period (payroll dates), paid by the hospital (on its payroll). Split by sex from the user's profile.
     */
    private function rule_staff(array $r): array
    {
        $cat = (string) ($r['category'] ?? '');
        $map = DB::table('health_indicator_mappings')->where('business_id', $this->b)->where('kind', 'staff_role')->get(['ref_id', 'tag'])
            ->groupBy('ref_id')->map(fn ($g) => $g->pluck('tag')->all());
        if ($map->isEmpty()) {
            return ['manual' => 'map_roles'];
        }
        $measure = $r['measure'] ?? 'in_post';
        if ($measure === 'paid_state') {
            return ['manual' => 'not_tracked'];
        }
        $excluded = array_map('strtolower', (array) config('edutrustpay.staff_excluded_prefixes', []));
        $q = DB::table('users')->where('business_id', $this->b)->where('user_type', 'user');
        if ($measure === 'in_post' || $measure === 'paid_local') {
            $q->whereNull('deleted_at')->where('status', 'active');
        }
        $users = $q->get(['id', 'username', 'gender'])
            ->reject(fn ($u) => collect($excluded)->contains(fn ($p) => $p !== '' && str_starts_with(strtolower((string) $u->username), $p)));
        if (in_array($measure, ['joined', 'left', 'paid_local'], true)) {
            if (! Schema::hasTable('payroll_staff')) {
                return ['manual' => 'not_tracked'];
            }
            $ps = DB::table('payroll_staff')->where('business_id', $this->b)->whereIn('user_id', $users->pluck('id'));
            if ($measure === 'joined') {
                $ps->whereBetween('joining_date', [$this->d1, $this->d2]);
            } elseif ($measure === 'left') {
                $ps->whereBetween('ending_date', [$this->d1, $this->d2]);
            } else {
                $ps->where('is_active', 1);
            }
            $keep = $ps->pluck('user_id')->map(fn ($v) => (int) $v)->all();
            $users = $users->filter(fn ($u) => in_array((int) $u->id, $keep, true));
        }
        $roles = DB::table('model_has_roles')->where('model_type', 'App\\User')->whereIn('model_id', $users->pluck('id'))->get(['model_id', 'role_id'])->groupBy('model_id');
        $events = [];
        foreach ($users as $u) {
            // a role may count under several categories (the RMA's "gp" and the diocese's "doctor"); "other" = none of them
            $tags = collect($roles[$u->id] ?? [])->flatMap(fn ($x) => $map[$x->role_id] ?? [])->filter()->unique()->values();
            $real = $tags->reject(fn ($t) => $t === 'other');
            if ($cat === 'other' ? $real->isEmpty() : $real->contains($cat)) {
                $events[] = ['contact' => null, 'on' => $this->d2, 'sex' => in_array(strtolower((string) $u->gender), ['male', 'm'], true) ? 'm' : (in_array(strtolower((string) $u->gender), ['female', 'f'], true) ? 'f' : 'x'),
                    'days' => null, 'months' => null, 'preg' => null];
            }
        }

        return ['events' => $events];
    }

    /**
     * Money received or spent under one of the report's headings: posted journal lines of the accounts the hospital
     * matched to that heading (receipts = credit less debit, expenses = debit less credit), reversals left out.
     */
    private function rule_finance(array $r): array
    {
        $accounts = $this->matched('account', (string) ($r['heading'] ?? ''));
        if (! $accounts) {
            return ['manual' => 'map_accounts'];
        }
        $sum = DB::table('journal_entry_lines as l')->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.business_id', $this->b)->whereNull('e.deleted_at')->where('e.is_posted', 1)->where('e.is_reversed', 0)
            ->whereBetween('e.entry_date', [$this->d1, $this->d2])->whereIn('l.account_id', $accounts)
            ->selectRaw('COALESCE(SUM(l.credit), 0) as cr, COALESCE(SUM(l.debit), 0) as dr')->first();

        return ['value' => ($r['flow'] ?? 'receipts') === 'expenses' ? (float) $sum->dr - (float) $sum->cr : (float) $sum->cr - (float) $sum->dr];
    }
}
