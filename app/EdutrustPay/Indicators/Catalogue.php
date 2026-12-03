<?php

namespace App\EdutrustPay\Indicators;

use Illuminate\Support\Facades\DB;

/**
 * The list of indicators a business has to report (datasets of indicators), as the
 * diocesan console served it (or as loaded from a file for a demonstration).
 * Kept per business so it works without Internet; replaced whole when a new version comes.
 */
class Catalogue
{
    const SEXES = ['m', 'f', 'x'];

    const BANDS = ['lt1', '1_4', '5_14', '15_24', '25_59', '60p', 'unknown'];

    const DISAGGREGATIONS = ['none', 'sex', 'age', 'sex_age'];

    const VALUE_TYPES = ['integer', 'number'];

    /** The cells of a disaggregation, in a fixed order. */
    public static function cells(string $disaggregation): array
    {
        switch ($disaggregation) {
            case 'sex': return self::SEXES;
            case 'age': return self::BANDS;
            case 'sex_age':
                $out = [];
                foreach (self::SEXES as $s) {
                    foreach (self::BANDS as $b) {
                        $out[] = $s.'.'.$b;
                    }
                }

                return $out;
            default: return [];
        }
    }

    /**
     * Checks and tidies a catalogue (array with "datasets"); throws \InvalidArgumentException with a plain reason.
     * The version is the console's catalogue_version, or a hash of the content when loaded from a file.
     */
    public static function normalise(array $cat): array
    {
        $datasets = $cat['datasets'] ?? null;
        if (! is_array($datasets) || ! $datasets) {
            throw new \InvalidArgumentException('No datasets in the indicator list.');
        }
        $seen = [];
        $clean = [];
        foreach ($datasets as $i => $d) {
            $code = trim((string) ($d['code'] ?? ''));
            if ($code === '' || ! preg_match('/^[A-Za-z0-9._-]{1,60}$/', $code)) {
                throw new \InvalidArgumentException('Dataset '.($i + 1).' has no valid code.');
            }
            if (isset($seen[$code])) {
                throw new \InvalidArgumentException('Dataset '.$code.' appears twice.');
            }
            $seen[$code] = true;
            $inds = [];
            $codes = [];
            foreach ((array) ($d['indicators'] ?? []) as $j => $ind) {
                $ic = trim((string) ($ind['code'] ?? ''));
                if ($ic === '' || ! preg_match('/^[A-Za-z0-9._-]{1,80}$/', $ic) || isset($codes[$ic])) {
                    throw new \InvalidArgumentException('Dataset '.$code.': indicator '.($j + 1).' has no valid or a repeated code.');
                }
                $codes[$ic] = true;
                $vt = $ind['value_type'] ?? 'integer';
                $dis = $ind['disaggregation'] ?? 'none';
                if (! in_array($vt, self::VALUE_TYPES, true) || ! in_array($dis, self::DISAGGREGATIONS, true)) {
                    throw new \InvalidArgumentException('Dataset '.$code.': indicator '.$ic.' has an unknown value type or breakdown.');
                }
                $inds[] = [
                    'code' => $ic,
                    'name_en' => (string) ($ind['name_en'] ?? $ic),
                    'name_fr' => (string) ($ind['name_fr'] ?? ($ind['name_en'] ?? $ic)),
                    'section_en' => (string) ($ind['section_en'] ?? ''),
                    'section_fr' => (string) ($ind['section_fr'] ?? ($ind['section_en'] ?? '')),
                    'value_type' => $vt,
                    'scale' => $vt === 'number' ? max(0, min(6, (int) ($ind['scale'] ?? 2))) : 0,
                    'disaggregation' => $dis,
                    'rule' => is_array($ind['rule'] ?? null) ? $ind['rule'] : ['rule_version' => 1, 'kind' => 'none'],
                ];
            }
            if (! $inds) {
                throw new \InvalidArgumentException('Dataset '.$code.' has no indicators.');
            }
            $clean[] = [
                'code' => $code,
                'name_en' => (string) ($d['name_en'] ?? $code),
                'name_fr' => (string) ($d['name_fr'] ?? ($d['name_en'] ?? $code)),
                'period_type' => 'monthly',
                'indicators' => $inds,
            ];
        }
        $version = (string) ($cat['catalogue_version'] ?? '');

        return ['catalogue_version' => $version !== '' ? $version : 'file-'.substr(hash('sha256', json_encode($clean)), 0, 16), 'datasets' => $clean];
    }

    public static function store(int $bid, array $cat, string $source): array
    {
        $cat = self::normalise($cat);
        DB::table('health_indicator_catalogues')->updateOrInsert(['business_id' => $bid], [
            'version' => $cat['catalogue_version'], 'source' => $source, 'payload' => json_encode($cat),
            'fetched_at' => now(), 'last_fetch_error' => null, 'updated_at' => now(), 'created_at' => now(),
        ]);

        return $cat;
    }

    public static function loadFile(int $bid, string $path): array
    {
        $json = json_decode((string) @file_get_contents($path), true);
        if (! is_array($json)) {
            throw new \InvalidArgumentException('The file is not a valid indicator list (JSON).');
        }

        return self::store($bid, $json, 'file');
    }

    /** The stored catalogue, or null. */
    public static function forBusiness(int $bid): ?array
    {
        $row = DB::table('health_indicator_catalogues')->where('business_id', $bid)->first();
        if (! $row) {
            return null;
        }
        $cat = json_decode($row->payload, true);
        if (! is_array($cat)) {
            return null;
        }
        $cat['source'] = $row->source;
        $cat['fetched_at'] = $row->fetched_at;
        $cat['last_fetch_error'] = $row->last_fetch_error;

        return $cat;
    }

    public static function dataset(int $bid, string $code): ?array
    {
        foreach ((self::forBusiness($bid)['datasets'] ?? []) as $d) {
            if ($d['code'] === $code) {
                return $d;
            }
        }

        return null;
    }

    /** Lab-test tags and staff categories the catalogue's rules use, so the hospital can map them. */
    public static function tagsUsed(int $bid): array
    {
        $out = ['lab_test' => [], 'staff_role' => []];
        foreach ((self::forBusiness($bid)['datasets'] ?? []) as $d) {
            foreach ($d['indicators'] as $i) {
                $r = $i['rule'];
                if (($r['kind'] ?? '') === 'lab_tests' && ! empty($r['test_tag'])) {
                    $out['lab_test'][$r['test_tag']] = true;
                }
                if (($r['kind'] ?? '') === 'staff' && ! empty($r['category'])) {
                    $out['staff_role'][$r['category']] = true;
                }
            }
        }

        return ['lab_test' => array_keys($out['lab_test']), 'staff_role' => array_keys($out['staff_role'])];
    }
}
