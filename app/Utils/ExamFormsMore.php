<?php

namespace App\Utils;

/**
 * Ready-made examination forms for the heart, children, bones and joints, and urology (read by ClinicExamTemplates::readyMade).
 * The English and the French lists of a question must have the same answers in the same order: a form is shown in the reader's language.
 */
class ExamFormsMore
{
    const KEYS = ['heart', 'child', 'bones', 'urology'];

    public static function get(string $key, callable $L, callable $B, callable $img): ?array
    {
        return in_array($key, self::KEYS, true) ? self::$key($L, $B, $img) : null;
    }

    private static function heart($L, $B, $img): array
    {
        $many = fn ($w, $en, $fr, $x = []) => $B('multi', $w, $x + ['options' => $L($en, $fr)]);
        $one = fn ($w, $en, $fr, $x = []) => $B('choice', $w, $x + ['options' => $L($en, $fr)]);
        $h = ['width' => 'half'];
        $t = ['width' => 'third'];

        return ['name' => $L('Heart examination', 'Examen cardiologique'), 'specialties' => ['Cardiology', 'Cardiologie', 'Cardiologist', 'Cardiologue'], 'blocks' => [
            $B('heading', $L('What the patient feels', 'Ce que ressent le patient')),
            $one($L('Breathless (NYHA)', 'Essoufflement (NYHA)'), ['I: no limit', 'II: on strong effort', 'III: on small effort', 'IV: at rest'], ['I : aucune gêne', 'II : effort important', 'III : petit effort', 'IV : au repos'], $h),
            $many($L('At night', 'La nuit'), ['Sleeps flat', 'Needs pillows', 'Wakes breathless', 'Coughs lying down'], ['Dort à plat', 'Besoin d\'oreillers', 'Réveil par l\'essoufflement', 'Toux en position couchée'], $h),
            $one($L('Chest pain', 'Douleur thoracique'), ['None', 'On effort, stops at rest', 'At rest', 'More than 20 minutes', 'When breathing in', 'When pressed'], ['Aucune', 'À l\'effort, cède au repos', 'Au repos', 'Plus de 20 minutes', 'À l\'inspiration', 'À la pression'], $h),
            $many($L('Others', 'Autres'), ['Palpitations', 'Fainted', 'Swollen legs', 'Tired quickly', 'Calf pain when walking', 'None'], ['Palpitations', 'Syncope', 'Jambes enflées', 'Fatigue rapide', 'Douleur du mollet à la marche', 'Aucun'], $h),
            $many($L('Risks', 'Facteurs de risque'), ['High blood pressure', 'Diabetes', 'Smoker', 'High cholesterol', 'Overweight', 'Heart disease in the family', 'Rheumatic fever as a child', 'Recent birth', 'Alcohol', 'None known'],
                ['Hypertension', 'Diabète', 'Tabac', 'Cholestérol élevé', 'Surpoids', 'Maladie du cœur dans la famille', 'Rhumatisme articulaire aigu dans l\'enfance', 'Accouchement récent', 'Alcool', 'Aucun connu']),

            $B('heading', $L('Pulse and vessels', 'Pouls et vaisseaux')),
            $one($L('Rhythm', 'Rythme'), ['Regular', 'Extra beats', 'Irregular all the time'], ['Régulier', 'Extrasystoles', 'Irrégulier en permanence'], $t),
            $one($L('Neck veins', 'Jugulaires'), ['Not raised', 'Raised', 'Raised when the liver is pressed'], ['Non turgescentes', 'Turgescentes', 'Reflux hépato-jugulaire'], $t),
            $B('text', $L('Blood pressure standing', 'Tension debout'), $t),
            $B('text', $L('Blood pressure in each arm', 'Tension à chaque bras'), $h + ['sides' => true]),
            $many($L('Pulses not felt', 'Pouls non perçus'), ['None: all felt', 'Radial', 'Femoral', 'Popliteal', 'Foot'], ['Aucun : tous perçus', 'Radial', 'Fémoral', 'Poplité', 'Pied'], $h + ['sides' => true]),
            $many($L('Noise over the vessels', 'Souffle vasculaire'), ['None', 'Carotid', 'Belly', 'Groin'], ['Aucun', 'Carotide', 'Abdomen', 'Aine'], $h + ['sides' => true]),

            $B('heading', $L('Heart', 'Cœur')),
            $B('drawing', $L('Where it is heard (A aortic, P pulmonary, T tricuspid, M mitral)', 'Où on l\'entend (A aortique, P pulmonaire, T tricuspide, M mitral)'), $t + ['image' => $img('chest_front.svg')]),
            $one($L('Apex beat', 'Choc de pointe'), ['In its place', 'Moved to the left', 'Strong', 'Not felt'], ['En place', 'Dévié à gauche', 'Ample', 'Non perçu'], $h),
            $many($L('Heart sounds', 'Bruits du cœur'), ['Normal', 'Quiet', 'Loud first sound', 'Loud second sound', 'Third sound (gallop)', 'Fourth sound', 'Click', 'Rub'], ['Normaux', 'Assourdis', 'B1 éclatant', 'B2 éclatant', 'B3 (galop)', 'B4', 'Claquement', 'Frottement']),
            $one($L('Murmur', 'Souffle'), ['None', 'Systolic', 'Diastolic', 'Both', 'Continuous'], ['Aucun', 'Systolique', 'Diastolique', 'Les deux', 'Continu'], $t),
            $one($L('Strength of the murmur', 'Intensité du souffle'), ['1/6', '2/6', '3/6', '4/6', '5/6', '6/6'], ['1/6', '2/6', '3/6', '4/6', '5/6', '6/6'], $t),
            $many($L('Loudest at', 'Maximum'), ['Aortic', 'Pulmonary', 'Tricuspid', 'Mitral', 'Goes to the armpit', 'Goes to the neck'], ['Aortique', 'Pulmonaire', 'Tricuspide', 'Mitral', 'Irradie vers l\'aisselle', 'Irradie vers le cou'], $t),

            $B('heading', $L('Lungs, belly, legs', 'Poumons, abdomen, jambes')),
            $many($L('Lungs', 'Poumons'), ['Clear', 'Crackles at the base', 'Crackles everywhere', 'Wheeze', 'Dull (fluid)'], ['Libres', 'Crépitants aux bases', 'Crépitants diffus', 'Sibilants', 'Matité (épanchement)'], $h + ['sides' => true]),
            $many($L('Belly', 'Abdomen'), ['Normal', 'Large liver', 'Painful liver', 'Ascites'], ['Normal', 'Gros foie', 'Foie douloureux', 'Ascite'], $h),
            $one($L('Swelling (oedema)', 'Œdèmes'), ['None', 'Ankles', 'Up to the knees', 'Above the knees', 'Whole body'], ['Aucun', 'Chevilles', 'Jusqu\'aux genoux', 'Au-dessus des genoux', 'Généralisés'], $h),

            $B('heading', $L('ECG and ultrasound', 'ECG et échographie')),
            $many($L('ECG', 'ECG'), ['Not done', 'Normal', 'Atrial fibrillation', 'Thick left ventricle', 'Left bundle branch block', 'Right bundle branch block', 'Heart block', 'ST raised', 'ST lowered', 'T waves upside down', 'Q waves'],
                ['Non fait', 'Normal', 'Fibrillation auriculaire', 'Hypertrophie ventriculaire gauche', 'Bloc de branche gauche', 'Bloc de branche droit', 'Bloc auriculo-ventriculaire', 'Sus-décalage ST', 'Sous-décalage ST', 'Ondes T négatives', 'Ondes Q']),
            $B('number', $L('ECG rate', 'Fréquence à l\'ECG'), $t + ['unit' => '/min']),
            $B('number', $L('Ejection fraction', 'Fraction d\'éjection'), $t + ['unit' => '%']),
            $B('text', $L('Ultrasound: in a few words', 'Échographie : en quelques mots'), $t),
            $B('notes', $L('Other heart findings', 'Autres constatations cardiologiques')),
        ]];
    }

