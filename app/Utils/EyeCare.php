<?php

namespace App\Utils;

use App\Contact;
use App\EyeExam;
use App\User;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: eye exams and glasses.
 *  - Vision is chosen from a list (never typed), shown in sixths and in tenths: both are used in Cameroon.
 *  - The sign + or - of a lens is always asked: a lens made with the wrong sign is useless, and a forgotten sign is the usual mistake.
 *  - What is unlikely is asked first (a big change since the last glasses, two eyes very different, signs that do not match,
 *    reading power at a young age); high pressure and lost vision are said in red.
 *  - The glasses are followed until they are in the patient's hands. The money of the frame stays at the till.
 */
class EyeCare
{
    /** code => [sixths, tenths]; from the best to none. */
    const SIGHT = ['6_5' => ['6/5', '12/10'], '6_6' => ['6/6', '10/10'], '6_7' => ['6/7.5', '8/10'], '6_9' => ['6/9', '6/10'], '6_12' => ['6/12', '5/10'], '6_18' => ['6/18', '3/10'], '6_24' => ['6/24', '2.5/10'], '6_36' => ['6/36', '1.6/10'],
        '6_60' => ['6/60', '1/10'], '3_60' => ['3/60', '1/20'], '1_60' => ['1/60', '1/60'], 'cf' => null, 'hm' => null, 'pl' => null, 'npl' => null];

    const NEAR = ['n5', 'n6', 'n8', 'n10', 'n12', 'n18', 'n24', 'n36'];

    const PARINAUD = ['n5' => 'P2', 'n6' => 'P3', 'n8' => 'P4', 'n10' => 'P5', 'n12' => 'P6', 'n18' => 'P8', 'n24' => 'P10', 'n36' => 'P14'];

    const USES = ['all', 'far', 'near', 'screen'];

    const LENSES = ['single', 'bifocal', 'progress', 'tint', 'photo', 'antiref', 'safety'];

    const BASES = ['up', 'down', 'in', 'out'];

    const PRESSURE = 21;      // mmHg, above: to look into

    const PRESSURE_NOW = 30;  // above: today

    const MONTHS = 24;        // how long a prescription is good, a child 12

