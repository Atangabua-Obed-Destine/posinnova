# Builds the RMA 2 (MINSANTE 2026, district hospitals / CMA) starter lists in the console's starter format,
# contract 1.7: three datasets (main, tracer medicines, money). Writes the JSON given as argv[1].
import json, re, sys, unicodedata

def R(kind, **p):
    return dict(rule_version=2, kind=kind, **p)

MANUAL = dict(rule_version=2, kind='none')

def y(n): return [n, 'y']
def m(n): return [n, 'm']

G_ACT = [dict(key='0_59m', **{'from': m(0), 'to': m(60)}), dict(key='5_14y', **{'from': y(5), 'to': y(15)}), dict(key='15yp', **{'from': y(15), 'to': None})]
G_DEATH = [dict(key='0_59m', **{'from': m(0), 'to': m(60)}), dict(key='5_14y', **{'from': y(5), 'to': y(15)}), dict(key='15_24y', **{'from': y(15), 'to': y(25)}),
           dict(key='25_49y', **{'from': y(25), 'to': y(50)}), dict(key='50yp', **{'from': y(50), 'to': None})]
G_MOTHER = [dict(key='lt15y', **{'from': y(0), 'to': y(15)}), dict(key='15_19y', **{'from': y(15), 'to': y(20)}), dict(key='20_24y', **{'from': y(20), 'to': y(25)}),
            dict(key='25yp', **{'from': y(25), 'to': None})]
G_MATDEATH = [dict(key='lt15y', **{'from': y(0), 'to': y(15)}), dict(key='15_19y', **{'from': y(15), 'to': y(20)}), dict(key='20_24y', **{'from': y(20), 'to': y(25)}),
              dict(key='25_44y', **{'from': y(25), 'to': y(45)}), dict(key='45yp', **{'from': y(45), 'to': None})]
G_MAL = [dict(key='0_4y', **{'from': y(0), 'to': y(5)}), dict(key='5yp', **{'from': y(5), 'to': None})]

def bd(sex=False, groups=None, preg=False):
    return dict(sex=sex, age_groups=groups or [], pregnancy=preg)

datasets = []

def ind(code, sec, name, rule=MANUAL, breakdown=None, vt='integer', scale=None, options=None, freq=None, dis=None):
    d = dict(code=code, section_en=sec[0], section_fr=sec[1], name_en=name[0], name_fr=name[1], value_type=vt,
             disaggregation=dis or ('custom' if breakdown else 'none'), rule=rule)
    if scale is not None: d['scale'] = scale
    if breakdown: d['breakdown'] = breakdown
    if options: d['options'] = options
    if freq: d['frequency'] = freq
    return d

# ---------------------------------------------------------------- main RMA 2
I = []
S = ('II.1 General activity', 'II.1 Activités générales')
SA = bd(True, G_ACT)
I += [
    ind('II.01', S, ('Total consultations', 'Nombre total de consultations'), R('consultations', case='all'), SA),
    ind('II.02', S, ('Total people admitted', 'Nombre total de personnes hospitalisées'), R('admissions'), SA),
    ind('II.03', S, ('Average length of stay (days)', "Nombre moyen de jours d'hospitalisation"), R('avg_stay'), vt='number', scale=1),
    ind('II.04', S, ('Patients referred to a higher level', "Nombre de patients référés à l'échelon supérieur"), R('referrals_out'), SA),
    ind('II.05', S, ('Total surgical operations', "Nombre total d'interventions chirurgicales"), R('surgeries', size='major'), SA),
    ind('II.06', S, ('Minor surgery (sutures, dressings, circumcision, abscess incision...)', 'Nombre total de petites chirurgies (suture, pansement, circoncision, incision d’abcès…)'), R('surgeries', size='minor'), SA),
    ind('II.07', S, ('Total deaths in the facility', 'Nombre total de décès survenus dans la FOSA'), R('deaths', group='all', place='in_facility'), SA),
]
S = ('II.2 Beds', 'II.2 Disponibilité des lits')
I += [ind('II.08', S, ('Total beds available', 'Nombre total de lits disponibles'), R('beds_available'))]
S = ('II.3 Services working this month', 'II.3 Fonctionnalité des services au cours du mois')
FUNC = [dict(code='functional', name_en='Functional', name_fr='Fonctionnel'), dict(code='not_functional', name_en='Not functional', name_fr='Non fonctionnel'),
        dict(code='not_applicable', name_en='Not applicable', name_fr='Non applicable')]
for n, (en, fr) in enumerate([('Antenatal care', 'Consultations pré-natales'), ('Delivery room', "Salle d'accouchement"), ('Postnatal care', 'Consultations post-natales'),
        ('Family planning', 'Planification familiale'), ('Vaccination', 'Vaccination'), ('Adolescent reproductive health unit', 'Unité de santé de reproduction des adolescents'),
        ('HIV care unit (UPEC)', 'UPEC VIH'), ('Hepatitis treatment centre (CTA)', 'CTA Hépatites'), ('TB diagnosis and treatment centre (CDT)', 'CDT Tuberculose'),
        ('Diabetes clinic (CDIC)', 'CDIC / Clinique diabète'), ('Inpatient therapeutic nutrition centre (CNTI)', 'Centre nutritionnel thérapeutique interne (CNTI)'),
        ('Oncology', 'Oncologie'), ('Civil registration office', "Centre d'état civil spécialisé / bureau d'état civil"), ('Blood bank', 'Banque de sang'),
        ('Laboratory', 'Laboratoire'), ('Pharmacy', 'Pharmacie')], start=9):
    I.append(ind('II.%02d' % n, S, (en, fr), MANUAL, vt='option', options=FUNC))

