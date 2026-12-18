{{--
    PosInnova: tests and scans done in another facility, as a list (patient file, consultation).
    $out_rows: App\ClinicOutsideTest rows (partner loaded if wanted).
--}}
@if(isset($out_rows) && $out_rows->isNotEmpty())
<div class="table-responsive out-list">
    <table class="table table-condensed table-striped" style="margin-bottom:6px">
        <thead><tr>
            <th>@lang('outside.col_asked')</th><th>@lang('outside.col_test')</th><th>@lang('outside.col_sent_to')</th><th>@lang('outside.result')</th><th></th>
        </tr></thead>
        <tbody>
        @foreach($out_rows as $o)
            <tr>
                <td>{{ $o->requested_at->format('d/m/Y') }}</td>
                <td>{{ $o->name }} <span class="label {{ $o->kind === 'lab' ? 'label-info' : 'label-primary' }}">@lang('outside.kind_'.$o->kind)</span></td>
                <td>{{ $o->status === 'received' ? $o->done_at_facility : ($o->sentTo() ?: '—') }}</td>
                <td>
                    @if($o->status === 'received')
                        {{ optional($o->result_date)->format('d/m/Y') }}
                        @if($o->result_flag)<span class="label {{ in_array($o->result_flag, ['positive', 'critical'], true) ? 'label-danger' : (in_array($o->result_flag, ['high', 'low'], true) ? 'label-warning' : 'label-default') }}">@lang('outside.flag_'.$o->result_flag)</span>@endif @if($o->amended_at) <span class="label label-warning">@lang('outside.h_corrected')</span>@endif
                        @if($o->result_text)<br><small style="white-space:pre-wrap">{{ \Illuminate\Support\Str::limit($o->result_text, 160) }}</small>@endif
                    @elseif($o->status === 'awaited')
                        <span class="label label-warning">{{ trans_choice('outside.waiting_days', $o->waitingDays(), ['n' => $o->waitingDays()]) }}</span>
                    @else
                        <span class="label label-default">@lang('outside.st_cancelled')</span>
                    @endif
                </td>
                <td style="white-space:nowrap">
                    <a href="{{ url('clinic/outside-tests/'.$o->id) }}" class="btn btn-xs btn-info">{{ $o->status === 'awaited' ? __('outside.record_result') : __('messages.view') }}</a>
                    <a href="{{ url('clinic/outside-tests/'.$o->id.'/slip') }}" target="_blank" class="btn btn-xs btn-default" title="{{ __('outside.print_slip') }}"><i class="fas fa-print"></i></a>
                </td>
            </tr>
        @endforeach
        </tbody>
    </table>
</div>
@endif