    private static function child($L, $B, $img): array
    {
        $many = fn ($w, $en, $fr, $x = []) => $B('multi', $w, $x + ['options' => $L($en, $fr)]);
        $one = fn ($w, $en, $fr, $x = []) => $B('choice', $w, $x + ['options' => $L($en, $fr)]);
        $h = ['width' => 'half'];
        $t = ['width' => 'third'];

        return ['name' => $L('Examination of a child', 'Examen de l\'enfant'), 'specialties' => ['Paediatrics', 'Pediatrics', 'Pédiatrie', 'Paediatrician', 'Pédiatre'], 'blocks' => [
            $B('heading', $L('Danger signs: to treat at once', 'Signes de danger : à traiter tout de suite')),
            $many($L('Danger signs', 'Signes de danger'), ['None', 'Cannot drink or breastfeed', 'Vomits everything', 'Fits with this illness', 'Very sleepy or unconscious', 'Chest pulled in when breathing', 'Blue lips or tongue', 'Cold hands and feet'],
                ['Aucun', 'Ne peut ni boire ni téter', 'Vomit tout', 'Convulsions pendant cette maladie', 'Léthargique ou inconscient', 'Tirage sous-costal', 'Lèvres ou langue bleues', 'Mains et pieds froids']),

            $B('heading', $L('Birth and growth', 'Naissance et croissance')),
            $one($L('Born', 'Né'), ['At term', 'Before term', 'Not known'], ['À terme', 'Prématuré', 'Inconnu'], $t),
            $B('number', $L('Birth weight', 'Poids de naissance'), $t + ['unit' => 'kg']),
            $many($L('At birth', 'À la naissance'), ['No problem', 'Did not cry at once', 'Jaundice', 'Kept in hospital', 'Caesarean'], ['Sans problème', 'N\'a pas crié tout de suite', 'Ictère', 'Hospitalisé', 'Césarienne'], $t),
            $one($L('Vaccines', 'Vaccins'), ['Up to date (card seen)', 'Up to date (said)', 'Late', 'None', 'Not known'], ['À jour (carnet vu)', 'À jour (déclaré)', 'En retard', 'Aucun', 'Inconnu'], $h),
            $many($L('Food', 'Alimentation'), ['Breast only', 'Breast and other food', 'Formula', 'Family food', 'Eats badly'], ['Sein exclusif', 'Sein et autres aliments', 'Lait artificiel', 'Plat familial', 'Mange mal'], $h),
            $B('number', $L('Head circumference', 'Périmètre crânien'), $t + ['unit' => 'cm']),
            $B('number', $L('Mid-upper arm circumference', 'Périmètre brachial'), $t + ['unit' => 'mm']),
            $one($L('Development for the age', 'Développement pour l\'âge'), ['As expected', 'Late to sit or walk', 'Late to talk', 'Lost what was learnt'], ['Normal', 'Retard pour s\'asseoir ou marcher', 'Retard de langage', 'Perte des acquis'], $t),

            $B('heading', $L('General look', 'État général')),
            $one($L('Behaviour', 'Comportement'), ['Plays, smiles', 'Cries but is calmed', 'Irritable', 'Weak'], ['Joue, sourit', 'Pleure mais se calme', 'Irritable', 'Abattu'], $h),
            $one($L('Paleness of the palms', 'Pâleur des paumes'), ['None', 'Some', 'Severe'], ['Aucune', 'Légère', 'Sévère'], $h),
            $many($L('Signs of lack of water', 'Signes de déshydratation'), ['None', 'Sunken eyes', 'Drinks eagerly', 'Drinks badly', 'Skin goes back slowly', 'Skin goes back very slowly (over 2 seconds)', 'Sunken fontanelle'],
                ['Aucun', 'Yeux enfoncés', 'Boit avidement', 'Boit mal', 'Pli cutané lent', 'Pli cutané très lent (plus de 2 secondes)', 'Fontanelle déprimée']),
            $many($L('Lack of food', 'Malnutrition'), ['No sign', 'Very thin', 'Both feet swollen', 'Hair changed', 'Skin changed'], ['Aucun signe', 'Amaigrissement visible', 'Œdèmes des deux pieds', 'Cheveux modifiés', 'Peau modifiée']),

            $B('heading', $L('Breathing and heart', 'Respiration et cœur')),
            $B('number', $L('Breaths counted in one full minute', 'Respirations comptées sur une minute entière'), $h + ['unit' => '/min']),
            $one($L('Fast for the age (60 under 2 months, 50 up to 11 months, 40 from 1 to 5 years)', 'Rapide pour l\'âge (60 avant 2 mois, 50 jusqu\'à 11 mois, 40 de 1 à 5 ans)'), ['No', 'Yes'], ['Non', 'Oui'], $h),
            $many($L('Work of breathing', 'Lutte respiratoire'), ['None', 'Nostrils move', 'Ribs pulled in', 'Grunting', 'Noise when breathing in (stridor)', 'Wheeze'], ['Aucune', 'Battement des ailes du nez', 'Tirage', 'Geignement', 'Stridor', 'Sifflement'], $h),
            $many($L('Lungs', 'Poumons'), ['Clear', 'Crackles', 'Wheeze', 'Less air'], ['Libres', 'Crépitants', 'Sibilants', 'Murmure diminué'], $h + ['sides' => true]),
            $many($L('Heart', 'Cœur'), ['Normal', 'Murmur', 'Too fast', 'Femoral pulses not felt'], ['Normal', 'Souffle', 'Trop rapide', 'Pouls fémoraux absents'], $h),

            $B('heading', $L('Head, throat, belly, skin', 'Tête, gorge, abdomen, peau')),
            $one($L('Fontanelle', 'Fontanelle'), ['Flat', 'Bulging', 'Sunken', 'Closed'], ['Plane', 'Bombée', 'Déprimée', 'Fermée'], $t),
            $one($L('Neck', 'Nuque'), ['Supple', 'Stiff'], ['Souple', 'Raide'], $t),
            $many($L('Throat and mouth', 'Gorge et bouche'), ['Normal', 'Red throat', 'Pus on the tonsils', 'White patches', 'Ulcers', 'Measles spots'], ['Normales', 'Gorge rouge', 'Angine purulente', 'Muguet', 'Ulcérations', 'Signe de Koplik'], $t),
            $many($L('Ears', 'Oreilles'), ['Normal', 'Red eardrum', 'Pus', 'Painful behind the ear'], ['Normales', 'Tympan rouge', 'Pus', 'Douleur derrière l\'oreille'], $h + ['sides' => true]),
            $many($L('Belly', 'Abdomen'), ['Soft', 'Painful', 'Swollen', 'Large liver', 'Large spleen', 'Hernia'], ['Souple', 'Douloureux', 'Ballonné', 'Gros foie', 'Grosse rate', 'Hernie'], $h),
            $many($L('Skin', 'Peau'), ['Normal', 'Rash', 'Blisters', 'Pus', 'Scabies', 'Ringworm', 'Red or purple spots that do not fade', 'Jaundice', 'Marks of blows'], ['Normale', 'Éruption', 'Vésicules', 'Pus', 'Gale', 'Teigne', 'Purpura', 'Ictère', 'Traces de coups'], $h),
            $many($L('Genitals', 'Organes génitaux'), ['Normal', 'Undescended testicle', 'Hydrocele', 'Phimosis (tight foreskin)', 'Not looked at'], ['Normaux', 'Testicule non descendu', 'Hydrocèle', 'Phimosis', 'Non examinés'], $h),
            $B('drawing', $L('Mark on the body', 'Marquer sur le corps'), $t + ['image' => $img('body_front_back.svg')]),
            $B('notes', $L('Other findings in the child', 'Autres constatations chez l\'enfant')),
        ]];
    }

