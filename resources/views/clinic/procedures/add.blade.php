@extends('layouts.app')
@section('title', __('procedures.add_title'))

{{-- PosInnova: adding a procedure to a consultation, a finished one too (App\Utils\ClinicProcedures). --}}
@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('procedures.add_title')
        <small>{{ optional($consultation->patient)->name }} · {{ $consultation->ref_no }}</small></h1>
</section>
<section class="content">
    <form method="POST" action="{{ url('consultations/'.$consultation->id.'/procedures') }}" id="pb_add_form">
        @csrf
        {{-- asked at the front desk, and nobody said whether it was done --}}
        @if ($booked->isNotEmpty())
            @include('clinic.procedures.partials.booked', ['bk_rows' => $booked, 'bk_default' => null])
        @endif
        @include('clinic.procedures.partials.box', ['pb_consultation' => $consultation, 'pb_mode' => 'add', 'pb_visit' => $visit])
        @include('clinic.partials.patient_price')
        <div style="display:flex;gap:8px;flex-wrap:wrap;margin-bottom:20px">
            <button type="submit" class="btn btn-primary" id="pb_save"><i class="fas fa-check"></i> @lang('procedures.save_bill')</button>
            <a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'show'], [$consultation->id]) }}" class="btn btn-default">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
@endsection