# III.1 Mother
S = ('III.1.1 Antenatal care', 'III.1.1 Consultations prénatales')
MB = bd(False, G_MOTHER)
I += [
    ind('III.01', S, ('Pregnant women seen in antenatal care (visits)', 'Nombre total de femmes enceintes reçues en CPN'), R('antenatal_visits', visit='all'), MB),
    ind('III.01.1', S, ('Antenatal 1st contact (ANC1)', 'Femmes enceintes enregistrées en CPN1 (1er contact)'), R('antenatal_visits', visit='1'), MB),
    ind('III.01.2', S, ('ANC2', 'Femmes enceintes enregistrées en CPN2'), R('antenatal_visits', visit='2'), MB),
    ind('III.01.3', S, ('ANC3', 'Femmes enceintes enregistrées en CPN3'), R('antenatal_visits', visit='3'), MB),
    ind('III.01.4', S, ('ANC4', 'Femmes enceintes reçues en CPN4'), R('antenatal_visits', visit='4'), MB),
    ind('III.01.5', S, ('ANC5 and over', 'Femmes enceintes reçues en CPN5 et +'), R('antenatal_visits', visit='5p'), MB),
    ind('III.02', S, ('ANC1 before 12 weeks', 'Femmes enceintes ayant leur CPN1 avant 12 semaines'), R('antenatal_visits', visit='1', before_weeks=12), MB),
    # contract 1.8: gestational weeks, blood pressure, tests and doses given to pregnant women
    ind('III.03', S, ('Third-trimester pregnant women (>28 weeks) seen', 'Femmes enceintes au 3e trimestre (>28 SA) reçues en CPN'), R('antenatal_visits', visit='all', from_weeks=28), MB),
    ind('III.04', S, ('Women seen in ANC with blood pressure above 140/90', 'Femmes reçues en CPN avec PA > 140/90 mmHg'), R('antenatal_visits', visit='all', bp_high=True), MB),
    ind('III.05', S, ('… and with positive proteinuria', '… et protéinurie positive'), MANUAL, MB),
    ind('III.06', S, ('Pregnant women whose haemoglobin was measured', "Femmes enceintes ayant fait le taux d'hémoglobine"), R('lab_tests', test_tag='hb', result='any', measure='patients', who=dict(pregnant=True)), MB),
]
for k in range(1, 5):
    lab = '%d' % k if k < 4 else '4+'
    I.append(ind('III.07.%d' % k, S, ('IPTp%s given in ANC' % lab, 'TPI%s reçu en CPN' % lab),
                 R('dispensing', product_tag='sp_iptp', measure='patients', dose=('%d' % k if k < 4 else '4p'), who=dict(pregnant=True)), MB))
I.append(ind('III.09', S, ('Long-lasting nets given to pregnant women (routine)', 'MILDA distribuées en routine aux femmes enceintes'),
             R('dispensing', product_tag='llin', measure='patients', who=dict(pregnant=True)), MB))

S = ('III.1.2 Deliveries and emergency obstetric care', 'III.1.2 Accouchements, soins obstétricaux d’urgence')
I += [
    ind('III.12', S, ('Deliveries in the facility', "Nombre total d'accouchements effectués dans la FOSA"), R('deliveries', type='all'), MB),
    ind('III.13', S, ('Community deliveries received in the facility', 'Accouchements enregistrés dans la communauté et reçus dans la FOSA'), MANUAL, MB),
    ind('III.14', S, ('Women given AMTSL', 'Femmes ayant bénéficié de la GATPA'), MANUAL, MB),
    ind('III.15', S, ('Women given AMTSL with heat-stable carbetocin', 'GATPA + carbétocine thermostable'), MANUAL, MB),
    ind('III.16', S, ('Caesarean sections', 'Nombre de césariennes réalisées'), R('deliveries', type='caesarean'), MB),
    ind('III.17', S, ('Women with at least one obstetric complication', 'Femmes ayant présenté au moins une complication obstétricale'), MANUAL, MB),
    ind('III.18', S, ('Women referred for a pregnancy complication', 'Femmes référées pour complication de grossesse'), MANUAL, MB),
    ind('III.19', S, ('Women referred for delivery', 'Femmes référées pour accouchement'), MANUAL, MB),
    ind('III.20', S, ('Women who stayed at least 48 h after delivery', 'Femmes ayant accouché et passé au moins 48 h dans la FOSA'), MANUAL, MB),
    ind('III.21', S, ('Breastfeeding started within 48 h', 'Allaitement initié dans les 48 heures'), MANUAL, MB),
    ind('III.22', S, ('Breastfeeding started within 30 minutes', 'Allaitement précoce (dans les 30 minutes)'), MANUAL, MB),
    ind('III.23', S, ('Mothers counselled on exclusive breastfeeding within 48 h', 'Counseling sur l’allaitement exclusif dans les 48 h'), MANUAL, MB),
    ind('III.24', S, ('Family planning started within 48 h of delivery', 'Méthode PF débutée en post-partum immédiat (48 h)'), MANUAL, MB),
]
S = ('III.1.2 Obstetric complications (ICD-11)', 'III.1.2 Complications obstétricales (CIM-11)')
COMP = [
    ('III.25.1', 'Abortion (JA00)', 'Avortement (JA00)', ['O03', 'O04', 'O05', 'O06', 'O07']),
    ('III.25.2', 'Ectopic pregnancy (JA01)', 'Grossesse extra-utérine (JA01)', ['O00']),
    ('III.25.3', 'Molar pregnancy (JA02)', 'Grossesse molaire (JA02)', ['O01']),
    ('III.26.1', 'Pre-existing hypertension (JA20)', 'Hypertension pré-existante (JA20)', ['O10']),
    ('III.26.2', 'Gestational hypertension (JA23)', 'Hypertension gestationnelle (JA23)', ['O13']),
    ('III.26.3', 'Pre-eclampsia (JA24)', 'Pré-éclampsie (JA24)', ['O11', 'O14']),
    ('III.26.4', 'Eclampsia (JA25)', 'Éclampsie (JA25)', ['O15']),
    ('III.27.1', 'Haemorrhage in early pregnancy (JA40)', 'Hémorragie en début de grossesse (JA40)', ['O20']),
    ('III.27.2', 'Antepartum haemorrhage (JA41)', 'Hémorragie antépartum (JA41)', ['O46']),
    ('III.27.3', 'Intrapartum haemorrhage (JA42)', "Hémorragie pendant l'accouchement (JA42)", ['O67']),
    ('III.27.4', 'Postpartum haemorrhage (JA43)', 'Hémorragie du post-partum (JA43)', ['O72']),
    ('III.28.1', 'Hyperemesis (JA60)', 'Vomissements incoercibles (JA60)', ['O21']),
    ('III.28.2', 'Venous complications in pregnancy (JA61)', 'Complications veineuses (JA61)', ['O22']),
    ('III.28.3', 'Genitourinary infections in pregnancy (JA62)', "Infections de l'appareil génito-urinaire (JA62)", ['O23']),
    ('III.28.4', 'Diabetes in pregnancy (JA63)', 'Diabète sucré (JA63)', ['O24']),
    ('III.28.5', 'Malnutrition in pregnancy (JA64)', 'Malnutrition (JA64)', ['O25']),
    ('III.29.1', 'Polyhydramnios (JA87)', 'Polyhydramnios / hydramnios (JA87)', ['O40']),
    ('III.29.2', 'Oligohydramnios (JA88.0)', 'Oligohydramnios (JA88.0)', ['O41.0']),
    ('III.29.3', 'Infection of the amniotic sac (JA88.1)', 'Infection du sac ou des membranes (JA88.1)', ['O41.1']),
    ('III.29.4', 'Placental disorders, praevia, abruption (JA8A-C)', 'Anomalies placentaires, prævia, décollement (JA8A-C)', ['O43', 'O44', 'O45']),
    ('III.30.1', 'Prolonged labour (JB03)', 'Travail prolongé (JB03)', ['O63']),
    ('III.30.2', 'Obstructed labour: malposition or malpresentation (JB04)', 'Dystocie de position ou de présentation (JB04)', ['O64']),
    ('III.30.3', 'Obstructed labour: maternal pelvic abnormality (JB05)', 'Dystocie due à une anomalie pelvienne (JB05)', ['O65']),
    ('III.30.4', 'Obstructed labour: other causes (JB06)', 'Accouchement dystocique, autres causes (JB06)', ['O66']),
    ('III.30.5', 'Umbilical cord complications (JB08)', 'Complication du cordon ombilical (JB08)', ['O69']),
    ('III.31.1', 'Puerperal infection (JB40)', 'Infection puerpérale (JB40)', ['O85', 'O86']),
    ('III.31.2', 'Venous complications in the puerperium (JB41)', 'Complications veineuses de la puerpéralité (JB41)', ['O87']),
    ('III.31.3', 'Obstetric embolism (JB42)', 'Embolie obstétricale (JB42)', ['O88']),
    ('III.31.4', 'Anaesthesia complications in the puerperium (JB43)', "Complications de l'anesthésie (JB43)", ['O89']),
    ('III.31.5', 'Breast infection associated with childbirth (JB45)', 'Infections mammaires (JB45)', ['O91']),
    ('III.31.6', 'Other breast or lactation disorders (JB46)', 'Autres troubles du sein ou de l’allaitement (JB46)', ['O92']),
    ('III.32.1', 'Tuberculosis complicating pregnancy (JB63.0)', 'Tuberculose compliquant la grossesse (JB63.0)', ['O98.0']),
    ('III.32.2', 'Malaria complicating pregnancy (JB63.60)', 'Paludisme compliquant la grossesse (JB63.60)', ['O98.6']),
    ('III.32.3', 'Circulatory disease complicating pregnancy (JB64.4)', "Maladies de l'appareil circulatoire compliquant la grossesse (JB64.4)", ['O99.4']),
]
for code, en, fr, pre in COMP:
    I.append(ind(code, S, (en, fr), R('diagnosis', case='all', icd10_prefixes=pre, setting='any'), MB))
