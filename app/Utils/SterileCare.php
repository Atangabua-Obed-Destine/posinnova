<?php

namespace App\Utils;

use App\Contact;
use App\InstrumentSet;
use App\SterileLoad;
use App\SterilePack;
use App\Steriliser;
use App\TheatreBooking;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova theatre: the sets of instruments, sterilised and followed to the patient.
 *
 *  - A set goes into a machine with others (a load): washed and counted before, a proof at the end (the strip inside has
 *    changed, the packs are dry). It is then sterile until a day, unless it is opened, torn or wet.
 *  - The operation says which sets were opened. So, when a sterilisation turns out to have failed, even weeks later (spore
 *    test, machine), the patients are known: each is on the list until a doctor has written that they were checked.
 *  - The next operations are compared with the sets that are ready, while there is still time to sterilise.
 *
 * Where a set stands is never written: it is that of its last pack (state()).
 */
class SterileCare
{
    /** away = another hospital sterilises for us; chemical = a disinfecting bath: to use at once. */
    const KINDS = ['steam', 'dry', 'chemical', 'away'];

    const STRIP = ['yes', 'no', 'none'];

    const FAIL = ['strip', 'spore', 'wet', 'stopped', 'machine', 'other'];

    const SPOILED = ['torn', 'wet', 'opened', 'old'];

    /** The least that kills everything (CDC): [from this temperature, minutes]. A machine may need more: its own figures rule. */
    const LEAST = ['steam' => [[132, 4], [121, 30]], 'dry' => [[170, 60], [160, 120], [150, 150]]];

    /** A load nobody took out, this many minutes after its end. */
    const LATE = 60;

