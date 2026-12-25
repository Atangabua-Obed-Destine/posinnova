<?php

namespace App\Analytics\Dashboards;

use App\Analytics\Period;
use App\Utils\BusinessReminders;
use App\Utils\ClinicReports;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * "How the hospital is doing": the director's dashboard. Patients seen, admissions, beds, length of stay, deaths,
 * deliveries, waiting, the patient's journey (Sankey), diagnoses (ICD-10), lab, money by service and who pays, the
 * doctors' work, who the patients are (age and sex), what needs attention. The figures follow the clinic reports and
 * the monthly health indicators (same tables, same rules); the branch filter applies to visits and wards.
 */
class Hospital extends Dashboard
{
    const KEY = 'hospital';

    const ICON = 'fa-hospital';

    public static function available($user, $business_id)
    {
        if (! $user) {
            return false;
        }
        $mods = (array) (session('business.enabled_modules') ?: (json_decode((string) DB::table('business')->where('id', $business_id)->value('enabled_modules'), true) ?: []));
        if (! in_array('hospital', $mods, true)) {
            return false;
        }

        return $user->can('hospital_report.dashboard') || $user->can('clinic_report.all_doctors') || $user->can('clinic_report.finance');
    }

    protected function money()
    {
        return $this->user->can('clinic_report.finance') || $this->user->can('hospital_report.revenue') || $this->user->can('profit_loss_report.view');
    }