I.append(ind('III.32.4', S, ('Unspecified obstetric complications', 'Complications obstétricales non précisées'), MANUAL, MB))

S = ('III.2 Newborn', 'III.2 Santé du nouveau-né')
SX = bd(True)
NB = [
    ('III.N01', 'Live births in the facility', 'Naissances vivantes enregistrées dans la FOSA', R('live_births')),
    ('III.N02', 'Live births received from the community', 'Naissances vivantes reçues de la communauté', MANUAL),
    ('III.N03', 'Birth declarations sent to the civil registry', "Déclarations de naissances transmises au centre d'état civil", MANUAL),
    ('III.N04', 'Newborns seen in postnatal care within 48 h', 'Nouveau-nés vus en consultation post-natale dans les 48 h', MANUAL),
    ('III.N05', 'Newborns seen in postnatal care on day 6 to 10', 'Nouveau-nés vus en consultation post-natale entre J6 et J10', MANUAL),
    ('III.N06', 'Premature newborns (28 to <37 weeks)', 'Nouveau-nés prématurés (28 à <37 SA)', MANUAL),
    ('III.N07', 'Low birth weight live births (<2500 g)', 'Naissances vivantes de petit poids (<2500 g)', R('low_birth_weight')),
    ('III.N09', 'Premature newborns in kangaroo care', 'Prématurés pris en charge par la méthode kangourou', MANUAL),
    ('III.N11', 'Premature or low-weight newborns in incubators', 'Prématurés ou petits poids pris en charge en couveuse', MANUAL),
    ('III.N12', 'Newborns asphyxiated at birth', 'Nouveau-nés asphyxiés à la naissance', MANUAL),
    ('III.N13', '… resuscitated with bag and mask', '… réanimés au masque et au ballon', MANUAL),
    ('III.N14', 'Sick newborns received (consultations in the first 28 days)', 'Nouveau-nés malades reçus (consultations avant 28 jours)', R('consultations', case='all', who=dict(age_to=[28, 'd']))),
    ('III.N15', 'Newborns referred', 'Nouveau-nés référés', R('referrals_out', who=dict(age_to=[28, 'd']))),
]
for code, en, fr, rule in NB:
    I.append(ind(code, S, (en, fr), rule, SX))

