<?php

namespace App\Utils;

use App\LabRequestLine;
use App\LabTest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova laboratory: the full blood count (FBC, NFS) entered value by value.
 *
 * A hospital's FBC test (recognised by its name or code, or switched on in the test's settings: lab_tests.panel) gets
 * one box per value instead of one line of text. Each value is checked (a typing slip such as Hb 61 is refused), flagged
 * against the normal range of the patient's age and sex (newborn, infant, child, man, woman; each hospital may change
 * them for its machine), and the critical values (Hb under 7, platelets under 50...) make the line "critical", which
 * calls the doctor (WardCare). The absolute neutrophil count is worked out. The values are kept one by one
 * (lab_result_values, with the range used that day) and the line keeps a short text of them for every page that reads
 * results as text (consultation, portal, statistics).
 */
class BloodCount
{
    /** key => [unit, decimals, plausible min, plausible max, part]. part: core | d5 (5-part differential) | d3 (3-part) | extra | derived */
    const PARAMS = [
        'hb' => ['g/dL', 1, 1, 25, 'core'],
        'wbc' => ['×10³/µL', 1, 0.1, 500, 'core'],
        'plt' => ['×10³/µL', 0, 1, 2500, 'core'],
        'rbc' => ['×10⁶/µL', 2, 0.5, 10, 'core'],
        'hct' => ['%', 1, 5, 80, 'core'],
        'mcv' => ['fL', 1, 40, 150, 'core'],
        'mch' => ['pg', 1, 10, 50, 'core'],
        'mchc' => ['g/dL', 1, 20, 45, 'core'],
        'neut' => ['%', 1, 0, 100, 'd5'],
        'lymph' => ['%', 1, 0, 100, 'd5'],
        'mono' => ['%', 1, 0, 100, 'd5'],
        'eos' => ['%', 1, 0, 100, 'd5'],
        'baso' => ['%', 1, 0, 100, 'd5'],
        'gran' => ['%', 1, 0, 100, 'd3'],
        'lym3' => ['%', 1, 0, 100, 'd3'],
        'mid' => ['%', 1, 0, 100, 'd3'],
        'rdw' => ['%', 1, 5, 40, 'extra'],
        'mpv' => ['fL', 1, 3, 20, 'extra'],
        'anc' => ['×10³/µL', 2, 0, 500, 'derived'],
    ];

    /** Needed to validate a blood count. */
    const REQUIRED = ['hb', 'wbc', 'plt'];

    const GROUPS = ['newborn', 'infant', 'child', 'man', 'woman'];

    /**
     * Usual normal ranges by group (textbook values; each hospital sets its own machine's in the test's settings).
     * WBC and neutrophils are a little lower in many healthy Africans: the adult WBC starts at 3.5.
     */
    const RANGES = [
        'newborn' => ['hb' => [13.5, 21.5], 'wbc' => [9, 30], 'plt' => [150, 450], 'rbc' => [3.9, 6.3], 'hct' => [42, 65], 'mcv' => [95, 121], 'mch' => [31, 37], 'mchc' => [30, 36],
            'neut' => [40, 80], 'lymph' => [20, 40], 'mono' => [2, 12], 'eos' => [0, 6], 'baso' => [0, 1], 'gran' => [40, 80], 'lym3' => [20, 40], 'mid' => [3, 15], 'rdw' => [11.5, 16], 'mpv' => [7.5, 11.5], 'anc' => [5, 21]],
        'infant' => ['hb' => [10.5, 13.5], 'wbc' => [6, 17.5], 'plt' => [150, 450], 'rbc' => [3.7, 5.3], 'hct' => [33, 39], 'mcv' => [70, 86], 'mch' => [23, 31], 'mchc' => [30, 36],
            'neut' => [20, 45], 'lymph' => [40, 70], 'mono' => [2, 10], 'eos' => [0, 6], 'baso' => [0, 1], 'gran' => [20, 45], 'lym3' => [40, 70], 'mid' => [3, 15], 'rdw' => [11.5, 15], 'mpv' => [7.5, 11.5], 'anc' => [1, 8.5]],
        'child' => ['hb' => [11.5, 15.5], 'wbc' => [5, 13], 'plt' => [150, 450], 'rbc' => [4, 5.2], 'hct' => [35, 45], 'mcv' => [77, 95], 'mch' => [25, 33], 'mchc' => [31, 37],
            'neut' => [30, 60], 'lymph' => [30, 55], 'mono' => [2, 10], 'eos' => [0, 6], 'baso' => [0, 1], 'gran' => [30, 60], 'lym3' => [30, 55], 'mid' => [3, 15], 'rdw' => [11.5, 14.5], 'mpv' => [7.5, 11.5], 'anc' => [1.5, 8]],
        'man' => ['hb' => [13, 17], 'wbc' => [3.5, 10], 'plt' => [150, 400], 'rbc' => [4.5, 5.9], 'hct' => [40, 52], 'mcv' => [80, 100], 'mch' => [27, 33], 'mchc' => [32, 36],
            'neut' => [40, 75], 'lymph' => [20, 45], 'mono' => [2, 10], 'eos' => [1, 6], 'baso' => [0, 1], 'gran' => [50, 70], 'lym3' => [20, 45], 'mid' => [3, 15], 'rdw' => [11.5, 14.5], 'mpv' => [7.5, 11.5], 'anc' => [1.5, 7]],
        'woman' => ['hb' => [12, 15.5], 'wbc' => [3.5, 10], 'plt' => [150, 400], 'rbc' => [4, 5.2], 'hct' => [36, 46], 'mcv' => [80, 100], 'mch' => [27, 33], 'mchc' => [32, 36],
            'neut' => [40, 75], 'lymph' => [20, 45], 'mono' => [2, 10], 'eos' => [1, 6], 'baso' => [0, 1], 'gran' => [50, 70], 'lym3' => [20, 45], 'mid' => [3, 15], 'rdw' => [11.5, 14.5], 'mpv' => [7.5, 11.5], 'anc' => [1.5, 7]],
    ];

