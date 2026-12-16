{{--
    PosInnova: a patient's allergies on any page where medicines are given: the stay, the theatre, the dispensary.
    $contact (Contact with patientDetails). Same box and same rules as the consultation.
--}}
@if (! empty($contact) && \App\Utils\ClinicAllergies::mayRecord(auth()->user())) {{-- those who care for the patient, not the cashier --}}
    @php $alg_sum = \App\Utils\ClinicAllergies::summary($contact->patientDetails); @endphp
    @include('consultation.partials.allergy_box', ['allergy' => $alg_sum, 'allergy_rules' => \App\Utils\ClinicAllergies::rulesFromText($alg_sum['text']), 'patient' => $contact])
@endif
