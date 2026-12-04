<?php

namespace App\EdutrustPay\Indicators;

use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The month-end of the health indicators, following the Ministry's RMA timetable:
 *   - each service fills its own section(s) of last month's report and says it is done   (by the 2nd)
 *   - the data manager looks the month over                                                 (by the 3rd)
 *   - the head of the facility confirms                                                    (by the 4th)
 *   - the report reaches the diocesan console                                               (by the 5th)
 *
 * Who fills what: the hospital's administrator gives each section to one or more roles. A person whose role has a
 * section (and who does not manage the indicators) sees and saves only those sections; managers see everything.
 * A section is "done" when its service says so; changing one of its lines afterwards opens it again.
 */
class Workflow
{
    const MANAGE = 'manage';

    const FILL = 'fill';

    /** A section's key: its English title (stable in a list), or "" for lines without a section. */
    public static function sectionOf(array $ind): string
    {
        return (string) ($ind['section_en'] ?? '');
    }

    /** The Ministry's days of the following month: services, confirmation, due (config edutrustpay.indicator_days). */
    public static function days(): array
    {
        return array_merge(['services' => 2, 'review' => 3, 'confirm' => 4, 'due' => 5], (array) config('edutrustpay.indicator_days', []));
    }

    /** The date (Y-m-d) of a step for a month's report. */
    public static function dateOf(string $period, string $step): string
    {
        return Carbon::createFromFormat('!Y-m', $period)->addMonthNoOverflow()->day(self::days()[$step])->toDateString();
    }

    /** "manage" (may see and confirm everything), "fill" (only the sections given to his roles), or null. */
    public static function access($user, int $bid): ?string
    {
        if (! $user) {
            return null;
        }
        if ($user->can('superadmin') || $user->can('health_indicators.manage') || $user->can('edutrustpay.manage') || $user->hasRole('Admin#'.$bid)) {
            return self::MANAGE;
        }

        return self::mySections($user, $bid) ? self::FILL : null;
    }

    /** The sections given to this user's roles: [dataset => [section, ...]]. */
    public static function mySections($user, int $bid): array
    {
        if (! $user || ! Schema::hasTable('health_indicator_assignments')) {
            return [];
        }
        $roles = $user->roles()->pluck('id')->all();
        if (! $roles) {
            return [];
        }
        $out = [];
        foreach (DB::table('health_indicator_assignments')->where('business_id', $bid)->whereIn('role_id', $roles)->get(['dataset', 'section']) as $a) {
            $out[$a->dataset][] = $a->section;
        }

        return array_map(fn ($s) => array_values(array_unique($s)), $out);
    }

    /** Roles per section: [dataset => [section => [role_id, ...]]]. */
    public static function assignments(int $bid): array
    {
        $out = [];
        foreach (DB::table('health_indicator_assignments')->where('business_id', $bid)->get(['dataset', 'section', 'role_id']) as $a) {
            $out[$a->dataset][$a->section][] = (int) $a->role_id;
        }

        return $out;
    }

    /** Only the lines of the given sections (a service's view). */
    public static function onlySections(array $dataset, array $sections): array
    {
        $dataset['indicators'] = array_values(array_filter($dataset['indicators'], fn ($i) => in_array(self::sectionOf($i), $sections, true)));

        return $dataset;
    }

