<?php

namespace App\Utils;

use App\Admission;
use App\ConsultationPrescription;
use App\MedicationAdministration;
use App\User;
use App\WardMedicine;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the medicine chart of a patient in a bed, with the hours each dose is due.
 *
 *  - sync: what the doctors prescribe for the stay goes on the chart by itself, with its hours (App\Utils\MedicineTimes).
 *    The same medicine written again at the next ward round takes over from the one before: never two at once.
 *  - ofStay / board: the doses late, to give now, coming; for a patient or a whole ward (the medicine round).
 *  - give: one dose, or all those of a patient at once; given, or not given and why. One dose is recorded once only.
 *    Too soon, too early or an allergy: it asks first.
 *  - change, stop, resume, add (on a doctor's word, confirmed after), void (recorded by mistake).
 *  - forNurse / forDoctor: the activity bubble. followUp: what was given on time, late, not given and why.
 */
class MedicineChart
{
    const EARLY = 60;   // minutes before its hour that a dose can be given without a question

    const LATE = 60;    // minutes after its hour that a dose is late (30 for one to give at once)

    const CLOSED = 720; // after this, or when the next dose is due, a dose without a record is "nothing recorded"

    /** Why a dose was not given => how it is recorded. */
    const REASONS = ['refused' => 'refused', 'nil' => 'held', 'vitals' => 'held', 'doctor' => 'held', 'not_bought' => 'missed', 'no_stock' => 'missed', 'away' => 'missed', 'no_line' => 'missed', 'other' => 'missed'];

    const STOPS = ['finished', 'changed', 'reaction', 'not_ward', 'other'];

    /** Medicines where a wrong dose kills: "check with a colleague". */
    const DANGEROUS = ['insulin', 'mixtard', 'actrapid', 'potassium', 'kcl', 'heparin', 'enoxaparin', 'lovenox', 'morphin', 'pethidin', 'fentanyl', 'tramadol', 'ketamin', 'digoxin', 'magnesium sul',
        'sulfate de magnes', 'adrenalin', 'epinephrin', 'noradrenalin', 'norepinephrin', 'oxytocin', 'syntocinon', 'streptokinas', 'warfarin', 'vincristin', 'methotrexat', 'doxorubicin', 'phenytoin', 'phenobarbit'];

    /** Not medicines: what is prescribed with them, set aside only when no frequency was written. */
    const SUPPLIES = '/\b(syringes?|seringues?|needles?|aiguilles?|gloves?|gants?|cannulas?|canules?|catheters?|gauzes?|compresses?|plasters?|sparadrap|giving set|infusion set|drip set|tubulure|perfuseurs?|bandages?|bandes?|cotton|coton|sutures?|blades?|lames?|masks?|masques?|urine bag|poche|tubing|swabs?|diapers?|couches?)\b/';

    /** What makes a prescription line another order when it changes. */
    /**
     * "500 mg · 2 tablets · Oral (by mouth)": a ward medicine's dose and route as the reader reads them (the ready-made
     * words of the prescription lists in the reader's language, App\Utils\ClinicOptions::readAs; typed words as written).
     */
    public static function doseLine($m): string
    {
        $dose = collect(explode(' · ', (string) $m->dose))->map(fn ($p) => ClinicOptions::readAs('rx_dosage', trim($p)))->filter()->implode(' · ');

        return collect([$dose, ClinicOptions::readAs('rx_route', $m->route)])->filter()->implode(' · ');
    }

    const SIG = ['variation_id', 'drug_name', 'strength', 'route', 'dosage', 'frequency', 'duration'];

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('ward_medicines') && Schema::hasColumn('medication_administrations', 'slot_key');
    }

    // ------------------------------------------------------------------ who

    public static function mayGive($user = null): bool
    {
        return ($user ?: auth()->user())->can('nursing.record_medication');
    }

    public static function mayPrescribe($user = null): bool
    {
        return ($user ?: auth()->user())->can('consultation.create');
    }

    public static function maySee($user = null): bool
    {
        $u = $user ?: auth()->user();

        return self::mayGive($u) || $u->can('nursing.view') || ($u->can('admission.view') && self::mayPrescribe($u));
    }

    /** Takes back a line recorded by mistake: who recorded it, within a day; or the ward's in-charge (may update a stay). */
    public static function mayVoid(MedicationAdministration $r, $user = null): bool
    {
        $u = $user ?: auth()->user();

        return ! $r->voided_at && self::mayGive($u)
            && ($u->can('admission.update') || ((int) $r->administered_by === (int) $u->id && $r->created_at && $r->created_at->gte(now()->subDay())));
    }

    // ------------------------------------------------------------------ from the prescription to the chart

    /** Prescription lines of the stays under way: "rx", with their consultation "c" and the stay "a". */
    private static function rxOfStays()
    {
        return DB::table('admissions as a')
            ->join('consultations as c', fn ($j) => $j->on('c.contact_id', '=', 'a.contact_id')->on('c.business_id', '=', 'a.business_id')->whereNull('c.deleted_at')
                ->where(fn ($w) => $w->whereColumn('c.visit_id', 'a.visit_id')->orWhereColumn('c.created_at', '>=', 'a.admission_date')))
            ->join('consultation_prescriptions as rx', 'rx.consultation_id', '=', 'c.id')
            ->where('a.status', 'active')->whereNull('a.deleted_at');
    }

    public static function sig($rx): string
    {
        return md5(implode('|', array_map(fn ($f) => trim((string) $rx->{$f}), self::SIG)));
    }

    /** Puts on the chart what the doctors wrote and is not there yet: one stay, or every patient in a bed. */
    public static function sync($business_id, $admission_id = null): void
    {
        if (! self::ready()) {
            return;
        }
        // which stays have a line new, changed, or taken off the prescription
        $sig = "MD5(CONCAT_WS('|', ".implode(', ', array_map(fn ($f) => "TRIM(IFNULL(rx.$f, ''))", self::SIG)).'))';
        $todo = self::rxOfStays()->where('a.business_id', $business_id)->when($admission_id, fn ($q) => $q->where('a.id', $admission_id))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('ward_medicines as w')->whereColumn('w.admission_id', 'a.id')
                ->whereColumn('w.consultation_prescription_id', 'rx.id')->whereRaw("w.rx_sig = $sig"))
            ->distinct()->pluck('a.id');
        $gone = DB::table('ward_medicines as w')->where('w.business_id', $business_id)->where('w.status', 'active')->whereNotNull('w.consultation_prescription_id')
            ->when($admission_id, fn ($q) => $q->where('w.admission_id', $admission_id))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('consultation_prescriptions as rx')->whereColumn('rx.id', 'w.consultation_prescription_id'))
            ->distinct()->pluck('w.admission_id');
        foreach ($todo->merge($gone)->unique() as $id) {
            try {
                self::syncStay($business_id, $id);
            } catch (\Throwable $e) {
                \Log::error('Medicine chart '.$id.': '.$e->getMessage().' '.$e->getFile().':'.$e->getLine());
            }
        }
    }

    /** A doctor has just written a prescription: on the chart at once when the patient is in a bed. Never stops the saving. */
    public static function syncPatient($business_id, $contact_id): void
    {
        try {
            if (self::ready() && ($a = WardCare::activeAdmission($business_id, $contact_id))) {
                self::sync($business_id, $a->id);
            }
        } catch (\Throwable $e) {
            \Log::error('Medicine chart of patient '.$contact_id.': '.$e->getMessage());
        }
    }

    /** What the patient receives now, for the doctor writing a ward round. */
    public static function current(Admission $a)
    {
        if (! self::ready()) {
            return collect();
        }
        self::sync($a->business_id, $a->id);

        return WardMedicine::where('admission_id', $a->id)->where('status', 'active')->whereIn('kind', ['times', 'prn', 'unset'])
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', now()))->orderBy('id')->get();
    }

    private static function syncStay($business_id, $admission_id): void
    {
        DB::transaction(function () use ($business_id, $admission_id) {
            // one at a time: two pages opened together must not put the same medicine twice
            $a = Admission::where('business_id', $business_id)->where('status', 'active')->lockForUpdate()->find($admission_id);
            if (! $a) {
                return;
            }
            $have = WardMedicine::where('admission_id', $a->id)->orderBy('id')->get();
            $ids = self::rxOfStays()->where('a.id', $a->id)->distinct()->pluck('rx.id');
            $lines = ConsultationPrescription::whereIn('id', $ids)->with(['product', 'variation', 'consultation'])->orderBy('created_at')->orderBy('id')->get();
            $hours = MedicineTimes::hours($business_id);

            // the doctor took the line off the prescription
            $known = ConsultationPrescription::whereIn('id', $have->pluck('consultation_prescription_id')->filter())->pluck('id');
            foreach ($have->where('status', 'active')->whereNotNull('consultation_prescription_id')->whereNotIn('consultation_prescription_id', $known) as $m) {
                self::past($m) ? self::end($m, 'changed', __('medchart.taken_off'), null) : $m->delete();
                $have = $have->reject(fn ($o) => $o->id === $m->id);
            }
            foreach ($lines as $rx) {
                $sig = self::sig($rx);
                $of = $have->where('consultation_prescription_id', $rx->id);
                if ($of->contains('rx_sig', $sig)) {
                    continue;
                }
                $was = $of->where('status', 'active')->last(); // the doctor changed the line
                $m = self::fromRx($a, $rx, $hours, $sig);
                // (one the nurse took off the chart stays off when only the wording changes)
                if (! $was && ($off = $of->last()) && $off->stop_reason === 'not_ward') {
                    $m->fill(['status' => 'stopped', 'stopped_at' => now(), 'stop_reason' => 'not_ward', 'stopped_by' => $off->stopped_by]);
                }
                if ($m->status === 'active' && $m->kind === 'times') {
                    // written again at the next round: it takes over, without a dose too many
                    $was = $was ?: $have->filter(fn ($o) => $o->status === 'active' && $o->kind === 'times' && self::same($o, $m))->last();
                }
                if ($was && $was->kind === 'times' && $m->kind === 'times') {
                    self::takeOver($m, $was);
                }
                $m->save();
                if ($was) {
                    self::past($was) ? self::end($was, 'changed', null, optional($rx->consultation)->consulted_by, $m->id) : $was->delete();
                    $have = $have->reject(fn ($o) => $o->id === $was->id);
                }
                $have->push($m);
            }
        });
    }

    /** Something happened with it: a dose recorded, or one that should have been. */
    private static function past(WardMedicine $m): bool
    {
        return $m->given()->exists() || (in_array($m->kind, ['times', 'once'], true) && $m->starts_at->lt(now()->subMinutes(self::LATE)));
    }

    private static function same(WardMedicine $a, WardMedicine $b): bool
    {
        return $a->variation_id && $b->variation_id ? (int) $a->variation_id === (int) $b->variation_id
            : ClinicAllergies::norm($a->drug_name) === ClinicAllergies::norm($b->drug_name);
    }

    private static function fromRx(Admission $a, ConsultationPrescription $rx, array $hours, $sig): WardMedicine
    {
        $how = MedicineTimes::read($rx->frequency, $rx->dosage, $rx->duration, $hours);
        $at = Carbon::parse($rx->created_at ?: now())->max(Carbon::parse($a->admission_date))->startOfMinute();
        $old = $at->lt(now()->subHours(6)); // a stay begun before the chart: from the next round on, nothing is "late"
        $m = new WardMedicine([
            'business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id, 'consultation_prescription_id' => $rx->id,
            'product_id' => $rx->product_id, 'variation_id' => $rx->variation_id, 'drug_name' => mb_substr($rx->displayName() ?: '?', 0, 191),
            'dose' => mb_substr(trim($rx->strength.($rx->strength && $rx->dosage ? ' · ' : '').$rx->dosage), 0, 170) ?: null, 'route' => $rx->route, 'frequency' => $rx->frequency,
            'instructions' => $rx->notes, 'kind' => $how['kind'], 'times' => $how['times'] ?: null, 'every_days' => $how['every_days'], 'gap_hours' => $how['gap'],
            'starts_at' => $old && $how['times'] ? MedicineTimes::nextRound($how['times'], now()) : ($old ? now()->startOfMinute() : $at), 'status' => 'active',
            'ordered_by' => optional($rx->consultation)->consulted_by, 'allergy_reason' => $rx->allergy_reason, 'rx_sig' => $sig, 'created_by' => auth()->id(),
        ]);
        $m->ends_at = MedicineTimes::endsAt($m, $how['days']);
        $over = $old && $how['kind'] === 'once';
        if ($old && $how['kind'] === 'times' && $how['days']) { // the days already gone count
            $m->ends_at = $at->copy()->addDays($how['days']);
            $over = $m->ends_at->lt($m->starts_at);
        }
        $name = ClinicAllergies::norm($m->drug_name);
        if ($how['kind'] === 'unset' && trim((string) $rx->frequency) === '' && preg_match(self::SUPPLIES, $name)) {
            $m->fill(['status' => 'stopped', 'stopped_at' => now(), 'stop_reason' => 'not_ward']);
        } elseif ($over) {
            $m->fill(['status' => 'stopped', 'stopped_at' => now(), 'stop_reason' => 'finished']);
        }

        return $m;
    }

    /** $new continues $old: its first dose is the first of the round well after the last dose given. */
    private static function takeOver(WardMedicine $new, WardMedicine $old): void
    {
        $last = $old->given()->valid()->where('status', 'given')->max('administered_at');
        if (! $last) {
            return; // nothing given yet: due now, as a new one
        }
        $n = $new->ends_at ? count(MedicineTimes::between($new, $new->starts_at, $new->ends_at)) : 0;
        $new->starts_at = MedicineTimes::nextRound($new->times, now()->subMinutes(self::LATE), Carbon::parse($last), MedicineTimes::minGap($new->times, $new->every_days));
        if ($n) {
            $new->ends_at = null;
            $l = MedicineTimes::between($new, $new->starts_at, $new->starts_at->copy()->addDays($n * max(1, $new->every_days) + 2), $n);
            $new->ends_at = $l ? end($l) : null;
        }
    }

    private static function end(WardMedicine $m, $reason, $note, $by, $next = null): void
    {
        $m->fill(['status' => 'stopped', 'stopped_at' => now(), 'stopped_by' => $by, 'stop_reason' => $reason, 'stop_note' => $note ? mb_substr($note, 0, 255) : null, 'replaced_by_id' => $next])->save();
    }

    // ------------------------------------------------------------------ the state of the doses

    /**
     * The doses of these medicines due between $from and $until: [medicine id => [['due' => Carbon, 'state' =>
     * given|not_given|late|due|next|none, 'rec' => record|null, 'late_min' => n], ...]]. none = its time is over, nothing recorded.
     */
    public static function doses($medicines, $from, $until): array
    {
        $now = now();
        $recs = MedicationAdministration::valid()->whereIn('ward_medicine_id', collect($medicines)->pluck('id'))->whereNotNull('due_at')
            ->whereBetween('due_at', [Carbon::parse($from), Carbon::parse($until)])->with('administeredBy')->get()->groupBy('ward_medicine_id')
            ->map(fn ($g) => $g->keyBy(fn ($r) => $r->due_at->format('YmdHi')));
        $out = [];
        foreach ($medicines as $m) {
            $of = $recs[$m->id] ?? collect();
            $l = [];
            $slots = MedicineTimes::between($m, $from, $until);
            // the dose after the last one shown decides whether that one is over
            $after = $m->kind === 'times' && $slots ? (MedicineTimes::between($m, end($slots)->copy()->addMinute(), end($slots)->copy()->addDays($m->every_days + 1), 1)[0] ?? null) : null;
            foreach ($slots as $i => $due) {
                $k = $due->format('YmdHi');
                $rec = $of[$k] ?? null;
                $l[$k] = ['due' => $due, 'rec' => $rec, 'state' => $rec ? ($rec->status === 'given' ? 'given' : 'not_given') : self::openState($m, $due, $slots[$i + 1] ?? $after, $now),
                    'late_min' => $rec ? self::lateBy($rec) : max(0, $due->diffInMinutes($now, false))];
            }
            foreach ($of as $k => $rec) { // recorded, then the hours changed: it stays where it was
                $l[$k] = $l[$k] ?? ['due' => $rec->due_at, 'rec' => $rec, 'state' => $rec->status === 'given' ? 'given' : 'not_given', 'late_min' => self::lateBy($rec)];
            }
            ksort($l);
            $out[$m->id] = array_values($l);
        }

        return $out;
    }

    private static function lateBy(MedicationAdministration $r): int
    {
        return $r->due_at && $r->status === 'given' ? max(0, $r->due_at->diffInMinutes($r->administered_at, false)) : 0;
    }

    private static function openState(WardMedicine $m, Carbon $due, ?Carbon $next, Carbon $now): string
    {
        if ($now->lt($due->copy()->subMinutes(self::EARLY))) {
            return 'next';
        }
        if ($m->status === 'stopped' && $m->stopped_at) { // stopped around its hour: no longer to give, but what was given can be written
            return $due->lt($m->stopped_at->copy()->subMinutes(self::LATE)) ? 'none' : 'off';
        }
        $over = $due->copy()->addMinutes(self::CLOSED);
        if ($next) {
            $over = $over->min($next->copy()->subMinutes(min(self::EARLY, intdiv($due->diffInMinutes($next), 4))));
        }
        if ($now->gte($over)) {
            return 'none';
        }

        return $now->gt($due->copy()->addMinutes($m->kind === 'once' ? 30 : self::LATE)) ? 'late' : 'due';
    }

    /** "3 times a day: 06:00, 14:00, 22:00" */
    public static function scheduleText(WardMedicine $m): string
    {
        if ($m->kind === 'once') {
            return __('medchart.s_once');
        }
        if ($m->kind === 'prn') {
            return __('medchart.s_prn', ['h' => ($m->gap_hours ?: 4) + 0]);
        }
        if ($m->kind === 'unset') {
            return __('medchart.s_unset');
        }
        $t = $m->times ?: [];
        $what = $m->every_days > 1 ? __('medchart.s_every_days', ['n' => $m->every_days]) : trans_choice('medchart.s_times', count($t), ['n' => count($t)]);

        return $what.': '.implode(', ', $t);
    }

    /** Everything the page of a stay shows for one day. */
    public static function ofStay(Admission $a, $date = null): array
    {
        if (! self::ready()) {
            return ['ready' => false];
        }
        if ($a->status === 'active') {
            self::sync($a->business_id, $a->id);
        }
        $end = $a->discharge_date ? Carbon::parse($a->discharge_date) : now();
        try {
            $day = $date && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) ? Carbon::parse($date) : $end->copy();
        } catch (\Exception $e) {
            $day = $end->copy();
        }
        $first = Carbon::parse($a->admission_date)->startOfDay();
        $until = $end->copy()->startOfDay()->addDays($a->status === 'active' ? 1 : 0);
        $day = $day->startOfDay()->max($first)->min($until)->copy();
        $all = WardMedicine::where('admission_id', $a->id)->with(['orderedBy', 'stoppedBy', 'prescription'])->orderBy('id')->get();
        if ($a->status !== 'active') { // nothing is due after the patient left
            $all->each(function ($m) use ($end) {
                $m->ends_at = $m->ends_at ? $m->ends_at->min($end) : $end;
            });
        }
        Dispensing::attach($all->pluck('prescription')->filter()->unique('id'));
        $doses = self::doses($all, $day, $day->copy()->endOfDay());
        $recs = MedicationAdministration::where('admission_id', $a->id)->with(['administeredBy', 'checkedBy', 'voidedBy'])->orderByDesc('administered_at')->orderByDesc('id')->get();
        $valid = $recs->whereNull('voided_at');
        $rules = ClinicAllergies::rulesFor($a->contact_id);
        $last = $valid->where('status', 'given')->groupBy('ward_medicine_id')->map(fn ($g) => $g->first());
        foreach ($all as $m) {
            $m->doses = $doses[$m->id];
            $m->allergy = $rules ? ClinicAllergies::match($rules, $m->drug_name) : null;
            $m->last_given = $last[$m->id] ?? null;
            $mine = $valid->where('ward_medicine_id', $m->id);
            $m->loose = $mine->whereNull('due_at')->filter(fn ($r) => $r->administered_at->isSameDay($day))->sortBy('administered_at')->values();
            $open = collect($m->doses)->contains(fn ($x) => in_array($x['state'], ['late', 'due'], true));
            $m->finished = $m->status === 'active' && ! $open && ($m->kind === 'once' ? ($mine->isNotEmpty() || $m->starts_at->lt(now()->subMinutes(self::CLOSED))) : ($m->ends_at && $m->ends_at->lt(now())));
        }
        $on = $a->status === 'active' ? $all->where('status', 'active')->where('finished', false) : collect();

        return [
            'ready' => true, 'day' => $day, 'is_today' => $day->isToday(), 'first' => $first, 'last' => $until,
            'unset' => $on->where('kind', 'unset')->values(), 'prn' => $on->where('kind', 'prn')->values(),
            'times' => $on->whereIn('kind', ['times', 'once'])->sortBy(fn ($m) => ($m->kind === 'once' ? '0' : '1').sprintf('%012d', $m->id))->values(),
            'past' => $all->reject(fn ($m) => $on->contains('id', $m->id))->sortByDesc('id')->values(),
            'records' => $recs, 'twice' => self::alike($on), 'n_now' => $on->sum(fn ($m) => collect($m->doses)->whereIn('state', ['late', 'due'])->count()),
            'may_give' => $a->status === 'active' && self::mayGive(), 'may_prescribe' => $a->status === 'active' && self::mayPrescribe(),
        ];
    }

    /** "Paracetamol" on the chart twice (drip and tablets...): the names, said together. */
    public static function alike($medicines): array
    {
        return collect($medicines)->whereIn('kind', ['times', 'prn'])
            ->groupBy(fn ($m) => preg_match('/[a-z]{5,}/', ClinicAllergies::norm($m->drug_name), $w) ? $w[0] : 'm'.$m->id)
            ->filter(fn ($g) => $g->count() > 1)->map(fn ($g) => $g->pluck('drug_name')->implode(' + '))->values()->all();
    }

    public static function dangerous($name): bool
    {
        $n = ClinicAllergies::norm($name);

        return collect(self::DANGEROUS)->contains(fn ($d) => ClinicAllergies::hasWord($n, $d));
    }

    // ------------------------------------------------------------------ the round of a ward

    /**
     * The patients in bed with their doses: late, to give now, the ones coming in the next $ahead hours; medicines whose
     * hours must be set. [['adm', 'now' => [['m', 'due', ...]], 'next' => [...], 'prn', 'unset', 'late' => n]], by ward and bed.
     */
    public static function board($business_id, $ward_id = null, $ahead = 12): array
    {
        if (! self::ready()) {
            return [];
        }
        self::sync($business_id);
        $stays = Admission::forBusiness($business_id)->active()->when($ward_id, fn ($q) => $q->where('ward_id', $ward_id))
            ->with(['patient.patientDetails', 'ward', 'bed'])->get()->keyBy('id');
        $meds = WardMedicine::where('business_id', $business_id)->where('status', 'active')->whereIn('admission_id', $stays->keys())->with(['prescription', 'orderedBy'])->orderBy('id')->get();
        Dispensing::attach($meds->pluck('prescription')->filter()->unique('id'));
        $doses = self::doses($meds, now()->subMinutes(self::CLOSED + 5), now()->addHours($ahead));
        $last = MedicationAdministration::valid()->where('status', 'given')->whereIn('ward_medicine_id', $meds->pluck('id'))->groupBy('ward_medicine_id')
            ->select('ward_medicine_id', DB::raw('MAX(administered_at) as at'))->pluck('at', 'ward_medicine_id');
        $out = [];
        foreach ($meds->groupBy('admission_id') as $id => $list) {
            $a = $stays[$id];
            $rules = ClinicAllergies::rulesFromText(optional(optional($a->patient)->patientDetails)->known_allergies);
            $p = ['adm' => $a, 'now' => [], 'next' => [], 'prn' => [], 'unset' => [], 'late' => 0];
            foreach ($list as $m) {
                $m->allergy = $rules ? ClinicAllergies::match($rules, $m->drug_name) : null;
                $m->last_at = isset($last[$m->id]) ? Carbon::parse($last[$m->id]) : null;
                if ($m->kind === 'unset') {
                    $p['unset'][] = $m;
                } elseif ($m->kind === 'prn') {
                    $p['prn'][] = $m;
                }
                foreach ($doses[$m->id] as $d) {
                    if (in_array($d['state'], ['late', 'due'], true)) {
                        $p['now'][] = ['m' => $m] + $d;
                        $p['late'] += $d['state'] === 'late' ? 1 : 0;
                    } elseif ($d['state'] === 'next') {
                        $p['next'][] = ['m' => $m] + $d;
                    }
                }
            }
            foreach (['now', 'next'] as $k) {
                usort($p[$k], fn ($x, $y) => [$x['due'], $x['m']->id] <=> [$y['due'], $y['m']->id]);
            }
            $out[] = $p;
        }
        $place = fn ($p) => [(string) optional($p['adm']->ward)->name, str_pad((string) optional($p['adm']->bed)->bed_number, 12, '0', STR_PAD_LEFT), $p['adm']->id];
        usort($out, fn ($x, $y) => $place($x) <=> $place($y));

        return $out;
    }

    /** Two patients of the list with the same name: the file number must be read. */
    public static function sameNames(array $board): array
    {
        return collect($board)->groupBy(fn ($p) => ClinicAllergies::norm(optional($p['adm']->patient)->name))->filter(fn ($g) => $g->count() > 1)
            ->flatMap(fn ($g) => $g->map(fn ($p) => $p['adm']->id))->all();
    }

    /** What the recording window needs: the patient, and the doses ([['m' => medicine, 'due' => Carbon|null, 'late_min', 'state']]). */
    public static function sheet(Admission $a, array $doses): array
    {
        $p = $a->patient;
        $pd = optional($p)->patientDetails;

        return ['adm' => $a->id, 'name' => (string) optional($p)->name, 'file' => (string) optional($pd)->file_number,
            'place' => trim(optional($a->ward)->name.($a->bed ? ' · '.__('medchart.bed', ['bed' => $a->bed->bed_number]) : '')),
            'allergy' => implode(', ', ClinicAllergies::parse(optional($pd)->known_allergies)),
            'items' => array_map(function ($d) {
                $m = $d['m'];
                $due = $d['due'] ?? null;
                $last = $m->last_at ?? optional($m->last_given)->administered_at;

                return ['m' => $m->id, 'name' => $m->drug_name, 'dose' => collect(explode(' · ', (string) $m->dose))->map(fn ($p) => ClinicOptions::readAs('rx_dosage', trim($p)))->filter()->implode(' · '), 'route' => (string) ClinicOptions::readAs('rx_route', $m->route), 'ins' => (string) ClinicOptions::readAs('rx_instruction', $m->instructions), 'danger' => self::dangerous($m->drug_name),
                    'due' => $due ? $due->format('Y-m-d H:i') : '', 'when' => $due ? ($m->kind === 'once' ? __('medchart.at_once') : __('medchart.due_at', ['time' => $due->format($due->isToday() ? 'H:i' : 'd/m H:i')])) : __('medchart.when_needed'),
                    'late' => ($d['state'] ?? '') === 'late' ? __('medchart.late_by', ['ago' => self::ago($d['late_min'])]) : '', 'allergy' => $m->allergy ? $m->allergy['message'] : '',
                    'last' => $last ? __('medchart.last_given', ['time' => $last->format($last->isToday() ? 'H:i' : 'd/m H:i')]) : ''];
            }, array_values($doses))];
    }

    /** The line "is it there?": what the pharmacy did with the prescription, for the nurse. null when there is nothing to say. */
    public static function supply(WardMedicine $m): ?string
    {
        $s = optional($m->prescription)->dispense_state;

        return ['waiting' => __('medchart.rx_waiting'), 'elsewhere' => __('medchart.rx_elsewhere'), 'partly_given' => __('medchart.rx_part')][$s] ?? null;
    }

    // ------------------------------------------------------------------ recording

    /**
     * Records the doses of one patient, all or none. $items: [['m' => medicine id, 'due' => 'Y-m-d H:i' | null (when needed),
     * 'give' => 1|0, 'dose', 'reason', 'note', 'why', 'checked_by']]. $at: when. $sure: the questions were read.
     * Returns how many were recorded. Throws MedicineChartException.
     */
    public static function give(Admission $a, array $items, $at, $sure, $user_id, $token = null): int
    {
        if ($a->status !== 'active') {
            throw new MedicineChartException(__('lang_v1.admission_not_active'));
        }
        if (! $items) {
            throw new MedicineChartException(__('medchart.nothing_ticked'));
        }
        try {
            $at = $at ? Carbon::parse($at) : now();
        } catch (\Exception $e) {
            throw new MedicineChartException(__('medchart.time_wrong'));
        }
        if ($at->gt(now()->addMinutes(5))) {
            throw new MedicineChartException(__('medchart.in_future'));
        }
        $at = $at->min(now());

        return DB::transaction(function () use ($a, $items, $at, $sure, $user_id, $token) {
            Admission::where('id', $a->id)->lockForUpdate()->first();
            $errors = $ask = $rows = [];
            $rules = ClinicAllergies::rulesFor($a->contact_id);
            foreach ($items as $i => $x) {
                $m = WardMedicine::where('admission_id', $a->id)->find((int) ($x['m'] ?? 0));
                if (! $m) {
                    throw new MedicineChartException(__('messages.something_went_wrong'));
                }
                $due = ! empty($x['due']) ? Carbon::parse($x['due'])->startOfMinute() : null;
                $prn = $m->kind === 'prn' && ! $due;
                $name = $m->drug_name;
                if ($m->kind === 'unset') {
                    $errors[$i] = __('medchart.set_hours_first', ['drug' => $name]);

                    continue;
                }
                if ($prn ? $m->status !== 'active' : ! ($due && MedicineTimes::between($m, $due, $due))) {
                    $errors[$i] = __($m->status === 'stopped' ? 'medchart.was_stopped' : 'medchart.hours_changed', ['drug' => $name]);

                    continue;
                }
                $key = $due ? $m->id.'|'.$due->format('YmdHi') : ($token ? 't|'.mb_substr($token, 0, 40).'|'.$m->id : null);
                if ($key && ($was = MedicationAdministration::where('slot_key', $key)->with('administeredBy')->first())) {
                    $errors[$i] = __('medchart.already', ['drug' => $name, 'name' => trim(optional($was->administeredBy)->user_full_name), 'time' => $was->administered_at->format('H:i')]);

                    continue;
                }
                $note = trim((string) ($x['note'] ?? ''));
                $row = ['business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id, 'consultation_prescription_id' => $m->consultation_prescription_id, 'ward_medicine_id' => $m->id,
                    'product_id' => $m->product_id, 'drug_name' => $name, 'dose' => $m->dose ? mb_substr($m->dose, 0, 100) : null, 'route' => $m->route ? mb_substr($m->route, 0, 50) : null, 'due_at' => $due, 'slot_key' => $key,
                    'administered_at' => $at, 'administered_by' => $user_id, 'notes' => $note ?: null];
                if (empty($x['give'])) {
                    $reason = (string) ($x['reason'] ?? '');
                    if (! isset(self::REASONS[$reason])) {
                        $errors[$i] = __('medchart.say_why', ['drug' => $name]);
                    } elseif ($reason === 'other' && mb_strlen($note) < 3) {
                        $errors[$i] = __('medchart.say_other', ['drug' => $name]);
                    } elseif ($due && $due->gt(now()->addHours(2))) {
                        $errors[$i] = __('medchart.too_far', ['drug' => $name, 'time' => $due->format('H:i')]);
                    }
                    $rows[$i] = $row + ['status' => self::REASONS[$reason] ?? 'missed', 'reason' => $reason];

                    continue;
                }
                // written before the bed (an emergency): it may have been given there
                $from = Carbon::parse($a->admission_date)->min($m->starts_at);
                if ($m->prescription && $m->prescription->created_at) {
                    $from = $from->min($m->prescription->created_at);
                }
                if ($at->lt($from->copy()->startOfMinute())) {
                    $errors[$i] = __('medchart.before_start', ['drug' => $name, 'time' => $from->format('d/m H:i')]);

                    continue;
                }
                if ($due && $due->gt(now()->addHours(6))) {
                    $errors[$i] = __('medchart.too_far', ['drug' => $name, 'time' => $due->format($due->isToday() ? 'H:i' : 'd/m H:i')]);

                    continue;
                }
                $msgs = [];
                $must = false;
                // the last dose, of this medicine or of the one it took over from
                $last = MedicationAdministration::valid()->where('admission_id', $a->id)->where('status', 'given')->where('administered_at', '<=', $at)
                    ->where(fn ($q) => $q->where('ward_medicine_id', $m->id)->orWhere('drug_name', $name))->orderByDesc('administered_at')->first();
                $gap = $m->kind === 'prn' ? (float) ($m->gap_hours ?: 4) : ($m->kind === 'times' ? 0.4 * MedicineTimes::interval($m->times ?: [], $m->every_days) : 0);
                if ($last && $gap && $last->administered_at->diffInMinutes($at) < 60 * $gap) {
                    $msgs[] = __($m->kind === 'prn' ? 'medchart.q_soon_prn' : 'medchart.q_soon', ['time' => $last->administered_at->format('H:i'), 'ago' => self::ago($last->administered_at->diffInMinutes($at)), 'h' => $gap + 0]);
                    $must = true;
                } elseif ($due && $at->lt($due->copy()->subMinutes(self::EARLY))) {
                    $msgs[] = __('medchart.q_early', ['time' => $due->format('H:i')]);
                }
                $hit = $rules ? ClinicAllergies::match($rules, $name) : null;
                if ($hit && ! $m->allergy_reason) {
                    $msgs[] = $hit['message'].' '.__('wardcare.allergy_stop');
                    $must = true;
                }
                $why = trim((string) ($x['why'] ?? ''));
                if ($msgs && (! $sure || ($must && mb_strlen($why) < 3))) {
                    $ask[$i] = ['msgs' => $msgs, 'why' => $must];
                }
                if ($msgs && $why !== '') {
                    $row['notes'] = trim(implode(' ', $msgs).' '.__('medchart.reason_given', ['why' => $why]).($note ? "\n".$note : ''));
                }
                $dose = trim((string) ($x['dose'] ?? ''));
                if ($dose !== '') {
                    $row['dose'] = mb_substr($dose, 0, 100);
                }
                if (! empty($x['checked_by']) && (int) $x['checked_by'] !== (int) $user_id && User::where('business_id', $a->business_id)->where('id', (int) $x['checked_by'])->exists()) {
                    $row['checked_by'] = (int) $x['checked_by'];
                }
                $rows[$i] = $row + ['status' => 'given'];
            }
            if ($errors) {
                throw MedicineChartException::items($errors);
            }
            if ($ask) {
                throw MedicineChartException::ask($ask);
            }
            foreach ($rows as $r) {
                MedicationAdministration::create($r);
            }

            return count($rows);
        });
    }

    public static function ago($minutes): string
    {
        return $minutes < 60 ? max(1, $minutes).' min' : intdiv($minutes, 60).' h'.($minutes % 60 ? ' '.sprintf('%02d', $minutes % 60) : '');
    }

    public static function void(MedicationAdministration $r, $why, $user_id): void
    {
        if (mb_strlen(trim((string) $why)) < 3) {
            throw new MedicineChartException(__('medchart.void_why'));
        }
        $r->fill(['voided_at' => now(), 'voided_by' => $user_id, 'void_reason' => mb_substr(trim($why), 0, 255), 'slot_key' => null])->save();
    }

    // ------------------------------------------------------------------ the medicines themselves

    /** kind, hours and gap read from a form. */
    private static function readForm(array $in): array
    {
        $kind = in_array($in['kind'] ?? '', ['times', 'once', 'prn'], true) ? $in['kind'] : null;
        if (! $kind) {
            throw new MedicineChartException(__('medchart.choose_when'));
        }
        $out = ['kind' => $kind, 'times' => null, 'every_days' => 1, 'gap_hours' => null];
        if ($kind === 'times') {
            $out['times'] = MedicineTimes::clean($in['times'] ?? []);
            if (! $out['times'] || count($out['times']) > 24) {
                throw new MedicineChartException(__('medchart.no_hours'));
            }
            $out['every_days'] = max(1, min(31, (int) ($in['every_days'] ?? 1)));
            if ($out['every_days'] > 1) {
                $out['times'] = [$out['times'][0]];
            }
        } elseif ($kind === 'prn') {
            $g = (float) str_replace(',', '.', (string) ($in['gap_hours'] ?? ''));
            if ($g < 0.5 || $g > 72) {
                throw new MedicineChartException(__('medchart.gap_wrong'));
            }
            $out['gap_hours'] = $g;
        }

        return $out;
    }

    /** The hours set or changed. $in: kind, times, every_days, gap_hours, first (now|round), days. */
    public static function change(WardMedicine $m, array $in, $user_id): WardMedicine
    {
        $how = self::readForm($in);

        return DB::transaction(function () use ($m, $how, $in, $user_id) {
            Admission::where('id', $m->admission_id)->lockForUpdate()->first();
            $m->refresh();
            if ($m->status !== 'active') {
                throw new MedicineChartException(__('medchart.was_stopped', ['drug' => $m->drug_name]));
            }
            $new = $m->replicate(['stopped_at', 'stopped_by', 'stop_reason', 'stop_note', 'replaced_by_id']);
            $new->fill($how);
            $last = $m->given()->valid()->where('status', 'given')->max('administered_at');
            $new->starts_at = $how['kind'] === 'times' && ($in['first'] ?? 'now') === 'round'
                ? MedicineTimes::nextRound($how['times'], now(), $last ? Carbon::parse($last) : null, MedicineTimes::minGap($how['times'], $how['every_days'])) : now()->startOfMinute();
            $days = isset($in['days']) && $in['days'] !== '' ? max(0, min(365, (int) $in['days'])) : null;
            if ($how['kind'] !== 'times') {
                $new->ends_at = null;
            } elseif ($days !== null) {
                $new->ends_at = MedicineTimes::endsAt($new, $days);
            } elseif (! $m->ends_at) {
                // hours set for the first time: the doctor's duration counts from now
                $new->ends_at = $m->kind === 'unset' && $m->prescription ? MedicineTimes::endsAt($new, MedicineTimes::days($m->prescription->duration)) : null;
            } else {
                $new->ends_at = $m->ends_at->max($new->starts_at);
            }
            if (self::past($m) && $m->kind !== 'unset') {
                $new->created_by = $user_id;
                $new->save();
                self::end($m, 'changed', null, $user_id, $new->id);

                return $new;
            }
            $m->fill(['kind' => $new->kind, 'times' => $new->times, 'every_days' => $new->every_days, 'gap_hours' => $new->gap_hours, 'starts_at' => $new->starts_at, 'ends_at' => $new->ends_at])->save();

            return $m;
        });
    }

    /** Off the chart. A nurse does it on a doctor's word ($doctor_id), except for what is not to be given on the ward. */
    public static function stop(WardMedicine $m, $reason, $note, $doctor_id, $user): void
    {
        if ($m->status !== 'active') {
            throw new MedicineChartException(__('medchart.was_stopped', ['drug' => $m->drug_name]));
        }
        if (! in_array($reason, self::STOPS, true)) {
            throw new MedicineChartException(__('medchart.stop_why'));
        }
        $note = trim((string) $note);
        if ($reason === 'other' && mb_strlen($note) < 3) {
            throw new MedicineChartException(__('medchart.stop_other'));
        }
        if (! self::mayPrescribe($user) && $reason !== 'not_ward') {
            $doctor = User::where('business_id', $m->business_id)->find((int) $doctor_id);
            if (! $doctor) {
                throw new MedicineChartException(__('medchart.stop_who'));
            }
            $note = trim(__('medchart.told_by', ['name' => trim($doctor->user_full_name)]).($note ? ' '.$note : ''));
        }
        DB::transaction(fn () => self::end($m, $reason, $note, $user->id));
    }

    /** Back on the chart (stopped by mistake, or to take up again), from the next round. */
    public static function resume(WardMedicine $m, $user_id): WardMedicine
    {
        if ($m->status !== 'stopped' || $m->replaced_by_id) {
            throw new MedicineChartException(__('medchart.cannot_resume'));
        }

        return DB::transaction(function () use ($m, $user_id) {
            Admission::where('id', $m->admission_id)->lockForUpdate()->first();
            $new = $m->replicate(['stopped_at', 'stopped_by', 'stop_reason', 'stop_note', 'replaced_by_id']);
            $new->status = 'active';
            $new->created_by = $user_id;
            $last = $m->given()->valid()->where('status', 'given')->max('administered_at');
            $new->starts_at = $m->kind === 'times' ? MedicineTimes::nextRound($m->times ?: ['08:00'], now(), $last ? Carbon::parse($last) : null, MedicineTimes::minGap($m->times ?: ['08:00'], $m->every_days)) : now()->startOfMinute();
            if ($new->ends_at && $new->ends_at->lt($new->starts_at)) {
                $new->ends_at = null;
            }
            $new->save();
            $m->replaced_by_id = $new->id;
            $m->save();

            return $new;
        });
    }

    /** A medicine told to the nurse by a doctor (telephone, at the bedside): on the chart at once, the doctor confirms after. */
    public static function add(Admission $a, array $in, $user): WardMedicine
    {
        if ($a->status !== 'active') {
            throw new MedicineChartException(__('lang_v1.admission_not_active'));
        }
        $name = trim(preg_replace('/\s+/u', ' ', (string) ($in['drug_name'] ?? '')));
        $dose = trim((string) ($in['dose'] ?? ''));
        if (mb_strlen($name) < 3) {
            throw new MedicineChartException(__('medchart.add_name'));
        }
        if ($dose === '') {
            throw new MedicineChartException(__('medchart.add_dose'));
        }
        $how = self::readForm($in);
        $self = self::mayPrescribe($user) && ClinicQueue::isDoctor($user, $a->business_id);
        $doctor = $self ? $user : User::where('business_id', $a->business_id)->find((int) ($in['ordered_by'] ?? 0));
        if (! $doctor) {
            throw new MedicineChartException(__('medchart.add_doctor'));
        }
        $why = trim((string) ($in['allergy_reason'] ?? ''));
        $hit = ClinicAllergies::match(ClinicAllergies::rulesFor($a->contact_id), $name);
        if ($hit && mb_strlen($why) < 3) {
            throw MedicineChartException::ask([0 => ['msgs' => [$hit['message'].' '.__('wardcare.allergy_stop')], 'why' => true]]);
        }
        $m = new WardMedicine($how + ['business_id' => $a->business_id, 'admission_id' => $a->id, 'contact_id' => $a->contact_id, 'drug_name' => mb_substr($name, 0, 191), 'dose' => mb_substr($dose, 0, 170),
            'route' => mb_substr(trim((string) ($in['route'] ?? '')), 0, 60) ?: null, 'instructions' => trim((string) ($in['instructions'] ?? '')) ?: null, 'starts_at' => now()->startOfMinute(), 'status' => 'active',
            'ordered_by' => $doctor->id, 'by_word' => ! $self, 'confirmed_at' => $self ? now() : null, 'confirmed_by' => $self ? $user->id : null, 'allergy_reason' => $hit ? mb_substr($why, 0, 191) : null, 'created_by' => $user->id]);
        if ($how['kind'] === 'times' && ($in['first'] ?? 'now') === 'round') {
            $m->starts_at = MedicineTimes::nextRound($how['times'], now());
        }
        $m->ends_at = MedicineTimes::endsAt($m, max(0, min(365, (int) ($in['days'] ?? 0))));
        $m->save();

        return $m;
    }

    // ------------------------------------------------------------------ the activity bubble

    /** For the nurse: what is late and what is to give now in their ward. null when nothing. */
    public static function forNurse($business_id, $user): ?array
    {
        if (! self::ready()) {
            return null;
        }
        $ward = $user->clinic_ward_id ?: null;
        $ids = DB::table('ward_medicines as w')->join('admissions as a', 'a.id', '=', 'w.admission_id')->where('w.business_id', $business_id)->where('w.status', 'active')
            ->whereIn('w.kind', ['times', 'once'])->where('a.status', 'active')->whereNull('a.deleted_at')->when($ward, fn ($x) => $x->where('a.ward_id', $ward))->pluck('w.id');
        $meds = WardMedicine::whereIn('id', $ids)->get()->keyBy('id');
        $late = $due = 0;
        $who = [];
        $newest = null;
        foreach (self::doses($meds, now()->subMinutes(self::CLOSED + 5), now()->addMinutes(self::EARLY)) as $id => $l) {
            foreach ($l as $d) {
                if (in_array($d['state'], ['late', 'due'], true)) {
                    $d['state'] === 'late' ? $late++ : $due++;
                    $who[$meds[$id]->admission_id] = 1;
                    $newest = $newest ? $newest->max($d['due']) : $d['due'];
                }
            }
        }
        if (! $late && ! $due) {
            return null;
        }

        return ['late' => $late, 'due' => $due, 'patients' => count($who), 'key' => 'med'.$newest->format('dHi').($late ? 'L' : ''), 'ward' => $ward ? DB::table('wards')->where('id', $ward)->value('name') : null];
    }

    /** For the doctor: a medicine not given twice running (or one to give at once, not given), and medicines given on their word. */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! self::ready()) {
            return [];
        }
        $out = [];
        $mine = fn () => WardMedicine::where('business_id', $business_id)->where('status', 'active')->whereHas('admission', fn ($a) => $a->where('status', 'active'));
        $meds = $mine()->whereIn('kind', ['times', 'once'])
            ->where(fn ($w) => $w->where('ordered_by', $user_id)->orWhereHas('admission', fn ($a) => $a->where('admitting_doctor_id', $user_id)))
            ->whereHas('given', fn ($g) => $g->valid()->where('status', '!=', 'given')->where('administered_at', '>=', now()->subHours(36)))
            ->with(['admission.patient', 'admission.ward'])->limit(60)->get();
        foreach ($meds as $m) {
            $last = $m->given()->valid()->orderByDesc('due_at')->orderByDesc('id')->limit(2)->get();
            $r = $last->first();
            if (! $r || $r->status === 'given' || ($m->kind === 'times' && $last->where('status', '!=', 'given')->count() < 2) || isset($seen['mng'.$r->id])) {
                continue;
            }
            $out[] = ['key' => 'mng'.$r->id, 'kind' => 'critical', 'urgent' => true, 'icon' => 'fa-pills', 'title' => __('medchart.al_not_given', ['drug' => $m->drug_name, 'name' => optional($m->admission->patient)->name]),
                'sub' => ($r->reason ? __('medchart.r_'.$r->reason) : __('lang_v1.mar_'.$r->status)).' · '.optional($m->admission->ward)->name.' · '.$r->administered_at->format('d/m H:i')];
        }
        foreach ($mine()->where('by_word', 1)->whereNull('confirmed_at')->where('ordered_by', $user_id)->with(['admission.patient', 'createdBy'])->limit(10)->get() as $m) {
            $out[] = ['key' => 'mwd'.$m->id, 'kind' => 'result', 'urgent' => false, 'icon' => 'fa-signature', 'peek' => __('medchart.al_peek_confirm'), 'title' => __('medchart.al_confirm', ['drug' => $m->drug_name, 'name' => optional($m->admission->patient)->name]),
                'sub' => __('medchart.al_confirm_sub', ['name' => trim(optional($m->createdBy)->user_full_name), 'time' => $m->created_at->format('d/m H:i')])];
        }

        return $out;
    }

    // ------------------------------------------------------------------ the follow-up (matron)

    /** Doses due in these days: on time, late, not given and why, nothing recorded; by ward, and the list to look at. */
    public static function followUp($business_id, $from, $to, $ward_id = null): array
    {
        $from = Carbon::parse($from)->startOfDay();
        $to = Carbon::parse($to)->endOfDay()->min(now());
        $zero = ['due' => 0, 'on_time' => 0, 'late' => 0, 'not_given' => 0, 'none' => 0];
        $t = $zero;
        $wards = $reasons = $list = [];
        $meds = WardMedicine::where('business_id', $business_id)->whereIn('kind', ['times', 'once'])->where('starts_at', '<=', $to)
            ->where(fn ($q) => $q->whereNull('stopped_at')->orWhere('stopped_at', '>=', $from))->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>=', $from))
            ->whereHas('admission', fn ($a) => $a->when($ward_id, fn ($q) => $q->where('ward_id', $ward_id))->where(fn ($w) => $w->whereNull('discharge_date')->orWhere('discharge_date', '>=', $from)))
            ->with(['admission.patient', 'admission.ward'])->get()->keyBy('id');
        foreach ($meds as $m) {
            if ($m->admission->discharge_date) {
                $end = Carbon::parse($m->admission->discharge_date);
                $m->ends_at = $m->ends_at ? $m->ends_at->min($end) : $end;
            }
        }
        foreach ($meds->chunk(300) as $chunk) {
            foreach (self::doses($chunk, $from, $to) as $id => $l) {
                $m = $meds[$id];
                $w = optional($m->admission->ward)->name ?: '—';
                foreach ($l as $d) {
                    if (in_array($d['state'], ['next', 'due', 'off'], true)) {
                        continue; // still in time
                    }
                    $k = $d['state'] === 'given' ? ($d['late_min'] > self::LATE ? 'late' : 'on_time') : ($d['state'] === 'not_given' ? 'not_given' : 'none');
                    $wards[$w] = $wards[$w] ?? $zero;
                    foreach (['due', $k] as $x) {
                        $t[$x]++;
                        $wards[$w][$x]++;
                    }
                    if ($k === 'not_given') {
                        $r = $d['rec']->reason ?: 'other';
                        $reasons[$r] = ($reasons[$r] ?? 0) + 1;
                    }
                    if ($k === 'not_given' || $k === 'none') {
                        $list[] = ['m' => $m, 'due' => $d['due'], 'rec' => $d['rec'], 'k' => $d['state'] === 'late' ? 'late_open' : $k];
                    }
                }
            }
        }
        arsort($reasons);
        ksort($wards);
        usort($list, fn ($a, $b) => $b['due'] <=> $a['due']);

        return ['total' => $t, 'wards' => $wards, 'reasons' => $reasons, 'more' => max(0, count($list) - 500), 'list' => array_slice($list, 0, 500), 'from' => $from, 'to' => $to];
    }
}
