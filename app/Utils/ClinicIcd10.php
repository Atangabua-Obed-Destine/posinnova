<?php

namespace App\Utils;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: ICD-10 coded diagnoses and what the ministry asks for with them.
 *
 *  - icd10_codes: the built-in list (business_id 0, from database/data/icd10_cameroon.php, English and French titles,
 *    search words, the line of the monthly morbidity report it counts on, and its notifiable disease if any).
 *  - consultation_diagnoses: the codes a doctor picked on a consultation (primary first, confirmed or suspected, new
 *    case or follow-up), with the group and the notifiable disease copied at that moment, so reports read one table.
 *  - MAPE (maladies à potentiel épidémique): a notifiable disease coded on a consultation shows the doctor "tell the
 *    district"; those to report at once stay in the activity bubble of whoever holds the public-health reports until
 *    someone marks them notified. The weekly MAPE report lists every disease, with zeros.
 */
class ClinicIcd10
{
    /** Morbidity report lines, in the order printed. */
    const GROUPS = ['malaria_simple', 'malaria_severe', 'malaria_pregnancy', 'typhoid', 'diarrhoea', 'dysentery', 'cholera', 'ari_upper', 'pneumonia',
        'influenza', 'tb', 'hiv', 'sti', 'hepatitis', 'worms', 'schistosomiasis', 'other_infection', 'skin', 'eye', 'ent', 'dental', 'uti', 'kidney',
        'hypertension', 'heart', 'stroke', 'diabetes', 'endocrine', 'asthma_copd', 'sickle_cell', 'anaemia', 'malnutrition', 'mental', 'neuro',
        'digestive', 'surgical_abdomen', 'musculoskeletal', 'cancer', 'pregnancy', 'abortion', 'delivery', 'gynaecology', 'neonatal', 'congenital',
        'injury_road', 'injury_other', 'burns', 'poisoning', 'bites', 'symptoms', 'preventive', 'other'];

    /** Long-lasting conditions: a patient is a new case once, the first time ever. */
    const CHRONIC = ['hiv', 'tb', 'hepatitis', 'hypertension', 'heart', 'diabetes', 'endocrine', 'asthma_copd', 'sickle_cell', 'mental', 'neuro', 'cancer', 'kidney', 'congenital'];

    /** Days after which the same acute illness is a new case again. */
    const ACUTE_DAYS = 28;

    /** Notifiable diseases (weekly MAPE report), true = to report at once (within 24 hours). */
    const MAPE = [
        'cholera' => true, 'measles' => true, 'meningitis' => true, 'yellow_fever' => true, 'afp' => true, 'neonatal_tetanus' => true,
        'mpox' => true, 'vhf' => true, 'influenza_new' => true, 'covid19' => false, 'human_rabies' => true, 'dog_bite' => false,
        'bloody_diarrhoea' => false, 'anthrax' => true, 'plague' => true, 'dengue' => false, 'diphtheria' => true, 'pertussis' => false,
    ];

    /** Age bands of the monthly report: [key, from months, to months (exclusive) or null]. */
    const AGE_BANDS = [['lt1', 0, 12], ['1_4', 12, 60], ['5_14', 60, 180], ['15_24', 180, 300], ['25_59', 300, 720], ['60p', 720, null]];

