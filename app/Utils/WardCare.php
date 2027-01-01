<?php

namespace App\Utils;

use App\Admission;
use App\Consultation;
use App\NursingVital;
use App\Visit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: what holds a stay together, and what must reach someone at once.
 *
 *  - visitForStay / activeAdmission: a stay belongs to the visit it comes from (an emergency, a consultation), so its
 *    costs, its medicines and its notes are in one place. A stay opened from the patient file after the doctor had
 *    finished was tied to nothing: the operation, the scan and the medicines were missing from the bill at discharge.
 *  - toAdmit: patients a doctor asked to admit and who are in no bed yet (the admissions page and the bubble).
 *  - alerts: for the doctor a critical result, results of a patient still in care, danger signs on the ward; for the
 *    pharmacy, the laboratory and imaging the work of an emergency. An alert stays until it is opened (clinic_seen_alerts).
 */
class WardCare
{
    /** Hours a critical result, a result or danger signs keep calling if nobody opens them. */
    const ALERT_HOURS = 48;

    private static $table = null;

    // ------------------------------------------------------------------ the stay and its visit

    /** The stay the patient is in now, if any. */
    public static function activeAdmission($business_id, $contact_id)
    {
        return $contact_id ? Admission::forBusiness($business_id)->active()->where('contact_id', $contact_id)->orderByDesc('id')->first() : null;
    }

    /** The visit a stay opened now comes from: today's check-in, else the last open visit of the past two days. */
    public static function visitForStay($business_id, $contact_id)
    {
        $visit = ClinicQueue::activeCheckIn($business_id, $contact_id, Carbon::today()->toDateString());

        return $visit ?: Visit::forBusiness($business_id)->where('contact_id', $contact_id)->where('status', 'open')
            ->where(fn ($q) => $q->whereNull('queue_status')->orWhere('queue_status', '!=', 'cancelled'))
            ->where('created_at', '>=', now()->subDays(2))
            ->orderByDesc('id')->first();
    }

    /**
     * The visit of this stay, made when there is none (a stay opened straight from the patient file, or before stays were
     * tied to their visit): without it a ward round had nowhere to be written. No fee: the stay has its own.
     */
    public static function visitOf(Admission $a, $user_id)
    {
        if ($a->visit_id && ($v = Visit::forBusiness($a->business_id)->find($a->visit_id))) {
            return $v;
        }

        return DB::transaction(function () use ($a, $user_id) {
            $a = Admission::lockForUpdate()->findOrFail($a->id);
            if ($a->visit_id && ($v = Visit::find($a->visit_id))) {
                return $v;
            }
            $at = Carbon::parse($a->admission_date);
            $v = Visit::forBusiness($a->business_id)->where('contact_id', $a->contact_id)->where('status', 'open')
                ->whereBetween('created_at', [$at->copy()->subDays(2), $at->copy()->addHours(2)])->orderByDesc('id')->first();
            if ($v) {
                $v->status = 'admitted';
                $v->queue_status = $v->queue_status ? 'seen' : null;
                $v->save();
            } else {
                $util = new Util();
                $v = Visit::create([
                    'business_id' => $a->business_id, 'contact_id' => $a->contact_id, 'location_id' => (new AdmissionBill())->locationFor($a),
                    'doctor_id' => $a->admitting_doctor_id, 'type' => 'inpatient', 'status' => 'admitted', 'visit_date' => $at->toDateString(),
                    'ref_no' => $util->generateReferenceNumber('visit', $util->setAndGetReferenceCount('visit', $a->business_id), $a->business_id, 'VIS-'),
                    'opened_by' => $user_id,
                ]);
            }
            $a->visit_id = $v->id;
            $a->save();

            return $v;
        });
    }

