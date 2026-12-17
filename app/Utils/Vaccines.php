<?php

namespace App\Utils;

use App\Contact;
use App\Transaction;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use App\Vaccination;
use App\VaccineBatch;
use App\VaccineFile;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: vaccination. A card per person: what was given, what is due today, the next appointment; the batches
 * in the fridge; the numbers of the month.
 *
 * The calendar is the one of the national programme (PEV/EPI) for children, and the tetanus injections of women. What the
 * district does differently is switched off in Clinic settings (vaccine_off). Other vaccines (rabies after a bite,
 * hepatitis B of an adult, yellow fever of a traveller...) are a course begun for one person, and may have a price.
 */
class Vaccines
{
    /**
     * vaccine => doses: [dose, due at, not after, days since the dose before]. "6w" six weeks, "9m" nine months, "9y" nine years.
     * The first doses of life (polio 0, hepatitis B at birth) have no sense later than two weeks.
     */
    const CALENDAR = [
        'bcg' => [[1, '0d', '12m', null]],
        'hepb0' => [[1, '0d', '2w', null]],
        'opv' => [[0, '0d', '2w', null], [1, '6w', '5y', 28], [2, '10w', '5y', 28], [3, '14w', '5y', 28]],
        'penta' => [[1, '6w', '5y', null], [2, '10w', '5y', 28], [3, '14w', '5y', 28]],
        'pcv' => [[1, '6w', '2y', null], [2, '10w', '2y', 28], [3, '14w', '2y', 28]],
        'rota' => [[1, '6w', '2y', null], [2, '10w', '2y', 28], [3, '14w', '2y', 28]],
        'ipv' => [[1, '14w', '5y', null], [2, '9m', '5y', 120]],
        'vita' => [[1, '6m', '12m', null]],
        'malaria' => [[1, '6m', '3y', null], [2, '7m', '4y', 28], [3, '9m', '4y', 28], [4, '24m', '5y', 180]],
        'mr' => [[1, '9m', '5y', null], [2, '15m', '5y', 28]],
        'yf' => [[1, '9m', '5y', null]],
        'mena' => [[1, '15m', '5y', null]],
        'hpv' => [[1, '9y', '15y', null]],
    ];

    /** Women from 12 years: five injections protect for life. Days since the one before. */
    const TD = [1 => null, 2 => 28, 3 => 180, 4 => 365, 5 => 365];

    /** Begun for one person: days since the dose before; after "again" days a new course can begin. */
    const COURSES = ['rabies' => ['gaps' => [1 => null, 2 => 3, 3 => 4, 4 => 7, 5 => 14], 'again' => 180], 'hepb' => ['gaps' => [1 => null, 2 => 28, 3 => 150], 'again' => 3650], 'yfa' => ['gaps' => [1 => null], 'again' => 3650],
        'typhoid' => ['gaps' => [1 => null], 'again' => 1000], 'menin' => ['gaps' => [1 => null], 'again' => 1000], 'flu' => ['gaps' => [1 => null], 'again' => 300], 'covid' => ['gaps' => [1 => null], 'again' => 300], ];

    /** Switched off until the clinic asks for them: not in every district. */
    const CAN_BE_OFF = ['hepb0.1', 'rota.3', 'ipv.2', 'vita.1', 'malaria.1', 'malaria.2', 'malaria.3', 'malaria.4', 'mena.1', 'hpv.1'];

    const OFF = ['rota.3', 'ipv.2'];

    /** What makes a child of one year fully vaccinated. */
    const FULL = ['bcg.1', 'opv.3', 'penta.3', 'pcv.3', 'rota.2', 'mr.1', 'yf.1'];

    /** Live vaccines by injection: the same day, or four weeks between two of them; not for a pregnant woman. */
    const LIVE = ['mr', 'yf', 'yfa'];

    const CLOSED = ['moved', 'died', 'other'];

    /** Days after the day due before somebody is said to be late. */
    const LATE = 14;

    public static function all(): array
    {
        return array_merge(array_keys(self::CALENDAR), ['td'], array_keys(self::COURSES));
    }

    public static function name(string $vaccine, $dose = null): string
    {
        $one = $dose === null || in_array($vaccine, ['bcg', 'hepb0', 'yf', 'mena', 'hpv', 'vita', 'yfa', 'typhoid', 'menin', 'flu', 'covid'], true);

        return __('reg.v_'.$vaccine).($one ? '' : ' '.$dose);
    }

    public static function off($business_id): array
    {
        return (array) ClinicSettings::get($business_id, 'vaccine_off');
    }

    public static function fee($business_id, string $vaccine): float
    {
        return isset(self::COURSES[$vaccine]) ? (float) (((array) ClinicSettings::get($business_id, 'vaccine_fees'))[$vaccine] ?? 0) : 0;
    }