    /**
     * The morbidity report line of every ICD-10 code that is not in the common list (which sets its own):
     * [from, to, group], first match wins, so the exceptions come before their range. "A06.0" compares on 4 characters,
     * "A06" on the 3-character category.
     */
    const RULES = [
        ['A00', 'A00', 'cholera'], ['A01', 'A01', 'typhoid'], ['A02', 'A02', 'diarrhoea'], ['A03', 'A03', 'dysentery'], ['A04', 'A04', 'diarrhoea'],
        ['A05', 'A05', 'poisoning'], ['A06.0', 'A06.0', 'dysentery'], ['A06.4', 'A06.4', 'digestive'], ['A06.5', 'A06.8', 'other_infection'],
        ['A06', 'A09', 'diarrhoea'], ['A15', 'A19', 'tb'], ['A33', 'A33', 'neonatal'], ['A46', 'A46', 'skin'], ['A50', 'A64', 'sti'],
        ['A20', 'A99', 'other_infection'],
        ['B07', 'B07', 'skin'], ['B00', 'B09', 'other_infection'], ['B15', 'B19', 'hepatitis'], ['B20', 'B24', 'hiv'], ['B35', 'B36', 'skin'],
        ['B37.3', 'B37.3', 'gynaecology'], ['B25', 'B49', 'other_infection'], ['B50.0', 'B50.0', 'malaria_severe'], ['B50.8', 'B50.8', 'malaria_severe'],
        ['B50', 'B54', 'malaria_simple'], ['B65', 'B65', 'schistosomiasis'], ['B73', 'B74', 'other_infection'], ['B66', 'B83', 'worms'],
        ['B85', 'B89', 'skin'], ['B55', 'B99', 'other_infection'],
        ['D25', 'D28', 'gynaecology'], ['C00', 'D09', 'cancer'], ['D45', 'D47', 'cancer'], ['D10', 'D48', 'other'],
        ['D57', 'D57', 'sickle_cell'], ['D50', 'D64', 'anaemia'], ['D65', 'D89', 'other'],
        ['E10', 'E16', 'diabetes'], ['E40', 'E64', 'malnutrition'], ['E86', 'E87', 'other'], ['E00', 'E90', 'endocrine'],
        ['F00', 'F99', 'mental'],
        ['G00', 'G09', 'other_infection'], ['G45', 'G45', 'stroke'], ['G10', 'G99', 'neuro'],
        ['H00', 'H59', 'eye'], ['H60', 'H95', 'ent'],
        ['I10', 'I15', 'hypertension'], ['I60', 'I69', 'stroke'], ['I00', 'I99', 'heart'],
        ['J00', 'J06', 'ari_upper'], ['J09', 'J11', 'influenza'], ['J12', 'J22', 'pneumonia'], ['J30', 'J39', 'ent'], ['J40', 'J47', 'asthma_copd'],
        ['J85', 'J86', 'pneumonia'], ['J60', 'J99', 'other'],
        ['K00', 'K14', 'dental'],
        ['K25.1', 'K25.2', 'surgical_abdomen'], ['K25.5', 'K25.6', 'surgical_abdomen'], ['K26.1', 'K26.2', 'surgical_abdomen'], ['K26.5', 'K26.6', 'surgical_abdomen'],
        ['K27.1', 'K27.2', 'surgical_abdomen'], ['K27.5', 'K27.6', 'surgical_abdomen'], ['K28.1', 'K28.2', 'surgical_abdomen'], ['K28.5', 'K28.6', 'surgical_abdomen'],
        ['K35', 'K46', 'surgical_abdomen'], ['K52', 'K52', 'diarrhoea'], ['K56', 'K56', 'surgical_abdomen'], ['K65', 'K67', 'surgical_abdomen'], ['K20', 'K93', 'digestive'],
        ['L00', 'L99', 'skin'], ['M00', 'M99', 'musculoskeletal'],
        ['N10', 'N10', 'uti'], ['N12', 'N12', 'uti'], ['N30', 'N30', 'uti'], ['N34', 'N34', 'uti'], ['N39.0', 'N39.0', 'uti'], ['N00', 'N51', 'kidney'],
        ['N60', 'N98', 'gynaecology'], ['N99', 'N99', 'other'],
        ['O00', 'O08', 'abortion'], ['O20.0', 'O20.0', 'abortion'], ['O60', 'O60', 'pregnancy'], ['O61', 'O84', 'delivery'], ['O98.6', 'O98.6', 'malaria_pregnancy'],
        ['O98.7', 'O98.7', 'hiv'], ['O99.0', 'O99.0', 'anaemia'], ['O10', 'O99', 'pregnancy'],
        ['P00', 'P96', 'neonatal'], ['Q00', 'Q99', 'congenital'], ['R00', 'R99', 'symptoms'],
        ['T15', 'T15', 'eye'], ['T16', 'T17', 'ent'], ['T18', 'T18', 'digestive'], ['T20', 'T32', 'burns'], ['T63', 'T63', 'bites'], ['T36', 'T65', 'poisoning'],
        ['T78', 'T78', 'other'], ['T79', 'T88', 'other'], ['S00', 'T98', 'injury_other'],
        ['U04', 'U04', 'influenza'], ['U07.1', 'U07.2', 'influenza'], ['U00', 'U85', 'other'],
        ['V01', 'V89', 'injury_road'], ['W53', 'W59', 'bites'], ['X20', 'X29', 'bites'], ['X40', 'X49', 'poisoning'], ['X60', 'X69', 'poisoning'],
        ['Y10', 'Y19', 'poisoning'], ['Y40', 'Y98', 'other'], ['V90', 'Y36', 'injury_other'],
        ['Z21', 'Z21', 'hiv'], ['Z20.3', 'Z20.3', 'bites'], ['Z34', 'Z36', 'pregnancy'], ['Z37', 'Z37', 'delivery'], ['Z38', 'Z38', 'neonatal'],
        ['Z00', 'Z54', 'preventive'], ['Z70', 'Z76', 'preventive'], ['Z55', 'Z99', 'other'],
    ];