    const MISSED_DAYS = 90;

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('eye_exams');
    }

    public static function isEye(?string $specialty): bool
    {
        return (bool) preg_match('/\beye|ophtal|ophthal|optom|optic/iu', (string) $specialty);
    }

    public static function on($business_id): bool
    {
        return self::ready() && (EyeExam::forBusiness($business_id)->exists() || ActBill::offers($business_id, 'eye')
            || DB::table('users')->where('business_id', $business_id)->whereNull('deleted_at')->whereNotNull('clinic_specialty')->distinct()->pluck('clinic_specialty')->contains(fn ($x) => self::isEye($x)));
    }

    public static function mayWork($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && $u->can('eyes.work');
    }

    public static function mayLook($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ($u->can('eyes.work') || $u->can('consultation.view_all') || $u->can('consultation.view_own') || $u->can('consultation.create'));
    }

    /** In the consultation: for a doctor of the eyes, or a patient whose eyes were examined here. */
    public static function shown($business_id, $contact_id, $u = null): bool
    {
        $u = $u ?: auth()->user();

        return self::ready() && self::mayLook($u) && ((self::isEye($u->clinic_specialty ?? null) && self::on($business_id)) || EyeExam::forBusiness($business_id)->where('contact_id', $contact_id)->whereNull('struck_at')->exists());
    }

    public static function find($business_id, $id): EyeExam
    {
        return EyeExam::forBusiness($business_id)->whereHas('patient')->with(['patient.patientDetails', 'by'])->findOrFail((int) $id);
    }

    public static function of($business_id, $contact_id): Collection
    {
        return EyeExam::forBusiness($business_id)->where('contact_id', $contact_id)->with('by')->orderByDesc('seen_on')->orderByDesc('id')->get();
    }

    // ------------------------------------------------------------------ words

    public static function sight(?string $k): string
    {
        if (! $k) {
            return '';
        }
        $x = self::SIGHT[$k] ?? null;

        return $x && $x[0] === $x[1] ? $x[0] : ($x ? (app()->getLocale() === 'fr' ? str_replace('.', ',', $x[1]).' ('.str_replace('.', ',', $x[0]).')' : $x[0].' ('.$x[1].')') : __('eye.v_'.$k));
    }

    public static function near(?string $k): string
    {
        return $k ? strtoupper($k).' ('.self::PARINAUD[$k].')' : '';
    }

    /** "+1.25", "−0.50", "plano" */
    public static function power($n, bool $word = true): string
    {
        if ($n === null) {
            return '';
        }
        if (abs($n) < 0.01) {
            return $word ? __('eye.plano') : '0.00';
        }

        return ($n > 0 ? '+' : "\u{2212}").number_format(abs($n), 2, app()->getLocale() === 'fr' ? ',' : '.', '');
    }

    /** "+1.25 (−0.50 × 90°) add +2.00" */
    public static function lensWords(EyeExam $x, string $e): string
    {
        if ($x->{"sph_$e"} === null) {
            return '';
        }

        return trim(self::power($x->{"sph_$e"}).($x->{"cyl_$e"} ? ' ('.self::power($x->{"cyl_$e"}).' × '.$x->{"axis_$e"}.'°)' : '').($x->{"add_$e"} ? ' '.__('eye.add_is', ['n' => self::power($x->{"add_$e"})]) : '')
            .($x->{"prism_$e"} ? ' '.__('eye.prism_is', ['n' => $x->{"prism_$e"} + 0, 'base' => __('eye.b_'.$x->{"base_$e"})]) : ''));
    }

    /** How far down the list of vision; 0 the best. */
    public static function rank(?string $k): ?int
    {
        $i = array_search($k, array_keys(self::SIGHT), true);

        return $k && $i !== false ? $i : null;
    }

    /** The best the eye can see of what was measured. */
    public static function bestRank(EyeExam $x, string $e): ?int
    {
        $l = collect(['va', 'own', 'pin', 'best'])->map(fn ($k) => self::rank($x->{$k.'_'.$e}))->filter(fn ($r) => $r !== null);

        return $l->isEmpty() ? null : $l->min();
    }

    /** Of the better eye, as worn: blind (under 3/60) | severe (under 6/60) | moderate (under 6/18) | ok, or null (World Health Organization). */
    public static function level(EyeExam $x): ?string
    {
        $l = collect(['r', 'l'])->map(fn ($e) => self::bestRank($x, $e))->filter(fn ($r) => $r !== null);
        if ($l->count() < 2) {
            return null;
        }
        $r = $l->min();

        return $r > self::rank('3_60') ? 'blind' : ($r > self::rank('6_60') ? 'severe' : ($r > self::rank('6_18') ? 'moderate' : 'ok'));
    }

    // ------------------------------------------------------------------ writing

    /** A power with its sign: the sign is asked each time it is not zero. */
    private static function signed(array $in, string $k, float $max, array &$err, string $what): ?float
    {
        $raw = str_replace(["\u{2212}", ',', ' '], ['-', '.', ''], is_scalar($in[$k] ?? '') ? trim((string) ($in[$k] ?? '')) : 'x');
        if ($raw === '') {
            return null;
        }
        $typed = in_array($raw[0], ['+', '-'], true) ? $raw[0] : null;
        $v = ltrim($raw, '+-');
        if (! is_numeric($v) || $v < 0 || $v > $max) {
            $err[$k] = __('theatre.e_value', ['what' => $what, 'min' => -$max, 'max' => '+'.$max]);

            return null;
        }
        $v = (float) $v;
        if (abs($v * 4 - round($v * 4)) > 0.001 && abs($v * 8 - round($v * 8)) > 0.001) {
            $err[$k] = __('eye.e_step');

            return null;
        }
        $sign = $typed ?: (['plus' => '+', 'minus' => '-'][$in[$k.'_s'] ?? ''] ?? null);
        if ($v > 0 && ! $sign) {
            $err[$k] = __('eye.e_sign');

            return null;
        }
        if ($typed && ! empty($in[$k.'_s']) && $typed !== ['plus' => '+', 'minus' => '-'][$in[$k.'_s']]) {
            $err[$k] = __('eye.e_two_signs');

            return null;
        }

        return $sign === '-' ? -$v : $v;
    }

    /** sphere + half the cylinder: compares two lenses however the cylinder is written. */
    public static function middle($sph, $cyl): float
    {
        return (float) $sph + (float) $cyl / 2;
    }

    /** The last glasses before this exam. */
    public static function before($business_id, $contact_id, ?EyeExam $x = null): ?EyeExam
    {
        return EyeExam::forBusiness($business_id)->where('contact_id', $contact_id)->where('glasses', 1)->whereNull('struck_at')->when($x, fn ($q) => $q->where('id', '<', $x->id))->orderByDesc('seen_on')->orderByDesc('id')->first();
    }

    public static function save($business_id, array $in, User $by): EyeExam
    {
        $p = R::patient($business_id, $in['contact_id'] ?? 0);
        if (! $p) {
            throw Stop::items(['contact_id' => __('eye.e_patient')]);
        }
        $d = $err = [];
        $on = BloodBank::date($in['seen_on'] ?? null);
        if (! $on || $on->gt(today()) || $on->lt(today()->subYears(5)) || (R::born($p) && $on->lt(R::born($p)))) {
            $err['seen_on'] = __('eye.e_seen_on');
        } elseif (($dead = optional($p->patientDetails)->deceased_at) && $on->gt(Carbon::parse($dead))) {
            throw new Stop(__('reg.e_dead'));
        }
        $glasses = ! empty($in['glasses']);
        $use = R::one($in, 'for_what', self::USES);
        foreach (['r', 'l'] as $e) {
            $eye = __('eye.eye_'.$e);
            foreach (['va', 'own', 'pin', 'best'] as $k) {
                $d[$k.'_'.$e] = R::one($in, $k.'_'.$e, array_keys(self::SIGHT));
            }
            $d['near_'.$e] = R::one($in, 'near_'.$e, self::NEAR);
            $d['iop_'.$e] = ActBill::num($in, 'iop_'.$e, 0, 90, $err, __('eye.f_iop'), 1);
            foreach (['sph', 'cyl', 'axis', 'add', 'prism', 'base'] as $k) {
                $d[$k.'_'.$e] = null;
            }
            if (! $glasses) {
                continue;
            }
            $d['sph_'.$e] = self::signed($in, 'sph_'.$e, 30, $err, __('eye.f_sph'));
            $d['cyl_'.$e] = self::signed($in, 'cyl_'.$e, 10, $err, __('eye.f_cyl')) ?: null;
            $d['axis_'.$e] = ActBill::num($in, 'axis_'.$e, 0, 180, $err, __('eye.f_axis'));
            $d['add_'.$e] = ActBill::num($in, 'add_'.$e, 0.25, 6, $err, __('eye.f_add'), 2);
            $d['prism_'.$e] = ActBill::num($in, 'prism_'.$e, 0.25, 30, $err, __('eye.f_prism'), 2);
            $d['base_'.$e] = $d['prism_'.$e] ? R::one($in, 'base_'.$e, self::BASES) : null;
            if ($d['cyl_'.$e] && $d['axis_'.$e] === null && ! isset($err['axis_'.$e])) {
                $err['axis_'.$e] = __('eye.e_axis');
            } elseif (! $d['cyl_'.$e] && $d['axis_'.$e] !== null && ! isset($err['cyl_'.$e])) {
                $err['cyl_'.$e] = __('eye.e_cyl');
            }
            if ($d['axis_'.$e] === 0) {
                $d['axis_'.$e] = 180;       // the same line, the way it is written on a prescription
            }
            if ($d['add_'.$e] && abs($d['add_'.$e] * 4 - round($d['add_'.$e] * 4)) > 0.001) {
                $err['add_'.$e] = __('eye.e_step');
            }
            if ($d['prism_'.$e] && ! $d['base_'.$e]) {
                $err['base_'.$e] = __('eye.e_base');
            }
            if ($d['sph_'.$e] === null && ! isset($err['sph_'.$e])) {
                $err['sph_'.$e] = __('eye.e_sph', ['eye' => $eye]);
            }
        }
        $d += ['glasses' => $glasses, 'pd' => $glasses ? ActBill::num($in, 'pd', 35, 85, $err, __('eye.f_pd'), 1) : null, 'for_what' => $glasses ? $use : null,
            'lens' => $glasses ? (implode(',', array_values(array_intersect(self::LENSES, (array) ($in['lens'] ?? [])))) ?: null) : null, 'note' => R::text($in, 'note', 1000), 'advice' => R::text($in, 'advice', 500)];
        if ($glasses && ! $use) {
            $err['for_what'] = __('eye.e_use');
        }
        $next = null;
        if (trim((string) ($in['next_on'] ?? '')) !== '' && (! ($next = BloodBank::date($in['next_on'])) || $next->lte(today()) || $next->gt(today()->addYears(3)))) {
            $err['next_on'] = __('eye.e_next');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if (! $glasses && ! $d['note'] && ! collect($d)->except(['glasses', 'advice'])->contains(fn ($v) => $v !== null)) {
            throw new Stop(__('icu.e_empty'));
        }
        $ask = self::odd($business_id, $p, $d);
        $why = R::text($in, 'why', 190);
        if ($ask && (empty($in['sure']) || mb_strlen((string) $why) < 3)) {
            throw Stop::ask($ask, true);
        }

        return ActBill::alone($p->id, function () use ($business_id, $p, $d, $on, $by, $next, $ask, $why, $in, $glasses) {
            $token = R::text($in, 'token', 40);
            if ($token && EyeExam::where('token', $token)->exists()) {
                throw new Stop(__('fluid.just_written'));
            }
            EyeExam::forBusiness($business_id)->where('contact_id', $p->id)->whereNotNull('next_on')->where('next_on', '<=', $on->copy()->addDays(14)->toDateString())->update(['next_on' => null]);   // the patient came

            $age = R::age($p, $on);

            return EyeExam::create($d + ['business_id' => $business_id, 'contact_id' => $p->id, 'seen_on' => $on, 'seen_by' => $by->id, 'next_on' => $next, 'until_on' => $glasses ? $on->copy()->addMonths($age !== null && $age < 16 ? 12 : self::MONTHS) : null,
                'why' => $ask ? $why : null, 'token' => $token]);
        });
    }

    /** What is unlikely in glasses, asked before they are made. */
    private static function odd($business_id, Contact $p, array $d): array
    {
        if (! $d['glasses']) {
            return [];
        }
        $ask = [];
        $age = R::age($p);
        $m = ['r' => self::middle($d['sph_r'], $d['cyl_r']), 'l' => self::middle($d['sph_l'], $d['cyl_l'])];
        if (abs($m['r'] - $m['l']) >= 3) {
            $ask[] = __('eye.a_apart', ['n' => number_format(abs($m['r'] - $m['l']), 2)]);
        } elseif ($d['sph_r'] * $d['sph_l'] < 0 && abs($d['sph_r'] - $d['sph_l']) >= 1) {
            $ask[] = __('eye.a_signs');
        }
        if ($d['cyl_r'] * $d['cyl_l'] < 0) {
            $ask[] = __('eye.a_cyl_signs');
        }
        if (($b = self::before($business_id, $p->id)) && $b->sph_r !== null && $b->sph_l !== null) {
            foreach (['r', 'l'] as $e) {
                $n = $m[$e] - self::middle($b->{"sph_$e"}, $b->{"cyl_$e"});
                if (abs($n) >= 2) {
                    $ask[] = __('eye.a_change', ['eye' => __('eye.eye_'.$e), 'n' => self::power($n), 'date' => $b->seen_on->format('d/m/Y')]);
                }
            }
        }
        if (($d['add_r'] || $d['add_l']) && $age !== null && $age < 35) {
            $ask[] = __('eye.a_young', ['n' => $age]);
        }
        if ($d['add_r'] && $d['add_l'] && $d['add_r'] != $d['add_l']) {
            $ask[] = __('eye.a_adds');
        } elseif (($d['add_r'] xor $d['add_l'])) {
            $ask[] = __('eye.a_one_add');
        }
        if (! $d['add_r'] && ! $d['add_l'] && array_intersect(['bifocal', 'progress'], explode(',', (string) $d['lens']))) {
            $ask[] = __('eye.a_no_add');
        }
        foreach (['r', 'l'] as $e) {
            if ($d['best_'.$e] && $d['va_'.$e] && self::rank($d['best_'.$e]) > self::rank($d['va_'.$e])) {
                $ask[] = __('eye.a_worse', ['eye' => __('eye.eye_'.$e)]);
            }
        }

        return $ask;
    }

    /** What must be said in red: [now?, words]. */
    public static function worries(EyeExam $x): array
    {
        $out = [];
        $b = EyeExam::forBusiness($x->business_id)->where('contact_id', $x->contact_id)->whereNull('struck_at')->where('id', '!=', $x->id)->where('seen_on', '<=', $x->seen_on)->where('id', '<', $x->id)->orderByDesc('seen_on')->orderByDesc('id')->first();
        foreach (['r', 'l'] as $e) {
            $eye = __('eye.eye_'.$e);
            $n = $x->{"iop_$e"};
            if ($n > self::PRESSURE) {
                $out[] = [$n >= self::PRESSURE_NOW, __($n >= self::PRESSURE_NOW ? 'eye.w_press_now' : 'eye.w_press', ['eye' => $eye, 'n' => $n + 0])];
            }
            $now = self::bestRank($x, $e);
            $was = $b ? self::bestRank($b, $e) : null;
            if ($now !== null && $was !== null && $now - $was >= 2) {
                $out[] = [$b->seen_on->gt($x->seen_on->copy()->subDays(90)), __('eye.w_lost', ['eye' => $eye, 'from' => self::sight(array_keys(self::SIGHT)[$was]), 'to' => self::sight(array_keys(self::SIGHT)[$now]), 'date' => $b->seen_on->format('d/m/Y')])];
            }
        }
        if (in_array($l = self::level($x), ['blind', 'severe'], true)) {
            $out[] = [false, __('eye.w_'.$l)];
        }
        $age = R::age($x->patient, $x->seen_on);
        if ($age !== null && $age < 8 && ($r = self::bestRank($x, 'r')) !== null && ($l = self::bestRank($x, 'l')) !== null && abs($r - $l) >= 2) {
            $out[] = [false, __('eye.w_lazy')];
        }

        return $out;
    }

    private static function open(EyeExam $x): void
    {
        if ($x->struck_at) {
            throw new Stop(__('eye.e_struck'));
        }
    }

    /** order: given to the maker | ready | given | dropped | undo */
    public static function make(EyeExam $x, string $what, array $in, User $by): void
    {
        self::open($x);
        if (! $x->glasses) {
            throw new Stop(__('eye.e_no_glasses'));
        }
        $s = $x->making;
        $ok = ['order' => [null, 'dropped'], 'ready' => ['ordered'], 'given' => ['ordered', 'ready'], 'dropped' => ['ordered', 'ready'], 'undo' => ['ready', 'given']][$what] ?? [];
        if (! in_array($s, $ok, true)) {
            throw new Stop(__('eye.e_step_done'));
        }
        if ($what === 'order') {
            if (R::dead($x->patient)) {
                throw new Stop(__('reg.e_dead'));
            }
            $err = [];
            $due = null;
            if (trim((string) ($in['due_on'] ?? '')) !== '' && (! ($due = BloodBank::date($in['due_on'])) || $due->lt(today()) || $due->gt(today()->addMonths(6)))) {
                $err['due_on'] = __('eye.e_due');
            }
            if ($err) {
                throw Stop::items($err);
            }
            $ask = [];
            if (! $x->pd) {
                $ask[] = __('eye.a_pd');
            }
            if ($x->until_on && $x->until_on->lt(today())) {
                $ask[] = __('eye.a_old', ['date' => $x->until_on->format('d/m/Y')]);
            }
            if (EyeExam::forBusiness($x->business_id)->where('contact_id', $x->contact_id)->where('glasses', 1)->whereNull('struck_at')->where('id', '>', $x->id)->exists()) {
                $ask[] = __('eye.a_newer');
            }
            if ($ask && empty($in['sure'])) {
                throw Stop::ask($ask);
            }
            $x->update(['making' => 'ordered', 'ordered_on' => today(), 'due_on' => $due, 'frame' => R::text($in, 'frame', 150), 'maker' => R::text($in, 'maker', 120), 'ready_on' => null, 'given_on' => null, 'given_by' => null, 'making_note' => null]);
        } elseif ($what === 'undo') {
            $x->update($s === 'given' ? ['making' => $x->ready_on ? 'ready' : 'ordered', 'given_on' => null, 'given_by' => null] : ['making' => 'ordered', 'ready_on' => null]);
        } elseif ($what === 'dropped') {
            $why = R::text($in, 'making_note', 190);
            if (mb_strlen((string) $why) < 3) {
                throw Stop::items(['making_note' => __('theatre.e_why_words')]);
            }
            $x->update(['making' => 'dropped', 'making_note' => $why]);
        } else {
            $x->update($what === 'ready' ? ['making' => 'ready', 'ready_on' => today()] : ['making' => 'given', 'given_on' => today(), 'given_by' => $by->id]);
        }
    }

    public static function mayStrike(EyeExam $x, $u = null): bool
    {
        return ! $x->struck_at && ActBill::mayStrike($x->seen_by, $x->created_at, $u ?: auth()->user());
    }

    public static function strike(EyeExam $x, array $in, User $by): void
    {
        self::open($x);
        $why = R::text($in, 'why_strike', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['why_strike' => __('theatre.e_why_words')]);
        }
        if (! self::mayStrike($x, $by)) {
            throw new Stop(__('dental.e_strike_who'));
        }
        if (in_array($x->making, ['ordered', 'ready', 'given'], true)) {
            throw new Stop(__('eye.e_strike_made'));
        }
        $x->update(['struck_at' => now(), 'struck_by' => $by->id, 'struck_why' => $why, 'next_on' => null]);
    }

    public static function next(EyeExam $x, array $in): void
    {
        self::open($x);
        $d = null;
        if (trim((string) ($in['next_on'] ?? '')) !== '' && (! ($d = BloodBank::date($in['next_on'])) || $d->lte(today()) || $d->gt(today()->addYears(3)))) {
            throw Stop::items(['next_on' => __('eye.e_next')]);
        }
        $x->update(['next_on' => $d]);
    }

    // ------------------------------------------------------------------ lists

    private static function base($business_id)
    {
        return EyeExam::forBusiness($business_id)->whereNull('struck_at')->whereHas('patient', fn ($w) => $w->whereDoesntHave('patientDetails', fn ($d) => $d->whereNotNull('deceased_at')))->with('patient.patientDetails');
    }

    public static function today($business_id): Collection
    {
        return self::base($business_id)->whereDate('next_on', today()->toDateString())->get();
    }

    public static function missed($business_id): Collection
    {
        return self::base($business_id)->whereBetween('next_on', [today()->subDays(self::MISSED_DAYS)->toDateString(), today()->subDay()->toDateString()])->orderByDesc('next_on')->get();
    }

    public static function making($business_id, string $state): Collection
    {
        return self::base($business_id)->where('making', $state)->orderBy($state === 'ready' ? 'ready_on' : 'due_on')->limit(200)->get();
    }

    public static function recent($business_id)
    {
        return EyeExam::forBusiness($business_id)->whereNull('struck_at')->whereHas('patient')->with('patient.patientDetails')->orderByDesc('seen_on')->orderByDesc('id');
    }

    public static function message(EyeExam $x, string $clinic, string $what): ?string
    {
        $p = $x->patient;
        if (! $p || ! $p->mobile) {
            return null;
        }
        $day = optional($x->next_on)->format('d/m/Y');

        return SpecialistGuides::whatsapp($p->mobile, $what === 'ready' ? __('eye.wa_ready', ['name' => ClinicFamily::firstName($p->name), 'clinic' => $clinic]) : __($x->next_on->lt(today()) ? 'dental.wa_missed' : 'dental.wa_next', ['name' => ClinicFamily::firstName($p->name), 'clinic' => $clinic, 'date' => $day]));
    }

    /** For the people who work with eyes here. */
    public static function alerts($business_id, User $u): array
    {
        if (! self::ready() || ! self::mayWork($u) || (! self::isEye($u->clinic_specialty ?? null) && ! EyeExam::forBusiness($business_id)->where('seen_by', $u->id)->where('seen_on', '>=', today()->subDays(90))->exists())) {
            return [];
        }
        $out = [];
        if ($n = self::making($business_id, 'ordered')->filter(fn ($x) => $x->due_on && $x->due_on->lt(today()))->count()) {
            $out[] = ['key' => 'eyel'.today()->format('md').$n, 'urgent' => false, 'url' => url('eyes').'#ordered', 'title' => trans_choice('eye.al_late', $n, ['n' => $n])];
        }
        if ($n = self::today($business_id)->count()) {
            $out[] = ['key' => 'eyet'.today()->format('md').$n, 'urgent' => false, 'url' => url('eyes'), 'title' => trans_choice('eye.al_today', $n, ['n' => $n])];
        }

        return $out;
    }

    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        $l = EyeExam::forBusiness($business_id)->whereNull('struck_at')->whereBetween('seen_on', [$from->toDateString(), $to->toDateString()])->with('patient.patientDetails')->get();
        $last = $l->sortByDesc('id')->sortByDesc('seen_on')->unique('contact_id');

        return ['exams' => $l->count(), 'people' => $last->count(), 'kids' => $last->filter(fn ($x) => ($a = R::age($x->patient, $x->seen_on)) !== null && $a < 15)->count(), 'glasses' => $l->where('glasses', true)->count(),
            'given' => EyeExam::forBusiness($business_id)->whereNull('struck_at')->whereBetween('given_on', [$from->toDateString(), $to->toDateString()])->count(), 'press' => $last->filter(fn ($x) => max((float) $x->iop_r, (float) $x->iop_l) > self::PRESSURE)->count(),
            'moderate' => $last->filter(fn ($x) => self::level($x) === 'moderate')->count(), 'severe' => $last->filter(fn ($x) => self::level($x) === 'severe')->count(), 'blind' => $last->filter(fn ($x) => self::level($x) === 'blind')->count()];
    }
}
