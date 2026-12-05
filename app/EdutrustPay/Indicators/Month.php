<?php

namespace App\EdutrustPay\Indicators;

use Illuminate\Support\Facades\DB;

/**
 * One dataset for one month at one hospital: each indicator counted from the records
 * (auto) or typed in (manual), whether the month is complete, and whether the hospital
 * has confirmed it. Only confirmed figures are reported to the console, exactly as confirmed.
 */
class Month
{
    const REASONS = ['not_recorded', 'not_applicable'];

    /**
     * @return array{rows: array, complete: bool, missing: int, confirmation: ?object, changed: bool, values: array}
     *   rows: indicator + result (mode, value, by, hint, reason, entered)
     *   values: the contract shape of the current figures (indicator code => {source, value, by, reason})
     */
    public static function build(int $bid, string $period, array $dataset): array
    {
        $engine = new Engine($bid, $period);
        $quarter = null; // quarterly lines (contract 1.7) cover the three months ending with this one
        $entries = DB::table('health_indicator_entries')->where('business_id', $bid)->where('period', $period)
            ->where('dataset', $dataset['code'])->get()->keyBy('indicator');
        $rows = [];
        $values = [];
        $missing = 0;
        foreach (Catalogue::dueIndicators($dataset, $period) as $ind) {
            $res = (($ind['frequency'] ?? 'monthly') === 'quarterly' ? ($quarter ??= new Engine($bid, $period, 3)) : $engine)->evaluate($ind);
            $entry = $entries[$ind['code']] ?? null;
            $res['reason'] = null;
            $res['entered'] = $entry;
            if ($res['mode'] === 'manual') {
                if ($entry && $entry->value !== null) {
                    $res['value'] = $ind['value_type'] === 'integer' ? (int) $entry->value : (string) $entry->value; // number: decimal string; option: its code
                    $res['by'] = $entry->by_json ? json_decode($entry->by_json, true) : null;
                } elseif ($entry && $entry->reason) {
                    $res['reason'] = $entry->reason;
                }
                if (Breakdown::of($ind) !== null && $res['value'] !== null && ! self::byComplete($res['by'], $ind, $res['value'])) {
                    $res['by'] = null; // an incomplete breakdown is not reported: the total alone would not pass
                    $res['value'] = null;
                }
            }
            if ($res['value'] === null) {
                $missing++;
            }
            $values[$ind['code']] = [
                'source' => $res['mode'],
                'value' => $res['value'],
                'by' => $res['by'],
                'reason' => $res['value'] === null ? ($res['reason'] ?? 'not_recorded') : null,
            ];
            $rows[] = ['indicator' => $ind, 'result' => $res];
        }
        $conf = DB::table('health_indicator_confirmations')->where('business_id', $bid)->where('period', $period)->where('dataset', $dataset['code'])->first();

        return [
            'rows' => $rows,
            'values' => $values,
            'missing' => $missing,
            'complete' => $missing === 0,
            'confirmation' => $conf,
            'changed' => $conf ? $conf->values_hash !== self::hash($values) : false,
        ];
    }

    public static function hash(array $values): string
    {
        return hash('sha256', json_encode($values));
    }

    public static function byComplete(?array $by, array|string $ind, $value): bool
    {
        if (! is_array($by)) {
            return false;
        }
        $cells = Breakdown::cells(is_string($ind) ? ['disaggregation' => $ind] : $ind);
        if (array_diff($cells, array_keys($by)) || array_diff(array_keys($by), $cells)) {
            return false;
        }

        return (string) array_sum(array_map('floatval', $by)) == (string) (float) $value;
    }