    /** Values that call the doctor at once: key => [below, above] (null: no limit). Newborns have their own high Hb and WBC. */
    const CRITICAL = ['hb' => [7, 20], 'wbc' => [2, 30], 'plt' => [50, 1000], 'anc' => [0.5, null]];

    const CRITICAL_NEWBORN = ['hb' => [10, 24], 'wbc' => [5, 40]];

    /** The names a laboratory gives its blood count. */
    const NAMES = '/full\s*blood\s*count|complete\s*blood\s*count|blood\s*count|num[eé]ration\s*formule|h[eé]mogramme|\b(nfs|fbc|cbc)\b/iu';

    /** The words of the text kept on the line (short, both languages read them). */
    const SHORT = ['hb' => 'Hb', 'wbc' => 'WBC', 'plt' => 'PLT', 'rbc' => 'RBC', 'hct' => 'Hct', 'mcv' => 'MCV', 'mch' => 'MCH', 'mchc' => 'MCHC',
        'neut' => 'Neut', 'lymph' => 'Lymph', 'mono' => 'Mono', 'eos' => 'Eos', 'baso' => 'Baso', 'gran' => 'Gran', 'lym3' => 'Lymph', 'mid' => 'Mid', 'rdw' => 'RDW', 'mpv' => 'MPV', 'anc' => 'ANC'];

