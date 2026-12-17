{{-- PosInnova: the doctors' side of a stay: rounds and consultations, tests and results, operations ($care, App\Utils\WardCare::ofStay) --}}
@php
    $dt = fn ($x) => $x ? \Carbon::parse($x)->format('d/m H:i') : '-';
    $flag_cls = ['critical' => 'label-danger', 'high' => 'label-warning', 'low' => 'label-warning', 'normal' => 'label-success'];
    $adm_start = \Carbon::parse($a->admission_date)->startOfDay();
    $one_line = fn ($s, $n) => \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', (string) $s), $n);
    $see_cons = fn ($n) => auth()->user()->can('consultation.view_all') || (auth()->user()->can('consultation.view_own') && (int) $n->consulted_by === (int) auth()->id());
@endphp
<style>
    .dr-h { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 18px 0 8px; font-size: 16px; font-weight: 700; }
    .dr-h:first-of-type { margin-top: 0; }
    .dr-card { border: 1px solid #e5e7eb; border-left: 4px solid #4f46e5; border-radius: 10px; padding: 10px 14px; margin-bottom: 8px; background: #fff; }
    .dr-card.dr-op { border-left-color: #b42318; }
    .dr-top { display: flex; flex-wrap: wrap; gap: 4px 12px; align-items: baseline; }
    .dr-top a { margin-left: auto; }
    .dr-card p { margin: 4px 0 0; white-space: pre-line; overflow-wrap: anywhere; }
</style>

<div class="dr-h"><i class="fas fa-user-md" aria-hidden="true"></i> @lang('wardcare.doctor_notes')
    @if ($care['round_url'])
        <a href="{{ $care['round_url'] }}" class="btn btn-sm btn-primary" style="margin-left:auto"><i class="fas fa-plus"></i> @lang('wardcare.write_round')</a>
    @endif
</div>
<p class="text-muted">@lang('wardcare.round_help')</p>
@forelse ($care['notes'] as $n)
    @php
        $at = $n->consulted_at ?: $n->created_at;
        $day = $adm_start->diffInDays(\Carbon::parse($at)->startOfDay(), false) + 1;
    @endphp
    <div class="dr-card" data-note="{{ $n->id }}">
        <div class="dr-top">
            <strong>{{ $dt($at) }}</strong>
            @if ($day >= 1)<span class="label label-default">{{ __('wardcare.day_n', ['n' => $day]) }}</span>@endif
            <span class="text-muted">{{ trim(optional($n->consultedBy)->user_full_name) }}</span>
            @if ($n->status === 'draft')<span class="label label-warning">@lang('wardcare.draft')</span>@endif
            @if ($see_cons($n))<a href="{{ url('consultations/' . $n->id) }}">@lang('messages.view')</a>@endif
        </div>
        @foreach (['chief_complaint', 'diagnosis'] as $f)
            @if ($n->{$f})
                <p><span class="text-muted">{{ __('lang_v1.' . $f) }}:</span> {{ $n->{$f} }}</p>
            @endif
        @endforeach
        @if ($n->management_plan)
            <p><span class="text-muted">@lang('clinic.cons_management_plan'):</span> {{ $n->management_plan }}</p>
        @endif
        @if ($n->prescriptions->isNotEmpty())
            <p><span class="text-muted">@lang('wardcare.medicines'):</span> {{ $n->prescriptions->map(fn ($rx) => trim($rx->displayName() . ' ' . collect([$rx->dosage, $rx->frequency, $rx->duration])->filter()->implode(', ')))->implode('; ') }}</p>
        @endif
    </div>
@empty
    <p class="text-muted">@lang('wardcare.no_notes')</p>
@endforelse

@if ($care['operations']->isNotEmpty())
    <div class="dr-h"><i class="fas fa-cut" aria-hidden="true"></i> @lang('wardcare.operations')</div>
    @foreach ($care['operations'] as $op)
        <div class="dr-card dr-op">
            <div class="dr-top"><strong>{{ $op->procedure_name }}</strong>
                <span class="label {{ ['scheduled' => 'label-info', 'in_progress' => 'label-warning', 'completed' => 'label-success', 'cancelled' => 'label-danger'][$op->status] ?? 'label-default' }}">{{ __('lang_v1.theatre_status_' . $op->status) }}</span>
                @if ($op->outcome && $op->outcome !== 'done')<span class="label label-danger">{{ __('theatre.o_' . $op->outcome) }}</span>@endif
                <span class="text-muted">{{ $dt($op->started_at ?: $op->scheduled_at) }} · {{ trim(optional($op->surgeon)->user_full_name) }}</span>
                @if (\App\Utils\TheatreSafety::maySee())<a href="{{ url('theatre/' . $op->id) }}">@lang('messages.view')</a>@endif
            </div>
            @if ($op->intraop_notes && $care['may_read'])
                <p style="white-space:pre-line"><span class="text-muted">@lang('theatre.found_done'):</span> {{ $op->intraop_notes }}</p>
            @endif
            @if ($op->postop_notes)
                <p><span class="text-muted">@lang('lang_v1.postop_notes'):</span> {{ $op->postop_notes }}</p>
            @endif
        </div>
    @endforeach
@endif

@if ($care['labs']->isNotEmpty() || $care['imaging']->isNotEmpty())
    <div class="dr-h"><i class="fas fa-flask" aria-hidden="true"></i> @lang('wardcare.tests')</div>
    <div class="table-responsive">
        <table class="table table-condensed">
            <tbody>
                @foreach ($care['labs'] as $lr)
                    @php $done = in_array($lr->status, ['resulted', 'validated'], true); @endphp
                    <tr>
                        <td style="white-space:nowrap">{{ $dt($lr->requested_at) }}</td>
                        <td>
                            @foreach ($lr->lines as $l)
                                <div><b>{{ $l->test_name }}</b>
                                    @if ($done && (string) $l->result_value !== '')
                                        {{ $one_line($l->result_value, 120) }} {{ $l->unit }}
                                        @if ($l->result_flag)<span class="label {{ $flag_cls[$l->result_flag] ?? 'label-default' }}">{{ __('lang_v1.lab_flag_' . $l->result_flag) }}</span>@endif
                                    @endif
                                </div>
                            @endforeach
                        </td>
                        <td>
                            @if (! $done)
                                <span class="label label-default">@lang('wardcare.waiting')</span>
                            @elseif (auth()->user()->can('lab_result.view') || auth()->user()->can('lab_request.view'))
                                <a href="{{ url('lab-requests/' . $lr->id) }}">@lang('messages.view')</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
                @foreach ($care['imaging'] as $im)
                    <tr>
                        <td style="white-space:nowrap">{{ $dt($im->requested_at) }}</td>
                        <td><b>{{ $im->study_name }}</b>@if ($im->status === 'done') {{ $one_line($im->report, 160) }}@endif</td>
                        <td>
                            @if ($im->status !== 'done')
                                <span class="label label-default">@lang('wardcare.waiting')</span>
                            @elseif (auth()->user()->can('imaging_result.view') || auth()->user()->can('imaging_request.view'))
                                <a href="{{ url('imaging-requests/' . $im->id) }}">@lang('messages.view')</a>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
