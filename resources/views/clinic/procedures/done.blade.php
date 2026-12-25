@extends('layouts.app')
@section('title', __('procedures.done_title'))

{{-- PosInnova: the procedures done between two dates (App\Utils\ClinicProcedures): who, what, the price and whether paid. --}}
@php
    $tone = ['paid' => 'success', 'partial' => 'warning', 'due' => 'danger', 'free' => 'default', 'void' => 'default'];
    $live = $rows->whereNull('struck_at');
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('procedures.done_title') <small>{{ $all ? __('procedures.done_sub_all') : __('procedures.done_sub_mine') }}</small></h1>
</section>
<section class="content">
    @component('components.widget', ['class' => 'box-solid'])
        <form method="GET" action="{{ url('clinic/procedures/done') }}" class="form-inline" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px" id="pd_filter">
            <div><label for="pd_from">@lang('procedures.from')</label><br><input type="date" id="pd_from" name="from" class="form-control" value="{{ $from->toDateString() }}"></div>
            <div><label for="pd_to">@lang('procedures.to')</label><br><input type="date" id="pd_to" name="to" class="form-control" value="{{ $to->toDateString() }}"></div>
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> @lang('procedures.show')</button>
            @if (\App\Utils\ClinicProcedures::forVisits((int) session('user.business_id')) && \App\Utils\ClinicProcedures::canRecord())
                <a href="{{ url('clinic/procedures/new') }}" class="btn btn-default" id="pd_new" title="{{ __('procedures.n_btn_help') }}"><i class="fas fa-plus"></i> @lang('procedures.n_btn')</a>
            @endif
            @if (\App\Utils\ClinicProcedures::canManage())
                <a href="{{ url('clinic/procedures') }}" class="btn btn-default"><i class="fas fa-cog"></i> @lang('procedures.title')</a>
            @endif
        </form>
        <p id="pd_totals"><strong>{{ trans_choice('procedures.done_n', $live->count(), ['n' => $live->count()]) }}</strong>
            · @lang('procedures.billed') @format_currency($live->sum('fee'))
            · @lang('procedures.unpaid') @format_currency($live->whereIn('pay', ['due', 'partial'])->sum('fee'))</p>
        @if ($rows->isEmpty())
            <p class="text-muted" id="pd_none">@lang('procedures.done_none')</p>
        @else
            <div class="table-responsive">
            <table class="table table-condensed table-striped" id="pd_table">
                <thead><tr><th>@lang('procedures.date')</th><th>@lang('procedures.patient')</th><th>@lang('procedures.procedure')</th><th>@lang('procedures.price')</th><th>@lang('procedures.done_by')</th><th></th></tr></thead>
                <tbody>
                @foreach ($rows as $p)
                    <tr class="{{ $p->struck_at ? 'text-muted' : '' }}">
                        <td style="white-space:nowrap">{{ $p->done_at->format('d/m/Y H:i') }}</td>
                        <td>{{ optional($p->contact)->name ?? '—' }}</td>
                        <td><span @if ($p->struck_at) style="text-decoration:line-through" @endif>{{ \App\Utils\ClinicProcedures::displayName($p) }}</span>
                            @if ($p->from_lab_ref) <br><small class="text-muted">@lang('procedures.from_lab', ['ref' => $p->from_lab_ref])</small> @endif</td>
                        <td style="white-space:nowrap">@format_currency($p->fee) <span class="label label-{{ $tone[$p->pay] ?? 'default' }}">@lang('procedures.pay_'.$p->pay)</span></td>
                        <td>{{ optional($p->doneBy)->user_full_name ?? '—' }}</td>
                        <td>@if ($p->consultation_id)<a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'show'], [$p->consultation_id]) }}" class="btn btn-xs btn-default">@lang('procedures.open_consultation')</a>@elseif ($p->visit_id && auth()->user()->can('visit.view'))<a href="{{ url('visits/'.$p->visit_id) }}" class="btn btn-xs btn-default pd-visit">@lang('procedures.open_visit')</a>@endif</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
    @endcomponent
    @if ($waiting->isNotEmpty())
        @component('components.widget', ['class' => 'box-solid', 'title' => __('procedures.waiting_title')])
            <p class="text-muted">@lang('procedures.waiting_hint')</p>
            <div class="table-responsive"><table class="table table-condensed" id="pd_waiting"><tbody>
                @foreach ($waiting as $p)
                    <tr><td style="white-space:nowrap">{{ optional($p->booked_at ?: $p->created_at)->format('d/m/Y') }}</td>
                        <td>{{ optional($p->contact)->name ?? '—' }}</td>
                        <td>{{ \App\Utils\ClinicProcedures::displayName($p) }}</td>
                        <td style="white-space:nowrap">@format_currency($p->fee) <span class="label label-{{ $tone[$p->pay] ?? 'default' }}">@lang('procedures.pay_'.$p->pay)</span></td>
                        <td>@if ($p->visit_id && auth()->user()->can('visit.view'))<a href="{{ url('visits/'.$p->visit_id) }}" class="btn btn-xs btn-default">@lang('procedures.open_visit')</a>@endif</td></tr>
                @endforeach
            </tbody></table></div>
        @endcomponent
    @endif
</section>
@endsection
