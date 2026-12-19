<?php

namespace App\Utils;

use App\Contact;
use App\GrowthChild;
use App\GrowthVisit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the growth of children under five (the "road to health" of the child health card, the under-five
 * clinic of the vaccination days).
 *
 *  - Each weighing keeps what was measured: the weight, the length (lying, under 2 years) or the height (standing), the
 *    arm (MUAC, from 6 months), the head, swelling of both feet (oedema).
 *  - The WHO Child Growth Standards (2006) give the z-scores: weight-for-age, length/height-for-age, weight-for-length/
 *    height, head-for-age (LMS method; weight scores beyond 3 SD by WHO's restricted rule; 0.7 cm between lying and
 *    standing). The tables: database/data/who_growth_2006.json.
 *  - Acute malnutrition as Cameroon's national protocol (PCIMA, after WHO 2013): severe (SAM) when the MUAC is under 115 mm,
 *    the weight-for-height under -3, or both feet are swollen; moderate (MAM) for a MUAC of 115 to 124 mm or -3 to -2.
 *    A severe child with swelling +++, swelling and wasting together, a danger sign, a failed appetite test, or under
 *    6 months must be admitted (the doctor is told); otherwise treated at home with therapeutic food and seen weekly.
 *    Moderate: every two weeks. The treatment ends when two weighings in a row are good.
 *  - Weighed every month until 2 years, every 3 months until 5. Vitamin A every 6 months from 6 months, deworming every
 *    6 months from 1 year.
 *  - A weighing entered by mistake is crossed out with a reason, never deleted.
 */
class ChildGrowth
{
    /** Five years: the WHO standards stop there. */
    const MAX_DAYS = 1826;

    const LYING_UNTIL = 731;

    const OEDEMA = ['0', '+', '++', '+++'];

    const DANGER = ['no_drink', 'vomits', 'convulsions', 'lethargic'];

    const FEEDING_YOUNG = ['exclusive', 'mixed', 'no_breast'];

    const FEEDING_OLDER = ['breast_food', 'food'];

    const PLANS = ['counsel', 'tsfp', 'otp', 'admit'];

    const END = ['moved', 'elsewhere', 'died', 'other'];

    /** What a value may be: [min, max] */
    const RANGE = ['weight_kg' => [0.5, 40], 'height_cm' => [38, 130], 'muac_mm' => [70, 230], 'head_cm' => [25, 60], 'rutf' => [0, 200]];

    /** WHO: scores beyond these are measurement errors (to measure again). */
    const FLAGS = ['waz' => [-6, 5], 'haz' => [-6, 6], 'whz' => [-5, 5], 'hcz' => [-5, 5]];

