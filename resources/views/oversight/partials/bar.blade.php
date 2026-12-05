{{--
    The top of every statistics page: the hospital, the dates (start / end, or one date for the stock), the other
    pages this person may open, print. $b: the hospital; $page: statistics|activity|stock|money|hospital;
    $d1/$d2 (or $date); $soFar; $why (a refusal of the dates); $ds (a data set, on its page).
--}}
@php
    $ov_pages = [
        'activity' => \App\Utils\Oversight::may(auth()->user(), $b->id, 'activity'),
        'stock' => \App\Utils\Oversight::may(auth()->user(), $b->id, 'stock'),
        'money' => \App\Utils\Oversight::may(auth()->user(), $b->id, 'money'),
    ];
    $ov_q = isset($d1) && $d1 ? '?start_date='.$d1.'&end_date='.$d2 : '';
@endphp
<style>
    .ov-bar { display:flex; flex-wrap:wrap; gap:8px; align-items:flex-end; margin-bottom:12px; }
    .ov-bar .form-group { margin:0; }
    .ov-tabs a { margin-right:4px; }
    .ov-sofar { background:#fffbeb; border:1px solid #fcd34d; color:#92400e; border-radius:8px; padding:6px 10px; display:inline-block; margin-bottom:10px; }
    @media print {
        .main-sidebar, .main-header, .no-print, .ov-bar, .ov-tabs, footer, .pos-tab-content .btn, #pi_activity_bubble { display:none !important; }
        .content-wrapper, .right-side { margin-left:0 !important; }
        body { font-size:11px; }
    }
</style>
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $b->name }}
        <small>{{ $title ?? '' }}</small>
    </h1>
</section>
<section class="content">
<div class="ov-tabs no-print" style="margin-bottom:10px">
    <a href="{{ url('oversight/'.$b->id.$ov_q) }}" class="btn btn-sm {{ $page === 'hospital' || $page === 'statistics' ? 'btn-primary' : 'btn-default' }}"><i class="fas fa-chart-bar"></i> @lang('oversight.tab_statistics')</a>
    @if($ov_pages['activity'])<a href="{{ url('oversight/'.$b->id.'/activity'.$ov_q) }}" class="btn btn-sm {{ $page === 'activity' ? 'btn-primary' : 'btn-default' }}"><i class="fas fa-user-injured"></i> @lang('oversight.tab_activity')</a>@endif
    @if($ov_pages['stock'])<a href="{{ url('oversight/'.$b->id.'/stock'.(isset($d2) && $d2 ? '?date='.$d2 : '')) }}" class="btn btn-sm {{ $page === 'stock' ? 'btn-primary' : 'btn-default' }}"><i class="fas fa-pills"></i> @lang('oversight.tab_stock')</a>@endif
    @if($ov_pages['money'])<a href="{{ url('oversight/'.$b->id.'/money'.$ov_q) }}" class="btn btn-sm {{ $page === 'money' ? 'btn-primary' : 'btn-default' }}"><i class="fas fa-coins"></i> @lang('oversight.tab_money')</a>@endif
    <button type="button" class="btn btn-sm btn-default" onclick="window.print()"><i class="fas fa-print"></i> @lang('oversight.print')</button>
</div>
<form method="GET" class="ov-bar no-print" id="ov_dates">
    @if($page === 'stock')
        <div class="form-group"><label for="ov_date">@lang('oversight.at_close_of')</label>
            <input type="date" class="form-control" name="date" id="ov_date" value="{{ $date ?? '' }}" required></div>
    @else
        <div class="form-group"><label for="ov_start">@lang('oversight.from')</label>
            <input type="date" class="form-control" name="start_date" id="ov_start" value="{{ $d1 ?? '' }}" required></div>
        <div class="form-group"><label for="ov_end">@lang('oversight.to')</label>
            <input type="date" class="form-control" name="end_date" id="ov_end" value="{{ $d2 ?? '' }}" required></div>
    @endif
    <button type="submit" class="btn btn-primary">@lang('oversight.show')</button>
</form>
@if(! empty($why))
    <div class="alert alert-warning" id="ov_why">{{ $why }}</div>
@endif
@if(! empty($soFar))
    <div class="ov-sofar" id="ov_sofar"><i class="fas fa-hourglass-half"></i> @lang('oversight.so_far')</div>
@endif