# V.1 main causes
CAUSES = [
    ('MALARIA', 'Malaria', 'Paludisme', ['B50', 'B51', 'B52', 'B53', 'B54']),
    ('GASTRO', 'Gastro-enteritis (intestinal worms, intestinal infections)', 'Gastro-entérite (helminthiases intestinales, maladies intestinales infectieuses)', ['A0', 'B68', 'B76', 'B77', 'B78', 'B79', 'B80', 'B81', 'B82', 'B83']),
    ('SCHISTO', 'Urinary schistosomiasis', 'Schistosomiase urinaire', ['B65.0']),
    ('URTI', 'Acute upper respiratory infections', 'Affections aiguës des voies respiratoires supérieures', ['J00', 'J01', 'J02', 'J03', 'J04', 'J05', 'J06']),
    ('LRTI', 'Acute lower respiratory infections', 'Affections aiguës des voies respiratoires inférieures', ['J09', 'J1', 'J20', 'J21', 'J22']),
    ('CHRONRESP', 'Chronic lower respiratory diseases', 'Maladies chroniques des voies respiratoires inférieures', ['J4']),
    ('TB', 'Tuberculosis', 'Tuberculose', ['A15', 'A16', 'A17', 'A18', 'A19']),
    ('MYCOSES', 'Mycoses', 'Mycoses', ['B35', 'B36', 'B37', 'B38', 'B39', 'B4']),
    ('HIV', 'HIV disease', "Maladies dues au virus de l'immunodéficience humaine [VIH]", ['B20', 'B21', 'B22', 'B23', 'B24']),
    ('STI', 'Mainly sexually transmitted infections', 'Infections à transmission essentiellement sexuelle', ['A5', 'A60', 'A61', 'A62', 'A63', 'A64']),
    ('ANAEMIA', 'Nutritional anaemias', 'Anémies nutritionnelles', ['D50', 'D51', 'D52', 'D53']),
    ('MALNUT', 'Malnutrition', 'Malnutrition', ['E40', 'E41', 'E42', 'E43', 'E44', 'E45', 'E46']),
    ('DIABETES', 'Diabetes', 'Diabète', ['E10', 'E11', 'E12', 'E13', 'E14']),
    ('HTN', 'Hypertensive diseases', 'Maladies hypertensives', ['I10', 'I11', 'I12', 'I13', 'I15']),
    ('ARTHROSIS', 'Arthrosis', 'Arthroses', ['M15', 'M16', 'M17', 'M18', 'M19']),
    ('MENTAL', 'Mental and behavioural disorders', 'Troubles mentaux et du comportement', ['F']),
    ('CARIES', 'Dental caries', 'Caries dentaires', ['K02']),
    ('OTITIS', 'Otitis (ear pain and discharge)', "Otite (otalgie et écoulement par l'oreille)", ['H65', 'H66', 'H67', 'H92']),
    ('GI', 'Diseases of the oesophagus, stomach and duodenum', "Maladies de l'œsophage, de l'estomac et du duodénum", ['K2', 'K30', 'K31']),
    ('MALEGEN', 'Diseases of the male genital organs', "Maladies des organes génitaux de l'homme", ['N4', 'N50', 'N51']),
    ('BURNS', 'Burns and corrosions', 'Brûlures et corrosions', ['T2', 'T30', 'T31', 'T32']),
    ('POISON', 'Poisoning by drugs and biological substances', 'Intoxications par des médicaments et substances biologiques', ['T36', 'T37', 'T38', 'T39', 'T4', 'T50']),
    ('INJURY', 'Injuries', 'Lésions traumatiques', ['S', 'T0', 'T10', 'T11', 'T12', 'T13', 'T14']),
    ('CANCER', 'Cancer', 'Cancer', ['C']),
]
S = ('V.1 Main causes of consultation and admission', 'V.1 Principales causes de consultations et hospitalisation')
AB = bd(False, G_ACT)
for n, (code, en, fr, pre) in enumerate(CAUSES, start=1):
    I.append(ind('V1.%02d.C' % n, S, ('%s: consultations' % en, '%s : consultations' % fr), R('diagnosis', case='all', icd10_prefixes=pre, setting='consultation'), AB))
    I.append(ind('V1.%02d.H' % n, S, ('%s: admissions' % en, '%s : hospitalisations' % fr), R('diagnosis', case='all', icd10_prefixes=pre, setting='admission'), AB))
I.append(ind('V1.25.C', S, ('Other causes: consultations', 'Autres : consultations'), MANUAL, AB))
I.append(ind('V1.25.H', S, ('Other causes: admissions', 'Autres : hospitalisations'), MANUAL, AB))

