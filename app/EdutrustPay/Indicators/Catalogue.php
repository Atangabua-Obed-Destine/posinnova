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

    const DISAGGREGATIONS = ['none', 'sex', 'age', 'sex_age', 'custom'];

    const VALUE_TYPES = ['integer', 'number', 'option'];

    /** The cells of an indicator's split (or of a 1.6 disaggregation name), in the contract's order (see Breakdown). */
    public static function cells(array|string $ind): array
    {
        return Breakdown::cells(is_string($ind) ? ['disaggregation' => $ind] : $ind);
    }

    /** Is a quarterly indicator due in this month (the quarter's last month)? Monthly ones always are. */
    public static function dueIn(array $ind, string $period): bool
    {
        return ($ind['frequency'] ?? 'monthly') !== 'quarterly' || in_array(substr($period, 5, 2), ['03', '06', '09', '12'], true);
    }

    /** The indicators of a dataset that are reported in this month. */
    public static function dueIndicators(array $dataset, string $period): array
    {
        return array_values(array_filter($dataset['indicators'], fn ($i) => self::dueIn($i, $period)));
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
                $row = [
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
                // contract 1.7: a split set by the console, option answers, quarterly lines (keys kept only when used)
                if ($dis === 'custom') {
                    $b = is_array($ind['breakdown'] ?? null) ? $ind['breakdown'] : [];
                    $b = ['sex' => ! empty($b['sex']), 'age_groups' => array_values((array) ($b['age_groups'] ?? [])), 'pregnancy' => ! empty($b['pregnancy'])];
                    if ($e = Breakdown::errors($b)) {
                        throw new \InvalidArgumentException('Dataset '.$code.': indicator '.$ic.': the breakdown '.$e[0].'.');
                    }
                    if ($vt !== 'integer') {
                        throw new \InvalidArgumentException('Dataset '.$code.': indicator '.$ic.': a split figure must be a whole number.');
                    }
                    $row['breakdown'] = $b;
                }
                if ($vt === 'option') {
                    $opts = [];
                    foreach ((array) ($ind['options'] ?? []) as $o) {
                        $oc = (string) ($o['code'] ?? '');
                        if (! preg_match('/^[a-z][a-z0-9_]{0,31}$/', $oc) || isset($opts[$oc])) {
                            throw new \InvalidArgumentException('Dataset '.$code.': indicator '.$ic.' has an option without a valid code.');
                        }
                        $opts[$oc] = ['code' => $oc, 'name_en' => (string) ($o['name_en'] ?? $oc), 'name_fr' => (string) ($o['name_fr'] ?? ($o['name_en'] ?? $oc))];
                    }
                    if (count($opts) < 2 || count($opts) > 20 || $dis !== 'none') {
                        throw new \InvalidArgumentException('Dataset '.$code.': indicator '.$ic.' needs 2 to 20 options and no breakdown.');
                    }
                    $row['options'] = array_values($opts);
                }
                if (($ind['frequency'] ?? 'monthly') === 'quarterly') {
                    $row['frequency'] = 'quarterly';
                }
                $inds[] = $row;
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

    /**
     * The tags the catalogue's rules use, per matching kind, each with the report lines that use it (so the person
     * matching sees why it matters): lab_test, lab_discipline, product, account, staff_role, procedure.
     *
     * @return array<string, array<string, list<string>>> kind => tag => indicator names (in the user's language)
     */
    public static function tagUses(int $bid): array
    {
        $fr = app()->getLocale() === 'fr';
        $out = ['lab_test' => [], 'lab_discipline' => [], 'product' => [], 'account' => [], 'staff_role' => [], 'procedure' => []];
        foreach ((self::forBusiness($bid)['datasets'] ?? []) as $d) {
            foreach ($d['indicators'] as $i) {
                $r = $i['rule'];
                $name = $fr ? $i['name_fr'] : $i['name_en'];
                $add = function (string $kind, $tag) use (&$out, $name) {
                    if (is_string($tag) && $tag !== '') {
                        $out[$kind][$tag][] = $name;
                    }
                };
                // contract 1.9: a sum's parts, a diagnosis counted with or without a test
                $walk = function (array $r) use (&$walk, $add) {
                    switch ($r['kind'] ?? '') {
                        case 'lab_tests': $add('lab_test', $r['test_tag'] ?? null); break;
                        case 'diagnosis': $add('lab_test', $r['test_tag'] ?? null); break;
                        case 'lab_activity': $add('lab_discipline', $r['discipline_tag'] ?? null); break;
                        case 'dispensing':
                        case 'stock': $add('product', $r['product_tag'] ?? null); break;
                        case 'finance': $add('account', $r['heading'] ?? null); break;
                        case 'staff': $add('staff_role', $r['category'] ?? null); break;
                        case 'surgeries':
                            $add('procedure', 'minor');
                            if (($r['size'] ?? 'all') !== 'major') {
                                $add('product', 'minor_surgery');
                            }
                            break;
                        case 'sum':
                            foreach ((array) ($r['of'] ?? []) as $part) {
                                if (is_array($part)) {
                                    $walk($part);
                                }
                            }
                            break;
                    }
                };
                $walk($r);
            }
        }
        foreach ($out as $k => $tags) {
            ksort($tags);
            $out[$k] = array_map(fn ($names) => array_values(array_unique($names)), $tags);
        }

        return $out;
    }

    /** Lab-test tags and staff categories the catalogue's rules use (1.6 callers). */
    public static function tagsUsed(int $bid): array
    {
        $u = self::tagUses($bid);

        return ['lab_test' => array_keys($u['lab_test']), 'staff_role' => array_keys($u['staff_role'])];
    }
}
