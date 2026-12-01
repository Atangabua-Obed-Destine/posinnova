@extends('layouts.app')
@section('title', __('lang_v1.edit_ward'))

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.edit_ward')</h1>
    </section>

    <section class="content">
        {!! Form::open(['url' => action([\App\Http\Controllers\WardController::class, 'update'], [$ward->id]), 'method' => 'put', 'id' => 'ward_form']) !!}

        @include('ward.partials.form_fields')

        <div class="row">
            <div class="col-sm-12" style="margin-bottom: 10px;">
                <label class="checkbox-inline">
                    {!! Form::checkbox('is_active', 1, $ward->is_active) !!} @lang('lang_v1.is_active')
                </label>
            </div>
        </div>

        @if($ward->beds->count())
            @component('components.widget', ['class' => 'box-solid', 'title' => __('inpatient.bed_rate')])
                <p class="help-block">@lang('inpatient.bed_rate_help')</p>
                <div class="row">
                    @foreach($ward->beds->sortBy('bed_number', SORT_NATURAL) as $bed)
                        <div class="col-xs-6 col-sm-3">
                            <div class="form-group">
                                <label for="bed_rate_{{ $bed->id }}">{{ $bed->bed_number }}</label>
                                <input type="text" class="form-control input_number" id="bed_rate_{{ $bed->id }}" name="bed_rate[{{ $bed->id }}]" inputmode="decimal"
                                    value="{{ $bed->daily_rate !== null ? (float) $bed->daily_rate : '' }}" placeholder="{{ (float) $ward->daily_rate }}">
                            </div>
                        </div>
                    @endforeach
                </div>
            @endcomponent
        @endif

        <div class="row">
            <div class="col-md-12 text-center" style="margin-bottom:20px;">
                <button type="submit" class="tw-dw-btn tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none tw-font-bold">@lang('messages.update')</button>
                <a href="{{ action([\App\Http\Controllers\WardController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
            </div>
        </div>

        {!! Form::close() !!}
    </section>
@endsection