# V.3 malaria
MAL = ['B50', 'B51', 'B52', 'B53', 'B54']
S = ('V.3.1 Malaria by sex and age', 'V.3.1 Paludisme : morbidité et prise en charge par sexe et âge')
MS = bd(True, G_MAL, True)
I += [
    ind('V3.01', S, ('Suspected malaria cases (simple or severe)', 'Cas suspects de paludisme (simple ou grave)'), R('sum', of=[R('lab_tests', test_tag='malaria_test', result='any', measure='patients'),
                                                                                                                        R('diagnosis', case='all', icd10_prefixes=MAL, setting='any', test_tag='malaria_test', tested='no')]), MS),  # 1.9: tested + diagnosed untested
    ind('V3.02', S, ('Suspected cases tested (any test)', 'Cas suspects testés (tout type de test)'), R('lab_tests', test_tag='malaria_test', result='any', measure='patients'), MS),
    ind('V3.03', S, ('Suspected simple malaria with a positive test', 'Cas suspects de paludisme simple avec test positif'), R('lab_tests', test_tag='malaria_test', result='positive', measure='patients'), MS),
    ind('V3.04', S, ('Confirmed simple malaria treated with an ACT', 'Paludisme simple confirmé traité par ACT'), R('dispensing', product_tag='act', measure='patients', icd10_prefixes=MAL), MS),
    ind('V3.05', S, ('Admissions for confirmed severe malaria', 'Hospitalisations pour paludisme grave confirmé'), R('diagnosis', case='all', icd10_prefixes=MAL, setting='admission', certainty='confirmed'), MS),
    ind('V3.06', S, ('Confirmed severe malaria treated with injectables', 'Paludisme grave confirmé traité par antipaludiques injectables'), R('dispensing', product_tag='antimalarial_injectable', measure='patients', icd10_prefixes=MAL), MS),
    ind('V3.07', S, ('Confirmed simple malaria treated free of charge', 'Paludisme simple confirmé traité gratuitement'), R('dispensing', product_tag='act', measure='patients', icd10_prefixes=MAL, free=True), MS),
    ind('V3.08', S, ('Confirmed severe malaria treated free of charge', 'Paludisme grave confirmé traité gratuitement'), R('dispensing', product_tag='antimalarial_injectable', measure='patients', icd10_prefixes=MAL, free=True), MS),
    ind('V3.09', S, ('Suspected simple malaria tested with an RDT', "Cas suspects de paludisme simple ayant bénéficié d'un TDR"), R('lab_tests', test_tag='malaria_rdt', result='any', measure='patients'), MS),
]
S = ('V.3.2 Malaria by age', 'V.3.2 Paludisme : désagrégation par âge')
MA = bd(False, G_MAL, True)
I += [
    ind('V3.10', S, ('Suspected simple malaria (clinical)', 'Cas suspects de paludisme simple (clinique)'), MANUAL, MA),
    ind('V3.11', S, ('Admitted for suspected severe malaria', 'Hospitalisés pour suspicion de paludisme grave'), MANUAL, MA),
    ind('V3.12', S, ('Suspected cases tested by RDT', 'Cas suspects testés par TDR'), R('lab_tests', test_tag='malaria_rdt', result='any', measure='patients'), MA),
    ind('V3.13', S, ('Suspected cases tested by microscopy', 'Cas suspects testés par microscopie'), R('lab_tests', test_tag='malaria_microscopy', result='any', measure='patients'), MA),
    ind('V3.14', S, ('RDTs done in the facility', 'TDR réalisés dans la FOSA'), R('lab_tests', test_tag='malaria_rdt', result='any', measure='tests'), MA),
    ind('V3.15', S, ('Positive RDTs (P. falciparum only)', 'TDR positifs (P. falciparum seulement)'), R('lab_tests', test_tag='malaria_rdt', result='positive', measure='tests', species='pf'), MA),
    ind('V3.16', S, ('Positive RDTs (P. falciparum and other species)', 'TDR positifs (P. falciparum et autres espèces)'), R('lab_tests', test_tag='malaria_rdt', result='positive', measure='tests', species='pf_mixed'), MA),
    ind('V3.17', S, ('Positive RDTs (other species only)', 'TDR positifs (autres espèces seulement)'), R('lab_tests', test_tag='malaria_rdt', result='positive', measure='tests', species='non_pf'), MA),
    ind('V3.18', S, ('Microscopy exams done in the facility', 'Examens de microscopie réalisés dans la FOSA'), R('lab_tests', test_tag='malaria_microscopy', result='any', measure='tests'), MA),
    ind('V3.19', S, ('Positive microscopy (P. falciparum only)', 'Microscopies positives (P. falciparum seulement)'), R('lab_tests', test_tag='malaria_microscopy', result='positive', measure='tests', species='pf'), MA),
    ind('V3.20', S, ('Positive microscopy (P. vivax only)', 'Microscopies positives (P. vivax seulement)'), R('lab_tests', test_tag='malaria_microscopy', result='positive', measure='tests', species='vivax'), MA),
    ind('V3.21', S, ('Positive microscopy (P. malariae only)', 'Microscopies positives (P. malariae seulement)'), R('lab_tests', test_tag='malaria_microscopy', result='positive', measure='tests', species='malariae'), MA),
    ind('V3.22', S, ('Positive microscopy (P. ovale only)', 'Microscopies positives (P. ovale seulement)'), R('lab_tests', test_tag='malaria_microscopy', result='positive', measure='tests', species='ovale'), MA),
    ind('V3.23', S, ('Positive microscopy, mixed infections', 'Microscopies positives à infections multiples'), R('lab_tests', test_tag='malaria_microscopy', result='positive', measure='tests', species='mixed'), MA),
    ind('V3.24', S, ('Suspected simple malaria with a positive RDT', 'Cas suspects de paludisme simple avec TDR positif'), R('lab_tests', test_tag='malaria_rdt', result='positive', measure='patients'), MA),
    ind('V3.25', S, ('Suspected simple malaria with positive microscopy', 'Cas suspects de paludisme simple avec microscopie positive'), R('lab_tests', test_tag='malaria_microscopy', result='positive', measure='patients'), MA),
    ind('V3.26', S, ('Admissions for severe malaria confirmed by RDT', 'Hospitalisations pour paludisme grave confirmé par TDR'), MANUAL, MA),
    ind('V3.27', S, ('Admissions for severe malaria confirmed by microscopy', 'Hospitalisations pour paludisme grave confirmé par microscopie'), MANUAL, MA),
    ind('V3.28', S, ('Confirmed simple malaria treated with ASAQ', 'Paludisme simple confirmé traité par ASAQ'), R('dispensing', product_tag='asaq', measure='patients', icd10_prefixes=MAL), MA),
    ind('V3.29', S, ('Confirmed simple malaria treated with AL', 'Paludisme simple confirmé traité par AL'), R('dispensing', product_tag='al', measure='patients', icd10_prefixes=MAL), MA),
    ind('V3.30', S, ('Confirmed simple malaria treated with DHA-PPQ', 'Paludisme simple confirmé traité par DHAP'), R('dispensing', product_tag='dhap', measure='patients', icd10_prefixes=MAL), MA),
]

