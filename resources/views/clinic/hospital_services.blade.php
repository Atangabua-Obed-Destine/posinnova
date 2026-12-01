@extends('layouts.app')
@section('title', __('inpatient.services_title'))

@php
    $cats = ['nursing' => __('inpatient.svc_cat_nursing'), 'procedure' => __('inpatient.svc_cat_procedure'), 'other' => __('inpatient.svc_cat_other')];
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('inpatient.services_title')</h1>
    <p class="tw-text-gray-600 tw-mt-1">@lang('inpatient.services_help')</p>
</section>

<section class="content">
    @component('components.widget', ['class' => 'box-solid', 'title' => __('inpatient.svc_add')])
        <form method="POST" action="{{ action([\App\Http\Controllers\HospitalServiceController::class, 'store']) }}" class="hs-row" id="hs_add_form" data-record-confirm="default">
            @csrf
            <div class="form-group hs-name">
                <label for="hs_name">@lang('inpatient.svc_name')</label>
                <input type="text" class="form-control" id="hs_name" name="name" required maxlength="191" data-confirm-label="@lang('inpatient.svc_name')">
            </div>
            <div class="form-group">
                <label for="hs_cat">@lang('inpatient.svc_category')</label>
                <select class="form-control" id="hs_cat" name="category">
                    @foreach($cats as $k => $v)<option value="{{ $k }}">{{ $v }}</option>@endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="hs_price">@lang('inpatient.svc_price')</label>
                <input type="text" class="form-control input_number" id="hs_price" name="price" required inputmode="decimal" data-confirm-amount>
            </div>
            <div class="form-group hs-btn">
                <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none">@lang('messages.add')</button>
            </div>
        </form>
    @endcomponent

    @component('components.widget', ['class' => 'box-solid'])
        @forelse($services as $s)
            <form method="POST" action="{{ action([\App\Http\Controllers\HospitalServiceController::class, 'update'], [$s->id]) }}" class="hs-row hs-item {{ $s->is_active ? '' : 'hs-off' }}">
                @csrf
                @method('PUT')
                <div class="form-group hs-name">
                    <label for="hs_name_{{ $s->id }}" class="sr-only">@lang('inpatient.svc_name')</label>
                    <input type="text" class="form-control" id="hs_name_{{ $s->id }}" name="name" value="{{ $s->name }}" required maxlength="191">
                </div>
                <div class="form-group">
                    <label for="hs_cat_{{ $s->id }}" class="sr-only">@lang('inpatient.svc_category')</label>
                    <select class="form-control" id="hs_cat_{{ $s->id }}" name="category">
                        @foreach($cats as $k => $v)<option value="{{ $k }}" @if($s->category === $k) selected @endif>{{ $v }}</option>@endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="hs_price_{{ $s->id }}" class="sr-only">@lang('inpatient.svc_price')</label>
                    <input type="text" class="form-control input_number" id="hs_price_{{ $s->id }}" name="price" value="{{ (float) $s->price }}" required inputmode="decimal">
                </div>
                <div class="form-group hs-check">
                    <label><input type="checkbox" name="is_active" value="1" @if($s->is_active) checked @endif> @lang('inpatient.svc_active')</label>
                </div>
                <div class="form-group hs-btn">
                    <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">@lang('messages.save')</button>
                </div>
            </form>
        @empty
            <p class="text-muted">@lang('inpatient.svc_none')</p>
        @endforelse
    @endcomponent
</section>
<style>
    .hs-row { display: flex; flex-wrap: wrap; gap: 10px; align-items: flex-end; }
    .hs-row .form-group { margin-bottom: 8px; min-width: 140px; }
    .hs-row .hs-name { flex: 1 1 240px; }
    .hs-row .hs-check label { display: flex; align-items: center; gap: 6px; min-height: 36px; margin: 0; }
    .hs-row .hs-btn .tw-dw-btn { min-height: 36px; }
    .hs-item { border-bottom: 1px solid #f0f0f0; padding: 6px 0; }
    .hs-off { opacity: .6; }
</style>
@endsection