    private static $ready;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('lab_result_values') && Schema::hasColumn('lab_tests', 'panel');
    }

    /** Is this test entered as a blood count? Switched on or off by hand (panel 'fbc' / 'text'), else by its name or code. */
    public static function isFbc($test): bool
    {
        if (! $test || ! self::ready()) {
            return false;
        }
        if ($test->panel === 'fbc') {
            return true;
        }
        if ($test->panel === 'text') {
            return false;
        }

        return (bool) preg_match(self::NAMES, (string) $test->name.' '.(string) $test->code);
    }

    /** The test a request line is read with: its catalogue entry, else one made of the line's name (a test since taken away). */
    public static function testOf(LabRequestLine $line)
    {
        return $line->labTest ?: new LabTest(['name' => (string) $line->test_name]);
    }

    public static function isLine(LabRequestLine $line): bool
    {
        return self::isFbc(self::testOf($line));
    }

    /** The values that a validated blood count needs and that are missing: [labels]. */
    public static function missing(array $vals): array
    {
        return array_values(array_map(fn ($k) => __('bloodcount.p_'.$k), array_diff(self::REQUIRED, array_keys($vals))));
    }

    /** The test's choices:['diff' => '5' | '3' | 'none', 'extra' => ['rdw', 'mpv'], 'ranges' => [group => [key => [low, high]]]]. */
    public static function options($test): array
    {
        $o = $test && $test->panel_options ? (is_array($test->panel_options) ? $test->panel_options : (json_decode($test->panel_options, true) ?: [])) : [];

        return ['diff' => in_array($o['diff'] ?? '5', ['5', '3', 'none'], true) ? ($o['diff'] ?? '5') : '5',
            'extra' => array_values(array_intersect((array) ($o['extra'] ?? ['rdw']), ['rdw', 'mpv'])),
            'ranges' => is_array($o['ranges'] ?? null) ? $o['ranges'] : []];
    }

    /** The values asked, in order. */
    public static function keys($test): array
    {
        $o = self::options($test);
        $k = ['hb', 'wbc', 'plt', 'rbc', 'hct', 'mcv', 'mch', 'mchc'];
        if ($o['diff'] === '5') {
            $k = array_merge($k, ['neut', 'lymph', 'mono', 'eos', 'baso']);
        } elseif ($o['diff'] === '3') {
            $k = array_merge($k, ['gran', 'lym3', 'mid']);
        }

        return array_merge($k, $o['extra']);
    }

    public static function diffKeys($test): array
    {
        return array_values(array_filter(self::keys($test), fn ($k) => in_array(self::PARAMS[$k][4], ['d5', 'd3'], true)));
    }

    /** newborn (under a month), infant (under 2), child (under 12), else man / woman; null when the patient's age is not known. */
    public static function group($dob, $sex, $at = null): ?string
    {
        $at = $at ? Carbon::parse($at) : now();
        if ($dob) {
            $b = Carbon::parse($dob);
            if ($b->copy()->addMonth()->gt($at)) {
                return 'newborn';
            }
            if ($b->copy()->addYears(2)->gt($at)) {
                return 'infant';
            }
            if ($b->copy()->addYears(12)->gt($at)) {
                return 'child';
            }
        }
        $s = strtoupper((string) $sex);

        return $s === 'M' ? 'man' : ($s === 'F' ? 'woman' : null);
    }

    /** The normal range of a value for a group (the hospital's own when set); no group: the widest of man and woman. */
    public static function range($test, ?string $group, string $key): ?array
    {
        $own = self::options($test)['ranges'];
        $one = function ($g) use ($own, $key) {
            $r = $own[$g][$key] ?? null;
            if (is_array($r) && count($r) === 2 && is_numeric($r[0]) && is_numeric($r[1])) {
                return [(float) $r[0], (float) $r[1]];
            }

            return self::RANGES[$g][$key] ?? null;
        };
        if ($group) {
            return $one($group);
        }
        $m = $one('man');
        $w = $one('woman');

        return $m && $w ? [min($m[0], $w[0]), max($m[1], $w[1])] : ($m ?: $w);
    }

    /** normal | low | high | critical_low | critical_high */
    public static function flag(string $key, float $v, ?array $range, ?string $group): string
    {
        $crit = ($group === 'newborn' ? self::CRITICAL_NEWBORN : []) + self::CRITICAL;
        if (isset($crit[$key])) {
            [$lo, $hi] = $crit[$key];
            if ($lo !== null && $v < $lo) {
                return 'critical_low';
            }
            if ($hi !== null && $v > $hi) {
                return 'critical_high';
            }
        }
        if (! $range) {
            return 'normal';
        }

        return $v < $range[0] ? 'low' : ($v > $range[1] ? 'high' : 'normal');
    }

    private static function num($v): ?float
    {
        $v = trim(str_replace([',', ' '], ['.', ''], (string) $v));
        if ($v === '') {
            return null;
        }

        return is_numeric($v) ? (float) $v : NAN;
    }

    /**
     * Reads the boxes of one blood count ($in = [key => typed value]) for this patient. Returns [key => [value, unit,
     * low, high, flag]] (the absolute neutrophil count added), [] when nothing was typed. $err: why it is refused.
     * $warn: [Unusual warnings] (differential not adding up to 100, Hb and haematocrit that do not go together).
     */
    public static function read($test, array $in, $patient_detail, &$err = null, &$warn = null, $at = null): array
    {
        $err = null;
        $warn = [];
        $group = self::group(optional($patient_detail)->date_of_birth, optional($patient_detail)->sex, $at);
        $out = [];
        foreach (self::keys($test) as $k) {
            $v = self::num($in[$k] ?? '');
            if ($v === null) {
                continue;
            }
            [$unit, $dec, $min, $max] = self::PARAMS[$k];
            if (is_nan($v) || $v < $min || $v > $max) {
                $err = $k === 'hb' && ! is_nan($v) && $v > 25 && $v <= 250
                    ? __('bloodcount.err_hb_gl', ['v' => self::fmt($v, 0), 'dl' => self::fmt($v / 10, 1)])
                    : __('bloodcount.err_value', ['what' => __('bloodcount.p_'.$k), 'v' => trim((string) ($in[$k] ?? '')), 'min' => self::fmt($min, $dec), 'max' => self::fmt($max, $dec), 'unit' => $unit]);

                return [];
            }
            $v = round($v, $dec);
            $r = self::range($test, $group, $k);
            $out[$k] = ['value' => $v, 'unit' => $unit, 'low' => $r[0] ?? null, 'high' => $r[1] ?? null, 'flag' => self::flag($k, $v, $r, $group), 'group' => $group];
        }
        if (! $out) {
            return [];
        }
        // the differential: all of it or none
        $diff = self::diffKeys($test);
        $given = array_intersect($diff, array_keys($out));
        if ($given && count($given) < count($diff)) {
            $err = __('bloodcount.err_diff', ['what' => implode(', ', array_map(fn ($k) => __('bloodcount.p_'.$k), array_diff($diff, $given)))]);

            return [];
        }
        if ($given) {
            $sum = array_sum(array_map(fn ($k) => $out[$k]['value'], $given));
            if (abs($sum - 100) > 3) {
                $warn[] = Unusual::warning('fbc_sum', __('bloodcount.w_sum', ['sum' => self::fmt($sum, 1)]));
            }
            // the absolute neutrophil count (granulocytes on a 3-part machine)
            $pct = $out['neut']['value'] ?? ($out['gran']['value'] ?? null);
            if ($pct !== null && isset($out['wbc'])) {
                $anc = round($out['wbc']['value'] * $pct / 100, 2);
                $r = self::range($test, $group, 'anc');
                $out['anc'] = ['value' => $anc, 'unit' => self::PARAMS['anc'][0], 'low' => $r[0] ?? null, 'high' => $r[1] ?? null, 'flag' => self::flag('anc', $anc, $r, $group), 'group' => $group];
            }
        }
        if (isset($out['hb'], $out['hct'])) {
            $ratio = $out['hct']['value'] / max(0.1, $out['hb']['value']);
            if ($ratio < 2.3 || $ratio > 3.9) {
                $warn[] = Unusual::warning('fbc_hct', __('bloodcount.w_hct', ['hb' => self::fmt($out['hb']['value'], 1), 'hct' => self::fmt($out['hct']['value'], 1)]));
            }
        }

        return $out;
    }

    public static function fmt($v, int $dec): string
    {
        $s = number_format((float) $v, max(0, $dec), '.', '');

        return str_contains($s, '.') ? rtrim(rtrim($s, '0'), '.') : $s;
    }

    /** The line's flag: critical when one value is; else the flag of the first value out of range (Hb first). */
    public static function lineFlag(array $vals): ?string
    {
        if (! $vals) {
            return null;
        }
        foreach ($vals as $x) {
            if (str_starts_with($x['flag'], 'critical')) {
                return 'critical';
            }
        }
        foreach ($vals as $x) {
            if ($x['flag'] !== 'normal') {
                return $x['flag'];
            }
        }

        return 'normal';
    }

    public static function arrow(string $flag): string
    {
        return ['low' => ' ↓', 'high' => ' ↑', 'critical_low' => ' ↓↓', 'critical_high' => ' ↑↑'][$flag] ?? '';
    }

    /** "Hb 6.1 g/dL ↓↓ · WBC 14.2 ×10³/µL ↑ · PLT 190 ×10³/µL · …" (out of range first within the main values' order). */
    public static function text(array $vals): string
    {
        $p = [];
        foreach ($vals as $k => $x) {
            $p[] = self::SHORT[$k].' '.self::fmt($x['value'], self::PARAMS[$k][1]).(in_array($x['unit'], ['%'], true) ? '%' : ' '.$x['unit']).self::arrow($x['flag']);
        }

        return implode(' · ', $p);
    }

    /**
     * A correction said briefly: for two blood count texts, only the values that changed, as [from, to]
     * ("Hb 6.1 g/dL ↓↓", "Hb 6.8 g/dL ↓↓"); null when the texts are not blood counts (shown whole as before).
     */
    public static function changes(?string $old, ?string $new): ?array
    {
        $split = function ($t) {
            $out = [];
            foreach (explode(' · ', (string) $t) as $part) {
                if (! preg_match('/^([A-Za-z]+) (.+)$/u', $part, $m)) {
                    return null;
                }
                $out[$m[1]] = $part;
            }

            return $out;
        };
        if (! str_contains((string) $old, ' · ') || ! str_contains((string) $new, ' · ') || ($a = $split($old)) === null || ($b = $split($new)) === null) {
            return null;
        }
        $from = $to = [];
        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $k) {
            if (($a[$k] ?? null) !== ($b[$k] ?? null)) {
                $from[] = $a[$k] ?? $k.' –';
                $to[] = $b[$k] ?? $k.' –';
            }
        }

        return [implode(' · ', $from), implode(' · ', $to)];
    }

    /** Keeps the values of a line, and its text and flag. Values not given any more are taken away. $amend: a correction (who resulted it, and when, stay). */
    public static function save(LabRequestLine $line, array $vals, $contact_id, $business_id, $user_id, bool $amend = false): void
    {
        $now = now();
        DB::table('lab_result_values')->where('lab_request_line_id', $line->id)->whereNotIn('key', array_keys($vals) ?: [''])->delete();
        foreach ($vals as $k => $x) {
            $row = ['business_id' => $business_id, 'lab_request_id' => $line->lab_request_id, 'contact_id' => $contact_id,
                'value' => $x['value'], 'unit' => $x['unit'], 'low' => $x['low'], 'high' => $x['high'], 'flag' => $x['flag'], 'range_group' => $x['group'], 'updated_at' => $now, ];
            $q = DB::table('lab_result_values')->where('lab_request_line_id', $line->id)->where('key', $k);
            if ($q->exists()) {
                $q->update($row);
            } else {
                DB::table('lab_result_values')->insert($row + ['lab_request_line_id' => $line->id, 'key' => $k, 'created_at' => $now]);
            }
        }
        $line->result_value = $vals ? self::text($vals) : null;
        $line->result_flag = self::lineFlag($vals);
        if ($vals && ! $amend) {
            $line->resulted_by = $user_id;
            $line->resulted_at = $now;
        }
        $line->save();
    }

    /** The values kept for lines: [line id => [key => row]], in the order of the parameters. */
    public static function valuesFor($line_ids): array
    {
        if (! self::ready() || ! count($line_ids)) {
            return [];
        }
        $order = array_flip(array_keys(self::PARAMS));
        $out = [];
        foreach (DB::table('lab_result_values')->whereIn('lab_request_line_id', $line_ids)->get() as $r) {
            $out[$r->lab_request_line_id][$r->key] = $r;
        }
        foreach ($out as &$rows) {
            uksort($rows, fn ($a, $b) => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));
        }

        return $out;
    }

    /** The patient's blood count before this one: [key => row] with ->at, or []. */
    public static function before($contact_id, $line_id): array
    {
        if (! self::ready()) {
            return [];
        }
        $prev = DB::table('lab_result_values as v')->join('lab_request_lines as l', 'l.id', '=', 'v.lab_request_line_id')
            ->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->whereNull('r.deleted_at')
            ->where('v.contact_id', $contact_id)->where('v.lab_request_line_id', '<', $line_id)
            ->orderByDesc('v.lab_request_line_id')->value('v.lab_request_line_id');
        if (! $prev) {
            return [];
        }
        $at = DB::table('lab_request_lines')->where('id', $prev)->value('resulted_at');

        return DB::table('lab_result_values')->where('lab_request_line_id', $prev)->get()
            ->mapWithKeys(fn ($r) => [$r->key => (object) ((array) $r + ['at' => $at])])->all();
    }

    /** Hb over the patient's blood counts (oldest first, up to 12): [['t' => 'd/m', 'y' => 6.1]]. */
    public static function hbTrend($contact_id): array
    {
        if (! self::ready()) {
            return [];
        }

        return DB::table('lab_result_values as v')->join('lab_request_lines as l', 'l.id', '=', 'v.lab_request_line_id')
            ->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->whereNull('r.deleted_at')
            ->where('v.contact_id', $contact_id)->where('v.key', 'hb')
            ->orderByDesc('v.lab_request_line_id')->limit(12)->get(['v.value', 'l.resulted_at'])
            ->reverse()->map(fn ($r) => ['t' => $r->resulted_at ? Carbon::parse($r->resulted_at)->format('d/m') : '', 'y' => (float) $r->value])->values()->all();
    }

    /** The ranges a hospital typed in the test's settings: kept only when both ends are numbers and low < high. */
    public static function cleanRanges($in): array
    {
        $out = [];
        foreach (self::GROUPS as $g) {
            foreach (array_keys(self::PARAMS) as $k) {
                $lo = self::num($in[$g][$k][0] ?? '');
                $hi = self::num($in[$g][$k][1] ?? '');
                if ($lo === null || $hi === null || is_nan($lo) || is_nan($hi) || $lo >= $hi) {
                    continue;
                }
                $d = self::RANGES[$g][$k] ?? null;
                if ($d && abs($d[0] - $lo) < 1e-9 && abs($d[1] - $hi) < 1e-9) {
                    continue; // the usual one: nothing to keep
                }
                $out[$g][$k] = [$lo, $hi];
            }
        }

        return $out;
    }
}
