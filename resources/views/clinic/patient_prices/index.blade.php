@extends('layouts.app')
@section('title', __('pprice.title'))

{{-- PosInnova: every procedure, lab test and scan billed to one patient at another price than the clinic's (App\Utils\PatientPrice). --}}
@php
    $kinds = ['proc' => __('pprice.k_proc'), 'lab' => __('pprice.k_lab'), 'imaging' => __('pprice.k_imaging'), 'consult' => __('pprice.k_consult')];
@endphp

@section('content')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('pprice.title')</h1>
    <p class="text-muted" style="margin:4px 0 0">{{ $all ? __('pprice.intro') : __('pprice.intro_own') }}</p>
</section>
<section class="content">
    @component('components.widget', ['class' => 'box-solid'])
        <form method="GET" action="{{ url('clinic/patient-prices') }}" id="pp_filter" style="display:flex;gap:8px;flex-wrap:wrap;align-items:flex-end;margin-bottom:12px">
            <div><label for="pp_from">@lang('pprice.f_from')</label><br><input type="date" id="pp_from" name="from" class="form-control" value="{{ $from }}"></div>
            <div><label for="pp_to">@lang('pprice.f_to')</label><br><input type="date" id="pp_to" name="to" class="form-control" value="{{ $to }}"></div>
            <div><label for="pp_kind">@lang('pprice.f_kind')</label><br>
                <select id="pp_kind" name="kind" class="form-control"><option value="">@lang('pprice.f_all')</option>
                    @foreach ($kinds as $k => $t)<option value="{{ $k }}" @selected($kind === $k)>{{ $t }}</option>@endforeach</select></div>
            @if ($all)
                <div><label for="pp_by">@lang('pprice.f_by')</label><br>
                    <select id="pp_by" name="by" class="form-control"><option value="">@lang('pprice.f_all')</option>
                        @foreach ($people as $u)<option value="{{ $u->id }}" @selected($by === (int) $u->id)>{{ $u->name }}</option>@endforeach</select></div>
                <div class="checkbox" style="margin:0 0 8px"><label><input type="checkbox" name="unseen" value="1" @checked($unseen)> @lang('pprice.f_unseen')</label></div>
            @endif
            <button type="submit" class="btn btn-primary"><i class="fas fa-filter"></i> @lang('pprice.show')</button>
        </form>

        <div id="pp_totals" style="display:flex;gap:10px;flex-wrap:wrap;margin-bottom:12px">
            <div class="pp-tot"><b>{{ $d['n'] }}</b><span>@lang('pprice.t_n')</span></div>
            <div class="pp-tot less"><b>@format_currency($d['less'])</b><span>@lang('pprice.t_less')</span></div>
            <div class="pp-tot more"><b>@format_currency($d['more'])</b><span>@lang('pprice.t_more')</span></div>
            <div class="pp-tot"><b>{{ $d['free'] }}</b><span>@lang('pprice.t_free')</span></div>
            @if ($all)<div class="pp-tot {{ $d['unseen'] ? 'hot' : '' }}"><b>{{ $d['unseen'] }}</b><span>@lang('pprice.t_unseen')</span></div>@endif
        </div>

        @if (! $d['n'])
            <p class="text-muted" id="pp_none">@lang('pprice.none')</p>
        @else
            <form method="POST" action="{{ url('clinic/patient-prices/seen') }}" id="pp_seen_form">
                @csrf
                <div class="table-responsive">
                <table class="table table-condensed table-striped" id="pp_table">
                    <thead><tr>
                        @if ($all)<th style="width:28px"><input type="checkbox" id="pp_all" title="{{ __('pprice.mark_all') }}"></th>@endif
                        <th>@lang('pprice.c_when')</th><th>@lang('pprice.c_patient')</th><th>@lang('pprice.c_item')</th>
                        <th class="text-right">@lang('pprice.c_clinic')</th><th class="text-right">@lang('pprice.c_charged')</th><th class="text-right">@lang('pprice.c_diff')</th>
                        <th>@lang('pprice.c_why')</th>@if ($all)<th>@lang('pprice.c_by')</th>@endif<th>@lang('pprice.c_bill')</th>@if ($all)<th>@lang('pprice.c_seen')</th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach ($d['rows'] as $r)
                        @php $diff = (float) $r->fee - (float) $r->list_fee; @endphp
                        <tr data-id="{{ $r->id }}" class="{{ $r->seen_at ? '' : 'pp-new' }}">
                            @if ($all)<td>@if (! $r->seen_at)<input type="checkbox" name="ids[]" value="{{ $r->id }}" class="pp-pick">@endif</td>@endif
                            <td style="white-space:nowrap">{{ \Carbon::parse($r->created_at)->format('d/m/Y H:i') }}</td>
                            <td>{{ $r->patient ?? '—' }} @if ($r->patient_no)<small class="text-muted">{{ $r->patient_no }}</small>@endif</td>
                            <td>{{ $r->name }} <small class="text-muted">· {{ $kinds[$r->kind] ?? $r->kind }}</small></td>
                            <td class="text-right" style="white-space:nowrap">@format_currency($r->list_fee)</td>
                            <td class="text-right" style="white-space:nowrap"><b>@if ((float) $r->fee > 0) @format_currency($r->fee) @else @lang('pprice.row_free') @endif</b></td>
                            <td class="text-right pp-d {{ $diff < 0 ? 'less' : 'more' }}" style="white-space:nowrap">{{ $diff < 0 ? '−' : '+' }}@format_currency(abs($diff))</td>
                            <td>{{ $r->reason }}</td>
                            @if ($all)<td>{{ $r->by_name ?: '—' }}</td>@endif
                            <td style="white-space:nowrap">
                                @if ($r->transaction_id)<a href="#" class="btn-modal" data-href="{{ action([\App\Http\Controllers\SellController::class, 'show'], [$r->transaction_id]) }}" data-container=".view_modal">{{ $r->invoice_no }}</a>@else — @endif
                                @if ($r->consultation_id)<br><a href="{{ action([\App\Http\Controllers\ConsultationController::class, 'show'], [$r->consultation_id]) }}" class="small">@lang('procedures.open_consultation')</a>@endif
                                @if ($r->kind === 'consult' && auth()->user()->can('visit.view'))<br><a href="{{ url('visits/'.$r->item_id) }}#visit_fee" class="small pp-visit">@lang('procedures.open_visit')</a>@endif
                            </td>
                            @if ($all)<td class="small">@if ($r->seen_at)<span class="text-success"><i class="fas fa-check"></i> {{ __('pprice.seen_by', ['who' => $r->seen_name ?: '—']) }}</span>@endif</td>@endif
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                </div>
                @if ($all && $d['unseen'])
                    <button type="submit" class="btn btn-success" id="pp_mark"><i class="fas fa-check"></i> @lang('pprice.mark')</button>
                @endif
            </form>
        @endif
        <p class="small text-muted" style="margin-top:12px"><i class="fas fa-info-circle"></i> @lang('pprice.perm_help')</p>
    @endcomponent
</section>
<div class="modal fade view_modal" tabindex="-1" role="dialog"></div>
<style>
    .pp-tot { border:1px solid #e4e7ec; border-radius:10px; padding:8px 12px; min-width:120px; background:#fff; }
    .pp-tot b { display:block; font-size:18px; } .pp-tot span { color:#667085; font-size:12.5px; }
    .pp-tot.less b, .pp-d.less { color:#b42318; } .pp-tot.more b, .pp-d.more { color:#067647; }
    .pp-tot.hot { border-color:#f79009; background:#fffaeb; }
    #pp_table tr.pp-new td { background:#fffaeb; }
</style>
@endsection

@section('javascript')
<script>
    (function () {
        var all = document.getElementById('pp_all');
        if (all) all.addEventListener('change', function () { document.querySelectorAll('.pp-pick').forEach(function (c) { c.checked = all.checked; }); });
        var f = document.getElementById('pp_seen_form');
        if (f) f.addEventListener('submit', function (e) {
            if (!document.querySelector('.pp-pick:checked')) { document.querySelectorAll('.pp-pick').forEach(function (c) { c.checked = true; }); }
        });
    })();
</script>
@endsection
