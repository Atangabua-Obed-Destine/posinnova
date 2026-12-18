@extends('layouts.app')
@section('title', __('outside.page_title'))

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('outside.page_title')
        <small>@lang('outside.page_sub')</small>
    </h1>
</section>
<section class="content" id="out_index">
    <div style="display:flex;flex-wrap:wrap;gap:8px;align-items:center;margin-bottom:12px">
        @foreach(['awaited', 'received', 'cancelled', 'all'] as $st)
            <a href="{{ url('clinic/outside-tests?status='.$st.($mine ? '&mine=1' : '')) }}" class="btn btn-sm {{ $status === $st ? 'btn-primary' : 'btn-default' }}">@lang('outside.st_'.$st)</a>
        @endforeach
        <a href="{{ url('clinic/outside-tests?status='.$status.($mine ? '' : '&mine=1')) }}" class="btn btn-sm {{ $mine ? 'btn-info' : 'btn-default' }}"><i class="fas fa-user-md"></i> @lang('outside.mine')</a>
        <form method="GET" action="{{ url('clinic/outside-tests') }}" style="display:flex;gap:6px;margin-left:auto">
            <input type="hidden" name="status" value="{{ $status }}">
            @if($mine)<input type="hidden" name="mine" value="1">@endif
            <input type="text" name="q" class="form-control input-sm" value="{{ request('q') }}" placeholder="{{ __('outside.search_ph') }}" maxlength="80">
            <button class="btn btn-sm btn-default"><i class="fas fa-search"></i></button>
        </form>
        @can('clinic_settings.manage')
            <a href="{{ url('clinic/outside-tests/partners') }}" class="btn btn-sm btn-default"><i class="fas fa-hospital"></i> @lang('outside.partners_title')</a>
        @endcan
    </div>
    @component('components.widget', ['class' => 'box-solid'])
        <div class="table-responsive">
            <table class="table table-striped" id="out_table">
                <thead><tr>
                    <th>@lang('outside.col_patient')</th><th>@lang('outside.col_test')</th><th>@lang('outside.col_sent_to')</th>
                    <th>@lang('outside.col_asked')</th><th>@lang('outside.col_status')</th><th></th>
                </tr></thead>
                <tbody>
                @forelse($tests as $t)
                    <tr data-id="{{ $t->id }}">
                        <td>{{ optional($t->patient)->name }}
                            @if(optional(optional($t->patient)->patientDetails)->file_number)<br><small class="text-muted">{{ $t->patient->patientDetails->file_number }}</small>@endif</td>
                        <td>{{ $t->name }} <span class="label {{ $t->kind === 'lab' ? 'label-info' : 'label-primary' }}">@lang('outside.kind_'.$t->kind)</span></td>
                        <td>{{ $t->sentTo() ?: '—' }}</td>
                        <td>{{ $t->requested_at->format('d/m/Y') }}<br><small class="text-muted">{{ optional($t->requestedBy)->user_full_name }}</small></td>
                        <td>
                            @if($t->status === 'awaited')
                                <span class="label {{ $t->waitingDays() >= 7 ? 'label-danger' : 'label-warning' }}">{{ trans_choice('outside.waiting_days', $t->waitingDays(), ['n' => $t->waitingDays()]) }}</span>
                            @elseif($t->status === 'received')
                                <span class="label label-success">@lang('outside.st_received')</span>
                                @if($t->result_flag) <span class="label {{ in_array($t->result_flag, ['positive', 'critical'], true) ? 'label-danger' : (in_array($t->result_flag, ['high', 'low'], true) ? 'label-warning' : 'label-default') }}">@lang('outside.flag_'.$t->result_flag)</span>@endif @if($t->amended_at) <span class="label label-warning">@lang('outside.h_corrected')</span>@endif
                            @else
                                <span class="label label-default">@lang('outside.st_cancelled')</span>
                            @endif
                        </td>
                        <td style="white-space:nowrap">
                            <a href="{{ url('clinic/outside-tests/'.$t->id) }}" class="btn btn-xs btn-primary">{{ $t->status === 'awaited' ? __('outside.record_result') : __('messages.view') }}</a>
                            <a href="{{ url('clinic/outside-tests/'.$t->id.'/slip') }}" target="_blank" class="btn btn-xs btn-default" title="{{ $t->slip_no }}"><i class="fas fa-print"></i></a>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="text-center text-muted" style="padding:24px">@lang('outside.none_'.$status)</td></tr>
                @endforelse
                </tbody>
            </table>
        </div>
        {{ $tests->links() }}
    @endcomponent
</section>
@endsection
