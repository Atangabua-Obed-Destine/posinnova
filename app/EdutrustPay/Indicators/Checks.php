<?php

namespace App\EdutrustPay\Indicators;

use App\Utils\Unusual;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova (safety checks, step 2): what looks unusual in a month's report to the diocese, worked out before it
 * is confirmed (App\Utils\Unusual shows it and keeps the answer):
 *  - serious: a line that is part of another is bigger than it (ANC1 above all antenatal visits, caesareans above
 *    deliveries, positive tests above tests done...), or two lines that count the same thing differ;
 *  - serious: the month was already sent to the diocese and the figures changed: confirming sends a correction;
 *  - lines with no figure (they are reported as "not recorded");
 *  - a figure far from the months before (ten times more, or nothing where there were many);
 *  - a product matched to two tracer-medicine lines (its stock counted in both).
 * The "part of" pairs are found from the rules themselves (same kind, the part narrower), so they hold for any
 * list the console serves; checks between lines typed by hand need the console's own rules (a later contract).
 */
class Checks
{
    /** Options whose value "all"/"any" covers every narrower value. */
    const WIDE = ['visit' => 'all', 'type' => 'all', 'group' => 'all', 'result' => 'any', 'case' => 'all'];

    /** Options that may only narrow (a line without one covers every value of it). */
    const NARROWING = ['before_weeks', 'from_weeks', 'bp_high', 'species', 'value_below', 'value_at_least', 'neonatal_window',
        'who', 'discipline_tag', 'dose', 'free'];

    /** Lines of different kinds where one is part of the other: [part kind, whole kind]. */
    const CROSS = [['low_birth_weight', 'live_births']];

    /** @return array<int, array> warnings (Unusual::warning) */
    public static function forConfirm(int $bid, string $period, array $dataset, array $month): array
    {
        $fr = app()->getLocale() === 'fr';
        $name = fn ($ind) => ($fr ? ($ind['name_fr'] ?? null) : null) ?: ($ind['name_en'] ?? $ind['code']);
        $values = $month['values'];
        $byCode = [];
        foreach ($month['rows'] as $row) {
            $byCode[$row['indicator']['code']] = $row['indicator'];
        }
        $out = [];

        // a part bigger than its whole
        foreach (self::pairs(array_values($byCode)) as [$part, $whole, $same]) {
            $pv = $values[$part['code']]['value'] ?? null;
            $wv = $values[$whole['code']]['value'] ?? null;
            if (! is_numeric($pv) || ! is_numeric($wv)) {
                continue;
            }
            if ($same && (float) $pv != (float) $wv) {
                $out[] = Unusual::warning('same:'.$part['code'].':'.$whole['code'], __('hindicators.w_same', [
                    'a' => $name($part), 'av' => self::fmt($pv), 'b' => $name($whole), 'bv' => self::fmt($wv)]), true);
            } elseif (! $same && (float) $pv > (float) $wv + 0.0001) {
                $out[] = Unusual::warning('part:'.$part['code'].':'.$whole['code'], __('hindicators.w_part', [
                    'part' => $name($part), 'pv' => self::fmt($pv), 'whole' => $name($whole), 'wv' => self::fmt($wv)]), true);
            } elseif (! $same) {
                // the same check cell by cell, when both are split the same way
                $pb = $values[$part['code']]['by'] ?? null;
                $wb = $values[$whole['code']]['by'] ?? null;
                if (is_array($pb) && is_array($wb) && array_keys($pb) == array_keys($wb)) {
                    foreach ($pb as $cell => $n) {
                        if ((float) $n > (float) ($wb[$cell] ?? 0) + 0.0001) {
                            $out[] = Unusual::warning('part:'.$part['code'].':'.$whole['code'].':'.$cell, __('hindicators.w_part_cell', [
                                'part' => $name($part), 'whole' => $name($whole), 'cell' => self::cellLabel($part, $cell), 'pv' => self::fmt($n), 'wv' => self::fmt($wb[$cell] ?? 0)]), true);
                            break;
                        }
                    }
                }
            }
        }

        // already sent: confirming changed figures sends a correction
        $conf = $month['confirmation'];
        if ($conf && $month['changed']) {
            $sent = DB::table('edutrustpay_outbox')->where('business_id', $bid)->where('kind', 'report')->where('period', $period)
                ->where('status', 'delivered')->where('delivered_at', '>=', $conf->confirmed_at)
                ->where('payload', 'like', '%"'.$dataset['code'].'"%')->orderByDesc('sequence')->first();
            if ($sent) {
                $out[] = Unusual::warning('restate:'.$sent->sequence, __('hindicators.w_restate', [
                    'date' => \Carbon\Carbon::parse($sent->delivered_at)->format('d/m/Y'), 'next' => $sent->sequence + 1]), true);
            }
        }

        // lines with no figure
        if ($month['missing'] > 0) {
            $names = [];
            foreach ($month['rows'] as $row) {
                if (($values[$row['indicator']['code']]['value'] ?? null) === null && count($names) < 3) {
                    $names[] = $row['indicator']['code'];
                }
            }
            $out[] = Unusual::warning('missing:'.$month['missing'], trans_choice('hindicators.w_missing', $month['missing'], [
                'n' => $month['missing'], 'codes' => implode(', ', $names).($month['missing'] > 3 ? '…' : '')]));
        }

        // far from the months before
        $jumps = self::jumps($bid, $period, $dataset['code'], $values, $byCode, $name);
        foreach (array_slice($jumps, 0, 4) as $w) {
            $out[] = $w;
        }
        if (count($jumps) > 4) {
            $out[] = Unusual::warning('jumps_more', __('hindicators.w_jumps_more', ['n' => count($jumps) - 4]));
        }

        // a product counted in two tracer lines
        foreach (self::doubleTracers($bid, array_values($byCode), $name) as $w) {
            $out[] = $w;
        }

        return $out;
    }