    public static function markDone(int $bid, string $period, string $dataset, string $section, int $userId): void
    {
        DB::table('health_indicator_section_done')->updateOrInsert(
            ['business_id' => $bid, 'period' => $period, 'dataset' => $dataset, 'section' => $section],
            ['done_by' => $userId, 'done_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );
        self::forget($bid, $period);
    }

    public static function reopen(int $bid, string $period, string $dataset, array $sections): void
    {
        if ($sections) {
            DB::table('health_indicator_section_done')->where(['business_id' => $bid, 'period' => $period, 'dataset' => $dataset])->whereIn('section', $sections)->delete();
        }
        self::forget($bid, $period);
    }

    public static function forget(int $bid, string $period): void
    {
        Cache::forget(self::cacheKey($bid, $period));
    }

    private static function cacheKey(int $bid, string $period): string
    {
        return 'hi_month_'.$bid.'_'.$period;
    }

    /**
     * Where a month stands, per report and section (cached 10 minutes; cleared when anything is saved):
     * [dataset => ['code', 'name_en', 'name_fr', 'confirmed' => ?{at, by, changed}, 'lines', 'to_type', 'sections' =>
     *   [section => ['section_en', 'section_fr', 'lines', 'auto', 'to_type', 'done' => ?{by, at}, 'roles' => [ids]]]]]
     */
    public static function summary(int $bid, string $period): array
    {
        $cat = Catalogue::forBusiness($bid);
        if (! $cat) {
            return [];
        }

        return Cache::remember(self::cacheKey($bid, $period), 600, function () use ($bid, $period, $cat) {
            $assign = self::assignments($bid);
            $done = DB::table('health_indicator_section_done')->where('business_id', $bid)->where('period', $period)->get()
                ->groupBy('dataset')->map(fn ($g) => $g->keyBy('section'));
            $out = [];
            foreach ($cat['datasets'] as $d) {
                $m = Month::build($bid, $period, $d);
                $secs = [];
                foreach ($m['rows'] as $row) {
                    $ind = $row['indicator'];
                    $res = $row['result'];
                    $s = self::sectionOf($ind);
                    $secs[$s] ??= ['section_en' => $ind['section_en'] ?? '', 'section_fr' => $ind['section_fr'] ?? '', 'lines' => 0, 'auto' => 0, 'to_type' => 0,
                        'to_match' => 0, 'done' => null, 'roles' => $assign[$d['code']][$s] ?? []];
                    $secs[$s]['lines']++;
                    if ($res['mode'] === 'auto') {
                        $secs[$s]['auto']++;
                    } elseif ($res['value'] === null && empty(optional($res['entered'])->reason)) {
                        $secs[$s]['to_type']++;
                        // counted by itself once the hospital matches its tests, medicines, accounts or roles
                        if (str_starts_with((string) $res['hint'], 'map_')) {
                            $secs[$s]['to_match']++;
                        }
                    }
                }
                foreach ($secs as $s => &$sec) {
                    $x = $done[$d['code']][$s] ?? null;
                    $sec['done'] = $x ? ['by' => (int) $x->done_by, 'at' => (string) $x->done_at] : null;
                }
                unset($sec);
                $c = $m['confirmation'];
                $out[$d['code']] = ['code' => $d['code'], 'name_en' => $d['name_en'], 'name_fr' => $d['name_fr'],
                    'confirmed' => $c ? ['at' => (string) $c->confirmed_at, 'by' => (int) $c->confirmed_by, 'changed' => $m['changed']] : null,
                    'lines' => count($m['rows']), 'to_type' => array_sum(array_column($secs, 'to_type')), 'sections' => $secs];
            }

            return $out;
        });
    }

    /** The summary's shape from stored facts only (no counting): to_type is null = not known here. */
    public static function lightSummary(int $bid, string $period): array
    {
        $cat = Catalogue::forBusiness($bid);
        if (! $cat) {
            return [];
        }
        $assign = self::assignments($bid);
        $done = DB::table('health_indicator_section_done')->where('business_id', $bid)->where('period', $period)->get()
            ->groupBy('dataset')->map(fn ($g) => $g->keyBy('section'));
        $conf = DB::table('health_indicator_confirmations')->where('business_id', $bid)->where('period', $period)->get()->keyBy('dataset');
        $out = [];
        foreach ($cat['datasets'] as $d) {
            $secs = [];
            foreach (Catalogue::dueIndicators($d, $period) as $ind) {
                $s = self::sectionOf($ind);
                $secs[$s] ??= ['section_en' => $ind['section_en'] ?? '', 'section_fr' => $ind['section_fr'] ?? '', 'lines' => 0, 'auto' => null, 'to_type' => null,
                    'to_match' => null, 'done' => null, 'roles' => $assign[$d['code']][$s] ?? []];
                $secs[$s]['lines']++;
            }
            foreach ($secs as $s => &$sec) {
                $x = $done[$d['code']][$s] ?? null;
                $sec['done'] = $x ? ['by' => (int) $x->done_by, 'at' => (string) $x->done_at] : null;
            }
            unset($sec);
            $c = $conf[$d['code']] ?? null;
            $out[$d['code']] = ['code' => $d['code'], 'name_en' => $d['name_en'], 'name_fr' => $d['name_fr'],
                'confirmed' => $c ? ['at' => (string) $c->confirmed_at, 'by' => (int) $c->confirmed_by, 'changed' => false] : null,
                'lines' => array_sum(array_column($secs, 'lines')), 'to_type' => null, 'sections' => $secs];
        }

        return $out;
    }

    /**
     * Reminders for the activity bubble, for last month's report, from the 1st until it is confirmed (up to the 10th):
     * a service: its sections not done yet; a manager: how the month stands and the date to confirm.
     */
    public static function reminders($user, int $bid, bool $quick = false): array
    {
        if (! $user || ! Schema::hasTable('health_indicator_catalogues') || ! DB::table('health_indicator_catalogues')->where('business_id', $bid)->exists()) {
            return [];
        }
        $access = self::access($user, $bid);
        if (! $access || now()->day > 10) {
            return [];
        }
        $period = now()->subMonthNoOverflow()->format('Y-m');
        // never counts the month here (the bubble asks every few seconds): the full summary when someone has opened
        // the report lately, else only what is stored (who fills what, what is done, what is confirmed)
        $sum = Cache::get(self::cacheKey($bid, $period)) ?? self::lightSummary($bid, $period);
        if (! $sum) {
            return [];
        }
        $fr = app()->getLocale() === 'fr';
        $month = ucfirst(Carbon::createFromFormat('!Y-m', $period)->locale(app()->getLocale())->isoFormat('MMMM'));
        $date = fn ($step) => Carbon::parse(self::dateOf($period, $step))->locale(app()->getLocale())->isoFormat('D MMM');
        $late = fn ($step) => now()->toDateString() > self::dateOf($period, $step);
        $base = url('health-indicators');
        $items = [];
        $add = function ($key, $title, $sub, $url, $urgent) use (&$items) {
            $items[] = ['key' => 'hi_'.$key, 'kind' => 'remind', 'group' => $urgent ? 'now' : 'remind', 'icon' => 'fa-chart-column',
                'color' => $urgent ? '#d92d20' : '#0e7490', 'title' => $title, 'sub' => $sub, 'action' => 'link', 'url' => $url,
                'label' => __('hindicators.r_open'), 'snooze' => ! $urgent];
        };

        if ($access === self::FILL) {
            foreach (self::mySections($user, $bid) as $ds => $sections) {
                if (empty($sum[$ds]) || $sum[$ds]['confirmed']) {
                    continue;
                }
                foreach ($sections as $s) {
                    $sec = $sum[$ds]['sections'][$s] ?? null;
                    if (! $sec || $sec['done']) {
                        continue;
                    }
                    $name = ($fr ? ($sec['section_fr'] ?: $sec['section_en']) : $sec['section_en']) ?: ($fr ? $sum[$ds]['name_fr'] : $sum[$ds]['name_en']);
                    $add('s_'.md5($ds.'|'.$s), __('hindicators.r_section_t', ['section' => $name, 'month' => $month]),
                        $sec['to_type'] === null ? __('hindicators.r_section_open', ['date' => $date('services')])
                            : ($sec['to_type'] ? trans_choice('hindicators.r_section_left', $sec['to_type'], ['n' => $sec['to_type'], 'date' => $date('services')])
                            : __('hindicators.r_section_check', ['date' => $date('services')])),
                        $base.'?'.http_build_query(['period' => $period, 'dataset' => $ds]).'#hi_s_'.md5($s), $late('services'));
                }
            }

            return $items;
        }

        $open = array_filter($sum, fn ($d) => ! $d['confirmed']);
        if (! $open) {
            return [];
        }
        $secs = 0;
        $secsDone = 0;
        $left = 0;
        $known = true;
        foreach ($open as $d) {
            foreach ($d['sections'] as $s) {
                $secs++;
                $known = $known && $s['to_type'] !== null;
                $secsDone += $s['done'] || $s['to_type'] === 0 ? 1 : 0;
                $left += (int) $s['to_type'];
            }
        }
        $add('month', __('hindicators.r_month_t', ['month' => $month, 'n' => count($open)]),
            $known ? __('hindicators.r_month_s', ['done' => $secsDone, 'total' => $secs, 'left' => $left, 'date' => $date('confirm')])
                : __('hindicators.r_month_s_light', ['done' => $secsDone, 'total' => $secs, 'date' => $date('confirm')]),
            url('health-indicators/month').'?period='.$period, $late('confirm'));

        return $items;
    }
}
