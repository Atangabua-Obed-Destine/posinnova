<?php

namespace App\Utils;

use App\ClinicProcedure;
use App\Contact;
use App\PhysioCourse;
use App\PhysioLot;
use App\PhysioSession;
use App\User;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: physiotherapy.
 *
 *  - A course: what is wrong, what to be careful about, the aim, how many sessions, what is measured each time. Asked for by
 *    a doctor in the consultation, or opened by the physiotherapist for somebody sent from elsewhere.
 *  - Each session: pain before and after, the measures, what was done, how the patient feels; a worry goes to the doctor.
 *  - Money: sessions are put on the bill ahead, five or ten together (physio_lots), or one by one as they are done. Each is a
 *    procedure of the clinic's list (ActBill). A session takes from the sessions bought first.
 *  - The course ends with its result, and the doctor who asked reads it.
 *
 * In the menu as soon as the clinic has physiotherapy with a price in "Procedures we do".
 */
class PhysioCare
{
    const PARTS = ['neck', 'shoulder', 'elbow', 'hand', 'back', 'hip', 'knee', 'foot', 'chest', 'half', 'legs', 'whole'];

    const SIDES = ['left', 'right', 'both'];

    const CAUSES = ['injury', 'operation', 'stroke', 'joints', 'backpain', 'nerve', 'child', 'lungs', 'other'];

    const DID = ['exercise', 'strength', 'stretch', 'mobilise', 'balance', 'walk', 'massage', 'heat', 'cold', 'tens', 'ultrasound', 'traction', 'breathing', 'strapping', 'teach'];

    const FEELS = ['better', 'same', 'worse'];

    const OUTCOMES = ['reached', 'better', 'same', 'worse', 'stopped', 'referred'];

    /** Measures offered by part => [name key, unit, more is better]. */
    const MEASURES = ['neck' => [['turn', '°', 1]], 'shoulder' => [['raise', '°', 1]], 'elbow' => [['bend', '°', 1], ['straight', '°', 0]], 'hand' => [['grip', '/5', 1]], 'back' => [['floor', 'cm', 0], ['sit', 'min', 1]], 'hip' => [['bend', '°', 1], ['walk', 'm', 1]],
        'knee' => [['bend', '°', 1], ['straight', '°', 0]], 'foot' => [['up', '°', 1], ['walk', 'm', 1]], 'chest' => [['spo2', '%', 1], ['steps', '', 1]], 'half' => [['arm', '/5', 1], ['leg', '/5', 1], ['walk', 'm', 1]], 'legs' => [['leg', '/5', 1], ['walk', 'm', 1]], 'whole' => [['walk', 'm', 1]]];

    const MISSED_DAYS = 30;