    /** Saves what was typed for the manual indicators of a dataset (values, breakdowns, or "not recorded"). */
    public static function saveEntries(int $bid, string $period, array $dataset, array $input, int $userId): array
    {
        $errors = [];
        foreach (Catalogue::dueIndicators($dataset, $period) as $ind) {
            $code = $ind['code'];
            if (! array_key_exists($code, $input)) {
                continue;
            }
            $in = (array) $input[$code];
            $reason = in_array($in['reason'] ?? '', self::REASONS, true) ? $in['reason'] : null;
            $value = null;
            $by = null;
            if ($ind['value_type'] === 'option') {
                $raw = trim((string) ($in['value'] ?? ''));
                if ($raw !== '') {
                    if (! in_array($raw, array_column($ind['options'] ?? [], 'code'), true)) {
                        $errors[$code] = true;
                        continue;
                    }
                    $value = $raw;
                    $reason = null;
                }
            } elseif (Breakdown::of($ind) !== null) {
                $cells = [];
                $any = false;
                foreach (Breakdown::cells($ind) as $c) {
                    $raw = trim((string) ($in['by'][$c] ?? ''));
                    $any = $any || $raw !== '';
                    $cells[$c] = $raw;
                }
                if ($any) {
                    foreach ($cells as $c => $raw) {
                        $n = self::parse($raw === '' ? '0' : $raw, $ind);
                        if ($n === null) {
                            $errors[$code] = true;
                            continue 2;
                        }
                        $cells[$c] = $n;
                    }
                    $by = $cells;
                    $value = $ind['value_type'] === 'integer' ? array_sum($cells) : number_format(array_sum(array_map('floatval', $cells)), $ind['scale'], '.', '');
                    $reason = null;
                }
            } else {
                $raw = trim((string) ($in['value'] ?? ''));
                if ($raw !== '') {
                    $value = self::parse($raw, $ind);
                    if ($value === null) {
                        $errors[$code] = true;
                        continue;
                    }
                    $reason = null;
                }
            }
            if ($value === null && $reason === null) {
                DB::table('health_indicator_entries')->where(['business_id' => $bid, 'period' => $period, 'dataset' => $dataset['code'], 'indicator' => $code])->delete();
                continue;
            }
            DB::table('health_indicator_entries')->updateOrInsert(
                ['business_id' => $bid, 'period' => $period, 'dataset' => $dataset['code'], 'indicator' => $code],
                ['value' => $value === null ? null : (string) $value, 'by_json' => $by ? json_encode($by) : null, 'reason' => $reason,
                    'updated_by' => $userId, 'updated_at' => now(), 'created_at' => now()]
            );
        }

        return array_keys($errors);
    }

    /** A whole number (integer) or a decimal with the indicator's scale; null when not valid. */
    private static function parse(string $raw, array $ind)
    {
        $raw = str_replace([' ', ','], ['', '.'], $raw);
        if ($ind['value_type'] === 'integer') {
            return preg_match('/^\d{1,9}$/', $raw) ? (int) $raw : null;
        }
        if (! preg_match('/^\d{1,12}(\.\d+)?$/', $raw)) {
            return null;
        }

        return number_format((float) $raw, $ind['scale'], '.', '');
    }

    /** The hospital stands behind this month's figures: they are frozen as confirmed, ready to report. */
    public static function confirm(int $bid, string $period, array $dataset, string $catalogueVersion, int $userId, ?array $built = null): array
    {
        $m = $built ?? self::build($bid, $period, $dataset);
        DB::table('health_indicator_confirmations')->updateOrInsert(
            ['business_id' => $bid, 'period' => $period, 'dataset' => $dataset['code']],
            ['catalogue_version' => $catalogueVersion, 'values_json' => json_encode($m['values']), 'values_hash' => self::hash($m['values']),
                'status' => $m['complete'] ? 'complete' : 'partial', 'confirmed_by' => $userId, 'confirmed_at' => now(), 'updated_at' => now(), 'created_at' => now()]
        );

        return $m;
    }

    /**
     * The "indicators" block of the monthly report (contract 1.6): every confirmed dataset of the month,
     * exactly as confirmed. Null when nothing was confirmed.
     */
    public static function payloadBlock(int $bid, string $period): ?array
    {
        // Only lists served by the console (stamped sha256:...) are reported; a demonstration list from a file stays here.
        $rows = DB::table('health_indicator_confirmations')->where('business_id', $bid)->where('period', $period)
            ->where('catalogue_version', 'like', 'sha256:%')->orderByDesc('confirmed_at')->get();
        if ($rows->isEmpty()) {
            return null;
        }
        // One report reads against one list: the one of the latest confirmation (the console keeps every list it served).
        $version = $rows->first()->catalogue_version;
        $datasets = [];
        foreach ($rows->where('catalogue_version', $version) as $r) {
            $datasets[$r->dataset] = ['status' => $r->status, 'values' => json_decode($r->values_json, true)];
        }
        ksort($datasets);

        return ['catalogue_version' => $version, 'datasets' => $datasets];
    }
}
