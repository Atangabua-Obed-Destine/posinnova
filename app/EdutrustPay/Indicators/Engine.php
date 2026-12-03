<?php

namespace App\EdutrustPay\Indicators;

use App\Utils\ClinicIcd10;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Counts an indicator for one business and one month from what the hospital records
 * day to day (consultations, diagnoses, lab results, maternity, admissions, deaths, staff).
 *
 * Each rule gives either people-events (so the figure can be split by sex and age band,
 * age taken on the day of the event), or a plain figure. When a rule cannot be counted
 * here (unknown kind, lab tests not mapped yet, not recorded in PosInnova) the indicator
 * is filled by hand, and the reason is shown to the person filling it.
 *
 * The definitions match those of the monthly health activity already sent (HealthFigures)
 * and the MINSANTE report, so the console can cross-check them.
 */
class Engine
{
    private string $from;

    private string $to;

    private string $d1;

    private string $d2;

    private array $people = [];

    private array $cache = [];

    public function __construct(private int $b, private string $period)
    {
        $m = Carbon::createFromFormat('!Y-m', $period);
        $this->d1 = $m->toDateString();
        $this->d2 = $m->copy()->endOfMonth()->toDateString();
        $this->from = $this->d1.' 00:00:00';
        $this->to = $this->d2.' 23:59:59';
    }

    /**
     * @return array{mode: string, value: int|string|null, by: ?array, hint: ?string}
     *   mode auto: counted here (value, by); mode manual: to fill by hand (hint says why).
     */
    public function evaluate(array $indicator): array
    {
        $rule = $indicator['rule'] ?? [];
        $kind = (string) ($rule['kind'] ?? 'none');
        if ((int) ($rule['rule_version'] ?? 1) !== 1) {
            return self::manual('rule_newer');
        }
        $method = 'rule_'.$kind;
        if ($kind === 'none') {
            return self::manual('by_hand');
        }
        if (! method_exists($this, $method)) {
            return self::manual('rule_unknown');
        }
        $key = md5(json_encode($rule));
        $res = $this->cache[$key] ??= $this->$method($rule);
        if (isset($res['manual'])) {
            return self::manual($res['manual']);
        }
        $dis = $indicator['disaggregation'] ?? 'none';

        if (array_key_exists('events', $res)) {
            $events = $res['events'];
            if (isset($rule['age_max_months'])) {
                $max = (int) $rule['age_max_months'];
                $events = array_values(array_filter($events, fn ($e) => $e['months'] !== null && $e['months'] <= $max));
            }

            return ['mode' => 'auto', 'value' => count($events), 'by' => self::split($events, $dis), 'hint' => null];
        }
        if ($dis !== 'none') {
            return self::manual('cannot_split');
        }
        if (($indicator['value_type'] ?? 'integer') === 'number') {
            $scale = (int) ($indicator['scale'] ?? 2);

            return ['mode' => 'auto', 'value' => number_format((float) $res['value'], $scale, '.', ''), 'by' => null, 'hint' => null];
        }

        return ['mode' => 'auto', 'value' => (int) round((float) $res['value']), 'by' => null, 'hint' => null];
    }

    private static function manual(string $hint): array
    {
        return ['mode' => 'manual', 'value' => null, 'by' => null, 'hint' => $hint];
    }

