<?php

namespace App\Utils;

use App\PostnatalCheck;
use App\TheatreBooking;
use App\WoundCheck;
use App\WoundFollow;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova theatre: the wound after an operation (after the WHO protocol for hospitals with few means).
 *
 *  - Asked about at about 7 and 30 days (and 14, when the hospital wants it; 90 when a plate or a net was left inside), by
 *    phone or face to face: the same few questions, all answered, also when the answer is no.
 *  - A bad sign calls the surgeon, who says: not infected, to see again, or infected, how deep, and what is done. An
 *    infection stays on the list until it is healed.
 *  - Counted: infections out of the operations of a period, and those whose end nobody knows; what the infected ones had in
 *    common (the room, a set of instruments), when it is more often there than elsewhere.
 *
 * Where a wound stands is calculated (state()), never written.
 */
class WoundCare
{
    const HOW = ['phone', 'seen', 'message'];

    /** question => its answers, the good one first. */
    const QUESTIONS = ['pain' => ['no', 'yes'], 'swelling' => ['no', 'yes'], 'red' => ['no', 'yes'], 'fluid' => ['none', 'clear', 'pus'], 'open' => ['no', 'yes'], 'fever' => ['no', 'yes']];

    const JUDGED = ['fine', 'watch', 'infected', 'healed'];

    const DEPTHS = ['skin', 'deep', 'organ'];

    const CLASSES = ['clean', 'cleanc', 'contam', 'dirty'];

    const CLOSE = ['elsewhere', 'refused', 'lost', 'died'];

    /** An infection of the operation: within so many days of it (WHO, CDC); with something left inside. */
    const WITHIN = 30;

    const WITHIN_LEFT = 90;

    /** From this day on, the last answer says how it ended. */
    const LAST = 28;

    /** Treated: looked at again at least every so many days. */
    const EVERY = 7;

