<?php

namespace App\Utils;

use App\PatientDetail;

/**
 * PosInnova hospital: allergies, and the warning when a medicine a patient is allergic to is prescribed.
 *
 * The allergies stay where staff, prints and the patient portal already write them: patient_details.known_allergies,
 * free text ("Penicillin (rash); aspirin"). patient_details.allergy_status says whether anyone asked:
 *   unknown = never asked · none = asked, no known allergy · known = the text lists some.
 *
 * Matching: each allergy in the text is put in a drug family when it names one (or one of its medicines), e.g.
 * "penicillin" or "amoxicillin" → penicillins. A medicine is a match when its name contains a medicine of that
 * family (same), or of a family that cross-reacts (related: penicillin → cephalosporins). An allergy that names no
 * family matches a medicine containing its own name. Names are compared lower-case, without accents, from the start
 * of a word, so "sulfa" matches "Sulfamethoxazole" but nothing inside another word. The same rules run in the
 * browser (consultation form) and on the server (saving the prescription), from rules() below.
 */
class ClinicAllergies
{
    /** family => medicines (name stems, accent-free lower case). */
    const CLASSES = [
        'penicillin' => ['penicillin', 'penicilin', 'amoxicil', 'amoxycil', 'amoxiclav', 'augmentin', 'clavulan', 'ampicil', 'cloxacil', 'flucloxacil',
            'oxacil', 'benzylpenicil', 'benzathin', 'extencillin', 'phenoxymethylpenicil', 'oracillin', 'piperacil', 'pivmecillinam', 'bactox', 'clamoxyl'],
        'cephalosporin' => ['cephalospor', 'ceftriax', 'rocephin', 'cefixim', 'cefuroxim', 'cefotaxim', 'ceftazidim', 'cefalexin', 'cephalexin', 'cefadroxil',
            'cefazolin', 'cefpodoxim', 'cefepim', 'cefaclor', 'ceftibuten', 'zinnat', 'oroken', 'claforan'],
        'sulfonamide' => ['sulfonamid', 'sulfamid', 'cotrimox', 'co-trimox', 'bactrim', 'septrin', 'sulfadox', 'fansidar', 'sulfadiaz', 'sulfasalaz'],
        'nsaid' => ['aspirin', 'acetylsalicyl', 'salicyl', 'ibuprof', 'diclofen', 'voltaren', 'piroxicam', 'indometacin',
            'indomethacin', 'ketoprof', 'profenid', 'naproxen', 'meloxicam', 'celecoxib', 'mefenam', 'nimesul', 'ketorolac', 'aceclofen', 'flurbiprof'],
        'quinolone' => ['quinolon', 'ciproflox', 'oflox', 'levoflox', 'norflox', 'moxiflox', 'peflox', 'ciprobay'],
        'macrolide' => ['macrolid', 'erythromyc', 'azithromyc', 'clarithromyc', 'roxithromyc', 'spiramyc', 'zithromax'],
        'tetracycline' => ['tetracycl', 'doxycycl', 'minocycl', 'oxytetracycl'],
        'aminoglycoside' => ['aminoglycosid', 'aminoside', 'gentamic', 'amikac', 'streptomyc', 'kanamyc', 'tobramyc', 'neomyc'],
        'quinine' => ['quinine', 'quinimax', 'quinidin'],
        'chloroquine' => ['chloroquin', 'hydroxychloroquin', 'nivaquin', 'amodiaquin', 'plaquenil'],
        'artemisinin' => ['artemisin', 'artemether', 'artesunat', 'dihydroartemisin', 'arteether', 'coartem', 'arsucam', 'artequin'],
        'nitroimidazole' => ['metronidaz', 'flagyl', 'tinidaz', 'secnidaz', 'ornidaz', 'nitroimidaz'],
        'paracetamol' => ['paracetamol', 'acetaminoph', 'doliprane', 'efferalgan', 'panadol', 'dafalgan'],
        'opioid' => ['codein', 'tramadol', 'morphin', 'pethidin', 'fentanyl', 'dihydrocodein'],
        'iodine' => ['iodine', 'iode', 'povidone', 'betadin', 'contrast'],
        'anticonvulsant' => ['carbamazep', 'tegretol', 'phenytoin', 'phenobarb', 'gardenal', 'lamotrig'],
        'ace_inhibitor' => ['captopril', 'enalapril', 'lisinopril', 'ramipril', 'perindopril'],
        'heparin' => ['heparin', 'enoxaparin', 'lovenox'],
        'chlorhexidine' => ['chlorhexid'],
        'latex' => ['latex'],
    ];