    private static function bones($L, $B, $img): array
    {
        $many = fn ($w, $en, $fr, $x = []) => $B('multi', $w, $x + ['options' => $L($en, $fr)]);
        $one = fn ($w, $en, $fr, $x = []) => $B('choice', $w, $x + ['options' => $L($en, $fr)]);
        $h = ['width' => 'half'];
        $t = ['width' => 'third'];

        return ['name' => $L('Bones and joints', 'Os et articulations'), 'specialties' => ['Orthopaedics & traumatology', 'Orthopaedics', 'Orthopedics', 'Traumatology', 'Orthopédie-traumatologie', 'Orthopédie', 'Traumatologie', 'Rheumatology', 'Rhumatologie'], 'blocks' => [
            $B('heading', $L('The complaint', 'La plainte')),
            $many($L('Where', 'Où'), ['Neck', 'Back', 'Shoulder', 'Elbow', 'Wrist', 'Hand', 'Hip', 'Thigh', 'Knee', 'Leg', 'Ankle', 'Foot'], ['Cou', 'Dos', 'Épaule', 'Coude', 'Poignet', 'Main', 'Hanche', 'Cuisse', 'Genou', 'Jambe', 'Cheville', 'Pied'], ['sides' => true]),
            $one($L('Began', 'Début'), ['After an accident', 'Suddenly, without accident', 'Slowly'], ['Après un accident', 'Brutal, sans accident', 'Progressif'], $t),
            $one($L('Pain', 'Douleur'), ['When moving', 'At rest', 'At night', 'All the time', 'None'], ['Au mouvement', 'Au repos', 'La nuit', 'Permanente', 'Aucune'], $t),
            $B('number', $L('Pain from 0 to 10', 'Douleur de 0 à 10'), $t + ['unit' => '/10']),
            $one($L('Stiff in the morning', 'Raideur du matin'), ['No', 'Under 30 minutes', 'Over 30 minutes'], ['Non', 'Moins de 30 minutes', 'Plus de 30 minutes'], $h),
            $many($L('Treated before by', 'Déjà traité par'), ['Nobody', 'Hospital', 'Traditional bone setter', 'Massage', 'Medicines bought alone'], ['Personne', 'Hôpital', 'Rebouteux', 'Massage', 'Automédication'], $h),

            $B('heading', $L('Look and feel', 'Inspection et palpation')),
            $B('drawing', $L('Mark the place', 'Marquer l\'endroit'), $t + ['image' => $img('body_front_back.svg')]),
            $many($L('Seen', 'À l\'inspection'), ['Normal', 'Swelling', 'Deformed', 'Shortened limb', 'Muscle wasted', 'Wound', 'Bone seen', 'Scar', 'Redness', 'Pus coming out'], ['Normale', 'Tuméfaction', 'Déformation', 'Membre raccourci', 'Amyotrophie', 'Plaie', 'Os visible', 'Cicatrice', 'Rougeur', 'Écoulement de pus'], $h),
            $many($L('Felt', 'À la palpation'), ['Not painful', 'Pain on the bone', 'Pain on the joint line', 'Hot', 'Fluid in the joint', 'Cracks', 'Moves where it should not'], ['Indolore', 'Douleur osseuse', 'Douleur de l\'interligne', 'Chaleur', 'Épanchement', 'Craquements', 'Mobilité anormale']),

            $B('heading', $L('Movement', 'Mobilité')),
            $one($L('Moves alone', 'Mobilité active'), ['Full', 'Limited', 'None'], ['Complète', 'Limitée', 'Nulle'], $h + ['sides' => true]),
            $one($L('Moved by the doctor', 'Mobilité passive'), ['Full', 'Limited', 'None'], ['Complète', 'Limitée', 'Nulle'], $h + ['sides' => true]),
            $B('text', $L('Angles (bending, stretching)', 'Angles (flexion, extension)'), $h + ['sides' => true]),
            $one($L('Joint', 'Articulation'), ['Stable', 'Loose', 'Dislocated', 'Blocked'], ['Stable', 'Laxe', 'Luxée', 'Bloquée'], $h + ['sides' => true]),
            $many($L('Walking', 'Marche'), ['Normal', 'Limps', 'With a stick or crutches', 'Cannot put weight', 'Cannot walk'], ['Normale', 'Boiterie', 'Avec canne ou béquilles', 'Appui impossible', 'Impossible'], $h),
            $B('number', $L('Difference of leg length', 'Inégalité des membres inférieurs'), $h + ['unit' => 'cm']),

            $B('heading', $L('Beyond the injury: blood and nerves', 'En aval de la lésion : vaisseaux et nerfs')),
            $one($L('Pulse', 'Pouls'), ['Felt', 'Weak', 'Not felt'], ['Perçu', 'Faible', 'Absent'], $t + ['sides' => true]),
            $one($L('Feeling', 'Sensibilité'), ['Normal', 'Less', 'None'], ['Normale', 'Diminuée', 'Abolie'], $t + ['sides' => true]),
            $one($L('Strength', 'Force'), ['5: normal', '4: less', '3: against gravity only', '2: without gravity', '1: a flicker', '0: none'], ['5 : normale', '4 : diminuée', '3 : contre la pesanteur seule', '2 : sans pesanteur', '1 : contraction visible', '0 : aucune'], $t + ['sides' => true]),
            $many($L('Too much pressure in the limb (compartment): signs', 'Syndrome des loges : signes'), ['None', 'Pain out of proportion', 'Pain when the fingers or toes are stretched', 'Hard, tight limb', 'Numb', 'Under a plaster or a tight bandage'],
                ['Aucun', 'Douleur disproportionnée', 'Douleur à l\'étirement des doigts ou orteils', 'Membre dur et tendu', 'Engourdi', 'Sous un plâtre ou un bandage serré']),

            $B('heading', $L('Back', 'Dos')),
            $one($L('Straight leg raise', 'Signe de Lasègue'), ['Not painful', 'Painful'], ['Négatif', 'Positif'], $h + ['sides' => true]),
            $many($L('Signs to send at once', 'Signes d\'urgence'), ['None', 'Cannot pass urine', 'Numb between the legs', 'Both legs weak', 'Fever', 'Losing weight', 'Hump on the spine'], ['Aucun', 'Rétention d\'urine', 'Anesthésie en selle', 'Faiblesse des deux jambes', 'Fièvre', 'Amaigrissement', 'Gibbosité'], $h),

            $B('heading', $L('X-ray and treatment', 'Radiographie et traitement')),
            $many($L('X-ray', 'Radiographie'), ['Not done', 'Normal', 'Broken, in place', 'Broken, moved', 'In several pieces', 'Dislocated', 'Worn joint', 'Infected bone', 'Not joining'], ['Non faite', 'Normale', 'Fracture non déplacée', 'Fracture déplacée', 'Fracture comminutive', 'Luxation', 'Arthrose', 'Ostéite', 'Pseudarthrose'], $h),
            $one($L('Open fracture (Gustilo)', 'Fracture ouverte (Gustilo)'), ['Not open', 'I', 'II', 'III A', 'III B', 'III C'], ['Fermée', 'I', 'II', 'III A', 'III B', 'III C'], $h),
            $many($L('Done today', 'Fait ce jour'), ['Reduced (put back in place)', 'Splint', 'Plaster', 'Traction', 'Sling', 'Joint emptied', 'Injection in the joint', 'Dressing', 'To theatre', 'Physiotherapy asked'], ['Réduction', 'Attelle', 'Plâtre', 'Traction', 'Écharpe', 'Ponction articulaire', 'Infiltration', 'Pansement', 'Bloc opératoire', 'Kinésithérapie demandée']),
            $B('notes', $L('Other findings: bones and joints', 'Autres constatations : os et articulations')),
        ]];
    }

