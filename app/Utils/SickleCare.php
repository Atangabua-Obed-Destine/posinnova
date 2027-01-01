<?php

namespace App\Utils;

use App\Contact;
use App\SickleCheck;
use App\SickleCrisis;
use App\SickleFile;
use App\SickleVisit;
use App\User;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: people living with sickle cell disease: one file each, the visits, the crises, the vaccines and
 * exams, and what must not wait.
 *
 * The limits are those of the WHO Regional Office for Africa (SICKLE package, module 3, 2024): seen every 2 months under
 * 2 years, every 3 to 4 months until 15, every 6 months after; a temperature above 38.5 is an emergency; oxygen below 92 %;
 * haemoglobin 2 g below the usual; penicillin until 5 years; deworming every 3 then 6 months; doppler of the brain and
 * ultrasound of the belly each year. Hydroxyurea: NHLBI expert panel, 2014: at most 35 mg/kg a day, a blood count every
 * 4 weeks while the dose changes then every 2 to 3 months, neutrophils not below 1,250, platelets not below 80,000, never
 * in a pregnant or breastfeeding woman. The doctor decides: everything is said, nothing is given by itself.
 */
class SickleCare
{
    const TYPES = ['ss', 'sc', 'sb0', 'sbplus', 'other', 'unsure'];

    /** The severe forms: hydroxyurea and the doppler concern them first. */
    const SEVERE = ['ss', 'sb0'];

    const SURE = ['electro', 'hplc', 'rapid', 'emmel', 'told'];

    /** Tests that say "sickle" but not which form, nor if the person only carries it. */
    const NOT_SURE = ['emmel', 'told'];

    const HAD = ['stroke', 'chest', 'spleen', 'nospleen', 'priapism', 'hip', 'ulcer', 'eyes', 'kidney', 'gall', 'transf'];

    const TAKES = ['folic', 'peni', 'hu', 'malaria', 'transf'];

    const VACCINES = ['pneumo', 'mening', 'hib', 'typhoid', 'hepb'];

    /** Exam => from which age. Each once a year. */
    const EXAMS = ['tcd' => 2, 'echo' => 5, 'eyes' => 10, 'kidney' => 10];

    const KINDS = ['pain', 'fever', 'chest', 'pale', 'spleen', 'stroke', 'priapism', 'handfoot', 'other'];

    /** These are always an emergency. */
    const GRAVE = ['chest', 'spleen', 'stroke', 'priapism'];

    const CAUSES = ['infection', 'malaria', 'cold', 'thirst', 'effort', 'stress', 'stopped', 'unknown'];

    const GIVEN = ['drink', 'drip', 'para', 'anti', 'strong', 'antibio', 'antimal', 'oxygen', 'blood'];

    const OUTCOMES = ['here', 'home', 'kept', 'sent'];

    const ENDS = ['transferred', 'lost', 'carrier', 'wrong'];

    const FEVER = 38.5;

    const SPO2 = 92;

    const HB_DROP = 2;

    const HU_MAX = 35;

    const NEUTRO = 1.25;

    const PLATELETS = 80;

