<?php

// PosInnova (safety checks): entries refused because they cannot be true (App\Utils\ClinicalChecks and others)
return [
    'date_unreadable' => 'Check :what: it is not a date.',
    'date_future' => ':what is still to come. Record it once it has happened.',
    'date_before' => ':what cannot be before :other.',
    'out_of_range' => ':what must be between :min and :max.',
    'bp_order' => 'The upper blood pressure (systolic) must be higher than the lower one (diastolic).',
    'resp_rate' => 'Breaths per minute',
    'amount_negative' => ':what cannot be below 0.',
    'mother_male' => ':name is recorded as a man. If that is wrong, correct the patient file first.',
    'mother_age' => ':name would be :age years old: a pregnancy at this age cannot be recorded. If the birth date is wrong, correct the patient file first.',

    // dates named in the messages
    'the_delivery_date' => 'The delivery date',
    'the_lmp' => 'The first day of the last period',
    'the_visit_date' => 'The visit date',
    'the_next_visit_date' => 'The next visit date',
    'the_admission_date' => 'The admission date',
    'the_date_of_death' => 'The date of death',
    'the_reception_date' => 'The date the body was received',
    'the_release_date' => 'The release date',
    'the_family_visit_date' => 'The date of the visit',
    'the_observation_time' => 'The time of the observation',
    'the_birth_date_of' => 'the birth date of :name',
    'the_lmp_lower' => 'the first day of the last period',
    'the_visit_date_lower' => 'the visit date',
    'the_death_lower' => 'the date of death',
    'the_reception_lower' => 'the date the body was received',
    'the_admission_lower' => 'the admission date',

    // delivery and antenatal care
    'baby_weight_kg' => 'The baby\'s weight is in kilograms: :weight is too heavy for a newborn (3200 g is typed 3.2).',
    'baby_weight' => 'The baby\'s weight (kg)',
    'apgar' => 'The Apgar score',
    'gestational_age' => 'The gestational age (weeks)',
    'fundal_height' => 'The fundal height (cm)',
    'fetal_heart_rate' => 'The fetal heart rate',
    'mother_weight' => 'The mother\'s weight (kg)',
    'gravida' => 'Gravida (pregnancies)',
    'para' => 'Para (births)',
    'para_above_gravida' => 'Para (births) cannot be more than gravida (pregnancies).',
    'lmp_too_old' => 'The first day of the last period is :weeks weeks ago: a pregnancy still under follow-up cannot be that long.',
    'pregnancy_not_active' => 'This pregnancy is closed (:status): no visit can be added to it.',
    'pregnancy_not_of_mother' => 'The antenatal record chosen is not an open pregnancy of this mother.',
    'delivery_type_invalid' => 'Choose the type of delivery from the list.',
    'admission_not_of_mother' => 'The admission chosen is not one of this mother.',
    'visit_not_of_patient' => 'The visit chosen is not one of this patient.',
    'doctor_not_of_business' => 'Choose a doctor of this business.',

    // morgue
    'deceased_age' => 'The age of the deceased',
    'deceased_not_of_business' => 'Choose a patient of this business.',
    'body_already_in_storage' => ':name is already in the mortuary (:ref).',

    'fee' => 'The fee',
    'expense_amount' => "The amount of an expense must be above 0.",
    'expense_future' => "The expense date is still to come. Record an expense once it is spent (a recurring expense repeats by itself).",
    'not_of_business' => "A choice in the form is not one of this business. Reload the page and choose again.",

    // PosInnova (safety checks, step 2): "this looks unusual"
    'prior_visits' => "Antenatal visits elsewhere before",
    'prior_visits_ph' => "0 if none",
    'prior_visits_help' => "Her visits here are numbered on from these (after 2 elsewhere, her first visit here is ANC3).",
    'w_prior_visits' => "She is about :weeks weeks pregnant and \"Antenatal visits elsewhere before\" is empty: her first visit here will be counted as ANC1 (a first contact) in the report. If she was seen elsewhere, go back and fill it (0 if not).",
];