    /** The notifiable disease (MAPE) of the codes not in the common list: [from, to, disease]. */
    const MAPE_RULES = [
        ['A00', 'A00', 'cholera'], ['A03', 'A03', 'bloody_diarrhoea'], ['A06.0', 'A06.0', 'bloody_diarrhoea'], ['A20', 'A20', 'plague'], ['A22', 'A22', 'anthrax'],
        ['A33', 'A33', 'neonatal_tetanus'], ['A36', 'A36', 'diphtheria'], ['A37', 'A37', 'pertussis'], ['A39', 'A39', 'meningitis'], ['A80', 'A80', 'afp'],
        ['A82', 'A82', 'human_rabies'], ['A90', 'A91', 'dengue'], ['A97', 'A97', 'dengue'], ['A95', 'A95', 'yellow_fever'], ['A96', 'A96', 'vhf'],
        ['A98.0', 'A98.4', 'vhf'], ['A99', 'A99', 'vhf'], ['B04', 'B04', 'mpox'], ['B05', 'B05', 'measles'], ['G00', 'G00', 'meningitis'],
        ['G03', 'G03', 'meningitis'], ['J09', 'J09', 'influenza_new'], ['U07.1', 'U07.2', 'covid19'], ['W54', 'W54', 'dog_bite'], ['Z20.3', 'Z20.3', 'dog_bite'],
    ];

    public static function dataFile()
    {
        return base_path('database/data/icd10_cameroon.php');
    }

    /** The full WHO ICD-10 (2019, English and French titles), built by database/data/icd10_who_build.py. */
    public static function whoFile()
    {
        return base_path('database/data/icd10_who_2019.tsv');
    }

    private static function inRules($code, array $rules)
    {
        foreach ($rules as [$from, $to, $value]) {
            if (substr($code, 0, strlen($from)) >= $from && substr($code, 0, strlen($to)) <= $to) {
                return $value;
            }
        }

        return null;
    }

    /** The morbidity report line of a code (the common list's own line wins when the code is in it). */
    public static function groupFor($code)
    {
        return self::inRules(strtoupper($code), self::RULES) ?? 'other';
    }

    public static function mapeFor($code)
    {
        return self::inRules(strtoupper($code), self::MAPE_RULES);
    }

    /**
     * Loads / refreshes the built-in codes (business_id 0): the common list (icd10_cameroon.php: local words, its report
     * line) first in every search, then every other codable WHO ICD-10 code with its line found by RULES. Codes no
     * longer in either file are switched off, never deleted (old consultations keep theirs).
     */
    public static function syncBuiltIn()
    {
        $file = self::dataFile();
        if (! is_file($file)) {
            return 0;
        }
        $common = [];
        foreach (require $file as $r) {
            $common[$r['code']] = $r;
        }
        $all = [];
        $has_common = self::hasCommon(true);
        $who = self::whoFile();
        if ($has_common && is_file($who)) {
            $fh = fopen($who, 'r');
            while (($line = fgets($fh)) !== false) {
                if ($line === '' || $line[0] === '#') {
                    continue;
                }
                $p = explode("\t", rtrim($line, "\r\n"));
                if (count($p) < 4 || isset($common[$p[0]]) || ($p[1] !== '1' && strpos($p[0], '.') === false)) {
                    continue; // a 3-character heading with subdivisions is not coded (the doctor picks a subdivision); a 4-character code always is (a 5th character is optional)
                }
                $all[$p[0]] = ['code' => $p[0], 'en' => $p[2], 'fr' => $p[3] !== '' ? $p[3] : $p[2], 'kw' => '', 'group' => self::groupFor($p[0]), 'mape' => self::mapeFor($p[0]), 'common' => 0];
            }
            fclose($fh);
        }
        foreach ($common as $code => $r) {
            $all[$code] = $r + ['common' => 1];
        }
        $now = now()->startOfSecond();
        $update = ['title_en', 'title_fr', 'keywords', 'report_group', 'mape', 'is_active', 'updated_at'];
        if ($has_common) {
            $update[] = 'common';
        }
        foreach (array_chunk(array_values($all), 500) as $chunk) {
            $ins = [];
            foreach ($chunk as $r) {
                $row = [
                    'business_id' => 0, 'code' => $r['code'], 'title_en' => mb_substr($r['en'], 0, 255), 'title_fr' => mb_substr($r['fr'], 0, 255),
                    'keywords' => mb_substr(ClinicAllergies::norm($r['kw'] ?? ''), 0, 500), 'report_group' => in_array($r['group'], self::GROUPS, true) ? $r['group'] : 'other',
                    'mape' => isset(self::MAPE[$r['mape'] ?? '']) ? $r['mape'] : null, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
                ];
                if ($has_common) {
                    $row['common'] = $r['common'];
                }
                $ins[] = $row;
            }
            DB::table('icd10_codes')->upsert($ins, ['business_id', 'code'], $update);
        }
        // every code still in the files was just stamped: the others are switched off
        DB::table('icd10_codes')->where('business_id', 0)->where(fn ($q) => $q->whereNull('updated_at')->orWhere('updated_at', '<', $now))->update(['is_active' => 0]);

        return count($all);
    }