    /** "10w" after the birth. */
    public static function at(Carbon $born, string $x): Carbon
    {
        $n = (int) $x;
        $d = $born->copy();

        return ['d' => fn () => $d->addDays($n), 'w' => fn () => $d->addWeeks($n), 'm' => fn () => $d->addMonthsNoOverflow($n), 'y' => fn () => $d->addYearsNoOverflow($n)][substr($x, -1)]();
    }

    // ------------------------------------------------------------------ the card of one person

    public static function file($business_id, $contact_id, $user_id = null): VaccineFile
    {
        return VaccineFile::firstOrCreate(['business_id' => $business_id, 'contact_id' => $contact_id], ['created_by' => $user_id]);
    }

    public static function given($business_id, $contact_id)
    {
        return Vaccination::forBusiness($business_id)->valid()->where('contact_id', $contact_id)->with(['batch', 'by'])->orderBy('given_on')->orderBy('id')->get();
    }

    public static function pregnant($business_id, $contact_id): bool
    {
        return DB::table('antenatal_records')->where('business_id', $business_id)->where('contact_id', $contact_id)->whereNull('deleted_at')->where('status', 'active')->exists();
    }

    /**
     * Every dose of somebody, in order: [['key', 'v', 'n', 'on' => day due|null, 'until', 'state', 'row' => given, 'part' => child|td|course]]
     * state: done | due | late | soon | later | past (too old for it now) | wait (the dose before is missing)
     */
    public static function plan(Contact $c, ?VaccineFile $file = null, $given = null): array
    {
        $bid = $c->business_id;
        $given = $given ?? self::given($bid, $c->id);
        $born = R::born($c);
        $age = R::age($c);
        $off = self::off($bid);
        $out = [];
        $row = function ($v, $n, ?Carbon $on, ?Carbon $until, $mine, $prev, $gap, $part) use (&$out) {
            $done = $mine->firstWhere('dose', $n);
            if ($on && $gap && $prev) {
                $on = $on->max($prev->given_on->copy()->addDays($gap));
            }
            if ($done) {
                $state = 'done';
            } elseif ($until && $until->lt(today())) {
                $state = 'past';
            } elseif ($gap && ! $prev) {
                $state = 'wait';
            } elseif (! $on) {
                $state = 'due';
            } elseif ($on->gt(today())) {
                $state = $on->lte(today()->addDays(14)) ? 'soon' : 'later';
            } else {
                $state = $on->lt(today()->subDays(self::LATE)) ? 'late' : 'due';
            }
            $out[$v.'.'.$n] = ['key' => $v.'.'.$n, 'v' => $v, 'n' => $n, 'on' => $on, 'until' => $until, 'state' => $state, 'row' => $done, 'part' => $part, 'gap' => $gap, 'prev' => $prev];
        };
        if ($born && $age < 15) {
            foreach (self::CALENDAR as $v => $doses) {
                $mine = $given->where('vaccine', $v);
                foreach ($doses as [$n, $at, $until, $gap]) {
                    if (in_array($v.'.'.$n, $off, true) && ! $mine->firstWhere('dose', $n)) {
                        continue;
                    }
                    $row($v, $n, self::at($born, $at), self::at($born, $until), $mine, $v === 'opv' && $n === 1 ? null : $mine->firstWhere('dose', $n - 1), $v === 'opv' && $n === 1 ? null : $gap, 'child');
                }
            }
        } else {   // an adult: what was given once, from the same list
            foreach ($given->whereIn('vaccine', array_keys(self::CALENDAR)) as $g) {
                $out[$g->vaccine.'.'.$g->dose] = ['key' => $g->vaccine.'.'.$g->dose, 'v' => $g->vaccine, 'n' => $g->dose, 'on' => null, 'until' => null, 'state' => 'done', 'row' => $g, 'part' => 'child', 'gap' => null, 'prev' => null];
            }
        }
        $td = $given->where('vaccine', 'td');
        if ($td->isNotEmpty() || (R::sex($c) === 'F' && ($age === null || $age >= 12) && self::pregnant($bid, $c->id)) || ($file && in_array('td', self::series($file), true))) {
            foreach (self::TD as $n => $gap) {
                $prev = $td->firstWhere('dose', $n - 1);
                $row('td', $n, $prev ? $prev->given_on->copy()->addDays($gap) : null, null, $td, $prev, $gap, 'td');
            }
        }
        foreach (self::COURSES as $v => $x) {
            $mine = $given->where('vaccine', $v)->filter(fn ($g) => $g->given_on->gt(today()->subDays($x['again'])));
            if ($mine->isEmpty() && ! ($file && in_array($v, self::series($file), true))) {
                continue;
            }
            $start = optional($mine->firstWhere('dose', 1))->id;   // a new course of the same vaccine begins at its first dose
            foreach ($mine->where('dose', 1) as $g) {
                $start = $g->id;
            }
            $mine = $mine->filter(fn ($g) => ! $start || $g->id >= $start || $g->given_on->gte($mine->firstWhere('id', $start)->given_on));
            foreach ($x['gaps'] as $n => $gap) {
                $prev = $mine->firstWhere('dose', $n - 1);
                $row($v, $n, $prev ? $prev->given_on->copy()->addDays($gap) : null, null, $mine, $prev, $gap, 'course');
            }
        }

        return $out;
    }