# V.8 deaths
S = ('V.8.1 Deaths', 'V.8.1 Décès survenus, déclarés et certifiés')
DB_ = bd(True, G_DEATH)
I += [
    ind('V8.01', S, ('People who died in the facility', 'Personnes décédées dans la FOSA'), R('deaths', group='all', place='in_facility'), DB_),
    ind('V8.02', S, ('People who arrived dead', 'Personnes arrivées décédées'), R('deaths', group='all', place='arrived_dead'), DB_),
    ind('V8.03', S, ('Deaths in the community', 'Décès survenus en communauté'), MANUAL, DB_),
    ind('V8.04', S, ('Peri-operative deaths', 'Décès péri-opératoires'), MANUAL, DB_),
    ind('V8.05', S, ('Deaths with hypoxaemia in the facility', "Cas d'hypoxémie / hypoxie décédés dans la FOSA"), MANUAL, DB_),
    ind('V8.06', S, ('Deaths of pregnant women, all causes', 'Décès de femmes enceintes toutes causes'), MANUAL, DB_),
    ind('V8.09', S, ('Death declarations sent to the civil registry', "Déclarations de décès transmises au centre d'état civil"), MANUAL, DB_),
    ind('V8.10', S, ('Hospital deaths with a certified cause', 'Décès hospitaliers dont la cause a été certifiée'), MANUAL, DB_),
]
S = ('V.8.2 Maternal deaths', 'V.8.2 Décès maternels')
MDB = bd(False, G_MATDEATH)
I += [
    ind('V8.11', S, ('Maternal deaths in the facility', 'Décès maternels enregistrés dans la FOSA'), R('deaths', group='maternal', place='in_facility'), MDB),
    ind('V8.13', S, ('Maternal deaths in the community', 'Décès maternels communautaires'), MANUAL, MDB),
    ind('V8.14', S, ('Maternal deaths reviewed', 'Décès maternels revus'), MANUAL, MDB),
]
S = ('V.8.3 Stillbirths and newborn deaths', 'V.8.3 Mortinaissances et décès néonataux')
I += [
    ind('V8.15', S, ('Stillbirths in the facility (28 weeks to term)', 'Mort-nés enregistrés dans la FOSA (28 SA à terme)'), R('stillbirths', type='all'), SX),
    ind('V8.15.1', S, ('Fresh stillbirths', 'Mort-nés frais'), R('stillbirths', type='fresh'), SX),
    ind('V8.15.2', S, ('Macerated stillbirths', 'Mort-nés macérés'), R('stillbirths', type='macerated'), SX),
    ind('V8.16', S, ('Stillbirths reviewed', 'Morti-naissances revues'), MANUAL, SX),
    ind('V8.17', S, ('Newborn deaths (0 to 27 days) in the facility', 'Décès néonataux (0 à 27 jours) enregistrés dans la FOSA'), R('deaths', group='neonatal', place='in_facility'), SX),
    ind('V8.17.1', S, ('… in the first 24 hours', '… survenus au cours des 24 premières heures'), R('deaths', group='neonatal', place='in_facility', neonatal_window='0_24h'), SX),
    ind('V8.17.2', S, ('… from 24 hours to day 6', '… entre 24 heures et le 6e jour'), R('deaths', group='neonatal', place='in_facility', neonatal_window='1_6d'), SX),
    ind('V8.17.3', S, ('… from day 7 to day 27', '… entre le 7e et le 27e jour'), R('deaths', group='neonatal', place='in_facility', neonatal_window='7_27d'), SX),
    ind('V8.19', S, ('Newborn deaths arrived dead or in the community', 'Décès néonataux (arrivés décédés, en communauté)'), MANUAL, SX),
    ind('V8.20', S, ('Newborn deaths reviewed', 'Décès néonataux revus'), MANUAL, SX),
]

# VI.1 laboratory
S = ('VI.1 Laboratory activity', 'VI.1 Activités générales du laboratoire')
LB = bd(True, G_ACT)
I += [
    ind('VI.01', S, ('Samples taken in the laboratory', 'Échantillons prélevés au laboratoire'), R('lab_activity', measure='samples')),
    ind('VI.02', S, ("Samples received from the hospital's services", "Échantillons reçus des services de l'hôpital"), MANUAL),
    ind('VI.03', S, ('External samples received', 'Échantillons externes reçus'), MANUAL),
    ind('VI.04', S, ('Full blood counts done', 'NFS réalisées'), R('lab_tests', test_tag='fbc', result='any', measure='tests'), LB),
    ind('VI.05', S, ('Anaemia detected (Hb < 9 g/dl)', "Cas d'anémie détectés (Hb < 9 g/dl)"), R('lab_tests', test_tag='hb', result='any', measure='patients', value_below=9), LB),
]
DISC = [('biochemistry', 'Biochemistry', 'Biochimie'), ('haematology', 'Haematology', 'Hématologie'), ('serology', 'Serology', 'Sérologie'),
        ('parasitology', 'Parasitology', 'Parasitologie'), ('bacteriology', 'Bacteriology', 'Bactériologie'), ('other_lab', 'Other', 'Autres')]
for mcode, men, mfr, meas in [('06', 'samples tested', 'échantillons testés', 'samples'), ('07', 'exams done', 'examens réalisés', 'exams'), ('08', 'results given', 'résultats rendus', 'results')]:
    for tag, en, fr in DISC:
        I.append(ind('VI.%s.%s' % (mcode, tag.upper()), S, ('%s: %s' % (en, men), '%s : %s' % (fr, mfr)), R('lab_activity', discipline_tag=tag, measure=meas)))
    I.append(ind('VI.%s.TOTAL' % mcode, S, ('All disciplines: %s' % men, 'Total : %s' % mfr), R('lab_activity', measure=meas)))
YN = [dict(code='yes', name_en='Yes', name_fr='Oui'), dict(code='no', name_en='No', name_fr='Non')]
S = ('VI.1 Laboratory quality and availability', 'VI.1 Qualité et disponibilité du laboratoire')
I += [
    ind('VI.09', S, ('Samples rejected', 'Échantillons rejetés'), MANUAL),
    ind('VI.10', S, ('Retests', 'Reprises (retests)'), MANUAL),
    ind('VI.11', S, ('Exams invalidated', 'Examens invalidés'), MANUAL),
    ind('VI.12', S, ('Internal quality control programme in place', "Mise en place d'un programme CQI"), MANUAL, vt='option', options=YN),
    ind('VI.13', S, ('Parameters under internal quality control', 'Paramètres sous CQI'), MANUAL),
    ind('VI.16', S, ('Takes part in external quality assessment', 'Participation à un programme CQE/EEQ'), MANUAL, vt='option', options=YN),
    ind('VI.20', S, ('Days of partial interruption (no supplies)', "Jours d'interruption partielle (absence d'intrants)"), MANUAL),
    ind('VI.21', S, ('Days of partial interruption (equipment failure)', "Jours d'interruption partielle (panne d'équipement)"), MANUAL),
    ind('VI.22', S, ('Days the laboratory was fully unavailable', "Jours d'indisponibilité totale du laboratoire"), MANUAL),
]

# IX staff
S = ('IX.1 Staff', 'IX.1 Type de personnel')
STAFF = [('gp', 'General practitioners', 'Médecins généralistes'), ('specialist', 'Specialist doctors', 'Médecins spécialistes'), ('pharmacist', 'Pharmacists', 'Pharmaciens'),
         ('pharmacy_clerk', 'Pharmacy clerks', 'Commis de pharmacie'), ('dentist', 'Dental surgeons', 'Chirurgiens-dentistes'), ('midwife', 'Midwives', 'Sages-femmes / maïeuticiens'),
         ('physiotherapist', 'Physiotherapists', 'Kinésithérapeutes'), ('nurse_general', 'State-registered nurses (general)', 'Infirmiers diplômés d’État (généralistes)'),
         ('nurse_senior', 'Senior nurses', 'Infirmiers supérieurs'), ('nurse_specialist', 'State-registered nurses (specialist)', 'Infirmiers diplômés d’État (spécialistes)'),
         ('lab_tech', 'Medico-sanitary technicians (TMS)', 'Techniciens médico-sanitaires (TMS)'), ('nurse_aide', 'Nursing aides', 'Aides-soignants'),
         ('atms', 'Medico-sanitary technical agents (ATMS)', 'Agents techniques médico-sanitaires (ATMS)'), ('non_clinical', 'Non-clinical staff', 'Personnel non soignant'),
         ('chw', 'Community health workers attached to the facility', 'ASCP rattachés à la FOSA')]
