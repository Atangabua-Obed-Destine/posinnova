<?php

namespace App\Utils;

use App\Caesarean;
use App\Contact;
use App\DeliveryRecord;
use App\LabourWatch;
use App\Procedure;
use App\SurgeryAsk;
use App\TheatreBooking;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: caesareans: one story from the labour ward to the baby, nothing written twice.
 *
 *  - DECIDED: on the labour page (or during the pregnancy): why, and how fast. A life in danger is put on the theatre's
 *    programme at once by whoever may book; from a midwife who may not, the request calls the doctors.
 *  - THE THEATRE (App\Utils\TheatreSafety) asks a few questions more: the baby's heart, somebody and a bag and mask for
 *    the baby, oxytocin, the womb firm. While she is on the table, the labour ward's checks are not due.
 *  - THE BIRTH is written from the operation: mother and kind of birth are known, the operation is already on the bill,
 *    the labour watch ends. An operation finished without a birth written is shown until somebody writes it.
 *  - The decision is a time: from it to the birth, the minutes are counted (emergencies).
 */
class CaesareanCare
{
    const REASONS = ['distress', 'slow', 'obstructed', 'previous', 'position', 'bleeding', 'cord', 'pressure', 'rupture', 'induction', 'twins', 'request', 'other'];

    /** A birth and the operation it belongs to are never further apart (hours). */
    const FIT_H = 12;

    /** A finished caesarean without its birth is said for so many days. */
    const REMIND_DAYS = 3;