    public static function series(VaccineFile $f): array
    {
        return array_values(array_filter(explode(',', (string) $f->series)));
    }

    /** What a vaccine protects from, unless its name says it already. */
    public static function against($v): string
    {
        $what = (string) __('reg.vh_'.$v);

        return mb_strtolower($what) === mb_strtolower((string) __('reg.v_'.$v)) ? '' : $what;
    }

    /** What can be given now. */
    public static function now(array $plan): array
    {
        return array_filter($plan, fn ($x) => in_array($x['state'], ['due', 'late'], true));
    }

    /** The next day something is due (today or before: it waits). Adult women are only called for the second injection. */
    public static function nextDay(array $plan, ?Carbon $since = null): ?Carbon
    {
        $days = [];
        foreach ($plan as $x) {
            if (in_array($x['state'], ['due', 'late', 'soon', 'later'], true) && $x['on'] && ! ($x['v'] === 'td' && $x['n'] > 2)) {
                $days[] = $x['on'];
            } elseif ($x['state'] === 'due' && $x['part'] === 'course') {   // begun, and its first dose not given yet
                $days[] = $since && $since->lt(today()) ? $since : today();
            }
        }

        return $days ? collect($days)->min() : null;
    }

    public static function refresh(VaccineFile $f, ?Contact $c = null): ?Carbon
    {
        $c = $c ?: Contact::with('patientDetails')->find($f->contact_id);
        $next = $c && ! $f->closed_on && ! R::dead($c) ? self::nextDay(self::plan($c, $f), $f->next_on) : null;
        if (optional($f->next_on)->toDateString() !== optional($next)->toDateString()) {
            VaccineFile::where('id', $f->id)->update(['next_on' => optional($next)->toDateString()]);
            $f->next_on = $next;
            $f->syncOriginal();
        }

        return $next;
    }

    public static function refreshAll($business_id): void
    {
        VaccineFile::forBusiness($business_id)->whereNull('closed_on')->with('patient.patientDetails')->chunkById(200, function ($l) {
            foreach ($l as $f) {
                self::refresh($f, $f->patient);
            }
        });
    }

    // ------------------------------------------------------------------ the batches

    /** [vaccine => batches open and not past, the one to use first, first]. "left" is what the register says remains. */
    public static function batches($business_id, $on = null): array
    {
        $out = [];
        foreach (VaccineBatch::forBusiness($business_id)->whereNull('finished_on')->where('expires_on', '>=', Carbon::parse($on ?: today())->toDateString())->withCount('given')->orderBy('expires_on')->orderBy('id')->get() as $b) {
            $b->left = $b->doses - $b->thrown - $b->given_count;
            $out[$b->vaccine][] = $b;
        }

        return $out;
    }

    /** Adults' yellow fever is the same bottle as the children's. */
    public static function bottle(string $vaccine): string
    {
        return ['yfa' => 'yf'][$vaccine] ?? $vaccine;
    }

