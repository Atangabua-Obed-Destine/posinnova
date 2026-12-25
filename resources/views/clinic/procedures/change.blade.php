@extends('layouts.app')
@php $pc_only = $visit->procedureOnly(); @endphp
@section('title', $pc_only ? __('procedures.c_more_title') : __('procedures.c_title'))

{{--
    PosInnova: a check-in changed to "procedure only" while the patient waits (VisitProcedureController::change): the unpaid
    consultation fee comes off, the procedures ticked go on the bill. Already "procedure only": more procedures are added.
--}}
@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $pc_only ? __('procedures.c_more_title') : __('procedures.c_title') }}</h1>
    @if (! $pc_only)<p class="text-muted" style="margin:4px 0 0">@lang('procedures.c_intro')</p>@endif
</section>
<section class="content" id="pc_page">
    @include('clinic.procedures.partials.who')
    @if ($fee)
        <div class="vp-note {{ $fee['kept'] ? 'is-kept' : 'is-off' }}" id="vp_fee">
            <i class="fas {{ $fee['kept'] ? 'fa-info-circle' : 'fa-check-circle' }}" aria-hidden="true"></i>
            {{ $fee['kept'] ? __('procedures.v_fee_kept', ['amount' => app(\App\Utils\Util::class)->num_f($fee['amount'], true), 'why' => $fee['kept']])
                : __('procedures.v_fee_off', ['amount' => app(\App\Utils\Util::class)->num_f($fee['amount'], true)]) }}
        </div>
    @endif
    @php $pc_list = \App\Utils\ClinicProcedures::offered((int) $visit->business_id); @endphp
    <form method="POST" action="{{ url('visits/'.$visit->id.'/procedure-only') }}" id="pc_form">
        @csrf
        <input type="hidden" name="vp_token" value="{{ old('vp_token') ?: \Illuminate\Support\Str::random(40) }}">
        @component('components.widget', ['class' => 'box-solid', 'title' => __('procedures.ci_which')])
            @if ($pc_list->isEmpty())
                <p class="text-muted" id="pc_none">@lang(\App\Utils\ClinicProcedures::canManage() ? 'procedures.none_manager' : 'procedures.none_doctor')</p>
            @else
                @if (! $pc_only)<p class="text-muted">@lang('procedures.ci_which_hint')</p>@endif
                @include('clinic.procedures.partials.pick', ['pk_list' => $pc_list, 'pk_have' => $booked->pluck('clinic_procedure_id')->map(fn ($x) => (int) $x)->all(),
                    'pk_paid' => \App\Utils\ClinicProcedures::paidWaiting((int) $visit->business_id, (int) $visit->contact_id, (int) $visit->id)->pluck('clinic_procedure_id')->map(fn ($x) => (int) $x)->unique()->values()->all()])
                {{-- what the doctor wrote on the page before goes along --}}
                @foreach ((array) old('proc_new_findings', []) as $fid => $text)
                    @if (is_string($text) && trim($text) !== '')<input type="hidden" name="proc_new_findings[{{ (int) $fid }}]" value="{{ $text }}">@endif
                @endforeach
            @endif
        @endcomponent
        @include('clinic.partials.patient_price')
        <div class="vp-acts">
            <button type="submit" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold" id="pc_save"><i class="fas fa-check"></i> {{ $pc_only ? __('procedures.c_save_more') : __('procedures.c_save') }}</button>
            <a href="{{ auth()->user()->can('visit.view') ? url('visits/'.$visit->id) : url('clinic/queue') }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
@include('clinic.procedures.partials.page_css')
@endsection

@section('javascript')
<script>
(function () {
    var f = document.getElementById('pc_form'), b = document.getElementById('pc_save');
    f.addEventListener('submit', function () { setTimeout(function () { b.disabled = true; }, 0); });
    window.addEventListener('pageshow', function () { b.disabled = false; });
})();
</script>
@endsection