    const WITH = ['patient.patientDetails', 'surgeon', 'procedure', 'woundFollow', 'woundChecks.by', 'woundChecks.judge'];

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('wound_checks') && TheatreSafety::available();
    }

    public static function on($business_id): bool
    {
        return self::ready() && (bool) ClinicSettings::get($business_id, 'wound_on');
    }

    // ------------------------------------------------------------------ who may

    /** Asks the patient, looks at the wound: the theatre, the nurses, the doctors. */
    public static function mayWrite($u = null): bool
    {
        $u = $u ?: auth()->user();

        return TheatreSafety::mayPrepare($u) || $u->can('consultation.create');
    }

    /** Says if it is an infection: a doctor. */
    public static function mayJudge($u = null): bool
    {
        return ($u ?: auth()->user())->can('consultation.create');
    }

    public static function maySee($u = null): bool
    {
        $u = $u ?: auth()->user();

        return self::mayWrite($u) || $u->can('theatre.view');
    }

    /** "Never a wound for this operation": those who run the theatre. */
    public static function mayAlways($u = null): bool
    {
        return TheatreSafety::mayRun($u) || TheatreCosts::mayManage($u);
    }

    // ------------------------------------------------------------------ small things

    private static function clean($v, $max): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    public static function opDay(TheatreBooking $b): Carbon
    {
        return ($b->started_at ?: $b->ended_at ?: $b->scheduled_at)->copy()->startOfDay();
    }

    /** The same day, in SQL. */
    private static function daySql()
    {
        return DB::raw('COALESCE(theatre_bookings.started_at, theatre_bookings.ended_at, theatre_bookings.scheduled_at)');
    }

    /** How many days since the operation. */
    public static function days(TheatreBooking $b, ?Carbon $at = null): int
    {
        return (int) self::opDay($b)->diffInDays(($at ?: now())->copy()->startOfDay(), false);
    }

    /** The days on which the patient is asked: [day => [from, until]]. */
    public static function stages($business_id, bool $left = false): array
    {
        $two = (bool) ClinicSettings::get($business_id, 'wound_14');

        return [7 => [5, $two ? 12 : 27]] + ($two ? [14 => [13, 27]] : []) + [30 => [self::LAST, 45]] + ($left ? [90 => [88, 120]] : []);
    }

    /** What the answers say: 0 good, 1 a doctor looks at it, 2 danger. */
    public static function level(array $s): int
    {
        $bad = 0;
        foreach (self::QUESTIONS as $q => $a) {
            $bad += isset($s[$q]) && $s[$q] !== $a[0] ? 1 : 0;
        }
        if (($s['fluid'] ?? '') === 'pus' || ($s['open'] ?? '') === 'yes' || (($s['fever'] ?? '') === 'yes' && $bad > 1)) {
            return 2;
        }

        return $bad ? 1 : 0;
    }

    /** The bad signs, in words. */
    public static function signsLine(WoundCheck $c): string
    {
        $out = [];
        foreach (self::QUESTIONS as $q => $a) {
            $v = ((array) $c->signs)[$q] ?? null;
            if ($v !== null && $v !== $a[0]) {
                $out[] = __('wound.b_'.$q.($q === 'fluid' ? '_'.$v : ''));
            }
        }

        return $out ? implode(', ', $out) : __('wound.all_good');
    }

    /** What is kept about the wound, or an empty one. */
    public static function of(TheatreBooking $b): WoundFollow
    {
        return $b->woundFollow ?: new WoundFollow(['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'theatre_booking_id' => $b->id]);
    }

    /** Locked: two people writing about one wound at the same time. */
    private static function file(TheatreBooking $b): WoundFollow
    {
        TheatreBooking::whereKey($b->id)->lockForUpdate()->value('id');

        return WoundFollow::firstOrCreate(['theatre_booking_id' => $b->id], ['business_id' => $b->business_id, 'contact_id' => $b->contact_id]);
    }

    // ------------------------------------------------------------------ where a wound stands

    /** An operation that leaves a wound to follow. */
    public static function follows(TheatreBooking $b): bool
    {
        return $b->status === 'completed' && $b->outcome !== 'died' && ! optional($b->procedure)->no_wound && ! optional($b->woundFollow)->no_wound;
    }

    public static function infected(TheatreBooking $b): bool
    {
        $f = $b->woundFollow;

        return $f && $f->infected_on && ! $f->healed_on;
    }

    /** Counted as an infection of the operation: within 30 days (90 with something left inside). */
    public static function counts(TheatreBooking $b): bool
    {
        $f = $b->woundFollow;

        return $f && $f->infected_on && self::days($b, $f->infected_on) <= ($f->left_in ? self::WITHIN_LEFT : self::WITHIN);
    }

    /** The last answer. */
    public static function last(TheatreBooking $b): ?WoundCheck
    {
        return $b->woundChecks->where('answered', true)->last();
    }

    /** The last doctor's word. */
    public static function said(TheatreBooking $b): ?WoundCheck
    {
        return $b->woundChecks->whereNotNull('judged_at')->last();
    }

    /** An answer that says something bad waits for the doctor. */
    public static function toJudge(TheatreBooking $b): ?WoundCheck
    {
        $c = self::last($b);

        return $c && $c->level > 0 && ! $c->judged_at ? $c : null;
    }

    /**
     * ['st' => off | closed | judge | treat | again | due | later | done | unknown, 'stage' => 7|14|30|90, 'on' => the day, 'late', 'due' => something to
     * do today, 'tried' => called today, nobody answered, 'tries' => how often since the last answer, 'stitches' => to take out].
     */
    public static function state(TheatreBooking $b): array
    {
        $f = $b->woundFollow;
        $o = ['st' => 'off', 'stage' => null, 'on' => null, 'late' => false, 'due' => false, 'tried' => false, 'tries' => 0, 'stitches' => false];
        if (! self::follows($b)) {
            return $o;
        }
        if (($f && $f->closed_at) || optional(optional($b->patient)->patientDetails)->deceased_at) {
            return ['st' => 'closed'] + $o;
        }
        $last = self::last($b);
        $none = $b->woundChecks->filter(fn ($c) => ! $c->answered && (! $last || $c->checked_at->gte($last->checked_at)));
        $o['tries'] = $none->count();
        $o['tried'] = $none->contains(fn ($c) => $c->checked_at->isToday());
        $o['stitches'] = (bool) ($f && $f->stitches_on && ! $f->stitches_out_at && $f->stitches_on->lte(today()));

        if (self::toJudge($b)) {
            return ['st' => 'judge', 'due' => true] + $o;
        }
        $said = self::said($b);
        if (self::infected($b)) {
            $seen = $last && $last->checked_at->gt($f->infected_on) ? $last->checked_at : $f->infected_on;
            $on = $said && $last && $said->id === $last->id && $said->again_on ? $said->again_on : $seen->copy()->startOfDay()->addDays(self::EVERY);

            return ['st' => 'treat', 'on' => $on, 'due' => $on->lte(today()), 'late' => $on->lt(today())] + $o;
        }
        if ($last && $last->judged === 'watch' && $last->again_on) {
            return ($last->again_on->lte(today()) ? ['st' => 'again', 'due' => ! $o['tried'], 'late' => $last->again_on->lt(today())] : ['st' => 'later']) + ['on' => $last->again_on] + $o;
        }
        if ($f && $f->healed_on) {
            return ['st' => 'done'] + $o;
        }
        $day = self::days($b);
        foreach (self::stages($b->business_id, (bool) optional($f)->left_in) as $n => [$from, $until]) {
            $asked = $b->woundChecks->contains(fn ($c) => $c->answered && self::days($b, $c->checked_at) >= $from && self::days($b, $c->checked_at) <= $until);
            if ($day > $until || $asked) {
                continue;
            }

            return ($day >= $from ? ['st' => 'due', 'due' => ! $o['tried'], 'late' => $day > $n + 3] : ['st' => 'later']) + ['stage' => $n, 'on' => self::opDay($b)->addDays($n)] + $o;
        }

        return ['st' => $last && self::days($b, $last->checked_at) >= self::LAST ? 'done' : 'unknown'] + $o;
    }

    /** One line: where it stands. */
    public static function line(TheatreBooking $b, ?array $s = null): string
    {
        $s = $s ?: self::state($b);
        $f = self::of($b);
        $d = $s['on'] ? $s['on']->format('d/m') : '';
        switch ($s['st']) {
            case 'closed':
                return __('wound.c_'.($f->close_reason ?: 'died')).($f->close_note ? ': '.$f->close_note : '');
            case 'judge':
                return self::signsLine(self::toJudge($b));
            case 'treat':
                return __('wound.l_treat', ['depth' => __('wound.d_'.$f->depth), 'date' => $f->infected_on->format('d/m/Y')]).' · '.($s['due'] ? __('wound.l_look_now') : __('wound.l_look_on', ['date' => $d]));
            case 'again':
                return __('wound.l_again', ['date' => $d]);
            case 'due':
                return __('wound.l_due', ['n' => $s['stage']]).($s['tries'] ? ' · '.trans_choice('wound.l_tries', $s['tries'], ['n' => $s['tries']]) : '');
            case 'later':
                return __('wound.l_later', ['date' => $d]);
            case 'done':
                return $f->healed_on ? __('wound.l_healed', ['date' => $f->healed_on->format('d/m/Y')]) : __('wound.l_done');
            case 'unknown':
                return __('wound.l_unknown');
        }

        return __('wound.l_off');
    }

    // ------------------------------------------------------------------ written

    private static function guard(TheatreBooking $b): void
    {
        if (! self::follows($b)) {
            throw new TheatreException(__('wound.e_off'));
        }
        if (optional($b->woundFollow)->closed_at) {
            throw new TheatreException(__('wound.e_closed'));
        }
    }

    /** What the doctor says: [what is wrong, what is kept, what is asked first]. */
    private static function readJudge(TheatreBooking $b, array $signs, Carbon $at, array $in): array
    {
        $err = $ask = [];
        $open = self::infected($b);
        $j = $in['judged'] ?? '';
        $words = self::clean($in['judged_words'] ?? '', 500);
        if (! in_array($j, $open ? ['infected', 'healed', 'fine'] : ['fine', 'watch', 'infected'], true)) {
            return [['judged' => __('wound.e_judged')], [], []];
        }
        $again = null;
        if ($j === 'watch' || $j === 'infected') {
            $raw = trim((string) ($in['again_on'] ?? ''));
            $again = $raw === '' ? null : OutsideTests::date($raw);
            if ($raw === '' && $j === 'watch') {
                $err['again_on'] = __('wound.e_again_need');
            } elseif ($raw !== '' && (! $again || $again->lte($at->copy()->startOfDay()) || $again->gt(today()->addDays(90)))) {
                $err['again_on'] = __('wound.e_again');
            }
        }
        $file = [];
        if ($j === 'infected') {
            $file['depth'] = $in['depth'] ?? '';
            if (! in_array($file['depth'], self::DEPTHS, true)) {
                $err['depth'] = __('wound.e_depth');
            }
            if (mb_strlen((string) $words) < 3) {
                $err['judged_words'] = __('wound.e_words');
            }
            $raw = trim((string) ($in['infected_on'] ?? ''));
            $on = $raw === '' ? ($open ? $b->woundFollow->infected_on : $at->copy()->startOfDay()) : OutsideTests::date($raw);
            if (! $on || $on->gt(today()) || $on->lt(self::opDay($b))) {
                $err['infected_on'] = __('wound.e_since', ['date' => self::opDay($b)->format('d/m/Y')]);
            }
            $file['infected_on'] = $on;
            $file['germ'] = self::clean($in['germ'] ?? '', 150);
        } elseif (in_array($j, ['fine', 'healed'], true) && ($signs['fluid'] ?? '') === 'pus') {
            $ask[] = __('wound.q_pus');
        }

        return [$err, ['judged' => $j, 'judged_words' => $words, 'again_on' => optional($again)->toDateString(), 'file' => $file], $ask];
    }

    private static function keepJudge(TheatreBooking $b, WoundCheck $c, array $j, $user): void
    {
        $f = self::file($b);
        $keep = $j['file'];
        unset($j['file']);
        $c->update($j + ['judged_at' => now(), 'judged_by' => $user->id]);
        if ($j['judged'] === 'infected') {
            $f->update(['infected_on' => $keep['infected_on']->toDateString(), 'depth' => $keep['depth'], 'germ' => $keep['germ'] ?: $f->germ, 'healed_on' => null, 'healed_by' => null]);
        } elseif ($j['judged'] === 'healed') {
            $f->update(['healed_on' => $c->checked_at->toDateString(), 'healed_by' => $user->id]);
        } elseif ($j['judged'] === 'fine' && $f->infected_on && ! $f->healed_on) {
            $f->update(['infected_on' => null, 'depth' => null, 'germ' => null]); // not an infection after all
        }
    }

    private static function refuse(array $err, array $ask, $sure): void
    {
        if ($err) {
            throw TheatreException::items($err);
        }
        if ($ask && ! $sure) {
            throw TheatreException::ask($ask);
        }
    }

    /** The patient seen, or asked: every question. A doctor may say at once what it is. */
    public static function look(TheatreBooking $b, array $in, $user, $sure = false): WoundCheck
    {
        self::guard($b);
        $err = $signs = $ask = [];
        $how = $in['how'] ?? '';
        if (! in_array($how, self::HOW, true)) {
            $err['how'] = __('wound.e_how');
        }
        foreach (self::QUESTIONS as $q => $answers) {
            $a = $in['s_'.$q] ?? '';
            if (! in_array($a, $answers, true)) {
                $err['s_'.$q] = __('wound.e_answer');
            } else {
                $signs[$q] = $a;
            }
        }
        $at = now();
        try {
            $at = TheatreSafety::time($in['at'] ?? null);
            $last = self::last($b);
            if ($at->lt(now()->subDays(4)) || $at->lt(self::opDay($b))) {
                $err['at'] = __('wound.e_when');
            } elseif ($last && $at->lt($last->checked_at)) {
                $err['at'] = __('wound.e_before', ['at' => $last->checked_at->format('d/m/Y H:i')]);
            }
        } catch (TheatreException $e) {
            $err['at'] = $e->getMessage();
        }
        $j = null;
        if (! empty($in['judged']) && self::mayJudge($user)) {
            [$wrong, $j, $ask] = self::readJudge($b, $signs, $at, $in);
            $err += $wrong;
        }
        self::refuse($err, $ask, $sure);

        return DB::transaction(function () use ($b, $in, $user, $how, $signs, $at, $j) {
            self::file($b);
            $c = WoundCheck::create(['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'theatre_booking_id' => $b->id, 'checked_at' => $at, 'checked_by' => $user->id, 'how' => $how, 'answered' => 1,
                'signs' => $signs, 'level' => self::level($signs), 'note' => self::clean($in['note'] ?? '', 500)]);
            if ($j) {
                self::keepJudge($b, $c, $j, $user);
            }

            return $c;
        });
    }

    /** Called, and nobody answered: tried again another day. */
    public static function tried(TheatreBooking $b, $user): void
    {
        self::guard($b);
        DB::transaction(function () use ($b, $user) {
            self::file($b);
            if (WoundCheck::where('theatre_booking_id', $b->id)->where('answered', 0)->where('checked_at', '>', now()->subMinutes(30))->exists()) {
                return; // pressed twice
            }
            WoundCheck::create(['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'theatre_booking_id' => $b->id, 'checked_at' => now(), 'checked_by' => $user->id, 'how' => 'phone', 'answered' => 0]);
        });
    }

    /** What the doctor says of the last answer. */
    public static function judge(WoundCheck $c, array $in, $user, $sure = false): void
    {
        $b = TheatreBooking::with(self::WITH)->findOrFail($c->theatre_booking_id);
        self::guard($b);
        $last = self::last($b);
        if (! $last || (int) $last->id !== (int) $c->id) {
            throw new TheatreException(__('wound.e_moved'));
        }
        [$err, $j, $ask] = self::readJudge($b, (array) $c->signs, $c->checked_at, $in);
        self::refuse($err, $ask, $sure);
        DB::transaction(fn () => self::keepJudge($b, $last, $j, $user));
    }

    /** Written on the wrong patient: by the one who wrote it, the same day, before a doctor spoke. */
    public static function removable(WoundCheck $c, $user): bool
    {
        return (int) $c->checked_by === (int) $user->id && $c->created_at->gt(now()->subDay()) && ! $c->judged_at && ! $c->postnatal_check_id;
    }

    public static function remove(WoundCheck $c, $user): void
    {
        if (! self::removable($c, $user)) {
            throw new TheatreException(__('wound.e_remove'));
        }
        $c->delete();
    }

    /** What kind of wound, what was left inside, when the stitches come out; or no wound at all. */
    public static function kind(TheatreBooking $b, array $in, $user): void
    {
        if ($b->status !== 'completed' || $b->outcome === 'died') {
            throw new TheatreException(__('wound.e_off'));
        }
        if (! empty($in['no_wound'])) {
            if (optional($b->woundFollow)->infected_on) {
                throw TheatreException::items(['no_wound' => __('wound.e_no_wound')]);
            }
            DB::transaction(function () use ($b, $in, $user) {
                self::file($b)->update(['no_wound' => 1]);
                if (! empty($in['always']) && $b->procedure && self::mayAlways($user)) {
                    $b->procedure->update(['no_wound' => 1]);
                }
            });

            return;
        }
        if (optional($b->procedure)->no_wound && ! self::mayAlways($user)) {
            throw new TheatreException(__('wound.e_always'));
        }
        $err = [];
        $class = $in['wound_class'] ?? '';
        if ($class !== '' && ! in_array($class, self::CLASSES, true)) {
            $err['wound_class'] = __('wound.e_judged');
        }
        $raw = trim((string) ($in['stitches_on'] ?? ''));
        $day = $raw === '' ? null : OutsideTests::date($raw);
        if ($raw !== '' && (! $day || $day->lte(self::opDay($b)) || $day->gt(self::opDay($b)->addDays(60)))) {
            $err['stitches_on'] = __('wound.e_stitches');
        }
        self::refuse($err, [], true);
        DB::transaction(function () use ($b, $in, $class, $day) {
            $f = self::file($b);
            $same = optional($f->stitches_on)->toDateString() === optional($day)->toDateString();
            $f->update(['wound_class' => $class ?: null, 'left_in' => empty($in['left_in']) ? 0 : 1, 'no_wound' => 0, 'stitches_on' => optional($day)->toDateString()] + ($same ? [] : ['stitches_out_at' => null, 'stitches_by' => null]));
            if (optional($b->procedure)->no_wound) {
                $b->procedure->update(['no_wound' => 0]);
            }
        });
    }

    public static function stitchesOut(TheatreBooking $b, $user): void
    {
        self::guard($b);
        $f = $b->woundFollow;
        if (! $f || ! $f->stitches_on || $f->stitches_out_at) {
            throw new TheatreException(__('wound.e_moved'));
        }
        $f->update(['stitches_out_at' => now(), 'stitches_by' => $user->id]);
    }

    /** No longer followed: why. */
    public static function close(TheatreBooking $b, array $in, $user): void
    {
        self::guard($b);
        $reason = $in['close_reason'] ?? '';
        $note = self::clean($in['close_note'] ?? '', 250);
        $err = [];
        if (! in_array($reason, self::CLOSE, true)) {
            $err['close_reason'] = __('wound.e_judged');
        } elseif ($reason === 'elsewhere' && mb_strlen((string) $note) < 3) {
            $err['close_note'] = __('wound.e_where');
        } elseif ($reason === 'lost' && ! $b->woundChecks->contains(fn ($c) => ! $c->answered)) {
            $err['close_reason'] = __('wound.e_lost');
        }
        self::refuse($err, [], true);
        DB::transaction(fn () => self::file($b)->update(['close_reason' => $reason, 'close_note' => $note, 'closed_at' => now(), 'closed_by' => $user->id]));
    }

    public static function reopen(TheatreBooking $b): void
    {
        if (! optional($b->woundFollow)->closed_at) {
            throw new TheatreException(__('wound.e_moved'));
        }
        $b->woundFollow->update(['close_reason' => null, 'close_note' => null, 'closed_at' => null, 'closed_by' => null]);
    }

    // ------------------------------------------------------------------ a mother seen after a caesarean

    /** The midwife looked at the wound of a mother (App\Utils\Postnatal): it counts here too, nobody asks her twice. */
    public static function fromPostnatal(PostnatalCheck $p, $contact_id): void
    {
        if ($p->who !== 'mother' || ! $p->wound || ! $contact_id || ! self::on($p->business_id)) {
            return;
        }
        $b = TheatreBooking::forBusiness($p->business_id)->where('contact_id', $contact_id)->where('status', 'completed')->where(self::daySql(), '>=', $p->observed_at->copy()->subDays(60))
            ->where(self::daySql(), '<=', $p->observed_at)->with(self::WITH)->orderByDesc('id')->get()->first(fn ($x) => CaesareanCare::is($x));
        if (! $b || ! self::follows($b) || optional($b->woundFollow)->closed_at) {
            return;
        }
        $bad = ['painful' => ['pain' => 'yes'], 'infected' => ['red' => 'yes', 'fluid' => 'pus'], 'open' => ['open' => 'yes']][$p->wound] ?? [];
        $s = [];
        foreach (self::QUESTIONS as $q => $a) {
            $s[$q] = $bad[$q] ?? $a[0];
        }
        if ((float) $p->temperature >= 38) {
            $s['fever'] = 'yes';
        }
        WoundCheck::create(['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'theatre_booking_id' => $b->id, 'checked_at' => $p->observed_at, 'checked_by' => $p->recorded_by, 'how' => 'seen', 'answered' => 1,
            'signs' => $s, 'level' => self::level($s), 'note' => __('wound.from_postnatal'), 'postnatal_check_id' => $p->id]);
    }

    /** That check was crossed out by the midwife. */
    public static function postnatalStruck(PostnatalCheck $p): void
    {
        if (self::ready()) {
            WoundCheck::where('postnatal_check_id', $p->id)->whereNull('judged_at')->get()->each(fn ($c) => $c->delete());
        }
    }

    // ------------------------------------------------------------------ the page, the calls

    private static function query($business_id)
    {
        return TheatreBooking::forBusiness($business_id)->where('theatre_bookings.status', 'completed')->where(fn ($q) => $q->whereNull('theatre_bookings.outcome')->orWhere('theatre_bookings.outcome', '!=', 'died'));
    }

    /** Every wound that asks something, or is being treated: [['b' => operation, 's' => state()], ...], the oldest operation first. $all: also those asked later. */
    public static function live($business_id, $contact_id = null, $all = false)
    {
        if (! self::on($business_id)) {
            return collect();
        }
        $day = self::daySql();
        $far = today()->subDays(121);
        $file = fn ($w) => $w->select(DB::raw(1))->from('wound_follows as f')->whereColumn('f.theatre_booking_id', 'theatre_bookings.id')->whereNull('f.closed_at');

        return self::query($business_id)->when($contact_id, fn ($q) => $q->where('theatre_bookings.contact_id', $contact_id))
            ->where(function ($q) use ($day, $far, $file) {
                $q->where($day, '>=', today()->subDays(46))
                    ->orWhereExists(fn ($w) => $file($w)->whereNotNull('f.infected_on')->whereNull('f.healed_on'))
                    ->orWhere(fn ($x) => $x->where($day, '>=', $far)->whereExists(fn ($w) => $file($w)->where(fn ($y) => $y->where('f.left_in', 1)->orWhere(fn ($z) => $z->whereNotNull('f.stitches_on')->whereNull('f.stitches_out_at')))))
                    ->orWhere(fn ($x) => $x->where($day, '>=', today()->subDays(400))->whereExists(fn ($w) => $w->select(DB::raw(1))->from('wound_checks as c')->whereColumn('c.theatre_booking_id', 'theatre_bookings.id')
                        ->where('c.level', '>', 0)->where(fn ($y) => $y->whereNull('c.judged_at')->orWhere('c.judged', 'watch'))));
            })
            ->with(self::WITH)->orderBy($day)->limit(1000)->get()
            ->map(fn ($b) => ['b' => $b, 's' => self::state($b)])->filter(fn ($x) => in_array($x['s']['st'], ['judge', 'treat', 'again', 'due'], true) || $x['s']['stitches'] || ($all && $x['s']['st'] === 'later'))->values();
    }

    /** Under which title of the page. */
    public static function section(array $s): string
    {
        return in_array($s['st'], ['judge', 'treat'], true) ? $s['st'] : (in_array($s['st'], ['due', 'again'], true) ? ($s['tried'] ? 'tried' : 'due') : 'stitches');
    }

    /** Those of them still in a bed: [contact_id => ['id', 'ward', 'say' => "Surgery, bed 3"]]. */
    public static function inBed($business_id, $contacts): array
    {
        $out = [];
        $ids = collect($contacts)->unique()->values()->all();
        foreach ($ids ? \App\Admission::where('business_id', $business_id)->where('status', 'active')->whereIn('contact_id', $ids)->with(['ward', 'bed'])->get() : [] as $a) {
            $out[$a->contact_id] = ['id' => $a->id, 'ward' => $a->ward_id, 'say' => implode(', ', array_filter([optional($a->ward)->name, $a->bed ? __('theatre.bed', ['bed' => $a->bed->bed_number]) : null]))];
        }

        return $out;
    }

    /** What waits for somebody today: on the tab. */
    public static function count($business_id): int
    {
        return self::live($business_id)->filter(fn ($x) => $x['s']['due'] || $x['s']['stitches'])->count();
    }

    /** The surgeon's list (shape of WardCare::forDoctor): bad signs to look at (they stay), infections to see again. */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! self::on($business_id)) {
            return [];
        }
        $me = \App\User::find($user_id);
        if (! $me || ! self::mayJudge($me)) {
            return [];
        }
        $out = [];
        foreach (self::live($business_id) as ['b' => $b, 's' => $s]) {
            $name = optional($b->patient)->name;
            if ($s['st'] === 'judge') {
                $c = self::toJudge($b);
                $own = $b->surgeon && $b->surgeon->status === 'active' && self::mayJudge($b->surgeon) ? (int) $b->surgeon_id : null;
                if ($own && $own !== (int) $user_id && ! ($c->level > 1 && $c->checked_at->lt(now()->subHours(12)))) {
                    continue; // a danger nobody looked at for half a day is for every doctor
                }
                $out[] = ['key' => 'wdj'.$c->id, 'kind' => 'result', 'urgent' => $c->level > 1, 'icon' => 'fa-band-aid', 'peek' => __('wound.al_judge'), 'title' => __('wound.al_judge_of', ['name' => $name]),
                    'sub' => __('wound.al_sub', ['op' => $b->done_name ?: $b->procedure_name, 'n' => self::days($b)]).' · '.self::signsLine($c)];
            } elseif ($s['st'] === 'treat' && $s['due']) {
                $said = self::said($b);
                $key = 'wdt'.$b->id.'x'.now()->format('ymd');
                if (isset($seen[$key]) || (int) ($said ? $said->judged_by : $b->surgeon_id) !== (int) $user_id) {
                    continue;
                }
                $out[] = ['key' => $key, 'kind' => 'result', 'urgent' => false, 'icon' => 'fa-band-aid', 'peek' => __('wound.al_treat'), 'title' => __('wound.al_treat_of', ['name' => $name]), 'sub' => self::line($b, $s)];
            }
        }
        usort($out, fn ($a, $b) => (int) $b['urgent'] <=> (int) $a['urgent']);

        return array_slice($out, 0, 8);
    }

    /**
     * For the nurses: wounds to ask about today. The theatre, and whoever does it this month: all of them; the nurse of a ward: the
     * patients in its beds.
     */
    public static function forNurse($business_id, $user): ?array
    {
        if (! self::on($business_id) || ! self::mayWrite($user)) {
            return null;
        }
        $all = self::live($business_id)->filter(fn ($x) => ($x['s']['due'] && in_array($x['s']['st'], ['due', 'again'], true)) || $x['s']['stitches']);
        if ($all->isNotEmpty() && ! TheatreSafety::mayRun($user) && ! WoundCheck::forBusiness($business_id)->where('checked_by', $user->id)->whereNull('postnatal_check_id')->where('checked_at', '>=', now()->subDays(30))->exists()) {
            $beds = array_filter(self::inBed($business_id, $all->map(fn ($x) => $x['b']->contact_id)), fn ($a) => ! $user->clinic_ward_id || (int) $a['ward'] === (int) $user->clinic_ward_id);
            $all = $all->filter(fn ($x) => isset($beds[$x['b']->contact_id]));
        }

        return $all->isEmpty() ? null : ['count' => $all->count(), 'names' => $all->map(fn ($x) => optional($x['b']->patient)->name)->filter()->unique()->take(3)->implode(', ')];
    }

    /** Where a call leads (App\Utils\WardCare::open). */
    public static function openUrl($business_id, $key): ?string
    {
        if (! self::ready() || ! preg_match('/^wd([jt])(\d+)(x\d+)?$/', (string) $key, $m)) {
            return null;
        }
        $id = $m[1] === 'j' ? WoundCheck::forBusiness($business_id)->where('id', (int) $m[2])->value('theatre_booking_id') : TheatreBooking::forBusiness($business_id)->where('id', (int) $m[2])->value('id');

        return $id ? url('theatre/wounds').'#wd'.$id : null;
    }

    // ------------------------------------------------------------------ counted

    /** How the wound of an operation ended: infected | fine | waiting | unknown. */
    public static function outcome(TheatreBooking $b): string
    {
        if (self::counts($b)) {
            return 'infected';
        }
        $last = self::last($b);
        if ($last && self::days($b, $last->checked_at) >= self::LAST && ! self::toJudge($b)) {
            return 'fine';
        }

        return self::days($b) <= 45 && ! optional($b->woundFollow)->closed_at ? 'waiting' : 'unknown';
    }

    private static function tally($ops): array
    {
        $o = $ops->countBy(fn ($b) => self::outcome($b));

        return ['n' => $ops->count(), 'inf' => $o['infected'] ?? 0, 'fine' => $o['fine'] ?? 0, 'waiting' => $o['waiting'] ?? 0, 'unknown' => $o['unknown'] ?? 0];
    }

    /** "Were the antibiotics given before the cut?", as said at the pause before it (App\Utils\TheatreSafety). */
    private static function antibiotic(TheatreBooking $b): ?string
    {
        $c = $b->checks->firstWhere('step', 'time_out');
        $a = $c ? ((array) $c->answers)['antibiotic'] ?? null : null;

        return in_array($a, ['yes', 'no'], true) ? $a : null;
    }

    /** Infections of the operations of a period, and how much is known of them. */
    public static function figures($business_id, Carbon $from, Carbon $to, bool $surgeons = false): array
    {
        $ops = self::query($business_id)->whereBetween(self::daySql(), [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->with(array_merge(self::WITH, ['checks']))->get()->filter(fn ($b) => self::follows($b))->values();
        $by = fn ($f) => $ops->groupBy($f)->map(fn ($g) => self::tally($g))->sortByDesc('n');
        $had = $ops->filter(fn ($b) => optional($b->woundFollow)->infected_on);
        $months = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($to) && count($months) < 24; $m->addMonth()) {
            $months[$m->format('Y-m')] = self::tally($ops->filter(fn ($b) => self::opDay($b)->format('Y-m') === $m->format('Y-m')));
        }

        return self::tally($ops) + ['from' => $from, 'to' => $to, 'months' => $months,
            'depth' => $had->filter(fn ($b) => self::counts($b))->countBy(fn ($b) => $b->woundFollow->depth), 'after' => $had->filter(fn ($b) => ! self::counts($b))->count(),
            'by_op' => $by(fn ($b) => $b->procedure ? $b->procedure->name : $b->procedure_name)->take(20),
            'by_class' => $by(fn ($b) => optional($b->woundFollow)->wound_class ?: 'none'),
            'by_urgency' => $by(fn ($b) => in_array($b->urgency, ['urgent', 'emergency'], true) ? 'urgent' : 'planned'),
            'by_antibiotic' => $ops->filter(fn ($b) => self::antibiotic($b))->groupBy(fn ($b) => self::antibiotic($b))->map(fn ($g) => self::tally($g)),
            'by_surgeon' => $surgeons ? $by(fn ($b) => trim((string) optional($b->surgeon)->user_full_name) ?: __('theatre.not_said')) : collect(),
            'list' => $had->sortByDesc(fn ($b) => $b->woundFollow->infected_on)->values(), 'links' => self::links($business_id, $ops, $surgeons)];
    }

    /**
     * What the infected operations had in common: a room, a set of instruments, a machine, (for the person in charge) a surgeon.
     * Said when at least two infections share it and they are at least twice as frequent with it as without it.
     *
     * @return array of [kind, name, infections with, operations with, infections without, operations without]
     */
    private static function links($business_id, $ops, bool $surgeons): array
    {
        $bad = $ops->filter(fn ($b) => self::counts($b))->pluck('id')->flip();
        if ($bad->count() < 2) {
            return [];
        }
        $has = [];
        $put = function ($kind, $key, $name, $id) use (&$has) {
            $has[$kind.'|'.$key] ??= [$kind, $name, []];
            $has[$kind.'|'.$key][2][$id] = 1;
        };
        foreach ($ops as $b) {
            if (trim((string) $b->room) !== '') {
                $put('room', mb_strtolower(trim($b->room)), trim($b->room), $b->id);
            }
            if ($surgeons && $b->surgeon) {
                $put('surgeon', $b->surgeon_id, trim($b->surgeon->user_full_name), $b->id);
            }
        }
        if (SterileCare::ready()) {
            foreach (\App\SterilePack::forBusiness($business_id)->whereIn('theatre_booking_id', $ops->pluck('id'))->with(['set', 'batch.machine'])->get() as $p) {
                foreach (['set' => $p->set, 'machine' => optional($p->batch)->machine] as $kind => $x) {
                    if ($x) {
                        $put($kind, $x->id, $x->name, $p->theatre_booking_id);
                    }
                }
            }
        }
        $out = [];
        foreach ($has as [$kind, $name, $ids]) {
            $n = count($ids);
            $in = count(array_filter(array_keys($ids), fn ($id) => isset($bad[$id])));
            $rest = $ops->count() - $n;
            if ($in >= 2 && $rest >= 3 && $in / $n >= 2 * (($bad->count() - $in) / $rest)) {
                $out[] = [$kind, $name, $in, $n, $bad->count() - $in, $rest];
            }
        }
        usort($out, fn ($a, $b) => $b[2] / $b[3] <=> $a[2] / $a[3]);

        return array_slice($out, 0, 6);
    }

    // ------------------------------------------------------------------ for the patient

    /** The days the hospital will call, for the sheet. */
    public static function callDays(TheatreBooking $b): array
    {
        return collect(self::stages($b->business_id, (bool) optional($b->woundFollow)->left_in))->keys()->map(fn ($n) => self::opDay($b)->addDays($n))->filter(fn ($d) => $d->gte(today()))->values()->all();
    }

    /** A message ready to send on WhatsApp, in the patient's language: ask | come | stitches. The operation is never named. */
    public static function whatsapp(TheatreBooking $b, string $what): ?string
    {
        $pd = optional($b->patient)->patientDetails;
        if (! $b->patient || optional($pd)->deceased_at) {
            return null;
        }
        $lang = in_array(optional($pd)->whatsapp_language, ['en', 'fr'], true) ? $pd->whatsapp_language : app()->getLocale();

        return ClinicAppointments::whatsappLink($b->business_id, $b->patient->mobile, __('wound.wa_'.$what, ['patient' => ClinicFamily::greetingName($b->patient, $lang), 'hospital' => session('business.name') ?: optional($b->business)->name], $lang));
    }
}