    public static function title($row, $locale = null)
    {
        $locale = $locale ?: app()->getLocale();

        return $locale === 'fr' ? ($row->title_fr ?: $row->title_en) : ($row->title_en ?: $row->title_fr);
    }

    /**
     * The codes matching what the doctor typed: a code ("B5", "b54") or words in either language or the search words.
     *
     * @return array [['code', 'title', 'other', 'group', 'mape', 'immediate']]
     */
    /**
     * The codes this clinic's doctors use most (last 12 months), most used first: they come first in every search.
     *
     * @return array code => times used
     */
    public static function usedHere($business_id, $max = 60)
    {
        return cache()->remember('icd10_used_'.(int) $business_id, 600, function () use ($business_id, $max) {
            return DB::table('consultation_diagnoses')->where('business_id', (int) $business_id)
                ->where('created_at', '>=', now()->subYear())
                ->groupBy('code')->orderByRaw('COUNT(*) DESC')->limit($max)
                ->pluck(DB::raw('COUNT(*) AS n'), 'code')->map(fn ($n) => (int) $n)->all();
        });
    }

    /** The "common" column exists (migration 2026_12_08_110000). */
    private static function hasCommon($fresh = false)
    {
        static $has = null;
        if ($has === null || $fresh) {
            $has = \Illuminate\Support\Facades\Schema::hasColumn('icd10_codes', 'common');
        }

        return $has;
    }

    /** Codes used here first (most used first), then the common list, then the rest of ICD-10. */
    private static function rankFirst($query, array $used)
    {
        if ($used) {
            $codes = array_keys($used);
            $query->orderByRaw('CASE WHEN FIELD(code, '.implode(',', array_fill(0, count($codes), '?')).') = 0 THEN 1000 ELSE FIELD(code, '.implode(',', array_fill(0, count($codes), '?')).') END', array_merge($codes, $codes));
        }
        if (self::hasCommon()) {
            $query->orderByDesc('common');
        }

        return $query;
    }