    /** Vital signs taken on arrival (each check of the emergency room, App\Utils\VisitChecks) become the first lines of the ward's chart. */
    public static function carryVitals(Admission $a, $visit): void
    {
        if (! $visit || ! $visit->vitals_taken_at || $visit->vitals_taken_at->lt(Carbon::parse($a->admission_date)->subDay())
            || NursingVital::where('admission_id', $a->id)->exists()) {
            return;
        }
        $checks = VisitChecks::forWard($visit);
        if ($checks->isEmpty()) {
            $checks = collect([(object) ['observed_at' => $visit->vitals_taken_at, 'temperature' => $visit->vitals_temperature, 'pulse' => $visit->vitals_pulse,
                'bp_systolic' => $visit->vitals_bp_systolic, 'bp_diastolic' => $visit->vitals_bp_diastolic, 'spo2' => $visit->vitals_spo2,
                'resp_rate' => $visit->vitals_resp_rate, 'weight' => $visit->vitals_weight, 'recorded_by' => $visit->vitals_taken_by, 'note' => null]]);
        }
        foreach ($checks as $c) {
            NursingVital::create([
                'business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id,
                'observed_at' => $c->observed_at,
                'temperature' => $c->temperature ?: null, 'pulse' => $c->pulse ?: null,
                'bp_systolic' => $c->bp_systolic ?: null, 'bp_diastolic' => $c->bp_diastolic ?: null,
                'spo2' => $c->spo2 ?: null, 'respiratory_rate' => $c->resp_rate ?: null, 'weight' => $c->weight ?: null,
                'notes' => trim(__('wardcare.vitals_on_arrival').($c->note ? ' · '.$c->note : '')), 'recorded_by' => $c->recorded_by,
            ]);
        }
    }

    /** Who can be picked as the doctor of a stay or an operation: the doctors first, the other staff after (an anaesthetist nurse). */
    public static function staffOptions($business_id): array
    {
        $doctors = ClinicQueue::doctors($business_id);
        $others = \App\User::forDropdown($business_id, false)->toArray();

        return array_filter([__('wardcare.doctors') => $doctors, __('wardcare.other_staff') => array_diff_key($others, $doctors)]);
    }

    /** What the doctors did for this stay: consultations and rounds, laboratory, imaging, operations (newest first). */
    public static function ofStay(Admission $a): array
    {
        $from = Carbon::parse($a->admission_date);
        $until = $a->discharge_date ? Carbon::parse($a->discharge_date) : now();
        $in = fn ($q, $date) => $q->where('business_id', $a->business_id)->where('contact_id', $a->contact_id)
            ->where(fn ($w) => $w->whereBetween($date, [$from, $until])->when($a->visit_id, fn ($v) => $v->orWhere('visit_id', $a->visit_id)));

        return [
            'notes' => $in(Consultation::query(), 'created_at')->with(['consultedBy', 'prescriptions.product', 'prescriptions.variation'])->orderByDesc('created_at')->limit(60)->get(),
            'labs' => $in(\App\LabRequest::query(), 'requested_at')->with('lines')->orderByDesc('requested_at')->limit(40)->get(),
            'imaging' => $in(\App\ImagingRequest::query(), 'requested_at')->orderByDesc('requested_at')->limit(40)->get(),
            'operations' => \App\TheatreBooking::where('business_id', $a->business_id)->where('contact_id', $a->contact_id)
                ->where(fn ($w) => $w->where('admission_id', $a->id)->orWhereBetween('scheduled_at', [$from, $until->copy()->addMonths(1)]))->with(['surgeon', 'checks'])->orderByDesc('scheduled_at')->get(),
            // what doctors wrote is for those who care for the patient, not for the cashier
            'may_read' => collect(['consultation.create', 'consultation.view_all', 'consultation.view_own', 'nursing.chart_vitals', 'nursing.record_medication'])->contains(fn ($p) => auth()->user()->can($p)),
            'round_url' => $a->status === 'active' && auth()->user()->can('consultation.create') ? url('admissions/'.$a->id.'/round') : null,
        ];
    }

    /** Is this ward, by its name, for the other sex? 'M' or 'F' = whom it is for, null = not a problem. */
    public static function wardForOtherSex($ward_name, $sex): ?string
    {
        $for = self::wardSex($ward_name);

        return $for && in_array($sex, ['M', 'F'], true) && $for !== $sex ? $for : null;
    }

    public static function wardSex($ward_name): ?string
    {
        $n = ' '.mb_strtolower((string) $ward_name).' ';
        if (preg_match('/\b(female|women|woman|femmes?|dames)\b/u', $n)) {
            return 'F';
        }

        return preg_match('/\b(male|men|hommes?)\b/u', $n) ? 'M' : null;
    }

