{{--
    PosInnova hospital: the documents of a patient or of one source, with "Issue a document".
    $doc_source: patient | consultation | visit | admission | delivery | morgue
    $doc_ids:    the source keys (contact_id, consultation_id, visit_id, admission_id, delivery_id, morgue_record_id)
--}}
@php
    $doc_ids = array_filter($doc_ids ?? [], fn ($x) => $x !== null && $x !== '');
    $doc_q = \App\ClinicDocument::where('business_id', session('user.business_id'));
    $doc_key = ['consultation' => 'consultation_id', 'visit' => 'visit_id', 'admission' => 'admission_id', 'delivery' => 'delivery_id', 'morgue' => 'morgue_record_id'][$doc_source] ?? 'contact_id';
    if (! empty($doc_ids[$doc_key])) {
        $doc_q->where($doc_key, $doc_ids[$doc_key]);
    } elseif (! empty($doc_ids['contact_id'])) {
        $doc_q->where('contact_id', $doc_ids['contact_id']);
    } else {
        $doc_q->whereRaw('1 = 0');
    }
    if (! \App\Utils\Registers::may('injury')) {
        $doc_q->whereNotIn('type', \App\Utils\ClinicDocuments::OWN_FORM); // what was done to somebody is not for everybody who sees the patients
    }
    $doc_rows = $doc_q->orderBy('id', 'desc')->get();
    $doc_types = \App\Utils\ClinicDocuments::typesFor($doc_source);
    $doc_can_issue = auth()->user()->can('clinic_document.issue');
    // PosInnova: patients sent to another hospital (App\Utils\HospitalReferrals)
    $doc_send = $doc_can_issue && in_array('referral', $doc_types, true) && \App\Utils\HospitalReferrals::ready();
    $doc_sent = \App\Utils\HospitalReferrals::ready() && $doc_rows->isNotEmpty() ? \App\HospitalReferral::whereIn('document_id', $doc_rows->where('type', 'referral')->pluck('id'))->with('appointment')->get()->keyBy('document_id') : collect();
@endphp
<div class="hdoc-box" id="hdoc_box">
    <div class="hdoc-head">
        <h4>@lang('hdocs.documents')</h4>
        @if($doc_can_issue)
            <div class="dropdown hdoc-issue">
                <button type="button" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline dropdown-toggle" data-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <i class="fas fa-file-medical" aria-hidden="true"></i> @lang('hdocs.issue') <span class="caret"></span>
                </button>
                <ul class="dropdown-menu dropdown-menu-right">
                    @if($doc_send)<li><a href="{{ url('referrals/new') }}?{{ http_build_query($doc_ids) }}" id="doc_send"><b>{{ __('refer.send') }}</b></a></li>@endif
                    @foreach($doc_types as $dt)
                        <li><a href="{{ action([\App\Http\Controllers\ClinicDocumentController::class, 'create']) }}?{{ http_build_query(['type' => $dt] + $doc_ids) }}" data-doc-type="{{ $dt }}">{{ __('hdocs.t_' . $dt) }}</a></li>
                    @endforeach
                </ul>
            </div>
        @endif
    </div>
    @if($doc_rows->isEmpty())
        <p class="text-muted" style="margin:4px 0 0">@lang('hdocs.none')</p>
    @else
        <ul class="hdoc-list">
            @foreach($doc_rows as $dr)
                <li class="{{ $dr->voided_at ? 'hdoc-void' : '' }}">
                    <a href="{{ action([\App\Http\Controllers\ClinicDocumentController::class, 'show'], [$dr->id]) }}" target="_blank">{{ $dr->number }}</a>
                    · {{ __('hdocs.t_' . $dr->type) }}
                    · <small>{{ optional($dr->issued_at)->format('d/m/Y') }} · {{ optional(\App\User::find($dr->issued_by))->user_full_name }}</small>
                    @if($sr = $doc_sent[$dr->id] ?? null) · <a href="{{ url('referrals/' . $sr->id) }}">{{ $sr->to_name }}: <b>{{ __('refer.st_' . \App\Utils\HospitalReferrals::state($sr)) }}</b></a>@endif
                    @if($dr->voided_at) <span class="label label-danger">@lang('hdocs.voided')</span>@endif
                </li>
            @endforeach
        </ul>
    @endif
</div>
<style>
    .hdoc-box { border: 1px solid #e5e7eb; border-radius: 12px; padding: 10px 12px; margin: 12px 0; background: #fff; }
    .hdoc-head { display: flex; align-items: center; justify-content: space-between; gap: 10px; }
    .hdoc-head h4 { margin: 0; font-size: 15px; font-weight: 700; }
    .hdoc-list { list-style: none; padding: 0; margin: 6px 0 0; }
    .hdoc-list li { padding: 5px 0; border-bottom: 1px solid #f3f4f6; }
    .hdoc-void a { text-decoration: line-through; }
</style>
