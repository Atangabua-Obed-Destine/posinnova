<?php

namespace App\Utils;

use App\Contact;
use App\MindFile;
use App\MindTalk;
use App\User;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: mental health, epilepsy, alcohol and drugs: people followed by a few named carers.
 *
 * Secrecy: only the people named in Clinic settings (mind_people) open a file, an administrator no more than another. Any
 * doctor may ask for help for a patient, and reads nothing afterwards. The other carers see one line, if the person
 * agreed to it (word): what must be known before giving a medicine. No message, paper outside, log or bubble says more
 * than "a file in your register".
 *
 * The danger is asked at every talk and the level is found from the answers (WHO mhGAP guide 2.0, SUI 1): thoughts or a
 * plan now, or an act or thoughts lately (or hurting others) in somebody very upset: now; an act in the year or thoughts in the month: some. Then: not
 * left alone, the means taken away, somebody named to stay, seen again within days (SUI 2 and 3). First contacts close
 * together, then further apart. Epilepsy: every 3 to 6 months, medicine reconsidered after two years without a fit,
 * valproate avoided in a woman who can be pregnant (EPI 2 and 3). PHQ-9: nine questions, 0 to 27.
 */
class MindCare
{
    const ABOUT = ['low', 'fear', 'psy', 'bipolar', 'epilepsy', 'alcohol', 'drugs', 'harm', 'child', 'memory', 'trauma', 'birth', 'other'];

    const CAME = ['self', 'family', 'doctor', 'police', 'school', 'other'];

    const REACH = ['call', 'write', 'trusted', 'none'];

    const PLAN = ['signs', 'alone', 'people', 'call', 'safe', 'reasons'];

    /** now: thoughts or a plan today; month: in the last month; act: hurt oneself in the last year; upset: very agitated or does not speak; others: could hurt somebody; hurt: is being hurt by somebody. */
    const ASKS = ['now', 'month', 'act', 'upset', 'others', 'hurt'];

    const DID = ['alone', 'means', 'family', 'kept', 'sent', 'call'];

    const PLACES = ['here', 'phone', 'home', 'ward'];

    const ENDS = ['better', 'transferred', 'stopped', 'lost', 'wrong'];