    public function build(Period $p)
    {
        $hourly = $p->by === 'hour';
        $now = $this->figures($p->start, $p->end);
        $then = $p->cstart ? $this->figures($p->cstart, $p->cend) : null;
        $q = ['from' => $p->start->format('Y-m-d'), 'to' => $p->end->format('Y-m-d')];
        $rep = fn ($key) => url('clinic/reports/' . $key) . '?' . http_build_query($q);
        $out = [];

        $visits = $this->perDay('visits', 'checked_in_at', $p->start, $p->end, $hourly, fn ($w) => $this->visitScope($w)->where('type', '!=', 'emergency'));
        $emerg = $this->perDay('visits', 'checked_in_at', $p->start, $p->end, $hourly, fn ($w) => $this->visitScope($w)->where('type', 'emergency'));
        $adm = $this->perDay('admissions', 'admission_date', $p->start, $p->end, $hourly, fn ($w) => $w->whereNull('deleted_at'));
        $all = [];
        foreach ([$visits, $emerg] as $set) {
            foreach ($set as $k => $v) {
                $all[$k] = ($all[$k] ?? 0) + $v;
            }
        }

        $items = [
            $this->kpi('h_patients', $now['visits'], $then['visits'] ?? null, 'int', 'up', $p->fold($all), $rep('attendance'),
                __('dash.h_patients_note', ['new' => $now['new'], 'em' => $now['emergencies']])),
            $this->kpi('h_admissions', $now['admissions'], $then['admissions'] ?? null, 'int', 'up', $p->fold($adm), url('admissions'),
                __('dash.h_in_bed_now', ['n' => $now['in_bed']])),
            $this->kpi('h_occupancy', $now['occupancy'], $then['occupancy'] ?? null, 'pct', 'up', null, url('reports/hospital/ward'),
                trans_choice('dash.h_beds', $now['beds'], ['n' => $now['beds']])),
            $this->kpi('h_stay', $now['stay'], $then['stay'] ?? null, 'days', 'down', null, url('reports/hospital/admissions'),
                trans_choice('dash.h_discharged', $now['discharged'], ['n' => $now['discharged']])),
            $this->kpi('h_deaths', $now['deaths'], $then['deaths'] ?? null, 'int', 'down', null, url('reports/hospital/mortality'),
                $now['discharged'] ? __('dash.h_death_rate', ['pct' => number_format($now['deaths'] * 100 / max(1, $now['discharged'] + $now['deaths_morgue_only']), 1)]) : null),
            $this->kpi('h_deliveries', $now['deliveries'], $then['deliveries'] ?? null, 'int', 'up', null, url('deliveries'),
                $now['deliveries'] ? __('dash.h_cs_rate', ['pct' => number_format($now['cs'] * 100 / max(1, $now['deliveries']), 0)]) : null),
            $this->kpi('h_wait', $now['wait'], $then['wait'] ?? null, 'minutes', 'down', null, $rep('waiting'),
                $now['consult'] !== null ? __('dash.h_consult_time', ['n' => $now['consult']]) : null),
        ];
        if ($this->money()) {
            $items[] = $this->kpi('h_billed', $now['billed'], $then['billed'] ?? null, 'money', 'up', null, $rep('income'),
                $now['billed'] > 0 ? __('dash.h_insurers_share', ['pct' => number_format($now['insurers'] * 100 / $now['billed'], 0)]) : null);
        } else {
            $items[] = $this->kpi('h_lab', $now['lab'], $then['lab'] ?? null, 'int', 'up', null, $rep('lab'));
        }
        $out[] = ['id' => 'kpis', 'type' => 'kpis', 'size' => 4, 'items' => $items];

        // patients over time
        $buckets = $p->buckets();
        $series = [
            ['name' => __('dash.s_outpatients'), 'type' => 'bar', 'data' => $p->fold($visits), 'color' => '#0f766e', 'stack' => 'v'],
            ['name' => __('dash.s_emergencies'), 'type' => 'bar', 'data' => $p->fold($emerg), 'color' => '#d92d20', 'stack' => 'v'],
            ['name' => __('dash.s_admissions'), 'type' => 'line', 'data' => $p->fold($adm), 'color' => '#7c3aed'],
        ];
        if ($p->cstart) {
            $cv = $this->perDay('visits', 'checked_in_at', $p->cstart, $p->cend, $hourly, fn ($w) => $this->visitScope($w));
            $series[] = ['name' => __('dash.s_patients_then', ['dates' => $p->compareLabel()]), 'type' => 'line', 'dashed' => true,
                'data' => array_slice($p->fold($cv, true), 0, count($buckets)), 'color' => '#c2410c'];
        }
        $out[] = ['id' => 'h_trend', 'type' => 'combo', 'size' => 3, 'title' => __('dash.w_h_trend'), 'sub' => __('dash.by_' . $p->by), 'format' => 'int',
            'x' => array_column($buckets, 'label'), 'series' => $series,
            'drill' => $hourly ? null : array_map(fn ($b) => url('clinic/reports/attendance') . '?' . http_build_query(['from' => $b['from']->format('Y-m-d'), 'to' => $b['to']->format('Y-m-d')]), $buckets)];

        // outcomes of the stays
        $out[] = $this->outcomes($p);

        // the patient's journey
        $out[] = $this->journey($p);

        // diagnoses
        $out[] = $this->diagnoses($p, $rep('diagnoses'));

        // waiting
        $out[] = $this->waiting($p, $rep('waiting'));

        // beds by ward
        if ($w = $this->wards($p)) {
            $out[] = $w;
        }

        // money: by service, who pays
        if ($this->money() && $now['income']) {
            $rows = $now['income']['services'];
            $out[] = ['id' => 'h_services', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_h_services'), 'format' => 'money', 'link' => $rep('income'),
                'items' => array_map(fn ($r) => ['name' => $r['service'], 'value' => round($r['total'], 2)], $rows)];
            $pay = [['name' => __('dash.h_payer_patients'), 'value' => round($now['patients_paid'], 2)], ['name' => __('dash.h_payer_insurers'), 'value' => round($now['insurers'], 2)]];
            $out[] = ['id' => 'h_payers', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_h_payers'), 'format' => 'money', 'link' => $rep('insurers'),
                'items' => array_values(array_filter($pay, fn ($x) => $x['value'] > 0))];
        }

        // doctors' work
        if ($d = $this->doctors($p, $now)) {
            $out[] = $d;
        }

        // lab
        $out[] = $this->lab($p, $rep('lab'));

        // who the patients are
        $out[] = $this->pyramid($p);

        // maternity
        if ($now['deliveries'] || ($then['deliveries'] ?? 0)) {
            $out[] = ['id' => 'h_maternity', 'type' => 'hbars', 'size' => 1, 'title' => __('dash.w_h_maternity'), 'format' => 'int', 'link' => url('deliveries'),
                'items' => [['name' => __('dash.h_m_deliveries'), 'value' => $now['deliveries'], 'color' => '#0f766e'],
                    ['name' => __('dash.h_m_live'), 'value' => $now['live'], 'color' => '#12b76a'],
                    ['name' => __('dash.h_m_cs'), 'value' => $now['cs'], 'color' => '#2563eb'],
                    ['name' => __('dash.h_m_still'), 'value' => $now['still'], 'color' => '#b42318'],
                    ['name' => __('dash.h_m_lbw'), 'value' => $now['lbw'], 'color' => '#f79009']]];
        }

        $out[] = $this->attention();

        $order = ['kpis', 'h_trend', 'h_outcomes', 'h_journey', 'h_diagnoses', 'h_wait', 'h_wards', 'h_services', 'h_payers', 'h_doctors', 'h_lab', 'h_pyramid', 'h_maternity', 'attention'];
        usort($out, fn ($a, $b) => array_search($a['id'], $order) <=> array_search($b['id'], $order));

        return $out;
    }

    // ------------------------------------------------------------------ scalar figures for one span

    protected function visitScope($q, $alias = '')
    {
        $a = $alias ? $alias . '.' : '';
        $q->where($a . 'business_id', $this->bid)->whereNull($a . 'deleted_at')->whereNotIn($a . 'queue_status', ['cancelled', 'no_show'])->where($a . 'status', '!=', 'cancelled');
        if ($this->location_id) {
            $q->where($a . 'location_id', $this->location_id);
        }

        return $q;
    }

    /** SQL: a visit whose time with the doctor is a consultation's (a patient here for a procedure only is not one). */
    private function consulted(): string
    {
        return Schema::hasColumn('visits', 'purpose') ? "seen_at IS NOT NULL AND (purpose IS NULL OR purpose <> 'procedure')" : 'seen_at IS NOT NULL';
    }