    /** Complete breakdown: every cell present, unknowns in x / unknown, cells sum to the count. */
    public static function split(array $events, string $dis): ?array
    {
        if ($dis === 'none') {
            return null;
        }
        $by = array_fill_keys(Catalogue::cells($dis), 0);
        foreach ($events as $e) {
            $s = $e['sex'];
            $band = ClinicIcd10::band($e['months']);
            $k = $dis === 'sex' ? $s : ($dis === 'age' ? $band : $s.'.'.$band);
            $by[$k]++;
        }

        return $by;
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

    /** One event: a person on a day (sex m/f/x, age in months on that day or null). */
    private function event($contactId, $on, $sex = null, $months = false): array
    {
        $p = $contactId ? ($this->people[$contactId] ?? null) : null;
        $sex = $sex ?? ($p->sex ?? null);
        $s = $sex === 'M' ? 'm' : ($sex === 'F' ? 'f' : 'x');
        if ($months === false) {
            $months = $p && $p->date_of_birth ? ClinicIcd10::ageMonths($p->date_of_birth, $on) : null;
        }

        return ['contact' => $contactId, 'on' => $on, 'sex' => $s, 'months' => $months];
    }

    private function events($rows, string $contactCol, string $dateCol): array
    {
        $this->loadPeople(collect($rows)->pluck($contactCol)->all());

        return collect($rows)->map(fn ($r) => $this->event($r->$contactCol, $r->$dateCol))->values()->all();
    }

    // ------------------------------------------------------------------ rules

    private function rule_consultations(array $r): array
    {
        $rows = DB::table('consultations as co')->where('co.business_id', $this->b)->whereNull('co.deleted_at')->where('co.status', 'final')
            ->whereBetween('co.created_at', [$this->from, $this->to])
            ->select('co.id', 'co.contact_id', 'co.created_at',
                DB::raw('(SELECT MIN(x.id) FROM consultations x WHERE x.contact_id = co.contact_id AND x.business_id = co.business_id AND x.deleted_at IS NULL) as first_id'))
            ->get();
        if (($r['case'] ?? 'all') === 'new') {
            $rows = $rows->filter(fn ($c) => (int) $c->first_id === (int) $c->id);
        }

        return ['events' => $this->events($rows, 'contact_id', 'created_at')];
    }

    private function rule_diagnosis(array $r): array
    {
        $prefixes = array_values(array_filter(array_map(fn ($p) => strtoupper(trim((string) $p)), (array) ($r['icd10_prefixes'] ?? []))));
        if (! $prefixes || ! Schema::hasTable('consultation_diagnoses')) {
            return ['manual' => 'rule_unknown'];
        }
        $q = DB::table('consultation_diagnoses as d')->join('consultations as co', 'co.id', '=', 'd.consultation_id')
            ->where('d.business_id', $this->b)->whereNull('co.deleted_at')->where('co.status', 'final')
            ->whereBetween('d.diagnosed_at', [$this->from, $this->to])
            ->where(function ($q) use ($prefixes) {
                foreach ($prefixes as $p) {
                    $q->orWhere('d.code', 'like', str_replace(['%', '_'], ['\%', '\_'], $p).'%');
                }
            });
        if (($r['case'] ?? 'all') === 'new') {
            $q->where('d.is_new_case', 1);
        }
        if (($r['certainty'] ?? 'any') === 'confirmed') {
            $q->where('d.certainty', 'confirmed');
        }
        // One case per consultation, even if two matching codes were written.
        $rows = $q->select('d.consultation_id', DB::raw('MIN(d.contact_id) as contact_id'), DB::raw('MIN(d.diagnosed_at) as diagnosed_at'))
            ->groupBy('d.consultation_id')->get();

        return ['events' => $this->events($rows, 'contact_id', 'diagnosed_at')];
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

    private function rule_lab_tests(array $r): array
    {
        $tests = DB::table('health_indicator_mappings')->where('business_id', $this->b)->where('kind', 'lab_test')
            ->where('tag', (string) ($r['test_tag'] ?? ''))->pluck('ref_id')->all();
        if (! $tests) {
            return ['manual' => 'map_tests'];
        }
        $rows = DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')
            ->where('r.business_id', $this->b)->whereIn('l.lab_test_id', $tests)
            ->whereNotNull('l.resulted_at')->whereBetween('l.resulted_at', [$this->from, $this->to])
            ->get(['r.contact_id', 'l.resulted_at', 'l.result_value', 'l.result_flag']);
        if (($r['result'] ?? 'any') === 'positive') {
            $rows = $rows->filter(fn ($l) => self::isPositive($l->result_value, $l->result_flag));
        }

        return ['events' => $this->events($rows, 'contact_id', 'resulted_at')];
    }

    /** Same reading as the MINSANTE report: positive / + / parasites seen, and not "negative" or "absent". */
    public static function isPositive($value, $flag): bool
    {
        $v = (string) $value;

        return (bool) preg_match('/pos|\+|trophoz|present|présent|reactive|réactif/iu', $v.' '.(string) $flag)
            && ! preg_match('/neg|nég|absent|non[- ]?r[ée]acti/iu', $v);
    }

    private function rule_admissions(array $r): array
    {
        $rows = DB::table('admissions')->where('business_id', $this->b)->whereNull('deleted_at')
            ->whereBetween('admission_date', [$this->from, $this->to])->get(['contact_id', 'admission_date']);

        return ['events' => $this->events($rows, 'contact_id', 'admission_date')];
    }

    private function bedDays(): ?int
    {
        if (! Schema::hasTable('admission_bed_days')) {
            return null;
        }

        return DB::table('admission_bed_days')->where('business_id', $this->b)->whereBetween('day_key', [$this->d1, $this->d2])->count();
    }

    private function rule_bed_days(array $r): array
    {
        $n = $this->bedDays();

        return $n === null ? ['manual' => 'not_tracked'] : ['value' => $n];
    }

    private function rule_bed_occupancy(array $r): array
    {
        $beds = Schema::hasTable('beds') ? DB::table('beds as bd')->join('wards as w', 'w.id', '=', 'bd.ward_id')->where('bd.business_id', $this->b)
            ->whereNull('w.deleted_at')->where('w.is_active', 1)->where('bd.status', '!=', 'maintenance')->count() : 0;
        $days = $this->bedDays();
        if (! $beds || $days === null) {
            return ['manual' => 'not_tracked'];
        }
        $inMonth = Carbon::parse($this->d1)->daysInMonth;

        return ['value' => round($days * 100 / ($beds * $inMonth), 4)];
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

    private function deliveries()
    {
        return Schema::hasTable('delivery_records') ? DB::table('delivery_records')->where('business_id', $this->b)->whereNull('deleted_at')
            ->whereBetween('delivery_date', [$this->from, $this->to]) : null;
    }

    private function rule_deliveries(array $r): array
    {
        $q = $this->deliveries();
        if (! $q) {
            return ['manual' => 'not_tracked'];
        }
        if (($r['type'] ?? 'any') !== 'any') {
            $q->where('delivery_type', $r['type']);
        }

        return ['events' => $this->events($q->get(['mother_contact_id', 'delivery_date']), 'mother_contact_id', 'delivery_date')];
    }

    /** Each delivery record is one baby. The maternity register has no "born dead" field yet, so every delivery counts as a live birth. */
    private function rule_live_births(array $r): array
    {
        $q = $this->deliveries();
        if (! $q) {
            return ['manual' => 'not_tracked'];
        }

        return ['events' => $q->get(['baby_sex', 'delivery_date'])
            ->map(fn ($d) => $this->event(null, $d->delivery_date, $d->baby_sex, 0))->values()->all()];
    }

    private function rule_low_birth_weight(array $r): array
    {
        $q = $this->deliveries();
        if (! $q) {
            return ['manual' => 'not_tracked'];
        }

        return ['events' => $q->whereNotNull('baby_weight')->where('baby_weight', '>', 0)->where('baby_weight', '<', 2.5)->get(['baby_sex', 'delivery_date'])
            ->map(fn ($d) => $this->event(null, $d->delivery_date, $d->baby_sex, 0))->values()->all()];
    }

    private function rule_stillbirths(array $r): array
    {
        return ['manual' => 'not_tracked'];
    }

    private function rule_antenatal_visits(array $r): array
    {
        if (! Schema::hasTable('antenatal_visits')) {
            return ['manual' => 'not_tracked'];
        }
        $q = DB::table('antenatal_visits as av')->join('antenatal_records as ar', 'ar.id', '=', 'av.antenatal_record_id')
            ->where('ar.business_id', $this->b)->whereBetween('av.visit_date', [$this->d1, $this->d2]);
        $visit = $r['visit'] ?? 'all';
        if ($visit === 'first') {
            $q->where('av.visit_number', 1);
        } elseif ($visit === 'fourth_plus') {
            $q->where('av.visit_number', '>=', 4);
        }

        return ['events' => $this->events($q->get(['ar.contact_id', 'av.visit_date']), 'contact_id', 'visit_date')];
    }

    /**
     * Deaths in the facility: died in a bed, or a hospital death in the morgue register, each person once
     * (as the monthly health activity). Groups: under 5, newborn (first 28 days), maternal (a mother who died
     * within 42 days of giving birth here).
     */
    private function rule_deaths(array $r): array
    {
        $died = DB::table('admissions')->where('business_id', $this->b)->whereNull('deleted_at')->where('discharge_outcome', 'died')
            ->whereBetween('discharge_date', [$this->from, $this->to])->get(['contact_id', 'discharge_date as on']);
        $morgue = Schema::hasTable('morgue_records')
            ? DB::table('morgue_records')->where('business_id', $this->b)->whereNull('deleted_at')->where('source', 'hospital')
                ->whereBetween('date_of_death', [$this->d1, $this->d2])->get(['contact_id', 'date_of_death as on', 'deceased_sex', 'deceased_age'])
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
                $sex = in_array($m->deceased_sex, ['M', 'F'], true) ? $m->deceased_sex : (in_array(strtolower((string) $m->deceased_sex), ['male', 'm'], true) ? 'M' : (in_array(strtolower((string) $m->deceased_sex), ['female', 'f'], true) ? 'F' : null));
                $months = is_numeric($m->deceased_age) ? (int) $m->deceased_age * 12 : null;
                $events[] = $this->event(null, $m->on, $sex, $months);
            }
        }
        $events = array_values($events);

        $group = $r['group'] ?? 'all';
        if ($group === 'under5') {
            $events = array_values(array_filter($events, fn ($e) => $e['months'] !== null && $e['months'] < 60));
        } elseif ($group === 'neonatal') {
            $events = array_values(array_filter($events, function ($e) {
                $p = $e['contact'] ? ($this->people[$e['contact']] ?? null) : null;

                return $p && $p->date_of_birth && Carbon::parse($p->date_of_birth)->diffInDays(Carbon::parse($e['on'])) < 28;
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

    /**
     * Active staff (no supplier support accounts) by category: each role is put in a category by the hospital
     * (Health indicators, Matching). "other" = staff whose role is in no other category.
     */
    private function rule_staff(array $r): array
    {
        $cat = (string) ($r['category'] ?? '');
        $map = DB::table('health_indicator_mappings')->where('business_id', $this->b)->where('kind', 'staff_role')->pluck('tag', 'ref_id');
        if ($map->isEmpty()) {
            return ['manual' => 'map_roles'];
        }
        $excluded = array_map('strtolower', (array) config('edutrustpay.staff_excluded_prefixes', []));
        $users = DB::table('users')->where('business_id', $this->b)->whereNull('deleted_at')->where('user_type', 'user')->where('status', 'active')
            ->get(['id', 'username'])
            ->reject(fn ($u) => collect($excluded)->contains(fn ($p) => $p !== '' && str_starts_with(strtolower((string) $u->username), $p)));
        $roles = DB::table('model_has_roles')->where('model_type', 'App\\User')->whereIn('model_id', $users->pluck('id'))->get(['model_id', 'role_id'])->groupBy('model_id');
        $n = 0;
        foreach ($users as $u) {
            $tags = collect($roles[$u->id] ?? [])->map(fn ($x) => $map[$x->role_id] ?? null)->filter()->values();
            $own = $tags->first(fn ($t) => $t !== 'other') ?? 'other';
            if ($own === $cat) {
                $n++;
            }
        }

        return ['value' => $n];
    }
}
