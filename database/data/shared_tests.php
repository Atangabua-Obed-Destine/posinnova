<?php

/*
 * PosInnova: the shared list of laboratory tests and imaging exams, the same for every hospital
 * (App\Utils\SharedTests). Each hospital ticks what it does and sets its own price; a doctor can still ask for
 * any of the others (done in another facility, or "we do it, not set up yet").
 *
 * Normal ranges are usual adult references, given in the units of Cameroon's laboratories (g/L, mg/L) with
 * SI units in brackets where it helps. They depend on the machine and reagents: each hospital can change them,
 * and a laboratory person should read them over before relying on them.
 *
 * Codes never change once published (hospitals are linked to them). Add new entries at the end of a group.
 *
 * lab:     [code, name_en, name_fr, category, unit, normal_range, result_options, indicator tags, search words]
 *          category: haematology, parasitology, serology, biochemistry, hormones, urine, bacteriology
 *          tags: the health-statistics tags (malaria, malaria_test, malaria_rdt, malaria_microscopy, hiv, hb, fbc)
 * imaging: [code, name_en, name_fr, modality, search words]
 *          modality: xray, ultrasound, ct, mri, cardio, mammography, fluoroscopy
 */

return [
    'lab' => [
        // ---- haematology
        ['FBC', 'Full blood count (FBC)', 'Numération formule sanguine (NFS)', 'haematology', '', '', '', 'fbc', 'cbc hemogram hémogramme blood count numeration'],
        ['HB', 'Haemoglobin (Hb)', 'Hémoglobine (Hb)', 'haematology', 'g/dL', 'M 13 – 17, F 12 – 15', '', 'hb', 'hgb hemoglobin taux'],
        ['HCT', 'Haematocrit', 'Hématocrite', 'haematology', '%', 'M 40 – 54, F 36 – 46', '', '', 'hct pcv packed cell'],
        ['WBC', 'White blood cell count', 'Numération des globules blancs', 'haematology', '×10³/µL', '4.0 – 10.0', '', '', 'wbc leucocytes leukocytes gb'],
        ['DIFF', 'White cell differential', 'Formule leucocytaire', 'haematology', '', '', '', '', 'differential diff formula'],
        ['PLT', 'Platelet count', 'Numération des plaquettes', 'haematology', '×10³/µL', '150 – 400', '', '', 'platelets plaquettes plt'],
        ['RETIC', 'Reticulocyte count', 'Taux de réticulocytes', 'haematology', '%', '0.5 – 2.5', '', '', 'reticulocytes'],
        ['ESR', 'Erythrocyte sedimentation rate (ESR)', 'Vitesse de sédimentation (VS)', 'haematology', 'mm/1st h', 'M < 15, F < 20', '', '', 'esr vs sedimentation'],
        ['BGRP', 'Blood group and Rhesus', 'Groupe sanguin et rhésus', 'haematology', '', '', 'A+, A-, B+, B-, AB+, AB-, O+, O-', '', 'blood group abo rh groupage'],
        ['XMATCH', 'Cross-match', 'Épreuve de compatibilité', 'haematology', '', '', 'Compatible, Incompatible', '', 'crossmatch compatibilité transfusion'],
        ['DCT', 'Direct Coombs test', 'Test de Coombs direct', 'haematology', '', '', 'Negative, Positive', '', 'coombs dat'],
        ['ICT', 'Indirect Coombs test', 'Test de Coombs indirect (RAI)', 'haematology', '', '', 'Negative, Positive', '', 'coombs rai agglutinines irrégulières'],
        ['SICK', 'Sickling test', 'Test d\'Emmel (falciformation)', 'haematology', '', '', 'Negative, Positive', '', 'sickle emmel drépanocytose falciformation'],
        ['HBELEC', 'Haemoglobin electrophoresis', 'Électrophorèse de l\'hémoglobine', 'haematology', '', '', 'AA, AS, SS, SC, AC, Other', '', 'electrophoresis sickle drépanocytose genotype'],
        ['FILM', 'Peripheral blood film', 'Frottis sanguin', 'haematology', '', '', '', '', 'blood smear film frottis'],
        ['PT', 'Prothrombin time (PT / INR)', 'Taux de prothrombine (TP / INR)', 'haematology', '', 'TP 70 – 100 %, INR 0.8 – 1.2', '', '', 'pt inr tp prothrombin coagulation'],
        ['APTT', 'Activated partial thromboplastin time (aPTT)', 'Temps de céphaline activée (TCA)', 'haematology', 's', '25 – 35 (ratio < 1.2)', '', '', 'aptt tca ptt coagulation'],
        ['BT', 'Bleeding time', 'Temps de saignement', 'haematology', 'min', '2 – 7', '', '', 'bleeding ts'],
        ['CT', 'Clotting time', 'Temps de coagulation', 'haematology', 'min', '5 – 10', '', '', 'clotting tc'],
        ['FIB', 'Fibrinogen', 'Fibrinogène', 'haematology', 'g/L', '2 – 4', '', '', 'fibrinogen'],
        ['DDIM', 'D-dimer', 'D-dimères', 'haematology', 'µg/mL FEU', '< 0.5', '', '', 'ddimer d-dimer dimeres'],
        ['G6PD', 'G6PD screening', 'Dépistage du déficit en G6PD', 'haematology', '', '', 'Normal, Deficient', '', 'g6pd'],

        // ---- parasitology
        ['MAL-RDT', 'Malaria rapid test (RDT)', 'Test de diagnostic rapide du paludisme (TDR)', 'parasitology', '', '', 'Negative, Positive', 'malaria,malaria_test,malaria_rdt', 'malaria rdt tdr palu paludisme rapid plasmodium'],
        ['MAL-TF', 'Malaria thick and thin film', 'Goutte épaisse et frottis (paludisme)', 'parasitology', '', '', 'Negative, Positive', 'malaria,malaria_test,malaria_microscopy', 'malaria thick film smear ge goutte épaisse palu plasmodium microscopy'],
        ['MFIL', 'Microfilaria search', 'Recherche de microfilaires', 'parasitology', '', '', 'Negative, Positive', '', 'microfilaria filariasis loa filariose'],
        ['STOOL', 'Stool examination (ova and parasites)', 'Examen parasitologique des selles (KOP)', 'parasitology', '', '', '', '', 'stool selles kop ova parasites coprology'],
        ['FOB', 'Faecal occult blood', 'Recherche de sang occulte dans les selles', 'parasitology', '', '', 'Negative, Positive', '', 'occult blood fob sang selles'],
        ['SCHU', 'Urine schistosoma search', 'Recherche de schistosomes dans les urines', 'parasitology', '', '', 'Negative, Positive', '', 'schistosoma bilharzia bilharziose urine'],
        ['SNIP', 'Skin snip (onchocerciasis)', 'Biopsie cutanée exsangue (onchocercose)', 'parasitology', '', '', 'Negative, Positive', '', 'skin snip onchocerciasis onchocercose'],
        ['TRYP', 'Trypanosome search', 'Recherche de trypanosomes', 'parasitology', '', '', 'Negative, Positive', '', 'trypanosome sleeping sickness maladie du sommeil'],

        // ---- serology
        ['HIV', 'HIV test', 'Test VIH', 'serology', '', '', 'Negative, Positive, Indeterminate', 'hiv', 'hiv vih aids sida retroviral'],
        ['HIV-CONF', 'HIV confirmation test', 'Test de confirmation VIH', 'serology', '', '', 'Negative, Positive, Indeterminate', 'hiv', 'hiv vih confirmation'],
        ['HBSAG', 'Hepatitis B surface antigen (HBsAg)', 'Antigène HBs (hépatite B)', 'serology', '', '', 'Negative, Positive', '', 'hbsag hepatitis b hépatite ag hbs'],
        ['HBSAB', 'Hepatitis B antibodies (anti-HBs)', 'Anticorps anti-HBs', 'serology', 'mIU/mL', '> 10 = protected', '', '', 'anti-hbs hepatitis b vaccine immunity'],
        ['HBEAG', 'Hepatitis B e antigen (HBeAg)', 'Antigène HBe', 'serology', '', '', 'Negative, Positive', '', 'hbeag hepatitis b'],
        ['HCV', 'Hepatitis C antibodies (anti-HCV)', 'Anticorps anti-VHC (hépatite C)', 'serology', '', '', 'Negative, Positive', '', 'hcv vhc hepatitis c hépatite'],
        ['SYPH-RDT', 'Syphilis rapid test', 'Test rapide de la syphilis', 'serology', '', '', 'Negative, Positive', '', 'syphilis rdt tdr'],
        ['TPHA', 'TPHA (syphilis)', 'TPHA (syphilis)', 'serology', '', '', 'Negative, Positive', '', 'tpha syphilis'],
        ['VDRL', 'VDRL / RPR (syphilis)', 'VDRL / RPR (syphilis)', 'serology', '', '', 'Negative, Positive', '', 'vdrl rpr syphilis'],
        ['WIDAL', 'Widal test', 'Sérodiagnostic de Widal et Félix', 'serology', '', 'Titre < 1/160', '', '', 'widal typhoid typhoïde salmonella'],
        ['HPYL', 'Helicobacter pylori test', 'Test Helicobacter pylori', 'serology', '', '', 'Negative, Positive', '', 'h pylori helicobacter ulcer'],
        ['TOXO', 'Toxoplasmosis serology (IgG / IgM)', 'Sérologie de la toxoplasmose (IgG / IgM)', 'serology', '', '', '', '', 'toxoplasma toxoplasmose'],
        ['RUB', 'Rubella serology (IgG / IgM)', 'Sérologie de la rubéole (IgG / IgM)', 'serology', '', '', '', '', 'rubella rubéole'],
        ['CHLAM', 'Chlamydia serology', 'Sérologie à Chlamydia', 'serology', '', '', 'Negative, Positive', '', 'chlamydia'],
        ['ASLO', 'Antistreptolysin O (ASLO)', 'Antistreptolysines O (ASLO)', 'serology', 'IU/mL', '< 200', '', '', 'aslo asot streptococcus'],
        ['RF', 'Rheumatoid factor', 'Facteur rhumatoïde', 'serology', 'IU/mL', '< 20', '', '', 'rheumatoid factor latex waaler rose'],
        ['UPT', 'Urine pregnancy test', 'Test de grossesse urinaire', 'serology', '', '', 'Negative, Positive', '', 'pregnancy grossesse hcg upt'],
        ['COVID-AG', 'COVID-19 antigen test', 'Test antigénique COVID-19', 'serology', '', '', 'Negative, Positive', '', 'covid sars coronavirus antigen'],
        ['DENGUE', 'Dengue test (NS1 / IgM)', 'Test de la dengue (NS1 / IgM)', 'serology', '', '', 'Negative, Positive', '', 'dengue ns1'],
        ['HAV', 'Hepatitis A IgM', 'IgM hépatite A', 'serology', '', '', 'Negative, Positive', '', 'hepatitis a hav hépatite'],

        // ---- biochemistry
        ['GLU-F', 'Fasting blood glucose', 'Glycémie à jeun', 'biochemistry', 'g/L', '0.70 – 1.10 (3.9 – 6.1 mmol/L)', '', '', 'glucose sugar glycemia glycémie fbs fasting'],
        ['GLU-R', 'Random blood glucose', 'Glycémie aléatoire', 'biochemistry', 'g/L', '< 1.40 (< 7.8 mmol/L)', '', '', 'glucose sugar glycemia glycémie rbs random capillary'],
        ['GLU-PP', 'Blood glucose 2 h after a meal', 'Glycémie postprandiale (2 h)', 'biochemistry', 'g/L', '< 1.40 (< 7.8 mmol/L)', '', '', 'glucose postprandial ppbs'],
        ['OGTT', 'Oral glucose tolerance test', 'Hyperglycémie provoquée par voie orale (HGPO)', 'biochemistry', 'g/L', '2 h < 1.40 (< 7.8 mmol/L)', '', '', 'ogtt hgpo glucose tolerance'],
        ['HBA1C', 'HbA1c (glycated haemoglobin)', 'HbA1c (hémoglobine glyquée)', 'biochemistry', '%', '< 5.7 (diabetes ≥ 6.5)', '', '', 'hba1c glycated glyquée diabetes'],
        ['UREA', 'Urea', 'Urée', 'biochemistry', 'g/L', '0.15 – 0.45 (2.5 – 7.5 mmol/L)', '', '', 'urea urée bun azotémie'],
        ['CREAT', 'Creatinine', 'Créatinine', 'biochemistry', 'mg/L', 'M 7 – 13, F 5 – 11 (M 62 – 115, F 44 – 97 µmol/L)', '', '', 'creatinine créatininémie kidney renal'],
        ['URIC', 'Uric acid', 'Acide urique', 'biochemistry', 'mg/L', 'M 35 – 70, F 25 – 60', '', '', 'uric acid uricémie gout goutte'],
        ['RENAL', 'Kidney function (urea, creatinine, electrolytes)', 'Bilan rénal (urée, créatinine, ionogramme)', 'biochemistry', '', '', '', '', 'renal kidney function bilan rénal u&e'],
        ['ELEC', 'Electrolytes (Na, K, Cl)', 'Ionogramme sanguin (Na, K, Cl)', 'biochemistry', 'mmol/L', 'Na 135 – 145, K 3.5 – 5.0, Cl 98 – 107', '', '', 'electrolytes ionogramme sodium potassium chloride'],
        ['NA', 'Sodium', 'Sodium (natrémie)', 'biochemistry', 'mmol/L', '135 – 145', '', '', 'sodium natrémie na'],
        ['K', 'Potassium', 'Potassium (kaliémie)', 'biochemistry', 'mmol/L', '3.5 – 5.0', '', '', 'potassium kaliémie'],
        ['CA', 'Calcium', 'Calcium (calcémie)', 'biochemistry', 'mmol/L', '2.15 – 2.55 (86 – 102 mg/L)', '', '', 'calcium calcémie'],
        ['MG', 'Magnesium', 'Magnésium (magnésémie)', 'biochemistry', 'mmol/L', '0.70 – 1.00', '', '', 'magnesium magnésémie'],
        ['PHOS', 'Phosphorus', 'Phosphore (phosphorémie)', 'biochemistry', 'mmol/L', '0.80 – 1.45', '', '', 'phosphorus phosphate phosphorémie'],
        ['BICARB', 'Bicarbonate', 'Bicarbonates (réserve alcaline)', 'biochemistry', 'mmol/L', '22 – 29', '', '', 'bicarbonate co2 réserve alcaline'],
        ['LFT', 'Liver function tests', 'Bilan hépatique', 'biochemistry', '', '', '', '', 'lft liver function bilan hépatique'],
        ['ALT', 'ALT (SGPT)', 'ALAT (SGPT)', 'biochemistry', 'U/L', '< 40', '', '', 'alt alat sgpt transaminases'],
        ['AST', 'AST (SGOT)', 'ASAT (SGOT)', 'biochemistry', 'U/L', '< 40', '', '', 'ast asat sgot transaminases'],
        ['ALP', 'Alkaline phosphatase', 'Phosphatases alcalines (PAL)', 'biochemistry', 'U/L', '40 – 130', '', '', 'alp pal alkaline phosphatase'],
        ['GGT', 'Gamma GT', 'Gamma GT', 'biochemistry', 'U/L', 'M < 60, F < 40', '', '', 'ggt gamma'],
        ['BILT', 'Total bilirubin', 'Bilirubine totale', 'biochemistry', 'mg/L', '< 12 (< 21 µmol/L)', '', '', 'bilirubin bilirubine jaundice ictère'],
        ['BILD', 'Direct bilirubin', 'Bilirubine directe (conjuguée)', 'biochemistry', 'mg/L', '< 3 (< 5 µmol/L)', '', '', 'bilirubin direct conjugated'],
        ['PROT', 'Total protein', 'Protéines totales (protidémie)', 'biochemistry', 'g/L', '60 – 80', '', '', 'protein protidémie'],
        ['ALB', 'Albumin', 'Albumine', 'biochemistry', 'g/L', '35 – 50', '', '', 'albumin albuminémie'],
        ['LIPID', 'Lipid profile', 'Bilan lipidique', 'biochemistry', '', '', '', '', 'lipid profile cholesterol bilan lipidique'],
        ['CHOL', 'Total cholesterol', 'Cholestérol total', 'biochemistry', 'g/L', '< 2.00 (< 5.2 mmol/L)', '', '', 'cholesterol cholestérol'],
        ['HDL', 'HDL cholesterol', 'Cholestérol HDL', 'biochemistry', 'g/L', '> 0.40 (> 1.0 mmol/L)', '', '', 'hdl'],
        ['LDL', 'LDL cholesterol', 'Cholestérol LDL', 'biochemistry', 'g/L', '< 1.30 (< 3.4 mmol/L)', '', '', 'ldl'],
        ['TG', 'Triglycerides', 'Triglycérides', 'biochemistry', 'g/L', '< 1.50 (< 1.7 mmol/L)', '', '', 'triglycerides triglycérides'],
        ['AMY', 'Amylase', 'Amylase', 'biochemistry', 'U/L', '28 – 100', '', '', 'amylase pancreas'],
        ['LIP', 'Lipase', 'Lipase', 'biochemistry', 'U/L', '< 60', '', '', 'lipase pancreas'],
        ['CK', 'Creatine kinase (CK)', 'Créatine kinase (CPK)', 'biochemistry', 'U/L', '24 – 195', '', '', 'ck cpk'],
        ['LDH', 'LDH', 'LDH', 'biochemistry', 'U/L', '140 – 280', '', '', 'ldh lactate dehydrogenase'],
        ['TROP', 'Troponin', 'Troponine', 'biochemistry', 'ng/mL', 'Below the kit\'s cut-off', 'Negative, Positive', '', 'troponin troponine heart attack infarctus'],
        ['CRP', 'C-reactive protein (CRP)', 'Protéine C réactive (CRP)', 'biochemistry', 'mg/L', '< 6', '', '', 'crp inflammation'],
        ['IRON', 'Serum iron', 'Fer sérique', 'biochemistry', 'mg/L', 'M 0.65 – 1.75, F 0.50 – 1.70', '', '', 'iron fer sideremia'],
        ['FERR', 'Ferritin', 'Ferritine', 'biochemistry', 'ng/mL', 'M 30 – 400, F 15 – 150', '', '', 'ferritin ferritine'],
        ['MALB', 'Microalbuminuria', 'Microalbuminurie', 'biochemistry', 'mg/g creatinine', '< 30', '', '', 'microalbumin albuminuria'],
        ['PROT24', '24-hour urine protein', 'Protéinurie des 24 heures', 'biochemistry', 'mg/24 h', '< 150', '', '', 'proteinuria protéinurie 24h'],
        ['ABG', 'Blood gases', 'Gaz du sang', 'biochemistry', '', 'pH 7.35 – 7.45', '', '', 'blood gas abg gazométrie'],
        ['LACT', 'Lactate', 'Lactates', 'biochemistry', 'mmol/L', '0.5 – 2.2', '', '', 'lactate lactates'],

        // ---- hormones and markers
        ['TSH', 'TSH', 'TSH', 'hormones', 'mIU/L', '0.4 – 4.0', '', '', 'tsh thyroid thyroïde'],
        ['FT4', 'Free T4', 'T4 libre (FT4)', 'hormones', 'pmol/L', '10 – 22', '', '', 'ft4 t4 thyroid thyroxine'],
        ['FT3', 'Free T3', 'T3 libre (FT3)', 'hormones', 'pmol/L', '3.1 – 6.8', '', '', 'ft3 t3 thyroid'],
        ['BHCG', 'Beta-hCG (blood, quantitative)', 'Bêta-hCG plasmatique (quantitative)', 'hormones', 'mIU/mL', 'Not pregnant < 5', '', '', 'bhcg beta hcg pregnancy grossesse'],
        ['PRL', 'Prolactin', 'Prolactine', 'hormones', 'ng/mL', '', '', '', 'prolactin prolactine'],
        ['FSH', 'FSH', 'FSH', 'hormones', 'mIU/mL', '', '', '', 'fsh fertility'],
        ['LH', 'LH', 'LH', 'hormones', 'mIU/mL', '', '', '', 'lh fertility'],
        ['E2', 'Oestradiol', 'Œstradiol', 'hormones', 'pg/mL', '', '', '', 'estradiol oestradiol e2'],
        ['PROG', 'Progesterone', 'Progestérone', 'hormones', 'ng/mL', '', '', '', 'progesterone'],
        ['TESTO', 'Testosterone', 'Testostérone', 'hormones', 'ng/mL', '', '', '', 'testosterone'],
        ['CORT', 'Cortisol', 'Cortisol', 'hormones', 'nmol/L', '8 a.m.: 140 – 690', '', '', 'cortisol'],
        ['PSA', 'PSA (prostate-specific antigen)', 'PSA (antigène prostatique spécifique)', 'hormones', 'ng/mL', '< 4', '', '', 'psa prostate'],
        ['AFP', 'Alpha-fetoprotein (AFP)', 'Alpha-fœtoprotéine (AFP)', 'hormones', 'ng/mL', '< 10', '', '', 'afp liver cancer'],
        ['CEA', 'CEA', 'ACE (antigène carcino-embryonnaire)', 'hormones', 'ng/mL', '< 5', '', '', 'cea ace marker'],
        ['CA125', 'CA 125', 'CA 125', 'hormones', 'U/mL', '< 35', '', '', 'ca125 ovary ovaire marker'],

        // ---- urine
        ['UDIP', 'Urinalysis (dipstick)', 'Bandelette urinaire', 'urine', '', '', '', '', 'urinalysis urine dipstick bandelette albumin sugar'],
        ['UMIC', 'Urine microscopy (cytology)', 'Cytologie urinaire', 'urine', '', '', '', '', 'urine microscopy cytology sediment culot'],
        ['UKET', 'Urine ketones', 'Cétonurie', 'urine', '', '', 'Negative, Positive', '', 'ketones acetone cétones'],

        // ---- bacteriology
        ['ECBU', 'Urine culture and sensitivity', 'Examen cytobactériologique des urines (ECBU)', 'bacteriology', '', '', '', '', 'urine culture ecbu uti infection urinaire antibiogram'],
        ['COPRO', 'Stool culture', 'Coproculture', 'bacteriology', '', '', '', '', 'stool culture coproculture diarrhoea'],
        ['HEMOC', 'Blood culture', 'Hémoculture', 'bacteriology', '', '', '', '', 'blood culture hémoculture sepsis'],
        ['HVS', 'High vaginal swab', 'Prélèvement vaginal (PV)', 'bacteriology', '', '', '', '', 'vaginal swab hvs pv discharge pertes'],
        ['URETH', 'Urethral swab', 'Prélèvement urétral', 'bacteriology', '', '', '', '', 'urethral swab gonorrhoea gonococcus'],
        ['AFB', 'Sputum AFB (Ziehl-Neelsen)', 'Recherche de BK dans les crachats (Ziehl)', 'bacteriology', '', '', 'Negative, Scanty, 1+, 2+, 3+', '', 'afb bk tuberculosis tuberculose sputum crachats zn ziehl'],
        ['XPERT', 'GeneXpert MTB/RIF', 'GeneXpert MTB/RIF', 'bacteriology', '', '', 'MTB not detected, MTB detected – RIF resistance not detected, MTB detected – RIF resistance detected, Invalid', '', 'genexpert xpert tuberculosis tuberculose tb'],
        ['CSF', 'Cerebrospinal fluid analysis', 'Analyse du liquide céphalo-rachidien (LCR)', 'bacteriology', '', '', '', '', 'csf lcr lumbar puncture ponction lombaire meningitis méningite'],
        ['PUS', 'Pus culture and sensitivity', 'Pus : culture et antibiogramme', 'bacteriology', '', '', '', '', 'pus wound swab culture antibiogram'],
        ['THROAT', 'Throat swab', 'Prélèvement de gorge', 'bacteriology', '', '', '', '', 'throat swab gorge pharyngite'],
        ['GRAM', 'Gram stain', 'Coloration de Gram', 'bacteriology', '', '', '', '', 'gram stain'],
        ['FLUID', 'Pleural / ascitic fluid analysis', 'Analyse de liquide de ponction (pleural, ascite)', 'bacteriology', '', '', '', '', 'pleural ascitic fluid ascite ponction'],
        ['MYCO', 'Fungal examination (skin, nail)', 'Prélèvement mycologique (peau, ongle)', 'bacteriology', '', '', '', '', 'fungal mycology mycose skin scraping'],
        ['SEMEN', 'Semen analysis', 'Spermogramme', 'bacteriology', '', '', '', '', 'semen sperm spermogramme fertility'],
    ],

    'imaging' => [
        // ---- X-ray
        ['XR-CHEST', 'Chest X-ray', 'Radiographie du thorax', 'xray', 'chest cxr thorax poumons lungs'],
        ['XR-ABD', 'Plain abdominal X-ray', 'Abdomen sans préparation (ASP)', 'xray', 'abdomen asp plain'],
        ['XR-PELV', 'Pelvis X-ray', 'Radiographie du bassin', 'xray', 'pelvis bassin hip'],
        ['XR-SKULL', 'Skull X-ray', 'Radiographie du crâne', 'xray', 'skull crâne head'],
        ['XR-SIN', 'Sinus X-ray', 'Radiographie des sinus (Blondeau)', 'xray', 'sinus blondeau'],
        ['XR-CSP', 'Cervical spine X-ray', 'Radiographie du rachis cervical', 'xray', 'cervical spine neck rachis'],
        ['XR-TSP', 'Thoracic spine X-ray', 'Radiographie du rachis dorsal', 'xray', 'thoracic dorsal spine rachis'],
        ['XR-LSP', 'Lumbar spine X-ray', 'Radiographie du rachis lombaire', 'xray', 'lumbar spine back rachis lombaire'],
        ['XR-SHLD', 'Shoulder X-ray', 'Radiographie de l\'épaule', 'xray', 'shoulder épaule'],
        ['XR-HUM', 'Humerus X-ray', 'Radiographie de l\'humérus', 'xray', 'humerus arm bras'],
        ['XR-ELB', 'Elbow X-ray', 'Radiographie du coude', 'xray', 'elbow coude'],
        ['XR-FARM', 'Forearm X-ray', 'Radiographie de l\'avant-bras', 'xray', 'forearm avant-bras radius ulna'],
        ['XR-WRIST', 'Wrist X-ray', 'Radiographie du poignet', 'xray', 'wrist poignet'],
        ['XR-HAND', 'Hand X-ray', 'Radiographie de la main', 'xray', 'hand main fingers doigts'],
        ['XR-HIP', 'Hip X-ray', 'Radiographie de la hanche', 'xray', 'hip hanche'],
        ['XR-FEMUR', 'Femur X-ray', 'Radiographie du fémur', 'xray', 'femur thigh cuisse'],
        ['XR-KNEE', 'Knee X-ray', 'Radiographie du genou', 'xray', 'knee genou'],
        ['XR-LEG', 'Leg X-ray (tibia and fibula)', 'Radiographie de la jambe (tibia, péroné)', 'xray', 'leg tibia fibula jambe'],
        ['XR-ANKLE', 'Ankle X-ray', 'Radiographie de la cheville', 'xray', 'ankle cheville'],
        ['XR-FOOT', 'Foot X-ray', 'Radiographie du pied', 'xray', 'foot pied'],
        ['XR-CLAV', 'Clavicle X-ray', 'Radiographie de la clavicule', 'xray', 'clavicle clavicule'],
        ['XR-RIBS', 'Ribs X-ray', 'Radiographie du gril costal', 'xray', 'ribs côtes gril costal'],
        ['XR-OPG', 'Dental panoramic X-ray', 'Panoramique dentaire', 'xray', 'dental panoramic opg teeth dents'],

        // ---- contrast studies
        ['FL-HSG', 'Hysterosalpingography (HSG)', 'Hystérosalpingographie (HSG)', 'fluoroscopy', 'hsg hysterosalpingography fertility trompes'],
        ['FL-IVU', 'Intravenous urography (IVU)', 'Urographie intraveineuse (UIV)', 'fluoroscopy', 'ivu uiv urography'],
        ['FL-BSW', 'Barium swallow / meal', 'Transit œso-gastro-duodénal (TOGD)', 'fluoroscopy', 'barium swallow meal togd'],
        ['FL-BEN', 'Barium enema', 'Lavement baryté', 'fluoroscopy', 'barium enema lavement'],
        ['FL-UCG', 'Urethrocystography', 'Urétrocystographie (UCR)', 'fluoroscopy', 'urethrocystography ucr ucrm'],

        // ---- ultrasound
        ['US-ABD', 'Abdominal ultrasound', 'Échographie abdominale', 'ultrasound', 'abdominal ultrasound echo échographie liver foie'],
        ['US-ABDP', 'Abdominal and pelvic ultrasound', 'Échographie abdomino-pelvienne', 'ultrasound', 'abdominopelvic ultrasound echo'],
        ['US-PELV', 'Pelvic ultrasound', 'Échographie pelvienne', 'ultrasound', 'pelvic ultrasound uterus utérus ovaries'],
        ['US-TV', 'Transvaginal ultrasound', 'Échographie endovaginale', 'ultrasound', 'transvaginal endovaginale'],
        ['US-OB1', 'Obstetric ultrasound, first trimester', 'Échographie obstétricale du 1er trimestre', 'ultrasound', 'obstetric pregnancy grossesse dating datation'],
        ['US-OB2', 'Obstetric ultrasound, morphology (2nd trimester)', 'Échographie obstétricale morphologique (2e trimestre)', 'ultrasound', 'obstetric morphology morphologique anomaly'],
        ['US-OB3', 'Obstetric ultrasound, growth (3rd trimester)', 'Échographie obstétricale de croissance (3e trimestre)', 'ultrasound', 'obstetric growth croissance biometry'],
        ['US-OBDOP', 'Obstetric Doppler', 'Doppler obstétrical', 'ultrasound', 'doppler obstetric umbilical'],
        ['US-FOLL', 'Follicle monitoring', 'Monitorage de l\'ovulation', 'ultrasound', 'follicle ovulation fertility'],
        ['US-RENAL', 'Kidney and urinary tract ultrasound', 'Échographie rénale et de l\'arbre urinaire', 'ultrasound', 'renal kidney urinary tract arbre urinaire reins'],
        ['US-PROST', 'Prostate ultrasound', 'Échographie prostatique', 'ultrasound', 'prostate'],
        ['US-SCROT', 'Scrotal ultrasound', 'Échographie scrotale (testiculaire)', 'ultrasound', 'scrotal testis testicule'],
        ['US-THYR', 'Thyroid and neck ultrasound', 'Échographie thyroïdienne et cervicale', 'ultrasound', 'thyroid thyroïde neck cou goitre'],
        ['US-BREAST', 'Breast ultrasound', 'Échographie mammaire', 'ultrasound', 'breast sein mammaire'],
        ['US-SOFT', 'Soft tissue ultrasound (lump)', 'Échographie des parties molles', 'ultrasound', 'soft tissue lump mass masse'],
        ['US-ETF', 'Transfontanellar ultrasound (infant)', 'Échographie transfontanellaire (ETF)', 'ultrasound', 'transfontanellar etf infant head nourrisson'],
        ['US-DVLL', 'Venous Doppler, lower limbs', 'Doppler veineux des membres inférieurs', 'ultrasound', 'doppler venous dvt thrombosis veineux'],
        ['US-DALL', 'Arterial Doppler, lower limbs', 'Doppler artériel des membres inférieurs', 'ultrasound', 'doppler arterial artériel'],
        ['US-CAROT', 'Carotid Doppler', 'Doppler des vaisseaux du cou', 'ultrasound', 'carotid doppler cou'],

        // ---- CT
        ['CT-HEAD', 'CT head', 'Scanner cérébral', 'ct', 'ct scan head brain cerveau tdm scanner crâne'],
        ['CT-HEADC', 'CT head with contrast', 'Scanner cérébral avec injection', 'ct', 'ct head contrast injection'],
        ['CT-SIN', 'CT sinuses', 'Scanner des sinus', 'ct', 'ct sinus'],
        ['CT-CHEST', 'CT chest', 'Scanner thoracique', 'ct', 'ct chest thorax'],
        ['CT-ABDP', 'CT abdomen and pelvis', 'Scanner abdomino-pelvien', 'ct', 'ct abdomen pelvis'],
        ['CT-TAP', 'CT chest, abdomen and pelvis', 'Scanner thoraco-abdomino-pelvien (TAP)', 'ct', 'ct tap staging'],
        ['CT-LSP', 'CT lumbar spine', 'Scanner du rachis lombaire', 'ct', 'ct lumbar spine rachis'],
        ['CT-ANGIO', 'CT pulmonary angiography', 'Angioscanner thoracique (embolie)', 'ct', 'ct angiography pulmonary embolism embolie'],
        ['CT-URO', 'CT urography', 'Uro-scanner', 'ct', 'ct urography uroscanner'],

        // ---- MRI
        ['MR-BRAIN', 'MRI brain', 'IRM cérébrale', 'mri', 'mri irm brain cerveau'],
        ['MR-CSP', 'MRI cervical spine', 'IRM du rachis cervical', 'mri', 'mri irm cervical spine'],
        ['MR-LSP', 'MRI lumbar spine', 'IRM du rachis lombaire', 'mri', 'mri irm lumbar spine'],
        ['MR-KNEE', 'MRI knee', 'IRM du genou', 'mri', 'mri irm knee genou'],
        ['MR-SHLD', 'MRI shoulder', 'IRM de l\'épaule', 'mri', 'mri irm shoulder épaule'],
        ['MR-PELV', 'MRI pelvis', 'IRM pelvienne', 'mri', 'mri irm pelvis'],

        // ---- heart
        ['ECG', 'ECG (12-lead)', 'Électrocardiogramme (ECG)', 'cardio', 'ecg ekg electrocardiogram'],
        ['ECHO', 'Echocardiography', 'Échocardiographie', 'cardio', 'echo echocardiography heart cœur'],
        ['HOLTER', 'Holter ECG (24 h)', 'Holter ECG (24 h)', 'cardio', 'holter ecg 24h'],
        ['ABPM', 'Ambulatory blood pressure (24 h)', 'Holter tensionnel (MAPA 24 h)', 'cardio', 'abpm mapa blood pressure tension'],

        // ---- breast
        ['MAMMO', 'Mammography', 'Mammographie', 'mammography', 'mammogram mammographie breast sein'],
    ],
];
