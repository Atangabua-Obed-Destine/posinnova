<?php

namespace App\EdutrustPay\Indicators;

/**
 * How an indicator's figure is split (contract 1.6 + 1.7).
 *
 * 1.6: disaggregation none | sex | age | sex_age, with fixed age bands.
 * 1.7: disaggregation "custom" + breakdown {sex, age_groups, pregnancy} set by the console:
 *   - age groups are half-open [from, to) in days, months or years ([n, "d"|"m"|"y"]); an age is at or above
 *     [n, u] when the completed u's are at least n; "unknown" is always added;
 *   - cell key = the dimensions present joined by "." in the order sex.age.pregnancy
 *     (sex m|f|x, age = group key or "unknown", pregnancy p|np|x);
 *   - cells listed m,f,x / groups then unknown / p,np,x.
 *
 * An event is what a rule counts: ['sex' => m|f|x, 'days' => ?int, 'months' => ?int, 'preg' => ?bool].
 */
class Breakdown
{
    const SEXES = ['m', 'f', 'x'];

    const PREG = ['p', 'np', 'x'];

    /** The 1.6 age bands as groups, so both versions are counted the same way. */
    const BANDS_16 = [
        ['key' => 'lt1', 'from' => [0, 'm'], 'to' => [12, 'm']],
        ['key' => '1_4', 'from' => [12, 'm'], 'to' => [5, 'y']],
        ['key' => '5_14', 'from' => [5, 'y'], 'to' => [15, 'y']],
        ['key' => '15_24', 'from' => [15, 'y'], 'to' => [25, 'y']],
        ['key' => '25_59', 'from' => [25, 'y'], 'to' => [60, 'y']],
        ['key' => '60p', 'from' => [60, 'y'], 'to' => null],
    ];

    const MAX_CELLS = 400;

    /**
     * The split of an indicator as {sex: bool, groups: list, pregnancy: bool}, or null when it is not split.
     */
    public static function of(array $ind): ?array
    {
        $dis = $ind['disaggregation'] ?? 'none';
        switch ($dis) {
            case 'sex': return ['sex' => true, 'groups' => [], 'pregnancy' => false];
            case 'age': return ['sex' => false, 'groups' => self::BANDS_16, 'pregnancy' => false];
            case 'sex_age': return ['sex' => true, 'groups' => self::BANDS_16, 'pregnancy' => false];
            case 'custom':
                $b = (array) ($ind['breakdown'] ?? []);

                return ['sex' => ! empty($b['sex']), 'groups' => array_values((array) ($b['age_groups'] ?? [])), 'pregnancy' => ! empty($b['pregnancy'])];
            default: return null;
        }
    }

    /** Every cell key, in the contract's order. Empty when the indicator is not split. */
    public static function cells(array $ind): array
    {
        $b = self::of($ind);
        if (! $b) {
            return [];
        }
        $dims = [];
        if ($b['sex']) {
            $dims[] = self::SEXES;
        }
        if ($b['groups']) {
            $dims[] = array_merge(array_column($b['groups'], 'key'), ['unknown']);
        }
        if ($b['pregnancy']) {
            $dims[] = self::PREG;
        }
        $out = [''];
        foreach ($dims as $values) {
            $next = [];
            foreach ($out as $prefix) {
                foreach ($values as $v) {
                    $next[] = $prefix === '' ? $v : $prefix.'.'.$v;
                }
            }
            $out = $next;
        }

        return $out === [''] ? [] : $out;
    }

    /** The cell an event falls in. */
    public static function cellOf(array $ind, array $e): ?string
    {
        $b = self::of($ind);
        if (! $b) {
            return null;
        }
        $parts = [];
        if ($b['sex']) {
            $parts[] = in_array($e['sex'] ?? 'x', self::SEXES, true) ? $e['sex'] : 'x';
        }
        if ($b['groups']) {
            $parts[] = self::group($b['groups'], $e);
        }
        if ($b['pregnancy']) {
            $p = $e['preg'] ?? null;
            $parts[] = $p === true ? 'p' : ($p === false ? 'np' : 'x');
        }

        return implode('.', $parts);
    }

