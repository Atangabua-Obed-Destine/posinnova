@extends('layouts.app')
@section('title', __('lang_v1.record_delivery'))

@section('content')
    <section class="content-header">
        <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('lang_v1.record_delivery')</h1>
    </section>

    <section class="content">
        {!! Form::open(['url' => action([\App\Http\Controllers\DeliveryController::class, 'store']), 'method' => 'post', 'id' => 'delivery_form']) !!}
        @if($antenatal_record) {!! Form::hidden('antenatal_record_id', $antenatal_record->id) !!} @endif
        {{-- PosInnova: from the labour ward, the birth closes the labour watch (App\Utils\Partograph) --}}
        @if(! empty($labour_watch))
            {!! Form::hidden('labour_watch_id', $labour_watch->id) !!}
            <p class="alert alert-info" id="delivery_from_labour"><i class="fa fa-baby"></i> {{ __('labour.from_watch', ['ref' => $labour_watch->ref_no]) }}</p>
        @endif

        @include('maternity.caesarean.on_birth_form')

        @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.delivery_details')])
            <div class="row">
                <div class="col-sm-6">
                    <div class="form-group">
                        {!! Form::label('mother_contact_id', __('lang_v1.mother') . ':*') !!}
                        <select name="mother_contact_id" id="delivery_mother_id" class="form-control" required style="width:100%;">
                            @if($mother)
                                <option value="{{ $mother->id }}" selected>
                                    {{ $mother->name }}
                                    @if(optional($mother->patientDetails)->file_number)({{ $mother->patientDetails->file_number }})@endif
                                </option>
                            @endif
                        </select>
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('delivery_date', __('lang_v1.delivery_date') . ':*') !!}
                        @if (! empty($cs) && $cs->status === 'completed')
                            {{-- PosInnova: written after the caesarean: the minute is asked, never guessed --}}
                            {!! Form::input('datetime-local', 'delivery_date', null, ['class' => 'form-control', 'required']) !!}
                            <p class="help-block">@lang('caesar.form_time')</p>
                        @else
                        {!! Form::text('delivery_date', \Carbon::now()->format('Y-m-d H:i'), ['class' => 'form-control', 'required']) !!}
                        @endif
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('delivery_type', __('lang_v1.delivery_type') . ':*') !!}
                        {!! Form::select('delivery_type', ! empty($cs) ? ['cs' => __('lang_v1.delivery_type_cs')] : ['normal' => __('lang_v1.delivery_type_normal'), 'cs' => __('lang_v1.delivery_type_cs'), 'forceps' => __('lang_v1.delivery_type_forceps'), 'vacuum' => __('lang_v1.delivery_type_vacuum'), 'breech' => __('lang_v1.delivery_type_breech')], ! empty($cs) ? 'cs' : 'normal', ['class' => 'form-control select2', 'required']) !!}
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('fee', __('lang_v1.delivery_fee') . ':') !!}
                        {!! Form::text('fee', $default_fee, ['class' => 'form-control input_number']) !!}
                    </div>
                </div>
                <div class="col-sm-12">
                    <div class="form-group">
                        {!! Form::label('complications', __('lang_v1.complications') . ':') !!}
                        {!! Form::textarea('complications', null, ['class' => 'form-control pi-points', 'rows' => 2, 'maxlength' => 5000]) !!}
                    </div>
                </div>
                {{-- the delivery notes were accepted by the server but had no field --}}
                <div class="col-sm-12">
                    <div class="form-group">
                        {!! Form::label('notes', __('lang_v1.notes') . ':') !!}
                        {!! Form::textarea('notes', null, ['class' => 'form-control pi-points', 'rows' => 2, 'maxlength' => 5000, 'id' => 'delivery_notes']) !!}
                    </div>
                </div>
            </div>
        @endcomponent

        @component('components.widget', ['class' => 'box-solid', 'title' => __('lang_v1.baby_details')])
            <div class="row">
                {{-- PosInnova: the Ministry's report counts live births and stillbirths (fresh / macerated) apart --}}
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('baby_outcome', __('lang_v1.baby_outcome') . ':') !!}
                        {!! Form::select('baby_outcome', ['alive' => __('lang_v1.baby_outcome_alive'), 'stillbirth_fresh' => __('lang_v1.baby_outcome_stillbirth_fresh'), 'stillbirth_macerated' => __('lang_v1.baby_outcome_stillbirth_macerated')], 'alive', ['class' => 'form-control', 'id' => 'baby_outcome']) !!}
                    </div>
                </div>
                <div class="col-sm-3">
                    <div class="form-group">
                        {!! Form::label('baby_sex', __('lang_v1.baby_sex') . ':') !!}
                        {!! Form::select('baby_sex', ['Unknown' => __('lang_v1.unknown'), 'M' => __('lang_v1.male'), 'F' => __('lang_v1.female')], 'Unknown', ['class' => 'form-control']) !!}
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="form-group">
                        {!! Form::label('baby_weight', __('lang_v1.baby_weight') . ' (kg):') !!}
                        {!! Form::number('baby_weight', null, ['class' => 'form-control', 'step' => '0.01', 'min' => 0]) !!}
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="form-group">
                        {!! Form::label('apgar_1min', __('lang_v1.apgar_1min') . ':') !!}
                        {!! Form::number('apgar_1min', null, ['class' => 'form-control', 'min' => 0, 'max' => 10]) !!}
                    </div>
                </div>
                <div class="col-sm-2">
                    <div class="form-group">
                        {!! Form::label('apgar_5min', __('lang_v1.apgar_5min') . ':') !!}
                        {!! Form::number('apgar_5min', null, ['class' => 'form-control', 'min' => 0, 'max' => 10]) !!}
                    </div>
                </div>

                <div class="clearfix"></div>

                <div class="col-sm-12">
                    <div class="checkbox">
                        <label><input type="checkbox" name="register_baby" value="1" checked id="register_baby"> <strong>@lang('lang_v1.register_baby_as_patient')</strong></label>
                        <p class="help-block">@lang('lang_v1.register_baby_note')</p>
                    </div>
                </div>
                <div class="col-sm-6 baby_name_field">
                    <div class="form-group">
                        {!! Form::label('baby_name', __('lang_v1.baby_name') . ':') !!}
                        {!! Form::text('baby_name', null, ['class' => 'form-control', 'placeholder' => __('lang_v1.baby_name_placeholder')]) !!}
                    </div>
                </div>
            </div>
        @endcomponent

        {{-- PosInnova: the minutes after the birth: a baby who needed help to breathe (App\Utils\NewbornResus), the medicine
             against bleeding (oxytocin within a minute) and what was taken for it from the labour ward's cupboard --}}
        @include('maternity.partials.after_birth')

        <div class="row">
            <div class="col-md-12 text-center" style="margin-bottom:20px;">
                <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none tw-font-bold">@lang('lang_v1.record_delivery')</button>
                <a href="{{ action([\App\Http\Controllers\DeliveryController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-outline">@lang('messages.cancel')</a>
            </div>
        </div>

        {!! Form::close() !!}
    </section>
@include('clinic.partials.points_js')
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    @if(!$mother)
    $('#delivery_mother_id').select2({
        ajax: {
            url: '{{ route('patients.search') }}', dataType: 'json', delay: 250,
            data: function (params) { return { q: params.term }; },
            processResults: function (data) { return { results: data.results }; },
        },
        minimumInputLength: 1, placeholder: '{{ __('lang_v1.search_patient') }}', width: '100%',
    });
    @endif

    $('#register_baby').on('change', function () {
        $('.baby_name_field').toggle($(this).is(':checked'));
    });
    // the medicine after the birth: its item in the cupboard gets 1
    $('input[name=uterotonic]').on('change', function () {
        var want = { oxytocin: /oxytoc|syntocinon/i, misoprostol: /misopro|cytotec/i, ergometrine: /ergom|methergin/i, carbetocin: /carbetocin/i }[this.value];
        $('#del_cupboard tr[data-utero]').each(function () {
            var inp = $(this).find('input[type=number]'); if (inp.prop('disabled')) { return; }
            var hit = want && want.test($(this).find('td').first().text());
            if (hit && !inp.val()) { inp.val(1); } else if (!hit && inp.val() === '1' && inp.data('auto')) { inp.val(''); }
            inp.data('auto', hit);
        });
        $('#del_ut_min_box').toggle(this.value !== 'none');
    });
    // a stillborn baby is not registered as a patient and has no Apgar score
    $('#baby_outcome').on('change', function () {
        var alive = $(this).val() === 'alive';
        $('#register_baby').prop('checked', alive).prop('disabled', !alive).trigger('change');
        var apgar = $('input[name=apgar_1min], input[name=apgar_5min]').prop('disabled', !alive);
        if (!alive) { apgar.val(''); }
    });
});
</script>
@endsection