for n, (tag, en, fr) in enumerate(STAFF, start=1):
    I.append(ind('IX.%02d.POST' % n, S, ('%s: in post' % en, '%s : effectif en poste' % fr), R('staff', category=tag, measure='in_post'), SX))
    I.append(ind('IX.%02d.JOINED' % n, S, ('%s: joined' % en, '%s : ayant pris service' % fr), R('staff', category=tag, measure='joined'), SX))
    I.append(ind('IX.%02d.LEFT' % n, S, ('%s: left' % en, '%s : départs' % fr), R('staff', category=tag, measure='left'), SX))
    I.append(ind('IX.%02d.STATE' % n, S, ('%s: paid by the State' % en, "%s : payés par l'État" % fr), R('staff', category=tag, measure='paid_state'), SX))
    I.append(ind('IX.%02d.LOCAL' % n, S, ('%s: paid locally' % en, '%s : payés localement' % fr), R('staff', category=tag, measure='paid_local'), SX))

datasets.append(dict(code='RMA2-2026', name_en='MINSANTE monthly activity report, RMA 2 (district hospitals, CMA) 2026',
                     name_fr="Rapport mensuel d'activités MINSANTE, RMA 2 (hôpitaux de district, CMA) 2026", period_type='monthly', indicators=I))

# ---------------------------------------------------------------- tracer medicines
def slug(s):
    s = unicodedata.normalize('NFKD', s).encode('ascii', 'ignore').decode().lower()
    s = re.sub(r'[^a-z0-9]+', '_', s).strip('_')
    return s[:36].rstrip('_')

ANTIMAL = ['ASAQ 25/67.5 (3x1) (blisters)', 'ASAQ 50/135 (3x1) (blisters)', 'ASAQ 100/270 (3x1) (blisters)', 'ASAQ 100/270 (6x1) (blisters)',
           'Artemether-lumefantrine 20/120 (6x1) (blisters)', 'Artemether-lumefantrine 20/120 (6x2) (blisters)', 'Artemether-lumefantrine 20/120 (6x3) (blisters)',
           'Artemether-lumefantrine 20/120 (6x4) (blisters)', 'Dihydroartemisinin-piperaquine (blisters)', 'Quinine 300 mg (tablets)', 'Artesunate inj. 60 mg, free (ampoules)',
           'Artesunate inj. 60 mg, not free (ampoules)', 'Artesunate suppository', 'Quinine injectable (ampoules)', 'Artemether inj. 40 mg 0.5 ml (ampoules)',
           'Artemether inj. 80 mg 1 ml (ampoules)', 'Malaria RDT (HRP-2 or Ag Pf/Pan) (tests)', 'Sulfadoxine-pyrimethamine 500/25 mg, pregnant women (tablets)',
           'Sulfadoxine-pyrimethamine 500/25 mg, infants (tablets)', 'Sulfadoxine-pyrimethamine 250/12.5 mg, infants (tablets)', 'Long-lasting insecticidal nets, routine']
TRACER = ['Amoxicillin + clavulanic acid 1 g injectable', 'Amoxicillin 500 mg tablet / capsule', 'Amoxicillin 250 mg / 5 ml syrup', 'Anti-D immunoglobulin prefilled syringe',
          'Atropine 0.25 mg injectable', 'Carbetocin 100 mcg/ml injectable', 'Ceftriaxone 1 g injectable', 'Intramuscular injectable contraceptive (Depo-Provera)',
          'Subcutaneous injectable contraceptive (Sayana Press)', 'Neonatal resuscitation bag and mask', 'Dexamethasone 4 mg injectable', 'Diazepam 10 mg injectable',
          'Diazepam 10 mg tablet', 'Copper IUD', 'Hormonal IUD', 'Doxycycline 100 mg tablet', 'Fentanyl injectable', 'Iron + vitamins B9, B12 syrup',
          'Iron + folic acid tablet', 'Furosemide 20 mg injectable', 'Glibenclamide 5 mg tablet', 'Calcium gluconate 100 mg/ml injectable 10 ml',
          'Aluminium hydroxide 500 mg tablet', 'Ibuprofen 400 mg tablet', 'Implant (Implanon NXT)', 'Implant (Levoplant, Jadelle)', 'Human insulin mixtard 100 IU/10 ml',
          'Mebendazole 100 mg / 5 ml syrup', 'Metformin 500 mg tablet', 'Metronidazole 125 mg / 5 ml syrup', 'Metronidazole 250 mg tablet', 'Misoprostol 200 mcg tablet',
          'Morphine injectable 1 mg/ml', 'Oxytocin 10 IU/ml injectable', 'Medical oxygen (litres)', 'Omeprazole 20 mg', 'Paracetamol 120 mg / 5 ml syrup',
          'Paracetamol 500 mg tablet', 'Emergency contraceptive pill', 'Combined oral contraceptive (Microgynon F / Zinnia F)', 'Combined oral contraceptive (Zinnia, Novelle Duo, Microgynon)',
          'Progestogen-only pill (Microlut)', 'Povidone iodine 10%', 'Ringer lactate 500 ml', 'Oral rehydration salts + zinc', 'Anti-tetanus serum', 'Anti-venom serum',
          'Magnesium sulfate 1.5 g / 10 ml injectable', 'Magnesium sulfate 500 mg / 10 ml', 'Cholera RDT', 'Hepatitis B RDT', 'Hepatitis C RDT']
