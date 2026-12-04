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

    public static function dataFile()
    {
        return base_path('database/data/icd10_cameroon.php');
    }

    /** Loads / refreshes the built-in codes (business_id 0). Codes no longer in the file are switched off, never deleted. */
    public static function syncBuiltIn()
    {
        $file = self::dataFile();
        if (! is_file($file)) {
            return 0;
        }
        $rows = require $file;
        $now = now();
        $codes = [];
        foreach (array_chunk($rows, 200) as $chunk) {
            $ins = [];
            foreach ($chunk as $r) {
                $codes[] = $r['code'];
                $ins[] = [
                    'business_id' => 0, 'code' => $r['code'], 'title_en' => mb_substr($r['en'], 0, 255), 'title_fr' => mb_substr($r['fr'], 0, 255),
                    'keywords' => mb_substr(ClinicAllergies::norm($r['kw'] ?? ''), 0, 500), 'report_group' => in_array($r['group'], self::GROUPS, true) ? $r['group'] : 'other',
                    'mape' => isset(self::MAPE[$r['mape'] ?? '']) ? $r['mape'] : null, 'is_active' => 1, 'created_at' => $now, 'updated_at' => $now,
                ];
            }
            DB::table('icd10_codes')->upsert($ins, ['business_id', 'code'], ['title_en', 'title_fr', 'keywords', 'report_group', 'mape', 'is_active', 'updated_at']);
        }
        DB::table('icd10_codes')->where('business_id', 0)->whereNotIn('code', $codes)->update(['is_active' => 0]);

        return count($codes);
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
    public static function search($business_id, $q, $limit = 15)
    {
        $q = ClinicAllergies::norm($q);
        if (mb_strlen($q) < 2) {
            return [];
        }
        $base = DB::table('icd10_codes')->where('is_active', 1)
            ->whereIn('business_id', [0, (int) $business_id]);
        $any = clone $base;
        if (preg_match('/^[a-z][0-9]/', $q)) {
            $base->where('code', 'like', strtoupper(str_replace(' ', '', $q)).'%')->orderBy('code');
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
                $found = $any->whereRaw("($score) > 0", $bind)->orderByRaw("($score) DESC", $bind)->orderByRaw('CHAR_LENGTH(title_en)')->limit($limit)->get();
            }
        }

        return $found->map(fn ($r) => [
            'code' => $r->code, 'title' => self::title($r), 'other' => self::title($r, $other), 'group' => $r->report_group,
            'mape' => $r->mape, 'immediate' => $r->mape ? (bool) (self::MAPE[$r->mape] ?? false) : false,
            'mape_label' => $r->mape ? __('phealth.mape_'.$r->mape) : null,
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
            if (! $icd) {
                continue;
            }
            $seen[$code] = true;
            $new = isset($r['new']) && $r['new'] !== '' ? (bool) $r['new']
                : self::isNewCase($consultation->business_id, $consultation->contact_id, $code, $icd->report_group, $at, $consultation->id);
            $prev = $old->get($code);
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