    // ------------------------------------------------------------------ asked by a doctor, in no bed yet

    /** Consultations of the last three days that asked for admission, the patient not admitted since. */
    public static function toAdmit($business_id, $limit = 20)
    {
        return Consultation::forBusiness($business_id)->where('admission_requested', 1)
            ->where('created_at', '>=', now()->subDays(3))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('admissions as a')->whereColumn('a.contact_id', 'consultations.contact_id')
                ->whereNull('a.deleted_at')->where(fn ($w) => $w->where('a.status', 'active')->orWhereColumn('a.created_at', '>=', 'consultations.created_at')))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('patient_details as d')->whereColumn('d.contact_id', 'consultations.contact_id')->whereNotNull('d.deceased_at'))
            ->with(['patient.patientDetails', 'consultedBy', 'visit'])->orderBy('created_at')->limit($limit)->get()
            ->unique('contact_id')->values();
    }

    /** Who prepares the bed: those who admit, and the ward's nurses (who may only update a stay or move a patient). */
    public static function knowsBeds($user): bool
    {
        return $user->can('admission.create') || $user->can('admission.update') || $user->can('ward_transfer.create');
    }

    /** May open the stay: whoever may admit, and the ward's nurses for a patient a doctor asked to admit. */
    public static function mayAdmit($user, $business_id, $contact_id): bool
    {
        return $user->can('admission.create') || ($contact_id && self::knowsBeds($user) && self::toAdmit($business_id, 200)->contains('contact_id', (int) $contact_id));
    }

    /** The admission form, filled in from the consultation that asked for it. */
    public static function admitUrl(Consultation $c): string
    {
        return action([\App\Http\Controllers\AdmissionController::class, 'create'], ['contact_id' => $c->contact_id, 'visit_id' => $c->visit_id, 'consultation_id' => $c->id]);
    }

    // ------------------------------------------------------------------ alerts

    private static function ready(): bool
    {
        return self::$table ??= Schema::hasTable('clinic_seen_alerts');
    }

    /**
     * Signs that cannot wait (a plain fever is "needs attention" on the chart, not a call to the doctor). The limits
     * follow the age (App\Utils\VisitChecks::limits): a baby's pulse of 150 is normal, 85 is not; no age = an adult's.
     */
    public static function danger($v, ?int $age = null): bool
    {
        return (bool) VisitChecks::signs($v, $age);
    }

    /** "BP 78/45 · SpO₂ 88%": what is wrong first, short. */
    public static function vitalsLine($v): string
    {
        $p = [];
        if ($v->bp_systolic) {
            $p[] = __('wardcare.bp').' '.$v->bp_systolic.($v->bp_diastolic ? '/'.$v->bp_diastolic : '');
        }
        if ($v->spo2) {
            $p[] = 'SpO₂ '.$v->spo2.'%';
        }
        if ($v->pulse) {
            $p[] = __('wardcare.pulse').' '.$v->pulse;
        }
        if ($v->respiratory_rate) {
            $p[] = __('wardcare.rr').' '.$v->respiratory_rate;
        }
        if ($v->temperature !== null) {
            $p[] = ((float) $v->temperature).' °C';
        }

        return implode(' · ', $p);
    }

    /** Only the stays / visits this doctor answers for: theirs, or nobody's. */
    private static function mineOrNobody($q, $user_id, $admission = 'a', $visit = 'v')
    {
        $q->where(fn ($w) => $w->where("$admission.admitting_doctor_id", $user_id)->orWhere("$visit.doctor_id", $user_id)
            ->orWhere(fn ($n) => $n->whereNull("$admission.admitting_doctor_id")->whereNull("$visit.doctor_id")));
    }

    /** What this doctor must look at, most dangerous first: [{key, kind, title, sub, urgent}]. */
    public static function forDoctor($business_id, $user_id): array
    {
        if (! self::ready()) {
            return [];
        }
        $since = now()->subHours(self::ALERT_HOURS);
        $seen = DB::table('clinic_seen_alerts')->where('user_id', $user_id)->where('seen_at', '>=', now()->subDays(4))->pluck('alert')->flip();
        $out = [];

        // the last vital signs of each patient in a bed, when they are dangerous
        $last = DB::table('nursing_vitals')->select(DB::raw('MAX(id) as id'))->where('business_id', $business_id)->where('observed_at', '>=', now()->subHours(12))->groupBy('admission_id');
        $rows = DB::table('nursing_vitals as n')->joinSub($last, 'x', 'x.id', '=', 'n.id')
            ->join('admissions as a', 'a.id', '=', 'n.admission_id')->leftJoin('visits as v', 'v.id', '=', 'a.visit_id')
            ->leftJoin('wards as w', 'w.id', '=', 'a.ward_id')->leftJoin('contacts as c', 'c.id', '=', 'a.contact_id')
            ->where('a.business_id', $business_id)->where('a.status', 'active')->whereNull('a.deleted_at')
            ->tap(fn ($q) => self::mineOrNobody($q, $user_id))
            ->leftJoin('patient_details as pd', 'pd.contact_id', '=', 'a.contact_id')
            ->select('n.*', 'c.name', 'w.name as ward', 'pd.date_of_birth')->orderByDesc('n.observed_at')->limit(50)->get();
        foreach ($rows as $r) {
            $key = 'vit'.$r->id;
            if (isset($seen[$key])) {
                continue;
            }
            // dangerous for the age, or falling since the reading before (a bleed after an operation)
            $age = VisitChecks::age($r->date_of_birth);
            $sig = VisitChecks::signs($r, $age);
            $prev = $sig ? null : DB::table('nursing_vitals')->where('admission_id', $r->admission_id)->where('id', '!=', $r->id)
                ->where('observed_at', '<=', $r->observed_at)->orderByDesc('observed_at')->orderByDesc('id')->first();
            $falls = $prev ? VisitChecks::falls($r, $prev, $age) : [];
            if (! $sig && ! $falls) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => 'vitals', 'urgent' => true, 'icon' => 'fa-heartbeat',
                'title' => __($sig ? 'wardcare.al_vitals' : 'wardcare.al_vitals_worse', ['name' => $r->name]), // a fall alone: getting worse, not yet dangerous
                'sub' => ($falls ? implode(' · ', $falls) : self::vitalsLine($r)).' · '.$r->ward.' · '.Carbon::parse($r->observed_at)->format('H:i')];
        }

        // laboratory: critical values for everyone; other results when the patient is still in our hands
        $labs = DB::table('lab_requests as r')->join('contacts as c', 'c.id', '=', 'r.contact_id')->leftJoin('visits as v', 'v.id', '=', 'r.visit_id')
            ->where('r.business_id', $business_id)->whereNull('r.deleted_at')->whereIn('r.status', ['resulted', 'validated'])->where('r.resulted_at', '>=', $since)
            ->where(fn ($w) => $w->where('r.requested_by', $user_id)->orWhere('v.doctor_id', $user_id)
                ->orWhereExists(fn ($e) => $e->select(DB::raw(1))->from('admissions as a')->whereColumn('a.contact_id', 'r.contact_id')->where('a.status', 'active')->whereNull('a.deleted_at')->where('a.admitting_doctor_id', $user_id)))
            ->select('r.id', 'r.resulted_at', 'r.contact_id', 'r.consultation_id', 'c.name', 'v.type', 'v.status as visit_status')->orderByDesc('r.resulted_at')->limit(60)->get();
        $crit = $labs->isEmpty() ? collect() : DB::table('lab_request_lines')->whereIn('lab_request_id', $labs->pluck('id'))->where('result_flag', 'critical')
            ->get(['lab_request_id', 'test_name', 'result_value', 'unit'])->groupBy('lab_request_id');
        $care = self::stillInCare($business_id, $labs);
        foreach ($labs as $r) {
            $bad = $crit[$r->id] ?? null;
            $key = 'lab'.$r->id;
            if (isset($seen[$key]) || (! $bad && ! isset($care[$r->id]))) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => $bad ? 'critical' : 'result', 'urgent' => (bool) $bad, 'icon' => 'fa-vial',
                'title' => __($bad ? 'wardcare.al_critical' : 'wardcare.al_result', ['name' => $r->name]),
                'sub' => ($bad ? $bad->take(2)->map(fn ($l) => trim($l->test_name.' '.mb_strimwidth(preg_replace('/\s+/', ' ', BloodCount::criticalPart((string) $l->result_value)), 0, 60, '…').' '.$l->unit))->implode(', ') : __('wardcare.al_lab'))
                    .' · '.Carbon::parse($r->resulted_at)->format('H:i')];
        }

        // a critical result brought back from another facility (App\Utils\OutsideTests), for the doctor who asked for it
        if (Schema::hasTable('clinic_outside_tests')) {
            $outs = DB::table('clinic_outside_tests as o')->join('contacts as c', 'c.id', '=', 'o.contact_id')
                ->where('o.business_id', $business_id)->where('o.status', 'received')->where('o.result_flag', 'critical')
                ->where('o.requested_by', $user_id)
                ->where(fn ($w) => $w->where('o.received_at', '>=', $since)->when(OutsideTests::amendmentsReady(), fn ($x) => $x->orWhere('o.amended_at', '>=', $since)))
                ->select('o.id', 'o.name as test', 'o.result_text', 'o.received_at', 'c.name')->orderByDesc('o.received_at')->limit(20)->get();
            foreach ($outs as $r) {
                $key = 'out'.$r->id;
                if (isset($seen[$key])) {
                    continue;
                }
                $out[] = ['key' => $key, 'kind' => 'critical', 'urgent' => true, 'icon' => 'fa-vial',
                    'title' => __('wardcare.al_critical', ['name' => $r->name]),
                    'sub' => trim($r->test.' '.mb_strimwidth(BloodCount::criticalPart(explode("\n", (string) $r->result_text)[0]), 0, 60, '…'))
                        .' · '.__('wardcare.al_elsewhere').' · '.Carbon::parse($r->received_at)->format('H:i')];
            }
            // corrected or taken back by someone else after it was recorded (a critical one is called above)
            if (OutsideTests::amendmentsReady()) {
                $fixes = DB::table('clinic_outside_amendments as a')->join('clinic_outside_tests as o', 'o.id', '=', 'a.outside_test_id')
                    ->join('contacts as c', 'c.id', '=', 'o.contact_id')->where('a.business_id', $business_id)->where('o.requested_by', $user_id)
                    ->where('a.amended_by', '!=', $user_id)->where('a.created_at', '>=', $since)
                    ->where(fn ($w) => $w->where('a.kind', 'undo')->orWhereNull('a.new_flag')->orWhere('a.new_flag', '!=', 'critical'))
                    ->select('a.*', 'o.name as test', 'c.name')->orderByDesc('a.id')->limit(20)->get();
                foreach ($fixes as $a) {
                    $key = 'outc'.$a->id;
                    if (isset($seen[$key])) {
                        continue;
                    }
                    $what = OutsideTests::changeLines($a);
                    $out[] = ['key' => $key, 'kind' => 'result', 'urgent' => false, 'icon' => 'fa-pen',
                        'title' => __($a->kind === 'undo' ? 'wardcare.al_withdrawn' : 'wardcare.al_corrected', ['name' => $a->name]),
                        'sub' => trim($a->test.' '.mb_strimwidth((string) ($what[0] ?? ''), 0, 70, '…')).' · '.__('wardcare.al_elsewhere').' · '.Carbon::parse($a->created_at)->format('H:i')];
                }
            }
        }

        // imaging reports of patients still in our hands
        $img = DB::table('imaging_requests as r')->join('contacts as c', 'c.id', '=', 'r.contact_id')->leftJoin('visits as v', 'v.id', '=', 'r.visit_id')
            ->where('r.business_id', $business_id)->whereNull('r.deleted_at')->where('r.status', 'done')->where('r.reported_at', '>=', $since)
            ->where(fn ($w) => $w->where('r.requested_by', $user_id)->orWhere('v.doctor_id', $user_id))
            ->select('r.id', 'r.reported_at', 'r.study_name', 'r.contact_id', 'r.consultation_id', 'c.name', 'v.type', 'v.status as visit_status')->orderByDesc('r.reported_at')->limit(60)->get();
        $care = self::stillInCare($business_id, $img);
        foreach ($img as $r) {
            $key = 'img'.$r->id;
            if (isset($seen[$key]) || ! isset($care[$r->id])) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => 'result', 'urgent' => false, 'icon' => 'fa-x-ray',
                'title' => __('wardcare.al_result', ['name' => $r->name]), 'sub' => $r->study_name.' · '.Carbon::parse($r->reported_at)->format('H:i')];
        }
        // a medicine not given twice running, one given on their word to confirm (App\Utils\MedicineChart)
        $out = array_merge($out, MedicineChart::forDoctor($business_id, $user_id, $seen), FluidBalance::forDoctor($business_id, $user_id, $seen), OxygenCare::forDoctor($business_id, $user_id, $seen), IntensiveCare::forDoctor($business_id, $user_id, $seen), TheatreSafety::forDoctor($business_id, $user_id), SurgeryPlan::forDoctor($business_id, $user_id, $seen), TissueCare::forDoctor($business_id, $user_id, $seen), SterileCare::forDoctor($business_id, $user_id), WoundCare::forDoctor($business_id, $user_id, $seen), BloodCare::forDoctor($business_id, $user_id, $seen), ComaScore::forDoctor($business_id, $user_id, $seen), VisitChecks::forDoctor($business_id, $user_id, $seen), Partograph::forDoctor($business_id, $user_id, $seen), Postnatal::forDoctor($business_id, $user_id, $seen), NewbornResus::forDoctor($business_id, $user_id, $seen), ChildGrowth::forDoctor($business_id, $user_id, $seen));
        usort($out, fn ($a, $b) => $b['urgent'] <=> $a['urgent']);

        return array_slice($out, 0, 12);
    }

    /** Of these requests, whose patient is an emergency, in a bed, or in a consultation kept open: [request id => true]. */
    private static function stillInCare($business_id, $rows): array
    {
        if ($rows->isEmpty()) {
            return [];
        }
        $in_bed = DB::table('admissions')->where('business_id', $business_id)->where('status', 'active')->whereNull('deleted_at')
            ->whereIn('contact_id', $rows->pluck('contact_id')->unique())->pluck('contact_id')->flip();
        $open = DB::table('consultations')->whereIn('id', $rows->pluck('consultation_id')->filter()->unique())->where('status', 'draft')->whereNull('deleted_at')->pluck('id')->flip();

        return $rows->filter(fn ($r) => isset($in_bed[$r->contact_id]) || ($r->consultation_id && isset($open[$r->consultation_id]))
            || ($r->type === 'emergency' && $r->visit_status === 'open'))->mapWithKeys(fn ($r) => [$r->id => true])->all();
    }

    /** Opened: it stops calling this person. */
    public static function markSeen($business_id, $user_id, array $keys): void
    {
        if (! $keys || ! self::ready()) {
            return;
        }
        DB::table('clinic_seen_alerts')->upsert(array_map(fn ($k) => ['business_id' => $business_id, 'user_id' => $user_id, 'alert' => $k, 'seen_at' => now()], $keys),
            ['user_id', 'alert'], ['seen_at']);
    }

    /** Where an alert leads (and it is then seen), or null when it is not of this business. */
    public static function open($business_id, $user, $key): ?string
    {
        if (preg_match('/^(mng|mwd)(\d+)$/', (string) $key, $m)) { // the medicine chart
            $r = DB::table($m[1] === 'mng' ? 'medication_administrations' : 'ward_medicines')->where('business_id', $business_id)->where('id', (int) $m[2])->first();
            if ($r && $m[1] === 'mng') { // (one to confirm stays until it is confirmed)
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $r ? url('admissions/'.$r->admission_id).'#adm_mar' : null;
        }
        if (preg_match('/^fu[ox](\d+)x\d+$/', (string) $key, $m)) { // the fluid chart: little urine, over the day's limit
            $ok = DB::table('admissions')->where('business_id', $business_id)->where('id', (int) $m[1])->exists();
            if ($ok) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $ok ? url('admissions/'.$m[1]).'#adm_fluid' : null;
        }
        if (preg_match('/^ox[lo]\d+(x\d+)?$/', (string) $key)) { // on oxygen: under what was asked; begun without the doctor's word
            $url = OxygenCare::openUrl($business_id, (string) $key);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^icuh\d+$/', (string) $key)) { // the hourly sheet of intensive care
            $url = IntensiveCare::openUrl($business_id, (string) $key);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^opr(\d+)$/', (string) $key, $m)) { // an operating report to write (it stays until it is written)
            return DB::table('theatre_bookings')->where('business_id', $business_id)->where('id', (int) $m[1])->exists() ? url('theatre/'.$m[1]).'#report' : null;
        }
        if (preg_match('/^opa(\d+)$/', (string) $key, $m)) { // a patient the anaesthetist must see (it stays until the visit is written)
            return DB::table('theatre_bookings')->where('business_id', $business_id)->where('id', (int) $m[1])->exists() ? url('theatre/'.$m[1].'/anaesthesia') : null;
        }
        if (preg_match('/^opq(\d+)(x\d+)?$/', (string) $key, $m)) { // an operation asked for: an emergency, or a patient to ask again
            $ok = SurgeryPlan::ready() && DB::table('surgery_asks')->where('business_id', $business_id)->where('id', (int) $m[1])->exists();
            if ($ok) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $ok ? url('theatre/before').'#ask'.$m[1] : null;
        }
        if (preg_match('/^wd[jt]\d+(x\d+)?$/', (string) $key)) { // the wound after an operation: a bad sign (it stays until a doctor spoke), an infection to see again
            $url = WoundCare::openUrl($business_id, (string) $key);
            if ($url && $key[2] === 't') {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^stc\d+$/', (string) $key)) { // a patient operated with instruments badly sterilised (it stays until they are checked)
            return SterileCare::openUrl($business_id, (string) $key);
        }
        if (preg_match('/^ts[rtsl]\d+(x\d+)?$/', (string) $key)) { // a piece taken in an operation (App\Utils\TissueCare)
            $url = TissueCare::openUrl($business_id, (string) $key);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^bl(r|c)(\d+)$/', (string) $key, $m)) { // a reaction to blood; a request for blood that was cancelled
            $id = $m[1] === 'r' ? DB::table('blood_issues')->where('business_id', $business_id)->where('id', (int) $m[2])->value('request_id') : DB::table('blood_requests')->where('business_id', $business_id)->where('id', (int) $m[2])->value('id');
            if ($id) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $id ? url('blood-bank/requests/'.$id) : null;
        }
        if (preg_match('/^gcs(\d+)$/', (string) $key, $m)) { // a coma score that worries (App\Utils\ComaScore)
            $url = ComaScore::openUrl($business_id, (int) $m[1]);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^vck(\d+)$/', (string) $key, $m)) { // a check of the vital signs in the emergency room (App\Utils\VisitChecks)
            $url = VisitChecks::openUrl($business_id, (int) $m[1]);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^pnc\d+$/', (string) $key)) { // a mother or a baby after the birth (App\Utils\Postnatal)
            $url = Postnatal::openUrl($business_id, (string) $key);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^(nrs|grw)\d+$/', (string) $key, $mm)) { // a baby helped to breathe (App\Utils\NewbornResus); a child severely malnourished (App\Utils\ChildGrowth)
            $url = $mm[1] === 'nrs' ? NewbornResus::openUrl($business_id, (string) $key) : ChildGrowth::openUrl($business_id, (string) $key);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^lb[rt]\d+[a-z]*$/', (string) $key)) { // a labour that worries (App\Utils\Partograph)
            $url = Partograph::openUrl($business_id, (string) $key);
            if ($url) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $url;
        }
        if (preg_match('/^outc(\d+)$/', (string) $key, $m)) { // a result from another facility corrected or taken back
            $tid = OutsideTests::amendmentsReady() ? DB::table('clinic_outside_amendments')->where('business_id', $business_id)->where('id', (int) $m[1])->value('outside_test_id') : null;
            if ($tid) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $tid ? url('clinic/outside-tests/'.$tid) : null;
        }
        if (preg_match('/^out(\d+)$/', (string) $key, $m)) { // a critical result brought from another facility
            $ok = DB::table('clinic_outside_tests')->where('business_id', $business_id)->where('id', (int) $m[1])->exists();
            if ($ok) {
                self::markSeen($business_id, $user->id, [$key]);
            }

            return $ok ? url('clinic/outside-tests/'.$m[1]) : null;
        }
        if (! preg_match('/^(vit|lab|img)(\d+)$/', (string) $key, $m)) {
            return null;
        }
        $table = ['vit' => 'nursing_vitals', 'lab' => 'lab_requests', 'img' => 'imaging_requests'][$m[1]];
        $r = DB::table($table)->where('business_id', $business_id)->where('id', (int) $m[2])->first();
        if (! $r) {
            return null;
        }
        self::markSeen($business_id, $user->id, [$key]);
        if ($m[1] === 'vit') {
            return url('admissions/'.$r->admission_id).'#adm_vitals';
        }
        // a consultation kept open shows the result inside it; else the result itself
        $c = $r->consultation_id ? Consultation::forBusiness($business_id)->find($r->consultation_id) : null;
        if ($c && $c->status === 'draft' && (int) $c->consulted_by === (int) $user->id) {
            return url('consultations/'.$c->id.'/edit');
        }

        return url(($m[1] === 'lab' ? 'lab-requests/' : 'imaging-requests/').$r->id);
    }

    /** The results asked for in this consultation were looked at with it. */
    public static function seenWithConsultation(Consultation $c, $user_id): void
    {
        if ((int) $c->consulted_by !== (int) $user_id) {
            return;
        }
        $keys = DB::table('lab_requests')->where('consultation_id', $c->id)->whereIn('status', ['resulted', 'validated'])->pluck('id')->map(fn ($i) => 'lab'.$i)
            ->merge(DB::table('imaging_requests')->where('consultation_id', $c->id)->where('status', 'done')->pluck('id')->map(fn ($i) => 'img'.$i))->all();
        self::markSeen($c->business_id, $user_id, $keys);
    }

    // ------------------------------------------------------------------ the work of an emergency

    /** Emergency work waiting in the pharmacy, the laboratory or imaging: [{key, name, sub, url, icon}]. */
    public static function emergencyWork($business_id, array $for): array
    {
        $out = [];
        $since = now()->subHours(self::ALERT_HOURS);
        if (! empty($for['rx'])) {
            foreach (Dispensing::waitingQuery($business_id)->whereRaw(Dispensing::urgentSql())
                ->where('consultations.updated_at', '>=', $since)->with('patient')->orderBy('consultations.updated_at')->limit(6)->get(['consultations.id', 'consultations.contact_id', 'consultations.updated_at']) as $c) {
                $out[] = ['key' => 'erx'.$c->id, 'icon' => 'fa-pills', 'title' => __('wardcare.al_rx', ['name' => optional($c->patient)->name]),
                    'sub' => __('wardcare.since', ['time' => $c->updated_at->format('H:i')]), 'url' => url('clinic/dispensary/'.$c->id)];
            }
        }
        foreach (['lab' => ['lab_requests', ['pending', 'sample_collected', 'processing'], 'fa-vial', 'lab-requests/'], 'img' => ['imaging_requests', ['pending'], 'fa-x-ray', 'imaging-requests/']] as $k => [$table, $open, $icon, $path]) {
            if (empty($for[$k])) {
                continue;
            }
            $rows = DB::table($table.' as r')->join('visits as v', 'v.id', '=', 'r.visit_id')->join('contacts as c', 'c.id', '=', 'r.contact_id')
                ->where('r.business_id', $business_id)->whereNull('r.deleted_at')->whereIn('r.status', $open)->where('v.type', 'emergency')->where('r.requested_at', '>=', $since)
                ->select('r.id', 'r.requested_at', 'c.name')->orderBy('r.requested_at')->limit(6)->get();
            foreach ($rows as $r) {
                $out[] = ['key' => 'e'.$k.$r->id, 'icon' => $icon, 'title' => __($k === 'lab' ? 'wardcare.al_tests' : 'wardcare.al_img', ['name' => $r->name]),
                    'sub' => __('wardcare.since', ['time' => Carbon::parse($r->requested_at)->format('H:i')]), 'url' => url($path.$r->id)];
            }
        }

        return $out;
    }

    /** The EMERGENCY mark beside a patient's name in a list. */
    public static function emergencyMark($type): string
    {
        return $type === 'emergency' ? '<span class="label" style="background:#b42318" data-em-mark>'.e(__('wardcare.emergency')).'</span> ' : '';
    }
}
