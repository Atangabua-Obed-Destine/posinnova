@extends('layouts.app')
@section('title', __('plans.menu'))

{{-- PosInnova, administrator: who asks for Business Plus and where each one stands; Business Lite and the landing page --}}
@section('content')
@include('superadmin::layouts.nav')
<section class="content">
    @include('subscription_pay.partials.css')
    @php
        $C = \App\Http\Controllers\PlanAdminController::class;
        $m = fn ($n) => \App\Utils\SubscriptionPay::money($n);
        $chip = ['new' => 'warn', 'talking' => 'grey', 'quoted' => 'grey', 'won' => '', 'live' => '', 'lost' => 'grey'];
    @endphp
    <div class="sp-wrap">
        <div class="sp-now" style="margin-bottom:14px;">
            <div><h1 style="margin:0;font-size:23px;font-weight:800;">@lang('plans.menu')</h1><div class="sp-muted">@lang('plans.i_lead')</div></div>
            <a class="sp-btn" style="width:auto;" href="{{ action([$C, 'create']) }}"><i class="fas fa-plus" aria-hidden="true"></i> @lang('plans.i_new')</a>
        </div>

        <div class="sp-card">
            <form method="GET" action="{{ action([$C, 'index']) }}" class="sp-row" style="margin-bottom:12px;max-width:460px;">
                <input type="hidden" name="show" value="{{ $find !== '' ? $show : 'all' }}">
                <input type="search" name="q" class="form-control" value="{{ $find }}" placeholder="@lang('plans.i_find')" aria-label="@lang('plans.i_find')"><button type="submit" class="sp-btn alt"><i class="fas fa-search" aria-hidden="true"></i><span class="sr-only">@lang('plans.i_find')</span></button>
            </form>
            <div style="overflow-x:auto;"><div class="sp-tabs">
                @foreach ($C::TABS as $t)<a href="{{ action([$C, 'index'], ['show' => $t]) }}" style="text-decoration:none;"><button type="button" tabindex="-1" class="{{ $show === $t ? 'on' : '' }}">@lang('plans.tab_'.$t){{ ! empty($waiting[$t]) ? ' ('.$waiting[$t].')' : '' }}</button></a>@endforeach
            </div></div>
            @if ($rows->isEmpty())
                <p class="sp-muted">@lang('plans.i_none')</p>
            @else
                <table class="sp-table" id="pl_rows">
                    <thead><tr><th>@lang('plans.c_who')</th><th>@lang('plans.c_kind')</th><th>@lang('plans.c_when')</th><th>@lang('plans.quotation')</th><th>@lang('plans.c_state')</th></tr></thead>
                    <tbody>
                    @foreach ($rows as $r)
                        @php $q = $r->quotes->first(fn ($x) => $x->status === 'accepted') ?: $r->quotes->first(); @endphp
                        <tr>
                            <td data-l="@lang('plans.c_who')"><span><a href="{{ action([$C, 'show'], [$r->id]) }}"><b>{{ $r->name }}</b></a><br><small>{{ $r->person }}, {{ $r->phone }}</small></span></td>
                            <td data-l="@lang('plans.c_kind')"><span>@lang('bizlogin.type_'.$r->business_type)@if ($r->business)<br><small>@lang('plans.i_client')</small>@endif</span></td>
                            <td data-l="@lang('plans.c_when')">{{ $r->created_at->format('d/m/Y') }}</td>
                            <td data-l="@lang('plans.quotation')">@if ($q)<span>{{ $m($q->total) }}@if ($q->status === 'accepted' && $q->left() > 0)<br><small>@lang('plans.i_left', ['amount' => $m($q->left())])</small>@elseif ($q->status === 'sent')<br><small>@lang($q->opened_at ? 'plans.i_opened' : 'plans.i_unopened')</small>@endif</span>@else<span class="sp-muted">@lang('plans.i_noquote')</span>@endif</td>
                            <td data-l="@lang('plans.c_state')"><span class="sp-chip {{ $chip[$r->status] ?? 'grey' }}">@lang('plans.st_'.$r->status)</span></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table>
                {{ $rows->links() }}
            @endif
        </div>

        <div class="sp-card" id="lite">
            <h2>@lang('plans.l_t')</h2>
            @if ($lite)
                <p>@lang('plans.l_on', ['prices' => implode(', ', array_filter([$lite['month'] ? $m($lite['month']->price).' '.__('subpay.per_months') : null, $lite['year'] ? $m($lite['year']->price).' '.__('subpay.per_years') : null])), 'days' => $lite['trial']])
                    <a href="{{ action([\Modules\Superadmin\Http\Controllers\PackagesController::class, 'index']) }}"><b>@lang('plans.l_change')</b></a></p>
            @else<div class="sp-note warn">@lang('plans.l_off')</div>@endif
            @if ($open_free->isNotEmpty())<div class="sp-note warn" id="pl_free">@lang('plans.l_free', ['names' => $open_free->pluck('name')->implode(', ')]) <a href="{{ action([\Modules\Superadmin\Http\Controllers\PackagesController::class, 'index']) }}"><b>@lang('plans.l_change')</b></a></div>@endif
        </div>

        <div class="sp-card" id="landing">
            <h2>@lang('plans.s_t') <span class="sp-chip {{ $landing ? '' : 'grey' }}">@lang($landing ? 'plans.s_on' : 'plans.s_off')</span></h2>
            <p class="sp-muted">@lang('plans.s_s')</p>
            <div class="sp-row" style="flex-wrap:wrap;">
                <a class="sp-btn alt" target="_blank" href="{{ url('superadmin/quotations/landing') }}">@lang('plans.s_see')</a>
                <form method="POST" action="{{ action([$C, 'landing']) }}">@csrf<input type="hidden" name="on" value="{{ $landing ? 0 : 1 }}"><button type="submit" class="sp-btn {{ $landing ? 'alt' : '' }}">@lang($landing ? 'plans.s_stop' : 'plans.s_go')</button></form>
                <a class="sp-btn alt" target="_blank" href="{{ route('plus.ask') }}">@lang('plans.s_ask')</a>
            </div>
        </div>
    </div>
</section>
@endsection