    /**
     * [part, whole, same] for the lines of a list: same kind, the part's rule narrower than the whole's (or
     * the same rule twice: then they must be equal).
     */
    public static function pairs(array $indicators): array
    {
        $out = [];
        $ruled = array_values(array_filter($indicators, fn ($i) => ! empty($i['rule']['kind']) && ! in_array($i['rule']['kind'], ['none', 'sum'], true)));
        foreach ($ruled as $a) {
            foreach ($ruled as $b) {
                if ($a['code'] === $b['code'] || ($a['frequency'] ?? 'monthly') !== ($b['frequency'] ?? 'monthly')) {
                    continue;
                }
                $ka = $a['rule']['kind'];
                $kb = $b['rule']['kind'];
                if ($ka !== $kb) {
                    if (in_array([$ka, $kb], self::CROSS, true) && count($a['rule']) <= 2 && count($b['rule']) <= 2) {
                        $out[] = [$a, $b, false]; // $a part of $b
                    }
                    continue;
                }
                $rel = self::narrower($a['rule'], $b['rule']);
                if ($rel === 'same' && strcmp($a['code'], $b['code']) < 0) {
                    $out[] = [$a, $b, true];
                } elseif ($rel === 'narrower') {
                    $out[] = [$a, $b, false];
                }
            }
        }

        return $out;
    }

    /** 'same', 'narrower' ($a part of $b) or null. */
    private static function narrower(array $a, array $b): ?string
    {
        unset($a['rule_version'], $b['rule_version']);
        $narrowed = false;
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            $va = $a[$k] ?? null;
            $vb = $b[$k] ?? null;
            if ($va == $vb) {
                continue;
            }
            if (isset(self::WIDE[$k]) && $vb === self::WIDE[$k] && $va !== null) {
                $narrowed = true; // the whole counts all, the part one value
                continue;
            }
            if (in_array($k, self::NARROWING, true) && $vb === null && $va !== null) {
                $narrowed = true; // only the part has this filter
                continue;
            }

            return null;
        }