    public static function search($business_id, $q, $limit = 15)
    {
        $q = ClinicAllergies::norm($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $used = self::usedHere($business_id);
        $base = DB::table('icd10_codes')->where('is_active', 1)
            ->whereIn('business_id', [0, (int) $business_id]);
        $any = clone $base;
        if (preg_match('/^[a-z][0-9]/', $q)) {
            $code = strtoupper(str_replace(' ', '', $q));
            // "b509" is B50.9
            if (preg_match('/^([A-Z][0-9]{2})([0-9X])$/', $code, $m)) {
                $code = $m[1].'.'.$m[2];
            }
            self::rankFirst($base->where('code', 'like', $code.'%'), $used)->orderBy('code');
        } else {
            $words = array_slice(array_filter(explode(' ', preg_replace('/[^a-z0-9\' -]/', ' ', $q)), fn ($w) => mb_strlen($w) >= 2), 0, 5);
            if (! $words) {
                return [];
            }
            foreach ($words as $w) {
                // titles are stored with their accents: compare both ways
                $base->where(function ($x) use ($w) {
                    $x->where('keywords', 'like', '%'.$w.'%')->orWhere('title_en', 'like', '%'.$w.'%')->orWhere('title_fr', 'like', '%'.$w.'%');
                });
            }
            // a title that starts with the first word comes first, then the shorter titles
            $first = $words[0];
            $col = app()->getLocale() === 'fr' ? 'title_fr' : 'title_en';
            self::rankFirst($base, $used);
            $base->orderByRaw("CASE WHEN $col LIKE ? THEN 0 WHEN keywords LIKE ? THEN 1 ELSE 2 END", [$first.'%', $first.'%'])->orderByRaw("CHAR_LENGTH($col)");
        }
        $other = app()->getLocale() === 'fr' ? 'en' : 'fr';
        $found = $base->limit($limit)->get();
        // nothing has every word ("tension headache" written by the doctor): the codes with the most of them
        if ($found->isEmpty() && ! empty($words) && count($words) > 1) {
            $long = array_values(array_filter($words, fn ($w) => mb_strlen($w) >= 4));
            if ($long) {
                $hits = [];
                $bind = [];
                foreach ($long as $w) {
                    $hits[] = '(CASE WHEN keywords LIKE ? OR title_en LIKE ? OR title_fr LIKE ? THEN 1 ELSE 0 END)';
                    array_push($bind, '%'.$w.'%', '%'.$w.'%', '%'.$w.'%');
                }
                $score = implode(' + ', $hits);
                $any->whereRaw("($score) > 0", $bind)->orderByRaw("($score) DESC", $bind);
                $found = self::rankFirst($any, $used)->orderByRaw('CHAR_LENGTH(title_en)')->limit($limit)->get();
            }
        }

        return $found->map(fn ($r) => [
            'code' => $r->code, 'title' => self::title($r), 'other' => self::title($r, $other), 'group' => $r->report_group,
            'mape' => $r->mape, 'immediate' => $r->mape ? (bool) (self::MAPE[$r->mape] ?? false) : false,
            'mape_label' => $r->mape ? __('phealth.mape_'.$r->mape) : null,
            'used' => isset($used[$r->code]),
        ])->all();
    }

    public static function find($business_id, $code)
    {
        return DB::table('icd10_codes')->where('is_active', 1)->where('code', $code)
            ->whereIn('business_id', [0, (int) $business_id])
            ->orderByDesc('business_id')->first();
    }

    /**
     * Is this a new case for the patient? Long-lasting conditions: never coded before (same 3-character category).
     * Others: not coded in the last 28 days.
     */
    public static function isNewCase($business_id, $contact_id, $code, $group, $at, $except_consultation = null)
    {
        $q = DB::table('consultation_diagnoses')->where('business_id', $business_id)->where('contact_id', $contact_id)
            ->where('code', 'like', substr($code, 0, 3).'%')->where('diagnosed_at', '<', $at);
        if ($except_consultation) {
            $q->where('consultation_id', '!=', $except_consultation);
        }
        if (! in_array($group, self::CHRONIC, true)) {
            $q->where('diagnosed_at', '>=', Carbon::parse($at)->subDays(self::ACUTE_DAYS));
        }

        return ! $q->exists();
    }

    /**
     * Saves the coded diagnoses of a consultation from the form: dx[i][code], dx[i][certainty] (confirmed|suspected),
     * dx[i][new] ('1'|'0'|absent = worked out). The first one is the main diagnosis. Codes not in the list are skipped.
     * Earlier "notified" marks of the same code are kept.
     *
     * @return array the notifiable diseases among them [['code', 'title', 'mape', 'immediate']]
     */
    public static function saveFor($consultation, $rows, $user_id)
    {
        $rows = is_array($rows) ? array_values(array_filter($rows, 'is_array')) : [];
        $old = DB::table('consultation_diagnoses')->where('consultation_id', $consultation->id)->get()->keyBy('code');
        DB::table('consultation_diagnoses')->where('consultation_id', $consultation->id)->delete();
        $at = $consultation->consulted_at ?: ($consultation->created_at ?: now()); // the day the patient was seen
        $seen = [];
        $mape = [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) ($r['code'] ?? '')));
            if ($code === '' || isset($seen[$code])) {
                continue;
            }
            $icd = self::find($consultation->business_id, $code);
            $prev = $old->get($code);
            if (! $icd && $prev) {
                // a code retired from the list since it was saved (WHO moved it): kept as it was on this consultation
                $icd = (object) ['code' => $code, 'title_en' => $prev->title, 'title_fr' => $prev->title, 'report_group' => $prev->report_group, 'mape' => $prev->mape];
            }
            if (! $icd) {
                continue;
            }
            $seen[$code] = true;
            $new = isset($r['new']) && $r['new'] !== '' ? (bool) $r['new']
                : self::isNewCase($consultation->business_id, $consultation->contact_id, $code, $icd->report_group, $at, $consultation->id);
            DB::table('consultation_diagnoses')->insert([
                'business_id' => $consultation->business_id, 'consultation_id' => $consultation->id, 'visit_id' => $consultation->visit_id,
                'contact_id' => $consultation->contact_id, 'code' => $code, 'title' => mb_substr(self::title($icd), 0, 255),
                'report_group' => $icd->report_group, 'mape' => $icd->mape, 'is_primary' => count($seen) === 1 ? 1 : 0,
                'certainty' => ($r['certainty'] ?? '') === 'suspected' ? 'suspected' : 'confirmed', 'is_new_case' => $new ? 1 : 0,
                'diagnosed_at' => $at, 'diagnosed_by' => $consultation->consulted_by ?: $user_id,
                'notified_at' => $prev->notified_at ?? null, 'notified_by' => $prev->notified_by ?? null,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($icd->mape) {
                $mape[] = ['code' => $code, 'title' => self::title($icd), 'mape' => $icd->mape, 'immediate' => (bool) (self::MAPE[$icd->mape] ?? false)];
            }
        }

        return $mape;
    }