    public static function ready(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('growth_visits');
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'maternity');
    }

    public static function mayRecord($user): bool
    {
        return (bool) $user && ($user->can('registers.vaccine') || $user->can('consultation.create') || $user->can('nursing.chart_vitals') || $user->can('delivery.record'));
    }

    public static function mayView($user): bool
    {
        return self::mayRecord($user) || ((bool) $user && $user->can('antenatal.view'));
    }

    // ------------------------------------------------------------------ the WHO standards

    private static function tables(): array
    {
        static $t = null;

        return $t ??= json_decode(file_get_contents(database_path('data/who_growth_2006.json')), true)['tables'];
    }

    /** [L, M, S] of a table at x (months, or cm), between the two nearest rows; null outside the table. */
    public static function lms(string $ind, string $sex, float $x): ?array
    {
        $t = self::tables()[$ind][$sex] ?? null;
        if (! $t) {
            return null;
        }
        $i = ($x - $t['from']) / $t['step'];
        $n = count($t['lms']);
        if ($i < -1e-9 || $i > $n - 1 + 1e-9) {
            return null;
        }
        $lo = (int) floor(max(0, min($n - 1, $i)));
        $hi = min($n - 1, $lo + 1);
        $f = max(0, min(1, $i - $lo));
        $a = $t['lms'][$lo];
        $b = $t['lms'][$hi];

        return [$a[0] + ($b[0] - $a[0]) * $f, $a[1] + ($b[1] - $a[1]) * $f, $a[2] + ($b[2] - $a[2]) * $f];
    }

    /** The measurement at z of these [L, M, S]. */
    public static function at(array $lms, float $z): float
    {
        [$l, $m, $s] = $lms;

        return abs($l) < 1e-9 ? $m * exp($s * $z) : $m * pow(1 + $l * $s * $z, 1 / $l);
    }

    /** The z-score of y; weight scores beyond 3 SD by WHO's restricted rule. */
    public static function z(array $lms, float $y, bool $weight): float
    {
        [$l, $m, $s] = $lms;
        $z = abs($l) < 1e-9 ? log($y / $m) / $s : (pow($y / $m, $l) - 1) / ($l * $s);
        if ($weight && $z > 3) {
            $sd3 = self::at($lms, 3);
            $z = 3 + ($y - $sd3) / ($sd3 - self::at($lms, 2));
        } elseif ($weight && $z < -3) {
            $sd3 = self::at($lms, -3);
            $z = -3 + ($y - $sd3) / (self::at($lms, -2) - $sd3);
        }

        return $z;
    }

    public static function months(int $days): float
    {
        return $days / 30.4375;
    }

    /** [L, M, S] for an age: the weekly tables in the first 13 weeks (the curves are steep then), else the monthly ones. */
    public static function byAge(string $ind, string $sex, int $days): ?array
    {
        if ($days <= 91 && in_array($ind, ['wfa', 'lhfa', 'hcfa'], true) && ($t = self::lms($ind.'_w', $sex, $days / 7))) {
            return $t;
        }

        return self::lms($ind, $sex, self::months($days));
    }

    /** The length/height used by the tables: 0.7 cm between lying and standing (lying under 2 years). */
    public static function lengthUsed(float $cm, ?bool $lying, int $days): float
    {
        $lying = $lying ?? ($days < self::LYING_UNTIL);
        if ($days < self::LYING_UNTIL && ! $lying) {
            return $cm + 0.7;
        }
        if ($days >= self::LYING_UNTIL && $lying) {
            return $cm - 0.7;
        }

        return $cm;
    }

    /**
     * The z-scores: ['waz', 'haz', 'whz', 'hcz'] (null when not measured or outside the tables). With swollen feet, the
     * weight says nothing of the child (WHO): no weight scores.
     */
    public static function scores(string $sex, int $days, ?float $kg, ?float $cm, ?bool $lying, ?float $head, ?string $oedema = null): array
    {
        $swollen = $oedema !== null && $oedema !== '0';
        $o = ['waz' => null, 'haz' => null, 'whz' => null, 'hcz' => null];
        if ($kg && ! $swollen && ($t = self::byAge('wfa', $sex, $days))) {
            $o['waz'] = round(self::z($t, $kg, true), 2);
        }
        if ($cm) {
            $len = self::lengthUsed($cm, $lying, $days);
            $young = $days < self::LYING_UNTIL;
            if ($t = self::byAge($young ? 'lhfa' : 'hfa', $sex, $days)) {
                $o['haz'] = round(self::z($t, $len, false), 2);
            }
            if ($kg && ! $swollen && ($t = self::lms($young ? 'wfl' : 'wfh', $sex, $len))) {
                $o['whz'] = round(self::z($t, $kg, true), 2);
            }
        }
        if ($head && ($t = self::byAge('hcfa', $sex, $days))) {
            $o['hcz'] = round(self::z($t, $head, false), 2);
        }

        return $o;
    }

    // ------------------------------------------------------------------ what it means

    /**
     * Acute malnutrition: sam_c (severe, to admit) | sam | mam | ok, or null when nothing measured says it.
     * $v: muac_mm, oedema, whz, danger (list), appetite, age_days.
     */
    public static function status(array $v): ?string
    {
        $days = (int) $v['age_days'];
        $oed = $v['oedema'] ?? null;
        $muac = $days >= 183 ? ($v['muac_mm'] ?? null) : null; // the arm says it from 6 months
        $whz = $v['whz'] ?? null;
        $swollen = $oed !== null && $oed !== '0';
        $wasted = ($muac !== null && $muac < 115) || ($whz !== null && $whz < -3);
        if ($swollen || $wasted) {
            $complicated = $oed === '+++' || ($swollen && $wasted) || ! empty($v['danger']) || ($v['appetite'] ?? null) === 'fail' || $days < 183;

            return $complicated ? 'sam_c' : 'sam';
        }
        if (($muac !== null && $muac < 125) || ($whz !== null && $whz < -2)) {
            return 'mam';
        }

        return ($muac !== null || $whz !== null || $oed === '0') ? 'ok' : null;
    }

    /** What the national protocol asks for this status. */
    public static function suggest(?string $status): string
    {
        return ['sam_c' => 'admit', 'sam' => 'otp', 'mam' => 'tsfp'][$status] ?? 'counsel';
    }

    /** The other things the scores say: [key => ['level' => danger|warn|good, 'text']]. */
    public static function signs($v): array
    {
        $v = (object) (is_array($v) ? $v : $v->toArray());
        $o = [];
        $st = $v->status ?? null;
        if ($st === 'sam_c') {
            $o['sam_c'] = ['level' => 'danger', 'text' => __('cgrowth.s_sam_c')];
        } elseif ($st === 'sam') {
            $o['sam'] = ['level' => 'danger', 'text' => __('cgrowth.s_sam')];
        } elseif ($st === 'mam') {
            $o['mam'] = ['level' => 'warn', 'text' => __('cgrowth.s_mam')];
        }
        if (! empty($v->danger)) {
            $o['danger'] = ['level' => 'danger', 'text' => __('cgrowth.s_danger', ['what' => implode(', ', array_map(fn ($k) => __('cgrowth.d_'.$k), (array) $v->danger))])];
        }
        if (isset($v->oedema) && $v->oedema !== null && $v->oedema !== '0') {
            $o['oedema'] = ['level' => 'danger', 'text' => __('cgrowth.s_oedema', ['grade' => $v->oedema])];
        }
        if (($v->waz ?? null) !== null && $v->waz < -2) {
            $o['waz'] = ['level' => $v->waz < -3 ? 'danger' : 'warn', 'text' => __($v->waz < -3 ? 'cgrowth.s_waz3' : 'cgrowth.s_waz2')];
        }
        if (($v->haz ?? null) !== null && $v->haz < -2) {
            $o['haz'] = ['level' => 'warn', 'text' => __($v->haz < -3 ? 'cgrowth.s_haz3' : 'cgrowth.s_haz2')];
        }
        if (($v->whz ?? null) !== null && $v->whz > 2) {
            $o['whz_hi'] = ['level' => 'warn', 'text' => __($v->whz > 3 ? 'cgrowth.s_obese' : 'cgrowth.s_over')];
        }
        if (($v->hcz ?? null) !== null && abs($v->hcz) > 2) {
            $o['hcz'] = ['level' => 'warn', 'text' => __($v->hcz < -2 ? 'cgrowth.s_head_small' : 'cgrowth.s_head_big')];
        }
        if (($v->trend ?? null) === 'down') {
            $o['down'] = ['level' => 'warn', 'text' => __('cgrowth.s_down')];
        } elseif (($v->trend ?? null) === 'flat') {
            $o['flat'] = ['level' => 'warn', 'text' => __('cgrowth.s_flat')];
        }

        return $o;
    }

    /** The doctor must see the child now: severe and to admit, or a danger sign. */
    public static function urgent($v): bool
    {
        return ($v->status ?? null) === 'sam_c' || ! empty($v->danger);
    }

    /** The colour of the arm tape. */
    public static function tape(?int $mm): ?string
    {
        return $mm === null ? null : ($mm < 115 ? 'red' : ($mm < 125 ? 'yellow' : 'green'));
    }

    public static function age(Carbon $born, Carbon $at): int
    {
        return (int) $born->copy()->startOfDay()->diffInDays($at->copy()->startOfDay());
    }

    // ------------------------------------------------------------------ the form

    /** Reads the form: [values, refusal]. Weights typed in grams (100 and more) are read as grams. */
    public static function read(array $in, int $days): array
    {
        $v = [];
        $num = function ($k) use ($in) {
            $x = trim(str_replace(',', '.', (string) ($in[$k] ?? '')));

            return $x === '' ? null : (is_numeric($x) ? (float) $x : false);
        };
        foreach (['weight_kg', 'height_cm', 'muac_mm', 'head_cm', 'rutf'] as $k) {
            $x = $num($k);
            if ($x === false) {
                return [[], __('cgrowth.err_number', ['what' => __('cgrowth.f_'.$k)])];
            }
            if ($k === 'weight_kg' && $x !== null && $x >= 100) {
                $x = round($x / 1000, 2); // typed in grams
            }
            if ($k === 'muac_mm' && $x !== null && $x < 30) {
                $x = round($x * 10); // typed in cm
            }
            if ($x !== null && ($x < self::RANGE[$k][0] || $x > self::RANGE[$k][1])) {
                return [[], __('cgrowth.err_range', ['what' => __('cgrowth.f_'.$k), 'min' => self::RANGE[$k][0], 'max' => self::RANGE[$k][1]])];
            }
            $v[$k] = $x;
        }
        $v['muac_mm'] = $v['muac_mm'] !== null ? (int) round($v['muac_mm']) : null;
        $v['rutf'] = $v['rutf'] !== null ? (int) round($v['rutf']) : null;
        $v['lying'] = $v['height_cm'] !== null ? (isset($in['lying']) && $in['lying'] !== '' ? $in['lying'] === '1' : $days < self::LYING_UNTIL) : null;
        $v['oedema'] = in_array($in['oedema'] ?? null, self::OEDEMA, true) ? $in['oedema'] : null;
        $v['danger'] = array_values(array_intersect((array) ($in['danger'] ?? []), self::DANGER));
        $v['appetite'] = in_array($in['appetite'] ?? null, ['pass', 'fail'], true) ? $in['appetite'] : null;
        $feeds = $days < 183 ? self::FEEDING_YOUNG : ($days < 731 ? self::FEEDING_OLDER : []);
        $v['feeding'] = in_array($in['feeding'] ?? null, $feeds, true) ? $in['feeding'] : null;
        $v['vit_a'] = ! empty($in['vit_a']);
        $v['deworm'] = ! empty($in['deworm']);
        $v['plan'] = in_array($in['plan'] ?? null, self::PLANS, true) ? $in['plan'] : null;
        $v['note'] = mb_substr(trim((string) ($in['note'] ?? '')), 0, 255) ?: null;
        $v['next_due'] = null;
        if (trim((string) ($in['next_due'] ?? '')) !== '') {
            try {
                $v['next_due'] = Carbon::parse((string) $in['next_due'])->startOfDay();
            } catch (\Throwable $e) {
                return [[], __('cgrowth.err_date')];
            }
        }

        return [$v, null];
    }

    /** Why this weighing cannot be recorded, or null. */
    public static function refusal(Contact $c, array $v, Carbon $at): ?string
    {
        if (Registers::dead($c)) {
            return __('cgrowth.err_dead');
        }
        $born = Registers::born($c);
        $sex = Registers::sex($c);
        if (! $born || ! $sex) {
            return __('cgrowth.err_profile');
        }
        if ($at->gt(now()->addMinutes(2))) {
            return __('cgrowth.err_future');
        }
        if ($at->lt(now()->subDays(30))) {
            return __('cgrowth.err_old');
        }
        if ($at->copy()->startOfDay()->lt($born)) {
            return __('cgrowth.err_before_birth');
        }
        $days = self::age($born, $at);
        if ($days >= self::MAX_DAYS) {
            return __('cgrowth.err_over5');
        }
        if ($v['weight_kg'] === null && $v['height_cm'] === null && $v['muac_mm'] === null && $v['head_cm'] === null && $v['oedema'] === null) {
            return __('cgrowth.err_nothing');
        }
        if ($v['muac_mm'] !== null && $days < 183) {
            return __('cgrowth.err_muac_young');
        }
        if ($v['vit_a'] && $days < 183) {
            return __('cgrowth.err_vita_young');
        }
        if ($v['deworm'] && $days < 365) {
            return __('cgrowth.err_deworm_young');
        }
        if ($v['next_due'] && ($v['next_due']->lt($at->copy()->startOfDay()) || $v['next_due']->gt($at->copy()->addMonths(6)))) {
            return __('cgrowth.err_next');
        }
        if ($v['rutf']) {
            $z = self::scores($sex, $days, $v['weight_kg'], $v['height_cm'], $v['lying'], $v['head_cm'], $v['oedema']);
            if (! in_array($v['plan'] ?: self::suggest(self::status($v + $z + ['age_days' => $days])), ['otp', 'tsfp'], true)) {
                return __('cgrowth.err_rutf');
            }
        }

        return null;
    }

    /** "Have you checked?": a measure that cannot be right, a big jump, vitamin A or worms again too soon, less care than the protocol asks. */
    public static function unusual(Contact $c, array $v, Carbon $at): array
    {
        $born = Registers::born($c);
        $sex = Registers::sex($c);
        $days = self::age($born, $at);
        $z = self::scores($sex, $days, $v['weight_kg'], $v['height_cm'], $v['lying'], $v['head_cm'], $v['oedema']);
        $w = [];
        foreach (self::FLAGS as $k => [$lo, $hi]) {
            if ($z[$k] !== null && ($z[$k] < $lo || $z[$k] > $hi)) {
                $w[] = Unusual::warning('growth_'.$k, __('cgrowth.w_flag_'.$k, ['z' => number_format($z[$k], 1)]), true);
            }
        }
        $last = self::live(self::visits($c->business_id, $c->id))->filter(fn ($x) => $x->measured_at->lt($at))->last();
        if ($last && $v['weight_kg'] && $last->weight_kg && $last->measured_at->gt($at->copy()->subDays(60))) {
            $ch = ($v['weight_kg'] - $last->weight_kg) / $last->weight_kg;
            if (abs($ch) > 0.2) {
                $w[] = Unusual::warning('growth_jump', __('cgrowth.w_jump', ['before' => self::kg($last->weight_kg), 'date' => $last->measured_at->format('d/m/Y'), 'now' => self::kg($v['weight_kg'])]), true);
            }
        }
        if ($last && $v['height_cm'] && $last->height_cm && $v['height_cm'] < $last->height_cm - 1.5) {
            $w[] = Unusual::warning('growth_shorter', __('cgrowth.w_shorter', ['before' => $last->height_cm, 'now' => $v['height_cm']]), false);
        }
        if ($v['vit_a'] && ($l = self::lastGiven($c->business_id, $c->id, 'vit_a', $at)) && $l->gt($at->copy()->subMonths(4))) {
            $w[] = Unusual::warning('growth_vita', __('cgrowth.w_vita', ['date' => $l->format('d/m/Y')]), true);
        }
        if ($v['deworm'] && ($l = self::lastGiven($c->business_id, $c->id, 'deworm', $at)) && $l->gt($at->copy()->subMonths(4))) {
            $w[] = Unusual::warning('growth_deworm', __('cgrowth.w_deworm', ['date' => $l->format('d/m/Y')]), false);
        }
        $status = self::status($v + $z + ['age_days' => $days]);
        $want = self::suggest($status);
        $order = array_flip(self::PLANS);
        if ($v['plan'] && $order[$v['plan']] < $order[$want]) {
            $w[] = Unusual::warning('growth_plan', __('cgrowth.w_plan', ['status' => __('cgrowth.st_'.$status), 'plan' => __('cgrowth.p_'.$want)]), true);
        }

        return $w;
    }

    public static function kg($x): string
    {
        return rtrim(rtrim(number_format((float) $x, 2, '.', ''), '0'), '.').' kg';
    }

    // ------------------------------------------------------------------ the weighings of a child

    public static function visits($business_id, $contact_id)
    {
        return GrowthVisit::where('business_id', $business_id)->where('contact_id', $contact_id)->with(['recordedBy', 'struckBy'])->orderBy('measured_at')->orderBy('id')->get();
    }

    public static function live($visits)
    {
        return collect($visits)->whereNull('struck_at')->sortBy(fn ($v) => $v->measured_at->format('YmdHis').sprintf('%012d', $v->id))->values();
    }

    /** When vitamin A / deworming was last given (here, or vitamin A on the vaccination card). */
    public static function lastGiven($business_id, $contact_id, string $what, ?Carbon $before = null): ?Carbon
    {
        $at = GrowthVisit::where('business_id', $business_id)->where('contact_id', $contact_id)->whereNull('struck_at')->where($what, 1)
            ->when($before, fn ($q) => $q->where('measured_at', '<', $before))->max('measured_at');
        $at = $at ? Carbon::parse($at) : null;
        if ($what === 'vit_a' && Schema::hasTable('vaccinations')) {
            $vac = DB::table('vaccinations')->where('business_id', $business_id)->where('contact_id', $contact_id)->where('vaccine', 'vita')->whereNull('voided_at')
                ->when($before, fn ($q) => $q->where('given_on', '<', $before->toDateString()))->max('given_on');
            if ($vac && (! $at || Carbon::parse($vac)->gt($at))) {
                $at = Carbon::parse($vac);
            }
        }

        return $at;
    }

    /** Vitamin A / deworming: ['due' => bool, 'last' => Carbon|null, 'dose' => words] or null when not of the age. */
    public static function supplement(Contact $c, string $what, ?Carbon $on = null): ?array
    {
        $on = $on ?: now();
        $born = Registers::born($c);
        if (! $born) {
            return null;
        }
        $days = self::age($born, $on);
        if ($days >= self::MAX_DAYS || $days < ($what === 'vit_a' ? 183 : 365)) {
            return null;
        }
        $last = self::lastGiven($c->business_id, $c->id, $what);
        $dose = $what === 'vit_a' ? __($days < 365 ? 'cgrowth.dose_vita_6' : 'cgrowth.dose_vita_12') : __($days < 731 ? 'cgrowth.dose_worm_12' : 'cgrowth.dose_worm_24');

        return ['due' => ! $last || $last->lte($on->copy()->subMonths(6)->addDays(7)), 'last' => $last, 'dose' => $dose];
    }

    /** The weighing before $at (to see if the child grows): weighed at least 2 weeks before, in the last 4 months. */
    public static function before($live, Carbon $at): ?GrowthVisit
    {
        return collect($live)->filter(fn ($x) => $x->weight_kg && $x->measured_at->lte($at->copy()->subDays(14)) && $x->measured_at->gte($at->copy()->subMonths(4)))->last();
    }

    public static function trend(?float $kg, ?GrowthVisit $before): ?string
    {
        if (! $kg || ! $before) {
            return null;
        }
        $d = $kg - $before->weight_kg;

        return $d >= 0.1 ? 'up' : ($d <= -0.1 ? 'down' : 'flat');
    }

    /** The next weighing: the treatment's rhythm, else monthly until 2 years, every 3 months until 5. */
    public static function nextDue(?string $plan, int $days, Carbon $at, Carbon $born): ?Carbon
    {
        $d = $at->copy()->startOfDay();
        if ($plan === 'admit') {
            return null; // the ward follows the child; the next weighing is set at discharge
        }
        $next = ['otp' => $d->copy()->addDays(7), 'tsfp' => $d->copy()->addDays(14)][$plan] ?? ($days < 700 ? $d->copy()->addMonthNoOverflow() : $d->copy()->addMonthsNoOverflow(3));

        return $next && $next->lt($born->copy()->addDays(self::MAX_DAYS)) ? $next : null;
    }

    /** Records a weighing (values from read(), checked). */
    public static function record(Contact $c, array $v, int $user_id, Carbon $at, array $warnings = []): GrowthVisit
    {
        return DB::transaction(function () use ($c, $v, $user_id, $at, $warnings) {
            DB::table('contacts')->where('id', $c->id)->lockForUpdate()->first();
            $born = Registers::born($c);
            $sex = Registers::sex($c);
            $days = self::age($born, $at);
            $z = self::scores($sex, $days, $v['weight_kg'], $v['height_cm'], $v['lying'], $v['head_cm'], $v['oedema']);
            $status = self::status($v + $z + ['age_days' => $days]);
            $plan = $v['plan'] ?: ($status ? self::suggest($status) : null);
            $live = self::live(self::visits($c->business_id, $c->id))->filter(fn ($x) => $x->measured_at->lte($at));
            $trend = self::trend($v['weight_kg'], self::before($live, $at));
            $child = self::child($c->business_id, $c->id);
            // the treatment ends when this weighing and the one before are good
            $exit = null;
            $last = $live->last();
            if ($child && in_array($child->plan, ['otp', 'tsfp'], true) && $status === 'ok' && $last && $last->status === 'ok') {
                $exit = 'cured';
                $plan = 'counsel';
            }
            $next = $v['next_due'] ?: self::nextDue($plan, $days, $at, $born);

            $g = GrowthVisit::create(['business_id' => $c->business_id, 'contact_id' => $c->id, 'measured_at' => $at->copy()->second(0), 'age_days' => $days, 'sex' => $sex,
                'weight_kg' => $v['weight_kg'], 'height_cm' => $v['height_cm'], 'lying' => $v['lying'], 'muac_mm' => $v['muac_mm'], 'head_cm' => $v['head_cm'], 'oedema' => $v['oedema'],
                'waz' => $z['waz'], 'haz' => $z['haz'], 'whz' => $z['whz'], 'hcz' => $z['hcz'], 'status' => $status, 'trend' => $trend, 'feeding' => $v['feeding'],
                'appetite' => $v['appetite'], 'danger' => $v['danger'] ?: null, 'vit_a' => $v['vit_a'], 'deworm' => $v['deworm'], 'rutf' => $v['rutf'] ?: null,
                'plan' => $plan, 'exit' => $exit, 'next_due' => $next, 'warnings' => $warnings ? array_column($warnings, 'text') : null, 'note' => $v['note'], 'recorded_by' => $user_id]);
            self::refresh($c->business_id, $c->id);

            return $g;
        });
    }

    public static function child($business_id, $contact_id): ?GrowthChild
    {
        return GrowthChild::where('business_id', $business_id)->where('contact_id', $contact_id)->first();
    }

    /** Where the child stands, from the weighings still standing. */
    public static function refresh($business_id, $contact_id): ?GrowthChild
    {
        $live = self::live(GrowthVisit::where('business_id', $business_id)->where('contact_id', $contact_id)->get());
        $row = self::child($business_id, $contact_id);
        if ($live->isEmpty()) {
            if ($row) {
                $row->update(['last_at' => null, 'next_due' => null, 'status' => null, 'trend' => null, 'plan' => null, 'plan_since' => null, 'plan_weight' => null]);
            }

            return $row;
        }
        $last = $live->last();
        // the treatment: from the first weighing of the run of weighings with a treatment plan, unless it ended
        $plan = in_array($last->plan, ['otp', 'tsfp', 'admit'], true) ? $last->plan : null;
        $since = null;
        $w0 = null;
        if ($plan) {
            foreach ($live->reverse() as $x) {
                if (! in_array($x->plan, ['otp', 'tsfp', 'admit'], true)) {
                    break;
                }
                $since = $x->measured_at;
                $w0 = $x->weight_kg ?: $w0;
            }
        }
        $data = ['last_at' => $last->measured_at, 'next_due' => $last->next_due, 'status' => $last->status, 'trend' => $last->trend, 'plan' => $plan,
            'plan_since' => $since ? $since->toDateString() : null, 'plan_weight' => $w0];
        if ($row) {
            // weighed again after the follow-up was ended (written after it, or measured after it): followed again
            if ($row->ended_at && ($last->measured_at->gt($row->ended_at) || ($last->created_at && $last->created_at->gte($row->ended_at)))) {
                $data += ['end_reason' => null, 'end_note' => null, 'ended_by' => null, 'ended_at' => null];
            }
            $row->update($data);

            return $row;
        }

        return GrowthChild::create($data + ['business_id' => $business_id, 'contact_id' => $contact_id]);
    }

    /** Only the one who wrote it, with a reason. */
    public static function strikeRefusal(GrowthVisit $v, $user, string $why): ?string
    {
        if ($v->struck_at) {
            return __('cgrowth.err_struck');
        }
        if ((int) $v->recorded_by !== (int) optional($user)->id) {
            return __('cgrowth.err_strike_who');
        }
        if (mb_strlen(trim($why)) < 3) {
            return __('cgrowth.err_strike_why');
        }

        return null;
    }

    public static function strike(GrowthVisit $v, $user, string $why): void
    {
        DB::transaction(function () use ($v, $user, $why) {
            $v->update(['struck_at' => now(), 'struck_by' => $user->id, 'struck_reason' => mb_substr(trim($why), 0, 255)]);
            self::refresh($v->business_id, $v->contact_id);
        });
    }

    /** No more reminders (moved, followed elsewhere, died, other + a note). A refusal or null. */
    public static function end($business_id, $contact_id, string $reason, $note, $user_id): ?string
    {
        if (! in_array($reason, self::END, true)) {
            return __('cgrowth.err_end_reason');
        }
        $note = trim((string) $note);
        if ($reason === 'other' && mb_strlen($note) < 3) {
            return __('cgrowth.err_end_note');
        }
        $row = self::child($business_id, $contact_id);
        if (! $row) {
            return __('cgrowth.err_end_none');
        }
        $row->update(['end_reason' => $reason, 'end_note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'ended_by' => $user_id, 'ended_at' => now()]);

        return null;
    }

    /** After saving: what to tell the mother (the feeding advice of the age) and the nurse (what the status asks). */
    public static function advice(GrowthVisit $g): string
    {
        $o = [];
        if ($g->exit === 'cured') {
            $o[] = __('cgrowth.adv_cured');
        } elseif ($g->status && $g->status !== 'ok') {
            $o[] = __('cgrowth.adv_'.$g->status);
        }
        if (! empty($g->danger)) {
            $o[] = __('cgrowth.adv_danger');
        }
        if ($g->trend === 'down' || $g->trend === 'flat') {
            $o[] = __('cgrowth.adv_falter');
        }
        $o[] = __($g->age_days < 183 ? 'cgrowth.feed_0' : ($g->age_days < 274 ? 'cgrowth.feed_6' : ($g->age_days < 731 ? 'cgrowth.feed_9' : 'cgrowth.feed_24')));

        return implode(' ', $o);
    }

    // ------------------------------------------------------------------ the chart

    /**
     * The points of a chart: [['x' => months|cm, 'y', 'at' => Carbon, 'what' => birth|here|vaccine]], from the weighings,
     * the birth weight of a baby born here and the weights written at a vaccination.
     */
    public static function points(Contact $c, $live, string $ind): array
    {
        $born = Registers::born($c);
        if (! $born) {
            return [];
        }
        $p = [];
        $days = [];
        foreach ($live as $v) {
            $d = $v->measured_at->toDateString();
            if ($ind === 'wfa' && $v->weight_kg && ! ($v->oedema && $v->oedema !== '0')) {
                $p[] = ['x' => self::months($v->age_days), 'y' => $v->weight_kg, 'at' => $v->measured_at, 'what' => 'here'];
                $days[$d] = true;
            } elseif ($ind === 'hfa' && $v->height_cm) {
                $p[] = ['x' => self::months($v->age_days), 'y' => self::lengthUsed($v->height_cm, $v->lying, $v->age_days) , 'at' => $v->measured_at, 'what' => 'here'];
            } elseif ($ind === 'wfh' && $v->height_cm && $v->weight_kg && ! ($v->oedema && $v->oedema !== '0')) {
                $p[] = ['x' => self::lengthUsed($v->height_cm, $v->lying, $v->age_days), 'y' => $v->weight_kg, 'at' => $v->measured_at, 'what' => 'here'];
            } elseif ($ind === 'hcfa' && $v->head_cm) {
                $p[] = ['x' => self::months($v->age_days), 'y' => $v->head_cm, 'at' => $v->measured_at, 'what' => 'here'];
            }
        }
        if ($ind === 'wfa') {
            $bw = DB::table('delivery_records')->where('business_id', $c->business_id)->where('baby_contact_id', $c->id)->whereNull('deleted_at')->value('baby_weight');
            if ($bw && ! isset($days[$born->toDateString()])) {
                $p[] = ['x' => 0, 'y' => (float) $bw, 'at' => $born, 'what' => 'birth'];
            }
            if (Schema::hasTable('vaccinations')) {
                foreach (DB::table('vaccinations')->where('business_id', $c->business_id)->where('contact_id', $c->id)->whereNull('voided_at')->whereNotNull('weight')->get(['given_on', 'weight']) as $x) {
                    $on = Carbon::parse($x->given_on);
                    $dd = self::age($born, $on);
                    if (! isset($days[$on->toDateString()]) && $dd < self::MAX_DAYS && $x->weight > 0) {
                        $p[] = ['x' => self::months($dd), 'y' => (float) $x->weight, 'at' => $on, 'what' => 'vaccine'];
                        $days[$on->toDateString()] = true;
                    }
                }
            }
        }
        usort($p, fn ($a, $b) => $a['x'] <=> $b['x']);

        return $p;
    }

    /** The lines of the chart: [z => [[x, y], ...]] for -3, -2, 0, 2, 3 over [x0, x1]. */
    public static function curves(string $ind, string $sex, float $x0, float $x1): array
    {
        $table = $ind === 'hfa' ? null : $ind;
        $o = [];
        foreach ([-3, -2, 0, 2, 3] as $z) {
            $o[$z] = [];
            $steps = 60;
            for ($i = 0; $i <= $steps; $i++) {
                $x = $x0 + ($x1 - $x0) * $i / $steps;
                $t = $table ? self::lms($table, $sex, $x) : (self::lms($x * 30.4375 < self::LYING_UNTIL ? 'lhfa' : 'hfa', $sex, $x) ?? self::lms('lhfa', $sex, $x));
                if ($t) {
                    $o[$z][] = [$x, self::at($t, $z)];
                }
            }
        }

        return $o;
    }

    // ------------------------------------------------------------------ the board

    /**
     * urgent: sent to the doctor or to be admitted (last 3 days); treat: in treatment for malnutrition (late first);
     * falter: not growing (down, or flat twice); late: the weighing date passed; soon: in the coming week; today: weighed
     * today; vaccinated: under five, vaccinated today but not weighed.
     */
    public static function board($business_id): array
    {
        $o = ['urgent' => [], 'treat' => [], 'falter' => [], 'late' => [], 'soon' => [], 'today' => collect(), 'vaccinated' => collect()];
        $five = today()->subDays(self::MAX_DAYS)->toDateString();
        $kids = GrowthChild::where('growth_children.business_id', $business_id)->whereNull('growth_children.ended_at')
            ->join('patient_details as pd', 'pd.contact_id', '=', 'growth_children.contact_id')->whereNull('pd.deceased_at')->where('pd.date_of_birth', '>', $five)
            ->select('growth_children.*')->with('contact.patientDetails')->get();
        $recent = GrowthVisit::where('business_id', $business_id)->whereNull('struck_at')->where('measured_at', '>=', now()->subDays(120))->orderBy('measured_at')->orderBy('id')->get()->groupBy('contact_id');
        foreach ($kids as $k) {
            if (! $k->contact) {
                continue;
            }
            $vs = $recent[$k->contact_id] ?? collect();
            $last = $vs->last();
            $x = (object) ['child' => $k, 'contact' => $k->contact, 'last' => $last, 'days' => $k->next_due ? (int) today()->diffInDays($k->next_due, false) : null];
            if ($last && $last->measured_at->gte(now()->subDays(3)) && self::urgent($last)) {
                $o['urgent'][] = $x;

                continue;
            }
            if (in_array($k->plan, ['otp', 'tsfp'], true)) {
                $o['treat'][] = $x;

                continue;
            }
            if ($k->plan === 'admit') {
                if ($last && $last->measured_at->gte(now()->subDays(14))) {
                    $o['urgent'][] = $x;
                }

                continue;
            }
            $two = $vs->whereNotNull('trend')->take(-2);
            if ($last && $last->measured_at->gte(now()->subDays(90)) && ($last->trend === 'down' || ($two->count() === 2 && $two->every(fn ($v) => $v->trend !== 'up')))) {
                $o['falter'][] = $x; // shown once: its card has the date and the call buttons

                continue;
            }
            if ($x->days !== null && $x->days < 0 && $x->days >= -60) {
                $o['late'][] = $x;
            } elseif ($x->days !== null && $x->days >= 0 && $x->days <= 7) {
                $o['soon'][] = $x;
            }
        }
        usort($o['treat'], fn ($a, $b) => ($a->days ?? 999) <=> ($b->days ?? 999));
        usort($o['late'], fn ($a, $b) => $a->days <=> $b->days);
        usort($o['soon'], fn ($a, $b) => $a->days <=> $b->days);
        $o['today'] = GrowthVisit::where('business_id', $business_id)->whereNull('struck_at')->where('measured_at', '>=', today())->with('contact')->orderByDesc('measured_at')->get();
        if (Schema::hasTable('vaccinations')) {
            $weighed = $o['today']->pluck('contact_id')->all();
            $o['vaccinated'] = Contact::whereIn('contacts.id', DB::table('vaccinations')->where('business_id', $business_id)->whereNull('voided_at')->where('given_on', today()->toDateString())->select('contact_id'))
                ->join('patient_details as pd', 'pd.contact_id', '=', 'contacts.id')->where('pd.date_of_birth', '>', $five)->whereNotIn('contacts.id', $weighed ?: [0])
                ->select('contacts.*')->with('patientDetails')->orderBy('contacts.name')->limit(40)->get();
        }

        return $o;
    }

    /** For the nurse's bubble: children in treatment late for their visit. */
    public static function forNurse($business_id): array
    {
        $late = array_filter(self::board($business_id)['treat'], fn ($x) => $x->days !== null && $x->days < 0);
        if (! $late) {
            return [];
        }

        return [['key' => 'grwlate', 'count' => count($late), 'names' => implode(', ', array_slice(array_map(fn ($x) => $x->contact->name, $late), 0, 3)), 'url' => url('child-growth').'#gr_treat']];
    }

    /** For the doctor: children found severely malnourished to admit, or with a danger sign, in the last day. */
    public static function forDoctor($business_id, $user_id, $seen): array
    {
        if (! self::ready()) {
            return [];
        }
        $out = [];
        $rows = GrowthVisit::where('business_id', $business_id)->whereNull('struck_at')->where('measured_at', '>=', now()->subHours(24))
            ->where(fn ($q) => $q->where('status', 'sam_c')->orWhereNotNull('danger'))->with('contact')->orderByDesc('measured_at')->limit(20)->get();
        foreach ($rows as $g) {
            $key = 'grw'.$g->id;
            if (isset($seen[$key]) || ! self::urgent($g)) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => 'growth', 'urgent' => true, 'icon' => 'fa-child',
                'title' => __('cgrowth.al_title', ['name' => optional($g->contact)->name]),
                'sub' => implode(' · ', array_filter([collect(self::signs($g))->where('level', 'danger')->pluck('text')->first(), $g->muac_mm ? __('cgrowth.f_muac_mm').' '.$g->muac_mm.' mm' : null, $g->measured_at->format('H:i')]))];
        }

        return $out;
    }

    public static function openUrl($business_id, string $key): ?string
    {
        if (! preg_match('/^grw(\d+)$/', $key, $m)) {
            return null;
        }
        $g = GrowthVisit::where('business_id', $business_id)->find((int) $m[1]);

        return $g ? url('child-growth/child/'.$g->contact_id).'#gv'.$g->id : null;
    }

    /** The reminder to the family. */
    public static function message(Contact $c, Carbon $date, ?string $place): string
    {
        $key = $date->copy()->startOfDay()->lt(today()) ? 'cgrowth.wa_text_late' : 'cgrowth.wa_text';

        return __($key, ['name' => $c->name, 'date' => $date->format('d/m/Y'), 'place' => $place ?: '']);
    }

    // ------------------------------------------------------------------ the month's figures

    public static function monthly($business_id, $from, $to): array
    {
        $o = ['weighed' => 0, 'w_0_11' => 0, 'w_12_23' => 0, 'w_24_59' => 0, 'under2' => 0, 'under3' => 0, 'stunted' => 0, 'mam' => 0, 'sam' => 0,
            'otp_new' => 0, 'tsfp_new' => 0, 'admit' => 0, 'cured' => 0, 'vita_6' => 0, 'vita_12' => 0, 'deworm' => 0, 'ebf' => 0, 'ebf_of' => 0, 'falter' => 0];
        if (! self::ready()) {
            return $o;
        }
        $vs = GrowthVisit::where('business_id', $business_id)->whereNull('struck_at')->whereBetween('measured_at', [$from, $to])->orderBy('measured_at')->orderBy('id')->get();
        $lastOf = $vs->groupBy('contact_id')->map(fn ($l) => $l->last());
        foreach ($lastOf as $v) {
            if ($v->weight_kg) {
                $o['weighed']++;
                $o[$v->age_days < 365 ? 'w_0_11' : ($v->age_days < 731 ? 'w_12_23' : 'w_24_59')]++;
            }
            if ($v->waz !== null && $v->waz < -2) {
                $o['under2']++;
                if ($v->waz < -3) {
                    $o['under3']++;
                }
            }
            if ($v->haz !== null && $v->haz < -2) {
                $o['stunted']++;
            }
            if ($v->status === 'mam') {
                $o['mam']++;
            } elseif (in_array($v->status, ['sam', 'sam_c'], true)) {
                $o['sam']++;
            }
            if (in_array($v->trend, ['down', 'flat'], true)) {
                $o['falter']++;
            }
            if ($v->age_days < 183 && $v->feeding) {
                $o['ebf_of']++;
                if ($v->feeding === 'exclusive') {
                    $o['ebf']++;
                }
            }
        }
        // a treatment begun this month: the first weighing of a run with the plan
        foreach ($vs as $v) {
            if (in_array($v->plan, ['otp', 'tsfp', 'admit'], true)) {
                $prev = GrowthVisit::where('business_id', $business_id)->where('contact_id', $v->contact_id)->whereNull('struck_at')
                    ->where(fn ($q) => $q->where('measured_at', '<', $v->measured_at)->orWhere(fn ($w) => $w->where('measured_at', $v->measured_at)->where('id', '<', $v->id)))
                    ->orderByDesc('measured_at')->orderByDesc('id')->first();
                if (! $prev || $prev->plan !== $v->plan) {
                    $o[['otp' => 'otp_new', 'tsfp' => 'tsfp_new', 'admit' => 'admit'][$v->plan]]++;
                }
            }
            if ($v->exit === 'cured') {
                $o['cured']++;
            }
            if ($v->vit_a) {
                $o[$v->age_days < 365 ? 'vita_6' : 'vita_12']++;
            }
            if ($v->deworm) {
                $o['deworm']++;
            }
        }

        return $o;
    }
}
