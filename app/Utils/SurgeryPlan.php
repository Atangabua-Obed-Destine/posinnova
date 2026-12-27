<?php

namespace App\Utils;

use App\AnaesthesiaVisit;
use App\Consultation;
use App\Contact;
use App\Procedure;
use App\SurgeryAsk;
use App\TheatreBooking;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: before an operation (the day itself: App\Utils\TheatreSafety).
 *
 *  - ASKED: a doctor says in the consultation that the patient needs an operation. Nobody has to know the day: it waits on
 *    a list, with what we wait for (money, tests...) and when to ask the patient again, until a day is chosen or it is not
 *    needed any more. A booking that is cancelled but still needed goes back to the list.
 *  - THE ANAESTHETIST'S VISIT: what was asked and found, the ASA class, the anaesthesia, the hours without food, and the
 *    decision: yes / yes when something is done / not now / no. A new visit never erases the one before: the latest counts.
 *    It may be made before the day is chosen; it then follows the patient to the booking.
 *  - The hospital decides what a missing visit means (anv_need): nothing, it is said, or a reason is asked. A "not now",
 *    a "no" or a condition not done always asks for a reason before the anaesthesia. Never for a life in danger.
 */
class SurgeryPlan
{
    const WAITING = ['money', 'tests', 'patient', 'visit', 'place', 'other'];

    const DROPS = ['refused', 'elsewhere', 'better', 'died', 'mistake', 'other'];

    const DECISIONS = ['fit', 'fit_if', 'later', 'no'];

    const NEED = ['off', 'say', 'ask'];

    const ILL = ['pressure', 'heart', 'lungs', 'diabetes', 'sickle', 'epilepsy', 'kidney', 'liver', 'bleeding', 'reflux', 'thyroid', 'cold', 'malaria'];

    /** Reasons to cancel after which the operation is still needed: what we then wait for. */
    const STILL = ['not_fit' => 'visit', 'not_fasted' => 'place', 'no_blood' => 'tests', 'no_tests' => 'tests', 'no_money' => 'money', 'no_staff' => 'place', 'no_power' => 'place', 'emergency' => 'place', 'absent' => 'patient', 'other' => 'other'];