    /** Titles of codes in the reader's language: [code => title]. */
    public static function titles($business_id, array $codes)
    {
        if (! $codes) {
            return [];
        }
        $out = [];
        foreach (DB::table('icd10_codes')->whereIn('business_id', [0, (int) $business_id])->whereIn('code', array_values(array_unique($codes)))->orderBy('business_id')->get() as $r) {
            $out[$r->code] = self::title($r); // the clinic's own wording, when it has one, comes last and wins
        }

        return $out;
    }

    /** The coded diagnoses of a consultation, for the form and the pages (titles in the reader's language). */
    public static function forConsultation($consultation_id)
    {
        $rows = DB::table('consultation_diagnoses')->where('consultation_id', $consultation_id)->orderByDesc('is_primary')->orderBy('id')->get();
        $t = $rows->isEmpty() ? [] : self::titles($rows->first()->business_id, $rows->pluck('code')->all());

        return $rows->map(fn ($d) => [
                'id' => $d->id, 'code' => $d->code, 'title' => $t[$d->code] ?? $d->title, 'certainty' => $d->certainty, 'new' => (int) $d->is_new_case, 'primary' => (int) $d->is_primary,
                'mape' => $d->mape, 'immediate' => $d->mape ? (bool) (self::MAPE[$d->mape] ?? false) : false,
                'mape_label' => $d->mape ? __('phealth.mape_'.$d->mape) : null, 'notified_at' => $d->notified_at,
            ])->all();
    }

    /** Notifiable cases to report at once that nobody has marked notified (last 14 days), newest first. */
    public static function toNotify($business_id, $limit = 20)
    {
        $immediate = array_keys(array_filter(self::MAPE));

        return DB::table('consultation_diagnoses as d')->join('contacts as c', 'c.id', '=', 'd.contact_id')
            ->join('consultations as co', 'co.id', '=', 'd.consultation_id')->whereNull('co.deleted_at')
            ->where('d.business_id', $business_id)->whereIn('d.mape', $immediate)->whereNull('d.notified_at')
            ->where('d.diagnosed_at', '>=', now()->subDays(14))
            ->orderByDesc('d.diagnosed_at')->limit($limit)
            ->select('d.id', 'd.code', 'd.title', 'd.mape', 'd.certainty', 'd.diagnosed_at', 'd.consultation_id', 'c.name')->get();
    }

    /** May this user see and act on notifiable diseases and the ministry reports? */
    public static function canPublicHealth($user)
    {
        return $user && ($user->can('clinic_report.public_health') || $user->can('clinic_report.all_doctors'));
    }

    /** Age in months on a date, from the date of birth; null when unknown. */
    public static function ageMonths($dob, $on)
    {
        if (! $dob) {
            return null;
        }
        $d = Carbon::parse($dob);
        $o = Carbon::parse($on);

        return $d->gt($o) ? 0 : (int) $d->diffInMonths($o);
    }

    public static function band($months)
    {
        if ($months === null) {
            return 'unknown';
        }
        foreach (self::AGE_BANDS as [$key, $from, $to]) {
            if ($months >= $from && ($to === null || $months < $to)) {
                return $key;
            }
        }

        return 'unknown';
    }
}
