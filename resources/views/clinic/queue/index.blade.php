@extends('layouts.app')
@section('title', __('clinic.doctor_queue'))

@section('css')
<style>
    .dq-row { display: flex; align-items: center; gap: 14px; background: #fff; border: 1px solid #e2e8f0; border-radius: 10px; padding: 12px 14px; margin-bottom: 8px; }
    .dq-row.is-with { border-color: #f59e0b; background: #fffbeb; }
    .dq-no { font-size: 30px; font-weight: 800; color: #1d4ed8; min-width: 54px; text-align: center; line-height: 1; }
    .dq-main { flex: 1; min-width: 0; }
    .dq-name { font-weight: 700; font-size: 15px; color: #0f172a; }
    .dq-meta { color: #64748b; font-size: 12px; }
    .dq-actions { display: flex; gap: 6px; flex-wrap: wrap; justify-content: flex-end; }
    .dq-empty { text-align: center; color: #64748b; padding: 30px 0; }
    @media (max-width: 600px) { .dq-row { flex-wrap: wrap; } .dq-actions { width: 100%; justify-content: flex-start; } }
</style>
@endsection

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('clinic.doctor_queue')
        <small class="tw-text-gray-600">{{ @format_date(\Carbon::today()) }} · @lang('clinic.doctor_queue_help')</small>
    </h1>
</section>

<section class="content">
    {{-- PosInnova: a patient who came straight to the doctor for a procedure --}}
    @include('clinic.procedures.partials.new_link')
    @if ($see_all)
        <div class="row" style="margin-bottom:10px;">
            <div class="col-sm-4">
                {!! Form::select('doctor_filter', ['all' => __('clinic.all_doctors')] + $doctors, $doctor_id, ['class' => 'form-control', 'id' => 'doctor_filter', 'aria-label' => __('clinic.nr_doctor')]) !!}
            </div>
        </div>
    @endif

    {{-- PosInnova: patients seen on earlier days without the system --}}
    @if (! empty($not_recorded) && $not_recorded->isNotEmpty())
        <div class="cq-late" id="cq_not_recorded">
            <div class="cq-late-head">
                <i class="fas fa-history" aria-hidden="true"></i>
                <strong>@lang('clinic.nr_title', ['n' => $not_recorded->count()])</strong>
            </div>
            <p class="cq-late-help">@lang('clinic.nr_help')</p>
            <div class="table-responsive">
            <table class="table table-condensed" style="margin:0;background:#fff;border-radius:8px;">
                <thead><tr><th>@lang('clinic.nr_day')</th><th>@lang('lang_v1.patient')</th>@if ($doctor_id === 'all')<th>@lang('clinic.nr_doctor')</th>@endif<th>@lang('clinic.nr_state')</th><th></th></tr></thead>
                <tbody>
                @foreach ($not_recorded as $v)
                    <tr data-visit="{{ $v->id }}">
                        <td style="white-space:nowrap;">{{ \Carbon\Carbon::parse($v->visit_date)->locale(app()->getLocale())->isoFormat('ddd D MMM') }}</td>
                        <td>{{ optional($v->patient)->name }} @if (optional(optional($v->patient)->patientDetails)->file_number)<span class="text-muted">· {{ $v->patient->patientDetails->file_number }}</span>@endif</td>
                        @if ($doctor_id === 'all')<td>{{ $v->doctor ? trim($v->doctor->user_full_name) : __('clinic.nr_any_doctor') }}</td>@endif
                        <td>{{ $v->queue_status === 'with_doctor' ? __('clinic.nr_called') : __('clinic.nr_waited') }}
                            @if ($v->procedureOnly())<br><small class="text-muted">@lang('procedures.only')</small>@endif</td>
                        <td class="text-right">
                            @can('consultation.create')
                                <a class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-primary tw-text-white cq-record" href="{{ \App\Utils\ClinicQueue::recordUrl($v) }}">
                                    <i class="fas fa-pen"></i> {{ $v->procedureOnly() ? __('procedures.record_it') : __('clinic.nr_record') }}</a>
                                {{-- PosInnova: only a procedure was done that day; the fee, or a check-in to cancel: on the visit's page --}}
                                @if (! $v->procedureOnly() && \App\Utils\ClinicProcedures::forVisits((int) $v->business_id) && ! \App\Utils\VisitFee::procedureOnlyBlocker($v))
                                    <a class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline cq-proc" href="{{ url('visits/'.$v->id.'/procedure') }}" title="{{ __('procedures.only_btn_help') }}">@lang('procedures.only')</a>
                                @endif
                            @endcan
                            @can('visit.view')<a class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline cq-visit" href="{{ url('visits/'.$v->id) }}">@lang('procedures.open_visit')</a>@endcan
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        </div>
        <style>
            .cq-late { background: #fffaeb; border: 1px solid #fedf89; border-radius: 12px; padding: 12px 14px; margin-bottom: 14px; }
            .cq-late-head { color: #7a2e0e; font-size: 15px; }
            .cq-late-help { color: #93370d; font-size: 12px; margin: 4px 0 8px; }
        </style>
    @endif

    <div id="queue_list">
        @include('clinic.queue.partials.list')
    </div>
    <p class="help-block"><i class="fas fa-sync-alt"></i> @lang('clinic.queue_refresh_note')</p>
</section>
@endsection

@section('javascript')
<script>
    $(function () {
        function queueUrl() {
            var url = '{{ action([\App\Http\Controllers\ClinicQueueController::class, 'index']) }}?partial=1';
            if ($('#doctor_filter').length) { url += '&doctor_id=' + encodeURIComponent($('#doctor_filter').val()); }
            return url;
        }
        function refresh() {
            $.get(queueUrl(), function (html) { $('#queue_list').html(html); });
        }
        $('#doctor_filter').on('change', function () {
            refresh();
            if (window.history && history.replaceState) {
                history.replaceState(null, '', '?doctor_id=' + encodeURIComponent($(this).val()));
            }
        });
        setInterval(function () { if (! document.hidden) { refresh(); } }, 20000);

        $(document).on('submit', 'form.js-confirm', function () { return confirm($(this).data('confirm')); });
    });
</script>
@endsection