    protected static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('surgery_asks') && Schema::hasTable('anaesthesia_visits');
    }

    public static function on($business_id): bool
    {
        return self::ready() && TheatreSafety::available() && ClinicSettings::sectionOn($business_id, 'theatre');
    }

    // ------------------------------------------------------------------ who may

    /** Say that a patient needs an operation: whoever consults, whoever books. */
    public static function mayAsk($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('consultation.create') || $u->can('theatre.book');
    }

    /** The anaesthetist's visit: those who work in the theatre. */
    public static function mayVisit($u = null): bool
    {
        return TheatreSafety::mayRun($u);
    }

    // ------------------------------------------------------------------ asked by a doctor

    /** The few questions of the request, checked: [what is wrong by field, the values]. */
    public static function readAsk($business_id, array $in): array
    {
        $err = [];
        $text = fn ($k, $n) => ($t = trim((string) ($in[$k] ?? ''))) !== '' ? mb_substr($t, 0, $n) : null;
        $p = ! empty($in['procedure_id']) ? Procedure::forBusiness($business_id)->find((int) $in['procedure_id']) : null;
        $name = $p ? $p->name : $text('name', 190);
        if (! $name || mb_strlen($name) < 3) {
            $err['procedure_id'] = __('oppre.e_op');
        }
        if (! in_array($in['urgency'] ?? '', TheatreSafety::URGENCY, true)) {
            $err['urgency'] = __('theatre.e_urgency');
        }

        return [$err, ['procedure_id' => optional($p)->id, 'procedure_name' => $name, 'urgency' => $in['urgency'] ?? 'planned', 'side' => in_array($in['side'] ?? '', TheatreSafety::SIDES, true) ? $in['side'] : null,
            'diagnosis' => $text('diagnosis', 250), 'note' => $text('note', 1000)]];
    }

    /** An operation asked for: once per patient and operation (asked again: the request is brought up to date). */
    public static function ask($business_id, Contact $patient, array $d, $user_id, ?Consultation $c = null): SurgeryAsk
    {
        if (optional($patient->patientDetails)->deceased_at) {
            throw new TheatreException(__('theatre.e_deceased'));
        }

        return DB::transaction(function () use ($business_id, $patient, $d, $user_id, $c) {
            Contact::whereKey($patient->id)->lockForUpdate()->value('id'); // pressed twice = once
            $open = SurgeryAsk::forBusiness($business_id)->where('contact_id', $patient->id)->where('status', 'open')->orderByDesc('id')->get();
            $a = ($c ? $open->firstWhere('consultation_id', $c->id) : null)
                ?: $open->first(fn ($x) => $d['procedure_id'] ? (int) $x->procedure_id === (int) $d['procedure_id'] : ! $x->procedure_id && mb_strtolower($x->procedure_name) === mb_strtolower($d['procedure_name']));
            if ($a) {
                $a->update(array_filter($d, fn ($v, $k) => $v !== null || in_array($k, ['procedure_id', 'side'], true), ARRAY_FILTER_USE_BOTH));

                return $a;
            }
            $stay = WardCare::activeAdmission($business_id, $patient->id);

            return SurgeryAsk::create($d + ['business_id' => $business_id, 'contact_id' => $patient->id, 'consultation_id' => optional($c)->id, 'visit_id' => optional($c)->visit_id ?: optional($stay)->visit_id,
                'admission_id' => optional($stay)->id, 'asked_by' => $user_id, 'asked_at' => now(), 'status' => 'open']);
        });
    }

    /** The request written in this consultation: still open, or the last one. */
    public static function ofConsultation(?Consultation $c): ?SurgeryAsk
    {
        return $c && self::ready() ? SurgeryAsk::forBusiness($c->business_id)->where('consultation_id', $c->id)->with(['booking', 'by', 'anaesthesiaVisits'])->orderByRaw("status = 'open' desc")->orderByDesc('id')->first() : null;
    }

    /** From the consultation form (op[...]): [what is refused or null, the values, or null when the box is not on the page]. */
    public static function readForm($business_id, $op): array
    {
        if (! is_array($op) || empty($op['present']) || ! self::on($business_id) || ! self::mayAsk()) {
            return [null, null];
        }
        if (empty($op['want'])) {
            return [null, []];
        }
        [$err, $d] = self::readAsk($business_id, $op);

        return [$err ? __('oppre.box').': '.implode(' ', $err) : null, $d];
    }

    public static function saveForm(Consultation $c, ?array $d, $user_id): void
    {
        if ($d === null) {
            return;
        }
        $had = self::ofConsultation($c);
        if ($had && $had->status === 'booked') {
            return; // a day is chosen: it is changed on the programme
        }
        if ($d) {
            $why = trim(preg_replace('/\s+/', ' ', (string) $c->diagnosis));
            self::ask($c->business_id, $c->patient()->with('patientDetails')->first(), array_replace($d, ['diagnosis' => $why !== '' ? mb_substr($why, 0, 250) : null]), $user_id, $c);
        } elseif ($had && $had->status === 'open') {
            self::drop($had, 'mistake', null, $user_id); // unticked before the consultation was finished
        }
    }

    private static function mustBeOpen(SurgeryAsk $a): void
    {
        if ($a->status !== 'open') {
            throw new TheatreException(__($a->status === 'booked' ? 'oppre.e_booked' : 'oppre.e_closed'));
        }
    }

    public static function waiting(SurgeryAsk $a, array $in): void
    {
        self::mustBeOpen($a);
        $w = in_array($in['waiting'] ?? '', self::WAITING, true) ? $in['waiting'] : null;
        $on = self::date($in['call_on'] ?? null, 'call_on');
        $note = trim((string) ($in['waiting_note'] ?? ''));
        if (! $w && ! $on && $note === '') {
            throw TheatreException::items(['waiting' => __('oppre.e_waiting')]);
        }
        $a->update(['waiting' => $w, 'call_on' => $on, 'waiting_note' => $note !== '' ? mb_substr($note, 0, 250) : null]);
    }

    /** A day to come, or nothing. */
    private static function date($v, $field): ?string
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }
        try {
            $d = Carbon::createFromFormat('Y-m-d', $v)->startOfDay();
        } catch (\Exception $e) {
            throw TheatreException::items([$field => __('oppre.e_date')]);
        }
        if ($d->lt(today()) || $d->gt(today()->addYears(2))) {
            throw TheatreException::items([$field => __('oppre.e_date')]);
        }

        return $d->toDateString();
    }

    public static function drop(SurgeryAsk $a, $reason, $note, $user_id): void
    {
        self::mustBeOpen($a);
        $note = trim((string) $note);
        if (! in_array($reason, self::DROPS, true)) {
            throw TheatreException::items(['drop_reason' => __('oppre.e_drop')]);
        }
        if ($reason === 'other' && mb_strlen($note) < 3) {
            throw TheatreException::items(['drop_note' => __('theatre.e_why_words')]);
        }
        $a->update(['status' => 'dropped', 'drop_reason' => $reason, 'drop_note' => $note !== '' ? mb_substr($note, 0, 250) : null, 'closed_at' => now(), 'closed_by' => $user_id]);
    }

    /** Back on the list. */
    public static function reopen(SurgeryAsk $a): void
    {
        if ($a->status === 'booked' && in_array(optional($a->booking)->status, ['scheduled', 'in_progress', 'completed'], true)) {
            throw new TheatreException(__('oppre.e_booked'));
        }
        if (optional(optional($a->patient)->patientDetails)->deceased_at) {
            throw new TheatreException(__('theatre.e_deceased'));
        }
        $a->update(['status' => 'open', 'drop_reason' => null, 'drop_note' => null, 'closed_at' => null, 'closed_by' => null]);
    }

    /** A day was chosen (TheatreSafety::book): the request is answered, and a visit already made follows the patient. */
    public static function booked(TheatreBooking $b, $ask_id, $user_id): void
    {
        if (! self::ready()) {
            return;
        }
        $a = SurgeryAsk::forBusiness($b->business_id)->where('contact_id', $b->contact_id)->where('status', 'open')->orderByDesc('id')->get()
            ->first(fn ($x) => $ask_id ? (int) $x->id === (int) $ask_id : (int) $x->procedure_id === (int) $b->procedure_id);
        if (! $a) {
            return;
        }
        $was = $a->theatre_booking_id;
        $a->update(['status' => 'booked', 'theatre_booking_id' => $b->id, 'waiting' => null, 'waiting_note' => null, 'call_on' => null, 'closed_at' => now(), 'closed_by' => $user_id]);
        CaesareanCare::booked($b, $a, $was); // asked by the labour ward: the decision is tied to the operation
        // seen before the day was chosen, or for the day that was cancelled (another operation: self::state asks for a new visit)
        AnaesthesiaVisit::forBusiness($b->business_id)->where('contact_id', $b->contact_id)
            ->where(fn ($q) => $q->where('surgery_ask_id', $a->id)->when($was, fn ($w) => $w->orWhere('theatre_booking_id', $was)))->get()->each->update(['theatre_booking_id' => $b->id, 'surgery_ask_id' => $a->id]);
        if ($v = AnaesthesiaVisit::where('theatre_booking_id', $b->id)->orderByDesc('id')->first()) {
            $b->update(array_filter(['anaesthesia' => $b->anaesthesia ? null : $v->anaesthesia, 'blood_units' => $b->blood_units ? null : $v->blood_units]));
        }
    }

    /** The day is cancelled: still needed, it goes back to the list by itself when it came from there. */
    public static function cancelled(TheatreBooking $b): void
    {
        $a = self::ready() ? SurgeryAsk::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->where('status', 'booked')->first() : null;
        if (! $a) {
            return;
        }
        self::follow($b, $a);
        if (isset(self::STILL[$b->cancel_reason])) {
            $a->update(['status' => 'open', 'waiting' => self::STILL[$b->cancel_reason], 'waiting_note' => $b->cancel_note, 'closed_at' => null, 'closed_by' => null]);
        } else {
            $a->update(['status' => 'dropped', 'drop_reason' => $b->cancel_reason === 'died' ? 'died' : 'refused', 'drop_note' => $b->cancel_note]);
        }
    }

    /** A visit written for that day is still the visit of the request. */
    private static function follow(TheatreBooking $b, SurgeryAsk $a): void
    {
        AnaesthesiaVisit::where('theatre_booking_id', $b->id)->whereNull('surgery_ask_id')->get()->each->update(['surgery_ask_id' => $a->id]);
    }

    /** Cancelled by mistake. */
    public static function restored(TheatreBooking $b): void
    {
        if (self::ready()) {
            SurgeryAsk::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->where('status', '!=', 'booked')->get()->each->update(['status' => 'booked', 'drop_reason' => null, 'drop_note' => null, 'waiting' => null, 'waiting_note' => null, 'call_on' => null]);
        }
    }

    /** A cancelled booking that did not come from the list, and is still needed: to the list. */
    public static function keep(TheatreBooking $b, $user_id): SurgeryAsk
    {
        if ($b->status !== 'cancelled') {
            throw new TheatreException(__('theatre.e_not_cancelled'));
        }
        if ($a = SurgeryAsk::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->first()) {
            if ($a->status !== 'open') {
                self::reopen($a);
            }

            return $a;
        }
        $a = self::ask($b->business_id, $b->patient, ['procedure_id' => $b->procedure_id, 'procedure_name' => $b->procedure_name, 'urgency' => $b->urgency ?: 'planned', 'side' => $b->side, 'diagnosis' => $b->diagnosis, 'note' => $b->preop_notes ? mb_substr($b->preop_notes, 0, 1000) : null], $user_id);
        $a->update(['theatre_booking_id' => $b->id, 'waiting' => self::STILL[$b->cancel_reason] ?? null]);
        self::follow($b, $a);

        return $a;
    }

    /** Open requests, the most pressing first. */
    public static function waitingList($business_id, $contact_id = null)
    {
        if (! self::ready()) {
            return collect();
        }

        return SurgeryAsk::forBusiness($business_id)->where('status', 'open')->when($contact_id, fn ($q) => $q->where('contact_id', $contact_id))
            ->whereDoesntHave('patient.patientDetails', fn ($q) => $q->whereNotNull('deceased_at'))
            ->with(['patient.patientDetails', 'by', 'anaesthesiaVisits.by'])->orderByRaw("FIELD(urgency, 'emergency', 'urgent', 'planned')")
            ->orderByRaw('CASE WHEN call_on IS NOT NULL AND call_on <= ? THEN 0 ELSE 1 END', [today()->toDateString()])->orderBy('asked_at')->limit(300)->get();
    }

    // ------------------------------------------------------------------ the anaesthetist's visit

    /** What is already known, to begin the visit with: the last weight and height, the last signs, the last medicines. */
    public static function known($business_id, $contact_id): array
    {
        $last = fn ($col) => Consultation::forBusiness($business_id)->where('contact_id', $contact_id)->whereNotNull($col)->where($col, '>', 0)->where('created_at', '>=', now()->subDays(180))->orderByDesc('id')->value($col);
        $w = DB::table('nursing_vitals')->where('business_id', $business_id)->where('contact_id', $contact_id)->where('weight', '>', 0)->where('observed_at', '>=', now()->subDays(60))->orderByDesc('observed_at')->value('weight');
        $rx = \App\ConsultationPrescription::whereIn('consultation_id', Consultation::forBusiness($business_id)->where('contact_id', $contact_id)->where('created_at', '>=', now()->subDays(60))->orderByDesc('id')->limit(3)->pluck('id'))
            ->with(['product', 'variation'])->orderByDesc('id')->limit(8)->get()->map(fn ($r) => trim($r->displayName().' '.$r->strength))->filter()->unique()->values()->all();

        return ['weight' => ($x = $w ?: $last('vitals_weight')) ? (float) $x : null, 'height' => ($h = $last('vitals_height')) ? (float) $h : null, 'medicines' => $rx,
            'signs' => DB::table('nursing_vitals')->where('business_id', $business_id)->where('contact_id', $contact_id)->where('observed_at', '>=', now()->subDays(2))->orderByDesc('observed_at')->first()];
    }

    /** Not asleep yet: a visit can still be written. */
    public static function before(TheatreBooking $b): bool
    {
        return $b->status === 'scheduled' && ! $b->checks->contains('step', 'sign_in');
    }

    /** The visit, read and checked. */
    private static function readVisit(array $in): array
    {
        $err = [];
        $text = fn ($k, $n) => ($t = trim((string) ($in[$k] ?? ''))) !== '' ? mb_substr($t, 0, $n) : null;
        $pick = fn ($k, $l) => in_array($in[$k] ?? '', $l, true) ? $in[$k] : null;
        $ill = array_values(array_intersect(self::ILL, (array) ($in['ill'] ?? [])));
        if (! $ill && empty($in['ill_none']) && ! $text('ill_words', 500)) {
            $err['ill'] = __('oppre.e_ill');
        }
        $before = $pick('before', ['never', 'well', 'problem']);
        if (! $before) {
            $err['before'] = __('oppre.e_before');
        } elseif ($before === 'problem' && ! $text('before_words', 500)) {
            $err['before'] = __('oppre.e_before_words');
        }
        try {
            $vit = TheatreSafety::readVitals($in);
        } catch (TheatreException $e) {
            $vit = [];
            $err += $e->items ?: ['pulse' => $e->getMessage()];
        }
        $size = [];
        foreach (['weight' => [0.3, 350], 'height' => [25, 230]] as $k => [$min, $max]) {
            $v = str_replace(',', '.', trim((string) ($in[$k] ?? '')));
            if ($v !== '' && (! is_numeric($v) || $v < $min || $v > $max)) {
                $err[$k] = __('oppre.e_'.$k);
            }
            $size[$k] = $v !== '' && is_numeric($v) ? round((float) $v, 1) : null;
        }
        $asa = (int) ($in['asa'] ?? 0);
        if ($asa < 1 || $asa > 5) {
            $err['asa'] = __('oppre.e_asa');
        }
        $an = $pick('anaesthesia', TheatreSafety::ANAESTHESIA);
        if (! $an) {
            $err['anaesthesia'] = __('oppre.e_anaesthesia');
        }
        $dec = $pick('decision', self::DECISIONS);
        if (! $dec) {
            $err['decision'] = __('oppre.e_decision');
        } elseif ($dec !== 'fit' && mb_strlen((string) $text('decision_note', 500)) < 3) {
            $err['decision_note'] = __('oppre.e_note_'.$dec);
        }
        $hours = [];
        foreach (['no_food' => 24, 'no_water' => 12] as $k => $max) {
            $v = trim((string) ($in[$k] ?? ''));
            if ($an !== 'local' && ($v === '' || ! ctype_digit($v) || (int) $v > $max)) {
                $err[$k] = __('oppre.e_hours');
            }
            $hours[$k] = $an === 'local' || ! ctype_digit($v) ? null : (int) $v;
        }
        if (! isset($err['no_food']) && ! isset($err['no_water']) && $hours['no_food'] !== null && $hours['no_food'] < $hours['no_water']) {
            $err['no_food'] = __('oppre.e_food_water');
        }
        $again = null;
        try {
            $again = $dec === 'later' ? self::date($in['again_on'] ?? null, 'again_on') : null;
        } catch (TheatreException $e) {
            $err += $e->items;
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        $answers = array_filter(['ill' => $ill, 'ill_none' => ! $ill && ! empty($in['ill_none']), 'ill_words' => $text('ill_words', 500), 'before' => $before, 'before_words' => $text('before_words', 500),
            'family' => $pick('family', ['yes', 'no']), 'medicines' => $text('medicines', 1000), 'smoke' => $pick('smoke', ['yes', 'no']), 'alcohol' => $pick('alcohol', ['yes', 'no']), 'pregnant' => $pick('pregnant', ['yes', 'no', 'maybe']),
            'mallampati' => $pick('mallampati', ['1', '2', '3', '4']), 'mouth' => $pick('mouth', ['ok', 'little']), 'neck' => $pick('neck', ['ok', 'little']), 'teeth' => $pick('teeth', ['ok', 'loose', 'false']),
            'chest' => $pick('chest', ['ok', 'not']), 'chest_words' => $text('chest_words', 500), 'tests' => $text('tests', 500)] + $size + $vit, fn ($v) => $v !== null && $v !== [] && $v !== false);

        return $hours + ['answers' => $answers, 'asa' => $asa, 'difficult' => ! empty($in['difficult']), 'anaesthesia' => $an, 'blood_units' => max(0, min(20, (int) ($in['blood_units'] ?? 0))),
            'medicines_note' => $text('medicines_note', 1000), 'orders' => $text('orders', 1000), 'decision' => $dec, 'decision_note' => $dec === 'fit' ? null : $text('decision_note', 500), 'again_on' => $again];
    }

    /** What does not go with a "yes", asked about once. */
    private static function doubts($business_id, $contact_id, array $d): array
    {
        $out = [];
        if (in_array($d['decision'], ['fit', 'fit_if'], true)) {
            if ($d['asa'] >= 4) {
                $out[] = __('oppre.q_asa', ['n' => $d['asa']]);
            }
            $v = (object) (array_intersect_key($d['answers'], TheatreSafety::VITALS) + array_fill_keys(array_keys(TheatreSafety::VITALS), null));
            if (WardCare::danger($v, VisitChecks::ageOf($contact_id))) {
                $out[] = __('theatre.q_vitals', ['v' => WardCare::vitalsLine($v)]);
            }
            foreach (DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->where('r.business_id', $business_id)->where('r.contact_id', $contact_id)->whereNull('r.deleted_at')
                ->where('l.result_flag', 'critical')->where('r.resulted_at', '>=', now()->subDays(14))->orderByDesc('r.resulted_at')->limit(3)->get(['l.test_name', 'l.result_value', 'l.unit', 'r.resulted_at']) as $l) {
                $out[] = __('theatre.w_critical', ['test' => $l->test_name, 'value' => mb_strimwidth(trim(preg_replace('/\s+/', ' ', strip_tags((string) $l->result_value))).' '.$l->unit, 0, 60, '…'), 'date' => Carbon::parse($l->resulted_at)->format('d/m')]);
            }
            if (($d['answers']['pregnant'] ?? '') === 'maybe') {
                $out[] = __('oppre.q_pregnant');
            }
        }
        if ($d['orders'] && ($hit = ClinicAllergies::match(ClinicAllergies::rulesFor($contact_id), $d['orders']))) {
            $out[] = $hit['message'];
        }

        return $out;
    }

    /** The visit is written. $on: the booking, or the request that waits for a day. */
    public static function visit($on, array $in, $user_id): AnaesthesiaVisit
    {
        $is_booking = $on instanceof TheatreBooking;
        if ($is_booking ? ! self::before($on) : $on->status !== 'open') {
            throw new TheatreException(__($is_booking ? 'theatre.e_started' : 'oppre.e_closed'));
        }
        $d = self::readVisit($in);
        $why = mb_substr(trim((string) ($in['why'] ?? '')), 0, 190);
        if (($ask = self::doubts($on->business_id, $on->contact_id, $d)) && mb_strlen($why) < 3) {
            throw TheatreException::ask($ask, true);
        }

        return DB::transaction(function () use ($on, $is_booking, $d, $in, $user_id, $ask, $why) {
            $on = $is_booking ? TheatreBooking::lockForUpdate()->findOrFail($on->id) : SurgeryAsk::lockForUpdate()->findOrFail($on->id);
            $last = $on->anaesthesiaVisits()->first();
            if ($last && (int) $last->done_by === (int) $user_id && $last->created_at->gt(now()->subSeconds(20)) && empty($in['charge']) === ! $last->fee_transaction_id
                && $last->answers == $d['answers'] && ! array_diff_assoc(array_map('strval', array_diff_key($d, ['answers' => 1, 'again_on' => 1])), array_map(fn ($x) => is_array($x) ? '' : (string) $x, $last->only(array_keys($d))))) {
                return $last; // pressed twice
            }
            $v = AnaesthesiaVisit::create($d + ['business_id' => $on->business_id, 'contact_id' => $on->contact_id, 'theatre_booking_id' => $is_booking ? $on->id : null, 'surgery_ask_id' => $is_booking ? null : $on->id, 'procedure_id' => $on->procedure_id,
                'why_anyway' => $ask ? $why : null, 'done_at' => now(), 'done_by' => $user_id]);
            if ($is_booking) {
                // what the anaesthetist decided is what the theatre and the ward read
                $on->update(['anaesthesia' => $d['anaesthesia'], 'blood_units' => $d['blood_units'], 'anaesthetist_id' => $on->anaesthetist_id ?: $user_id]);
            } elseif ($d['decision'] === 'later') {
                $on->update(['waiting' => 'visit', 'waiting_note' => mb_substr($d['decision_note'], 0, 250), 'call_on' => $d['again_on'] ?: $on->call_on]);
            } elseif ($on->waiting === 'visit') {
                $on->update(['waiting' => null, 'waiting_note' => null, 'call_on' => null]);
            }
            if (! empty($in['charge']) && ! $on->anaesthesiaVisits()->whereNotNull('fee_transaction_id')->exists()) {
                self::bill($v, $user_id);
            }

            return $v;
        });
    }

    /** The visit on the patient's bill: once for an operation, when the hospital has a price for it. */
    private static function bill(AnaesthesiaVisit $v, $user_id): void
    {
        $fee = self::fee($v->business_id);
        if ($fee <= 0) {
            return;
        }
        $stay = WardCare::activeAdmission($v->business_id, $v->contact_id);
        $location_id = $stay ? (new AdmissionBill())->locationFor($stay) : \App\BusinessLocation::where('business_id', $v->business_id)->value('id');
        $t = $location_id ? (new HospitalBillingUtil())->chargePatientFee(['business_id' => $v->business_id, 'contact_id' => $v->contact_id, 'amount' => $fee, 'charge_type' => 'consultation', 'description' => __('oppre.visit'),
            'location_id' => $location_id, 'visit_id' => optional($stay)->visit_id, 'admission_id' => optional($stay)->id, 'created_by' => $user_id, 'reference_type' => 'anaesthesia_visit']) : null;
        $v->update(['fee_transaction_id' => optional($t)->id]);
    }

    public static function fee($business_id): float
    {
        return (float) ClinicSettings::get($business_id, 'anv_fee');
    }

    /** "Yes, when...": it is done. */
    public static function condition(AnaesthesiaVisit $v, $user_id): void
    {
        if ($v->decision !== 'fit_if' || $v->cond_done_at) {
            throw new TheatreException(__('oppre.e_cond'));
        }
        $v->update(['cond_done_at' => now(), 'cond_done_by' => $user_id]);
        if ($v->ask && $v->ask->status === 'open' && $v->ask->waiting === 'visit') {
            $v->ask->update(['waiting' => null, 'waiting_note' => null, 'call_on' => null]);
        }
    }

    /**
     * Where the visit stands: [state, the latest visit].
     * none (nobody saw the patient) | old (too long ago, or for another operation) | fit | cond (a condition not done yet) | later | no | off (not needed)
     */
    public static function state($on): array
    {
        if (! self::ready()) {
            return ['off', null];
        }
        $v = $on->anaesthesiaVisits->first();
        if ($v) {
            $day = $on instanceof TheatreBooking ? $on->scheduled_at : now();
            if ($v->decision === 'later' || $v->decision === 'no') {
                return [$v->decision, $v];
            }
            if (($v->procedure_id && (int) $v->procedure_id !== (int) $on->procedure_id) || $v->done_at->lt($day->copy()->subDays(max(1, (int) ClinicSettings::get($v->business_id, 'anv_days'))))) {
                return ['old', $v];
            }

            return [$v->decision === 'fit_if' && ! $v->cond_done_at ? 'cond' : 'fit', $v];
        }
        $needed = ClinicSettings::get($on->business_id, 'anv_need') !== 'off' && $on->urgency !== 'emergency' && $on->anaesthesia !== 'local';

        return [$needed ? 'none' : 'off', null];
    }

    /** For the programme and the lists: [words, colour] or null. */
    public static function badge($on): ?array
    {
        if ($on instanceof TheatreBooking && ! self::before($on)) {
            return null;
        }
        [$s, $v] = self::state($on);
        if ($s === 'off') {
            return null;
        }

        return [__('oppre.b_'.$s, ['n' => optional($v)->asa]).($s === 'cond' ? ' '.mb_strimwidth($v->decision_note, 0, 60, '…') : ''), ['none' => 'mc-amber', 'old' => 'mc-amber', 'fit' => 'mc-green', 'cond' => 'mc-amber', 'later' => 'mc-red', 'no' => 'mc-red'][$s]];
    }

    /** Asked before the anaesthesia (TheatreSafety::record, sign_in): the words. */
    public static function worries(TheatreBooking $b): array
    {
        if ($b->urgency === 'emergency') {
            return [];
        }
        [$s, $v] = self::state($b);
        if (in_array($s, ['later', 'no', 'cond'], true)) {
            return [__('oppre.q_'.$s, ['why' => mb_strimwidth((string) $v->decision_note, 0, 160, '…')])];
        }

        return in_array($s, ['none', 'old'], true) && ClinicSettings::get($b->business_id, 'anv_need') === 'ask' ? [__('oppre.q_'.$s)] : [];
    }

    /** What the team must know, in one line each, from the latest visit. */
    public static function alerts(AnaesthesiaVisit $v): array
    {
        $a = $v->answers;
        $out = [];
        if ($v->difficult) {
            $out[] = __('oppre.w_difficult');
        }
        if (($a['before'] ?? '') === 'problem') {
            $out[] = __('oppre.w_before', ['why' => $a['before_words'] ?? '']);
        }
        if (($a['family'] ?? '') === 'yes') {
            $out[] = __('oppre.w_family');
        }
        if (in_array($a['pregnant'] ?? '', ['yes', 'maybe'], true)) {
            $out[] = __('oppre.w_pregnant_'.$a['pregnant']);
        }
        if (in_array($a['teeth'] ?? '', ['loose', 'false'], true)) {
            $out[] = __('oppre.w_teeth_'.$a['teeth']);
        }

        return $out;
    }

    public static function illnesses(AnaesthesiaVisit $v): string
    {
        $a = $v->answers;

        return collect($a['ill'] ?? [])->map(fn ($k) => __('oppre.ill_'.$k))->push($a['ill_words'] ?? null)->filter()->implode(', ') ?: __('oppre.ill_none');
    }

    // ------------------------------------------------------------------ without food: until when

    /** The last time to eat and to drink, from the hour of the operation; null under local anaesthesia. */
    public static function fasting(TheatreBooking $b): ?array
    {
        if ($b->anaesthesia === 'local' || ! self::ready()) {
            return null;
        }
        $v = $b->anaesthesiaVisits->first();
        $food = $v && $v->no_food !== null ? $v->no_food : (int) ClinicSettings::get($b->business_id, 'anv_food');
        $water = $v && $v->no_water !== null ? $v->no_water : (int) ClinicSettings::get($b->business_id, 'anv_water');
        $dob = optional(optional($b->patient)->patientDetails)->date_of_birth;

        return ['food' => $b->scheduled_at->copy()->subHours($food), 'water' => $b->scheduled_at->copy()->subHours($water),
            'milk' => $dob && Carbon::parse($dob)->gt(now()->subYears(2)) ? $b->scheduled_at->copy()->subHours(min($food, max($water, 4))) : null];
    }

    /** The same in words for the patient; an hour already past (an emergency) becomes "from now on". */
    public static function fastingWords(array $f): array
    {
        if ($f['water']->isPast()) {
            return [__('oppre.p_nothing_now')];
        }

        return array_values(array_filter([
            $f['food']->isPast() ? __('oppre.p_food_now') : __('oppre.p_food', ['time' => self::at($f['food'])]),
            $f['milk'] && $f['milk']->isFuture() ? __('oppre.p_milk', ['time' => self::at($f['milk'])]) : null,
            __('oppre.p_water', ['time' => self::at($f['water'])]),
        ]));
    }

    /** "Monday 28 December, 02:00" */
    public static function at(Carbon $t): string
    {
        return $t->copy()->locale(app()->getLocale())->isoFormat('dddd D MMMM').', '.$t->format('H:i');
    }

    /** What the patient does before the operation, line by line: the paper and the WhatsApp message say the same. */
    public static function advice(TheatreBooking $b): array
    {
        $out = [];
        $inside = (bool) WardCare::activeAdmission($b->business_id, $b->contact_id);
        $arrive = max(0, (int) ClinicSettings::get($b->business_id, 'anv_arrive'));
        if (! $inside && $b->scheduled_at->copy()->subHours($arrive)->isFuture()) {
            $out[] = __('oppre.p_come', ['time' => self::at($b->scheduled_at->copy()->subHours($arrive))]);
        }
        if ($f = self::fasting($b)) {
            $out = array_merge($out, self::fastingWords($f));
        } else {
            $out[] = __('oppre.p_local');
        }
        $v = $b->anaesthesiaVisits->first();
        $out[] = $v && $v->medicines_note ? __('oppre.p_medicines', ['words' => trim(preg_replace('/\s*\n\s*/', '; ', $v->medicines_note))]) : __('oppre.p_medicines_ask');
        $out[] = __('oppre.p_wash');
        $out[] = __('oppre.p_remove');
        if (! $inside) {
            $out[] = __('oppre.p_with');
        }
        $out[] = __('oppre.p_bring');
        $out[] = __('oppre.p_sick');
        foreach (preg_split('/\r?\n/', (string) ClinicSettings::get($b->business_id, 'anv_words')) as $l) {
            if (trim($l) !== '') {
                $out[] = trim($l);
            }
        }

        return $out;
    }

    public static function message(TheatreBooking $b): string
    {
        return __('oppre.wa_hello', ['patient' => optional($b->patient)->name, 'op' => $b->procedure_name, 'time' => self::at($b->scheduled_at)])."\n- ".implode("\n- ", self::advice($b))."\n".optional($b->business)->name;
    }

    // ------------------------------------------------------------------ the page "Before surgery", the calls

    /** Operations of the next days whose visit is missing, too old, to redo, or with a condition not done. */
    public static function toSee($business_id, $days = 21, $anaesthetist = null)
    {
        if (! self::ready()) {
            return collect();
        }

        return TheatreBooking::forBusiness($business_id)->where('status', 'scheduled')->whereBetween('scheduled_at', [now()->subHours(6), now()->addDays($days)])->when($anaesthetist, fn ($q) => $q->where('anaesthetist_id', $anaesthetist))
            ->with(TheatreSafety::WITH)->orderBy('scheduled_at')->limit(150)->get()->filter(fn ($b) => self::before($b) && ! in_array(self::state($b)[0], ['off', 'fit'], true))->values();
    }

    /** Doctors' bubble (shape of WardCare::forDoctor): the patients an anaesthetist must see, an emergency asked for, a patient to ask again. */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! self::on($business_id)) {
            return [];
        }
        $out = [];
        foreach (self::toSee($business_id, 3, $user_id)->filter(fn ($b) => in_array(self::state($b)[0], ['none', 'old'], true))->take(5) as $b) {
            $out[] = ['key' => 'opa'.$b->id, 'kind' => 'result', 'urgent' => false, 'icon' => 'fa-user-md', 'peek' => __('oppre.al_see'), 'title' => __('oppre.al_see_of', ['name' => optional($b->patient)->name]),
                'sub' => $b->procedure_name.' · '.$b->scheduled_at->format('d/m H:i')];
        }
        $me = \App\User::find($user_id);
        $asks = SurgeryAsk::forBusiness($business_id)->where('status', 'open')->where(fn ($q) => $q->where(fn ($w) => $w->where(fn ($e) => $e->where('urgency', 'emergency')->when(CaesareanCare::ready(), fn ($k) => $k->orWhere(fn ($z) => $z->where('urgency', 'urgent')->whereIn('id', DB::table('caesareans')->where('business_id', $business_id)->whereNotNull('surgery_ask_id')->select('surgery_ask_id')))))
                ->where('asked_at', '>=', now()->subDay())->where('asked_by', '!=', $user_id))
            ->orWhere(fn ($w) => $w->where('asked_by', $user_id)->whereNotNull('call_on')->where('call_on', '<=', today()->toDateString())))->with('patient')->orderByDesc('id')->limit(8)->get();
        foreach ($asks as $a) {
            $emergency = $a->urgency !== 'planned' && (int) $a->asked_by !== (int) $user_id; // (urgent: a caesarean asked by the labour ward)
            $key = $emergency ? 'opq'.$a->id.($a->urgency === 'urgent' ? 'x0' : '') : 'opq'.$a->id.'x'.$a->call_on->format('ymd');
            if (isset($seen[$key]) || ($emergency && ! ($me && TheatreSafety::mayBook($me)))) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => 'result', 'urgent' => $emergency, 'icon' => 'fa-procedures', 'peek' => __($emergency ? 'oppre.al_ask' : 'oppre.al_call'), 'title' => __($emergency ? 'oppre.al_ask_of' : 'oppre.al_call_of', ['name' => optional($a->patient)->name]),
                'sub' => $a->procedure_name.' · '.$a->asked_at->format('d/m H:i').($emergency && $a->diagnosis ? ' · '.mb_strimwidth($a->diagnosis, 0, 120, '…') : '')];
        }

        return $out;
    }

    /** How many wait: on the tab. */
    public static function count($business_id): int
    {
        return self::ready() ? SurgeryAsk::forBusiness($business_id)->where('status', 'open')->count() : 0;
    }
}