    protected function figures(Carbon $s, Carbon $e)
    {
        $from = $s->copy()->startOfDay()->toDateTimeString();
        $to = $e->copy()->endOfDay()->toDateTimeString();
        $d1 = $s->toDateString();
        $d2 = $e->toDateString();
        $f = [];

        $v = $this->visitScope(DB::table('visits'))->whereBetween('checked_in_at', [$from, $to]);
        $f['visits'] = (clone $v)->count();
        $f['emergencies'] = (clone $v)->where('type', 'emergency')->count();
        $f['new'] = (int) DB::table('visits as v')->where('v.business_id', $this->bid)->whereNull('v.deleted_at')->whereBetween('v.checked_in_at', [$from, $to])
            ->whereNotExists(fn ($x) => $x->from('visits as o')->whereColumn('o.contact_id', 'v.contact_id')->where('o.business_id', $this->bid)->whereNull('o.deleted_at')
                ->where('o.checked_in_at', '<', $from))
            ->when($this->location_id, fn ($w) => $w->where('v.location_id', $this->location_id))
            ->distinct()->count('v.contact_id');
        $waits = (clone $v)->whereNotNull('called_at')
            ->selectRaw('AVG(GREATEST(TIMESTAMPDIFF(MINUTE, checked_in_at, called_at), 0)) w, AVG(CASE WHEN '.$this->consulted().' THEN GREATEST(TIMESTAMPDIFF(MINUTE, called_at, seen_at), 0) END) c')->first();
        $f['wait'] = $waits && $waits->w !== null ? round((float) $waits->w) : null;
        $f['consult'] = $waits && $waits->c !== null ? (int) round((float) $waits->c) : null;

        $a = DB::table('admissions')->where('business_id', $this->bid)->whereNull('deleted_at');
        $f['admissions'] = (clone $a)->whereBetween('admission_date', [$from, $to])->count();
        $f['in_bed'] = (clone $a)->where('status', 'active')->count();
        $dis = (clone $a)->whereNotNull('discharge_date')->whereBetween('discharge_date', [$from, $to])->get(['admission_date', 'discharge_date', 'discharge_outcome']);
        $f['discharged'] = $dis->count();
        $f['stay'] = $dis->count() ? round($dis->avg(fn ($x) => max(1, Carbon::parse($x->admission_date)->startOfDay()->diffInDays(Carbon::parse($x->discharge_date)->startOfDay()))), 1) : null;
        $died = $dis->where('discharge_outcome', 'died')->count();
        $morgue = Schema::hasTable('morgue_records') ? DB::table('morgue_records')->where('business_id', $this->bid)->whereNull('deleted_at')->where('source', 'hospital')
            ->whereBetween('date_of_death', [$from, $to])
            ->whereNotExists(fn ($x) => $x->from('admissions as ad')->whereColumn('ad.contact_id', 'morgue_records.contact_id')->where('ad.business_id', $this->bid)
                ->whereNull('ad.deleted_at')->where('ad.discharge_outcome', 'died')->whereBetween('ad.discharge_date', [$from, $to]))->count() : 0;
        $f['deaths'] = $died + $morgue;
        $f['deaths_morgue_only'] = $morgue;

        $beds = $this->beds();
        $f['beds'] = $beds;
        $days = $s->diffInDays($e) + 1;
        $bd = Schema::hasTable('admission_bed_days') ? DB::table('admission_bed_days as bd')->where('bd.business_id', $this->bid)->whereBetween('bd.day_key', [$d1, $d2])
            ->when($this->location_id, fn ($w) => $w->join('wards as w', 'w.id', '=', 'bd.ward_id')->where('w.location_id', $this->location_id))->count() : 0;
        $f['occupancy'] = $beds ? round($bd * 100 / ($beds * $days), 1) : null;

        $f['deliveries'] = $f['cs'] = $f['live'] = $f['still'] = $f['lbw'] = 0;
        if (Schema::hasTable('delivery_records')) {
            $dr = DB::table('delivery_records')->where('business_id', $this->bid)->whereNull('deleted_at')->whereBetween('delivery_date', [$from, $to]);
            if (Schema::hasColumn('delivery_records', 'voided_at')) {
                $dr->whereNull('voided_at');
            }
            $rows = $dr->get(['mother_contact_id', 'delivery_date', 'delivery_type', 'baby_outcome', 'baby_weight']);
            $mothers = $rows->groupBy(fn ($r) => $r->mother_contact_id . '|' . substr($r->delivery_date, 0, 10));
            $f['deliveries'] = $mothers->count();
            $f['cs'] = $mothers->filter(fn ($g) => $g->contains('delivery_type', 'cs'))->count();
            $f['live'] = $rows->where('baby_outcome', 'alive')->count();
            $f['still'] = $rows->whereIn('baby_outcome', ['stillbirth_fresh', 'stillbirth_macerated'])->count();
            $f['lbw'] = $rows->where('baby_outcome', 'alive')->filter(fn ($r) => $r->baby_weight > 0 && $r->baby_weight < 2.5)->count();
        }

        $f['lab'] = DB::table('lab_requests')->where('business_id', $this->bid)->whereNull('deleted_at')->whereBetween('requested_at', [$from, $to])->count();

        $f['billed'] = $f['insurers'] = $f['patients_paid'] = 0;
        $f['income'] = null;
        if ($this->money()) {
            try {
                $inc = ClinicReports::income($this->bid, ['from' => $s->copy(), 'to' => $e->copy(), 'doctor_id' => null, 'q' => '']);
                $tables = collect($inc['tables'])->keyBy('id');
                $svc = $tables['services']['rows'] ?? [];
                $f['income'] = ['services' => $svc, 'doctors' => $tables['doctors']['rows'] ?? []];
                $f['billed'] = array_sum(array_column($svc, 'total'));
                $f['insurers'] = array_sum(array_column($svc, 'insurers'));
                $f['patients_paid'] = array_sum(array_column($svc, 'patients'));
            } catch (\Throwable $ex) {
                \Illuminate\Support\Facades\Log::warning('Hospital dashboard: income failed', ['error' => $ex->getMessage()]);
            }
        }

        return $f;
    }

