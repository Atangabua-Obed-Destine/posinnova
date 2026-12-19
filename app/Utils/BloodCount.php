<?php

namespace App\Utils;

use App\LabRequestLine;
use App\LabTest;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova laboratory: blood tests entered value by value ("panels") - the full blood count (FBC, NFS), the kidneys
 * and salts (U&E, ionogramme, bilan rénal) and the liver tests (LFT, bilan hépatique).
 *
 * Single-number tests are typed the same way, one box: blood sugar (fasting / random), haemoglobin, creatinine, urea,
 * potassium, sodium, bilirubin - each a "panel" of one value (its key).
 *
 * Kidneys and liver: each laboratory works in its own units (SI: mmol/L, µmol/L; "conventional": mg/dL; the French
 * way: g/L, mg/L), chosen in the test's settings. Ranges and limits are kept in the SI unit and shown in the chosen one.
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
        // kidneys and salts (in the SI unit)
        'urea' => ['mmol/L', 1, 0.3, 100, 'renal'],
        'creat' => ['µmol/L', 0, 10, 3000, 'renal'],
        'na' => ['mmol/L', 0, 90, 200, 'renal'],
        'k' => ['mmol/L', 1, 1, 12, 'renal'],
        'cl' => ['mmol/L', 0, 60, 150, 'renal'],
        'hco3' => ['mmol/L', 0, 2, 60, 'renal'],
        // liver
        'tbil' => ['µmol/L', 0, 0, 1200, 'liver'],
        'dbil' => ['µmol/L', 0, 0, 800, 'liver'],
        'alt' => ['U/L', 0, 1, 20000, 'liver'],
        'ast' => ['U/L', 0, 1, 20000, 'liver'],
        'alp' => ['U/L', 0, 5, 5000, 'liver'],
        'ggt' => ['U/L', 0, 1, 5000, 'liver'],
        'tprot' => ['g/L', 0, 20, 150, 'liver'],
        'alb' => ['g/L', 0, 5, 70, 'liver'],
        // blood sugar (glucose), fasting and random
        'fbs' => ['mmol/L', 1, 1, 60, 'one'],
        'rbs' => ['mmol/L', 1, 1, 60, 'one'],
    ];

    /** Tests of one value: the panel is the value's key. */
    const SINGLES = ['fbs', 'rbs', 'hb', 'creat', 'urea', 'k', 'na', 'tbil'];

    const PANELS = ['fbc', 'renal', 'liver', 'fbs', 'rbs', 'hb', 'creat', 'urea', 'k', 'na', 'tbil'];

    /** Every value a panel may have. */
    const KEYS = [
        'fbc' => ['hb', 'wbc', 'plt', 'rbc', 'hct', 'mcv', 'mch', 'mchc', 'neut', 'lymph', 'mono', 'eos', 'baso', 'gran', 'lym3', 'mid', 'rdw', 'mpv', 'anc'],
        'renal' => ['urea', 'creat', 'na', 'k', 'cl', 'hco3'],
        'liver' => ['tbil', 'dbil', 'alt', 'ast', 'alp', 'ggt', 'tprot', 'alb'],
        'fbs' => ['fbs'], 'rbs' => ['rbs'], 'hb' => ['hb'], 'creat' => ['creat'], 'urea' => ['urea'], 'k' => ['k'], 'na' => ['na'], 'tbil' => ['tbil'],
    ];

    /** The units a laboratory may work in other than SI: key => system => [unit, × to SI, decimals]. */
    const UNITS = [
        'urea' => ['conv' => ['mg/dL', 0.1665, 0], 'fr' => ['g/L', 16.65, 2]],
        'creat' => ['conv' => ['mg/dL', 88.4, 2], 'fr' => ['mg/L', 8.84, 1]],
        'tbil' => ['conv' => ['mg/dL', 17.1, 1], 'fr' => ['mg/L', 1.71, 1]],
        'dbil' => ['conv' => ['mg/dL', 17.1, 1], 'fr' => ['mg/L', 1.71, 1]],
        'tprot' => ['conv' => ['g/dL', 10, 1]],
        'alb' => ['conv' => ['g/dL', 10, 1]],
        'fbs' => ['conv' => ['mg/dL', 0.0555, 0], 'fr' => ['g/L', 5.55, 2]],
        'rbs' => ['conv' => ['mg/dL', 0.0555, 0], 'fr' => ['g/L', 5.55, 2]],
    ];

    const SYSTEMS = ['si', 'conv', 'fr'];

    /** The value drawn over time on the result page. */
    const TREND = ['fbc' => 'hb', 'renal' => 'creat', 'liver' => 'tbil', 'fbs' => 'fbs', 'rbs' => 'rbs', 'hb' => 'hb', 'creat' => 'creat', 'urea' => 'urea', 'k' => 'k', 'na' => 'na', 'tbil' => 'tbil'];

    /** Needed to validate: the blood count's three main values (kidneys, liver: any one value is enough). */
    const REQUIRED = ['fbc' => ['hb', 'wbc', 'plt'], 'renal' => [], 'liver' => [], 'fbs' => ['fbs'], 'rbs' => ['rbs'], 'hb' => ['hb'], 'creat' => ['creat'], 'urea' => ['urea'], 'k' => ['k'], 'na' => ['na'], 'tbil' => ['tbil']];

    const GROUPS = ['newborn', 'infant', 'child', 'man', 'woman'];

    /**
     * Usual normal ranges by group (textbook values; each hospital sets its own machine's in the test's settings).
     * WBC and neutrophils are a little lower in many healthy Africans: the adult WBC starts at 3.5.
     */
    const RANGES = [
        'newborn' => ['hb' => [13.5, 21.5], 'wbc' => [9, 30], 'plt' => [150, 450], 'rbc' => [3.9, 6.3], 'hct' => [42, 65], 'mcv' => [95, 121], 'mch' => [31, 37], 'mchc' => [30, 36],
            'neut' => [40, 80], 'lymph' => [20, 40], 'mono' => [2, 12], 'eos' => [0, 6], 'baso' => [0, 1], 'gran' => [40, 80], 'lym3' => [20, 40], 'mid' => [3, 15], 'rdw' => [11.5, 16], 'mpv' => [7.5, 11.5], 'anc' => [5, 21],
            'urea' => [1, 5], 'creat' => [27, 88], 'na' => [133, 146], 'k' => [3.7, 5.9], 'cl' => [96, 111], 'hco3' => [17, 24], 'tbil' => [0, 205], 'dbil' => [0, 10], 'alt' => [0, 50], 'ast' => [0, 100], 'alp' => [150, 420], 'ggt' => [0, 200], 'tprot' => [46, 70], 'alb' => [28, 44], 'fbs' => [2.6, 5.5], 'rbs' => [2.6, 7.8]],
        'infant' => ['hb' => [10.5, 13.5], 'wbc' => [6, 17.5], 'plt' => [150, 450], 'rbc' => [3.7, 5.3], 'hct' => [33, 39], 'mcv' => [70, 86], 'mch' => [23, 31], 'mchc' => [30, 36],
            'neut' => [20, 45], 'lymph' => [40, 70], 'mono' => [2, 10], 'eos' => [0, 6], 'baso' => [0, 1], 'gran' => [20, 45], 'lym3' => [40, 70], 'mid' => [3, 15], 'rdw' => [11.5, 15], 'mpv' => [7.5, 11.5], 'anc' => [1, 8.5],
            'urea' => [1.4, 5.4], 'creat' => [18, 35], 'na' => [133, 145], 'k' => [4.1, 5.3], 'cl' => [98, 107], 'hco3' => [18, 25], 'tbil' => [0, 21], 'dbil' => [0, 5], 'alt' => [0, 45], 'ast' => [0, 60], 'alp' => [150, 420], 'ggt' => [0, 60], 'tprot' => [51, 73], 'alb' => [33, 47], 'fbs' => [3.3, 5.5], 'rbs' => [3.3, 7.8]],
        'child' => ['hb' => [11.5, 15.5], 'wbc' => [5, 13], 'plt' => [150, 450], 'rbc' => [4, 5.2], 'hct' => [35, 45], 'mcv' => [77, 95], 'mch' => [25, 33], 'mchc' => [31, 37],
            'neut' => [30, 60], 'lymph' => [30, 55], 'mono' => [2, 10], 'eos' => [0, 6], 'baso' => [0, 1], 'gran' => [30, 60], 'lym3' => [30, 55], 'mid' => [3, 15], 'rdw' => [11.5, 14.5], 'mpv' => [7.5, 11.5], 'anc' => [1.5, 8],
            'urea' => [1.8, 6.4], 'creat' => [27, 62], 'na' => [135, 145], 'k' => [3.5, 5], 'cl' => [98, 107], 'hco3' => [20, 28], 'tbil' => [0, 21], 'dbil' => [0, 5], 'alt' => [0, 40], 'ast' => [0, 50], 'alp' => [100, 400], 'ggt' => [0, 40], 'tprot' => [60, 80], 'alb' => [35, 50], 'fbs' => [3.3, 5.5], 'rbs' => [3.3, 7.8]],
        'man' => ['hb' => [13, 17], 'wbc' => [3.5, 10], 'plt' => [150, 400], 'rbc' => [4.5, 5.9], 'hct' => [40, 52], 'mcv' => [80, 100], 'mch' => [27, 33], 'mchc' => [32, 36],
            'neut' => [40, 75], 'lymph' => [20, 45], 'mono' => [2, 10], 'eos' => [1, 6], 'baso' => [0, 1], 'gran' => [50, 70], 'lym3' => [20, 45], 'mid' => [3, 15], 'rdw' => [11.5, 14.5], 'mpv' => [7.5, 11.5], 'anc' => [1.5, 7],
            'urea' => [2.5, 7.8], 'creat' => [62, 106], 'na' => [135, 145], 'k' => [3.5, 5.1], 'cl' => [98, 107], 'hco3' => [22, 29], 'tbil' => [0, 21], 'dbil' => [0, 5], 'alt' => [0, 45], 'ast' => [0, 40], 'alp' => [40, 130], 'ggt' => [0, 60], 'tprot' => [60, 80], 'alb' => [35, 50], 'fbs' => [3.9, 5.5], 'rbs' => [3.9, 7.8]],
        'woman' => ['hb' => [12, 15.5], 'wbc' => [3.5, 10], 'plt' => [150, 400], 'rbc' => [4, 5.2], 'hct' => [36, 46], 'mcv' => [80, 100], 'mch' => [27, 33], 'mchc' => [32, 36],
            'neut' => [40, 75], 'lymph' => [20, 45], 'mono' => [2, 10], 'eos' => [1, 6], 'baso' => [0, 1], 'gran' => [50, 70], 'lym3' => [20, 45], 'mid' => [3, 15], 'rdw' => [11.5, 14.5], 'mpv' => [7.5, 11.5], 'anc' => [1.5, 7],
            'urea' => [2.5, 7.8], 'creat' => [44, 80], 'na' => [135, 145], 'k' => [3.5, 5.1], 'cl' => [98, 107], 'hco3' => [22, 29], 'tbil' => [0, 21], 'dbil' => [0, 5], 'alt' => [0, 35], 'ast' => [0, 35], 'alp' => [35, 105], 'ggt' => [0, 40], 'tprot' => [60, 80], 'alb' => [35, 50], 'fbs' => [3.9, 5.5], 'rbs' => [3.9, 7.8]],
    ];

    /** Values that call the doctor at once: key => [below, above] (null: no limit). Newborns have their own high Hb and WBC. */
    const CRITICAL = ['hb' => [7, 20], 'wbc' => [2, 30], 'plt' => [50, 1000], 'anc' => [0.5, null],
        'k' => [2.8, 6.2], 'na' => [120, 160], 'hco3' => [10, 40], 'creat' => [null, 442], 'fbs' => [2.5, 25], 'rbs' => [2.5, 25]];

    /** A newborn: its own Hb, WBC and potassium; jaundice (bilirubin over 257 µmol/L = 15 mg/dL) calls the doctor. */
    const CRITICAL_NEWBORN = ['hb' => [10, 24], 'wbc' => [5, 40], 'k' => [2.5, 7], 'tbil' => [null, 257], 'fbs' => [2.6, 20], 'rbs' => [2.6, 20]];

    /** The names a laboratory gives these tests. */
    const NAMES = [
        'fbc' => '/full\s*blood\s*count|complete\s*blood\s*count|blood\s*count|num[eé]ration\s*formule|h[eé]mogramme|\b(nfs|fbc|cbc)\b/iu',
        'renal' => '/\bu\s*(&|and|et|\/)\s*e\b|ur[eé]e?a?\s*(&|and|et)\s*[eé]lectrolytes?|[eé]lectrolytes|ionogramme|kidney\s*function|renal\s*function|fonction\s*r[eé]nale|bilan\s*r[eé]nal|\b(rft|kft|ue)\b/iu',
        'liver' => '/liver\s*function|hepatic\s*(panel|function)|fonction\s*h[eé]patique|bilan\s*h[eé]patique|\blfts?\b/iu',
        // one value (checked after the panels, and never when NOT_SINGLE says it is something else)
        'fbs' => '/fasting\s*(blood\s*|plasma\s*)?(sugar|glucose)|\bfbs\b|\bfbg\b|\bfpg\b|glyc[eé]mie\s*[àa]\s*jeun|\bgaj\b/iu',
        'rbs' => '/random\s*(blood\s*)?(sugar|glucose)|\brbs\b|\brbg\b|blood\s*(sugar|glucose)|glyc[eé]mie|\bglucose\b|post\s*-?\s*prandial/iu',
        'hb' => '/^\s*(taux\s*d\W?)?(h(ae|e|a)?moglobin[e]?|h[eé]moglobine|hb|hgb)(\s*(level|rate|taux))?\s*(\(.*\))?\s*$/iu',
        'creat' => '/^\s*(serum\s*|blood\s*|plasma\s*)?cr[eé]atinine?(\s*(s[eé]rique|sanguine))?\s*(\(.*\))?\s*$|cr[eé]atinin[eé]mie/iu',
        'urea' => '/^\s*(serum\s*|blood\s*|plasma\s*)?ur[eé]e?a?(\s*(s[eé]rique|sanguine))?\s*(\(.*\))?\s*$|ur[eé]mie/iu',
        'k' => '/^\s*(serum\s*|plasma\s*)?potassium(\s*(s[eé]rique|sanguin))?\s*(\(.*\))?\s*$|kali[eé]mie/iu',
        'na' => '/^\s*(serum\s*|plasma\s*)?sodium(\s*(s[eé]rique|sanguin))?\s*(\(.*\))?\s*$|natr[eé]mie/iu',
        'tbil' => '/bilirubin|bilirubine/iu',
    ];

    /** Names that look like a one-value test but are another thing (urine, tolerance test, HbA1c, electrophoresis...). */
    const NOT_SINGLE = '/urin|tol[eé]ran|ogtt|hgpo|provoqu|a1c|glyqu|glycat|glycos|electro|[eé]lectro|genotyp|sickle|falciform|\bcsf\b|\blcr\b|liquid|clearance|ratio|direct|conjug|indirect|fr[ae]ction|profile|profil|curve|courbe|cycle|phosphat|g6pd|dehydrog|d[eé]shydrog/iu';

    /** The words of the text kept on the line (short, both languages read them). */
    const SHORT = ['hb' => 'Hb', 'wbc' => 'WBC', 'plt' => 'PLT', 'rbc' => 'RBC', 'hct' => 'Hct', 'mcv' => 'MCV', 'mch' => 'MCH', 'mchc' => 'MCHC',
        'neut' => 'Neut', 'lymph' => 'Lymph', 'mono' => 'Mono', 'eos' => 'Eos', 'baso' => 'Baso', 'gran' => 'Gran', 'lym3' => 'Lymph', 'mid' => 'Mid', 'rdw' => 'RDW', 'mpv' => 'MPV', 'anc' => 'ANC',
        'urea' => 'Urea', 'creat' => 'Creat', 'na' => 'Na', 'k' => 'K', 'cl' => 'Cl', 'hco3' => 'HCO3',
        'tbil' => 'T.Bil', 'dbil' => 'D.Bil', 'alt' => 'ALT', 'ast' => 'AST', 'alp' => 'ALP', 'ggt' => 'GGT', 'tprot' => 'Prot', 'alb' => 'Alb',
        'fbs' => 'Glucose', 'rbs' => 'Glucose'];

    private static $ready;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('lab_result_values') && Schema::hasColumn('lab_tests', 'panel');
    }

    /** Which panel this test is typed as: set by hand (lab_tests.panel; 'text' = none), else found by its name or code. */
    public static function panelOf($test): ?string
    {
        if (! $test || ! self::ready()) {
            return null;
        }
        if (in_array($test->panel, self::PANELS, true)) {
            return $test->panel;
        }
        if ($test->panel === 'text') {
            return null;
        }
        $name = (string) $test->name.' '.(string) $test->code;
        foreach (self::NAMES as $p => $re) {
            if (in_array($p, self::SINGLES, true)) {
                // a one-value test: by its name only (a code like HB may be hepatitis B), never something else that mentions it
                if (preg_match(self::NOT_SINGLE, (string) $test->name) || ! preg_match($re, (string) $test->name)) {
                    continue;
                }

                return $p;
            }
            if (preg_match($re, $name)) {
                return $p;
            }
        }

        return null;
    }

    /** Is this test entered as a blood count? */
    public static function isFbc($test): bool
    {
        return self::panelOf($test) === 'fbc';
    }

    /** The test a request line is read with: its catalogue entry, else one made of the line's name (a test since taken away). */
    public static function testOf(LabRequestLine $line)
    {
        return $line->labTest ?: new LabTest(['name' => (string) $line->test_name]);
    }

    /** Is this line typed value by value (any panel)? */
    public static function isLine(LabRequestLine $line): bool
    {
        return self::panelOf(self::testOf($line)) !== null;
    }

    public static function panelOfLine(LabRequestLine $line): ?string
    {
        return self::panelOf(self::testOf($line));
    }

    /** The values that a validated panel needs and that are missing: [labels]. */
    public static function missing(array $vals, string $panel = 'fbc'): array
    {
        return array_values(array_map(fn ($k) => __('bloodcount.p_'.$k), array_diff(self::REQUIRED[$panel] ?? [], array_keys($vals))));
    }

    /** The words heading a panel. */
    public static function title(?string $panel): string
    {
        if (in_array($panel, self::SINGLES, true)) {
            return __('bloodcount.p_'.$panel);
        }

        return __(in_array($panel, ['renal', 'liver'], true) ? 'bloodcount.t_'.$panel : 'bloodcount.title');
    }

    /** "Correct the blood count / the kidney tests / the blood sugar". */
    public static function amendTitle(?string $panel): string
    {
        if (in_array($panel, self::SINGLES, true)) {
            return __('bloodcount.amend_title_one', ['what' => __('bloodcount.p_'.$panel)]);
        }

        return __(in_array($panel, ['renal', 'liver'], true) ? 'bloodcount.amend_title_'.$panel : 'bloodcount.amend_title');
    }

    /** "Last kidney tests: 12/03/2026" above the boxes (one value: "Last result"). */
    public static function beforeLabel(string $panel, string $date): string
    {
        $k = $panel === 'fbc' ? 'before_on' : (in_array($panel, self::SINGLES, true) ? 'before_on_one' : 'before_on_'.$panel);

        return __('bloodcount.'.$k, ['date' => $date]);
    }

    /** The test settings' words for a panel: its choice in the list, "recognised by its name", a unit system. */
    public static function setLabel(string $panel): string
    {
        return in_array($panel, self::SINGLES, true) ? __('bloodcount.set_one', ['what' => __('bloodcount.p_'.$panel)]) : __('bloodcount.set_'.$panel);
    }

    public static function autoNowLabel(string $panel): string
    {
        if (in_array($panel, self::SINGLES, true)) {
            return __('bloodcount.set_auto_now_one', ['what' => __('bloodcount.p_'.$panel)]);
        }

        return __($panel === 'fbc' ? 'bloodcount.set_auto_now' : 'bloodcount.set_auto_now_'.$panel);
    }

    public static function unitLabel(string $sys, string $panel): string
    {
        if (in_array($panel, self::SINGLES, true)) {
            return $sys === 'si' ? __('bloodcount.u_si_one', ['u' => self::PARAMS[$panel][0]]) : (self::UNITS[$panel][$sys][0] ?? $sys);
        }

        return __('bloodcount.u_'.$sys.'_'.$panel);
    }

    /** The unit systems offered for a panel (SI always; the others when one of its values has them). */
    public static function systemsFor(string $panel): array
    {
        return array_values(array_filter(self::SYSTEMS, fn ($u) => $u === 'si' || collect(self::KEYS[$panel] ?? [])->contains(fn ($k) => isset(self::UNITS[$k][$u]))));
    }

    /** The unit a value is typed in for this test: [unit, × to SI, decimals]. */
    public static function unit($test, string $key): array
    {
        $sys = self::options($test)['units'];

        return self::UNITS[$key][$sys] ?? [self::PARAMS[$key][0], 1, self::PARAMS[$key][1]];
    }

    /** The decimals of a value kept in a given unit. */
    public static function decFor(string $key, ?string $unit): int
    {
        foreach (self::UNITS[$key] ?? [] as [$u, , $d]) {
            if ($u === $unit) {
                return $d;
            }
        }

        return self::PARAMS[$key][1] ?? 2;
    }

    /** An SI number shown in another unit, rounded as that unit is written (creatinine 62 µmol/L = 7.0 mg/L). */
    public static function shown($x, float $factor, int $dec): ?float
    {
        return $x === null ? null : ($factor == 1 ? (float) $x : round($x / $factor, $dec));
    }

    /** What the entry box of a value needs, in the test's unit: unit, decimals, plausible min/max, range, critical limits, part, needed. */
    public static function spec($test, string $key, ?string $group): array
    {
        [$unit, $f, $dec] = self::unit($test, $key);
        $r = self::rangeBase($test, $group, $key);
        $c = (($group === 'newborn' ? self::CRITICAL_NEWBORN : []) + self::CRITICAL)[$key] ?? [null, null];

        return ['unit' => $unit, 'dec' => $dec, 'min' => self::shown(self::PARAMS[$key][2], $f, $dec), 'max' => self::shown(self::PARAMS[$key][3], $f, $dec),
            'low' => self::shown($r[0] ?? null, $f, $dec), 'high' => self::shown($r[1] ?? null, $f, $dec),
            'clo' => self::shown($c[0], $f, $dec), 'chi' => self::shown($c[1], $f, $dec), 'part' => self::PARAMS[$key][4],
            'required' => in_array($key, self::REQUIRED[self::panelOfKey($key)] ?? [], true), ];
    }

    public static function panelOfKey(string $key): ?string
    {
        foreach (self::KEYS as $p => $keys) {
            if (in_array($key, $keys, true)) {
                return $p;
            }
        }

        return null;
    }

    /** The test's choices:['diff' => '5' | '3' | 'none', 'extra' => ['rdw', 'mpv'], 'ranges' => [group => [key => [low, high]]]]. */
    public static function options($test): array
    {
        $o = $test && $test->panel_options ? (is_array($test->panel_options) ? $test->panel_options : (json_decode($test->panel_options, true) ?: [])) : [];

        return ['diff' => in_array($o['diff'] ?? '5', ['5', '3', 'none'], true) ? ($o['diff'] ?? '5') : '5',
            'extra' => array_values(array_intersect((array) ($o['extra'] ?? ['rdw']), ['rdw', 'mpv'])),
            'units' => in_array($o['units'] ?? null, self::SYSTEMS, true) ? $o['units'] : self::unitsFromText($test->unit ?? null),
            'ranges' => is_array($o['ranges'] ?? null) ? $o['ranges'] : []];
    }

    /** Units not chosen yet: those already written on the test (mg/dl: the American way; g/l, mg/l: the French way). */
    private static function unitsFromText($unit): string
    {
        $u = strtolower(str_replace([' ', 'µ'], ['', 'u'], (string) $unit));

        return str_contains($u, 'mg/dl') ? 'conv' : (in_array($u, ['g/l', 'mg/l'], true) ? 'fr' : 'si');
    }

    /** The values asked, in order. */
    public static function keys($test): array
    {
        $panel = self::panelOf($test) ?? 'fbc';
        if ($panel !== 'fbc') {
            return self::KEYS[$panel];
        }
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

    /** The normal range of a value for a group, in the test's unit (the hospital's own when set); no group: the widest adult one. */
    public static function range($test, ?string $group, string $key): ?array
    {
        $r = self::rangeBase($test, $group, $key);
        if (! $r) {
            return null;
        }
        [, $f, $dec] = self::unit($test, $key);

        return [self::shown($r[0], $f, $dec), self::shown($r[1], $f, $dec)];
    }

    /** The same in SI (the hospital's own ranges are kept in SI). */
    public static function rangeBase($test, ?string $group, string $key): ?array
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
        $out = $base = [];
        foreach (self::keys($test) as $k) {
            $v = self::num($in[$k] ?? '');
            if ($v === null) {
                continue;
            }
            [$unit, $f, $dec] = self::unit($test, $k);
            [, , $min, $max] = self::PARAMS[$k];
            if (is_nan($v) || $v * $f < $min - 1e-9 || $v * $f > $max + 1e-9) {
                $err = $k === 'hb' && ! is_nan($v) && $v > 25 && $v <= 250
                    ? __('bloodcount.err_hb_gl', ['v' => self::fmt($v, 0), 'dl' => self::fmt($v / 10, 1)])
                    : (self::unitHint($k, $v, $unit, $f, $dec)
                        ?? __('bloodcount.err_value', ['what' => __('bloodcount.p_'.$k), 'v' => trim((string) ($in[$k] ?? '')), 'min' => self::fmt($min / $f, $dec), 'max' => self::fmt($max / $f, $dec), 'unit' => $unit]));

                return [];
            }
            $v = round($v, $dec);
            $base[$k] = $v * $f;
            $r = self::rangeBase($test, $group, $k);
            $out[$k] = ['value' => $v, 'unit' => $unit, 'low' => self::shown($r[0] ?? null, $f, $dec), 'high' => self::shown($r[1] ?? null, $f, $dec),
                'flag' => self::flag($k, $v * $f, $r, $group), 'group' => $group, ];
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
                $warn[] = Unusual::warning('fbc_hct', __('bloodcount.w_hct', ['hb' => self::out($out['hb']['value'], 1), 'hct' => self::out($out['hct']['value'], 1)]));
            }
        }
        // a high potassium is often a sample that waited or was shaken (burst red cells): the lab looks before the doctor runs
        if (isset($base['k']) && $base['k'] >= 6.0) {
            $warn[] = Unusual::warning('k_haem', __('bloodcount.w_haem', ['k' => self::out($out['k']['value'], 1)]));
        }
        if (isset($base['dbil'], $base['tbil']) && $base['dbil'] > $base['tbil'] + 1e-9) {
            $warn[] = Unusual::warning('bil', __('bloodcount.w_bil'));
        }
        if (isset($base['alb'], $base['tprot']) && $base['alb'] > $base['tprot'] + 1e-9) {
            $warn[] = Unusual::warning('alb', __('bloodcount.w_alb'));
        }
        // very low or very high - but normal in another unit (creatinine 62 typed in mg/L from a paper in µmol/L), or so far
        // out that it is more likely another unit where it is not dangerous (fasting sugar 1.1: g/L, not mmol/L): asked
        // before the doctor is called. An ordinary dangerous value (sugar 2.2 mmol/L) is not questioned.
        $crit = ($group === 'newborn' ? self::CRITICAL_NEWBORN : []) + self::CRITICAL;
        foreach ($out as $k => $x) {
            if (! str_starts_with($x['flag'], 'critical') || ! isset(self::UNITS[$k])) {
                continue;
            }
            $r = self::rangeBase($test, $group, $k);
            [$clo, $chi] = $crit[$k] ?? [null, null];
            $si = $base[$k];
            $far = ($clo !== null && $si < $clo / 2) || ($chi !== null && $si > $chi * 2);
            $all = ['si' => [self::PARAMS[$k][0], 1, self::PARAMS[$k][1]]] + self::UNITS[$k];
            foreach ($all as [$u2, $f2]) {
                $o = $x['value'] * $f2;
                $normal = $r && $o >= $r[0] && $o <= $r[1];
                $safe = $o >= self::PARAMS[$k][2] && $o <= self::PARAMS[$k][3] && ($clo === null || $o >= $clo) && ($chi === null || $o <= $chi);
                if ($u2 !== $x['unit'] && ($normal || ($far && $safe))) {
                    $warn[] = Unusual::warning('unit_'.$k, __('bloodcount.w_unit', ['what' => __('bloodcount.p_'.$k), 'v' => self::out($x['value'], self::decFor($k, $x['unit'])), 'unit' => $x['unit'], 'other' => $u2]));
                    break;
                }
            }
        }

        return $out;
    }

    /** A number that is right in another unit: "type it in the test's unit (that is X), or change the unit in the test's settings". */
    private static function unitHint(string $k, float $v, string $unit, float $f, int $dec): ?string
    {
        if (is_nan($v)) {
            return null;
        }
        $all = ['si' => [self::PARAMS[$k][0], 1, self::PARAMS[$k][1]]] + (self::UNITS[$k] ?? []);
        foreach ($all as [$u2, $f2]) {
            if ($u2 !== $unit && $v * $f2 >= self::PARAMS[$k][2] && $v * $f2 <= self::PARAMS[$k][3]) {
                return __('bloodcount.err_unit', ['what' => __('bloodcount.p_'.$k), 'v' => self::fmt($v, 3), 'unit' => $unit, 'other' => $u2,
                    'conv' => self::fmt($v * $f2 / $f, $dec), ]);
            }
        }

        return null;
    }

    /**
     * A result as the laboratory writes it: always its decimals (potassium 5.0, glucose 0.70 g/L, Hb 12.0). $extra more
     * decimals are kept only when they say something (a range of 0.29 – 1.23 mg/dL; 3.5 stays 3.5).
     */
    public static function out($v, int $dec, int $extra = 0): string
    {
        $dec = max(0, $dec);
        $s = number_format((float) $v, $dec + max(0, $extra), '.', '');
        for ($i = 0; $i < $extra && str_ends_with($s, '0'); $i++) {
            $s = substr($s, 0, -1);
        }

        return rtrim($s, '.');
    }

    /** A number as typed (an error message about what was typed): no zeros at the end. */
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
            $p[] = self::SHORT[$k].' '.self::out($x['value'], self::decFor($k, $x['unit'])).(in_array($x['unit'], ['%'], true) ? '%' : ' '.$x['unit']).self::arrow($x['flag']);
        }

        return implode(' · ', $p);
    }

    /** For an alert: only the very low / very high values of a value-by-value result ("K 6.9 mmol/L ↑↑"); any other text whole. */
    public static function criticalPart(string $text): string
    {
        if (! str_contains($text, ' · ')) {
            return $text;
        }
        $c = array_filter(explode(' · ', $text), fn ($p) => str_contains($p, '↑↑') || str_contains($p, '↓↓'));

        return $c ? implode(' · ', $c) : $text;
    }

    /**
     * A correction said briefly: for two blood count texts, only the values that changed, as [from, to]
     * ("Hb 6.1 g/dL ↓↓", "Hb 6.8 g/dL ↓↓"); null when the texts are not blood counts (shown whole as before).
     */
    /** Two result texts saying the same ("K 5 mmol/L" written before results kept their decimals = "K 5.0 mmol/L"). */
    public static function sameText(?string $a, ?string $b): bool
    {
        return self::plain($a) === self::plain($b);
    }

    private static function plain(?string $t): string
    {
        return (string) preg_replace_callback('/\d+\.\d+/', fn ($m) => rtrim(rtrim($m[0], '0'), '.'), (string) $t);
    }

    public static function changes(?string $old, ?string $new): ?array
    {
        $split = function ($t) {
            $out = [];
            foreach (explode(' · ', (string) $t) as $part) {
                if (! preg_match('/^(\S+) (.+)$/u', $part, $m)) {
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
            if (! isset($a[$k], $b[$k]) || self::plain($a[$k]) !== self::plain($b[$k])) {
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

    /**
     * The patient's same panel before this one: [key => row] with ->at (and ->where for a result from another facility),
     * or []. $line_id: a result of ours ($outside_id null); $outside_id: a result brought from elsewhere. The latest
     * before it, ours or from elsewhere (by date).
     */
    public static function before($contact_id, $line_id, string $panel = 'fbc', ?int $outside_id = null): array
    {
        if (! self::ready()) {
            return [];
        }
        $keys = self::KEYS[$panel] ?? ['hb'];
        $upTo = null; // the day of the result looked at
        if ($outside_id) {
            $upTo = DB::table('clinic_outside_tests')->where('id', $outside_id)->value('result_date') ?: today()->toDateString();
        } elseif ($line_id) {
            $upTo = Carbon::parse(DB::table('lab_request_lines')->where('id', $line_id)->value('resulted_at') ?: now())->toDateString();
        }
        $prev = DB::table('lab_result_values as v')->join('lab_request_lines as l', 'l.id', '=', 'v.lab_request_line_id')
            ->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->whereNull('r.deleted_at')
            ->where('v.contact_id', $contact_id)->whereIn('v.key', $keys)
            ->when($line_id && ! $outside_id, fn ($q) => $q->where('v.lab_request_line_id', '<', $line_id))
            ->when($outside_id, fn ($q) => $q->whereNotNull('l.resulted_at')->where('l.resulted_at', '<', Carbon::parse($upTo)->addDay()->toDateString()))
            ->orderByDesc('v.lab_request_line_id')->value('v.lab_request_line_id');
        $at = $prev ? DB::table('lab_request_lines')->where('id', $prev)->value('resulted_at') : null;
        $out = null;
        if (self::outsideReady()) {
            $out = DB::table('lab_result_values as v')->join('clinic_outside_tests as o', 'o.id', '=', 'v.outside_test_id')
                ->where('o.status', 'received')->where('v.contact_id', $contact_id)->whereIn('v.key', $keys)
                ->when($outside_id, fn ($q) => $q->where('o.id', '!=', $outside_id)->where(fn ($w) => $w->where('o.result_date', '<', $upTo)->orWhere(fn ($x) => $x->where('o.result_date', $upTo)->where('o.id', '<', $outside_id))))
                ->when(! $outside_id && $upTo, fn ($q) => $q->where('o.result_date', '<=', $upTo))
                ->orderByDesc('o.result_date')->orderByDesc('o.id')->first(['o.id', 'o.result_date', 'o.done_at_facility']);
        }
        if ($out && (! $prev || $out->result_date > Carbon::parse($at)->toDateString())) {
            return DB::table('lab_result_values')->where('outside_test_id', $out->id)->whereIn('key', $keys)->get()
                ->mapWithKeys(fn ($r) => [$r->key => (object) ((array) $r + ['at' => $out->result_date, 'where' => $out->done_at_facility])])->all();
        }
        if (! $prev) {
            return [];
        }

        return DB::table('lab_result_values')->where('lab_request_line_id', $prev)->whereIn('key', $keys)->get()
            ->mapWithKeys(fn ($r) => [$r->key => (object) ((array) $r + ['at' => $at])])->all();
    }

    // ------------------------------------------------------------------ results brought from another facility

    public static function outsideReady(): bool
    {
        return self::ready() && Schema::hasColumn('lab_result_values', 'outside_test_id');
    }

    private static function baseOfOutside($t)
    {
        return ($t->lab_test_id ? LabTest::find($t->lab_test_id) : null) ?: new LabTest(['name' => (string) $t->name]);
    }

    /** The panel of a laboratory test done in another facility (App\ClinicOutsideTest), or null. */
    public static function panelOfOutside($t): ?string
    {
        if (! $t || $t->kind !== 'lab' || ! self::outsideReady()) {
            return null;
        }

        return self::panelOf(self::baseOfOutside($t));
    }

    /**
     * The test a paper from another facility is read with: the usual normal ranges (not our machine's), the units or the
     * white cell differential printed on the paper (default: as our own test), RDW and MPV boxes offered.
     */
    public static function testForOutside($t, ?string $units = null, ?string $diff = null): LabTest
    {
        $base = self::baseOfOutside($t);
        $o = self::options($base);

        return new LabTest(['name' => $base->name, 'code' => $base->code, 'panel' => self::panelOf($base), 'panel_options' => json_encode([
            'units' => in_array($units, self::SYSTEMS, true) ? $units : $o['units'],
            'diff' => in_array($diff, ['5', '3', 'none'], true) ? $diff : $o['diff'],
            'extra' => ['rdw', 'mpv'], ])]);
    }

    /** Keeps the values of a result brought from elsewhere (they replace any kept before). */
    public static function saveOutside($t, array $vals): void
    {
        $now = now();
        DB::table('lab_result_values')->where('outside_test_id', $t->id)->delete();
        foreach ($vals as $k => $x) {
            DB::table('lab_result_values')->insert(['business_id' => $t->business_id, 'lab_request_id' => null, 'lab_request_line_id' => null,
                'outside_test_id' => $t->id, 'contact_id' => $t->contact_id, 'key' => $k, 'value' => $x['value'], 'unit' => $x['unit'],
                'low' => $x['low'], 'high' => $x['high'], 'flag' => $x['flag'], 'range_group' => $x['group'], 'created_at' => $now, 'updated_at' => $now, ]);
        }
    }

    /** The values kept for a result from elsewhere: [key => row], in the order of the parameters. */
    /** The units and white cell differential the saved values were typed in: ['units' => si|conv|fr, 'diff' => 5|3|null]. */
    public static function paperOf(array $rows): array
    {
        $units = 'si';
        foreach ($rows as $k => $r) {
            foreach (self::UNITS[$k] ?? [] as $sys => [$u]) {
                if ($u === $r->unit) {
                    $units = $sys;
                    break 2;
                }
            }
        }

        return ['units' => $units, 'diff' => isset($rows['neut']) ? '5' : (isset($rows['gran']) ? '3' : null)]; // none typed: as the test
    }

    public static function valuesForOutside($id): array
    {
        if (! self::outsideReady()) {
            return [];
        }
        $order = array_flip(array_keys(self::PARAMS));

        return DB::table('lab_result_values')->where('outside_test_id', $id)->get()
            ->sortBy(fn ($r) => $order[$r->key] ?? 99)->keyBy('key')->all();
    }

    /** Hb over the patient's blood counts (oldest first, up to 12): [['t' => 'd/m', 'y' => 6.1]]. */
    public static function hbTrend($contact_id): array
    {
        return self::trend($contact_id, 'hb');
    }

    /** One value over time (oldest first, up to 12), in the unit of the latest: [['t' => 'd/m', 'y' => ..., 'unit' => ...]]. */
    public static function trend($contact_id, string $key): array
    {
        if (! self::ready()) {
            return [];
        }
        $rows = DB::table('lab_result_values as v')->join('lab_request_lines as l', 'l.id', '=', 'v.lab_request_line_id')
            ->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->whereNull('r.deleted_at')
            ->where('v.contact_id', $contact_id)->where('v.key', $key)
            ->orderByDesc('v.lab_request_line_id')->limit(12)->get(['v.value', 'v.unit', 'l.resulted_at', 'v.lab_request_line_id as n'])
            ->map(fn ($r) => (object) ['value' => $r->value, 'unit' => $r->unit, 'at' => (string) $r->resulted_at, 'n' => $r->n]);
        if (self::outsideReady()) { // results brought from elsewhere, on their date
            $rows = $rows->concat(DB::table('lab_result_values as v')->join('clinic_outside_tests as o', 'o.id', '=', 'v.outside_test_id')
                ->where('o.status', 'received')->where('v.contact_id', $contact_id)->where('v.key', $key)
                ->orderByDesc('o.result_date')->limit(12)->get(['v.value', 'v.unit', 'o.result_date', 'o.id'])
                ->map(fn ($r) => (object) ['value' => $r->value, 'unit' => $r->unit, 'at' => (string) $r->result_date, 'n' => $r->id]));
        }
        $rows = $rows->sortByDesc(fn ($r) => $r->at.sprintf('|%012d', $r->n))->take(12)->values();
        $unit = optional($rows->first())->unit;

        return $rows->where('unit', $unit)->reverse()->map(fn ($r) => ['t' => $r->at ? Carbon::parse($r->at)->format('d/m') : '', 'y' => (float) $r->value, 'unit' => $r->unit])->values()->all();
    }

    /** The trend drawn for a panel: [key, points, the critical limit in their unit or null]. */
    public static function trendFor($contact_id, ?string $panel): array
    {
        $k = self::TREND[$panel ?: 'fbc'] ?? 'hb';
        $pts = self::trend($contact_id, $k);
        $f = 1;
        foreach (self::UNITS[$k] ?? [] as [$u, $fx]) {
            if ($pts && $u === end($pts)['unit']) {
                $f = $fx;
            }
        }
        $c = self::CRITICAL[$k] ?? [null, null];
        $lim = $c[0] ?? $c[1];

        return [$k, $pts, $lim === null ? null : round($lim / $f, 2)];
    }

    /**
     * The ranges a hospital typed in the test's settings, in the test's unit ($test: the test with its new panel and
     * units). Kept in SI, only when both ends are numbers, low < high, and they are not the usual ones.
     */
    public static function cleanRanges($in, $test = null): array
    {
        $panel = $test ? (self::panelOf($test) ?? 'fbc') : 'fbc';
        $out = [];
        foreach (self::GROUPS as $g) {
            foreach (self::KEYS[$panel] as $k) {
                $lo = self::num($in[$g][$k][0] ?? '');
                $hi = self::num($in[$g][$k][1] ?? '');
                if ($lo === null || $hi === null || is_nan($lo) || is_nan($hi) || $lo >= $hi) {
                    continue;
                }
                [, $f, $dec] = $test ? self::unit($test, $k) : [null, 1, self::PARAMS[$k][1]];
                $d = self::RANGES[$g][$k] ?? null;
                if ($d && abs(self::shown($d[0], $f, $dec) - $lo) < 1e-9 && abs(self::shown($d[1], $f, $dec) - $hi) < 1e-9) {
                    continue; // the usual one: nothing to keep
                }
                $out[$g][$k] = $f == 1 ? [$lo, $hi] : [round($lo * $f, 4), round($hi * $f, 4)];
            }
        }

        return $out;
    }
}
