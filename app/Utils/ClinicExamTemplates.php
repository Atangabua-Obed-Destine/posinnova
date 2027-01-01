<?php

namespace App\Utils;

use App\ClinicExamTemplate;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova clinic: examination forms per specialty (ENT, eye...).
 *
 * A template is an ordered list of blocks, built by drag and drop under Clinic setup > Examination forms:
 *   heading   a section title ("Ear", "Nose"...)
 *   drawing   a picture the doctor draws on (mouse, finger, pen); or a blank page
 *   choice    one answer, picked with one click (e.g. Rinne: positive / negative)
 *   multi     several answers, one click each (e.g. eardrum: perforated, dull...)
 *   text      a short answer;  notes  a longer one;  number  a measure with its unit
 * choice / multi / text / notes / number can be asked "for the right and the left" (sides), and
 * choice / multi can take an answer that is not in the list (other).
 *
 * When a consultation uses a template, a copy of its blocks is kept with the consultation
 * (consultation_exams), so changing the template later never changes what was recorded.
 */
class ClinicExamTemplates
{
    const TYPES = ['heading', 'drawing', 'choice', 'multi', 'text', 'notes', 'number'];

    /** width => columns out of 12 */
    const WIDTHS = ['full' => 12, 'three_quarters' => 9, 'two_thirds' => 8, 'half' => 6, 'third' => 4, 'quarter' => 3];

    const SIDES = ['R', 'L'];

    const MAX_BLOCKS = 200;

    /** Pictures that come with the system (public/img/clinic_diagrams). */
    const LIBRARY = [
        'img/clinic_diagrams/ent_ear_right.png' => 'clinic.ex_img_ear_right',
        'img/clinic_diagrams/ent_eardrum_right.png' => 'clinic.ex_img_eardrum_right',
        'img/clinic_diagrams/ent_eardrum_left.png' => 'clinic.ex_img_eardrum_left',
        'img/clinic_diagrams/ent_ear_left.png' => 'clinic.ex_img_ear_left',
        'img/clinic_diagrams/ent_nose.png' => 'clinic.ex_img_nose',
        'img/clinic_diagrams/ent_oral_cavity.png' => 'clinic.ex_img_oral_cavity',
        'img/clinic_diagrams/ent_neck.png' => 'clinic.ex_img_neck',
        'img/clinic_diagrams/ent_larynx.png' => 'clinic.ex_img_larynx',
        'img/clinic_diagrams/eye_front_right.svg' => 'clinic.ex_img_eye_right',
        'img/clinic_diagrams/eye_front_left.svg' => 'clinic.ex_img_eye_left',
        'img/clinic_diagrams/eye_fundus_right.svg' => 'clinic.ex_img_fundus_right',
        'img/clinic_diagrams/eye_fundus_left.svg' => 'clinic.ex_img_fundus_left',
        'img/clinic_diagrams/body_front_back.svg' => 'coma.ex_img_body',
        'img/clinic_diagrams/chest_front.svg' => 'eye.ex_img_chest',
        'img/clinic_diagrams/urinary.svg' => 'eye.ex_img_urinary',
    ];

    /** Pictures a clinic uploads for its forms (public: they are drawings, not patient data). */
    public static function uploadDir($business_id)
    {
        return public_path('uploads/clinic_diagrams/'.(int) $business_id);
    }

    public static function uploadedImages($business_id)
    {
        $dir = self::uploadDir($business_id);
        if (! is_dir($dir)) {
            return [];
        }
        $out = [];
        foreach (glob($dir.DIRECTORY_SEPARATOR.'*.{png,jpg,jpeg,webp,gif}', GLOB_BRACE) ?: [] as $f) {
            $out[] = 'uploads/clinic_diagrams/'.(int) $business_id.'/'.basename($f);
        }
        sort($out);

        return $out;
    }

    /** A picture a template may use: one of the system's, or one uploaded by this business. */
    public static function validImage($path, $business_id)
    {
        $path = (string) $path;
        if (isset(self::LIBRARY[$path])) {
            return true;
        }
        if (! preg_match('#^uploads/clinic_diagrams/(\d+)/[a-z0-9_\-]+\.(png|jpe?g|webp|gif)$#', $path, $m)) {
            return false;
        }

        return (int) $m[1] === (int) $business_id && is_file(public_path($path));
    }