    protected function beds()
    {
        if (! Schema::hasTable('beds')) {
            return 0;
        }

        return DB::table('beds as bd')->join('wards as w', 'w.id', '=', 'bd.ward_id')->where('bd.business_id', $this->bid)
            ->whereNull('w.deleted_at')->where('w.is_active', 1)->where('bd.status', '!=', 'maintenance')
            ->when($this->location_id, fn ($q) => $q->where('w.location_id', $this->location_id))->count();
    }

    /** date (or date hour) => count */
    protected function perDay($table, $col, Carbon $s, Carbon $e, $hourly, callable $scope)
    {
        $q = DB::table($table)->whereBetween($col, [$s->copy()->startOfDay()->toDateTimeString(), $e->copy()->endOfDay()->toDateTimeString()]);
        if ($table !== 'visits') {
            $q->where('business_id', $this->bid);
        }
        $scope($q);
        $fmt = $hourly ? '%Y-%m-%d %H' : '%Y-%m-%d';

        return $q->groupBy('k')->selectRaw("DATE_FORMAT($col, '$fmt') as k, COUNT(*) as n")->pluck('n', 'k')->map(fn ($n) => (int) $n)->all();
    }

    // ------------------------------------------------------------------ widgets

    protected function outcomes(Period $p)
    {
        $rows = DB::table('admissions')->where('business_id', $this->bid)->whereNull('deleted_at')->whereNotNull('discharge_date')
            ->whereBetween('discharge_date', [$p->start->copy()->startOfDay(), $p->end->copy()->endOfDay()])
            ->groupBy('discharge_outcome')->selectRaw('discharge_outcome o, COUNT(*) n')->pluck('n', 'o')->all();
        $colors = ['recovered' => '#12b76a', 'improved' => '#0f766e', 'referred' => '#2563eb', 'against_advice' => '#f79009', 'absconded' => '#ea580c', 'died' => '#b42318', '' => '#98a2b3'];
        $items = [];
        foreach ($colors as $k => $c) {
            $n = (int) ($rows[$k] ?? ($k === '' ? ($rows[null] ?? 0) : 0));
            if ($n) {
                $items[] = ['name' => __('dash.out_' . ($k ?: 'unknown')), 'value' => $n, 'color' => $c];
            }
        }

        return ['id' => 'h_outcomes', 'type' => 'donut', 'size' => 1, 'title' => __('dash.w_h_outcomes'), 'format' => 'int', 'items' => $items,
            'link' => url('reports/hospital/admissions'), 'total_label' => __('dash.h_discharges')];
    }