    const LATE_DAYS = 365;

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('sickle_crises');
    }

    /** What every carer may know at once: shown to whoever treats the patient, not only to who keeps the register. */
    public static function mayKnow($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && (R::may('sickle', $u) || $u->can('consultation.create') || $u->can('visit.record_vitals') || $u->can('nursing.view'));
    }

    public static function isDoctor($u = null): bool
    {
        return ($u ?: auth()->user())->can('consultation.create');
    }

    public static function find($business_id, $id): SickleFile
    {
        return SickleFile::forBusiness($business_id)->whereHas('patient')->with('patient.patientDetails')->findOrFail((int) $id);
    }

    /** The file of this patient that counts: open, or the last that ended for another reason than a mistake. */
    public static function of($business_id, $contact_id): ?SickleFile
    {
        return self::ready() && $contact_id ? SickleFile::forBusiness($business_id)->where('contact_id', $contact_id)->where(fn ($q) => $q->where('status', 'open')->orWhereNotIn('end_why', ['wrong', 'carrier']))->orderByRaw("status = 'open' DESC")->orderByDesc('id')->first() : null;
    }

    public static function typeWords(SickleFile $f): string
    {
        return __('sickle.t_'.$f->genotype);
    }

    private static function list($in, $k, array $of): ?string
    {
        return implode(',', array_values(array_intersect($of, array_map(fn ($x) => is_scalar($x) ? (string) $x : '', (array) ($in[$k] ?? []))))) ?: null;
    }

    public static function has(?string $csv, string $k): bool
    {
        return in_array($k, explode(',', (string) $csv), true);
    }

    public static function words(?string $csv, string $pre): string
    {
        return collect(array_filter(explode(',', (string) $csv)))->map(fn ($k) => __('sickle.'.$pre.$k))->implode(', ');
    }

    // ------------------------------------------------------------------ the file

    public static function save($business_id, array $in, User $by, ?SickleFile $f = null): SickleFile
    {
        $err = $ask = [];
        $p = $f ? $f->patient : R::patient($business_id, $in['contact_id'] ?? null);
        if (! $p) {
            throw Stop::items(['contact_id' => __('reg.e_patient')]);
        }
        if (R::dead($p)) {
            throw Stop::items(['contact_id' => __('reg.e_dead')]);
        }
        if ($f && $f->status !== 'open') {
            throw new Stop(__('sickle.e_ended'));
        }
        $born = R::born($p);
        $d = ['genotype' => R::one($in, 'genotype', self::TYPES), 'sure' => R::one($in, 'known', self::SURE), 'had' => self::list($in, 'had', self::HAD), 'takes' => self::list($in, 'takes', self::TAKES),
            'helps' => R::text($in, 'helps', 300), 'family' => R::text($in, 'family', 300)];
        if (! $d['genotype']) {
            $err['genotype'] = __('sickle.e_type');
        }
        if (! $d['sure']) {
            $err['known'] = __('sickle.e_sure');
        }
        $d['sure_on'] = optional(R::past($in, 'sure_on', $err, false, $born))->toDateString();
        $d['usual_hb'] = ActBill::num($in, 'usual_hb', 3, 16, $err, __('sickle.f_usual_hb'), 1);
        $d['usual_spleen'] = ActBill::num($in, 'usual_spleen', 0, 30, $err, __('sickle.f_usual_spleen'));
        $hu = self::has($d['takes'], 'hu');
        $d['hu_mg'] = $hu ? ActBill::num($in, 'hu_mg', 50, 3500, $err, __('sickle.f_hu_mg')) : null;
        if ($hu && ! $d['hu_mg'] && empty($err['hu_mg'])) {
            $err['hu_mg'] = __('sickle.e_hu_mg');
        }
        $d['hu_since'] = $hu ? optional(R::past($in, 'hu_since', $err, false, $born))->toDateString() : null;
        $next = self::nextDay($in, $err);
        if ($err) {
            throw Stop::items($err);
        }
        if (in_array($d['sure'], self::NOT_SURE, true) && $d['genotype'] !== 'unsure') {
            $ask[] = __('sickle.a_not_sure');
        }
        if ($hu && ($w = self::huAsk($p, $d['hu_mg'], null, null))) {
            $ask = array_merge($ask, $w);
        }
        if (! $f) {
            $when = Carbon::parse($d['sure_on'] ?: today());
            if (in_array($d['sure'], ['electro', 'hplc', 'rapid', 'emmel'], true) && self::transfusedBefore($business_id, $p->id, $when)) {
                $ask[] = __('sickle.a_blood_before');
            }
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return ActBill::alone($p->id, function () use ($business_id, $p, $d, $f, $by, $next) {
            if (! $f && SickleFile::forBusiness($business_id)->where('contact_id', $p->id)->where('status', 'open')->exists()) {
                throw new Stop(__('sickle.e_twice'));
            }
            if ((int) ($f->hu_mg ?? 0) !== (int) $d['hu_mg']) {
                $d['hu_changed'] = $d['hu_mg'] ? today()->toDateString() : null;
            }
            if ($next !== false) {
                $d['next_on'] = $next;
            }
            if ($f) {
                $f->update($d);

                return $f;
            }

            return SickleFile::create($d + ['business_id' => $business_id, 'contact_id' => $p->id, 'number' => R::number($business_id, 'sickle_files', 'DR'), 'status' => 'open', 'entered_on' => today()->toDateString(), 'created_by' => $by->id]);
        });
    }

    /** false: not said, leave the day as it is. */
    private static function nextDay(array $in, array &$err)
    {
        if (! array_key_exists('next_on', $in)) {
            return false;
        }

        return optional(R::coming($in, 'next_on', $err))->toDateString();
    }

    /** Blood given here in the three months before a test: the test may read the donor's blood. */
    private static function transfusedBefore($business_id, $contact_id, Carbon $on): bool
    {
        return Schema::hasTable('blood_issues') && DB::table('blood_issues')->whereNotNull('started_at')->where('business_id', $business_id)->where('contact_id', $contact_id)->whereBetween('started_at', [$on->copy()->subMonths(3), $on->copy()->endOfDay()])->exists();
    }

    /** What must be looked at twice before hydroxyurea goes on. */
    private static function huAsk(Contact $p, $mg, $kg, $state, $neutro = null, $plat = null): array
    {
        $ask = [];
        if ($mg && $kg && $mg / $kg > self::HU_MAX) {
            $ask[] = __('sickle.a_hu_max', ['n' => round($mg / $kg), 'max' => self::HU_MAX]);
        }
        if ($mg && in_array($state, ['yes', 'breast'], true)) {
            $ask[] = __('sickle.a_hu_'.$state);
        }
        if ($mg && $neutro !== null && $neutro < self::NEUTRO) {
            $ask[] = __('sickle.a_hu_neutro', ['n' => number_format($neutro * 1000, 0, '.', ' ')]);
        }
        if ($mg && $plat !== null && $plat < self::PLATELETS) {
            $ask[] = __('sickle.a_hu_plat', ['n' => number_format($plat * 1000, 0, '.', ' ')]);
        }

        return $ask;
    }

    // ------------------------------------------------------------------ a visit

    /** How many months until the next visit, for this age. */
    public static function every(?int $age): int
    {
        return $age === null ? 3 : ($age < 2 ? 2 : ($age <= 15 ? 3 : 6));
    }

    public static function visit(SickleFile $f, array $in, User $by): SickleVisit
    {
        self::alive($f);
        $err = [];
        $p = $f->patient;
        $on = R::past($in, 'seen_on', $err, true, R::born($p));
        $d = ['weight' => ActBill::num($in, 'weight', 1, 250, $err, __('sickle.f_weight'), 1), 'temp' => ActBill::num($in, 'temp', 30, 44, $err, __('sickle.f_temp'), 1), 'spo2' => ActBill::num($in, 'spo2', 40, 100, $err, __('sickle.f_spo2')),
            'hb' => ActBill::num($in, 'hb', 1, 20, $err, __('sickle.f_hb'), 1), 'neutro' => ActBill::num($in, 'neutro', 0, 60, $err, __('sickle.f_neutro'), 2), 'platelets' => ActBill::num($in, 'platelets', 1, 2000, $err, __('sickle.f_platelets')),
            'spleen' => ActBill::num($in, 'spleen', 0, 30, $err, __('sickle.f_spleen')), 'pain_days' => ActBill::num($in, 'pain_days', 0, 400, $err, __('sickle.f_pain_days')), 'missed_days' => ActBill::num($in, 'missed_days', 0, 400, $err, __('sickle.f_missed_days')),
            'takes_it' => R::one($in, 'takes_it', ['yes', 'some', 'no']), 'pregnant' => self::woman($p) ? R::one($in, 'pregnant', ['no', 'yes', 'breast']) : null, 'note' => R::text($in, 'note', 1000)];
        $mg = trim((string) ($in['hu_mg'] ?? '')) === '' ? null : ActBill::num($in, 'hu_mg', 0, 3500, $err, __('sickle.f_hu_mg'));
        $next = self::nextDay($in, $err);
        if ($mg && self::woman($p) && ! $d['pregnant']) {
            $err['pregnant'] = __('sickle.e_pregnant');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $kg = $d['weight'] ?: optional($f->visits()->whereNull('struck_at')->whereNotNull('weight')->where('seen_on', '>=', today()->subMonths(6))->first())->weight;
        $danger = self::danger($f, $d);
        $ask = self::huAsk($p, $mg, $kg, $d['pregnant'], $d['neutro'], $d['platelets']);
        $why = (bool) $ask;
        foreach ($danger as $k) {
            $ask[] = __('sickle.dg_'.$k).'. '.__('sickle.a_danger');
        }
        if ($f->visits()->whereNull('struck_at')->where('seen_on', $on->toDateString())->exists()) {
            $ask[] = __('sickle.a_same_day', ['date' => $on->format('d/m/Y')]);
        }
        $anyway = R::text($in, 'why', 180);
        if ($ask && (empty($in['sure']) || ($why && mb_strlen((string) $anyway) < 4))) {
            throw Stop::ask($ask, $why);
        }

        return ActBill::alone($f->contact_id, function () use ($f, $d, $mg, $on, $by, $anyway, $why, $next) {
            $v = SickleVisit::create($d + ['business_id' => $f->business_id, 'file_id' => $f->id, 'seen_on' => $on->toDateString(), 'seen_by' => $by->id, 'hu_mg' => $mg, 'why_anyway' => $why ? $anyway : null]);
            $last = ! $f->visits()->whereNull('struck_at')->where('seen_on', '>', $on->toDateString())->exists();   // an old paper typed in late changes nothing of today
            $up = $next !== false && $next ? ['next_on' => $next] : ($last && $f->next_on && $f->next_on->lte(today()) ? ['next_on' => null] : []);
            if ($last && $mg !== null && (int) $mg !== (int) $f->hu_mg) {
                $takes = array_diff(array_filter(explode(',', (string) $f->takes)), ['hu']);
                $up += ['hu_mg' => $mg ?: null, 'hu_changed' => $mg ? $on->toDateString() : null, 'hu_since' => $mg ? ($f->hu_since ?: $on)->toDateString() : null, 'takes' => implode(',', $mg ? array_merge($takes, ['hu']) : $takes) ?: null];
            }
            $up ? $f->update($up) : null;

            return $v;
        });
    }

    public static function woman(Contact $p): bool
    {
        $a = R::age($p);

        return R::sex($p) === 'F' && ($a === null || ($a >= 11 && $a <= 52));
    }

    private static function alive(SickleFile $f): void
    {
        if (R::dead($f->patient)) {
            throw new Stop(__('reg.e_dead'));
        }
        if ($f->status !== 'open') {
            throw new Stop(__('sickle.e_ended'));
        }
    }

    // ------------------------------------------------------------------ danger

    /** What is found by reading the numbers: fever, oxygen, haemoglobin, spleen, and the kinds that never wait. */
    public static function danger(SickleFile $f, array $d): array
    {
        $out = array_values(array_intersect(self::GRAVE, array_filter(explode(',', (string) ($d['kinds'] ?? '')))));
        if (isset($d['temp']) && $d['temp'] >= self::FEVER) {
            $out[] = 'hot';
        }
        if (isset($d['spo2']) && $d['spo2'] < self::SPO2) {
            $out[] = 'air';
        }
        if (isset($d['hb']) && (($f->usual_hb && $f->usual_hb - $d['hb'] >= self::HB_DROP) || (! $f->usual_hb && $d['hb'] < 5))) {
            $out[] = 'hb';
        }
        if (isset($d['spleen']) && $d['spleen'] - (int) $f->usual_spleen >= 2 && ! self::has($f->had, 'nospleen')) {
            $out[] = 'big';
        }

        return array_values(array_unique($out));
    }

    // ------------------------------------------------------------------ a crisis

    public static function crisis(SickleFile $f, array $in, User $by): SickleCrisis
    {
        self::alive($f);
        $err = [];
        $day = R::past($in, 'came_on', $err, true, R::born($f->patient));
        $time = preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', trim((string) ($in['came_time'] ?? ''))) ? trim($in['came_time']) : null;
        if (! empty($in['came_time']) && ! $time) {
            $err['came_time'] = __('sickle.e_time');
        }
        $d = ['kinds' => self::list($in, 'kinds', self::KINDS), 'pain' => ActBill::num($in, 'pain', 0, 10, $err, __('sickle.f_pain')), 'temp' => ActBill::num($in, 'temp', 30, 44, $err, __('sickle.f_temp'), 1), 'spo2' => ActBill::num($in, 'spo2', 40, 100, $err, __('sickle.f_spo2')),
            'hb' => ActBill::num($in, 'hb', 1, 20, $err, __('sickle.f_hb'), 1), 'spleen' => ActBill::num($in, 'spleen', 0, 30, $err, __('sickle.f_spleen')), 'cause' => self::list($in, 'cause', self::CAUSES), 'given' => self::list($in, 'given', self::GIVEN),
            'outcome' => R::one($in, 'outcome', self::OUTCOMES), 'note' => R::text($in, 'note', 1000)];
        if (! $d['kinds']) {
            $err['kinds'] = __('sickle.e_kinds');
        }
        if (! $d['outcome']) {
            $err['outcome'] = __('theatre.e_answer');
        }
        if (self::has($d['kinds'], 'priapism') && R::sex($f->patient) === 'F') {
            $err['kinds'] = __('sickle.e_priapism');
        }
        if (self::has($d['kinds'], 'pain') && $d['pain'] === null && empty($err['pain'])) {
            $err['pain'] = __('sickle.e_pain');
        }
        $at = $day ? $day->copy()->setTimeFromTimeString($time ?: ($day->isToday() ? now()->format('H:i') : '12:00')) : null;
        if ($at && $at->gt(now()->addMinutes(5))) {
            $err['came_time'] = __('reg.e_future');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $danger = self::danger($f, $d);
        $ask = [];
        if ($danger && $d['outcome'] === 'home') {
            $ask[] = __('sickle.a_home', ['what' => self::words(implode(',', $danger), 'dg_')]);
        }
        $why = (bool) $ask;
        if ($f->crises()->whereNull('struck_at')->whereBetween('came_at', [$at->copy()->subHours(12), $at->copy()->addHours(12)])->exists()) {
            $ask[] = __('sickle.a_same_crisis');
        }
        $anyway = R::text($in, 'why', 180);
        if ($ask && (empty($in['sure']) || ($why && mb_strlen((string) $anyway) < 4))) {
            throw Stop::ask($ask, $why);
        }
        $doctor = self::isDoctor($by);

        return ActBill::alone($f->contact_id, fn () => SickleCrisis::create(['note' => trim($d['note'].($why ? "\n".__('sickle.home_why').' '.$anyway : '')) ?: null] + $d + ['business_id' => $f->business_id, 'file_id' => $f->id, 'came_at' => $at, 'written_by' => $by->id, 'danger' => implode(',', $danger) ?: null,
            'over_at' => $d['outcome'] === 'home' ? now() : null, 'seen_by' => $doctor ? $by->id : null, 'seen_at' => $doctor ? now() : null, ]));
    }

    /** seen: a doctor takes it up | home, kept, sent: where the person goes. */
    public static function move(SickleFile $f, $id, string $what, User $by): void
    {
        $c = $f->crises()->whereNull('struck_at')->findOrFail((int) $id);
        if ($what === 'seen') {
            if (! self::isDoctor($by)) {
                throw new Stop(__('sickle.e_doctor'));
            }
            $c->seen_at ?: $c->update(['seen_at' => now(), 'seen_by' => $by->id]);

            return;
        }
        if (! in_array($what, ['home', 'kept', 'sent'], true)) {
            throw new Stop(__('theatre.e_answer'));
        }
        $c->update(['outcome' => $what, 'over_at' => $what === 'home' ? now() : null] + (self::isDoctor($by) && ! $c->seen_at ? ['seen_at' => now(), 'seen_by' => $by->id] : []));
    }

    // ------------------------------------------------------------------ vaccines and exams

    public static function check(SickleFile $f, array $in, User $by): void
    {
        self::alive($f);
        $err = [];
        $k = R::one($in, 'kind', array_merge(self::VACCINES, array_keys(self::EXAMS), ['worm']));
        $exam = $k && isset(self::EXAMS[$k]);
        $on = R::past($in, 'done_on', $err, true, R::born($f->patient));
        $r = $exam ? R::one($in, 'result', ['ok', 'watch', 'bad']) : null;
        if (! $k) {
            $err['kind'] = __('sickle.e_check');
        }
        if ($exam && ! $r) {
            $err['result'] = __('theatre.e_answer');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($f->checks()->whereNull('struck_at')->where('kind', $k)->where('done_on', $on->toDateString())->exists()) {
            throw new Stop(__('sickle.e_check_twice'));
        }
        SickleCheck::create(['business_id' => $f->business_id, 'file_id' => $f->id, 'kind' => $k, 'done_on' => $on->toDateString(), 'result' => $r, 'note' => R::text($in, 'note', 190), 'created_by' => $by->id]);
    }

    /** What is missing or should be looked at, the most pressing first: [hot, words]. */
    public static function due(SickleFile $f): array
    {
        if ($f->status !== 'open' || R::dead($f->patient)) {
            return [];
        }
        $out = [];
        $age = R::age($f->patient);
        $checks = $f->checks->whereNull('struck_at');
        $visits = $f->visits->whereNull('struck_at');
        $last = fn ($k) => $checks->where('kind', $k)->first();
        $takes = fn ($k) => self::has($f->takes, $k);
        if ($f->genotype === 'unsure' || in_array($f->sure, self::NOT_SURE, true)) {
            $out[] = [false, __('sickle.du_sure')];
        }
        if ($takes('hu')) {
            $v = $visits->first(fn ($v) => $v->neutro !== null || $v->platelets !== null);
            $changing = $f->hu_changed && $f->hu_changed->gt(today()->subWeeks(8));
            $limit = $changing ? 28 : 90;
            $from = $v ? $v->seen_on : ($f->hu_since ?: $f->entered_on);
            if ($from && $from->lt(today()->subDays($limit))) {
                $out[] = [true, __('sickle.du_count', ['date' => $from->format('d/m/Y')])];
            }
            if ($v && (($v->neutro !== null && $v->neutro < self::NEUTRO) || ($v->platelets !== null && $v->platelets < self::PLATELETS))) {
                $out[] = [true, __('sickle.du_low', ['date' => $v->seen_on->format('d/m/Y')])];
            }
            if (($x = $visits->first(fn ($v) => $v->pregnant)) && $x->pregnant !== 'no') {
                $out[] = [true, __('sickle.a_hu_'.$x->pregnant)];
            }
        } elseif (in_array($f->genotype, self::SEVERE, true) && ($age === null || $age >= 1)) {
            $out[] = [false, __('sickle.du_hu')];
        }
        if ($age !== null && $age < 5 && ! $takes('peni')) {
            $out[] = [true, __('sickle.du_peni')];
        }
        if (! $takes('folic')) {
            $out[] = [false, __('sickle.du_folic')];
        }
        foreach (self::EXAMS as $k => $from) {
            if ($age === null || $age < $from || ($k === 'tcd' && ($age > 16 || ! in_array($f->genotype, self::SEVERE, true)))) {
                continue;
            }
            $x = $last($k);
            if ($x && $x->result === 'bad') {
                $out[] = [true, __('sickle.du_bad', ['what' => __('sickle.k_'.$k), 'date' => $x->done_on->format('d/m/Y')])];
            } elseif (! $x || $x->done_on->lt(today()->subMonths($x->result === 'watch' ? 3 : 12))) {
                $out[] = [false, $x ? __('sickle.du_again', ['what' => __('sickle.k_'.$k), 'date' => $x->done_on->format('d/m/Y')]) : __('sickle.du_never', ['what' => __('sickle.k_'.$k)])];
            }
        }
        $w = $last('worm');
        if ($age !== null && $age < 15 && $age >= 1 && (! $w || $w->done_on->lt(today()->subMonths($age < 5 ? 3 : 6)))) {
            $out[] = [false, __('sickle.du_worm')];
        }
        $miss = array_filter(self::VACCINES, fn ($k) => ! $last($k));
        if ($miss) {
            $out[] = [false, __('sickle.du_vaccines', ['what' => implode(', ', array_map(fn ($k) => preg_replace('/^[^:]+:\s*/u', '', __('sickle.k_'.$k)), $miss))])];
        }
        usort($out, fn ($a, $b) => $b[0] <=> $a[0]);

        return $out;
    }

    // ------------------------------------------------------------------ crossing out, ending

    const PARTS = ['visit' => ['visits', 'seen_by'], 'crisis' => ['crises', 'written_by'], 'check' => ['checks', 'created_by']];

    public static function mayStrike($row, $u = null): bool
    {
        return ! $row->struck_at && ActBill::mayStrike($row->seen_by && $row instanceof SickleVisit ? $row->seen_by : ($row->written_by ?? $row->created_by), $row->created_at, $u ?: auth()->user());
    }

    public static function strike(SickleFile $f, string $what, $id, array $in, User $by): void
    {
        $row = $f->{self::PARTS[$what][0]}()->findOrFail((int) $id);
        $why = R::text($in, 'why_strike', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['why_strike' => __('theatre.e_why_words')]);
        }
        if (! self::mayStrike($row, $by)) {
            throw new Stop(__('sickle.e_strike'));
        }
        $row->update(['struck_at' => now(), 'struck_by' => $by->id, 'struck_why' => $why]);
    }

    public static function end(SickleFile $f, array $in, User $by): void
    {
        $why = R::one($in, 'end_why', self::ENDS);
        $words = R::text($in, 'end_words', 300);
        $err = $why ? [] : ['end_why' => __('theatre.e_answer')];
        if ($why && $why !== 'lost' && mb_strlen((string) $words) < 3) {
            $err['end_words'] = __('sickle.e_end_words');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $f->update(['status' => 'ended', 'end_why' => $why, 'end_words' => $words, 'ended_on' => today()->toDateString(), 'ended_by' => $by->id, 'next_on' => null]);
    }

    public static function again(SickleFile $f): void
    {
        ActBill::alone($f->contact_id, function () use ($f) {
            if (R::dead($f->patient)) {
                throw new Stop(__('reg.e_dead'));
            }
            if (SickleFile::forBusiness($f->business_id)->where('contact_id', $f->contact_id)->where('status', 'open')->exists()) {
                throw new Stop(__('sickle.e_twice'));
            }
            $f->update(['status' => 'open', 'end_why' => null, 'end_words' => null, 'ended_on' => null, 'ended_by' => null]);
        });
    }

    public static function next(SickleFile $f, array $in): void
    {
        self::alive($f);
        $err = [];
        $d = R::coming($in, 'next_on', $err);
        if ($err) {
            throw Stop::items($err);
        }
        $f->update(['next_on' => optional($d)->toDateString()]);
    }

    // ------------------------------------------------------------------ the lists

    private static function base($business_id)
    {
        return SickleFile::forBusiness($business_id)->where('status', 'open')->whereHas('patient', fn ($w) => $w->whereDoesntHave('patientDetails', fn ($d) => $d->whereNotNull('deceased_at')))->with('patient.patientDetails');
    }

    public static function today($business_id): Collection
    {
        return self::base($business_id)->whereDate('next_on', today())->get();
    }

    public static function late($business_id): Collection
    {
        return self::base($business_id)->whereBetween('next_on', [today()->subDays(self::LATE_DAYS)->toDateString(), today()->subDay()->toDateString()])->orderByDesc('next_on')->get();
    }

    /** In crisis now: not gone home yet, in the last three weeks. */
    public static function inCrisis($business_id): Collection
    {
        return SickleCrisis::forBusiness($business_id)->whereNull('struck_at')->whereIn('outcome', ['here', 'kept'])->where('came_at', '>=', now()->subDays(21))->whereIn('file_id', self::base($business_id)->select('id'))->with('file.patient.patientDetails')->orderByDesc('came_at')->get();
    }

    public static function page($business_id, array $f)
    {
        $q = trim((string) ($f['q'] ?? ''));

        return SickleFile::forBusiness($business_id)->whereHas('patient')->with('patient.patientDetails')->when(($f['status'] ?? 'open') !== 'all', fn ($w) => $w->where('status', $f['status'] ?? 'open'))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('number', 'like', "%$q%")->orWhereHas('patient', fn ($p) => $p->where('name', 'like', "%$q%")->orWhere('mobile', 'like', "%$q%"))))->orderByDesc('id');
    }

    /** Found by the laboratory or written by a doctor, and not in the register. */
    public static function toEnter($business_id): array
    {
        $since = today()->subYears(2);
        $found = [];
        foreach (DB::table('consultation_diagnoses')->where('business_id', $business_id)->where('code', 'like', 'D57%')->where('code', '!=', 'D57.3')->where('certainty', 'confirmed')->where('diagnosed_at', '>=', $since)->orderBy('diagnosed_at')->get(['contact_id', 'diagnosed_at']) as $x) {
            $found[$x->contact_id] = ['why' => 'diagnosis', 'on' => Carbon::parse($x->diagnosed_at)->startOfDay()];
        }
        foreach (HivTesting::labLines($business_id, 'hbelec', $since) as $l) {
            if (preg_match('/\b(SS|SC|S\s*-?\s*(b[eê]ta|β|thal))/iu', preg_replace('/\b(hb|h[ée]mo\w*)\s*/iu', '', $l->text))) {
                $found[$l->contact_id] = ['why' => 'lab', 'on' => $l->on];
            }
        }
        if (! $found) {
            return [];
        }
        $in = SickleFile::forBusiness($business_id)->whereIn('contact_id', array_keys($found))->pluck('contact_id')->merge(DB::table('care_passed')->where('business_id', $business_id)->where('program', 'sickle')->whereIn('contact_id', array_keys($found))->pluck('contact_id'))->flip();
        $people = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->whereIn('id', array_keys($found))->get()->keyBy('id');

        return collect($found)->map(fn ($x, $id) => $x + ['contact' => $people->get($id)])->filter(fn ($x, $id) => $x['contact'] && ! $in->has($id) && ! R::dead($x['contact']))->sortByDesc('on')->values()->all();
    }

    // ------------------------------------------------------------------ what the others see

    /** For whoever treats the patient today: the words, and what of today's signs must not wait. */
    public static function banner($business_id, $contact_id): ?array
    {
        $f = self::of($business_id, $contact_id);
        if (! $f) {
            return null;
        }
        $v = DB::table('visits')->where('business_id', $business_id)->where('contact_id', $contact_id)->whereNull('deleted_at')->whereDate('visit_date', today())->orderByDesc('id')->first(['vitals_temperature as temp', 'vitals_spo2 as spo2']);
        $d = self::danger($f, $v ? ['temp' => $v->temp, 'spo2' => $v->spo2 ? (int) $v->spo2 : null] : []);
        $crisis = $f->crises()->whereNull('struck_at')->whereIn('outcome', ['here', 'kept'])->where('came_at', '>=', now()->subDays(21))->first();

        return ['file' => $f, 'hot' => $d, 'crisis' => $crisis, 'text' => collect([self::typeWords($f), $f->usual_hb ? __('sickle.usual', ['n' => $f->usual_hb + 0]) : null, self::has($f->takes, 'hu') ? __('sickle.on_hu', ['n' => $f->hu_mg]) : null, $f->helps ? __('sickle.helps_is', ['what' => $f->helps]) : null])->filter()->implode(' · ')];
    }

    public static function reminder(SickleFile $f, string $clinic): ?string
    {
        if (! $f->next_on || ! $f->patient) {
            return null;
        }

        return R::whatsapp($f->business_id, R::phone($f->patient), __($f->next_on->lt(today()) ? 'sickle.wa_missed' : 'sickle.wa_next', ['name' => ClinicFamily::firstName($f->patient->name), 'clinic' => $clinic, 'date' => $f->next_on->format('d/m/Y')]));
    }

    public static function alerts($business_id, $u): array
    {
        $out = [];
        if (self::isDoctor($u)) {
            foreach (SickleCrisis::forBusiness($business_id)->whereNull('struck_at')->whereNull('seen_at')->whereNotNull('danger')->where('came_at', '>=', now()->subDays(2))->with('file.patient')->limit(5)->get() as $c) {
                if ($c->file && $c->file->patient && ! R::dead($c->file->patient)) {
                    $out[] = ['key' => 'sc_c'.$c->id, 'urgent' => true, 'url' => url('registers/sickle/'.$c->file_id), 'title' => __('sickle.al_crisis', ['name' => $c->file->patient->name, 'what' => self::words($c->danger, 'dg_')])];
                }
            }
        }
        foreach (['late' => self::late($business_id)->count(), 'enter' => count(self::toEnter($business_id))] as $k => $n) {
            if ($n) {
                $out[] = ['key' => 'sc_'.$k.today()->format('md').$n, 'urgent' => false, 'url' => url('registers/sickle').'#'.$k, 'title' => trans_choice('sickle.al_'.$k, $n, ['n' => $n])];
            }
        }

        return $out;
    }

    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        $files = SickleFile::forBusiness($business_id)->where('entered_on', '<=', $to->toDateString())->where(fn ($q) => $q->whereNull('end_why')->orWhere('end_why', '!=', 'wrong'))->with('patient.patientDetails')->get();
        $there = $files->filter(fn ($f) => (! $f->ended_on || $f->ended_on->gt($to)) && ! (optional($f->patient->patientDetails ?? null)->deceased_at && Carbon::parse($f->patient->patientDetails->deceased_at)->lte($to->copy()->endOfDay())));
        $ids = $files->pluck('id');
        $cr = SickleCrisis::forBusiness($business_id)->whereNull('struck_at')->whereIn('file_id', $ids)->whereBetween('came_at', [$from->copy()->startOfDay(), $to->copy()->endOfDay()])->get();
        $vi = SickleVisit::forBusiness($business_id)->whereNull('struck_at')->whereIn('file_id', $ids)->whereBetween('seen_on', [$from->toDateString(), $to->toDateString()])->get();
        $band = fn ($f) => ($a = R::age($f->patient, $to)) === null ? 'no_age' : ($a < 5 ? 'a0' : ($a < 15 ? 'a5' : 'a15'));
        $count = fn ($csv, $of) => collect($of)->mapWithKeys(fn ($k) => [$k => $csv->filter(fn ($x) => self::has($x, $k))->count()])->filter()->sortDesc()->all();

        return ['there' => $there->count(), 'new' => $files->filter(fn ($f) => $f->entered_on->gte($from))->count(), 'visits' => $vi->count(), 'seen' => $vi->pluck('file_id')->unique()->count(), 'hu' => $there->filter(fn ($f) => self::has($f->takes, 'hu'))->count(),
            'crises' => $cr->count(), 'grave' => $cr->whereNotNull('danger')->count(), 'kept' => $cr->where('outcome', 'kept')->count(), 'sent' => $cr->where('outcome', 'sent')->count(),
            'died' => $files->filter(fn ($f) => ($x = optional($f->patient->patientDetails ?? null)->deceased_at) && Carbon::parse($x)->between($from->copy()->startOfDay(), $to->copy()->endOfDay()))->count(),
            'types' => $there->countBy('genotype')->sortDesc()->all(), 'ages' => collect(['a0', 'a5', 'a15', 'no_age'])->mapWithKeys(fn ($b) => [$b => ['M' => $there->filter(fn ($f) => $band($f) === $b && R::sex($f->patient) === 'M')->count(), 'F' => $there->filter(fn ($f) => $band($f) === $b && R::sex($f->patient) === 'F')->count()]])->all(),
            'kinds' => $count($cr->pluck('kinds'), self::KINDS), 'causes' => $count($cr->pluck('cause'), self::CAUSES), ];
    }
}