    private static function clean($v, $max = 191)
    {
        return mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, $max);
    }

    /**
     * Blocks as sent by the builder (or written in the defaults), made safe and complete.
     */
    public static function normalizeBlocks($raw, $business_id)
    {
        $raw = is_array($raw) ? array_values($raw) : [];
        $out = [];
        $ids = [];
        foreach (array_slice($raw, 0, self::MAX_BLOCKS) as $b) {
            if (! is_array($b) || ! in_array($b['type'] ?? null, self::TYPES, true)) {
                continue;
            }
            $type = $b['type'];
            $id = (string) ($b['id'] ?? '');
            if (! preg_match('/^[a-z0-9_]{1,40}$/', $id) || isset($ids[$id])) {
                do {
                    $id = 'b'.bin2hex(random_bytes(4));
                } while (isset($ids[$id]));
            }
            $ids[$id] = 1;
            $block = ['id' => $id, 'type' => $type, 'label' => self::clean($b['label'] ?? '')];

            if ($type == 'heading') {
                $block['width'] = 'full';
            } else {
                $default_w = $type == 'drawing' ? 'half' : 'full';
                $block['width'] = isset(self::WIDTHS[$b['width'] ?? '']) ? $b['width'] : $default_w;
            }
            $help = self::clean($b['help'] ?? '');
            if ($help !== '') {
                $block['help'] = $help;
            }
            if (in_array($type, ['choice', 'multi', 'text', 'notes', 'number'])) {
                $block['sides'] = ! empty($b['sides']);
            }
            if (in_array($type, ['choice', 'multi'])) {
                $opts = $b['options'] ?? [];
                if (is_string($opts)) {
                    $opts = preg_split('/\r\n|\r|\n/', $opts);
                }
                $seen = [];
                $block['options'] = [];
                foreach ((array) $opts as $o) {
                    $o = self::clean($o);
                    if ($o === '' || isset($seen[mb_strtolower($o)])) {
                        continue;
                    }
                    $seen[mb_strtolower($o)] = 1;
                    $block['options'][] = $o;
                    if (count($block['options']) >= 80) {
                        break;
                    }
                }
                $block['other'] = ! array_key_exists('other', $b) || ! empty($b['other']);
            }
            if ($type == 'number') {
                $block['unit'] = self::clean($b['unit'] ?? '', 20);
            }
            if ($type == 'drawing') {
                $img = (string) ($b['image'] ?? '');
                $block['image'] = ($img !== '' && self::validImage($img, $business_id)) ? $img : null;
            }
            $out[] = $block;
        }

        return $out;
    }

    /**
     * What the doctor filled in, kept only for the form's own blocks: [block id => value].
     * A block asked for both sides keeps ['R' => ..., 'L' => ...].
     */
    public static function cleanValues(array $blocks, $input)
    {
        $input = is_array($input) ? $input : [];
        $out = [];
        foreach ($blocks as $b) {
            if (in_array($b['type'], ['heading', 'drawing'])) {
                continue;
            }
            $raw = $input[$b['id']] ?? null;
            if (! empty($b['sides'])) {
                $v = [];
                foreach (self::SIDES as $s) {
                    $one = self::cleanOne($b, is_array($raw) ? ($raw[$s] ?? null) : null);
                    if ($one !== null) {
                        $v[$s] = $one;
                    }
                }
                $v = empty($v) ? null : $v;
            } else {
                $v = self::cleanOne($b, $raw);
            }
            if ($v !== null) {
                $out[$b['id']] = $v;
            }
        }

        return $out;
    }

    private static function cleanOne(array $b, $raw)
    {
        if ($b['type'] == 'multi') {
            $vals = [];
            foreach ((array) $raw as $x) {
                if (! is_scalar($x)) {
                    continue;
                }
                $x = self::clean($x);
                if ($x !== '' && ! in_array(mb_strtolower($x), array_map('mb_strtolower', $vals))) {
                    $vals[] = $x;
                }
            }

            return empty($vals) ? null : array_slice($vals, 0, 60);
        }
        if (! is_scalar($raw)) {
            return null;
        }
        if ($b['type'] == 'number') {
            $x = str_replace(',', '.', trim((string) $raw));

            return is_numeric($x) ? mb_substr($x, 0, 20) : null;
        }
        if ($b['type'] == 'notes') {
            $x = trim(str_replace("\r\n", "\n", (string) $raw));

            return $x === '' ? null : mb_substr($x, 0, 5000);
        }
        $x = self::clean($raw, $b['type'] == 'text' ? 500 : 191);

        return $x === '' ? null : $x;
    }

    /** True when a value (one side or both) has something in it. */
    public static function filled($v)
    {
        if (is_array($v)) {
            foreach ($v as $x) {
                if (self::filled($x)) {
                    return true;
                }
            }

            return false;
        }

        return $v !== null && $v !== '';
    }

    /** A value as text: "a, b" for several answers. */
    public static function text($v)
    {
        return is_array($v) ? implode(', ', $v) : (string) $v;
    }

    /* ------------------------------------------------------------------ ready-made forms */

    /** The forms that come with the system: key => lang key of the name. */
    const READY_MADE = ['ent' => 'clinic.ex_ready_ent', 'eye' => 'clinic.ex_ready_eye', 'trauma' => 'coma.ex_ready_trauma',
        'heart' => 'eye.ex_ready_heart', 'child' => 'eye.ex_ready_child', 'bones' => 'eye.ex_ready_bones', 'urology' => 'eye.ex_ready_urology'];

    /** Forms that came later: added once to the clinics that already had their first forms. */
    const LATER = ['trauma', 'heart', 'child', 'bones', 'urology'];

    /** The specialties that mark the trauma form (it opens by itself for an injured emergency). */
    const EMERGENCY = ['emergency', 'urgences', 'emergency medicine', 'médecine d\'urgence'];

    /**
     * A ready-made form in the current language (or $locale): ['name', 'specialties', 'blocks'].
     */
    public static function readyMade($key, $locale = null)
    {
        $fr = str_starts_with((string) ($locale ?: app()->getLocale()), 'fr');
        $L = fn ($en, $fr_text) => $fr ? $fr_text : $en;
        $n = 0;
        $B = function ($type, $label, array $extra = []) use (&$n) {
            $n++;

            return array_merge(['id' => 'b'.$n, 'type' => $type, 'label' => $label], $extra);
        };
        $img = fn ($f) => 'img/clinic_diagrams/'.$f;

        if ($key == 'ent') {
            $blocks = [
                $B('heading', $L('Ear', 'Oreilles')),
                $B('drawing', $L('Right ear', 'Oreille droite'), ['width' => 'quarter', 'image' => $img('ent_ear_right.png')]),
                $B('drawing', $L('Right eardrum', 'Tympan droit'), ['width' => 'quarter', 'image' => $img('ent_eardrum_right.png')]),
                $B('drawing', $L('Left eardrum', 'Tympan gauche'), ['width' => 'quarter', 'image' => $img('ent_eardrum_left.png')]),
                $B('drawing', $L('Left ear', 'Oreille gauche'), ['width' => 'quarter', 'image' => $img('ent_ear_left.png')]),
                $B('multi', $L('Pinna (auricle)', 'Pavillon'), ['sides' => true, 'options' => $L(
                    ['Normal', 'Swelling', 'Tenderness', 'Discharge', 'Skin lesion', 'Pre-auricular sinus', 'Deformity'],
                    ['Normal', 'Tuméfaction', 'Douleur', 'Écoulement', 'Lésion cutanée', 'Fistule pré-auriculaire', 'Malformation'])]),
                $B('multi', $L('Ear canal', 'Conduit auditif externe'), ['sides' => true, 'options' => $L(
                    ['Clear', 'Wax', 'Discharge', 'Oedema / swelling', 'Foreign body', 'Fungal debris', 'Furuncle', 'Exostosis'],
                    ['Libre', 'Cérumen', 'Écoulement', 'Œdème', 'Corps étranger', 'Débris mycosiques', 'Furoncle', 'Exostose'])]),
                $B('multi', $L('Eardrum (tympanic membrane)', 'Tympan'), ['sides' => true, 'options' => $L(
                    ['Intact', 'Central perforation', 'Marginal perforation', 'Attic perforation', 'Retracted', 'Bulging', 'Dull', 'Red / congested',
                        'Fluid level / bubbles', 'Grommet in place', 'Scarred (tympanosclerosis)', 'Not seen'],
                    ['Intact', 'Perforation centrale', 'Perforation marginale', 'Perforation attique', 'Rétracté', 'Bombé', 'Terne', 'Congestif',
                        'Niveau liquide / bulles', 'Aérateur en place', 'Tympanosclérose', 'Non vu'])]),
                $B('choice', $L('Rinne test', 'Test de Rinne'), ['sides' => true, 'width' => 'half', 'options' => $L(['Positive', 'Negative'], ['Positif', 'Négatif'])]),
                $B('choice', $L('Weber test', 'Test de Weber'), ['width' => 'half', 'options' => $L(
                    ['Central', 'Lateralised to the right', 'Lateralised to the left'], ['Indifférent', 'Latéralisé à droite', 'Latéralisé à gauche'])]),
                $B('notes', $L('Ear notes', 'Notes oreilles')),

                $B('heading', $L('Nose', 'Nez')),
                $B('drawing', $L('Nose', 'Nez'), ['width' => 'third', 'image' => $img('ent_nose.png')]),
                $B('multi', $L('Septum', 'Cloison nasale'), ['width' => 'two_thirds', 'options' => $L(
                    ['Central', 'Deviated to the right', 'Deviated to the left', 'Spur', 'Perforation', 'Haematoma'],
                    ['Médiane', 'Déviée à droite', 'Déviée à gauche', 'Éperon', 'Perforation', 'Hématome'])]),
                $B('multi', $L('Turbinates', 'Cornets'), ['sides' => true, 'options' => $L(
                    ['Normal', 'Hypertrophied', 'Pale', 'Congested', 'Bluish'], ['Normaux', 'Hypertrophiés', 'Pâles', 'Congestifs', 'Violacés'])]),
                $B('multi', $L('Nasal cavity', 'Fosse nasale'), ['sides' => true, 'options' => $L(
                    ['Clear', 'Mucoid discharge', 'Purulent discharge', 'Blood / clots', 'Crusts', 'Polyps', 'Mass', 'Foreign body'],
                    ['Libre', 'Sécrétions muqueuses', 'Sécrétions purulentes', 'Sang / caillots', 'Croûtes', 'Polypes', 'Masse', 'Corps étranger'])]),
                $B('choice', $L('Nasal airflow', 'Perméabilité nasale'), ['sides' => true, 'options' => $L(['Good', 'Reduced', 'Absent'], ['Bonne', 'Réduite', 'Nulle'])]),
                $B('notes', $L('Nose and sinus notes', 'Notes nez et sinus')),

                $B('heading', $L('Oral cavity and pharynx', 'Cavité buccale et pharynx')),
                $B('drawing', $L('Oral cavity', 'Cavité buccale'), ['width' => 'third', 'image' => $img('ent_oral_cavity.png')]),
                $B('multi', $L('Lips, teeth and gums', 'Lèvres, dents et gencives'), ['width' => 'two_thirds', 'options' => $L(
                    ['Normal', 'Dental caries', 'Gum disease', 'Ulcer', 'Poor oral hygiene'],
                    ['Normal', 'Caries dentaires', 'Gingivite', 'Ulcération', 'Mauvaise hygiène bucco-dentaire'])]),
                $B('multi', $L('Tongue and floor of mouth', 'Langue et plancher buccal'), ['options' => $L(
                    ['Normal', 'Coated', 'Ulcer', 'Mass', 'Tongue-tie'], ['Normal', 'Saburrale', 'Ulcération', 'Masse', 'Frein court'])]),
                $B('choice', $L('Tonsil size', 'Taille des amygdales'), ['sides' => true, 'options' => $L(
                    ['Grade 0 (removed)', 'Grade 1', 'Grade 2', 'Grade 3', 'Grade 4'], ['Grade 0 (opérées)', 'Grade 1', 'Grade 2', 'Grade 3', 'Grade 4'])]),
                $B('multi', $L('Tonsils', 'Amygdales'), ['sides' => true, 'options' => $L(
                    ['Normal', 'Congested', 'Exudate', 'Crypts / debris', 'Peritonsillar swelling'],
                    ['Normales', 'Congestives', 'Exsudat', 'Cryptes / caséum', 'Tuméfaction péri-amygdalienne'])]),
                $B('multi', $L('Palate and uvula', 'Palais et luette'), ['options' => $L(
                    ['Normal', 'Deviated uvula', 'Long uvula', 'Cleft', 'Ulcer'], ['Normal', 'Luette déviée', 'Luette longue', 'Fente', 'Ulcération'])]),
                $B('multi', $L('Back of the throat', 'Paroi pharyngée postérieure'), ['options' => $L(
                    ['Normal', 'Congested', 'Granular', 'Post-nasal drip', 'Swelling'], ['Normale', 'Congestive', 'Granuleuse', 'Jetage postérieur', 'Bombement'])]),
                $B('notes', $L('Mouth and throat notes', 'Notes bouche et gorge')),

                $B('heading', $L('Neck', 'Cou')),
                $B('drawing', $L('Neck', 'Cou'), ['width' => 'third', 'image' => $img('ent_neck.png')]),
                $B('multi', $L('Lymph nodes', 'Adénopathies'), ['width' => 'two_thirds', 'sides' => true, 'options' => $L(
                    ['None palpable', 'Level I', 'Level II', 'Level III', 'Level IV', 'Level V', 'Tender', 'Firm', 'Hard', 'Matted', 'Mobile', 'Fixed'],
                    ['Aucune palpable', 'Secteur I', 'Secteur II', 'Secteur III', 'Secteur IV', 'Secteur V', 'Douloureuses', 'Fermes', 'Dures', 'En paquet', 'Mobiles', 'Fixées'])]),
                $B('multi', $L('Thyroid', 'Thyroïde'), ['options' => $L(
                    ['Normal', 'Diffuse enlargement', 'Nodule', 'Moves with swallowing', 'Tender'],
                    ['Normale', 'Goitre diffus', 'Nodule', 'Mobile à la déglutition', 'Douloureuse'])]),
                $B('multi', $L('Other neck findings', 'Autres signes cervicaux'), ['options' => $L(
                    ['None', 'Salivary gland swelling', 'Thyroglossal cyst', 'Branchial cyst', 'Abscess'],
                    ['Aucun', 'Tuméfaction salivaire', 'Kyste du tractus thyréoglosse', 'Kyste branchial', 'Abcès'])]),
                $B('notes', $L('Neck notes', 'Notes cou')),

                $B('heading', $L('Larynx', 'Larynx')),
                $B('drawing', $L('Larynx', 'Larynx'), ['width' => 'third', 'image' => $img('ent_larynx.png')]),
                $B('choice', $L('How it was examined', 'Mode d\'examen'), ['width' => 'two_thirds', 'options' => $L(
                    ['Indirect laryngoscopy (mirror)', 'Flexible nasendoscopy', 'Rigid endoscopy', 'Not done'],
                    ['Laryngoscopie indirecte (miroir)', 'Nasofibroscopie', 'Endoscopie rigide', 'Non fait'])]),
                $B('multi', $L('Epiglottis and supraglottis', 'Épiglotte et étage sus-glottique'), ['options' => $L(
                    ['Normal', 'Oedema', 'Congested', 'Mass'], ['Normal', 'Œdème', 'Congestif', 'Masse'])]),
                $B('choice', $L('Vocal cord movement', 'Mobilité des cordes vocales'), ['sides' => true, 'options' => $L(
                    ['Mobile', 'Reduced', 'Fixed'], ['Mobile', 'Diminuée', 'Fixée'])]),
                $B('multi', $L('Vocal cords', 'Cordes vocales'), ['sides' => true, 'options' => $L(
                    ['Normal', 'Congested', 'Nodule', 'Polyp', 'Cyst', 'Leukoplakia', 'Mass', 'Oedema'],
                    ['Normale', 'Congestive', 'Nodule', 'Polype', 'Kyste', 'Leucoplasie', 'Masse', 'Œdème'])]),
                $B('multi', $L('Voice and airway', 'Voix et respiration'), ['options' => $L(
                    ['Normal', 'Hoarse', 'Breathy', 'Stridor'], ['Normale', 'Dysphonie', 'Voix soufflée', 'Stridor'])]),
                $B('notes', $L('Larynx notes', 'Notes larynx')),
            ];

            return [
                'name' => $L('ENT clinical assessment', 'Examen ORL'),
                'specialties' => ['ENT (ear, nose & throat)', 'ENT', 'ORL', 'Oto-rhino-laryngologie'],
                'blocks' => $blocks,
            ];
        }

        if ($key == 'trauma') {
            $done = $L('Done', 'Fait');
            $blocks = [
                $B('heading', $L('What happened', 'Circonstances')),
                $B('choice', $L('How', 'Mécanisme'), ['width' => 'half', 'options' => $L(
                    ['Motorbike', 'Car', 'Pedestrian hit', 'Fall from a height', 'Blows (assault)', 'Machete / knife', 'Gunshot', 'Burn', 'Crushed', 'Bite'],
                    ['Moto', 'Voiture', 'Piéton renversé', 'Chute d\'une hauteur', 'Coups (agression)', 'Machette / couteau', 'Arme à feu', 'Brûlure', 'Écrasement', 'Morsure'])]),
                $B('multi', $L('Protection', 'Protection'), ['width' => 'half', 'options' => $L(
                    ['Helmet worn', 'No helmet', 'Seat belt', 'No seat belt', 'Thrown off', 'Trapped (took time to free)', 'Not known'],
                    ['Casque porté', 'Sans casque', 'Ceinture', 'Sans ceinture', 'Éjecté', 'Incarcéré (désincarcération)', 'Inconnu'])]),
                $B('choice', $L('Lost consciousness', 'Perte de connaissance'), ['width' => 'half', 'options' => $L(
                    ['No', 'Yes, a short time', 'Yes, still unconscious', 'Not known'], ['Non', 'Oui, brève', 'Oui, toujours inconscient', 'Inconnu'])]),
                $B('text', $L('Time of the accident', 'Heure de l\'accident'), ['width' => 'half']),

                $B('heading', $L('A: Airway and neck', 'A : Voies aériennes et rachis cervical')),
                $B('choice', $L('Airway', 'Voies aériennes'), ['width' => 'half', 'options' => $L(
                    ['Clear (talks)', 'Noisy (snoring, gurgling)', 'Blocked', 'Blood or vomit in the mouth'],
                    ['Libres (parle)', 'Bruyantes (ronflement, gargouillement)', 'Obstruées', 'Sang ou vomissement dans la bouche'])]),
                $B('choice', $L('Neck', 'Cou'), ['width' => 'half', 'options' => $L(
                    ['Not painful', 'Painful / tender', 'Cannot be checked (unconscious)'], ['Non douloureux', 'Douloureux', 'Non évaluable (inconscient)'])]),
                $B('multi', $L('Done for the airway', 'Gestes voies aériennes'), ['options' => $L(
                    ['Suction', 'Jaw thrust', 'Oral airway (Guedel)', 'Neck collar', 'Intubated', 'Recovery position'],
                    ['Aspiration', 'Subluxation de la mâchoire', 'Canule de Guedel', 'Minerve', 'Intubé', 'Position latérale de sécurité'])]),

                $B('heading', $L('B: Breathing', 'B : Respiration')),
                $B('choice', $L('Chest moves', 'Ampliation thoracique'), ['width' => 'half', 'options' => $L(
                    ['Both sides equally', 'Less on one side', 'Part moves the wrong way (flail)'], ['Symétrique', 'Diminuée d\'un côté', 'Volet costal (mouvement paradoxal)'])]),
                $B('choice', $L('Air entry', 'Murmure vésiculaire'), ['sides' => true, 'width' => 'half', 'options' => $L(['Good', 'Reduced', 'Absent'], ['Bon', 'Diminué', 'Aboli'])]),
                $B('multi', $L('Chest signs', 'Signes thoraciques'), ['options' => $L(
                    ['Nothing abnormal', 'Chest wound', 'Sucking wound', 'Rib tenderness', 'Crackling under the skin', 'Windpipe pushed to one side'],
                    ['Rien d\'anormal', 'Plaie thoracique', 'Plaie soufflante', 'Douleur costale', 'Emphysème sous-cutané', 'Trachée déviée'])]),
                $B('multi', $L('Done for breathing', 'Gestes respiration'), ['options' => $L(
                    ['Oxygen', 'Wound sealed', 'Needle in the chest', 'Chest drain'], ['Oxygène', 'Pansement occlusif', 'Exsufflation à l\'aiguille', 'Drain thoracique'])]),

                $B('heading', $L('C: Circulation and bleeding', 'C : Circulation et hémorragie')),
                $B('choice', $L('Bleeding', 'Saignement'), ['width' => 'third', 'options' => $L(['None seen', 'Controlled', 'Still bleeding'], ['Aucun visible', 'Contrôlé', 'Persistant'])]),
                $B('choice', $L('Skin', 'Peau'), ['width' => 'third', 'options' => $L(['Warm, pink', 'Cold, pale', 'Cold, sweating'], ['Chaude, rose', 'Froide, pâle', 'Froide, en sueur'])]),
                $B('choice', $L('Capillary refill', 'Temps de recoloration'), ['width' => 'third', 'options' => $L(['Under 2 seconds', 'Over 2 seconds'], ['Moins de 2 secondes', 'Plus de 2 secondes'])]),
                $B('multi', $L('Where blood may be lost', 'Sources de saignement'), ['options' => $L(
                    ['None found', 'Belly (tender, swollen)', 'Pelvis (unstable)', 'Thigh (broken femur)', 'Chest', 'Outside (wounds)'],
                    ['Aucune trouvée', 'Abdomen (douloureux, distendu)', 'Bassin (instable)', 'Cuisse (fracture du fémur)', 'Thorax', 'Extérieur (plaies)'])]),
                $B('multi', $L('Done for circulation', 'Gestes circulation'), ['options' => $L(
                    ['Two IV lines', 'Fluids', 'Pressure dressing', 'Tourniquet', 'Pelvic binder', 'Splint', 'Blood asked'],
                    ['Deux voies veineuses', 'Remplissage', 'Pansement compressif', 'Garrot', 'Ceinture pelvienne', 'Attelle', 'Sang demandé'])]),

                $B('heading', $L('D: Brain (the coma score and pupils are in Vital signs)', 'D : Neurologique (score de coma et pupilles dans Signes vitaux)')),
                $B('number', $L('Blood sugar', 'Glycémie'), ['width' => 'third', 'unit' => 'mg/dL']),
                $B('choice', $L('Fits', 'Convulsions'), ['width' => 'third', 'options' => $L(['None', 'Before arrival', 'Here'], ['Aucune', 'Avant l\'arrivée', 'Ici'])]),
                $B('choice', $L('Remembers the accident', 'Se souvient de l\'accident'), ['width' => 'third', 'options' => $L(['Yes', 'No', 'Cannot say'], ['Oui', 'Non', 'Non évaluable'])]),
                $B('multi', $L('Head', 'Tête'), ['options' => $L(
                    ['No injury', 'Scalp wound', 'Swelling', 'Blood or fluid from the ear', 'Blood or fluid from the nose', 'Bruising around the eyes', 'Bruise behind the ear', 'Skull pushed in'],
                    ['Pas de lésion', 'Plaie du cuir chevelu', 'Tuméfaction', 'Otorragie / otorrhée', 'Épistaxis / rhinorrhée', 'Ecchymose péri-orbitaire (lunettes)', 'Ecchymose rétro-auriculaire', 'Embarrure'])]),

                $B('heading', $L('E: The whole body (undressed)', 'E : Tout le corps (déshabillé)')),
                $B('drawing', $L('Mark the injuries', 'Marquer les lésions'), ['width' => 'half', 'image' => $img('body_front_back.svg')]),
                $B('multi', $L('Broken bone suspected', 'Fracture suspectée'), ['sides' => true, 'options' => $L(
                    ['Collarbone', 'Arm', 'Forearm', 'Wrist / hand', 'Ribs', 'Pelvis', 'Thigh (femur)', 'Leg (tibia)', 'Ankle / foot', 'Spine', 'Jaw'],
                    ['Clavicule', 'Bras', 'Avant-bras', 'Poignet / main', 'Côtes', 'Bassin', 'Cuisse (fémur)', 'Jambe (tibia)', 'Cheville / pied', 'Rachis', 'Mâchoire'])]),
                $B('multi', $L('Wounds', 'Plaies'), ['options' => $L(
                    ['Cut', 'Deep cut', 'Road rash (graze)', 'Crush', 'Bite', 'Burn', 'Bone seen (open fracture)', 'Foreign body'],
                    ['Plaie simple', 'Plaie profonde', 'Dermabrasion', 'Écrasement', 'Morsure', 'Brûlure', 'Os visible (fracture ouverte)', 'Corps étranger'])]),
                $B('number', $L('Burnt skin', 'Surface brûlée'), ['width' => 'third', 'unit' => '%']),
                $B('choice', $L('Body temperature', 'Température du corps'), ['width' => 'third', 'options' => $L(['Normal', 'Cold', 'Hot'], ['Normale', 'Froide', 'Chaude'])]),
                $B('choice', $L('Tetanus', 'Tétanos'), ['width' => 'third', 'options' => $L(['Given today', 'Up to date', 'To give'], ['Fait aujourd\'hui', 'À jour', 'À faire'])]),

                $B('heading', $L('Next', 'Suite')),
                $B('multi', $L('Tests', 'Examens'), ['options' => $L(
                    ['X-ray', 'Ultrasound of the belly (FAST)', 'CT scan (elsewhere)', 'Blood group', 'Haemoglobin', 'Blood sugar'],
                    ['Radiographie', 'Échographie abdominale (FAST)', 'Scanner (ailleurs)', 'Groupe sanguin', 'Hémoglobine', 'Glycémie'])]),
                $B('choice', $L('Decision', 'Décision'), ['options' => $L(
                    ['Watch in emergency', 'Admit to a ward', 'Theatre', 'Refer (scanner, neurosurgery)', 'Home with advice'],
                    ['Surveillance aux urgences', 'Hospitaliser', 'Bloc opératoire', 'Référer (scanner, neurochirurgie)', 'Retour à domicile avec conseils'])]),
                $B('notes', $L('Other findings', 'Autres constatations')),
            ];

            return [
                'name' => $L('Trauma: first look (ABCDE)', 'Traumatisme : bilan initial (ABCDE)'),
                'specialties' => ['Emergency', 'Urgences', 'Emergency medicine', 'Médecine d\'urgence'],
                'blocks' => $blocks,
            ];
        }

        if ($key == 'eye') {
            $va = ['6/6', '6/9', '6/12', '6/18', '6/24', '6/36', '6/60', '3/60', $L('Counts fingers', 'Compte les doigts'),
                $L('Hand movements', 'Voit bouger la main'), $L('Perceives light', 'Perception lumineuse'), $L('No light perception', 'Pas de perception lumineuse')];
            $blocks = [
                $B('heading', $L('Vision and eye pressure', 'Acuité visuelle et tension oculaire')),
                $B('choice', $L('Visual acuity (without glasses)', 'Acuité visuelle sans correction'), ['sides' => true, 'width' => 'half', 'options' => $va]),
                $B('choice', $L('Visual acuity (pinhole / with glasses)', 'Acuité visuelle au trou sténopéique / avec correction'), ['sides' => true, 'width' => 'half', 'options' => $va]),
                $B('number', $L('Eye pressure (IOP)', 'Tension oculaire (PIO)'), ['sides' => true, 'width' => 'half', 'unit' => 'mmHg']),
                $B('text', $L('Refraction / glasses', 'Réfraction / correction'), ['sides' => true, 'width' => 'half']),

                $B('heading', $L('Front of the eye', 'Segment antérieur')),
                $B('drawing', $L('Right eye', 'Œil droit'), ['width' => 'half', 'image' => $img('eye_front_right.svg')]),
                $B('drawing', $L('Left eye', 'Œil gauche'), ['width' => 'half', 'image' => $img('eye_front_left.svg')]),
                $B('multi', $L('Eyelids and lashes', 'Paupières et cils'), ['sides' => true, 'options' => $L(
                    ['Normal', 'Swelling', 'Ptosis', 'Chalazion', 'Stye', 'Blepharitis', 'Entropion', 'Ectropion', 'Trichiasis'],
                    ['Normales', 'Œdème', 'Ptosis', 'Chalazion', 'Orgelet', 'Blépharite', 'Entropion', 'Ectropion', 'Trichiasis'])]),
                $B('multi', $L('Conjunctiva', 'Conjonctive'), ['sides' => true, 'options' => $L(
                    ['Normal', 'Red / injected', 'Discharge', 'Pterygium', 'Pinguecula', 'Subconjunctival haemorrhage', 'Follicles / papillae', 'Pale'],
                    ['Normale', 'Hyperhémie', 'Sécrétions', 'Ptérygion', 'Pinguécula', 'Hémorragie sous-conjonctivale', 'Follicules / papilles', 'Pâle'])]),
                $B('multi', $L('Cornea', 'Cornée'), ['sides' => true, 'options' => $L(
                    ['Clear', 'Scar / opacity', 'Ulcer', 'Foreign body', 'Oedema', 'Abrasion (fluorescein positive)', 'Arcus'],
                    ['Claire', 'Taie / opacité', 'Ulcère', 'Corps étranger', 'Œdème', 'Érosion (fluorescéine +)', 'Arc sénile'])]),
                $B('multi', $L('Anterior chamber', 'Chambre antérieure'), ['sides' => true, 'options' => $L(
                    ['Deep and quiet', 'Shallow', 'Cells / flare', 'Hypopyon', 'Hyphaema'],
                    ['Profonde et calme', 'Étroite', 'Tyndall', 'Hypopion', 'Hyphéma'])]),
                $B('multi', $L('Pupil', 'Pupille'), ['sides' => true, 'options' => $L(
                    ['Round and reactive', 'Sluggish', 'RAPD', 'Irregular', 'Fixed and dilated'],
                    ['Ronde et réactive', 'Paresseuse', 'DPAR', 'Irrégulière', 'Aréactive dilatée'])]),
                $B('multi', $L('Lens', 'Cristallin'), ['sides' => true, 'options' => $L(
                    ['Clear', 'Early cataract', 'Mature cataract', 'Lens implant (IOL)', 'No lens (aphakia)'],
                    ['Clair', 'Cataracte débutante', 'Cataracte mûre', 'Implant (pseudophakie)', 'Aphakie'])]),
                $B('multi', $L('Eye movements', 'Oculomotricité'), ['options' => $L(
                    ['Full', 'Restricted', 'Squint', 'Nystagmus', 'Painful'], ['Normale', 'Limitée', 'Strabisme', 'Nystagmus', 'Douloureuse'])]),

                $B('heading', $L('Back of the eye (fundus)', 'Fond d\'œil')),
                $B('drawing', $L('Right fundus', 'Fond d\'œil droit'), ['width' => 'half', 'image' => $img('eye_fundus_right.svg')]),
                $B('drawing', $L('Left fundus', 'Fond d\'œil gauche'), ['width' => 'half', 'image' => $img('eye_fundus_left.svg')]),
                $B('text', $L('Cup-to-disc ratio', 'Rapport cup/disc'), ['sides' => true, 'width' => 'half']),
                $B('multi', $L('Fundus findings', 'Fond d\'œil'), ['sides' => true, 'options' => $L(
                    ['Normal', 'Glaucomatous cupping', 'Diabetic retinopathy', 'Hypertensive retinopathy', 'Papilloedema', 'Retinal detachment', 'Macular changes', 'Not seen'],
                    ['Normal', 'Excavation glaucomateuse', 'Rétinopathie diabétique', 'Rétinopathie hypertensive', 'Œdème papillaire', 'Décollement de rétine', 'Atteinte maculaire', 'Non vu'])]),
                $B('notes', $L('Eye notes', 'Notes ophtalmologiques')),
            ];

            return [
                'name' => $L('Eye examination', 'Examen ophtalmologique'),
                'specialties' => ['Ophthalmology', 'Ophtalmologie', 'Eye clinic'],
                'blocks' => $blocks,
            ];
        }

        return ExamFormsMore::get((string) $key, $L, $B, $img);
    }

    // ------------------------------------------------------------------ the reader's language

    /** The ready-made forms in both languages, cleaned as they are stored: [key => ['en' => def, 'fr' => def]]. */
    private static function bothLanguages(): array
    {
        static $all = null;
        if ($all !== null) {
            return $all;
        }
        $all = [];
        foreach (array_keys(self::READY_MADE) as $key) {
            foreach (['en', 'fr'] as $lang) {
                $d = self::readyMade($key, $lang);
                $d['name'] = self::clean($d['name']);
                $d['by_id'] = [];
                foreach ($d['blocks'] as $b) {
                    $b['label'] = self::clean($b['label']);
                    $b['options'] = array_map(fn ($o) => self::clean($o), $b['options'] ?? []);
                    $d['by_id'][$b['id']] = $b;
                }
                $all[$key][$lang] = $d;
            }
        }

        return $all;
    }

    /** A form's name in the reader's language when it is still a ready-made form's name (in either language). */
    public static function localName($name, $locale = null): string
    {
        $want = str_starts_with((string) ($locale ?: app()->getLocale()), 'fr') ? 'fr' : 'en';
        foreach (self::bothLanguages() as $both) {
            if (in_array((string) $name, [$both['en']['name'], $both['fr']['name']], true)) {
                return $both[$want]['name'];
            }
        }

        return (string) $name;
    }

    /**
     * A form's blocks in the reader's language. A ready-made form (trauma, ENT, eye) is stored in the language of whoever
     * first opened it; each title and answer still as it came (in English or French) is shown in the reader's language,
     * what the hospital changed or added stays as written. What a consultation keeps is what the doctor saw.
     */
    public static function localBlocks($template, $locale = null): array
    {
        $blocks = $template->blocks ?: [];
        if (! $blocks) {
            return [];
        }
        $want = str_starts_with((string) ($locale ?: app()->getLocale()), 'fr') ? 'fr' : 'en';
        // which ready-made form it is: the one most of its blocks still match (same place, same kind, same title)
        $best = null;
        $most = 0;
        foreach (self::bothLanguages() as $key => $both) {
            $n = 0;
            foreach ($blocks as $b) {
                $e = $both['en']['by_id'][$b['id'] ?? ''] ?? null;
                $f = $both['fr']['by_id'][$b['id'] ?? ''] ?? null;
                if ($e && $e['type'] === ($b['type'] ?? null) && in_array($b['label'] ?? null, [$e['label'], $f['label']], true)) {
                    $n++;
                }
            }
            if ($n > $most) {
                [$best, $most] = [$key, $n];
            }
        }
        if (! $best || $most < max(3, count($blocks) / 2)) {
            return $blocks;
        }
        $both = self::bothLanguages()[$best];
        foreach ($blocks as &$b) {
            $e = $both['en']['by_id'][$b['id'] ?? ''] ?? null;
            $f = $both['fr']['by_id'][$b['id'] ?? ''] ?? null;
            if (! $e || $e['type'] !== ($b['type'] ?? null)) {
                continue;
            }
            $to = $want === 'fr' ? $f : $e;
            if (in_array($b['label'] ?? null, [$e['label'], $f['label']], true)) {
                $b['label'] = $to['label'];
            }
            if (! empty($b['options'])) {
                $map = [];
                foreach ($e['options'] as $i => $o) {
                    $map[$o] = $to['options'][$i] ?? $o;
                    $map[$f['options'][$i] ?? $o] = $to['options'][$i] ?? $o;
                }
                $seen = [];
                $b['options'] = array_values(array_filter(array_map(fn ($o) => $map[$o] ?? $o, $b['options']), function ($o) use (&$seen) {
                    $k = mb_strtolower($o);
                    if (isset($seen[$k])) {
                        return false;
                    }

                    return $seen[$k] = true;
                }));
            }
        }
        unset($b);

        return $blocks;
    }

    /** Adds a ready-made form to the business. */
    public static function addReadyMade($business_id, $key, $user_id = null)
    {
        $def = self::readyMade($key);
        if (! $def) {
            return null;
        }
        $max = (int) ClinicExamTemplate::where('business_id', $business_id)->max('sort_order');

        return ClinicExamTemplate::create([
            'business_id' => $business_id,
            'name' => $def['name'],
            'specialties' => $def['specialties'],
            'blocks' => self::normalizeBlocks($def['blocks'], $business_id),
            'is_active' => 1,
            'sort_order' => $max + 1,
            'created_by' => $user_id,
        ]);
    }

    /**
     * The first time: the ready-made ENT and eye forms are added (once; a clinic that deletes them does
     * not get them back, except from the "add a ready-made form" button).
     */
    public static function seed($business_id)
    {
        $marker = fn () => DB::table('clinic_options')->where('business_id', $business_id)->where('list_key', '_seeded')->where('value', 'exam_templates');
        if ($marker()->exists()) {
            return;
        }
        DB::transaction(function () use ($business_id, $marker) {
            // one at a time: two first visits at once must not add the forms twice
            DB::table('business')->where('id', $business_id)->lockForUpdate()->first();
            if ($marker()->exists()) {
                return;
            }
            if (! ClinicExamTemplate::withTrashed()->where('business_id', $business_id)->exists()) {
                foreach (array_keys(self::READY_MADE) as $key) {
                    self::addReadyMade($business_id, $key);
                }
            }
            DB::table('clinic_options')->insert(['business_id' => $business_id, 'list_key' => '_seeded', 'value' => 'exam_templates',
                'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
        });
    }

    /**
     * Forms that came later (trauma, heart, children, bones, urology): added once to a clinic that already had its first
     * forms, unless it made its own form for that specialty. A clinic that deletes one does not get it back, except from the "add a ready-made form" button.
     */
    public static function seedLater($business_id)
    {
        foreach (self::LATER as $key) {
            $marker = fn () => DB::table('clinic_options')->where('business_id', $business_id)->where('list_key', '_seeded')->where('value', 'exam_templates_'.$key);
            if ($marker()->exists()) {
                continue;
            }
            DB::transaction(function () use ($business_id, $marker, $key) {
                DB::table('business')->where('id', $business_id)->lockForUpdate()->first();
                if ($marker()->exists()) {
                    return;
                }
                if ($key === 'trauma' ? ! self::forEmergency($business_id, true) : ! self::hasFor($business_id, $key)) {
                    self::addReadyMade($business_id, $key);
                }
                DB::table('clinic_options')->insert(['business_id' => $business_id, 'list_key' => '_seeded', 'value' => 'exam_templates_'.$key,
                    'sort_order' => 0, 'created_at' => now(), 'updated_at' => now()]);
            });
        }
    }

    /** Does the clinic already have (or had) a form of its own for the specialty of this ready-made one? */
    public static function hasFor($business_id, string $key): bool
    {
        $want = array_map('mb_strtolower', self::readyMade($key)['specialties'] ?? []);

        return ClinicExamTemplate::withTrashed()->where('business_id', $business_id)->get(['specialties'])
            ->contains(fn ($t) => (bool) array_intersect($want, array_map(fn ($x) => mb_strtolower(trim($x)), (array) $t->specialties)));
    }

    /** The clinic's trauma form (its specialties say "emergency"), or null. */
    public static function forEmergency($business_id, $with_trashed = false)
    {
        $q = ClinicExamTemplate::where('business_id', $business_id)->orderBy('sort_order')->orderBy('id');
        if ($with_trashed) {
            $q->withTrashed();
        } else {
            $q->where('is_active', 1);
        }

        return $q->get(['id', 'specialties'])->first(fn ($t) => (bool) array_intersect(self::EMERGENCY, array_map(fn ($x) => mb_strtolower(trim($x)), (array) $t->specialties)));
    }

    /**
     * Active forms of the business for the consultation: [id => ['name', 'specialties' (lower case)]].
     */
    public static function forConsultation($business_id)
    {
        self::seed($business_id);
        self::seedLater($business_id);

        return ClinicExamTemplate::where('business_id', $business_id)->where('is_active', 1)
            ->orderBy('sort_order')->orderBy('name')->get(['id', 'name', 'specialties'])
            ->map(fn ($t) => ['id' => $t->id, 'name' => self::localName($t->name),
                'specialties' => array_values(array_map(fn ($s) => mb_strtolower(trim($s)), (array) $t->specialties))])
            ->values()->all();
    }
}