    public static function receive($business_id, array $in, $user_id): VaccineBatch
    {
        $err = $ask = [];
        $v = R::one($in, 'vaccine', array_map([self::class, 'bottle'], self::all()));
        if (! $v) {
            $err['vaccine'] = __('theatre.e_answer');
        }
        $no = R::text($in, 'number', 60);
        if (! $no) {
            $err['number'] = __('reg.e_batch_no');
        }
        $until = BloodBank::date($in['expires_on'] ?? '');
        if (! $until) {
            $err['expires_on'] = __('reg.e_date');
        } elseif ($until->lt(today())) {
            $err['expires_on'] = __('reg.e_batch_past');
        }
        $doses = R::amount($in, 'doses', 1, 100000, $err);
        if (! $doses && empty($err['doses'])) {
            $err['doses'] = __('reg.e_doses');
        }
        $on = R::past($in, 'received_on', $err) ?: today();
        if ($err) {
            throw Stop::items($err);
        }
        if ($until->lt(today()->addDays(30))) {
            $ask[] = __('reg.q_batch_soon', ['date' => $until->format('d/m/Y')]);
        }
        if (VaccineBatch::forBusiness($business_id)->where('vaccine', $v)->where('number', $no)->exists()) {
            $ask[] = __('reg.q_batch_twice', ['no' => $no]);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return VaccineBatch::create(['business_id' => $business_id, 'vaccine' => $v, 'number' => $no, 'expires_on' => $until, 'received_on' => $on, 'doses' => $doses, 'created_by' => $user_id]);
    }

    /** Doses thrown: a bottle opened and not finished, broken, warm, past its date. */
    public static function throwDoses(VaccineBatch $b, array $in): void
    {
        $err = [];
        $left = max(0, $b->doses - $b->thrown - $b->given()->count());
        $n = R::amount($in, 'doses', 1, max(1, $left), $err);
        if (! $n && empty($err['doses'])) {
            $err['doses'] = __('reg.e_doses');
        }
        $why = R::one($in, 'why', ['open', 'past', 'warm', 'broken', 'other']);
        if (! $why) {
            $err['why'] = __('theatre.e_answer');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $b->update(['thrown' => $b->thrown + $n, 'thrown_why' => $why, 'finished_on' => $n >= $left ? today() : $b->finished_on]);
    }

    public static function finish(VaccineBatch $b): void
    {
        $b->update(['finished_on' => $b->finished_on ? null : today()]);
    }

    // ------------------------------------------------------------------ giving

    /** What was typed for several vaccines at once. @return Vaccination[] */
    public static function give($business_id, Contact $c, array $in, $user_id): array
    {
        $err = $ask = [];
        if (R::dead($c)) {
            throw new Stop(__('reg.e_dead'));
        }
        $file = self::file($business_id, $c->id, $user_id);
        $on = R::past($in, 'given_on', $err, false, R::born($c)) ?: today();
        if ($on->lt(today()->subDays(31)) && empty($err['given_on'])) {
            $err['given_on'] = __('reg.e_old_dose');
        }
        $small = (R::age($c) ?? 99) < 5;
        $w = R::amount($in, 'weight', $small ? 1 : 5, $small ? 35 : 250, $err, 2);
        $plan = self::plan($c, $file);
        $keys = array_values(array_unique(array_filter((array) ($in['v'] ?? []), 'is_string')));
        if (! $keys) {
            $err['v'] = __('reg.e_choose_vaccine');
        }
        $batches = self::batches($business_id, $on);
        $pregnant = ! empty($in['pregnant']) || (R::sex($c) === 'F' && self::pregnant($business_id, $c->id));
        $rows = [];
        $used = [];
        foreach ($keys as $k) {
            $x = $plan[$k] ?? null;
            if (! $x) {
                $err['v'] = __('reg.e_choose_vaccine');
                continue;
            }
            $name = self::name($x['v'], $x['n']);
            if ($x['state'] === 'done') {
                $err['v'] = __('reg.e_given', ['what' => $name, 'date' => $x['row']->given_on->format('d/m/Y')]);
                continue;
            }
            if ($x['state'] === 'wait') {
                $err['v'] = __('reg.e_wait', ['what' => $name, 'before' => self::name($x['v'], $x['n'] - 1)]);
                continue;
            }
            if ($x['state'] === 'past') {
                $ask[] = __('reg.q_too_old', ['what' => $name]);
            }
            if ($x['prev'] && $x['gap'] && ($d = (int) $x['prev']->given_on->diffInDays($on, false)) < $x['gap'] && $x['v'] !== 'rabies') {
                if ($d < 1) {
                    $err['v'] = __('reg.e_before_last', ['what' => $name, 'date' => $x['prev']->given_on->format('d/m/Y')]);
                    continue;
                }
                $ask[] = __('reg.q_too_soon', ['what' => $name, 'days' => $d, 'min' => $x['gap']]);
            } elseif ($x['on'] && $x['part'] === 'child' && $on->lt($x['on']->copy()->subDays(3))) {
                $ask[] = __('reg.q_too_young', ['what' => $name, 'date' => $x['on']->format('d/m/Y')]);
            }
            if ($x['prev'] && $x['prev']->after_serious) {
                $ask[] = __('reg.q_reaction', ['what' => self::name($x['v'], $x['n'] - 1), 'said' => $x['prev']->after]);
            }
            if ($pregnant && in_array($x['v'], array_merge(self::LIVE, ['hpv']), true)) {
                $ask[] = __('reg.q_pregnant', ['what' => $name]);
            }
            if (in_array($x['v'], self::LIVE, true)) {
                $near = Vaccination::forBusiness($business_id)->valid()->where('contact_id', $c->id)->whereIn('vaccine', self::LIVE)->where('vaccine', '!=', $x['v'])->whereDate('given_on', '!=', $on->toDateString())
                    ->whereBetween('given_on', [$on->copy()->subDays(27)->toDateString(), $on->toDateString()])->first();
                if ($near) {
                    $ask[] = __('reg.q_live', ['what' => $name, 'other' => self::name($near->vaccine, $near->dose), 'date' => $near->given_on->format('d/m/Y')]);
                }
            }
            $bot = self::bottle($x['v']);
            $b = null;
            $no = null;
            // each dose has its own boxes on the page: two doses of one vaccine must not write over each other
            $pick = (string) (($in['batch'] ?? [])[$k] ?? ($in['batch'] ?? [])[$bot] ?? '');
            if ($pick !== '' && $pick !== 'other') {
                $b = collect($batches[$bot] ?? [])->firstWhere('id', (int) $pick);
                if (! $b) {
                    $err['batch_'.$k] = __('reg.e_batch');
                    continue;
                }
                $used[$b->id] = ($used[$b->id] ?? 0) + 1;
                if ($b->left < $used[$b->id]) {
                    $ask[] = __('reg.q_batch_empty', ['no' => $b->number]);
                }
                $no = $b->number;
            } else {
                $nos = (array) ($in['batch_no'] ?? []);
                $no = R::text($nos, array_key_exists($k, $nos) ? $k : $bot, 60);
                if (! $no && $x['v'] !== 'vita') {
                    $ask[] = __('reg.q_no_batch', ['what' => $name]);
                }
            }
            $rows[$k] = ['vaccine' => $x['v'], 'dose' => $x['n'], 'batch_id' => optional($b)->id, 'batch_no' => $no];
        }
        if ($err) {
            throw Stop::items($err);
        }
        $why = R::text($in, 'why', 190);
        if ($ask && empty($in['sure'])) {
            throw Stop::ask(array_values(array_unique($ask)));
        }

        return DB::transaction(function () use ($business_id, $c, $file, $on, $w, $rows, $pregnant, $why, $user_id, $in) {
            VaccineFile::where('id', $file->id)->lockForUpdate()->first();
            $out = [];
            foreach ($rows as $r) {
                $twice = Vaccination::forBusiness($business_id)->valid()->where('contact_id', $c->id)->where('vaccine', $r['vaccine'])->where('dose', $r['dose'])->where('created_at', '>=', now()->subMinutes(10))->first();
                if ($twice) {   // the button pressed twice, or two people at the same moment
                    throw new Stop(__('reg.e_given', ['what' => self::name($r['vaccine'], $r['dose']), 'date' => $twice->given_on->format('d/m/Y')]));
                }
                $x = Vaccination::create($r + ['business_id' => $business_id, 'contact_id' => $c->id, 'given_on' => $on, 'here' => 1, 'weight' => $w, 'pregnant' => $pregnant, 'why' => $why, 'created_by' => $user_id]);
                $fee = empty($in['free']) ? self::fee($business_id, $r['vaccine']) : 0;
                if ($fee > 0 && ($t = InjuryCases::bill($business_id, $c->id, $fee, 'vaccine', self::name($r['vaccine'], $r['dose']), null, $user_id))) {
                    $x->update(['transaction_id' => $t->id]);
                }
                $out[] = $x;
            }
            if ($file->closed_on) {   // back after having moved away
                $file->update(['closed_on' => null, 'closed_why' => null]);
            }
            self::refresh($file->fresh(), $c);

            return $out;
        });
    }

    /** Copied from the card of another health centre: [key => day]. @return int how many */
    public static function elsewhere($business_id, Contact $c, array $in, $user_id): int
    {
        $err = [];
        $file = self::file($business_id, $c->id, $user_id);
        $plan = self::plan($c, $file);
        $days = [];
        $born = R::born($c);
        foreach ((array) ($in['day'] ?? []) as $k => $raw) {
            if (trim((string) $raw) === '' || ! isset($plan[$k]) || $plan[$k]['state'] === 'done') {
                continue;
            }
            $e = [];
            $d = R::past(['d' => $raw], 'd', $e, false, $born);
            if ($e) {
                $err['day_'.$k] = $e['d'];
            } else {
                $days[$k] = $d;
            }
        }
        foreach ($days as $k => $d) {   // the order of the doses
            $x = $plan[$k];
            $prev = $x['n'] > 0 ? ($days[$x['v'].'.'.($x['n'] - 1)] ?? optional($plan[$x['v'].'.'.($x['n'] - 1)]['row'] ?? null)->given_on) : null;
            if ($prev && $d->lte($prev)) {
                $err['day_'.$k] = __('reg.e_order', ['date' => $prev->format('d/m/Y')]);
            }
        }
        $card = R::text($in, 'card_no', 40);
        $guard = R::text($in, 'guardian', 150);
        if (! $err && ! $days && $card === $file->card_no && $guard === $file->guardian) {
            $err['day'] = __('reg.e_one_day');
        }
        if ($err) {
            throw Stop::items($err);
        }
        DB::transaction(function () use ($business_id, $c, $days, $plan, $user_id, $file, $card, $guard) {
            foreach ($days as $k => $d) {
                Vaccination::create(['business_id' => $business_id, 'contact_id' => $c->id, 'vaccine' => $plan[$k]['v'], 'dose' => $plan[$k]['n'], 'given_on' => $d, 'here' => 0, 'created_by' => $user_id]);
            }
            $file->update(['card_no' => $card, 'guardian' => $guard]);
            self::refresh($file, $c);
        });

        return count($days);
    }

    /** A course begun for this person: rabies after a bite, hepatitis B, tetanus of a woman... */
    public static function begin(VaccineFile $f, array $in): void
    {
        $v = R::one($in, 'course', array_merge(['td'], array_keys(self::COURSES)));
        if (! $v) {
            throw Stop::items(['course' => __('theatre.e_answer')]);
        }
        $f->update(['series' => implode(',', array_unique(array_merge(self::series($f), [$v])))]);
        self::refresh($f);
    }

    /** Begun by mistake: only what has no dose yet. */
    public static function unbegin(VaccineFile $f, $v): void
    {
        $f->update(['series' => implode(',', array_diff(self::series($f), [(string) $v])) ?: null]);
        self::refresh($f);
    }

    public static function after(Vaccination $x, array $in): void
    {
        $err = [];
        $t = R::text($in, 'after', 250);
        if (! $t) {
            $err['after'] = __('reg.e_after_what');
        }
        $s = R::one($in, 'serious', ['yes', 'no']);
        if (! $s) {
            $err['serious'] = __('theatre.e_answer');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $x->update(['after' => $t, 'after_serious' => $s === 'yes']);
    }

    /** Written by mistake. @return string|null what must be given back, when it was already paid */
    public static function void(Vaccination $x, array $in, $user_id): ?string
    {
        $why = R::text($in, 'void_reason', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['void_reason' => __('theatre.e_why_words')]);
        }
        $later = Vaccination::forBusiness($x->business_id)->valid()->where('contact_id', $x->contact_id)->where('vaccine', $x->vaccine)->where('dose', '>', $x->dose)->where('given_on', '>=', $x->given_on->toDateString())->exists();
        if ($later) {
            throw new Stop(__('reg.e_later_dose'));
        }

        return DB::transaction(function () use ($x, $why, $user_id) {
            $money = self::offTheBill($x);
            $x->update(['voided_at' => now(), 'voided_by' => $user_id, 'void_reason' => $why]);
            if ($f = VaccineFile::forBusiness($x->business_id)->where('contact_id', $x->contact_id)->first()) {
                self::refresh($f);
            }

            return $money;
        });
    }

    private static function offTheBill(Vaccination $x): ?string
    {
        $t = $x->transaction_id ? Transaction::where('business_id', $x->business_id)->find($x->transaction_id) : null;
        if (! $t) {
            return null;
        }
        $paid = (float) $t->payment_lines()->sum('amount') - ClinicInsurance::legacyInsurerPaid($t->id);
        if ($paid > 0.0001 || ClinicInsurance::voidBlocker($t->id)) {
            return __('blood.money_back', ['invoice' => $t->invoice_no]);
        }
        $res = ClinicInsurance::voidFor($x->business_id, $t->id);
        $res = $res === true ? (new TransactionUtil())->deleteSale($x->business_id, $t->id) : $res;
        if (isset($res['success']) && ! $res['success']) {
            return __('blood.money_back', ['invoice' => $t->invoice_no]);
        }
        \App\VisitCharge::where('business_id', $x->business_id)->where('reference_id', $t->id)->get()->each->delete();
        $x->update(['transaction_id' => null]);

        return null;
    }

    public static function close(VaccineFile $f, array $in): void
    {
        if ($f->closed_on) {
            $f->update(['closed_on' => null, 'closed_why' => null]);
            self::refresh($f);

            return;
        }
        $why = R::one($in, 'closed_why', self::CLOSED);
        if (! $why) {
            throw Stop::items(['closed_why' => __('theatre.e_answer')]);
        }
        $f->update(['closed_on' => today(), 'closed_why' => $why, 'next_on' => null]);
    }

    /** Somebody brought for the first time: a file with the little that is known. */
    public static function newPerson($business_id, array $in, $user_id): Contact
    {
        $err = $ask = [];
        $name = R::text($in, 'name', 150);
        if (! $name) {
            $err['name'] = __('reg.e_name');
        }
        $sex = R::one($in, 'sex', ['M', 'F']);
        if (! $sex) {
            $err['sex'] = __('theatre.e_answer');
        }
        $born = R::past($in, 'born', $err, true, today()->subYears(110));
        $phone = R::text($in, 'phone', 40);
        $guard = R::text($in, 'guardian', 150);
        if ($born && $born->gt(today()->subYears(15)) && ! $guard) {
            $err['guardian'] = __('reg.e_guardian');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $twin = Contact::where('contacts.business_id', $business_id)->onlyPatients()->join('patient_details as pd', 'pd.contact_id', '=', 'contacts.id')->where('contacts.name', $name)->whereDate('pd.date_of_birth', $born->toDateString())->value('pd.file_number');
        if ($twin !== null) {
            $ask[] = __('reg.q_twin', ['name' => $name, 'no' => $twin]);
        }
        if (! $phone) {
            $ask[] = __('reg.q_no_phone');
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return DB::transaction(function () use ($business_id, $in, $name, $sex, $born, $phone, $guard, $user_id) {
            $c = R::newPatient($business_id, ['name' => $name, 'sex' => $sex, 'born' => $born->toDateString(), 'phone' => $phone, 'guardian' => $guard, 'address' => R::text($in, 'address', 150)], $user_id);
            $f = self::file($business_id, $c->id, $user_id);
            $f->update(['guardian' => $guard, 'card_no' => R::text($in, 'card_no', 40)]);
            self::refresh($f, $c);

            return $c;
        });
    }

    // ------------------------------------------------------------------ the day

    /** The babies born here come into the register by themselves. */
    public static function babies($business_id): void
    {
        $l = DB::table('delivery_records as d')->join('contacts as c', 'c.id', '=', 'd.baby_contact_id')->where('d.business_id', $business_id)->whereNull('d.deleted_at')->whereNull('c.deleted_at')->where('d.baby_outcome', 'alive')
            ->where('d.delivery_date', '>=', now()->subDays(60))->whereNotExists(fn ($q) => $q->selectRaw('1')->from('vaccine_files as f')->whereColumn('f.contact_id', 'd.baby_contact_id')->whereColumn('f.business_id', 'd.business_id'))->get(['d.baby_contact_id', 'd.mother_contact_id']);
        foreach ($l as $x) {
            $c = Contact::with('patientDetails')->find($x->baby_contact_id);
            if (! R::dead($c)) {
                $f = self::file($business_id, $c->id);
                $f->update(['guardian' => Contact::where('id', $x->mother_contact_id)->value('name')]);
                self::refresh($f, $c);
            }
        }
    }

    /** Late for a vaccine, the longest wait last: they are the easiest to find again. */
    public static function late($business_id)
    {
        return VaccineFile::forBusiness($business_id)->whereNull('closed_on')->whereNotNull('next_on')->whereBetween('next_on', [today()->subMonths(18)->toDateString(), today()->subDays(self::LATE + 1)->toDateString()])->orderByDesc('next_on');
    }

    /** One line of a list: the file, the person, what is due. */
    public static function line(VaccineFile $f): array
    {
        $c = $f->patient;
        $plan = $c ? self::plan($c, $f) : [];

        return ['f' => $f, 'c' => $c, 'due' => array_map(fn ($x) => self::name($x['v'], $x['n']), array_values(self::now($plan))), 'next' => $c ? self::refresh($f, $c) : null, 'phone' => self::phone($f)];
    }

    /** The number of the child, or of the mother. */
    public static function phone(VaccineFile $f): ?string
    {
        $c = $f->patient;
        if ($p = R::phone($c)) {
            return $p;
        }
        $pd = optional($c)->patientDetails;
        if (strlen(preg_replace('/\D/', '', (string) optional($pd)->next_of_kin_phone)) >= 8) {
            return $pd->next_of_kin_phone;
        }

        return optional($pd)->mother_contact_id ? R::phone(Contact::find($pd->mother_contact_id)) : null;
    }

    public static function board($business_id): array
    {
        self::babies($business_id);
        $base = fn () => VaccineFile::forBusiness($business_id)->whereNull('closed_on')->with('patient.patientDetails');
        $stock = self::batches($business_id);
        $alerts = [];
        foreach (VaccineBatch::forBusiness($business_id)->whereNull('finished_on')->where('expires_on', '<=', today()->addDays(30)->toDateString())->withCount('given')->orderBy('expires_on')->get() as $b) {
            if ($b->doses - $b->thrown - $b->given_count > 0) {
                $alerts[] = ['b' => $b, 'past' => $b->expires_on->lt(today())];
            }
        }

        return ['due' => $base()->whereBetween('next_on', [today()->subDays(self::LATE)->toDateString(), today()->toDateString()])->orderBy('next_on')->limit(60)->get()->map(fn ($f) => self::line($f))->filter(fn ($x) => $x['due'])->values(),
            'soon' => $base()->whereBetween('next_on', [today()->addDay()->toDateString(), today()->addDays(7)->toDateString()])->orderBy('next_on')->limit(60)->get()->map(fn ($f) => self::line($f)),
            'late' => self::late($business_id)->count(), 'today' => Vaccination::forBusiness($business_id)->valid()->where('here', 1)->whereDate('given_on', today())->count(), 'files' => VaccineFile::forBusiness($business_id)->count(), 'stock' => $stock, 'alerts' => $alerts, ];
    }

    // ------------------------------------------------------------------ the numbers of a period, without names

    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        $all = Vaccination::forBusiness($business_id)->valid()->where('here', 1)->whereBetween('given_on', [$from->toDateString(), $to->toDateString()])->with('patient.patientDetails')->get();
        $band = function ($x) {
            $b = R::born($x->patient);

            return ! $b ? 'b3' : (($m = $b->diffInMonths($x->given_on)) < 12 ? 'b1' : ($m < 24 ? 'b2' : 'b3'));
        };
        $by = [];
        foreach ($all as $x) {
            $k = $x->vaccine.'.'.$x->dose;
            $by[$k] = $by[$k] ?? ['v' => $x->vaccine, 'n' => $x->dose, 'b1' => 0, 'b2' => 0, 'b3' => 0, 'M' => 0, 'F' => 0, 'preg' => 0, 'all' => 0];
            $by[$k][$band($x)]++;
            $by[$k]['all']++;
            if ($s = R::sex($x->patient)) {
                $by[$k][$s]++;
            }
            if ($x->pregnant) {
                $by[$k]['preg']++;
            }
        }
        $order = array_flip(self::all());
        uasort($by, fn ($a, $b) => [$order[$a['v']] ?? 99, $a['n']] <=> [$order[$b['v']] ?? 99, $b['n']]);
        // fully vaccinated before the first birthday: the last of the doses was given here in the period
        $full = 0;
        $off = self::off($business_id);
        $need = array_diff(self::FULL, $off);
        foreach ($all->whereIn('vaccine', ['mr', 'yf', 'penta', 'opv', 'pcv', 'rota', 'bcg'])->pluck('contact_id')->unique() as $id) {
            $mine = Vaccination::forBusiness($business_id)->valid()->where('contact_id', $id)->get()->keyBy(fn ($g) => $g->vaccine.'.'.$g->dose);
            $has = $mine->only($need);
            $b = R::born(optional($all->firstWhere('contact_id', $id))->patient);
            if ($b && $has->count() === count($need) && ($last = $has->max('given_on'))->between($from->copy()->startOfDay(), $to->copy()->endOfDay()) && $last->lt($b->copy()->addYear())) {
                $full++;
            }
        }
        $n = fn ($k) => $by[$k]['b1'] ?? 0;
        $drop = fn ($a, $b) => $n($a) ? round(100 * ($n($a) - $n($b)) / $n($a)) : null;
        $stock = [];
        foreach (VaccineBatch::forBusiness($business_id)->with(['given' => fn ($q) => $q->where('given_on', '<=', $to->toDateString())])->where('received_on', '<=', $to->toDateString())->get() as $b) {
            $s = $stock[$b->vaccine] ?? ['got' => 0, 'used' => 0, 'thrown' => 0, 'left' => 0];
            $s['got'] += $b->received_on->gte($from) ? $b->doses : 0;
            $s['used'] += $b->given->filter(fn ($g) => $g->given_on->gte($from))->count();
            $s['thrown'] += $b->updated_at->between($from->copy()->startOfDay(), $to->copy()->endOfDay()) ? $b->thrown : 0;
            $s['left'] += $b->finished_on ? 0 : max(0, $b->doses - $b->thrown - $b->given->count());
            $stock[$b->vaccine] = $s;
        }
        uksort($stock, fn ($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));

        return ['by' => $by, 'full' => $full, 'drop' => ['penta' => $drop('penta.1', 'penta.3'), 'mr' => $drop('penta.1', 'mr.1')], 'people' => $all->pluck('contact_id')->unique()->count(), 'all' => $all->count(), 'reactions' => $all->whereNotNull('after')->count(), 'serious' => $all->where('after_serious', true)->count(),
            'stock' => array_filter($stock, fn ($s) => array_sum($s) > 0), 'late' => self::late($business_id)->count(), ];
    }
}