    /** Complete breakdown of a list of events: every cell present, cells add up to the count. */
    public static function split(array $ind, array $events): ?array
    {
        $cells = self::cells($ind);
        if (! $cells) {
            return null;
        }
        $by = array_fill_keys($cells, 0);
        foreach ($events as $e) {
            $k = self::cellOf($ind, $e);
            if ($k !== null && array_key_exists($k, $by)) {
                $by[$k]++;
            }
        }

        return $by;
    }

    /** The age group key of an event, or "unknown". */
    public static function group(array $groups, array $e): string
    {
        foreach ($groups as $g) {
            $from = self::atLeast($e, $g['from'] ?? [0, 'd']);
            if ($from === null) {
                return 'unknown';
            }
            $to = ($g['to'] ?? null) === null ? false : self::atLeast($e, $g['to']);
            if ($to === null) {
                return 'unknown';
            }
            if ($from && ! $to) {
                return (string) $g['key'];
            }
        }

        return 'unknown';
    }

    /**
     * Contract 1.8 "who": does a person-event fit {sex, age_from, age_to (half-open), pregnant}? An unknown age never
     * fits an age bound; pregnant false = everyone not known to be pregnant.
     */
    public static function fits(array $e, array $who): bool
    {
        if (isset($who['sex']) && ($e['sex'] ?? 'x') !== $who['sex']) {
            return false;
        }
        if (isset($who['age_from']) && self::atLeast($e, $who['age_from']) !== true) {
            return false;
        }
        if (isset($who['age_to']) && self::atLeast($e, $who['age_to']) !== false) {
            return false;
        }
        if (array_key_exists('pregnant', $who)) {
            $p = ($e['preg'] ?? null) === true;
            if ($p !== (bool) $who['pregnant']) {
                return false;
            }
        }

        return true;
    }

    /** Is the event's age at or above [n, unit] (completed units)? Null when the age is not known. */
    public static function atLeast(array $e, $bound): ?bool
    {
        [$n, $u] = array_values((array) $bound) + [0, 'd'];
        $age = self::ageIn($e, (string) $u);

        return $age === null ? null : $age >= (int) $n;
    }

    /** Completed days, months or years; days fall back on months when only the age in years was written. */
    public static function ageIn(array $e, string $unit): ?int
    {
        $months = $e['months'] ?? null;
        $days = $e['days'] ?? null;
        switch ($unit) {
            case 'd': return $days !== null ? (int) $days : ($months !== null && $months >= 1 ? (int) $months * 30 : null);
            case 'm': return $months !== null ? (int) $months : ($days !== null ? intdiv((int) $days, 30) : null);
            default: return $months !== null ? intdiv((int) $months, 12) : ($days !== null ? intdiv((int) $days, 365) : null);
        }
    }

    /**
     * Problems with a 1.7 breakdown as the console would see them (empty = fine). Mirrors the contract's rules so a
     * list loaded from a file is checked the same way.
     */
    public static function errors(array $b): array
    {
        $err = [];
        $groups = array_values((array) ($b['age_groups'] ?? []));
        if (empty($b['sex']) && ! $groups && empty($b['pregnancy'])) {
            $err[] = 'uses no dimension';
        }
        if (count($groups) > 20) {
            $err[] = 'has more than 20 age groups';
        }
        $prev = null;
        $keys = [];
        foreach ($groups as $i => $g) {
            $key = (string) ($g['key'] ?? '');
            if (! preg_match('/^[a-z0-9][a-z0-9_]{0,15}$/', $key) || $key === 'unknown' || isset($keys[$key])) {
                $err[] = 'age group '.($i + 1).' has no valid key';
            }
            $keys[$key] = true;
            $from = $g['from'] ?? null;
            $to = $g['to'] ?? null;
            if (! self::validBound($from)) {
                $err[] = 'age group '.$key.' has no valid start';

                continue;
            }
            if ($i === 0 && (int) $from[0] !== 0) {
                $err[] = 'the first age group does not start at 0';
            }
            if ($prev !== null && ! self::sameBound($prev, $from)) {
                $err[] = 'age group '.$key.' does not start where the one before ends';
            }
            if ($to === null) {
                if ($i !== count($groups) - 1) {
                    $err[] = 'only the last age group can be open';
                }
            } elseif (! self::validBound($to)) {
                $err[] = 'age group '.$key.' has no valid end';
            }
            $prev = $to;
        }
        if (count(self::cells(['disaggregation' => 'custom', 'breakdown' => $b])) > self::MAX_CELLS) {
            $err[] = 'has more than '.self::MAX_CELLS.' cells';
        }

        return $err;
    }