    /** Sankey: arrived (outpatient / emergency) -> seen by a doctor or not -> admitted / referred / home -> how the stay ended. */
    protected function journey(Period $p)
    {
        $from = $p->start->copy()->startOfDay()->toDateTimeString();
        $to = $p->end->copy()->endOfDay()->toDateTimeString();
        $q = DB::table('visits as v')->where('v.business_id', $this->bid)->whereNull('v.deleted_at')->where('v.queue_status', '!=', 'cancelled')->where('v.status', '!=', 'cancelled')
            ->whereBetween('v.checked_in_at', [$from, $to])
            ->when($this->location_id, fn ($w) => $w->where('v.location_id', $this->location_id))
            ->leftJoin(DB::raw('(SELECT visit_id, MAX(CASE WHEN referral_to IS NOT NULL AND referral_to <> \'\' THEN 1 ELSE 0 END) ref FROM consultations WHERE business_id = ' . (int) $this->bid . ' AND deleted_at IS NULL GROUP BY visit_id) co'), 'co.visit_id', '=', 'v.id')
            ->leftJoin(DB::raw('(SELECT visit_id, MAX(id) id FROM admissions WHERE business_id = ' . (int) $this->bid . ' AND deleted_at IS NULL GROUP BY visit_id) ax'), 'ax.visit_id', '=', 'v.id')
            ->leftJoin('admissions as a', 'a.id', '=', 'ax.id')
            ->selectRaw("CASE WHEN v.type = 'emergency' THEN 'em' ELSE 'op' END src, co.visit_id IS NOT NULL seen, COALESCE(co.ref, 0) ref,
                a.id IS NOT NULL adm, a.status ast, a.discharge_outcome o, v.queue_status qs, COUNT(*) n")
            ->groupBy('src', 'seen', 'ref', 'adm', 'ast', 'o', 'qs');
        if (Schema::hasTable('clinic_documents') && Schema::hasColumn('clinic_documents', 'visit_id')) {
            // a referral letter written for the visit also counts as referred
            $q->leftJoin(DB::raw("(SELECT visit_id, 1 doc FROM clinic_documents WHERE business_id = " . (int) $this->bid . " AND type = 'referral' AND voided_at IS NULL AND visit_id IS NOT NULL GROUP BY visit_id) rd"), 'rd.visit_id', '=', 'v.id')
                ->selectRaw('COALESCE(rd.doc, 0) refdoc')->groupBy('refdoc');
        }
        if (\App\Utils\ClinicProcedures::available()) {
            // here for a procedure only: seen when it was done
            $q->leftJoin(DB::raw('(SELECT visit_id, 1 pdone FROM patient_procedures WHERE business_id = ' . (int) $this->bid . ' AND done_at IS NOT NULL AND struck_at IS NULL AND visit_id IS NOT NULL GROUP BY visit_id) pr'), 'pr.visit_id', '=', 'v.id')
                ->selectRaw('COALESCE(pr.pdone, 0) proc')->groupBy('proc');
        }
        $rows = $q->get();
        $N = fn ($k) => __('dash.j_' . $k);
        $links = [];
        $add = function ($a, $b, $n) use (&$links, $N) {
            if ($n <= 0) {
                return;
            }
            $key = $a . '>' . $b;
            $links[$key] = ['source' => $N($a), 'target' => $N($b), 'value' => ($links[$key]['value'] ?? 0) + $n];
        };
        foreach ($rows as $r) {
            $n = (int) $r->n;
            $src = $r->src === 'em' ? 'emergency' : 'outpatient';
            $mid = $r->seen || ! empty($r->proc) ? 'seen' : ($r->qs === 'no_show' ? 'left' : ($r->adm ? null : 'not_seen'));
            if ($mid) {
                $add($src, $mid, $n);
            }
            $from_node = $mid ?: $src;
            if ($mid === 'left' || $mid === 'not_seen') {
                continue;
            }
            if ($r->adm) {
                $add($from_node, 'admitted', $n);
                $o = $r->ast === 'active' ? 'still_in' : match ($r->o) {
                    'recovered', 'improved' => 'discharged', 'died' => 'died', 'referred' => 'adm_referred', 'against_advice', 'absconded' => 'left_advice', default => 'discharged'
                };
                $add('admitted', $o, $n);
            } elseif ($r->ref || ! empty($r->refdoc)) {
                $add($from_node, 'referred', $n);
            } else {
                $add($from_node, 'home', $n);
            }
        }
        // admitted straight onto a ward (no visit in these dates): their own way in
        $direct = DB::table('admissions as a')->where('a.business_id', $this->bid)->whereNull('a.deleted_at')->whereBetween('a.admission_date', [$from, $to])
            ->where(fn ($w) => $w->whereNull('a.visit_id')->orWhereNotExists(fn ($x) => $x->from('visits as v')->whereColumn('v.id', 'a.visit_id')
                ->where('v.queue_status', '!=', 'cancelled')->where('v.status', '!=', 'cancelled')->whereBetween('v.checked_in_at', [$from, $to])))
            ->when($this->location_id, fn ($w) => $w->join('wards as wd', 'wd.id', '=', 'a.ward_id')->where('wd.location_id', $this->location_id))
            ->groupBy('a.status', 'a.discharge_outcome')->selectRaw('a.status ast, a.discharge_outcome o, COUNT(*) n')->get();
        foreach ($direct as $r) {
            $n = (int) $r->n;
            $add('direct', 'admitted', $n);
            $o = $r->ast === 'active' ? 'still_in' : match ($r->o) {
                'died' => 'died', 'referred' => 'adm_referred', 'against_advice', 'absconded' => 'left_advice', default => 'discharged'
            };
            $add('admitted', $o, $n);
        }
        $colors = ['outpatient' => '#0f766e', 'emergency' => '#d92d20', 'direct' => '#ca8a04', 'seen' => '#2563eb', 'left' => '#98a2b3', 'not_seen' => '#98a2b3', 'admitted' => '#7c3aed',
            'referred' => '#0891b2', 'home' => '#12b76a', 'discharged' => '#12b76a', 'died' => '#b42318', 'adm_referred' => '#0891b2', 'left_advice' => '#f79009', 'still_in' => '#ca8a04'];
        $used = [];
        foreach ($links as $l) {
            $used[$l['source']] = true;
            $used[$l['target']] = true;
        }
        $nodes = [];
        foreach ($colors as $k => $c) {
            if (isset($used[$N($k)])) {
                $nodes[] = ['name' => $N($k), 'color' => $c];
            }
        }

        return ['id' => 'h_journey', 'type' => 'sankey', 'size' => 4, 'title' => __('dash.w_h_journey'), 'sub' => __('dash.h_journey_sub'), 'format' => 'int',
            'nodes' => $nodes, 'links' => array_values($links)];
    }

    protected function diagnoses(Period $p, $link)
    {
        $from = $p->start->copy()->startOfDay()->toDateTimeString();
        $to = $p->end->copy()->endOfDay()->toDateTimeString();
        $items = [];
        if (Schema::hasTable('consultation_diagnoses')) {
            $rows = DB::table('consultation_diagnoses as cd')->where('cd.business_id', $this->bid)->whereBetween('cd.diagnosed_at', [$from, $to])
                ->groupBy('cd.code')->selectRaw('cd.code, MAX(cd.title) title, COUNT(*) n, SUM(cd.is_new_case) nw, COUNT(DISTINCT cd.contact_id) pts')
                ->orderByDesc('n')->limit(10)->get();
            foreach ($rows as $r) {
                $items[] = ['name' => $r->code . ' ' . $r->title, 'value' => (int) $r->n, 'note' => __('dash.h_diag_note', ['new' => (int) $r->nw, 'pts' => (int) $r->pts]),
                    'url' => url('clinic/reports/diagnoses') . '?' . http_build_query(['from' => $p->start->format('Y-m-d'), 'to' => $p->end->format('Y-m-d'), 'q' => $r->title])];
            }
        }
        if (! $items) {
            $rows = DB::table('consultations')->where('business_id', $this->bid)->whereNull('deleted_at')->where('status', 'final')
                ->whereBetween(DB::raw('COALESCE(consulted_at, created_at)'), [$from, $to])->whereNotNull('diagnosis')->where('diagnosis', '!=', '')
                ->pluck('diagnosis');
            $g = [];
            foreach ($rows as $d) {
                $k = ClinicReports::normaliseDiagnosis($d);
                $g[$k] = ['name' => trim($d), 'n' => ($g[$k]['n'] ?? 0) + 1];
            }
            uasort($g, fn ($a, $b) => $b['n'] <=> $a['n']);
            foreach (array_slice($g, 0, 10) as $x) {
                $items[] = ['name' => \Illuminate\Support\Str::limit($x['name'], 60), 'value' => $x['n']];
            }
        }

        return ['id' => 'h_diagnoses', 'type' => 'hbars', 'size' => 2, 'title' => __('dash.w_h_diagnoses'), 'format' => 'int', 'items' => $items, 'link' => $link];
    }

    protected function waiting(Period $p, $link)
    {
        $hourly = $p->by === 'hour';
        $fmt = $hourly ? '%Y-%m-%d %H' : '%Y-%m-%d';
        $rows = $this->visitScope(DB::table('visits'))->whereNotNull('called_at')
            ->whereBetween('checked_in_at', [$p->start->copy()->startOfDay()->toDateTimeString(), $p->end->copy()->endOfDay()->toDateTimeString()])
            ->groupBy('k')->selectRaw("DATE_FORMAT(checked_in_at, '$fmt') k, COUNT(*) n, SUM(GREATEST(TIMESTAMPDIFF(MINUTE, checked_in_at, called_at), 0)) w,
                SUM(CASE WHEN {$this->consulted()} THEN GREATEST(TIMESTAMPDIFF(MINUTE, called_at, seen_at), 0) END) c, SUM({$this->consulted()}) cn")->get();
        $n = $w = $c = $cn = [];
        foreach ($rows as $r) {
            $n[$r->k] = (int) $r->n;
            $w[$r->k] = (float) $r->w;
            $c[$r->k] = (float) $r->c;
            $cn[$r->k] = (int) $r->cn;
        }
        $fn = $p->fold($n);
        $fw = $p->fold($w);
        $fc = $p->fold($c);
        $fcn = $p->fold($cn);
        $avg = fn ($s, $k) => array_map(fn ($x, $y) => $y ? round($x / $y) : 0, $s, $k);

        return ['id' => 'h_wait', 'type' => 'combo', 'size' => 2, 'title' => __('dash.w_h_wait'), 'sub' => __('dash.by_' . $p->by), 'format' => 'minutes', 'link' => $link,
            'x' => array_column($p->buckets(), 'label'),
            'series' => [['name' => __('dash.s_wait'), 'type' => 'bar', 'data' => $avg($fw, $fn), 'color' => '#f79009'],
                ['name' => __('dash.s_consult'), 'type' => 'line', 'data' => $avg($fc, $fcn), 'color' => '#2563eb']]];
    }

    protected function wards(Period $p)
    {
        if (! Schema::hasTable('wards') || ! Schema::hasTable('admission_bed_days')) {
            return null;
        }
        $days = $p->start->diffInDays($p->end) + 1;
        $wards = DB::table('wards as w')->where('w.business_id', $this->bid)->whereNull('w.deleted_at')->where('w.is_active', 1)
            ->when($this->location_id, fn ($q) => $q->where('w.location_id', $this->location_id))
            ->selectRaw("w.id, w.name, (SELECT COUNT(*) FROM beds b WHERE b.ward_id = w.id AND b.status <> 'maintenance') beds,
                (SELECT COUNT(*) FROM admission_bed_days d WHERE d.ward_id = w.id AND d.business_id = w.business_id AND d.day_key BETWEEN ? AND ?) used,
                (SELECT COUNT(*) FROM admissions a WHERE a.ward_id = w.id AND a.status = 'active' AND a.deleted_at IS NULL) now", [$p->start->toDateString(), $p->end->toDateString()])
            ->get();
        $items = [];
        foreach ($wards as $w) {
            if (! $w->beds) {
                continue;
            }
            $pct = round($w->used * 100 / ($w->beds * $days), 1);
            $items[] = ['name' => $w->name, 'value' => $pct, 'note' => __('dash.h_ward_note', ['now' => (int) $w->now, 'beds' => (int) $w->beds]),
                'color' => $pct >= 85 ? '#b42318' : ($pct < 30 ? '#98a2b3' : '#0f766e')];
        }
        usort($items, fn ($a, $b) => $b['value'] <=> $a['value']);
        if (! $items) {
            return null;
        }

        return ['id' => 'h_wards', 'type' => 'hbars', 'size' => 2, 'title' => __('dash.w_h_wards'), 'sub' => __('dash.h_wards_sub'), 'format' => 'pct', 'items' => $items,
            'link' => url('reports/hospital/ward')];
    }

    protected function doctors(Period $p, array $now)
    {
        $rows = $this->visitScope(DB::table('visits as v'), 'v')->whereNotNull('v.doctor_id')
            ->whereBetween('v.checked_in_at', [$p->start->copy()->startOfDay()->toDateTimeString(), $p->end->copy()->endOfDay()->toDateTimeString()])
            ->join('users as u', 'u.id', '=', 'v.doctor_id')
            ->groupBy('v.doctor_id', 'u.surname', 'u.first_name', 'u.last_name')
            ->selectRaw("v.doctor_id, TRIM(CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) name, COUNT(*) n,
                AVG(CASE WHEN v.called_at IS NOT NULL THEN GREATEST(TIMESTAMPDIFF(MINUTE, v.checked_in_at, v.called_at), 0) END) w")
            ->orderByDesc('n')->limit(10)->get();
        if ($rows->isEmpty()) {
            return null;
        }
        $money = [];
        foreach ($now['income']['doctors'] ?? [] as $d) {
            $money[preg_replace('/\s+/', ' ', trim($d['doctor']))] = $d['total'];
        }
        $tu = new \App\Utils\TransactionUtil();

        return ['id' => 'h_doctors', 'type' => 'hbars', 'size' => 2, 'title' => __('dash.w_h_doctors'), 'format' => 'int', 'link' => url('clinic/reports/attendance') . '?' . http_build_query(['from' => $p->start->format('Y-m-d'), 'to' => $p->end->format('Y-m-d')]),
            'items' => $rows->map(function ($r) use ($money, $tu) {
                $name = preg_replace('/\s+/', ' ', $r->name);
                $note = __('dash.h_doc_wait', ['n' => $r->w !== null ? round($r->w) : '—']);
                if ($this->money() && isset($money[$name])) {
                    $note .= ' · ' . __('dash.h_doc_billed', ['amount' => $tu->num_f($money[$name])]);
                }

                return ['name' => $name, 'value' => (int) $r->n, 'note' => $note];
            })->all()];
    }

    protected function lab(Period $p, $link)
    {
        $from = $p->start->copy()->startOfDay()->toDateTimeString();
        $to = $p->end->copy()->endOfDay()->toDateTimeString();
        $rows = DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')
            ->where('r.business_id', $this->bid)->whereNull('r.deleted_at')->whereBetween('r.requested_at', [$from, $to])
            ->groupBy('l.test_name')->selectRaw("l.test_name name, COUNT(*) n, SUM(l.result_flag IN ('critical','high','low')) ab")
            ->orderByDesc('n')->limit(8)->get();
        $tat = DB::table('lab_requests')->where('business_id', $this->bid)->whereNull('deleted_at')->whereBetween('requested_at', [$from, $to])->whereNotNull('resulted_at')
            ->selectRaw('AVG(TIMESTAMPDIFF(MINUTE, requested_at, resulted_at)) m')->value('m');

        return ['id' => 'h_lab', 'type' => 'hbars', 'size' => 1, 'title' => __('dash.w_h_lab'),
            'sub' => $tat !== null ? __('dash.h_lab_tat', ['h' => number_format($tat / 60, 1)]) : null, 'format' => 'int', 'link' => $link,
            'items' => $rows->map(fn ($r) => ['name' => $r->name, 'value' => (int) $r->n, 'note' => __('dash.h_lab_abnormal', ['n' => (int) $r->ab])])->all()];
    }

    /** Patients seen by age group and sex (each patient once). */
    protected function pyramid(Period $p)
    {
        $rows = $this->visitScope(DB::table('visits as v'), 'v')
            ->whereBetween('v.checked_in_at', [$p->start->copy()->startOfDay()->toDateTimeString(), $p->end->copy()->endOfDay()->toDateTimeString()])
            ->join('contacts as c', 'c.id', '=', 'v.contact_id')->leftJoin('patient_details as pd', 'pd.contact_id', '=', 'v.contact_id')
            ->groupBy('v.contact_id', 'pd.sex', 'pd.date_of_birth', 'c.dob')
            ->selectRaw('v.contact_id, pd.sex, COALESCE(pd.date_of_birth, c.dob) dob')->get();
        $groups = ['0_4', '5_14', '15_24', '25_34', '35_44', '45_54', '55_64', '65'];
        $m = array_fill_keys($groups, 0);
        $f = array_fill_keys($groups, 0);
        $unknown = 0;
        $on = $p->end;
        foreach ($rows as $r) {
            $sex = strtolower((string) $r->sex);
            if (! $r->dob || ! in_array($sex, ['m', 'male', 'f', 'female'], true)) {
                $unknown++;

                continue;
            }
            $age = Carbon::parse($r->dob)->diffInYears($on);
            $g = $age < 5 ? '0_4' : ($age < 15 ? '5_14' : ($age < 25 ? '15_24' : ($age < 35 ? '25_34' : ($age < 45 ? '35_44' : ($age < 55 ? '45_54' : ($age < 65 ? '55_64' : '65'))))));
            if ($sex[0] === 'm') {
                $m[$g]++;
            } else {
                $f[$g]++;
            }
        }

        return ['id' => 'h_pyramid', 'type' => 'pyramid', 'size' => 1, 'title' => __('dash.w_h_pyramid'), 'format' => 'int',
            'sub' => $unknown ? trans_choice('dash.h_unknown_age', $unknown, ['n' => $unknown]) : null,
            'y' => array_map(fn ($g) => __('dash.age_' . $g), $groups),
            'series' => [['name' => __('dash.h_male'), 'data' => array_values($m), 'color' => '#2563eb'], ['name' => __('dash.h_female'), 'data' => array_values($f), 'color' => '#db2777']]];
    }

    /** Hospital things to look at now, then the activity bubble's reminders. */
    protected function attention()
    {
        $items = [];
        $now = Carbon::now();
        $late = DB::table('lab_requests')->where('business_id', $this->bid)->whereNull('deleted_at')->whereIn('status', ['pending', 'sample_collected', 'processing'])
            ->where('requested_at', '<', $now->copy()->subDay())->count();
        if ($late) {
            $items[] = ['text' => trans_choice('dash.att_lab_late', $late, ['n' => $late]), 'sub' => __('dash.att_lab_late_sub'), 'url' => url('lab-requests'), 'level' => $late > 5 ? 'high' : 'mid'];
        }
        $drafts = DB::table('consultations')->where('business_id', $this->bid)->whereNull('deleted_at')->where('status', 'draft')
            ->where('created_at', '<', $now->copy()->subDay())->where('created_at', '>', $now->copy()->subDays(60))->count();
        if ($drafts) {
            $items[] = ['text' => trans_choice('dash.att_drafts', $drafts, ['n' => $drafts]), 'sub' => __('dash.att_drafts_sub'), 'url' => url('consultations'), 'level' => 'mid'];
        }
        $long = DB::table('admissions')->where('business_id', $this->bid)->whereNull('deleted_at')->where('status', 'active')->where('admission_date', '<', $now->copy()->subDays(14))->count();
        if ($long) {
            $items[] = ['text' => trans_choice('dash.att_long_stay', $long, ['n' => $long]), 'sub' => __('dash.att_long_stay_sub'), 'url' => url('admissions'), 'level' => 'mid'];
        }
        $nodx = DB::table('consultations as co')->where('co.business_id', $this->bid)->whereNull('co.deleted_at')->where('co.status', 'final')
            ->where('co.created_at', '>', $now->copy()->subDays(30))->where(fn ($w) => $w->whereNull('co.diagnosis')->orWhere('co.diagnosis', ''))
            ->when(Schema::hasTable('consultation_diagnoses'), fn ($q) => $q->whereNotExists(fn ($x) => $x->from('consultation_diagnoses as cd')->whereColumn('cd.consultation_id', 'co.id')))
            ->count();
        if ($nodx) {
            $items[] = ['text' => trans_choice('dash.att_no_diagnosis', $nodx, ['n' => $nodx]), 'sub' => __('dash.att_no_diagnosis_sub'),
                'url' => url('clinic/reports/diagnoses'), 'level' => 'low'];
        }
        $undisp = DB::table('consultation_prescriptions as rx')->join('consultations as co', 'co.id', '=', 'rx.consultation_id')
            ->where('co.business_id', $this->bid)->whereNull('co.deleted_at')->where('co.status', 'final')->where('rx.is_dispensed', 0)->whereNull('rx.closed_at')
            ->whereBetween('rx.created_at', [$now->copy()->subDays(14), $now->copy()->subDays(2)])->count();
        if ($undisp) {
            $items[] = ['text' => trans_choice('dash.att_undispensed', $undisp, ['n' => $undisp]), 'sub' => __('dash.att_undispensed_sub'), 'url' => url('clinic/dispensary'), 'level' => 'low'];
        }
        try {
            if ($src = BusinessReminders::sources($this->user, $this->bid)) {
                foreach ((new BusinessReminders())->items($this->user, $this->bid, $src) as $it) {
                    $items[] = ['text' => strip_tags((string) $it['title']), 'sub' => strip_tags((string) ($it['sub'] ?? '')), 'url' => $it['url'] ?? null,
                        'level' => in_array($it['color'] ?? '', ['#b42318', '#d92d20'], true) ? 'high' : (($it['color'] ?? '') === '#b54708' ? 'mid' : 'low')];
                }
            }
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('Hospital dashboard: reminders failed', ['error' => $e->getMessage()]);
        }
        usort($items, fn ($a, $b) => array_search($a['level'], ['high', 'mid', 'low']) <=> array_search($b['level'], ['high', 'mid', 'low']));

        return ['id' => 'attention', 'type' => 'alerts', 'size' => 4, 'title' => __('dash.w_attention'), 'items' => array_slice($items, 0, 10), 'empty' => __('dash.attention_none')];
    }
}