    private static function urology($L, $B, $img): array
    {
        $many = fn ($w, $en, $fr, $x = []) => $B('multi', $w, $x + ['options' => $L($en, $fr)]);
        $one = fn ($w, $en, $fr, $x = []) => $B('choice', $w, $x + ['options' => $L($en, $fr)]);
        $h = ['width' => 'half'];
        $t = ['width' => 'third'];

        return ['name' => $L('Urology examination', 'Examen urologique'), 'specialties' => ['Urology', 'Urologie', 'Urologist', 'Urologue'], 'blocks' => [
            $B('heading', $L('Passing urine', 'Miction')),
            $many($L('Difficulties', 'Troubles'), ['None', 'Waits before it comes', 'Weak stream', 'Stops and starts', 'Not empty after', 'Dribbles after', 'Urgent need', 'Leaks', 'Burns', 'Cannot pass urine'],
                ['Aucun', 'Attente avant la miction', 'Jet faible', 'Jet interrompu', 'Vidange incomplète', 'Gouttes retardataires', 'Urgence', 'Fuites', 'Brûlures', 'Rétention']),
            $B('number', $L('Times by day', 'Nombre le jour'), $t),
            $B('number', $L('Times by night', 'Nombre la nuit'), $t),
            $one($L('Blood in the urine', 'Sang dans les urines'), ['None', 'At the start', 'At the end', 'All along'], ['Aucun', 'Initiale', 'Terminale', 'Totale'], $t),
            $B('number', $L('Prostate score (IPSS, 0 to 35)', 'Score de la prostate (IPSS, 0 à 35)'), $h),
            $one($L('What the score means', 'Ce que veut dire le score'), ['0 to 7: mild', '8 to 19: moderate', '20 to 35: severe'], ['0 à 7 : léger', '8 à 19 : modéré', '20 à 35 : sévère'], $h),
            $many($L('Pain', 'Douleur'), ['None', 'In the side', 'Goes down to the groin', 'Above the pubis', 'In the testicles', 'In the penis'], ['Aucune', 'Lombaire', 'Irradie vers l\'aine', 'Sus-pubienne', 'Testiculaire', 'Pénienne'], $h),
            $many($L('Past history', 'Antécédents'), ['None', 'Stones', 'Catheter', 'Urology operation', 'Infection passed by sex', 'Narrow urethra', 'Bilharzia', 'Prostate cancer in the family'], ['Aucun', 'Calculs', 'Sonde', 'Opération urologique', 'Infection sexuellement transmise', 'Rétrécissement de l\'urètre', 'Bilharziose', 'Cancer de la prostate dans la famille'], $h),
            $many($L('Sexual life and children', 'Vie sexuelle et fertilité'), ['No complaint', 'Weak erection', 'Early ejaculation', 'Less desire', 'No child after one year', 'Not asked'], ['Aucune plainte', 'Trouble de l\'érection', 'Éjaculation précoce', 'Baisse du désir', 'Pas d\'enfant après un an', 'Non demandé']),

            $B('heading', $L('Kidneys and bladder', 'Reins et vessie')),
            $B('drawing', $L('Mark the place', 'Marquer l\'endroit'), $t + ['image' => $img('urinary.svg')]),
            $many($L('Kidney', 'Rein'), ['Not painful', 'Painful when tapped', 'Large kidney felt', 'Scar'], ['Indolore', 'Douleur à l\'ébranlement', 'Gros rein palpé', 'Cicatrice'], $h + ['sides' => true]),
            $one($L('Bladder', 'Vessie'), ['Not felt', 'Full', 'Full and painful', 'Full, not painful'], ['Non palpée', 'Globe', 'Globe douloureux', 'Globe indolore'], $h),
            $one($L('Hernia', 'Hernie'), ['None', 'Reducible', 'Irreducible', 'Operated'], ['Aucune', 'Réductible', 'Irréductible', 'Opérée'], $h + ['sides' => true]),

            $B('heading', $L('Genitals', 'Organes génitaux')),
            $many($L('Penis', 'Verge'), ['Normal', 'Phimosis (tight foreskin)', 'Paraphimosis (foreskin stuck behind)', 'Hypospadias', 'Discharge', 'Ulcer', 'Hard plaque', 'Not looked at'], ['Normale', 'Phimosis', 'Paraphimosis', 'Hypospadias', 'Écoulement', 'Ulcération', 'Plaque indurée', 'Non examinée']),
            $many($L('Testicle', 'Testicule'), ['Normal', 'Painful', 'Hard lump', 'Large', 'Small', 'Not in the scrotum', 'High (torsion?)'], ['Normal', 'Douloureux', 'Nodule dur', 'Gros', 'Petit', 'Absent de la bourse', 'Ascensionné (torsion)'], ['sides' => true]),
            $many($L('Around the testicle', 'Autour du testicule'), ['Normal', 'Hydrocele (light goes through)', 'Varicocele', 'Epididymis painful', 'Cyst'], ['Normal', 'Hydrocèle (transillumination +)', 'Varicocèle', 'Épididyme douloureux', 'Kyste'], ['sides' => true]),

            $B('heading', $L('Prostate (by the finger)', 'Prostate (toucher rectal)')),
            $one($L('Done', 'Fait'), ['Yes', 'Patient refused', 'Not needed'], ['Oui', 'Refusé par le patient', 'Non nécessaire'], $h),
            $B('number', $L('Size', 'Volume'), $h + ['unit' => 'g']),
            $many($L('How it feels', 'Consistance'), ['Smooth, elastic', 'Large, smooth', 'Hard', 'Lump', 'Middle groove gone', 'Painful', 'Fixed'], ['Lisse, élastique', 'Augmentée, lisse', 'Dure', 'Nodule', 'Sillon médian effacé', 'Douloureuse', 'Fixée']),

            $B('heading', $L('Tests', 'Examens')),
            $B('number', $L('PSA', 'PSA'), $t + ['unit' => 'ng/mL']),
            $B('number', $L('Urine left after passing', 'Résidu après miction'), $t + ['unit' => 'mL']),
            $B('number', $L('Prostate by ultrasound', 'Prostate à l\'échographie'), $t + ['unit' => 'mL']),
            $many($L('Urine strip', 'Bandelette urinaire'), ['Not done', 'Normal', 'White cells', 'Nitrites', 'Blood', 'Protein', 'Sugar'], ['Non faite', 'Normale', 'Leucocytes', 'Nitrites', 'Sang', 'Protéines', 'Glucose'], $h),
            $many($L('Ultrasound', 'Échographie'), ['Not done', 'Normal', 'Stone', 'Swollen kidney', 'Cyst', 'Mass', 'Thick bladder wall'], ['Non faite', 'Normale', 'Calcul', 'Dilatation du rein', 'Kyste', 'Masse', 'Paroi vésicale épaissie'], $h),
            $many($L('Catheter', 'Sonde'), ['None', 'Put today', 'Changed today', 'Removed today', 'Through the skin (cystostomy)', 'Could not be put'], ['Aucune', 'Posée ce jour', 'Changée ce jour', 'Retirée ce jour', 'Sus-pubienne (cystostomie)', 'Pose impossible']),
            $B('notes', $L('Other urology findings', 'Autres constatations urologiques')),
        ]];
    }
}