        return $narrowed ? 'narrower' : 'same';
    }

    /** Figures far from the average of the confirmed months before (at least two of the three). */
    private static function jumps(int $bid, string $period, string $dataset, array $values, array $byCode, callable $name): array
    {
        $before = [];
        for ($i = 1; $i <= 3; $i++) {
            $before[] = \Carbon\Carbon::createFromFormat('Y-m-d', $period.'-01')->subMonthsNoOverflow($i)->format('Y-m');
        }
        $past = DB::table('health_indicator_confirmations')->where('business_id', $bid)->where('dataset', $dataset)
            ->whereIn('period', $before)->pluck('values_json')->map(fn ($j) => json_decode($j, true) ?: [])->all();
        if (count($past) < 2) {
            return [];
        }
        $out = [];
        foreach ($values as $code => $v) {
            $ind = $byCode[$code] ?? null;
            if (! $ind || ($ind['value_type'] ?? '') !== 'integer' || ! is_numeric($v['value'] ?? null)) {
                continue;
            }
            $prev = array_values(array_filter(array_map(fn ($m) => $m[$code]['value'] ?? null, $past), 'is_numeric'));
            if (count($prev) < 2) {
                continue;
            }
            $avg = array_sum($prev) / count($prev);
            $now = (float) $v['value'];
            if (($now >= 10 * max($avg, 1) && $now - $avg >= 20) || ($avg >= 20 && $now == 0)) {
                $out[] = Unusual::warning('jump:'.$code, __('hindicators.w_jump', ['line' => $name($ind), 'now' => self::fmt($now), 'avg' => self::fmt(round($avg))]));
            }
        }

        return $out;
    }

    /** Products matched to more than one tracer line of this list (their stock is counted in each). */
    public static function doubleTracers(int $bid, array $indicators, callable $name, ?array $mappings = null): array
    {
        $tags = [];
        foreach ($indicators as $i) {
            $t = $i['rule']['product_tag'] ?? null;
            if ($t && str_starts_with($t, 'tracer.') && ! isset($tags[$t])) {
                $tags[$t] = $i;
            }
        }
        if (! $tags) {
            return [];
        }
        $rows = $mappings ?? DB::table('health_indicator_mappings')->where('business_id', $bid)->where('kind', 'product')
            ->whereIn('tag', array_keys($tags))->get(['ref_id', 'tag'])->map(fn ($r) => [(int) $r->ref_id, $r->tag])->all();
        $per = [];
        foreach ($rows as [$ref, $tag]) {
            if (isset($tags[$tag])) {
                $per[$ref][$tag] = true;
            }
        }
        $out = [];
        foreach ($per as $ref => $t) {
            if (count($t) < 2) {
                continue;
            }
            $lines = array_map(fn ($tag) => preg_replace('/:.*$/', '', $name($tags[$tag])), array_keys($t));
            $product = DB::table('products')->where('id', $ref)->where('business_id', $bid)->value('name') ?: '#'.$ref;
            $out[] = Unusual::warning('tracer:'.$ref, __('hindicators.w_tracer', ['product' => $product, 'lines' => implode(' / ', $lines)]));
        }

        return $out;
    }

    /** "Female, 5-14 years": the words of a breakdown cell, as on the form. */
    private static function cellLabel(array $ind, string $cell): string
    {
        $grid = Breakdown::grid($ind);
        foreach ($grid['rows'] as $row) {
            foreach ($row['cells'] as $i => $c) {
                if ($c === $cell) {
                    return trim($row['label'].' '.($grid['cols'][$i] ?? ''));
                }
            }
        }

        return $cell;
    }

    private static function fmt($n): string
    {
        return rtrim(rtrim(number_format((float) $n, 2, '.', ' '), '0'), '.');
    }
}