    const WITH = ['patient.patientDetails', 'asker', 'therapist', 'sessions.by', 'sessions.procedure.transaction', 'sessions.lot.procedure.transaction', 'lots.procedure.transaction'];

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('physio_sessions') && ClinicProcedures::available();
    }

    public static function on($business_id): bool
    {
        return self::ready() && (ActBill::offers($business_id, 'physio') || PhysioCourse::forBusiness($business_id)->exists());
    }

    public static function mayWork($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && $u->can('physio.work');
    }

    public static function mayAsk($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ($u->can('consultation.create') || $u->can('physio.work'));
    }

    public static function mayLook($u = null): bool
    {
        $u = $u ?: auth()->user();

        return self::mayAsk($u) || ($u && ($u->can('consultation.view_all') || $u->can('consultation.view_own')));
    }

    public static function find($business_id, $id): PhysioCourse
    {
        return PhysioCourse::forBusiness($business_id)->whereHas('patient')->with(self::WITH)->findOrFail((int) $id);
    }

    public static function partWords(PhysioCourse $c): string
    {
        return collect(explode(',', $c->parts))->map(fn ($p) => __('physio.p_'.$p))->implode(', ').($c->side ? ' ('.__('physio.side_'.$c->side).')' : '');
    }

    public static function askedBy(PhysioCourse $c): string
    {
        return $c->asked_name ?: trim((string) optional($c->asker)->user_full_name);
    }

    /** The name of a measure: ready-made, or the therapist's own words. */
    public static function measureName(array $m): string
    {
        return ! empty($m['k']) ? __('physio.m_'.$m['k']) : (string) ($m['n'] ?? '');
    }

    // ------------------------------------------------------------------ the course

    /** $ask: a doctor asks, and the physiotherapist fills in the rest. */
    public static function save($business_id, array $in, User $by, ?PhysioCourse $c = null, bool $ask = false): PhysioCourse
    {
        if ($c && $c->status === 'ended') {
            throw new Stop(__('physio.e_ended'));
        }
        $err = [];
        $p = null;
        if (! $c) {
            $p = Contact::where('business_id', $business_id)->onlyPatients()->find((int) ($in['contact_id'] ?? 0));
            if (! $p) {
                throw Stop::items(['contact_id' => __('physio.e_patient')]);
            }
            if ($why = Deceased::refusal((int) $business_id, $p->id)) {
                throw new Stop($why);
            }
        }
        $d = ['parts' => implode(',', array_values(array_intersect(self::PARTS, (array) ($in['parts'] ?? [])))), 'side' => Registers::one($in, 'side', self::SIDES), 'cause' => Registers::one($in, 'cause', self::CAUSES),
            'problem' => Registers::text($in, 'problem', 500), 'careful' => Registers::text($in, 'careful', 500)];
        $d['parts'] ?: $err['parts'] = __('physio.e_parts');
        mb_strlen((string) $d['problem']) >= 3 ?: $err['problem'] = __('physio.e_problem');
        if (! $ask) {
            $d['goal'] = Registers::text($in, 'goal', 500);
            $d['planned'] = ActBill::num($in, 'planned', 1, 100, $err, __('physio.f_planned'));
            $d['per_week'] = ActBill::num($in, 'per_week', 1, 7, $err, __('physio.f_per_week'));
            $d['home'] = Registers::text($in, 'home', 3000);
            $d['goal'] ?: $err['goal'] = __('physio.e_goal');
            $d['planned'] || isset($err['planned']) ?: $err['planned'] = __('physio.e_planned');
            if (! $c || ! $c->asked_by) {
                $d['asked_name'] = Registers::text($in, 'asked_name', 150);
            }
            $d['measures'] = self::readMeasures($in, $c);
            if (trim((string) ($in['next_on'] ?? '')) !== '') {
                $d['next_on'] = self::day($in['next_on'], $err);
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        if (! $c && empty($in['sure']) && ($old = PhysioCourse::forBusiness($business_id)->where('contact_id', $p->id)->where('status', '!=', 'ended')->first())) {
            throw Stop::ask([__('physio.a_open', ['what' => self::partWords($old), 'date' => ($old->started_on ?: $old->created_at)->format('d/m/Y')])]);
        }
        if (! $ask && (! $c || $c->status === 'asked')) {
            $d += ['status' => 'open', 'started_on' => today()->toDateString(), 'therapist_id' => $by->id];
        }
        if (! $c) {
            return PhysioCourse::create($d + ['business_id' => $business_id, 'contact_id' => $p->id, 'created_by' => $by->id] + ($ask ? ['status' => 'asked', 'asked_by' => $by->id, 'asked_at' => now()] : []));
        }
        $c->update($d);

        return $c;
    }

    /** What is measured each time: ticked (m[]) and the therapist's own (own_n, own_u, own_up). One already measured stays. */
    private static function readMeasures(array $in, ?PhysioCourse $c): array
    {
        $out = [];
        foreach (self::offered() as $id => $m) {
            if (in_array($id, (array) ($in['m'] ?? []), true)) {
                $out[$id] = $m;
            }
        }
        if ($n = Registers::text($in, 'own_n', 60)) {
            $out['x'.substr(md5(mb_strtolower($n)), 0, 8)] = ['n' => $n, 'u' => (string) Registers::text($in, 'own_u', 12), 'up' => ($in['own_up'] ?? 'yes') !== 'no'];
        }
        if ($c) {
            $used = $c->sessions->whereNull('struck_at')->flatMap(fn ($s) => array_keys((array) $s->measures))->unique()->all();
            foreach ((array) $c->measures as $id => $m) {
                if (! isset($out[$id]) && (in_array($id, $used, true) || (! empty($m['n']) && in_array($id, (array) ($in['m'] ?? []), true)))) {
                    $out[$id] = $m;
                }
            }
        }

        return array_slice($out, 0, 6, true);
    }

    /** Every ready-made measure: id => [k, u, up]. */
    public static function offered(): array
    {
        $out = [];
        foreach (self::MEASURES as $l) {
            foreach ($l as [$k, $u, $up]) {
                $out[$k] = ['k' => $k, 'u' => $u, 'up' => (bool) $up];
            }
        }

        return $out;
    }

    private static function day($v, array &$err): ?string
    {
        $d = BloodBank::date($v);
        if (! $d || $d->lt(today()) || $d->gt(today()->addMonths(6))) {
            $err['next_on'] = __('physio.e_next');

            return null;
        }

        return $d->toDateString();
    }

    public static function next(PhysioCourse $c, array $in): void
    {
        $err = [];
        $d = trim((string) ($in['next_on'] ?? '')) === '' ? null : self::day($in['next_on'], $err);
        if ($err) {
            throw Stop::items($err);
        }
        self::running($c);
        $c->update(['next_on' => $d]);
    }

    private static function running(PhysioCourse $c): void
    {
        if (Registers::dead($c->patient)) {
            throw new Stop(__('reg.e_dead'));
        }
        if ($c->status !== 'open') {
            throw new Stop(__($c->status === 'asked' ? 'physio.e_first' : 'physio.e_ended'));
        }
    }

    // ------------------------------------------------------------------ the money

    private static function lotLive(?PhysioLot $l): bool
    {
        return $l && ActBill::pay($l->procedure) !== 'none';
    }

    public static function sessions(PhysioCourse $c): Collection
    {
        return $c->sessions->whereNull('struck_at')->values();
    }

    /** Sessions put on the bill ahead and not used yet. */
    public static function left(PhysioCourse $c): int
    {
        return max(0, $c->lots->filter(fn ($l) => self::lotLive($l))->sum(fn ($l) => $l->sessions - self::sessions($c)->where('lot_id', $l->id)->count()));
    }

    private static function lotFor(PhysioCourse $c): ?PhysioLot
    {
        return $c->lots->sortBy('id')->first(fn ($l) => self::lotLive($l) && self::sessions($c)->where('lot_id', $l->id)->count() < $l->sessions);
    }

    /** How a session stands: none (not on a bill) | free | due | partial | paid */
    public static function pay(PhysioSession $s): string
    {
        return ActBill::pay($s->lot_id ? optional($s->lot)->procedure : $s->procedure);
    }

    private static function act($business_id, $id): ClinicProcedure
    {
        $a = ClinicProcedure::forBusiness($business_id)->where('is_active', 1)->where('specialty', 'physio')->find((int) $id);
        if (! $a) {
            throw Stop::items(['act' => __('physio.e_act')]);
        }

        return $a;
    }

    /** $in: act, n, whole (the price is for all of them together). */
    public static function buy(PhysioCourse $c, array $in, User $by): PhysioLot
    {
        self::running($c);
        $err = [];
        $n = ActBill::num($in, 'n', 1, 60, $err, __('physio.f_n'));
        $n || $err ?: $err['n'] = __('physio.e_planned');
        if ($err) {
            throw Stop::items($err);
        }
        $a = self::act($c->business_id, $in['act'] ?? 0);
        $n = (int) $n;
        $whole = ! empty($in['whole']);

        return ActBill::alone($c->contact_id, function () use ($c, $a, $n, $whole, $by, $in) {
            $c = self::find($c->business_id, $c->id);
            if (empty($in['sure']) && ($l = self::left($c))) {
                throw Stop::ask([trans_choice('physio.a_left', $l, ['n' => $l])]);
            }
            // (said done at once: it is a purchase, no doctor is asked at each visit whether it was done)
            $p = ActBill::bill($a, $c->contact_id, $by->id, true, 'x'.$n, $whole ? 1 : $n);

            return PhysioLot::create(['business_id' => $c->business_id, 'course_id' => $c->id, 'sessions' => $n, 'patient_procedure_id' => $p->id, 'created_by' => $by->id]);
        });
    }

    /** Sessions bought by mistake: off the bill while nothing is paid and none was used. */
    public static function unbuy(PhysioCourse $c, $id, User $by): void
    {
        ActBill::alone($c->contact_id, function () use ($c, $id, $by) {
            $l = PhysioLot::where('course_id', $c->id)->with('procedure')->findOrFail((int) $id);
            if (PhysioSession::where('lot_id', $l->id)->whereNull('struck_at')->exists()) {
                throw new Stop(__('physio.e_used'));
            }
            ActBill::off($l->procedure, __('physio.by_mistake'), $by->id);
        });
    }

    /** A session done whose bill was taken off since. */
    public static function billSession(PhysioCourse $c, $id, array $in, User $by): void
    {
        ActBill::alone($c->contact_id, function () use ($c, $id, $in, $by) {
            $c = self::find($c->business_id, $c->id);
            $s = self::sessions($c)->firstWhere('id', (int) $id);
            if (! $s || self::pay($s) !== 'none') {
                throw new Stop(__('dental.e_billed'));
            }
            self::cover($c, $s, $in, $by);
        });
    }

    private static function cover(PhysioCourse $c, PhysioSession $s, array $in, User $by): void
    {
        if ($l = self::lotFor($c)) {
            $s->update(['lot_id' => $l->id, 'patient_procedure_id' => null]);

            return;
        }
        $x = ActBill::bill(self::act($c->business_id, $in['act'] ?? 0), $c->contact_id, $by->id, true, $s->done_on->format('d/m'), 1, null, $s->note);
        $s->update(['patient_procedure_id' => $x->id, 'lot_id' => null]);
    }

    // ------------------------------------------------------------------ a session

    public static function session(PhysioCourse $c, array $in, User $by): PhysioSession
    {
        self::running($c);

        return ActBill::alone($c->contact_id, function () use ($c, $in, $by) {
            $c = self::find($c->business_id, $c->id);
            self::running($c);
            $err = $ask = [];
            $on = trim((string) ($in['done_on'] ?? '')) === '' ? today() : BloodBank::date($in['done_on']);
            if (! $on || $on->gt(today()) || $on->lt(today()->subDays(31))) {
                $err['done_on'] = __('physio.e_day');
            }
            $had = self::sessions($c);
            $x = ['pain_before' => ActBill::num($in, 'pain_before', 0, 10, $err, __('physio.f_pain_before')), 'pain_after' => ActBill::num($in, 'pain_after', 0, 10, $err, __('physio.f_pain_after')), 'feels' => Registers::one($in, 'feels', self::FEELS),
                'did' => implode(',', array_values(array_intersect(self::DID, (array) ($in['did'] ?? [])))), 'note' => Registers::text($in, 'note', 1000), 'worry' => Registers::text($in, 'worry', 300)];
            if (! $x['did'] && ! $x['note']) {
                $err['did'] = __('physio.e_did');
            }
            if ($had->isNotEmpty() && ! $x['feels']) {
                $err['feels'] = __('theatre.e_answer');
            }
            $m = [];
            foreach ((array) $c->measures as $id => $def) {
                $v = ActBill::num((array) ($in['mv'] ?? []), $id, $def['u'] === '/5' ? 0 : -500, $def['u'] === '/5' ? 5 : ($def['u'] === '%' ? 100 : 100000), $err, self::measureName($def), 1, 'mv_'.$id);
                if ($v !== null) {
                    $m[$id] = (float) $v;
                }
            }
            $x['measures'] = $m ?: null;
            $next = trim((string) ($in['next_on'] ?? '')) === '' ? null : self::day($in['next_on'], $err);
            $lot = self::lotFor($c);
            if (! $lot && empty($in['act'])) {
                $err['act'] = __('physio.e_act');
            }
            if ($err) {
                throw Stop::items($err);
            }
            if ($had->contains(fn ($s) => $s->done_on->isSameDay($on))) {
                $ask[] = __('physio.a_same_day', ['date' => $on->format('d/m/Y')]);
            }
            if ($c->planned && $had->count() >= $c->planned) {
                $ask[] = __('physio.a_more', ['n' => $c->planned]);
            }
            if (ActBill::unpaidFirst($c->business_id, $lot ? ActBill::pay($lot->procedure) : 'due') && ($lot || (float) self::act($c->business_id, $in['act'])->fee > 0)) {
                $ask[] = __('dental.a_unpaid');
            }
            if ($ask && empty($in['sure'])) {
                throw Stop::ask($ask);
            }
            $s = PhysioSession::create($x + ['business_id' => $c->business_id, 'course_id' => $c->id, 'done_on' => $on->toDateString(), 'done_by' => $by->id]);
            $s->setRelation('course', $c);
            self::cover($c, $s, $in, $by);
            $c->update(['next_on' => $next ?: ($c->next_on && $c->next_on->gt(today()) ? $c->next_on : null)] + (array_key_exists('home', $in) ? ['home' => Registers::text($in, 'home', 3000)] : []));

            return $s;
        });
    }

    public static function mayStrike(PhysioSession $s, $u = null): bool
    {
        return ! $s->struck_at && ActBill::mayStrike($s->done_by, $s->created_at, $u ?: auth()->user());
    }

    /** Written by mistake: a session bought ahead goes back to those left; one billed alone goes off the bill. */
    public static function strike(PhysioCourse $c, $id, array $in, User $by): void
    {
        $s = PhysioSession::where('course_id', $c->id)->with('procedure')->findOrFail((int) $id);
        $why = Registers::text($in, 'why_strike', 190);
        if (mb_strlen((string) $why) < 3) {
            throw Stop::items(['why_strike' => __('dental.e_why')]);
        }
        if (! self::mayStrike($s, $by)) {
            throw new Stop(__('dental.e_strike_who'));
        }
        ActBill::alone($c->contact_id, function () use ($s, $why, $by) {
            if (! $s->lot_id) {
                ActBill::off($s->procedure, $why, $by->id);
            }
            $s->update(['struck_at' => now(), 'struck_by' => $by->id, 'struck_why' => $why]);
        });
    }

    // ------------------------------------------------------------------ the end

    public static function end(PhysioCourse $c, array $in, User $by): void
    {
        if ($c->status === 'ended') {
            throw new Stop(__('physio.e_ended'));
        }
        $err = [];
        $o = Registers::one($in, 'outcome', self::OUTCOMES);
        $w = Registers::text($in, 'end_words', 1000);
        $o ?: $err['outcome'] = __('theatre.e_answer');
        in_array($o, [null, 'reached', 'better'], true) || $w ?: $err['end_words'] = __('physio.e_end_words');
        if ($err) {
            throw Stop::items($err);
        }
        if (empty($in['sure']) && ($n = self::left($c))) {
            throw Stop::ask([trans_choice('physio.a_end_left', $n, ['n' => $n])]);
        }
        $c->update(['status' => 'ended', 'ended_on' => today()->toDateString(), 'ended_by' => $by->id, 'outcome' => $o, 'end_words' => $w, 'next_on' => null]);
    }

    public static function again(PhysioCourse $c): void
    {
        if ($c->status === 'ended') {
            $c->update(['status' => $c->started_on ? 'open' : 'asked', 'ended_on' => null, 'ended_by' => null, 'outcome' => null, 'end_words' => null, 'end_seen_at' => null]);
        }
    }

    /** The doctor who asked has opened the page. */
    public static function seen(PhysioCourse $c, User $u): void
    {
        if ((int) $c->asked_by !== (int) $u->id) {
            return;
        }
        PhysioSession::where('course_id', $c->id)->whereNotNull('worry')->whereNull('worry_seen_at')->update(['worry_seen_at' => now()]);
        if ($c->ended_on && ! $c->end_seen_at) {
            PhysioCourse::where('id', $c->id)->update(['end_seen_at' => now()]);
        }
    }

    /** First and last of what is measured: [name, unit, first, last, good (true | false | null), all the values by day]. Pain first. */
    public static function progress(PhysioCourse $c): array
    {
        $s = self::sessions($c);
        $out = [];
        $add = function (string $name, string $unit, bool $up, Collection $v) use (&$out) {
            if ($v->isNotEmpty()) {
                $a = $v->first()[1];
                $z = $v->last()[1];
                $out[] = ['name' => $name, 'unit' => $unit, 'first' => $a, 'last' => $z, 'good' => $a == $z || $v->count() < 2 ? null : (($z > $a) === $up), 'all' => $v->values()->all()];
            }
        };
        $add(__('physio.pain'), '/10', false, $s->filter(fn ($x) => $x->pain_before !== null)->map(fn ($x) => [$x->done_on, (float) $x->pain_before]));
        foreach ((array) $c->measures as $id => $m) {
            $add(self::measureName($m), (string) ($m['u'] ?? ''), (bool) ($m['up'] ?? true), $s->filter(fn ($x) => isset($x->measures[$id]))->map(fn ($x) => [$x->done_on, (float) $x->measures[$id]]));
        }

        return $out;
    }

    // ------------------------------------------------------------------ the lists

    private static function base($business_id)
    {
        return PhysioCourse::forBusiness($business_id)->whereHas('patient', fn ($w) => $w->whereDoesntHave('patientDetails', fn ($d) => $d->whereNotNull('deceased_at')))->with(['patient.patientDetails', 'asker', 'therapist'])->withCount(['sessions as n_done' => fn ($q) => $q->whereNull('struck_at')]);
    }

    public static function asked($business_id): Collection
    {
        return self::base($business_id)->where('status', 'asked')->orderBy('id')->get();
    }

    public static function today($business_id): Collection
    {
        return self::base($business_id)->where('status', 'open')->whereDate('next_on', today()->toDateString())->get();
    }

    public static function missed($business_id): Collection
    {
        return self::base($business_id)->where('status', 'open')->whereBetween('next_on', [today()->subDays(self::MISSED_DAYS)->toDateString(), today()->subDay()->toDateString()])->orderByDesc('next_on')->get();
    }

    public static function others($business_id): Collection
    {
        return self::base($business_id)->where('status', 'open')->where(fn ($q) => $q->whereNull('next_on')->orWhere('next_on', '>', today()->toDateString())->orWhere('next_on', '<', today()->subDays(self::MISSED_DAYS)->toDateString()))->orderByRaw('next_on IS NULL, next_on')->limit(200)->get();
    }

    public static function ended($business_id): Collection
    {
        return self::base($business_id)->where('status', 'ended')->orderByDesc('ended_on')->orderByDesc('id')->limit(30)->get();
    }

    public static function reminder(PhysioCourse $c, string $clinic): ?string
    {
        return $c->patient && $c->patient->mobile && $c->next_on ? SpecialistGuides::whatsapp($c->patient->mobile, __($c->next_on->lt(today()) ? 'physio.wa_missed' : 'physio.wa_next', ['name' => ClinicFamily::firstName($c->patient->name), 'clinic' => $clinic, 'date' => $c->next_on->format('d/m/Y')])) : null;
    }

    public static function alerts($business_id, User $user): array
    {
        $out = [];
        // who works there: the physiotherapist, not every doctor who may
        if (self::mayWork($user) && (! $user->can('consultation.create') || PhysioSession::forBusiness($business_id)->where('done_by', $user->id)->exists())) {
            foreach (['asked' => '', 'today' => '', 'missed' => '#missed'] as $k => $to) {
                if ($n = self::$k($business_id)->count()) {
                    $out[] = ['key' => 'phy'.$k.today()->format('md').$n, 'urgent' => false, 'url' => url('physio').$to, 'title' => trans_choice('physio.al_'.$k, $n, ['n' => $n])];
                }
            }
        }
        foreach (PhysioCourse::forBusiness($business_id)->where('asked_by', $user->id)->with('patient')->where(fn ($q) => $q->where(fn ($w) => $w->where('status', 'ended')->whereNull('end_seen_at'))->orWhereHas('sessions', fn ($w) => $w->whereNull('struck_at')->whereNotNull('worry')->whereNull('worry_seen_at')))->limit(6)->get() as $c) {
            $end = $c->status === 'ended' && ! $c->end_seen_at;
            $out[] = ['key' => 'phyd'.$c->id.($end ? 'e' : 'w'), 'urgent' => ! $end, 'url' => url('physio/'.$c->id), 'title' => __($end ? 'physio.al_end' : 'physio.al_worry', ['name' => optional($c->patient)->name])];
        }

        return $out;
    }

    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        $r = [$from->toDateString(), $to->toDateString()];
        $s = PhysioSession::forBusiness($business_id)->whereNull('struck_at')->whereBetween('done_on', $r)->with('course')->get();
        $e = PhysioCourse::forBusiness($business_id)->where('status', 'ended')->whereBetween('ended_on', $r)->get();
        $count = fn ($l, $pre) => $l->countBy()->sortDesc()->map(fn ($n, $k) => ['name' => __($pre.$k), 'n' => $n])->values()->all();

        return ['sessions' => $s->count(), 'patients' => $s->pluck('course.contact_id')->unique()->count(), 'begun' => PhysioCourse::forBusiness($business_id)->whereBetween('started_on', $r)->count(), 'ended' => $e->count(),
            'causes' => $count($s->unique('course_id')->map(fn ($x) => $x->course->cause ?: 'other'), 'physio.c_'), 'outcomes' => $count($e->pluck('outcome')->filter(), 'physio.o_'),
            'by' => $s->groupBy('done_by')->map(fn ($l, $u) => ['name' => trim((string) optional(User::find($u))->user_full_name), 'n' => $l->count()])->sortByDesc('n')->values()->all()];
    }
}
