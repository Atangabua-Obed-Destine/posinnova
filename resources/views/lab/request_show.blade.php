@extends('layouts.app')
@section('title', __('lang_v1.view_lab_request'))

@php
    $lr = $lab_request;
    $pd = optional($lr->patient)->patientDetails;
    $flag_labels = ['normal' => 'label-success', 'high' => 'label-warning', 'low' => 'label-info', 'critical' => 'label-danger'];
@endphp

@section('content')
<section class="content">

    {{-- PosInnova: is the fee paid? (and who chose to go on before it was) --}}
    @include('clinic.partials.request_payment', ['pay' => $pay, 'req' => $lr, 'ack' => false])

    <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-gray-200 tw-p-4 sm:tw-p-5 tw-mb-4">
        <div class="tw-flex tw-flex-wrap tw-items-center tw-justify-between tw-gap-4">
            <div>
                <p class="tw-text-xl tw-font-semibold tw-text-gray-900 tw-mb-1">{{ optional($lr->patient)->name }}
                    <small class="tw-text-gray-500">{{ optional($pd)->file_number ? '· ' . $pd->file_number : '' }}</small>
                </p>
                <p class="tw-text-sm tw-text-gray-500 tw-mb-0">
                    <span class="label label-info">{{ $lr->ref_no }}</span>
                    @lang('lang_v1.requested_by'): {{ optional($lr->requestedBy)->user_full_name ?? '-' }} ·
                    {{ @format_datetime($lr->requested_at) }}
                </p>
            </div>
            <div class="tw-flex tw-items-center tw-gap-2">
                @if(in_array($lr->status, ['pending','sample_collected','processing','resulted']) && auth()->user()->can('lab_result.enter'))
                    <a href="{{ action([\App\Http\Controllers\LabRequestController::class, 'enterResult'], [$lr->id]) }}"
                        class="tw-dw-btn tw-dw-btn-sm tw-bg-gradient-to-r tw-from-indigo-600 tw-to-blue-500 tw-text-white tw-border-none">
                        <i class="fas fa-vial"></i> @lang('lang_v1.enter_results')
                    </a>
                @endif
                @if($lr->status == 'resulted' && auth()->user()->can('lab_result.validate'))
                    <form method="POST" action="{{ action([\App\Http\Controllers\LabRequestController::class, 'validateResult'], [$lr->id]) }}" style="display:inline;">
                        @csrf
                        <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-bg-green-600 tw-text-white tw-border-none">
                            <i class="fas fa-check-double"></i> @lang('lang_v1.validate_result')
                        </button>
                    </form>
                @endif
                @if(in_array($lr->status, ['resulted','validated']))
                    <a href="{{ action([\App\Http\Controllers\LabRequestController::class, 'print'], [$lr->id]) }}" target="_blank"
                        class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                        <i class="fas fa-print"></i> @lang('lang_v1.print_result')
                    </a>
                @endif
                <a href="{{ action([\App\Http\Controllers\LabRequestController::class, 'index']) }}" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">
                    <i class="fa fa-arrow-left"></i> @lang('messages.back')
                </a>
            </div>
        </div>
        <div class="tw-mt-2">
            <span class="label {{ ['pending'=>'label-default','sample_collected'=>'label-info','processing'=>'label-warning','resulted'=>'label-primary','validated'=>'label-success'][$lr->status] ?? 'label-default' }}">
                {{ __('lang_v1.lab_status_' . $lr->status) }}
            </span>
            @if($lr->validatedBy)
                <small class="text-muted">· @lang('lang_v1.validated_by'): {{ $lr->validatedBy->user_full_name }}</small>
            @endif
        </div>
        @if($lr->clinical_notes)
            <p class="tw-mt-2 tw-text-sm tw-text-gray-600" style="white-space:pre-line;"><strong>@lang('lang_v1.clinical_notes'):</strong> {{ $lr->clinical_notes }}</p>
        @endif
    </div>

    @component('components.widget', ['class' => 'box-primary', 'title' => __('lang_v1.test_results')])
        <div class="table-responsive">
            <table class="table table-bordered table-striped">
                <thead>
                    <tr>
                        <th>@lang('lang_v1.test_name')</th>
                        <th>@lang('lang_v1.result')</th>
                        <th>@lang('lang_v1.normal_range')</th>
                        <th>@lang('lang_v1.unit')</th>
                        <th>@lang('lang_v1.flag')</th>
                        <th>@lang('lang_v1.notes')</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        // PosInnova: a blood count shows its values one by one (BloodCount)
                        $fbc_rows = \App\Utils\BloodCount::valuesFor($lr->lines->pluck('id'));
                        // (a result typed as text before the test was value by value keeps the ordinary correction)
                        $fbc_lines = $lr->lines->filter(fn ($l) => \App\Utils\BloodCount::isLine($l) && (! empty($fbc_rows[$l->id]) || $l->result_value === null));
                    @endphp
                    @foreach($lr->lines as $line)
                        <tr>
                            <td>{{ $line->test_name }}</td>
                            @if (! empty($fbc_rows[$line->id]))
                            <td colspan="3">
                                @if (in_array(\App\Utils\BloodCount::panelOfLine($line), \App\Utils\BloodCount::SINGLES, true))<strong>{{ $line->result_value }}</strong> · @endif
                                <a href="#fbc_res_{{ $line->id }}"><i class="fas fa-arrow-down"></i> @lang('bloodcount.see_below')</a>
                                @if (($amendments ?? collect())->where('lab_request_line_id', $line->id)->count())
                                    <span class="label label-warning">@lang('clinic.amended')</span>
                                @endif
                            </td>
                            @else
                            <td>
                                <strong style="white-space:pre-line;">{{ $line->result_value ?: '-' }}</strong>
                                @if (($amendments ?? collect())->where('lab_request_line_id', $line->id)->count())
                                    <span class="label label-warning">@lang('clinic.amended')</span>
                                @endif
                            </td>
                            <td>{{ $line->normal_range ?: '-' }}</td>
                            <td>{{ $line->unit ?: '-' }}</td>
                            @endif
                            <td>
                                @if($line->result_flag)
                                    <span class="label {{ $flag_labels[$line->result_flag] ?? 'label-default' }}">{{ __('lang_v1.lab_flag_' . $line->result_flag) }}</span>
                                @else
                                    -
                                @endif
                            </td>
                            <td style="white-space:pre-line;">{{ $line->result_notes ?: '-' }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <th colspan="5" class="text-right">@lang('lang_v1.total_fee')</th>
                        <th><span class="display_currency" data-currency_symbol="true">{{ $lr->total_fee }}</span></th>
                    </tr>
                </tfoot>
            </table>
        </div>
        {{-- PosInnova: each blood count in full width under the table (readable on a phone) --}}
        @foreach ($lr->lines as $line)
            @if (! empty($fbc_rows[$line->id]))
                <div class="fbc-res" id="fbc_res_{{ $line->id }}">
                    <h4 class="fbc-res-h">{{ $line->test_name }}
                        @if ($line->result_flag)<span class="label {{ $flag_labels[$line->result_flag] ?? 'label-default' }}">{{ __('lang_v1.lab_flag_' . $line->result_flag) }}</span>@endif
                    </h4>
                    @php [$fbc_tk, $fbc_tp, $fbc_tl] = \App\Utils\BloodCount::trendFor($lr->contact_id, \App\Utils\BloodCount::panelOfLine($line)); @endphp
                    @include('lab.partials.fbc_table', ['rows' => $fbc_rows[$line->id], 'before' => \App\Utils\BloodCount::before($lr->contact_id, $line->id, \App\Utils\BloodCount::panelOfLine($line) ?? 'fbc'), 'trend' => $fbc_tp, 'trend_key' => $fbc_tk, 'trend_lim' => $fbc_tl])
                    @if ($line->result_notes)<p style="white-space:pre-line;margin:6px 0 0;"><strong>@lang('lang_v1.notes'):</strong> {{ $line->result_notes }}</p>@endif
                </div>
            @endif
        @endforeach
    @endcomponent

    @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.att_title')])
        @include('clinic.partials.attachments', ['type' => 'lab_request', 'owner' => $lr])
    @endcomponent

    {{-- PosInnova: a validated result is locked; corrections are amendments
         that keep the original value, the reason, who and when. --}}
    @if ($lr->status === 'validated')
        <div class="callout callout-info" style="margin-bottom:15px;">
            <i class="fas fa-lock"></i> @lang('clinic.result_locked')
        </div>
        @if (auth()->user()->can('lab_result.amend'))
            {{-- PosInnova: a blood count is corrected value by value --}}
            @foreach ($fbc_lines as $line)
                @php
                    $mine = (int) old('line_id') === $line->id && is_array(old('amend_p'));
                    $fbc_vals = $mine ? old('amend_p') : collect($fbc_rows[$line->id] ?? [])->map(fn ($r, $k) => \App\Utils\BloodCount::fmt($r->value, \App\Utils\BloodCount::decFor($k, $r->unit)))->all();
                    $fbc_p = \App\Utils\BloodCount::panelOfLine($line);
                    $fbc_at = \App\Utils\BloodCount::amendTitle($fbc_p);
                @endphp
                @component('components.widget', ['class' => 'box-solid', 'title' => $fbc_at . ' · ' . $line->test_name])
                    <details class="fbc-amend" @if ($mine) open @endif>
                        <summary class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline"><i class="fas fa-pen"></i> {{ $fbc_at }}</summary>
                        {!! Form::open(['url' => action([\App\Http\Controllers\LabRequestController::class, 'amendResult'], [$lr->id]), 'method' => 'post', 'id' => 'amend_form_' . $line->id, 'style' => 'margin-top:10px;']) !!}
                        <input type="hidden" name="line_id" value="{{ $line->id }}">
                        <p class="help-block">@lang('bloodcount.amend_hint')</p>
                        @include('lab.partials.fbc_entry', ['id' => 'fbca_' . $line->id, 'line' => $line, 'pd' => optional($lr->patient)->patientDetails, 'contact_id' => $lr->contact_id,
                            'name' => 'amend_p', 'values' => $fbc_vals, 'notes' => null])
                        <div class="form-group" style="margin-top:10px;max-width:520px;">
                            <label for="amend_reason_{{ $line->id }}">{{ __('clinic.amend_reason') }}:*</label>
                            <input type="text" name="reason" id="amend_reason_{{ $line->id }}" class="form-control" required maxlength="500" value="{{ $mine ? old('reason') : '' }}">
                        </div>
                        <button type="submit" class="btn btn-warning btn-sm"><i class="fas fa-check"></i> @lang('clinic.amend_save')</button>
                        {!! Form::close() !!}
                    </details>
                @endcomponent
            @endforeach
            @if ($lr->lines->count() > $fbc_lines->count())
            @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.amend_result')])
                {!! Form::open(['url' => action([\App\Http\Controllers\LabRequestController::class, 'amendResult'], [$lr->id]), 'method' => 'post', 'id' => 'lab_amend_form']) !!}
                <div class="row">
                    <div class="col-md-3">
                        <div class="form-group">
                            {!! Form::label('line_id', __('clinic.amend_test') . ':*') !!}
                            {!! Form::select('line_id', $lr->lines->diffKeys($fbc_lines)->pluck('test_name', 'id'), null, ['class' => 'form-control', 'required']) !!}
                        </div>
                    </div>
                    <div class="col-md-3">
                        <div class="form-group">
                            {!! Form::label('new_value', __('clinic.amend_new_value') . ':*') !!}
                            {!! Form::textarea('new_value', null, ['class' => 'form-control pi-points', 'required', 'maxlength' => 5000, 'rows' => 2]) !!}
                        </div>
                    </div>
                    <div class="col-md-2">
                        <div class="form-group">
                            {!! Form::label('new_flag', __('clinic.amend_new_flag') . ':') !!}
                            {!! Form::select('new_flag', ['' => '-', 'normal' => __('lang_v1.lab_flag_normal'), 'high' => __('lang_v1.lab_flag_high'), 'low' => __('lang_v1.lab_flag_low'), 'critical' => __('lang_v1.lab_flag_critical')], null, ['class' => 'form-control']) !!}
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="form-group">
                            {!! Form::label('reason', __('clinic.amend_reason') . ':*') !!}
                            {!! Form::text('reason', null, ['class' => 'form-control', 'required']) !!}
                        </div>
                    </div>
                </div>
                <button type="submit" class="tw-dw-btn tw-dw-btn-sm tw-dw-btn-outline">@lang('clinic.amend_save')</button>
                {!! Form::close() !!}
            @endcomponent
            @endif
        @endif
    @endif

    @if (($amendments ?? collect())->count())
        @component('components.widget', ['class' => 'box-solid', 'title' => __('clinic.amendments')])
            <ul class="list-unstyled" style="margin:0;">
                @foreach ($amendments as $am)
                    <li style="padding:6px 0; border-bottom:1px solid #eee;">
                        <strong style="white-space:pre-line;">{{ __('clinic.amended_from_to', ['test' => $am->test_name, 'from' => (\App\Utils\BloodCount::changes($am->old_value, $am->new_value) ?? [$am->old_value ?? '-'])[0], 'to' => (\App\Utils\BloodCount::changes($am->old_value, $am->new_value) ?? [null, $am->new_value])[1]]) }}</strong>
                        <span class="text-muted">· {{ __('clinic.amended_by_on', ['user' => $am->amended_by_name ?: '-', 'date' => app(\App\Utils\Util::class)->format_date($am->created_at, true)]) }}</span>
                        <br>{{ $am->reason }}
                    </li>
                @endforeach
            </ul>
        @endcomponent
    @endif

</section>
@include('clinic.partials.points_js')
@endsection