    private static function validBound($b): bool
    {
        return is_array($b) && count($b) === 2 && is_int($b[0] ?? null) && $b[0] >= 0 && in_array($b[1] ?? null, ['d', 'm', 'y'], true);
    }

    /** Years and months compare (12 m = 1 y); days only with days. */
    private static function sameBound($a, $b): bool
    {
        if (! self::validBound($a) || ! self::validBound($b)) {
            return false;
        }
        if ($a[1] === 'd' || $b[1] === 'd') {
            return $a[1] === $b[1] && $a[0] === $b[0];
        }

        return ($a[1] === 'y' ? $a[0] * 12 : $a[0]) === ($b[1] === 'y' ? $b[0] * 12 : $b[0]);
    }

    // ------------------------------------------------------------------ how a split is shown

    /** A readable label for an age group: "0–59 m", "5–14 y", "15 y +", "18 m – <5 y"; the 1.6 bands keep their labels. */
    public static function groupLabel(array $g): string
    {
        $key = (string) ($g['key'] ?? '');
        if (in_array($key, array_column(self::BANDS_16, 'key'), true) && \Illuminate\Support\Facades\Lang::has('phealth.band_'.$key)) {
            return __('phealth.band_'.$key);
        }
        $u = fn ($unit) => __('hindicators.unit_'.$unit);
        [$n, $a] = array_values((array) ($g['from'] ?? [0, 'y']));
        $to = $g['to'] ?? null;
        if ($to === null) {
            return $n.' '.$u($a).' +';
        }
        [$n2, $b] = array_values((array) $to);

        return $a === $b ? $n.'–'.($n2 - 1).' '.$u($a) : $n.' '.$u($a).' – <'.$n2.' '.$u($b);
    }

    /**
     * The split as a small table: age groups across (or the only dimension), sex and pregnancy down.
     *
     * @return array{cols: list<string>, rows: list<array{label: string, cells: list<string>}>}
     */
    public static function grid(array $ind): array
    {
        $b = self::of($ind);
        if (! $b) {
            return ['cols' => [], 'rows' => []];
        }
        $dims = [];
        if ($b['sex']) {
            $dims['sex'] = array_map(fn ($v) => [$v, __('hindicators.sex_'.$v)], self::SEXES);
        }
        if ($b['groups']) {
            $dims['age'] = array_merge(array_map(fn ($g) => [(string) $g['key'], self::groupLabel($g)], $b['groups']), [['unknown', __('hindicators.age_unknown')]]);
        }
        if ($b['pregnancy']) {
            $dims['preg'] = array_map(fn ($v) => [$v, __('hindicators.preg_'.$v)], self::PREG);
        }
        $colDim = isset($dims['age']) ? 'age' : array_key_last($dims);
        $rowDims = array_values(array_diff(array_keys($dims), [$colDim]));
        $combos = [[]];
        foreach ($rowDims as $d) {
            $next = [];
            foreach ($combos as $c) {
                foreach ($dims[$d] as $v) {
                    $next[] = $c + [$d => $v];
                }
            }
            $combos = $next;
        }
        $rows = [];
        foreach ($combos as $c) {
            $cells = [];
            foreach ($dims[$colDim] as $v) {
                $parts = [];
                foreach (['sex', 'age', 'preg'] as $d) {
                    if (isset($dims[$d])) {
                        $parts[] = $d === $colDim ? $v[0] : $c[$d][0];
                    }
                }
                $cells[] = implode('.', $parts);
            }
            $rows[] = ['label' => implode(', ', array_map(fn ($x) => $x[1], $c)), 'cells' => $cells];
        }

        return ['cols' => array_map(fn ($v) => $v[1], $dims[$colDim]), 'rows' => $rows];
    }
}