    const LATE_DAYS = 365;

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('mind_talks');
    }

    public static function people($business_id): array
    {
        return array_map('intval', (array) ClinicSettings::get($business_id, 'mind_people'));
    }

    public static function may($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && self::ready() && in_array((int) $u->id, self::people($u->business_id), true);
    }

    /** A doctor may ask for somebody, as soon as there is somebody to ask. */
    public static function mayAsk($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && self::ready() && $u->can('consultation.create') && R::on($u->business_id) && (bool) self::people($u->business_id);
    }

    public static function find($business_id, $id): MindFile
    {
        return MindFile::forBusiness($business_id)->whereHas('patient')->with('patient.patientDetails')->findOrFail((int) $id);
    }

    public static function aboutWords(MindFile $f): string
    {
        return collect(array_filter(explode(',', (string) $f->about)))->map(fn ($k) => __('mind.ab_'.$k))->implode(', ');
    }

    private static function list($in, $k, array $of): ?string
    {
        return implode(',', array_values(array_intersect($of, array_map(fn ($x) => is_scalar($x) ? (string) $x : '', (array) ($in[$k] ?? []))))) ?: null;
    }

    public static function has(?string $csv, string $k): bool
    {
        return in_array($k, explode(',', (string) $csv), true);
    }

    // ------------------------------------------------------------------ asked by a doctor

    public static function ask($business_id, array $in, User $by): void
    {
        $p = R::patient($business_id, $in['contact_id'] ?? null);
        if (! $p) {
            throw Stop::items(['contact_id' => __('reg.e_patient')]);
        }
        if (R::dead($p)) {
            throw new Stop(__('reg.e_dead'));
        }
        $why = R::text($in, 'asked_why', 500);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['asked_why' => __('mind.e_why')]);
        }
        $hot = ! empty($in['asked_hot']);
        ActBill::alone($p->id, function () use ($business_id, $p, $why, $hot, $by) {
            $f = MindFile::forBusiness($business_id)->where('contact_id', $p->id)->where(fn ($q) => $q->whereIn('status', ['open', 'asked']))->first();
            // already known there: the doctor is not told, the team reads it
            if ($f) {
                $f->update(['asked_by' => $by->id, 'asked_at' => now(), 'asked_hot' => $f->asked_hot || $hot, 'asked_why' => mb_substr(trim($why.($f->status === 'asked' && $f->asked_why ? "\n".$f->asked_why : '')), 0, 500)]);

                return;
            }
            MindFile::create(['business_id' => $business_id, 'contact_id' => $p->id, 'status' => 'asked', 'asked_by' => $by->id, 'asked_at' => now(), 'asked_why' => $why, 'asked_hot' => $hot, 'created_by' => $by->id]);
        });
    }

    // ------------------------------------------------------------------ the file

    public static function save($business_id, array $in, User $by, ?MindFile $f = null): MindFile
    {
        $err = [];
        $p = $f ? $f->patient : R::patient($business_id, $in['contact_id'] ?? null);
        if (! $p) {
            throw Stop::items(['contact_id' => __('reg.e_patient')]);
        }
        if (R::dead($p)) {
            throw new Stop(__('reg.e_dead'));
        }
        if ($f && $f->status === 'ended') {
            throw new Stop(__('mind.e_ended'));
        }
        $d = ['about' => self::list($in, 'about', self::ABOUT), 'came' => R::one($in, 'came', self::CAME), 'story' => R::text($in, 'story', 5000), 'medicines' => R::text($in, 'medicines', 500), 'reach' => R::one($in, 'reach', self::REACH),
            'trusted_name' => R::text($in, 'trusted_name', 120), 'trusted_phone' => R::text($in, 'trusted_phone', 30), 'word' => R::text($in, 'word', 200)];
        if (! $d['about']) {
            $err['about'] = __('mind.e_about');
        }
        if (! $d['reach']) {
            $err['reach'] = __('mind.e_reach');
        }
        if ($d['reach'] === 'trusted' && (! $d['trusted_name'] || strlen(preg_replace('/\D/', '', (string) $d['trusted_phone'])) < 8)) {
            $err['trusted_phone'] = __('mind.e_trusted');
        }
        if ($d['word'] && empty($in['word_ok'])) {
            $err['word'] = __('mind.e_word');
        }
        $next = false;
        if (array_key_exists('next_on', $in)) {
            $next = optional(R::coming($in, 'next_on', $err))->toDateString();
        }
        if ($err) {
            throw Stop::items($err);
        }
        if (empty($in['sure']) && ($w = self::medicineAsk($p, $d['medicines'], $d['about'])) && (! $f || $f->medicines !== $d['medicines'])) {
            throw Stop::ask($w);
        }

        return ActBill::alone($p->id, function () use ($business_id, $p, $d, $f, $by, $next) {
            if (! $f) {
                $f = MindFile::forBusiness($business_id)->where('contact_id', $p->id)->where('status', 'asked')->first();   // a doctor asked in the meantime
                if (! $f && MindFile::forBusiness($business_id)->where('contact_id', $p->id)->where('status', 'open')->exists()) {
                    throw new Stop(__('mind.e_twice'));
                }
            }
            if ($next !== false) {
                $d['next_on'] = $next;
            }
            if (! $f || $f->status === 'asked') {
                $d += ['number' => R::number($business_id, 'mind_files', 'SU'), 'entered_on' => today()->toDateString(), 'status' => 'open', 'keeper_id' => $by->id];
            }
            if ($f) {
                $f->update($d);

                return $f;
            }

            return MindFile::create($d + ['business_id' => $business_id, 'contact_id' => $p->id, 'created_by' => $by->id]);
        });
    }

    /** What the guide asks to think of before a medicine. */
    public static function medicineAsk(Contact $p, ?string $medicines, ?string $about): array
    {
        $ask = [];
        $age = R::age($p);
        if (R::sex($p) === 'F' && ($age === null || ($age >= 11 && $age <= 52)) && preg_match('/valpro|d[ée]pak|epilim/iu', (string) $medicines)) {
            $ask[] = __('mind.a_valproate');
        }
        if (preg_match('/lithium|teralith|t[ée]ralithe/iu', (string) $medicines)) {
            $ask[] = __('mind.a_lithium');
        }

        return $ask;
    }

    // ------------------------------------------------------------------ a talk

    /** The level of danger, from the answers. */
    public static function level(array $a): string
    {
        $y = fn ($k) => ($a[$k] ?? null) === 'yes';
        if ($y('now') || (($y('month') || $y('act') || $y('others')) && $y('upset'))) {
            return 'now';
        }

        return $y('month') || $y('act') || $y('others') || $y('hurt') ? 'some' : 'none';
    }

    public static function phqWords(?int $n): string
    {
        return $n === null ? '' : __('mind.phq_'.($n >= 20 ? 4 : ($n >= 15 ? 3 : ($n >= 10 ? 2 : ($n >= 5 ? 1 : 0)))));
    }

    /** The latest day for the next talk, in days: danger now 3, some 7; a first month every two weeks, then the months of the guide. */
    public static function within(string $risk, MindFile $f): int
    {
        if ($risk !== 'none') {
            return $risk === 'now' ? 3 : 7;
        }
        if ($f->about === 'epilepsy') {
            return 90;
        }

        return $f->entered_on && $f->entered_on->gt(today()->subDays(30)) ? 14 : 30;
    }

    public static function talk(MindFile $f, array $in, User $by): MindTalk
    {
        self::alive($f);
        $err = $ask = [];
        $p = $f->patient;
        $on = R::past($in, 'held_on', $err, true, R::born($p));
        $asked = [];
        foreach (self::ASKS as $k) {
            $asked[$k] = R::one($in, 'q_'.$k, ['yes', 'no', 'unk']);
            if (! $asked[$k]) {
                $err['q_'.$k] = __('theatre.e_answer');
            }
        }
        $phq = [];
        for ($i = 1; $i <= 9; $i++) {
            $v = R::one($in, 'phq_'.$i, [0, 1, 2, 3]);
            if ($v !== null) {
                $phq[$i] = (int) $v;
            }
        }
        if ($phq && count($phq) < 9) {
            $err['phq'] = __('mind.e_phq', ['n' => 9 - count($phq)]);
        }
        $d = ['place' => R::one($in, 'place', self::PLACES) ?: 'here', 'feels' => R::one($in, 'feels', ['better', 'same', 'worse']), 'takes_it' => R::one($in, 'takes_it', ['yes', 'some', 'no']), 'fits' => ActBill::num($in, 'fits', 0, 999, $err, __('mind.f_fits')),
            'did' => self::list($in, 'did', self::DID), 'watch_name' => R::text($in, 'watch_name', 120), 'note' => R::text($in, 'note', 8000), 'medicines' => R::text($in, 'medicines', 500)];
        $risk = self::level($asked);
        $next = R::coming($in, 'next_on', $err);
        if (! $err && $risk === 'now') {
            if (! $d['did']) {
                $err['did'] = __('mind.e_did');
            }
            if (! self::has($d['did'], 'kept') && ! self::has($d['did'], 'sent') && ! $d['watch_name']) {
                $err['watch_name'] = __('mind.e_watch');
            }
        }
        if ($risk !== 'none' && ! $next && empty($err['next_on']) && ! self::has($d['did'], 'sent')) {
            $err['next_on'] = __('mind.e_next');
        }
        if (! $d['note'] && ! $phq && ! $d['feels']) {
            $err['note'] = __('mind.e_note');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if (($phq[9] ?? 0) > 0 && $asked['now'] !== 'yes' && $asked['month'] !== 'yes') {
            $ask[] = __('mind.a_phq9');
        }
        $max = self::within($risk, $f);
        if ($risk !== 'none' && $next && $next->gt(today()->addDays($max))) {
            $ask[] = __('mind.a_far', ['n' => $max]);
        }
        if ($asked['now'] === 'unk') {
            $ask[] = __('mind.a_unk');
        }
        if ($d['medicines'] !== $f->medicines) {
            $ask = array_merge($ask, self::medicineAsk($p, $d['medicines'], $f->about));
        }
        $why = (bool) $ask;
        if ($f->talks()->whereNull('struck_at')->where('held_on', $on->toDateString())->where('held_by', $by->id)->exists()) {
            $ask[] = __('mind.a_same_day', ['date' => $on->format('d/m/Y')]);
        }
        $anyway = R::text($in, 'why', 180);
        if ($ask && (empty($in['sure']) || ($why && mb_strlen((string) $anyway) < 4))) {
            throw Stop::ask($ask, $why);
        }

        return ActBill::alone($f->contact_id, function () use ($f, $d, $on, $by, $asked, $phq, $risk, $next, $why, $anyway) {
            $t = MindTalk::create($d + ['business_id' => $f->business_id, 'file_id' => $f->id, 'held_on' => $on->toDateString(), 'held_by' => $by->id, 'asked' => $asked, 'phq' => $phq ?: null, 'phq_sum' => $phq ? array_sum($phq) : null, 'risk' => $risk, 'why_anyway' => $why ? $anyway : null]);
            self::settle($f);
            $up = ['asked_hot' => false];
            if (! $f->talks()->whereNull('struck_at')->where('held_on', '>', $on->toDateString())->exists()) {
                $up += ['medicines' => $d['medicines']] + ($next || ($f->next_on && $f->next_on->lte(today())) ? ['next_on' => optional($next)->toDateString()] : []);
            }
            $f->update($up);

            return $t;
        });
    }

    /** The danger of the file is that of its last talk. */
    private static function settle(MindFile $f): void
    {
        $t = $f->talks()->whereNull('struck_at')->first();
        $f->update(['risk' => optional($t)->risk, 'risk_on' => optional(optional($t)->held_on)->toDateString()]);
    }

    private static function alive(MindFile $f): void
    {
        if (R::dead($f->patient)) {
            throw new Stop(__('reg.e_dead'));
        }
        if ($f->status !== 'open') {
            throw new Stop(__($f->status === 'asked' ? 'mind.e_begin' : 'mind.e_ended'));
        }
    }

    public static function plan(MindFile $f, array $in): void
    {
        self::alive($f);
        $plan = [];
        foreach (self::PLAN as $k) {
            if ($v = R::text($in, 'pl_'.$k, 600)) {
                $plan[$k] = $v;
            }
        }
        if (! $plan) {
            throw Stop::items(['pl_signs' => __('mind.e_plan')]);
        }
        $f->update(['plan' => $plan]);
    }

    public static function mayStrike(MindTalk $t, $u = null): bool
    {
        $u = $u ?: auth()->user();

        return ! $t->struck_at && (int) $t->held_by === (int) $u->id && $t->created_at && $t->created_at->gt(now()->subDays(2));
    }

    public static function strike(MindFile $f, $id, array $in, User $by): void
    {
        $t = $f->talks()->findOrFail((int) $id);
        $why = R::text($in, 'why_strike', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['why_strike' => __('theatre.e_why_words')]);
        }
        if (! self::mayStrike($t, $by)) {
            throw new Stop(__('mind.e_strike'));
        }
        $t->update(['struck_at' => now(), 'struck_by' => $by->id, 'struck_why' => $why]);
        self::settle($f);
    }

    public static function next(MindFile $f, array $in): void
    {
        self::alive($f);
        $err = [];
        $d = R::coming($in, 'next_on', $err);
        if (! $d && ! $err && in_array($f->risk, ['some', 'now'], true)) {
            $err['next_on'] = __('mind.e_next');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $f->update(['next_on' => optional($d)->toDateString()]);
    }

    public static function end(MindFile $f, array $in, User $by): void
    {
        $why = R::one($in, 'end_why', self::ENDS);
        $words = R::text($in, 'end_words', 300);
        if (! $why) {
            throw Stop::items(['end_why' => __('theatre.e_answer')]);
        }
        if (mb_strlen((string) $words) < 3) {
            throw Stop::items(['end_words' => __('mind.e_end_words')]);
        }
        if (in_array($f->risk, ['some', 'now'], true) && ! in_array($why, ['wrong', 'transferred'], true) && empty($in['sure'])) {
            throw Stop::ask([__('mind.a_end_risk')]);
        }
        $f->update(['status' => 'ended', 'end_why' => $why, 'end_words' => $words, 'ended_on' => today()->toDateString(), 'ended_by' => $by->id, 'next_on' => null, 'asked_hot' => false] + ($why === 'wrong' ? ['word' => null] : []));
    }

    public static function again(MindFile $f): void
    {
        ActBill::alone($f->contact_id, function () use ($f) {
            if (R::dead($f->patient)) {
                throw new Stop(__('reg.e_dead'));
            }
            if (MindFile::forBusiness($f->business_id)->where('contact_id', $f->contact_id)->whereIn('status', ['open', 'asked'])->exists()) {
                throw new Stop(__('mind.e_twice'));
            }
            $f->update(['status' => $f->number ? 'open' : 'asked', 'end_why' => null, 'end_words' => null, 'ended_on' => null, 'ended_by' => null]);
        });
    }

    // ------------------------------------------------------------------ lists

    private static function base($business_id)
    {
        return MindFile::forBusiness($business_id)->whereHas('patient', fn ($w) => $w->whereDoesntHave('patientDetails', fn ($d) => $d->whereNotNull('deceased_at')))->with('patient.patientDetails');
    }

    /** Asked by a doctor, and nobody has talked with the person since. */
    public static function asked($business_id): Collection
    {
        return self::base($business_id)->where(fn ($q) => $q->where('status', 'asked')->orWhere(fn ($w) => $w->where('status', 'open')->whereNotNull('asked_at')->whereDoesntHave('talks', fn ($t) => $t->whereNull('struck_at')->whereColumn('mind_talks.created_at', '>=', 'mind_files.asked_at'))))->with('asker')->orderByDesc('asked_hot')->orderBy('asked_at')->get();
    }

    public static function today($business_id): Collection
    {
        return self::base($business_id)->where('status', 'open')->whereDate('next_on', today())->orderByRaw("FIELD(risk, 'now', 'some') DESC")->get();
    }

    /** Those in danger first. */
    public static function late($business_id): Collection
    {
        return self::base($business_id)->where('status', 'open')->whereBetween('next_on', [today()->subDays(self::LATE_DAYS)->toDateString(), today()->subDay()->toDateString()])->orderByDesc('next_on')->get()->sortByDesc(fn ($f) => ['now' => 2, 'some' => 1][$f->risk] ?? 0)->values();
    }

    public static function page($business_id, array $f)
    {
        $q = trim((string) ($f['q'] ?? ''));

        return MindFile::forBusiness($business_id)->where('status', '!=', 'asked')->whereHas('patient')->with('patient.patientDetails')->when(($f['status'] ?? 'open') !== 'all', fn ($w) => $w->where('status', $f['status'] ?? 'open'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', 'like', "%$q%")->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%$q%"))))->orderByDesc('id');
    }

    /** What to think of, for this person. [hot, words] */
    public static function due(MindFile $f): array
    {
        if ($f->status !== 'open' || R::dead($f->patient)) {
            return [];
        }
        $out = [];
        $talks = $f->talks->whereNull('struck_at');
        if (in_array($f->risk, ['some', 'now'], true)) {
            if (! $f->plan) {
                $out[] = [true, __('mind.du_plan')];
            }
            if (! $f->next_on) {
                $out[] = [true, __('mind.du_next')];
            }
        } elseif (! $f->next_on) {
            $out[] = [false, __('mind.du_next')];
        }
        if (self::has($f->about, 'epilepsy')) {
            $with = $talks->whereNotNull('fits');
            $first = $with->last();
            if ($with->count() > 1 && $with->sum('fits') === 0 && $first->held_on->lte(today()->subYears(2))) {
                $out[] = [false, __('mind.du_two_years', ['date' => $first->held_on->format('d/m/Y')])];
            }
        }
        foreach (self::medicineAsk($f->patient, $f->medicines, $f->about) as $w) {
            $out[] = [false, $w];
        }

        return $out;
    }

    // ------------------------------------------------------------------ outside the team

    /** Who gives or orders medicines: doctors and nurses; not the desk, not the cash. */
    public static function mayRead($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ($u->can('consultation.create') || $u->can('nursing.view'));
    }

    /** One line for whoever gives a medicine, if the person agreed; it does not say who wrote it. */
    public static function word($business_id, $contact_id): ?string
    {
        return self::ready() && $contact_id ? MindFile::forBusiness($business_id)->where('contact_id', $contact_id)->where('status', 'open')->value('word') : null;
    }

    /** Only the way the person agreed to, and words that say nothing. */
    public static function reminder(MindFile $f, string $clinic): ?string
    {
        if (! $f->next_on || $f->reach !== 'write' || ! $f->patient) {
            return null;
        }

        return R::whatsapp($f->business_id, R::phone($f->patient), __($f->next_on->lt(today()) ? 'mind.wa_missed' : 'mind.wa_next', ['name' => ClinicFamily::firstName($f->patient->name), 'clinic' => $clinic, 'date' => $f->next_on->format('d/m/Y')]));
    }

    /** [number, who] to telephone: the person, or the trusted one. */
    public static function dial(MindFile $f): ?array
    {
        if ($f->reach === 'trusted') {
            return $f->trusted_phone ? [SpecialistGuides::dial($f->trusted_phone) ?: $f->trusted_phone, $f->trusted_name] : null;
        }
        $t = in_array($f->reach, ['call', 'write'], true) ? R::phone($f->patient) : null;

        return $t ? [SpecialistGuides::dial($t) ?: $t, null] : null;
    }

    public static function alerts($business_id, $u): array
    {
        $asked = self::asked($business_id);
        $late = self::late($business_id);
        $hot = $asked->where('asked_hot', true)->count() + $late->whereIn('risk', ['some', 'now'])->count();
        $n = $asked->count() + $late->count() + self::today($business_id)->count();
        $out = [];
        if ($hot) {
            $out[] = ['key' => 'mi_h'.today()->format('md').$hot, 'urgent' => true, 'url' => url('registers/mind'), 'title' => trans_choice('mind.al_hot', $hot, ['n' => $hot])];
        }
        if ($n - $hot > 0) {
            $out[] = ['key' => 'mi_n'.today()->format('md').$n, 'urgent' => false, 'url' => url('registers/mind'), 'title' => trans_choice('reg.al_quiet', $n - $hot, ['n' => $n - $hot])];
        }

        return $out;
    }

    /** Numbers below five are not given to who does not keep the register: a small number names somebody. */
    public static function figures($business_id, Carbon $from, Carbon $to, bool $all): array
    {
        $files = MindFile::forBusiness($business_id)->where('status', '!=', 'asked')->whereNotNull('entered_on')->where('entered_on', '<=', $to->toDateString())->where(fn ($q) => $q->whereNull('end_why')->orWhere('end_why', '!=', 'wrong'))->with('patient.patientDetails')->get();
        $there = $files->filter(fn ($f) => ! $f->ended_on || $f->ended_on->gt($to));
        $t = MindTalk::forBusiness($business_id)->whereNull('struck_at')->whereIn('file_id', $files->pluck('id'))->whereBetween('held_on', [$from->toDateString(), $to->toDateString()])->get();
        $n = fn ($v) => ! $all && $v > 0 && $v < 5 ? '< 5' : $v;
        $age = fn ($f) => ($a = R::age($f->patient, $to)) === null ? 'no_age' : ($a < 18 ? 'a0' : ($a < 60 ? 'a18' : 'a60'));

        return ['there' => $n($there->count()), 'new' => $n($files->filter(fn ($f) => $f->entered_on->gte($from))->count()), 'talks' => $n($t->count()), 'seen' => $n($t->pluck('file_id')->unique()->count()), 'danger' => $n($t->where('risk', 'now')->pluck('file_id')->unique()->count()),
            'late' => $n(self::late($business_id)->count()), 'about' => collect(self::ABOUT)->mapWithKeys(fn ($k) => [$k => $there->filter(fn ($f) => self::has($f->about, $k))->count()])->filter()->sortDesc()->map($n)->all(),
            'ages' => collect(['a0', 'a18', 'a60', 'no_age'])->mapWithKeys(fn ($b) => [$b => ['M' => $n($there->filter(fn ($f) => $age($f) === $b && R::sex($f->patient) === 'M')->count()), 'F' => $n($there->filter(fn ($f) => $age($f) === $b && R::sex($f->patient) === 'F')->count())]])->all(),
            'ends' => $files->filter(fn ($f) => $f->ended_on && $f->ended_on->between($from, $to))->countBy('end_why')->map($n)->all(), ];
    }
}
