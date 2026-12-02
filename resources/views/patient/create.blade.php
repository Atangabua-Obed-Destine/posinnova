@extends('layouts.app')
@section('title', __('lang_v1.add_patient'))

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.add_patient')
            <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">
                @lang('lang_v1.file_number'): <strong>{{ $next_file_number }}</strong>
            </small>
        </h1>
    </section>

    <section class="content">
        {!! Form::open(['url' => action([\App\Http\Controllers\PatientController::class, 'store']), 'method' => 'post', 'id' => 'patient_add_form']) !!}

        {{-- PosInnova: this person may already have a file (PatientController::possibleDuplicates) --}}
        @if (session('dup_matches'))
            <div class="alert alert-warning" id="dup_box" role="alert" style="font-size:15px">
                <strong><i class="fas fa-user-friends" aria-hidden="true"></i> @lang('clinic.dup_title')</strong>
                <ul style="margin:8px 0">
                    @foreach (session('dup_matches') as $m)
                        <li><a href="{{ action([\App\Http\Controllers\PatientController::class, 'show'], [$m['id']]) }}" target="_blank" style="font-weight:700">{{ $m['name'] }}</a>
                            · {{ $m['file'] }} · {{ $m['mobile'] }}@if ($m['dob']) · {{ $m['dob'] }}@endif</li>
                    @endforeach
                </ul>
                <p style="margin:0 0 6px">@lang('clinic.dup_help')</p>
                <label style="display:flex;align-items:center;gap:8px;margin:0;font-weight:700">
                    <input type="checkbox" name="not_duplicate" value="1" id="not_duplicate" style="width:20px;height:20px;margin:0"> @lang('clinic.dup_confirm')
                </label>
            </div>
        @endif
        @include('patient.partials.form_fields')

        <div class="row">
            <div class="col-md-12 text-center" style="margin-bottom: 20px;">
                <button type="submit" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold">
                    @lang('messages.save')
                </button>
                <a href="{{ action([\App\Http\Controllers\PatientController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-outline">
                    @lang('messages.cancel')
                </a>
            </div>
        </div>

        {!! Form::close() !!}
    </section>
@endsection