    /**
     * More words that put a typed allergy in a family, but are not medicine names: "sulfa" names the family,
     * yet "ferrous sulfate" is no sulfonamide, so these never match a medicine.
     */
    const ALIASES = [
        'sulfonamide' => ['sulfa', 'sulpha', 'sulfamide'],
        'nsaid' => ['nsaid', 'nsaids', 'ains', 'anti-inflammatoire', 'anti inflammatoire', 'anti-inflammatory', 'anti inflammatory'],
        'opioid' => ['opioid', 'opiac', 'opiat'],
        'iodine' => ['iod'],
        'penicillin' => ['penicil', 'beta-lactam', 'betalactam'],
    ];

    /** An allergy to the first family warns for the second (cross-reaction). */
    const RELATED = ['penicillin' => ['cephalosporin'], 'cephalosporin' => ['penicillin']];

    /** Allergens offered as one-tap choices on the patient form and in the consultation. */
    const COMMON = ['penicillin', 'sulfonamide', 'nsaid', 'quinine', 'chloroquine', 'cephalosporin', 'opioid', 'iodine', 'latex'];

    /** Words that mean "none" when typed as the whole text. */
    const NONE_WORDS = ['none', 'nil', 'no', 'nka', 'nkda', 'no known allergy', 'no known allergies', 'no allergy', 'no allergies', 'aucune', 'aucun', 'neant',
        'ras', 'rien', 'pas d\'allergie', 'pas d allergie', 'pas d\'allergie connue', 'pas d allergie connue', 'non', 'n/a', 'na', '-', 'nothing'];

    public static function norm($s)
    {
        $s = mb_strtolower(trim((string) $s));
        $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'á' => 'a', 'ç' => 'c', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i', 'í' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ó' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ú' => 'u', 'ÿ' => 'y', 'œ' => 'oe', 'æ' => 'ae', '’' => "'"]);

        return trim(preg_replace('/\s+/u', ' ', $s));
    }

    /** True when the text says "no allergy" rather than listing one. */
    public static function saysNone($text)
    {
        $t = rtrim(self::norm($text), ' .!');

        return $t !== '' && in_array($t, self::NONE_WORDS, true);
    }

    /** The allergies listed in the text, each as typed (reaction in brackets kept for display, commas in it too). */
    public static function parse($text)
    {
        if (trim((string) $text) === '' || self::saysNone($text)) {
            return [];
        }
        $parts = preg_split('/(?:[,;\/\n\r+]+|\s+(?:and|et|&)\s+)(?![^()]*\))/iu', (string) $text);
        $out = [];
        foreach ($parts as $p) {
            $p = trim($p, " \t.-");
            if ($p !== '' && ! self::saysNone($p)) {
                $out[] = $p;
            }
        }

        return array_values(array_unique($out));
    }

    /** unknown | none | known, from the text (and "none" kept when the text is empty and someone said so). */
    public static function statusFromText($text, $previous = 'unknown')
    {
        if (self::saysNone($text)) {
            return 'none';
        }
        if (count(self::parse($text))) {
            return 'known';
        }

        return $previous === 'none' ? 'none' : 'unknown';
    }

    /** The family a typed allergy names, if any. */
    public static function classOf($substance)
    {
        $n = self::norm(preg_replace('/\(.*?\)/u', '', (string) $substance));
        foreach (self::CLASSES as $key => $terms) {
            foreach (array_merge($terms, self::ALIASES[$key] ?? []) as $t) {
                if (self::hasWord($n, $t)) {
                    return $key;
                }
            }
            // the family's name in the user's words ("anti-inflammatoires", "penicillines")
            if (self::hasWord($n, self::norm(__('phealth.alg_'.$key)))) {
                return $key;
            }
        }

        return null;
    }

    /** $term at the start of a word of $text (both normalised). */
    public static function hasWord($text, $term)
    {
        if ($term === '' || mb_strlen($term) < 3) {
            return false;
        }

        return (bool) preg_match('/(^|[^a-z0-9])'.preg_quote($term, '/').'/u', $text);
    }

