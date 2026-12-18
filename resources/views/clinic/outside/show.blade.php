@extends('layouts.app')
@section('title', $t->name)

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $t->name }}
        <small>@lang('outside.kind_'.$t->kind) · @lang('outside.done_elsewhere')</small>
    </h1>
</section>
<section class="content" id="out_show">
    <div class="row">
        <div class="col-md-5">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('outside.request')])
                <table class="table table-condensed" style="margin:0">
                    <tr><th>@lang('outside.col_patient')</th><td>
                        <a href="{{ action([\App\Http\Controllers\PatientController::class, 'show'], [$t->contact_id]) }}">{{ optional($t->patient)->name }}</a>
                        @if(optional(optional($t->patient)->patientDetails)->file_number) <span class="label label-info">{{ $t->patient->patientDetails->file_number }}</span>@endif</td></tr>
                    <tr><th>@lang('outside.slip_no')</th><td>{{ $t->slip_no }}
                        <a href="{{ url('clinic/outside-tests/'.$t->id.'/slip') }}" target="_blank" class="btn btn-xs btn-default"><i class="fas fa-print"></i> @lang('outside.print_slip')</a></td></tr>
                    <tr><th>@lang('outside.col_asked')</th><td>{{ $t->requested_at->format('d/m/Y H:i') }} · {{ optional($t->requestedBy)->user_full_name }}</td></tr>
                    <tr><th>@lang('outside.col_sent_to')</th><td>{{ $t->sentTo() ?: '—' }}@if($t->partner && $t->partner->phone) · {{ $t->partner->phone }}@endif</td></tr>
                    @if($t->clinical_notes)<tr><th>@lang('outside.notes')</th><td style="white-space:pre-wrap">{{ $t->clinical_notes }}</td></tr>@endif
                    @if($t->fee > 0)<tr><th>@lang('outside.slip_fee')</th><td>@format_currency($t->fee)</td></tr>@endif
                    <tr><th>@lang('outside.col_status')</th><td>
                        @if($t->status === 'awaited')
                            <span class="label label-warning">{{ trans_choice('outside.waiting_days', $t->waitingDays(), ['n' => $t->waitingDays()]) }}</span>
                        @elseif($t->status === 'received')
                            <span class="label label-success">@lang('outside.st_received')</span>@if($t->amended_at) <span class="label label-warning">@lang('outside.h_corrected')</span>@endif
                        @else
                            <span class="label label-default">@lang('outside.st_cancelled')</span> {{ $t->cancel_reason }}
                        @endif
                    </td></tr>
                </table>
                @if($same_slip->isNotEmpty())
                    <p style="margin:10px 0 0"><strong>@lang('outside.same_slip')</strong>
                        @foreach($same_slip as $o)<a href="{{ url('clinic/outside-tests/'.$o->id) }}">{{ $o->name }}</a>@if(! $loop->last), @endif @endforeach</p>
                @endif
            @endcomponent
        </div>
        <div class="col-md-7">
            @if($t->status === 'received')
                @component('components.widget', ['class' => 'box-solid', 'title' => __('outside.result')])
                    @php $out_vals = $panel ? \App\Utils\BloodCount::valuesForOutside($t->id) : []; @endphp
                    <p><strong>{{ $t->done_at_facility }}</strong> · {{ optional($t->result_date)->format('d/m/Y') }}
                        @if($t->result_flag) <span class="label {{ in_array($t->result_flag, ['positive', 'critical'], true) ? 'label-danger' : (in_array($t->result_flag, ['high', 'low'], true) ? 'label-warning' : 'label-default') }}">@lang('outside.flag_'.$t->result_flag)</span>@endif</p>
                    @if($out_vals)
                        {{-- PosInnova: a blood count / kidney / liver result from elsewhere, value by value (BloodCount) --}}
                        <div class="fbc-res" id="out_values">
                            <h4 class="fbc-res-h">{{ \App\Utils\BloodCount::title($panel) }}</h4>
                            @php [$out_tk, $out_tp, $out_tl] = \App\Utils\BloodCount::trendFor($t->contact_id, $panel); @endphp
                            @include('lab.partials.fbc_table', ['rows' => $out_vals, 'before' => \App\Utils\BloodCount::before($t->contact_id, null, $panel, $t->id), 'trend' => $out_tp, 'trend_key' => $out_tk, 'trend_lim' => $out_tl])
                        </div>
                        @if(str_contains((string) $t->result_text, "\n"))<div style="white-space:pre-wrap;margin-top:8px" id="out_result_text"><strong>@lang('outside.comment'):</strong> {{ \Illuminate\Support\Str::after($t->result_text, "\n") }}</div>@endif
                    @elseif($t->result_text)<div style="white-space:pre-wrap" id="out_result_text">{{ $t->result_text }}</div>@endif
                    <p class="text-muted" style="margin-top:8px">{{ __('outside.recorded_by', ['who' => optional($t->receivedBy)->user_full_name, 'when' => optional($t->received_at)->format('d/m/Y H:i')]) }}</p>
                @endcomponent
            @elseif($t->status === 'awaited' && \App\Utils\OutsideTests::canRecord())
                @component('components.widget', ['class' => 'box-solid', 'title' => __('outside.record_result')])
                    <p class="text-muted">@lang('outside.record_hint')</p>
                    @if($panel && ($panel === 'fbc' || count(\App\Utils\BloodCount::systemsFor($panel)) > 1))
                        {{-- PosInnova: what the paper shows: its units (kidneys, liver) or its white cell differential (blood count) --}}
                        <form method="GET" action="{{ url('clinic/outside-tests/'.$t->id) }}" id="out_paper_form" style="margin:6px 0 12px;padding:8px 10px;background:#f8fafc;border:1px solid #e5e7eb;border-radius:8px">
                            <div style="display:flex;flex-wrap:wrap;gap:6px 10px;align-items:center">
                            @if($panel === 'fbc')
                                <label for="paper_diff" style="margin:0">@lang('outside.paper_diff')</label>
                                <select name="paper_diff" id="paper_diff" class="form-control input-sm" style="width:auto;max-width:100%" onchange="this.form.submit()">
                                    @foreach(['5' => 'set_diff5', '3' => 'set_diff3', 'none' => 'set_diffnone'] as $v => $w)
                                        <option value="{{ $v }}" @selected($paper['diff'] === (string) $v)>@lang('bloodcount.'.$w)</option>
                                    @endforeach
                                </select>
                            @else
                                <label for="paper_units" style="margin:0">@lang('outside.paper_units')</label>
                                <select name="paper_units" id="paper_units" class="form-control input-sm" style="width:auto;max-width:100%" onchange="this.form.submit()">
                                    @foreach(\App\Utils\BloodCount::systemsFor($panel) as $u)
                                        <option value="{{ $u }}" @selected($paper['units'] === $u)>{{ \App\Utils\BloodCount::unitLabel($u, $panel) }}</option>
                                    @endforeach
                                </select>
                            @endif
                            <noscript><button type="submit" class="btn btn-default btn-sm">OK</button></noscript>
                            </div>
                            <p class="help-block" style="margin:4px 0 0">@lang('outside.paper_first')</p>
                        </form>
                    @endif
                    <form method="POST" action="{{ url('clinic/outside-tests/'.$t->id.'/result') }}" id="out_result_form">
                        @csrf
                        <div class="row">
                            <div class="col-sm-7 form-group">
                                <label for="done_at_facility">@lang('outside.done_at') *</label>
                                <input type="text" class="form-control" name="done_at_facility" id="done_at_facility" required minlength="2" maxlength="150" value="{{ old('done_at_facility', $t->sentTo()) }}">
                            </div>
                            <div class="col-sm-5 form-group">
                                <label for="result_date">@lang('outside.result_date') *</label>
                                <input type="date" class="form-control" name="result_date" id="result_date" required min="{{ $t->requested_at->toDateString() }}" max="{{ today()->toDateString() }}" value="{{ old('result_date', today()->toDateString()) }}">
                            </div>
                        </div>
                        @if($panel)
                            <input type="hidden" name="paper_units" value="{{ $paper['units'] }}">
                            <input type="hidden" name="paper_diff" value="{{ $paper['diff'] }}">
                            @include('lab.partials.fbc_entry', ['id' => 'out_fbc', 'line' => null, 'pd' => optional($t->patient)->patientDetails, 'contact_id' => $t->contact_id,
                                'name' => 'p', 'values' => (array) old('p', []), 'notes' => null, 'entry_test' => $paper['test'], 'entry_paper' => true,
                                'entry_at' => old('result_date') ?: now(), 'entry_before' => \App\Utils\BloodCount::before($t->contact_id, null, $panel, $t->id)])
                        @else
                        <div class="form-group">
                            <label for="result_flag">@lang('outside.result_flag')</label>
                            <select class="form-control" name="result_flag" id="result_flag" style="max-width:260px">
                                <option value="">@lang('outside.flag_none')</option>
                                <option value="positive" @selected(old('result_flag') === 'positive')>@lang('outside.flag_positive')</option>
                                <option value="negative" @selected(old('result_flag') === 'negative')>@lang('outside.flag_negative')</option>
                            </select>
                        </div>
                        @endif
                        <div class="form-group" @if($panel) style="margin-top:10px" @endif>
                            <label for="result_text">{{ $panel ? __('outside.comment_optional') : __('outside.result_text') }}</label>
                            <textarea class="form-control pi-points" name="result_text" id="result_text" rows="4" maxlength="5000" placeholder="{{ $panel ? __('outside.comment_ph') : __('outside.result_text_ph') }}">{{ old('result_text') }}</textarea>
                        </div>
                        <p class="help-block">@lang('outside.paper_hint')</p>
                        <button type="submit" class="btn btn-primary"><i class="fas fa-check"></i> @lang('outside.save_result')</button>
                    </form>
                @endcomponent
            @endif

            @include('clinic.outside.partials.amend')

            @component('components.widget', ['class' => 'box-solid', 'title' => __('outside.paper')])
                @include('clinic.partials.attachments', ['type' => 'outside_test', 'owner' => $t, 'readonly' => $t->status === 'cancelled'])
            @endcomponent

            @if($t->status === 'awaited' && \App\Utils\OutsideTests::canRecord())
                <details style="margin-top:10px;border:1px solid #e5e7eb;border-radius:8px;padding:8px 12px">
                    <summary style="cursor:pointer">@lang('outside.cancel_title')</summary>
                    <form method="POST" action="{{ url('clinic/outside-tests/'.$t->id.'/cancel') }}" id="out_cancel_form" style="margin-top:8px"
                          onsubmit="return confirm(@json(__('outside.cancel_confirm')));">
                        @csrf
                        <input type="text" class="form-control" name="cancel_reason" required minlength="5" maxlength="255" placeholder="{{ __('outside.cancel_ph') }}">
                        <button type="submit" class="btn btn-default btn-sm" style="margin-top:6px">@lang('outside.cancel_btn')</button>
                    </form>
                </details>
            @endif
        </div>
    </div>
</section>
@include('clinic.partials.points_js')
@if($panel ?? null)
<script>
    // PosInnova: a value that cannot be right (in red) stops the saving; at least one value or the paper
    (function () {
        var f = document.getElementById('out_result_form');
        if (!f || !window.PiFbc) { return; }
        f.addEventListener('submit', function (e) {
            var box = f.querySelector('.fbc'), bad = box && PiFbc.bad(box);
            if (bad) {
                e.preventDefault();
                // (the page's double-send guard disables the button on every send: give it back)
                setTimeout(function () { [].forEach.call(f.querySelectorAll('button[type=submit]'), function (b) { b.disabled = false; }); }, 0);
                alert(@json(__('bloodcount.js_bad_any'))); bad.focus();
            }
        });
    })();
</script>
@endif
@endsection