    const LOAD_WITH = ['machine', 'packs.set', 'packs.booking.patient', 'packs.patient', 'starter', 'finisher', 'failer'];

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('sterile_packs') && TheatreSafety::available();
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'theatre');
    }

    /** The hospital follows its sets: at least one is on the list. */
    public static function used($business_id): bool
    {
        return self::ready() && InstrumentSet::forBusiness($business_id)->where('is_active', 1)->exists();
    }

    // ------------------------------------------------------------------ who may

    /** Sterilises, and says what was opened: the theatre and the nurses. */
    public static function mayWork($u = null): bool
    {
        return TheatreSafety::mayPrepare($u);
    }

    /** The list of the sets and of the machines. */
    public static function mayKeep($u = null): bool
    {
        return TheatreSafety::mayRun($u) || TheatreCosts::mayManage($u);
    }

    /** Writes that a patient was checked after a failed sterilisation. */
    public static function mayCheck($u = null): bool
    {
        return TheatreSafety::mayRun($u) || ($u ?: auth()->user())->can('consultation.create');
    }

    public static function maySee($u = null): bool
    {
        return TheatreSafety::maySee($u);
    }

    // ------------------------------------------------------------------ small things

    private static function clean($v, $max): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** A whole number between two others, null when empty, false when it is not one. */
    private static function whole($v, $min, $max)
    {
        $v = trim((string) $v);
        if ($v === '') {
            return null;
        }

        return ctype_digit($v) && (int) $v >= $min && (int) $v <= $max ? (int) $v : false;
    }

    public static function days($business_id): int
    {
        return max(1, (int) ClinicSettings::get($business_id, 'sterile_days'));
    }

    /** running | good | bad */
    public static function status(SterileLoad $l): string
    {
        return $l->failed_at ? 'bad' : ($l->done_at ? 'good' : 'running');
    }

    /** Where a pack stands on a day: used | spoiled | bad | in | expired | ready; new when the set was never sterilised here. */
    public static function state(?SterilePack $p, ?Carbon $day = null): string
    {
        if (! $p || ! $p->batch) {
            return 'new';
        }
        if ($p->used_at) {
            return 'used';
        }
        if ($p->spoiled_at) {
            return 'spoiled';
        }
        $s = self::status($p->batch);
        if ($s !== 'good') {
            return $s === 'bad' ? 'bad' : 'in';
        }

        return $p->expires_on && $p->expires_on->lt(($day ?: today())->copy()->startOfDay()) ? 'expired' : 'ready';
    }

    /** One line about where a set stands. */
    public static function line(InstrumentSet $s): string
    {
        $p = $s->last;
        $d = fn ($t) => $t->format('d/m/Y');
        switch ($st = self::state($p)) {
            case 'ready':
                return $p->expires_on->isToday() ? __('sterile.l_today') : __('sterile.l_ready', ['date' => $d($p->expires_on)]);
            case 'expired':
                return __('sterile.l_expired', ['date' => $d($p->expires_on)]);
            case 'used':
                return __('sterile.l_used', ['for' => self::usedFor($p), 'date' => $d($p->used_at)]);
            case 'spoiled':
                return __('sterile.sp_'.$p->spoiled).' ('.$d($p->spoiled_at).')';
            case 'bad':
                return __('sterile.l_bad', ['ref' => $p->batch->ref_no, 'why' => __('sterile.f_'.$p->batch->fail_reason)]);
            case 'in':
                return __('sterile.l_in', ['machine' => optional($p->batch->machine)->name]);
        }

        return __('sterile.l_new');
    }

    /** What a pack was opened for. */
    public static function usedFor(SterilePack $p): string
    {
        if ($p->theatre_booking_id && $p->booking) {
            return ($p->booking->done_name ?: $p->booking->procedure_name).', '.optional($p->booking->patient)->name;
        }

        return $p->used_for.($p->contact_id && $p->patient ? ', '.$p->patient->name : '');
    }

    /** Boxes of the same kind: "Caesarean 1", "Caesarean 2" or "Caesarean A" are one kind. */
    public static function kindOf($name): string
    {
        return mb_strtolower(trim(preg_replace('/[\s\-#.(]*(n°|no\.?|num)?\s*(\d{1,2}|\b[a-e])\)?$/iu', '', trim((string) $name)))) ?: mb_strtolower((string) $name);
    }

    // ------------------------------------------------------------------ the lists: machines, sets

    public static function saveMachine($business_id, array $in, ?Steriliser $m = null, $sure = false): Steriliser
    {
        $err = [];
        $d = ['name' => self::clean($in['name'] ?? '', 100), 'kind' => $in['kind'] ?? ''];
        if (mb_strlen((string) $d['name']) < 2) {
            $err['name'] = __('sterile.e_name');
        }
        if (! in_array($d['kind'], self::KINDS, true)) {
            $err['kind'] = __('sterile.e_kind');
        }
        $heat = isset(self::LEAST[$d['kind']]);
        $d['temp'] = $heat ? self::whole($in['temp'] ?? '', 60, 250) : null;
        $d['minutes'] = $d['kind'] === 'away' ? null : self::whole($in['minutes'] ?? '', 1, 1440);
        if ($heat && ! $d['temp']) {
            $err['temp'] = __('sterile.e_temp');
        }
        if ($d['kind'] !== 'away' && ! $d['minutes']) {
            $err['minutes'] = __('sterile.e_minutes');
        }
        $off = ! empty($in['off']);
        $d['off_note'] = $off ? self::clean($in['off_note'] ?? '', 190) : null;
        if ($off && mb_strlen((string) $d['off_note']) < 3) {
            $err['off_note'] = __('sterile.e_off');
        }
        if (! isset($err['name']) && Steriliser::forBusiness($business_id)->where('name', $d['name'])->when($m, fn ($q) => $q->where('id', '!=', $m->id))->exists()) {
            $err['name'] = __('sterile.e_twice');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        if (! $sure && ($q = self::tooShort($d['kind'], $d['temp'], $d['minutes']))) {
            throw TheatreException::ask([$q]);
        }
        $d['is_active'] = $off ? 0 : 1;
        $m ? $m->update($d) : $m = Steriliser::create($d + ['business_id' => $business_id]);

        return $m;
    }

    public static function saveSet($business_id, array $in, $user, ?InstrumentSet $s = null): InstrumentSet
    {
        $err = [];
        $content = collect(preg_split('/\R/u', (string) ($in['content'] ?? '')))->map(fn ($l) => self::clean($l, 150))->filter()->take(100);
        $d = ['name' => self::clean($in['name'] ?? '', 120), 'pieces' => self::whole($in['pieces'] ?? '', 1, 500), 'content' => $content->implode("\n") ?: null];
        if (mb_strlen((string) $d['name']) < 2) {
            $err['name'] = __('sterile.e_name');
        } elseif (InstrumentSet::forBusiness($business_id)->where('is_active', 1)->where('name', $d['name'])->when($s, fn ($q) => $q->where('id', '!=', $s->id))->exists()) {
            $err['name'] = __('sterile.e_set_twice');
        }
        if ($d['pieces'] === false) {
            $err['pieces'] = __('sterile.e_pieces');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        $ids = array_filter(array_map('intval', (array) ($in['procedure_ids'] ?? [])));
        $d['procedure_ids'] = $ids ? \App\Procedure::where('business_id', $business_id)->whereIn('id', $ids)->pluck('id')->map(fn ($i) => (int) $i)->all() : null;
        $s ? $s->update($d) : $s = InstrumentSet::create($d + ['business_id' => $business_id, 'created_by' => $user->id]);

        return $s;
    }

    /** No longer in the hospital (or back). Its history stays. */
    public static function keepSet(InstrumentSet $s, bool $yes): void
    {
        if (! $yes && self::state($s->last) === 'in') {
            throw new TheatreException(__('sterile.e_in', ['set' => $s->name]));
        }
        if ($yes && InstrumentSet::forBusiness($s->business_id)->where('is_active', 1)->where('name', $s->name)->where('id', '!=', $s->id)->exists()) {
            throw new TheatreException(__('sterile.e_set_twice'));
        }
        $s->update(['is_active' => $yes ? 1 : 0]);
    }

    /** The sets of the hospital with their last pack. */
    public static function sets($business_id, $all = false)
    {
        return InstrumentSet::forBusiness($business_id)->when(! $all, fn ($q) => $q->where('is_active', 1))->with(['last.batch.machine', 'last.booking.patient', 'last.patient'])->orderBy('name')->get();
    }

    // ------------------------------------------------------------------ a load

    /** Too cool or too short to be sure. */
    public static function tooShort($kind, $temp, $minutes): ?string
    {
        if (! isset(self::LEAST[$kind])) {
            return null;
        }
        foreach (self::LEAST[$kind] as [$from, $need]) {
            if ($temp >= $from) {
                return $minutes >= $need ? null : __('sterile.q_short', ['temp' => $from, 'need' => $need, 'min' => $minutes]);
            }
        }

        return __('sterile.q_cool', ['temp' => $temp, 'least' => $from]);
    }

    /** Sets put in a machine. */
    public static function begin($business_id, array $in, $user, $sure = false): SterileLoad
    {
        $err = [];
        $m = Steriliser::forBusiness($business_id)->find((int) ($in['machine_id'] ?? 0));
        if (! $m) {
            $err['machine_id'] = __('sterile.e_machine');
        } elseif (! $m->is_active) {
            $err['machine_id'] = __('sterile.e_machine_off', ['why' => $m->off_note]);
        }
        $ids = array_unique(array_map('intval', (array) ($in['sets'] ?? [])));
        if (! $ids) {
            $err['sets'] = __('sterile.e_sets');
        }
        if (empty($in['washed'])) {
            $err['washed'] = __('sterile.e_washed');
        }
        $temp = $minutes = null;
        if ($m && $m->kind !== 'away') {
            $minutes = self::whole($in['minutes'] ?? '', 1, 1440);
            if (! $minutes) {
                $err['minutes'] = __('sterile.e_minutes');
            }
            if (isset(self::LEAST[$m->kind]) && ! ($temp = self::whole($in['temp'] ?? '', 60, 250))) {
                $err['temp'] = __('sterile.e_temp');
            }
        }
        $at = self::time($in['at'] ?? null);

        return DB::transaction(function () use ($business_id, $in, $user, $sure, $m, $ids, $temp, $minutes, $at, $err) {
            $sets = InstrumentSet::forBusiness($business_id)->where('is_active', 1)->whereIn('id', $ids ?: [0])->lockForUpdate()->orderBy('name')->get();
            if ($ids && $sets->count() !== count($ids)) {
                $err['sets'] = __('sterile.e_sets');
            }
            $sets->load('last.batch.machine');
            $ask = $rows = [];
            foreach ($sets as $s) {
                $st = self::state($s->last);
                if ($st === 'in') {
                    $err['sets'] = __('sterile.e_in', ['set' => $s->name]);
                } elseif ($st === 'ready') {
                    $ask[] = __('sterile.q_ready', ['set' => $s->name, 'date' => $s->last->expires_on->format('d/m')]);
                }
                $last = $s->last ? collect([$s->last->batch ? $s->last->batch->started_at : null, $s->last->used_at, $s->last->spoiled_at])->filter()->max() : null;
                if ($last && $at->lt($last)) {
                    $err['at'] = __('sterile.e_before', ['set' => $s->name, 'time' => $last->format('d/m H:i')]);
                }
                $found = self::whole($in['found'][$s->id] ?? '', 0, 999);
                $words = self::clean($in['found_note'][$s->id] ?? '', 190);
                if ($s->pieces) {
                    if ($found === null || $found === false) {
                        $err['found_'.$s->id] = __('sterile.e_found');
                    } elseif ($found !== (int) $s->pieces && mb_strlen((string) $words) < 3) {
                        $err['found_'.$s->id] = __('sterile.e_found_why', ['n' => $s->pieces]);
                    }
                }
                $rows[] = ['instrument_set_id' => $s->id, 'found' => $s->pieces && $found !== false ? $found : null, 'found_note' => $s->pieces && $found !== (int) $s->pieces ? $words : null];
            }
            if ($m && isset(self::LEAST[$m->kind]) && ! isset($err['machine_id']) && ($busy = SterileLoad::forBusiness($business_id)->where('steriliser_id', $m->id)->whereNull('done_at')->whereNull('failed_at')->lockForUpdate()->first())) {
                $err['machine_id'] = __('sterile.e_busy', ['ref' => $busy->ref_no]);
            }
            if ($err) {
                throw TheatreException::items($err);
            }
            $q = self::tooShort($m->kind, $temp, $minutes);
            if (! $q && $m->minutes && $minutes < $m->minutes && (! $m->temp || $temp <= $m->temp)) {
                $q = __('sterile.q_less', ['machine' => $m->name, 'need' => $m->minutes, 'min' => $minutes]);
            }
            if ($q) {
                array_unshift($ask, $q);
            }
            if ($ask && ! $sure) {
                throw TheatreException::ask($ask);
            }
            $util = new Util();
            $l = SterileLoad::create(['business_id' => $business_id, 'steriliser_id' => $m->id, 'temp' => $temp, 'minutes' => $minutes, 'started_at' => $at, 'started_by' => $user->id, 'note' => self::clean($in['note'] ?? '', 250),
                'ref_no' => $util->generateReferenceNumber('sterile_load', $util->setAndGetReferenceCount('sterile_load', $business_id), $business_id, 'ST-')]);
            $until = $m->kind === 'chemical' ? $at->toDateString() : $at->copy()->addDays(self::days($business_id))->toDateString();
            foreach ($rows as $r) {
                SterilePack::create($r + ['business_id' => $business_id, 'sterile_load_id' => $l->id, 'expires_on' => $until]);
            }

            return $l;
        });
    }

    private static function time($at): Carbon
    {
        try {
            $t = TheatreSafety::time($at);
        } catch (TheatreException $e) {
            throw TheatreException::items(['at' => $e->getMessage()]);
        }
        if ($t->lt(now()->subDays(7))) {
            throw TheatreException::items(['at' => __('sterile.e_week')]);
        }

        return $t;
    }

    /** May the end of a load be written, or corrected (one day)? */
    public static function finishable(SterileLoad $l): bool
    {
        return ! $l->done_at ? ! $l->failed_at : $l->done_at->gt(now()->subDay());
    }

    /** The end of a load: the proof. */
    public static function finish(SterileLoad $l, array $in, $user): SterileLoad
    {
        return DB::transaction(function () use ($l, $in, $user) {
            $l = SterileLoad::with(['machine', 'packs.set'])->lockForUpdate()->findOrFail($l->id);
            if (! self::finishable($l)) {
                throw new TheatreException(__('sterile.e_closed'));
            }
            $err = [];
            $stopped = ($in['end'] ?? '') === 'stopped';
            if (! in_array($in['end'] ?? '', ['ok', 'stopped'], true)) {
                $err['end'] = __('sterile.e_end');
            }
            $strip = $in['strip'] ?? '';
            $bath = optional($l->machine)->kind === 'chemical'; // (nothing is dry, nor wrapped)
            $dry = $bath ? '' : ($in['dry'] ?? '');
            if (! $stopped) {
                if (! in_array($strip, self::STRIP, true)) {
                    $err['strip'] = __('sterile.e_strip');
                }
                if (! $bath && ! in_array($dry, ['yes', 'no'], true)) {
                    $err['dry'] = __('sterile.e_dry');
                }
            }
            $at = trim((string) ($in['at'] ?? '')) === '' && $l->done_at ? $l->done_at : self::time($in['at'] ?? null);
            $end = $l->started_at->copy()->second(0)->addMinutes($stopped ? 0 : (int) $l->minutes);
            if ($at->copy()->second(59)->lt($end)) {
                $err['at'] = __('sterile.e_early', ['time' => $end->format('d/m H:i')]);
            }
            if ($err) {
                throw TheatreException::items($err);
            }
            $bad = $stopped ? 'stopped' : ($strip === 'no' ? 'strip' : ($dry === 'no' ? 'wet' : null));
            $why = self::clean($in['why'] ?? '', 190);
            if (! $bad && ! $bath && $strip === 'none' && mb_strlen((string) $why) < 3) {
                throw TheatreException::ask([__('sterile.q_no_strip')], true);
            }
            $l->update(['done_at' => $at, 'done_by' => $user->id, 'strip' => $stopped ? null : $strip, 'dry' => $stopped || $bath ? null : ($dry === 'yes'), 'why_anyway' => ! $bad && $strip === 'none' ? $why : null,
                'failed_at' => $bad ? now() : null, 'failed_by' => $bad ? $user->id : null, 'fail_reason' => $bad, 'fail_note' => $bad ? self::clean($in['note'] ?? '', 250) : null]);

            return $l;
        });
    }

    /** Written by mistake: only while it runs; the sets are again where they stood. */
    public static function drop(SterileLoad $l): void
    {
        DB::transaction(function () use ($l) {
            $l = SterileLoad::with('packs')->lockForUpdate()->findOrFail($l->id);
            if (self::status($l) !== 'running' || $l->packs->contains(fn ($p) => $p->used_at || $p->spoiled_at)) {
                throw new TheatreException(__('sterile.e_drop'));
            }
            $l->packs->each->delete();
            $l->delete();
        });
    }

    /**
     * Found out later that it had not sterilised. $since: every load of the machine from that day on (a spore test is good
     * back to the one before).
     *
     * @return array [loads now failed, patients to check]
     */
    public static function fail(SterileLoad $l, array $in, $user): array
    {
        $err = [];
        $why = $in['fail_reason'] ?? '';
        $note = self::clean($in['fail_note'] ?? '', 250);
        if (! in_array($why, self::FAIL, true)) {
            $err['fail_reason'] = __('sterile.e_fail');
        } elseif ($why === 'other' && mb_strlen((string) $note) < 3) {
            $err['fail_note'] = __('sterile.e_words');
        }
        $since = trim((string) ($in['since'] ?? ''));
        if ($since !== '') {
            $day = preg_match('/^\d{4}-\d{2}-\d{2}$/', $since) ? OutsideTests::date($since) : null;
            if (! $day || $day->gt($l->started_at) || $day->lt(today()->subYear())) {
                $err['since'] = __('sterile.e_since', ['date' => $l->started_at->format('d/m/Y')]);
            }
        }
        if ($err) {
            throw TheatreException::items($err);
        }

        return DB::transaction(function () use ($l, $since, $why, $note, $user) {
            $list = SterileLoad::forBusiness($l->business_id)->whereNull('failed_at')->where(fn ($q) => $q->where('id', $l->id)
                ->when($since !== '', fn ($w) => $w->orWhere(fn ($x) => $x->where('steriliser_id', $l->steriliser_id)->where('started_at', '>=', $since.' 00:00:00'))))->lockForUpdate()->with('packs')->get();
            if ($list->isEmpty()) {
                throw new TheatreException(__('sterile.e_already'));
            }
            foreach ($list as $x) {
                $x->update(['failed_at' => now(), 'failed_by' => $user->id, 'fail_reason' => $why, 'fail_note' => $note]);
            }

            return [$list->count(), $list->flatMap->packs->filter(fn ($p) => $p->used_at && ! $p->checked_at)->map(fn ($p) => $p->theatre_booking_id ? 'b'.$p->theatre_booking_id : 'p'.$p->id)->unique()->count()];
        });
    }

    /** Said by mistake that it had failed: only when its own proof was good. */
    public static function restorable(SterileLoad $l): bool
    {
        return $l->failed_at && $l->done_at && $l->dry !== false && in_array($l->strip, ['yes', 'none'], true);
    }

    public static function restore(SterileLoad $l): void
    {
        if (! self::restorable($l)) {
            throw new TheatreException(__('sterile.e_restore'));
        }
        $l->update(['failed_at' => null, 'failed_by' => null, 'fail_reason' => null, 'fail_note' => null]);
    }

    // ------------------------------------------------------------------ a set opened, spoiled

    /** Torn, wet, opened for nothing: to sterilise again. */
    public static function spoil(InstrumentSet $s, $why, $user): void
    {
        if (! in_array(self::state($s->last), ['ready', 'expired'], true)) {
            throw new TheatreException(__('sterile.e_moved'));
        }
        if (! in_array($why, self::SPOILED, true)) {
            throw TheatreException::items(['spoiled' => __('sterile.e_spoiled')]);
        }
        $s->last->update(['spoiled' => $why, 'spoiled_at' => now(), 'spoiled_by' => $user->id]);
    }

    /** From twelve hours before the operation, to three days after it. */
    public static function takes(TheatreBooking $b): bool
    {
        switch ($b->status) {
            case 'scheduled':
                return abs(now()->diffInMinutes($b->scheduled_at, false)) <= 720;
            case 'in_progress':
                return true;
            case 'completed':
                return $b->ended_at && $b->ended_at->gt(now()->subDays(3));
        }

        return false;
    }

    /** The sets opened for an operation. */
    public static function of(TheatreBooking $b)
    {
        return self::ready() ? SterilePack::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->with(['set', 'batch.machine', 'user', 'checker'])->orderBy('id')->get() : collect();
    }

    /** What makes a pack doubtful for a patient: said before it is written. */
    private static function doubt(SterilePack $p, InstrumentSet $s, Carbon $day): ?string
    {
        $st = self::state($p, $day);
        if ($st === 'in') {
            return __('sterile.q_in', ['set' => $s->name]);
        }
        if ($st === 'expired') {
            return __('sterile.q_expired', ['set' => $s->name, 'date' => $p->expires_on->format('d/m/Y')]);
        }

        return optional($p->batch->machine)->kind === 'chemical' ? __('sterile.q_chemical', ['set' => $s->name]) : null;
    }

    /** Sets opened: for an operation ($b), or for something else ($for, $contact_id). */
    private static function open($business_id, array $ids, Carbon $at, array $keep, $why, $user): int
    {
        return DB::transaction(function () use ($business_id, $ids, $at, $keep, $why, $user) {
            $sets = InstrumentSet::forBusiness($business_id)->whereIn('id', $ids ?: [0])->lockForUpdate()->orderBy('name')->get();
            if (! $ids || $sets->count() !== count($ids)) {
                throw TheatreException::items(['sets' => __('sterile.e_sets')]);
            }
            $sets->load('last.batch.machine');
            $ask = [];
            foreach ($sets as $s) {
                if (! in_array(self::state($s->last, $at), ['ready', 'expired', 'in'], true) || $s->last->batch->started_at->gt($at)) {
                    throw TheatreException::items(['sets' => __('sterile.e_not_sterile', ['set' => $s->name])]);
                }
                if ($q = self::doubt($s->last, $s, $at)) {
                    $ask[$s->id] = $q;
                }
            }
            $why = self::clean($why, 190);
            if ($ask && mb_strlen((string) $why) < 3) {
                throw TheatreException::ask($ask, true);
            }
            foreach ($sets as $s) {
                $s->last->update($keep + ['used_at' => $at, 'used_by' => $user->id, 'why_anyway' => isset($ask[$s->id]) ? $why : null]);
            }

            return $sets->count();
        });
    }

    public static function useFor(TheatreBooking $b, array $in, $user): int
    {
        if (! self::takes($b)) {
            throw new TheatreException(__('sterile.e_not_now'));
        }

        return self::open($b->business_id, array_unique(array_map('intval', (array) ($in['sets'] ?? []))), $b->started_at && $b->started_at->isPast() ? $b->started_at : now(), ['theatre_booking_id' => $b->id, 'contact_id' => $b->contact_id], $in['why'] ?? '', $user);
    }

    /** A delivery, a dressing on a ward: what for, and for whom (the file number finds the patient). */
    public static function useElse(InstrumentSet $s, array $in, $user): void
    {
        $for = self::clean($in['used_for'] ?? '', 120);
        $who = self::clean($in['who'] ?? '', 60);
        $err = [];
        if (mb_strlen((string) $for) < 3) {
            $err['used_for'] = __('sterile.e_used_for');
        }
        if (mb_strlen((string) $who) < 2) {
            $err['who'] = __('sterile.e_who');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        $c = Contact::where('business_id', $s->business_id)->whereHas('patientDetails', fn ($q) => $q->where('file_number', $who))->first();
        self::open($s->business_id, [$s->id], now(), ['used_for' => $c ? $for : $for.', '.$who, 'contact_id' => optional($c)->id], $in['why'] ?? '', $user);
    }

    /** Written for the wrong set: it was not opened. */
    public static function notOpened(SterilePack $p): void
    {
        $last = SterilePack::where('instrument_set_id', $p->instrument_set_id)->max('id');
        if (! $p->used_at || (int) $last !== (int) $p->id) {
            throw new TheatreException(__('sterile.e_moved'));
        }
        if ($p->checked_at || $p->used_at->lt(now()->subDays(7))) {
            throw new TheatreException(__('sterile.e_old'));
        }
        $p->update(['used_at' => null, 'used_by' => null, 'theatre_booking_id' => null, 'contact_id' => null, 'used_for' => null, 'why_anyway' => null]);
    }

    /** Before the cut: a set already written for this patient, whose sterilisation has failed since. */
    public static function worries(TheatreBooking $b): array
    {
        return self::of($b)->filter(fn ($p) => $p->batch && $p->batch->failed_at)->map(fn ($p) => __('sterile.w_failed', ['set' => optional($p->set)->name, 'ref' => $p->batch->ref_no]))->values()->all();
    }

    // ------------------------------------------------------------------ a failed sterilisation: the patients

    /** Packs opened for somebody out of a load that failed, not checked yet: [key => packs], a line for each patient. */
    public static function toCheck($business_id)
    {
        if (! self::ready()) {
            return collect();
        }

        return SterilePack::forBusiness($business_id)->whereNotNull('used_at')->whereNull('checked_at')->whereHas('batch', fn ($q) => $q->whereNotNull('failed_at'))
            ->with(['set', 'batch.machine', 'booking.patient.patientDetails', 'booking.surgeon', 'patient.patientDetails'])->orderBy('used_at')->limit(500)->get()
            ->groupBy(fn ($p) => $p->theatre_booking_id ? 'b'.$p->theatre_booking_id : 'p'.$p->id);
    }

    public static function check(SterilePack $p, $words, $user): void
    {
        $words = self::clean($words, 250);
        if (mb_strlen((string) $words) < 3) {
            throw TheatreException::items(['checked_words' => __('sterile.e_checked')]);
        }
        $n = SterilePack::forBusiness($p->business_id)->whereNotNull('used_at')->whereNull('checked_at')->whereHas('batch', fn ($q) => $q->whereNotNull('failed_at'))
            ->where(fn ($q) => $p->theatre_booking_id ? $q->where('theatre_booking_id', $p->theatre_booking_id) : $q->where('id', $p->id))->get();
        if ($n->isEmpty()) {
            throw new TheatreException(__('sterile.e_moved'));
        }
        $n->each->update(['checked_at' => now(), 'checked_by' => $user->id, 'checked_words' => $words]);
    }

    // ------------------------------------------------------------------ the page, the calls

    public static function running($business_id)
    {
        return SterileLoad::forBusiness($business_id)->whereNull('done_at')->whereNull('failed_at')->with(self::LOAD_WITH)->orderBy('started_at')->get();
    }

    public static function endsAt(SterileLoad $l): Carbon
    {
        return $l->started_at->copy()->addMinutes((int) $l->minutes);
    }

    public static function late(SterileLoad $l): bool
    {
        return self::status($l) === 'running' && self::endsAt($l)->lt(now()->subMinutes(optional($l->machine)->kind === 'away' ? 2880 : self::LATE));
    }

    /**
     * Operations of today and tomorrow whose sets are not ready: [[booking, [names of what is missing]], ...]. Only for the
     * operations a set of the list is for. A box is counted for one operation; two boxes of one kind have a number at the end.
     */
    public static function needs($business_id): array
    {
        if (! self::used($business_id)) {
            return [];
        }
        $sets = self::sets($business_id)->filter(fn ($s) => $s->procedure_ids);
        if ($sets->isEmpty()) {
            return [];
        }
        $ops = TheatreBooking::forBusiness($business_id)->where('status', 'scheduled')->whereBetween('scheduled_at', [now()->subHours(6), today()->addDay()->endOfDay()])->whereNotNull('procedure_id')->with('patient')->orderBy('scheduled_at')->get();
        $given = SterilePack::forBusiness($business_id)->whereIn('theatre_booking_id', $ops->pluck('id'))->with('set')->get()->groupBy('theatre_booking_id');
        $taken = $out = [];
        foreach ($ops as $b) {
            $miss = [];
            $have = ($given[$b->id] ?? collect())->map(fn ($p) => self::kindOf(optional($p->set)->name))->all();
            foreach ($sets->filter(fn ($s) => in_array((int) $b->procedure_id, array_map('intval', $s->procedure_ids), true))->groupBy(fn ($s) => self::kindOf($s->name)) as $kind => $boxes) {
                if (in_array($kind, $have, true)) {
                    continue;
                }
                $one = $boxes->first(fn ($s) => ! isset($taken[$s->id]) && self::state($s->last, $b->scheduled_at) === 'ready');
                if ($one) {
                    $taken[$one->id] = 1;
                } else {
                    $miss[] = $boxes->first()->name;
                }
            }
            if ($miss) {
                $out[] = [$b, $miss];
            }
        }

        return $out;
    }

    /** Operations of the last week for which no set was written. */
    public static function unsaid($business_id)
    {
        $since = self::ready() ? SterilePack::forBusiness($business_id)->whereNotNull('theatre_booking_id')->min('used_at') : null;
        if (! $since) {
            return collect(); // (the hospital does not write them yet)
        }

        return TheatreBooking::forBusiness($business_id)->whereIn('status', ['in_progress', 'completed'])->where('started_at', '>=', max($since, now()->subDays(7)->toDateTimeString()))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('sterile_packs as p')->whereColumn('p.theatre_booking_id', 'theatre_bookings.id'))->with('patient')->orderByDesc('started_at')->limit(50)->get();
    }

    public static function count($business_id): int
    {
        return self::ready() ? self::toCheck($business_id)->count() + self::running($business_id)->filter(fn ($l) => self::late($l))->count() + count(self::needs($business_id)) : 0;
    }

    /** The last thirty days in figures. */
    public static function figures($business_id): array
    {
        $l = SterileLoad::forBusiness($business_id)->where('started_at', '>=', today()->subDays(30))->whereNotNull('done_at')->get();

        return ['n' => $l->count(), 'bad' => $l->whereNotNull('failed_at')->count(), 'none' => $l->whereNull('failed_at')->where('strip', 'none')->count()];
    }

    /** The surgeon's list (shape of WardCare::forDoctor): patients operated with instruments of a failed sterilisation. */
    public static function forDoctor($business_id, $user_id): array
    {
        if (! self::on($business_id)) {
            return [];
        }
        $out = [];
        foreach (self::toCheck($business_id) as $packs) {
            $p = $packs->first();
            if ((int) ($p->booking ? ($p->booking->surgeon_id ?: $p->booking->created_by) : $p->used_by) !== (int) $user_id) {
                continue; // (stays until the patient is checked; without an operation: who opened the set)
            }
            $name = optional($p->booking ? $p->booking->patient : $p->patient)->name;
            $out[] = ['key' => 'stc'.$p->id, 'kind' => 'result', 'urgent' => true, 'icon' => 'fa-exclamation-triangle', 'peek' => __('sterile.al_check'), 'title' => __('sterile.al_check_of', ['name' => $name ?: $p->used_for]),
                'sub' => __('sterile.al_sub', ['op' => $p->booking ? $p->booking->procedure_name : $p->used_for, 'date' => $p->used_at->format('d/m')])];
        }

        return array_slice($out, 0, 8);
    }

    /** Who is reminded: the theatre, and whoever put a load in a machine this month. */
    public static function follows($user, $business_id): bool
    {
        return $user->can('theatre.record_procedure') || (self::mayWork($user) && SterileLoad::forBusiness($business_id)->where('started_by', $user->id)->where('started_at', '>=', today()->subDays(30))->exists());
    }

    /** For the theatre: loads to take out, sets missing for the next operations, patients nobody else is called for. */
    public static function forTheatre($business_id): ?array
    {
        if (! self::on($business_id)) {
            return null;
        }
        $late = self::running($business_id)->filter(fn ($l) => self::late($l))->count();
        $needs = self::needs($business_id);
        $check = self::toCheck($business_id)->count();
        $n = $late + count($needs) + $check;
        $say = array_filter([$check ? trans_choice('sterile.b_check', $check, ['n' => $check]) : null, $needs ? __('sterile.b_needs', ['op' => $needs[0][0]->procedure_name, 'time' => $needs[0][0]->scheduled_at->format($needs[0][0]->scheduled_at->isToday() ? 'H:i' : 'd/m H:i')]) : null,
            $late ? trans_choice('sterile.b_late', $late, ['n' => $late]) : null]);

        return $n ? ['count' => $n, 'say' => implode(' · ', $say), 'urgent' => (bool) $check] : null;
    }

    /** Where a call leads (App\Utils\WardCare::open). */
    public static function openUrl($business_id, $key): ?string
    {
        return self::ready() && preg_match('/^stc(\d+)$/', (string) $key, $m) && ($p = SterilePack::forBusiness($business_id)->find((int) $m[1])) ? url('theatre/instruments').'#chk'.($p->theatre_booking_id ? 'b'.$p->theatre_booking_id : 'p'.$p->id) : null;
    }
}