MEAS = [('OPEN', 'opening', 'stock at the start of the month', 'stock au début du mois'), ('RECV', 'received', 'received in the month', 'reçu pendant le mois'),
        ('CONS', 'consumed', 'used in the month', 'consommé'), ('LOSS', 'losses', 'losses', 'pertes'), ('EXP3', 'expiring_3m', 'expiring within 3 months', 'en voie de péremption (< 3 mois)'),
        ('CMM', 'cmm', 'average monthly use', 'consommation moyenne mensuelle'), ('CLOSE', 'closing', 'usable stock at the end of the month', 'stock utilisable à la fin du mois'),
        ('OUT', 'stockout_days', 'days out of stock', 'jours de rupture de stock')]
M = []
TAGS = {}  # tag -> product: a name cut to the tag's length can meet another (SP 500/25 pregnant women / infants): the second gets _2
for sec, items, prefix in [(('VII.4 Antimalarial supplies', 'VII.4 Intrants antipaludiques'), ANTIMAL, 'VII4'), (('VII.5 Other tracer products', 'VII.5 Autres produits traceurs'), TRACER, 'VII5')]:
    for n, name in enumerate(items, start=1):
        tag = base = 'tracer.' + slug(name)
        k = 2
        while TAGS.get(tag, name) != name:
            tag = '%s_%d' % (base, k)
            k += 1
        TAGS[tag] = name
        for mc, meas, men, mfr in MEAS:
            num = meas in ('cmm',)
            M.append(ind('%s.%02d.%s' % (prefix, n, mc), sec, ('%s: %s' % (name, men), '%s : %s' % (name, mfr)), R('stock', product_tag=tag, measure=meas),
                         vt='number' if num else 'integer', scale=1 if num else None))
datasets.append(dict(code='RMA2-2026-MEDS', name_en='RMA 2: antimalarial supplies and tracer products', name_fr='RMA 2 : intrants antipaludiques et produits traceurs',
                     period_type='monthly', indicators=M))

# ---------------------------------------------------------------- money
F = []
S = ('VIII.4.1 Receipts of the month (FCFA)', 'VIII.4.1 Recettes du mois (FCFA)')
REC = [('rec.previous_balance', 'Balance from the previous month', 'Solde mois précédent', True), ('rec.consultation_ticket', 'Consultation tickets', 'Billet de cession', False),
       ('rec.health_booklet', 'Health booklets', 'Carnet de santé', False), ('rec.hospitalisation', 'Hospitalisation', 'Hospitalisation', False),
       ('rec.medical_certificate', 'Medical certificates', 'Certificat médical', False), ('rec.forensic_certificate', 'Forensic certificates', 'Certificat médico-légal', False),
       ('rec.delivery', 'Deliveries', 'Accouchement', False), ('rec.laboratory', 'Laboratory', 'Laboratoire', False), ('rec.ultrasound', 'Ultrasound', 'Échographie', False),
       ('rec.xray', 'Standard X-ray', 'Radiographie standard', False), ('rec.dental', 'Dental (stomatology)', 'Stomatologie', False), ('rec.ophthalmology', 'Ophthalmology', 'Ophtalmologie', False),
       ('rec.minor_surgery', 'Minor surgery', 'Petite chirurgie', False), ('rec.surgery', 'Surgery', 'Chirurgie', False), ('rec.physiotherapy', 'Acupuncture / physiotherapy', 'Acupuncture / kinésithérapie', False),
       ('rec.morgue', 'Morgue', 'Morgue', False), ('rec.income_activities', 'Income-generating activities', 'Activités génératrices de revenus', False),
       ('rec.occupational_health', 'Occupational health', 'Médecine du travail', False), ('rec.pharmacy', 'Pharmacy', 'Pharmacie', False),
       ('rec.state_subsidies', 'State subsidies (BIP/BF/CSU)', "Subventions et subsides de l'État (BIP/BF/CSU)", False), ('rec.partner_subsidies', 'Partner subsidies', 'Subventions et subsides partenaires', False),
       ('rec.other_contributions', 'Other contributions (FINEX, gifts and legacies)', 'Autres contributions (FINEX, dons et legs)', False),
       ('rec.bank_withdrawals', 'Withdrawals from the bank account (reserves)', 'Retraits du compte bancaire (réserves)', False), ('rec.loans', 'Loans', 'Emprunts', False)]
for n, (tag, en, fr, manual) in enumerate(REC, start=1):
    F.append(ind('VIII.%02d' % n, S, (en, fr), MANUAL if manual else R('finance', heading=tag, flow='receipts')))
S = ('VIII.4.2 Expenses of the month (FCFA)', 'VIII.4.2 Dépenses du mois (FCFA)')
EXP = [('exp.salaries_state', 'Salaries paid by the State', "Salaires payés par l'État"), ('exp.salaries_facility', 'Salaries paid by the facility', 'Salaires payés par la FOSA'),
       ('exp.allowances', 'Fixed allowances and contributions', 'Indemnités fixes et cotisations'), ('exp.solidarity_fund', 'Solidarity fund', 'Fonds de solidarité'),
       ('exp.subcontracts', 'Sub-contract payments', 'Paiement de sous-contrat'), ('exp.medicines_reagents', 'Medicines and laboratory reagents', 'Médicaments et réactifs de laboratoire'),
       ('exp.investments', 'Investments', 'Investissements'), ('exp.running_costs', 'Running costs (water, electricity, supplies...)', 'Fonctionnement (eau, électricité, fournitures…)'),
       ('exp.reserves', 'Provision for reserves', 'Provision de réserves'), ('exp.social_marketing', 'Social marketing', 'Marketing social'), ('exp.other', 'Other expenses (gifts, legacies...)', 'Autres dépenses (dons, legs…)'),
       ('exp.debt_repayment', 'Debt and loan repayment', 'Remboursement dettes / emprunts'), ('exp.advances', 'Loans and advances', 'Prêts / avances'), ('exp.bonuses', 'Bonuses', 'Primes / gratifications')]
for n, (tag, en, fr) in enumerate(EXP, start=25):
    F.append(ind('VIII.%02d' % n, S, (en, fr), R('finance', heading=tag, flow='expenses')))
datasets.append(dict(code='RMA2-2026-FIN', name_en='RMA 2: money of the month (receipts and expenses)', name_fr='RMA 2 : gestion financière du mois (recettes et dépenses)',
                     period_type='monthly', indicators=F))

json.dump(dict(datasets=datasets), open(sys.argv[1], 'w', encoding='utf-8'), ensure_ascii=False, indent=1)
print({d['code']: len(d['indicators']) for d in datasets})
