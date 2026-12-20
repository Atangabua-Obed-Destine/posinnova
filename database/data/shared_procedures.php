<?php

/*
 * PosInnova: the shared list of procedures a doctor or nurse does in the room (App\Utils\ClinicProcedures) - not a lab
 * test, not a scan: an endoscopy, a hearing test, stitches. The same for every clinic: each clinic ticks what it does
 * and sets its own price. Codes never change once published (clinics are linked to them). Add new entries at the end
 * of a group.
 *
 * [code, name_en, name_fr, specialty, search words]
 * specialty: ent, eye, digestive, women, urology, lungs_nerves, minor
 */

return [
    // ---- ear, nose and throat
    ['NASENDO', 'Nasal endoscopy', 'Endoscopie nasale', 'ent', 'nasal endoscopy nose sinus rhinoscopy endoscopie nez sinus rhinoscopie nasofibroscopie'],
    ['NASOFIB', 'Nasofibroscopy (flexible nose and throat scope)', 'Nasofibroscopie', 'ent', 'nasofibroscopy flexible fibroscopy nasopharynx cavum fibroscopie nasopharyngoscopie'],
    ['LARYNGO', 'Laryngoscopy', 'Laryngoscopie', 'ent', 'larynx laryngoscopy vocal cords voice throat larynx cordes vocales voix gorge'],
    ['OTOMIC', 'Ear microscopy (otomicroscopy)', 'Otoscopie sous microscope', 'ent', 'otomicroscopy ear microscope oreille otoscopie microscope'],
    ['OTOEND', 'Ear endoscopy (oto-endoscopy)', 'Oto-endoscopie', 'ent', 'oto endoscopy ear endoscopie oreille'],
    ['EARSUC', 'Ear cleaning by suction', 'Aspiration auriculaire (nettoyage de l\'oreille)', 'ent', 'ear suction cleaning aural toilet aspiration oreille nettoyage'],
    ['EARWASH', 'Ear wash (wax removal)', 'Lavage d\'oreille (bouchon de cérumen)', 'ent', 'ear wash syringing wax cerumen lavage oreille bouchon cerumen'],
    ['FBENT', 'Foreign body removal (ear, nose, throat)', 'Extraction de corps étranger (oreille, nez, gorge)', 'ent', 'foreign body removal ear nose throat corps etranger extraction'],
    ['AUDIO', 'Pure-tone audiometry (hearing test)', 'Audiométrie tonale', 'ent', 'audiometry hearing test audiogram audiometrie audition audiogramme'],
    ['AUDSPE', 'Speech audiometry', 'Audiométrie vocale', 'ent', 'speech audiometry hearing audiometrie vocale audition'],
    ['TYMP', 'Tympanometry (eardrum test)', 'Tympanométrie (impédancemétrie)', 'ent', 'tympanometry impedance eardrum middle ear tympanometrie impedancemetrie tympan'],
    ['OAE', 'Otoacoustic emissions (newborn hearing screening)', 'Otoémissions acoustiques (dépistage auditif)', 'ent', 'oae otoacoustic newborn hearing screening otoemissions depistage auditif nouveau ne'],
    ['ABR', 'Auditory brainstem response (ABR)', 'Potentiels évoqués auditifs (PEA)', 'ent', 'abr bera auditory brainstem pea potentiels evoques auditifs'],
    ['EPIST', 'Nosebleed treatment (cautery or packing)', 'Traitement d\'épistaxis (cautérisation, méchage)', 'ent', 'nosebleed epistaxis cautery packing epistaxis cauterisation mechage saignement nez'],

    // ---- eyes
    ['REFR', 'Refraction (glasses test)', 'Réfraction (mesure de la vue)', 'eye', 'refraction glasses spectacles lunettes vue refraction'],
    ['TONO', 'Eye pressure (tonometry)', 'Tonométrie (pression de l\'œil)', 'eye', 'tonometry eye pressure glaucoma tonometrie pression oeil glaucome'],
    ['FUNDUS', 'Back of the eye (fundoscopy)', 'Fond d\'œil', 'eye', 'fundoscopy fundus retina ophthalmoscopy fond oeil retine'],
    ['SLIT', 'Slit-lamp examination', 'Examen à la lampe à fente', 'eye', 'slit lamp biomicroscopy lampe fente'],
    ['VFIELD', 'Visual field test', 'Champ visuel', 'eye', 'visual field perimetry champ visuel perimetrie'],
    ['OCT', 'Optical coherence tomography (OCT)', 'Tomographie par cohérence optique (OCT)', 'eye', 'oct retina macula tomographie coherence optique'],
    ['FBEYE', 'Foreign body removal (eye)', 'Extraction de corps étranger (œil)', 'eye', 'foreign body eye corps etranger oeil'],

    // ---- stomach and bowel
    ['GASTRO', 'Gastroscopy (upper endoscopy)', 'Fibroscopie œso-gastro-duodénale (FOGD)', 'digestive', 'gastroscopy upper endoscopy ogd egd stomach fibroscopie fogd estomac endoscopie digestive'],
    ['COLON', 'Colonoscopy', 'Coloscopie', 'digestive', 'colonoscopy colon bowel coloscopie'],
    ['RECTO', 'Rectoscopy / sigmoidoscopy', 'Rectoscopie / rectosigmoïdoscopie', 'digestive', 'rectoscopy sigmoidoscopy rectum rectoscopie rectosigmoidoscopie'],
    ['ANOSC', 'Anoscopy', 'Anuscopie', 'digestive', 'anoscopy haemorrhoids anuscopie hemorroides'],

    // ---- women
    ['COLPO', 'Colposcopy', 'Colposcopie', 'women', 'colposcopy cervix colposcopie col uterus'],
    ['VIA', 'Cervical cancer screening (VIA / VILI)', 'Dépistage du cancer du col (IVA / IVL)', 'women', 'via vili cervical screening iva ivl depistage col'],
    ['CRYO', 'Cryotherapy of the cervix', 'Cryothérapie du col', 'women', 'cryotherapy cervix cryotherapie col'],
    ['HYSTERO', 'Hysteroscopy', 'Hystéroscopie', 'women', 'hysteroscopy uterus hysteroscopie uterus'],

    // ---- bladder
    ['CYSTO', 'Cystoscopy', 'Cystoscopie', 'urology', 'cystoscopy bladder cystoscopie vessie'],
    ['URCATH', 'Urinary catheter insertion', 'Pose de sonde urinaire', 'urology', 'urinary catheter foley sonde urinaire'],

    // ---- lungs, heart and nerves
    ['SPIRO', 'Spirometry (breathing test)', 'Spirométrie (EFR)', 'lungs_nerves', 'spirometry lung function breathing efr spirometrie souffle'],
    ['BRONCHO', 'Bronchoscopy', 'Bronchoscopie (fibroscopie bronchique)', 'lungs_nerves', 'bronchoscopy bronchoscopie fibroscopie bronchique'],
    ['EEG', 'Electroencephalogram (EEG)', 'Électroencéphalogramme (EEG)', 'lungs_nerves', 'eeg brain electroencephalogram electroencephalogramme cerveau epilepsie'],
    ['EMG', 'Electromyogram (EMG)', 'Électromyogramme (EMG)', 'lungs_nerves', 'emg nerve muscle electromyogram electromyogramme nerf'],
    ['NEB', 'Nebulisation', 'Nébulisation (aérosol)', 'lungs_nerves', 'nebulisation nebulizer aerosol asthma nebulisation aerosol asthme'],

    // ---- small procedures and care
    ['SUTURE', 'Wound stitching (suture)', 'Suture de plaie', 'minor', 'suture stitches wound laceration suture plaie points'],
    ['DRESS', 'Wound dressing', 'Pansement', 'minor', 'dressing wound pansement plaie'],
    ['INCDRN', 'Abscess drainage (incision and drainage)', 'Incision et drainage d\'abcès', 'minor', 'incision drainage abscess i and d incision drainage abces'],
    ['CIRC', 'Circumcision', 'Circoncision', 'minor', 'circumcision circoncision'],
    ['CAST', 'Plaster cast', 'Plâtre (immobilisation)', 'minor', 'plaster cast pop splint platre immobilisation attelle'],
    ['NAIL', 'Ingrown toenail removal', 'Ongle incarné (exérèse)', 'minor', 'ingrown toenail nail ongle incarne'],
    ['LUMP', 'Removal of a small lump (lipoma, cyst)', 'Exérèse d\'une petite masse (lipome, kyste)', 'minor', 'lipoma cyst lump excision lipome kyste exerese'],
    ['BIOPSY', 'Biopsy (taking the sample)', 'Biopsie (prélèvement)', 'minor', 'biopsy sample tissue biopsie prelevement'],
    ['NGT', 'Nasogastric tube insertion', 'Pose de sonde nasogastrique', 'minor', 'nasogastric tube ngt sonde nasogastrique'],
    ['LP', 'Lumbar puncture', 'Ponction lombaire', 'minor', 'lumbar puncture lp spinal tap ponction lombaire'],
    ['TAP', 'Fluid tap (ascites, pleural)', 'Ponction (ascite, plèvre)', 'minor', 'paracentesis thoracentesis ascites pleural tap ponction ascite pleurale'],
    ['INJ', 'Injection (IM / IV)', 'Injection (IM / IV)', 'minor', 'injection im iv shot piqure'],
    ['DRIP', 'Drip set-up (IV line)', 'Pose de perfusion', 'minor', 'drip iv line infusion cannula perfusion catheter'],
];