    protected static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('caesareans') && Schema::hasColumn('delivery_records', 'theatre_booking_id') && Schema::hasColumn('procedures', 'is_caesarean');
    }

    /** Decided from the labour ward: the hospital has both a maternity and a theatre. */
    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'maternity') && SurgeryPlan::on($business_id);
    }

    // ------------------------------------------------------------------ who may

    /** Say that a caesarean is needed: the labour ward, the doctors, whoever books. */
    public static function mayDecide($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('delivery.record') || $u->can('consultation.create') || $u->can('theatre.book');
    }

    public static function maySee($u = null): bool
    {
        $u = $u ?: auth()->user();

        return Partograph::mayView($u) || $u->can('theatre.view') || $u->can('theatre.record_procedure');
    }

    public static function mayWriteBirth($u = null): bool
    {
        return ($u ?: auth()->user())->can('delivery.record');
    }

    // ------------------------------------------------------------------ which operations are caesareans

    /** The name of an operation that is a caesarean (what the tick on the list of operations begins with). */
    public static function looksLike($name): bool
    {
        return (bool) preg_match('/c(a|æ)?e?sar[ie]|césar|\bc[\s.\/-]?sections?\b|\bl?scs\b|\bc\s?\/\s?s\b/iu', (string) $name);
    }

    /** The caesareans of the hospital's list. */
    public static function procedures($business_id)
    {
        return Procedure::forBusiness($business_id)->active()->where('is_caesarean', 1)->orderBy('name')->get();
    }

    public static function is(TheatreBooking $b): bool
    {
        if (! self::ready()) {
            return false;
        }

        return $b->procedure ? (bool) $b->procedure->is_caesarean : self::looksLike($b->procedure_name);
    }

    private static function bookings($business_id)
    {
        return TheatreBooking::forBusiness($business_id)->whereIn('procedure_id', DB::table('procedures')->where('business_id', $business_id)->where('is_caesarean', 1)->select('id'));
    }

    // ------------------------------------------------------------------ the decision

    /** What is written, read and checked: [what is wrong by field, the values]. */
    public static function read(array $in): array
    {
        $err = [];
        $reasons = array_values(array_intersect(self::REASONS, (array) ($in['reasons'] ?? [])));
        $words = trim((string) ($in['words'] ?? ''));
        if (! $reasons) {
            $err['reasons'] = __('caesar.e_reasons');
        } elseif (in_array('other', $reasons, true) && mb_strlen($words) < 3) {
            $err['words'] = __('caesar.e_words');
        }

        return [$err, ['reasons' => $reasons, 'words' => $words !== '' ? mb_substr($words, 0, 500) : null]];
    }

    /** "The baby's heart beats badly, Bleeding (after the fall)". */
    public static function why(Caesarean $c): string
    {
        return collect((array) $c->reasons)->map(fn ($r) => __('caesar.r_'.$r))->implode(', ').($c->words ? ' ('.$c->words.')' : '');
    }

    /**
     * A caesarean is needed. Emergency, by somebody who may book: on the programme now (a day already chosen is brought
     * forward). Else: on the list of those who wait for a day; an emergency calls the doctors.
     * Said again: the same decision, brought up to date.
     */
    public static function decide($business_id, Contact $mother, array $in, $user, ?LabourWatch $w = null): Caesarean
    {
        [$err, $d] = self::read($in);
        $urgency = in_array($in['urgency'] ?? '', TheatreSafety::URGENCY, true) ? $in['urgency'] : null;
        if (! $urgency) {
            $err['urgency'] = __('theatre.e_urgency');
        }
        $list = self::procedures($business_id);
        $p = ! empty($in['procedure_id']) ? $list->firstWhere('id', (int) $in['procedure_id']) : ($list->count() === 1 ? $list->first() : null);
        if (! $p && $list->isNotEmpty()) {
            $err['procedure_id'] = __('theatre.e_procedure');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        if (optional($mother->patientDetails)->deceased_at) {
            throw new TheatreException(__('theatre.e_deceased'));
        }
        if ($r = ClinicalChecks::motherRefusal($mother)) {
            throw new TheatreException($r);
        }

        return DB::transaction(function () use ($business_id, $mother, $d, $urgency, $p, $user, $w) {
            Contact::whereKey($mother->id)->lockForUpdate()->value('id'); // pressed twice = once
            $w = $w ?: (Partograph::ready() ? LabourWatch::where('business_id', $business_id)->where('contact_id', $mother->id)->where('status', 'open')->first() : null);
            if ($now = self::bookings($business_id)->where('contact_id', $mother->id)->where('status', 'in_progress')->first()) {
                throw new TheatreException(__('caesar.e_running', ['time' => optional($now->started_at)->format('H:i')]));
            }
            $c = self::live($business_id, $mother->id);
            $faster = ! $c || array_search($urgency, TheatreSafety::URGENCY, true) > array_search($c->urgency, TheatreSafety::URGENCY, true);
            $row = $d + ['urgency' => $urgency, 'labour_watch_id' => optional($w)->id ?: optional($c)->labour_watch_id,
                'antenatal_record_id' => optional($w)->antenatal_record_id ?: (optional($c)->antenatal_record_id ?: \App\AntenatalRecord::forBusiness($business_id)->where('contact_id', $mother->id)->where('status', 'active')->latest('id')->value('id'))]
                + ($faster ? ['decided_at' => now()->second(0), 'decided_by' => $user->id] : []); // planned, and now it cannot wait: the minutes count from now
            if ($c) {
                $c->update($row);
            } else {
                $c = Caesarean::create($row + ['business_id' => $business_id, 'contact_id' => $mother->id]);
            }
            $why = mb_strimwidth(self::why($c), 0, 250, '…');
            $booked = $c->booking && $c->booking->status === 'scheduled' ? $c->booking : self::bookings($business_id)->where('contact_id', $mother->id)->where('status', 'scheduled')->orderBy('scheduled_at')->first();

            if ($booked) {
                $c->update(['theatre_booking_id' => $booked->id]);
                if ($urgency === 'emergency' && TheatreSafety::mayBook($user)) {
                    self::bringForward($booked, $why, $user->id);
                }

                return $c;
            }
            if ($urgency === 'emergency' && $p && TheatreSafety::mayBook($user)) {
                $ask = SurgeryAsk::forBusiness($business_id)->where('contact_id', $mother->id)->where('status', 'open')->where(fn ($q) => $q->where('procedure_id', $p->id)->when($c->surgery_ask_id, fn ($s) => $s->orWhere('id', $c->surgery_ask_id)))->value('id');
                $b = TheatreSafety::book($business_id, ['contact_id' => $mother->id, 'procedure_id' => $p->id, 'day' => now()->toDateString(), 'hour' => now()->format('H'), 'minute' => now()->format('i'), 'urgency' => 'emergency',
                    'side' => 'none', 'diagnosis' => $why, 'est_minutes' => TheatreSafety::LENGTH, 'ask_id' => $ask, 'surgeon_id' => ClinicQueue::isDoctor($user, $business_id) ? $user->id : null], $user->id, true);
                $c->update(['theatre_booking_id' => $b->id]);

                return $c->setRelation('booking', $b);
            }
            [$bad, $x] = SurgeryPlan::readAsk($business_id, ['procedure_id' => optional($p)->id, 'name' => __('caesar.name'), 'urgency' => $urgency, 'side' => 'none', 'diagnosis' => $why]);
            $c->update(['surgery_ask_id' => SurgeryPlan::ask($business_id, $mother, $x, $user->id)->id]);

            return $c->unsetRelation('ask');
        });
    }

    /** A day was chosen for later: she goes now. The consent stays; what was checked for another day is done again. */
    private static function bringForward(TheatreBooking $b, string $why, $user_id): void
    {
        $in = $b->only(['procedure_id', 'side', 'room', 'est_minutes', 'anaesthesia', 'blood_units', 'surgeon_id', 'anaesthetist_id', 'preop_notes'])
            + ['day' => now()->toDateString(), 'hour' => now()->format('H'), 'minute' => now()->format('i'), 'urgency' => 'emergency', 'diagnosis' => $why, 'move_reason' => 'emergency', 'move_note' => $why];
        TheatreSafety::change($b, $in, $user_id, true);
    }

    /** The decision still standing for a woman: not taken back, no birth written after it. */
    public static function live($business_id, $contact_id): ?Caesarean
    {
        if (! self::ready()) {
            return null;
        }
        $c = Caesarean::forBusiness($business_id)->where('contact_id', $contact_id)->whereNull('cancelled_at')->where('decided_at', '>=', now()->subMonths(9))->with(['ask', 'booking', 'by'])->orderByDesc('id')->first();

        return $c && ! in_array(self::state($c), ['done', 'off'], true) ? $c : null;
    }

    /** Where it stands: asked | booked | running | over (no birth written) | done | off. */
    public static function state(Caesarean $c): string
    {
        if ($c->cancelled_at) {
            return 'off';
        }
        $b = $c->booking;
        if ($b && in_array($b->status, ['scheduled', 'in_progress', 'completed'], true)) {
            if ($b->status === 'completed') {
                return self::births($b)->isNotEmpty() ? 'done' : 'over';
            }

            return $b->status === 'scheduled' ? 'booked' : 'running';
        }

        // the operation was cancelled and she still waits for a day, or the request was dropped
        return optional($c->ask)->status === 'open' || ($b && SurgeryAsk::where('theatre_booking_id', $b->id)->where('status', 'open')->exists()) ? 'asked' : 'off';
    }

    /** Not needed any more (she gave birth, the baby is well...). */
    public static function takeBack(Caesarean $c, $note, $user): void
    {
        $note = trim((string) $note);
        if (mb_strlen($note) < 3) {
            throw TheatreException::items(['note' => __('theatre.e_why_words')]);
        }
        $s = self::state($c);
        if (! in_array($s, ['asked', 'booked'], true)) {
            throw new TheatreException(__('caesar.e_back'));
        }
        if ($s === 'booked' && ! (TheatreSafety::mayBook($user) || TheatreSafety::mayRun($user))) {
            throw new TheatreException(__('caesar.e_back_who'));
        }
        DB::transaction(function () use ($c, $s, $note, $user) {
            if ($s === 'booked') {
                TheatreSafety::cancel($c->booking, 'other', $note, $user->id);
            }
            $asks = SurgeryAsk::forBusiness($c->business_id)->where('status', 'open')->where(fn ($q) => $q->where('id', (int) $c->surgery_ask_id)->when($c->theatre_booking_id, fn ($x) => $x->orWhere('theatre_booking_id', $c->theatre_booking_id)))->get();
            foreach ($asks as $a) {
                SurgeryPlan::drop($a, 'better', $note, $user->id);
            }
            $c->update(['cancelled_at' => now(), 'cancelled_by' => $user->id, 'cancel_note' => mb_substr($note, 0, 250)]);
        });
    }

    /** A day was chosen on the programme for a woman whose caesarean was asked (SurgeryPlan::booked). */
    public static function booked(TheatreBooking $b, SurgeryAsk $a, $was = null): void
    {
        if (self::ready()) {
            Caesarean::forBusiness($b->business_id)->where('contact_id', $b->contact_id)->whereNull('cancelled_at')->where(fn ($q) => $q->where('surgery_ask_id', $a->id)->when($was, fn ($x) => $x->orWhere('theatre_booking_id', $was)))->get()->each->update(['theatre_booking_id' => $b->id]);
        }
    }

    // ------------------------------------------------------------------ on the page of the operation

    public static function of(TheatreBooking $b): ?Caesarean
    {
        return self::ready() ? Caesarean::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->whereNull('cancelled_at')->with(['by', 'watch'])->orderByDesc('id')->first() : null;
    }

    /** The reasons (and the time it was decided), written on the operation: booked without passing by the labour ward. */
    public static function explain(TheatreBooking $b, array $in, $user_id): Caesarean
    {
        if (! self::is($b) || $b->status === 'cancelled') {
            throw new TheatreException(__('caesar.e_not_one'));
        }
        [$err, $d] = self::read($in);
        $c = self::of($b);
        $at = ClinicalChecks::when($in['decided_at'] ?? null);
        $at = $at === null ? ($c ? $c->decided_at : ($b->created_at ?: now())) : $at;
        if ($at === false || $at->gt(now()->addMinutes(2)) || ($b->started_at && $at->gt($b->started_at))) {
            $err['decided_at'] = __('caesar.e_decided');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        $d += ['decided_at' => $at->copy()->second(0), 'urgency' => $b->urgency ?: 'planned'];
        if ($c) {
            $c->update($d);

            return $c;
        }
        $w = Partograph::ready() ? LabourWatch::where('business_id', $b->business_id)->where('contact_id', $b->contact_id)->where('started_at', '>=', ($b->started_at ?: now())->copy()->subDays(3))->orderByDesc('id')->first() : null;

        return Caesarean::create($d + ['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'theatre_booking_id' => $b->id, 'labour_watch_id' => optional($w)->id, 'antenatal_record_id' => optional($w)->antenatal_record_id, 'decided_by' => $user_id]);
    }

    /** Minutes from the decision to the first birth, for what could not wait; null: not known. */
    public static function minutes(?Caesarean $c, $first): ?int
    {
        if (! $c || ! $first || $c->urgency === 'planned') {
            return null;
        }
        $m = (int) floor((Carbon::parse($first)->timestamp - $c->decided_at->timestamp) / 60);

        return $m >= 0 && $m <= 2880 ? $m : null;
    }

    // ------------------------------------------------------------------ the labour ward

    /** The caesarean of this labour being done, or just done: her checks on the labour ward are not due. */
    public static function operation(LabourWatch $w): ?TheatreBooking
    {
        if (! self::ready()) {
            return null;
        }
        if (! $w->relationLoaded('csOperation')) {
            self::load(collect([$w]));
        }

        return $w->getRelation('csOperation');
    }

    /** One question for all the labours of the board. */
    public static function load($watches): void
    {
        if (! self::ready() || collect($watches)->isEmpty()) {
            return;
        }
        $ops = self::bookings($watches->first()->business_id)->whereIn('contact_id', $watches->pluck('contact_id'))->whereIn('status', ['in_progress', 'completed'])
            ->where('started_at', '>=', $watches->min('started_at'))->orderBy('id')->get();
        foreach ($watches as $w) {
            $w->setRelation('csOperation', $ops->last(fn ($b) => (int) $b->contact_id === (int) $w->contact_id && $b->started_at->gte($w->started_at)));
        }
    }

    /** Caesareans she already had: ['n' => how many, 'last' => year] or null. The present one is not counted. */
    public static function previous($business_id, $contact_id, ?Carbon $before = null): ?array
    {
        if (! self::ready() || ! $contact_id) {
            return null;
        }
        $before = ($before ?: now())->copy()->subMonths(5); // a birth of this pregnancy is not a previous one
        $days = DeliveryRecord::forBusiness($business_id)->where('mother_contact_id', $contact_id)->where('delivery_type', 'cs')->where('delivery_date', '<', $before)->pluck('delivery_date')
            ->merge(self::bookings($business_id)->where('contact_id', $contact_id)->where('status', 'completed')->whereRaw('COALESCE(started_at, scheduled_at) < ?', [$before])->get()->map(fn ($b) => $b->started_at ?: $b->scheduled_at))
            ->sort()->values();
        $n = 0;
        $last = null;
        foreach ($days as $d) { // the operation and its birth (or twins) are one
            if (! $last || $last->diffInDays($d) > 60) {
                $n++;
            }
            $last = $d;
        }

        return $n ? ['n' => $n, 'last' => $last] : null;
    }

    public static function previousWords($business_id, $contact_id, ?Carbon $before = null): ?string
    {
        $p = self::previous($business_id, $contact_id, $before);

        return $p ? trans_choice('caesar.previous', $p['n'], ['n' => $p['n'], 'date' => $p['last']->format('m/Y')]) : null;
    }

    // ------------------------------------------------------------------ the birth

    /** The babies born of this operation. */
    public static function births(TheatreBooking $b)
    {
        return self::ready() ? DeliveryRecord::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->with('baby')->orderBy('delivery_date')->orderBy('id')->get() : collect();
    }

    /** "Baby of Awa, born at 10:42 · ..." */
    public static function babies($births): string
    {
        return collect($births)->map(fn ($d) => (optional($d->baby)->name ?: $d->ref_no).', '.__('caesar.born', ['time' => $d->delivery_date->format('H:i')]))->implode(' · ');
    }

    /** May a birth be written from this operation now? */
    public static function takesBirth(TheatreBooking $b): bool
    {
        return self::is($b) && in_array($b->status, ['in_progress', 'completed'], true);
    }

    /** The operation a birth belongs to, asked for by its number: of this hospital, a caesarean, begun. */
    public static function forBirth($business_id, $id): ?TheatreBooking
    {
        $b = self::ready() && $id ? TheatreBooking::forBusiness($business_id)->with(['procedure', 'patient.patientDetails'])->find((int) $id) : null;

        return $b && self::takesBirth($b) ? $b : null;
    }

    /** Her caesarean of these days whose birth is not written yet: found by itself when a birth by caesarean is written. */
    public static function waitingBirth($business_id, $contact_id, ?Carbon $at = null): ?TheatreBooking
    {
        if (! self::ready() || ! $contact_id) {
            return null;
        }
        $at = $at ?: now();
        $list = self::bookings($business_id)->where('contact_id', $contact_id)->whereIn('status', ['in_progress', 'completed'])->whereNotNull('started_at')->orderByDesc('started_at')->limit(5)->get()
            ->filter(fn ($b) => ! self::timeRefusal($b, $at) && self::births($b)->isEmpty());

        return $list->first();
    }

    /** Why a birth at this time cannot be of this operation, or null. */
    public static function timeRefusal(TheatreBooking $b, ?Carbon $at): ?string
    {
        if (! $at || ! $b->started_at) {
            return null;
        }
        $end = $b->ended_at ?: now();
        if ($at->lt($b->started_at->copy()->subHours(self::FIT_H)) || $at->gt($end->copy()->addHours(self::FIT_H))) {
            return __('caesar.e_birth_time', ['from' => $b->started_at->format('d/m/Y H:i'), 'to' => $b->ended_at ? $b->ended_at->format('H:i') : '…']);
        }

        return null;
    }

    /** Finished these days, and no birth written. */
    public static function missing($business_id)
    {
        if (! self::ready()) {
            return collect();
        }

        return self::bookings($business_id)->where('status', 'completed')->where(fn ($q) => $q->whereNull('outcome')->orWhere('outcome', '!=', 'stopped'))->where('ended_at', '>=', now()->subDays(self::REMIND_DAYS))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('delivery_records')->whereColumn('delivery_records.theatre_booking_id', 'theatre_bookings.id')->whereNull('delivery_records.deleted_at'))
            ->with('patient')->orderBy('ended_at')->get();
    }

    /** For the midwife's bubble: {count, names, url} or null. */
    public static function forMidwife($business_id): ?array
    {
        $l = self::missing($business_id);

        return $l->isEmpty() ? null : ['count' => $l->count(), 'names' => $l->take(3)->map(fn ($b) => optional($b->patient)->name)->filter()->implode(', '),
            'url' => $l->count() === 1 ? url('deliveries/create?theatre_booking_id='.$l->first()->id) : url('caesareans')];
    }

    // ------------------------------------------------------------------ the page

    /** A month: what was done, how many of the births, why, how fast. */
    public static function month($business_id, Carbon $month): array
    {
        $from = $month->copy()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $births = DeliveryRecord::forBusiness($business_id)->whereBetween('delivery_date', [$from, $to])->with(['mother', 'baby'])->orderBy('delivery_date')->get();
        $ops = self::bookings($business_id)->where('status', 'completed')->whereBetween(DB::raw('COALESCE(started_at, scheduled_at)'), [$from, $to])->with('patient')->get()->keyBy('id');
        $why = Caesarean::forBusiness($business_id)->whereNull('cancelled_at')->whereIn('theatre_booking_id', $ops->keys())->orderBy('id')->get()->keyBy('theatre_booking_id');
        $by = DeliveryRecord::forBusiness($business_id)->whereIn('theatre_booking_id', $ops->keys())->with('baby')->orderBy('delivery_date')->get()->groupBy('theatre_booking_id');
        $rows = $ops->map(function ($b) use ($why, $by) {
            $babies = $by[$b->id] ?? collect();
            $c = $why[$b->id] ?? null;

            return (object) ['at' => $b->started_at ?: $b->scheduled_at, 'b' => $b, 'mother' => $b->patient, 'c' => $c, 'babies' => $babies, 'min' => self::minutes($c, optional($babies->first())->delivery_date)];
        })->values()->toBase();
        // births by caesarean whose operation is not in the theatre's book
        foreach ($births->where('delivery_type', 'cs')->filter(fn ($d) => ! $d->theatre_booking_id)->groupBy(fn ($d) => $d->mother_contact_id.'-'.$d->delivery_date->format('Ymd')) as $g) {
            $rows->push((object) ['at' => $g->first()->delivery_date, 'b' => null, 'mother' => $g->first()->mother, 'c' => null, 'babies' => $g->values(), 'min' => null]);
        }
        $min = $rows->pluck('min')->filter(fn ($m) => $m !== null)->sort()->values();
        $n = $births->where('delivery_type', 'cs')->count();
        $reasons = $rows->pluck('c')->filter()->flatMap(fn ($c) => (array) $c->reasons)->countBy()->sortDesc();

        return ['rows' => $rows->sortByDesc(fn ($r) => $r->at->timestamp)->values(), 'births' => $births->count(), 'cs' => $n, 'rate' => $births->count() ? round($n * 100 / $births->count(), 1) : null,
            'fast' => $rows->filter(fn ($r) => $r->b && $r->b->urgency !== 'planned')->count(), 'planned' => $rows->filter(fn ($r) => $r->b && $r->b->urgency === 'planned')->count(),
            'median' => $min->count() ? (int) round($min->median()) : null, 'timed' => $min->count(), 'in30' => $min->filter(fn ($m) => $m <= 30)->count(), 'reasons' => $reasons];
    }

    /** Decided, not done yet: the fastest first. */
    public static function waiting($business_id)
    {
        if (! self::ready()) {
            return collect();
        }

        return Caesarean::forBusiness($business_id)->whereNull('cancelled_at')->where('decided_at', '>=', now()->subMonths(9))
            ->whereDoesntHave('mother.patientDetails', fn ($q) => $q->whereNotNull('deceased_at'))->with(['mother', 'ask', 'booking', 'by', 'watch'])->orderByDesc('id')->limit(300)->get()
            ->unique('contact_id')->map(function ($c) {
                $c->setAttribute('state_now', self::state($c));

                return $c;
            })->filter(fn ($c) => in_array($c->state_now, ['asked', 'booked', 'running'], true))
            ->sortBy(fn ($c) => ['running' => 0, 'booked' => 1, 'asked' => 1][$c->state_now].['emergency' => 0, 'urgent' => 1, 'planned' => 2][$c->urgency].$c->decided_at->format('YmdHis'))->values();
    }

    /** Something was born since the decision (written another way): is the operation still needed? */
    public static function bornSince(Caesarean $c): ?DeliveryRecord
    {
        return DeliveryRecord::forBusiness($c->business_id)->where('mother_contact_id', $c->contact_id)->where('delivery_date', '>=', $c->decided_at)->orderByDesc('delivery_date')->first();
    }
}