    /**
     * The rules for one patient: [['allergy' => as typed, 'class' => key|null, 'label' => family name,
     *   'terms' => [...], 'related' => [['class', 'label', 'terms']]]]. Empty when no allergy is known.
     */
    public static function rulesFromText($text)
    {
        $rules = [];
        foreach (self::parse($text) as $a) {
            $class = self::classOf($a);
            if ($class) {
                $related = [];
                foreach (self::RELATED[$class] ?? [] as $rc) {
                    $related[] = ['class' => $rc, 'label' => __('phealth.alg_'.$rc), 'terms' => self::CLASSES[$rc]];
                }
                $rules[] = ['allergy' => $a, 'class' => $class, 'label' => __('phealth.alg_'.$class), 'terms' => self::CLASSES[$class], 'related' => $related];
            } else {
                // no family: the words of the allergy itself (4 letters or more)
                $words = array_values(array_filter(preg_split('/[^a-z0-9]+/', self::norm(preg_replace('/\(.*?\)/u', '', $a))), fn ($w) => mb_strlen($w) >= 4
                    && ! in_array($w, ['allergy', 'allergie', 'allergic', 'allergique', 'reaction', 'severe', 'grave', 'rash'], true)));
                if ($words) {
                    $rules[] = ['allergy' => $a, 'class' => null, 'label' => $a, 'terms' => $words, 'related' => []];
                }
            }
        }

        return $rules;
    }

    public static function rulesFor($contact_id)
    {
        $pd = PatientDetail::where('contact_id', $contact_id)->first();

        return $pd ? self::rulesFromText($pd->known_allergies) : [];
    }

    /**
     * Does this medicine name hit one of the rules? null, or
     * ['allergy' => typed, 'kind' => same|related, 'label' => family, 'message' => a sentence for the doctor].
     */
    public static function match(array $rules, $drug_name)
    {
        $n = self::norm($drug_name);
        if ($n === '') {
            return null;
        }
        foreach ($rules as $r) {
            foreach ($r['terms'] as $t) {
                if (self::hasWord($n, $t)) {
                    return ['allergy' => $r['allergy'], 'kind' => 'same', 'label' => $r['label'],
                        'message' => __('phealth.alg_hit_same', ['allergy' => $r['allergy'], 'family' => $r['label']])];
                }
            }
        }
        foreach ($rules as $r) {
            foreach ($r['related'] as $rel) {
                foreach ($rel['terms'] as $t) {
                    if (self::hasWord($n, $t)) {
                        return ['allergy' => $r['allergy'], 'kind' => 'related', 'label' => $rel['label'],
                            'message' => __('phealth.alg_hit_related', ['allergy' => $r['allergy'], 'family' => $rel['label']])];
                    }
                }
            }
        }

        return null;
    }

    /** May record what the patient or the family says: whoever examines, nurses, operates or gives medicines. */
    public static function mayRecord($user): bool
    {
        foreach (['patient.update', 'consultation.create', 'nursing.chart_vitals', 'theatre.record_procedure', 'prescription.dispense'] as $p) {
            if ($user->can($p)) {
                return true;
            }
        }

        return false;
    }

    /** The patient's allergy line for a page: ['status', 'text', 'checked_at', 'checked_by']. */
    public static function summary($pd)
    {
        if (! $pd) {
            return ['status' => 'unknown', 'text' => '', 'list' => [], 'checked_at' => null, 'checked_by' => null];
        }
        $status = $pd->allergy_status ?: self::statusFromText($pd->known_allergies);

        return ['status' => $status, 'text' => (string) $pd->known_allergies, 'list' => self::parse($pd->known_allergies),
            'checked_at' => $pd->allergies_checked_at, 'checked_by' => $pd->allergies_checked_by];
    }

    /**
     * Records what was asked: 'none', or allergies to add ($add, text). Returns the new summary.
     */
    public static function record(PatientDetail $pd, $status, $add, $user_id)
    {
        if ($status === 'none') {
            $pd->known_allergies = null;
            $pd->allergy_status = 'none';
        } else {
            $have = self::parse($pd->known_allergies);
            $haveN = array_map([self::class, 'norm'], $have);
            foreach (self::parse($add) as $a) {
                if (! in_array(self::norm($a), $haveN, true)) {
                    $have[] = $a;
                }
            }
            $pd->known_allergies = $have ? mb_substr(implode('; ', $have), 0, 500) : null;
            $pd->allergy_status = $have ? 'known' : ($pd->allergy_status === 'none' ? 'none' : 'unknown');
        }
        $pd->allergies_checked_at = now();
        $pd->allergies_checked_by = $user_id;
        $pd->save();

        return self::summary($pd);
    }
}
