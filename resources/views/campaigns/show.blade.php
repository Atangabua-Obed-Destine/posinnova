@extends('layouts.app')
@section('title', $c->name)

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php $K = \App\Utils\Campaigns::class; $st = $K::state($c); $man = $K::mayManage(); $open = ! $c->closed_at; $u = 'campaigns/' . $c->id; $W = \App\Utils\WardStock::class; $biz = $c->business_id; $total = collect($c->costs)->sum('amount'); $kit = $man || \App\Utils\CampaignKits::mayStock(); $today = today()->toDateString(); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $c->name }} <small>{{ $c->number }}</small></h1></section>
<section class="content th-page" id="cam_page">
    <p class="cam-sub"><a href="{{ url('campaigns') }}">&larr; @lang('campaign.menu')</a></p>
    <div class="th-card"><h3><span class="th-tag {{ $st === 'now' ? 'run' : ($st === 'closed' ? 'ok' : ($st === 'after' ? 'urgent' : '')) }}">{{ __('campaign.st_' . $st) }}</span> {{ $c->starts_on->format('d/m/Y') }}{{ $c->ends_on->eq($c->starts_on) ? '' : ' – ' . $c->ends_on->format('d/m/Y') }}{{ $c->place ? ' · ' . $c->place : '' }}
            <span class="go">@if ($man && $open)<a class="btn btn-default" href="{{ url($u . '/edit') }}">@lang('messages.edit')</a>@endif @if ($man)<a class="btn btn-default" href="{{ url('campaigns/new?like=' . $c->id) }}">@lang('campaign.again')</a>@endif</span></h3>
        <p>{{ collect($c->tests)->map(fn ($t) => $K::testName($t))->implode(' · ') }}</p>
        <p class="mc-mute">{{ collect([__('campaign.names_' . $c->names), $c->partner ? __('campaign.with', ['who' => $c->partner]) : null, $c->lead ? __('campaign.led_by', ['who' => trim($c->lead->user_full_name)]) : null, $c->team])->filter()->implode(' · ') }}</p></div>
    <div class="mc-figs">
        <div><small>@lang('campaign.fg_typed')</small><b>{{ $n['typed'] }}{{ $c->target ? ' / ' . $c->target : '' }}</b></div>
        @if ($n['hiv'] !== null)<div><small>@lang('campaign.fg_apart')</small><b>{{ $n['hiv'] }}</b></div>@endif
        <div><small>@lang('campaign.fg_missing')</small><b class="{{ $missing['n'] && $st === 'after' ? 'mc-red' : '' }}">{{ $missing['n'] }}</b></div>
        <div><small>@lang('campaign.fg_need')</small><b>{{ $n['need'] }}</b></div><div><small>@lang('campaign.fg_came')</small><b>{{ $n['came'] }}</b></div><div><small>@lang('campaign.fg_open')</small><b class="{{ $n['soon'] ? 'mc-red' : '' }}">{{ $n['open'] }}</b></div>
    </div>
    @if ($n['soon'])<div class="th-warn">{{ trans_choice('campaign.al_soon', $n['soon'], ['n' => $n['soon']]) }} <a href="{{ url('campaigns/follow?show=soon&campaign=' . $c->id) }}">@lang('campaign.see_them')</a></div>@endif
    <div class="th-bar no-print">
        @if ($open)<a class="btn {{ $c->printed_to ? 'btn-default' : 'btn-primary' }}" href="{{ url($u . '/print') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('campaign.print')</a><a class="btn {{ $c->printed_to ? 'btn-primary' : 'btn-default' }}" href="{{ url($u . '/type') }}" id="cam_type"><i class="fas fa-keyboard" aria-hidden="true"></i> @lang('campaign.type')</a>
            @if ($keeper && $c->has('hiv'))<a class="btn btn-default" href="{{ url($u . '/apart') }}">@lang('campaign.type_apart')</a>@endif @endif
        <a class="btn btn-default" href="{{ url($u . '/people') }}">@lang('campaign.forms')</a><a class="btn btn-default" href="{{ url('campaigns/follow?campaign=' . $c->id) }}">@lang('campaign.tab_follow')</a>
        @if ($man || \App\Utils\Registers::mayCount('hiv'))<a class="btn btn-default" href="{{ url($u . '/report') }}">@lang('campaign.report')</a>@endif
    </div>
    @if ($missing['n'])<div class="th-card" id="cam_missing"><h3>{{ trans_choice('campaign.n_missing', $missing['n'], ['n' => $missing['n']]) }}@if ($open)<span class="go"><button type="button" class="btn btn-default" data-th-open="w_unused">@lang('campaign.not_used')</button></span>@endif</h3><p>{{ implode(', ', array_slice($missing['list'], 0, 40)) }}{{ count($missing['list']) > 40 ? '…' : '' }}</p></div>@endif

    <div class="th-card" id="cam_kits"><h3>@lang('campaign.kits') @if ($kit && $open)<span class="go"><button type="button" class="btn btn-default" data-th-open="w_kit">@lang('campaign.kit_add')</button></span>@endif</h3>
        @if ($c->kits->isEmpty())<p class="mc-mute">@lang('campaign.kits_h')</p>@endif
        @foreach ($c->kits as $k)<div class="bl-line"><div class="m"><b>{{ $k->name }}</b> @if ($k->test)<span class="th-tag">{{ $serves[$k->test] ?? $k->test }}</span>@endif
                <div>{{ __('campaign.kit_line', ['taken' => $W::qty($k->taken), 'back' => $W::qty($k->back), 'lost' => $W::qty($k->lost)]) }}</div>
                <div class="mc-mute">{{ collect([$k->batch ? __('campaign.kit_batch', ['no' => $k->batch]) : null, $k->expires_on ? __('campaign.kit_ends', ['date' => $k->expires_on->format('d/m/Y')]) : null, $k->unit_cost !== null ? __('campaign.kit_stock') : null])->filter()->implode(' · ') }}</div></div>
            @if ($kit && $open)<div class="go"><button type="button" class="btn btn-default" data-th-open="w_ks{{ $k->id }}">@lang('campaign.kit_settle')</button><button type="button" class="btn btn-default" data-th-open="w_kr{{ $k->id }}">@lang('messages.delete')</button></div>@endif</div>@endforeach
        @if ($balance)<div class="rg-tbl" style="margin-top:8px"><table class="th-tbl cam-num"><thead><tr><th>@lang('campaign.test')</th><th>@lang('campaign.kt_taken')</th><th>@lang('campaign.kt_used')</th><th>@lang('campaign.kt_back')</th><th>@lang('campaign.kt_lost')</th><th>@lang('campaign.kt_gap')</th></tr></thead><tbody>@foreach ($balance as $b)<tr><td>{{ $b['name'] }}</td><td>{{ $W::qty($b['taken']) }}</td><td>{{ $b['used'] === null ? '–' : $W::qty($b['used']) }}</td><td>{{ $W::qty($b['back']) }}</td><td>{{ $W::qty($b['lost']) }}</td><td class="{{ $b['gap'] && $st !== 'now' ? 'mc-red' : '' }}"><b>{{ $b['gap'] === null ? '–' : $W::qty($b['gap']) }}</b></td></tr>@endforeach</tbody></table></div><p class="mc-mute">@lang('campaign.kt_gap_h')</p>@endif
    </div>

    @if ($man)<div class="th-card" id="cam_end"><h3>@lang('campaign.end') @if ($open)<span class="go"><button type="button" class="btn btn-default" data-th-open="w_end">@lang('campaign.end_write')</button></span>@endif</h3><p class="mc-mute">@lang('campaign.end_h')</p>
        @if ($c->costs)<table class="th-tbl" style="max-width:520px">@foreach ($c->costs as $x)<tr><td>{{ $x['what'] }}</td><td style="text-align:right">{{ $W::money($biz, $x['amount']) }}</td></tr>@endforeach<tr><td><b>@lang('reg.total')</b></td><td style="text-align:right"><b>{{ $W::money($biz, $total) }}</b></td></tr></table>@endif
        @if ($c->remarks)<p style="white-space:pre-line">{{ $c->remarks }}</p>@endif</div>
    <div class="th-bar no-print"><button type="button" class="btn {{ $open ? 'btn-success' : 'btn-default' }}" data-th-open="w_close">{{ __($open ? 'campaign.close' : 'campaign.reopen') }}</button>@if (! $n['typed'] && ! $c->people()->exists() && $c->kits->isEmpty())<button type="button" class="btn btn-default" data-th-post="{{ url($u . '/do/delete') }}" data-q="@lang('campaign.a_delete')" id="cam_delete">@lang('messages.delete')</button>@endif</div>@endif
</section>
@if ($open)
    @component('blood.partials.win', ['id' => 'w_unused', 'title' => __('campaign.not_used'), 'url' => url($u . '/do/unused'), 'save' => __('messages.save')])
        <p class="mc-mute" style="margin-top:0">@lang('campaign.not_used_h')</p><div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'from', 'type' => 'number', 'label' => __('campaign.f_from'), 'v' => $missing['first'], 'pre' => 'un', 'max' => 5])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'to', 'type' => 'number', 'label' => __('campaign.f_to'), 'v' => $c->printed_to, 'pre' => 'un', 'max' => 5])</div></div>
        <label style="font-weight:600"><input type="checkbox" name="undo" value="1" style="width:20px;height:20px;vertical-align:-5px"> @lang('campaign.not_used_undo')</label>
    @endcomponent
    @if ($kit)
        @component('blood.partials.win', ['id' => 'w_kit', 'title' => __('campaign.kit_add'), 'url' => url($u . '/kits'), 'save' => __('messages.save'), 'cls' => 'btn-success'])
            @if ($places->isNotEmpty())@include('registers.partials.chips', ['k' => 'source', 'q' => __('campaign.kit_from'), 'opts' => ['given' => __('campaign.from_given'), 'stock' => __('campaign.from_stock')], 'v' => 'given'])
            <div data-if="source=stock" style="display:none"><div class="form-group" data-f="location_id"><label for="cam_loc">@lang('campaign.kit_place') *</label><select name="location_id" id="cam_loc" class="form-control">@foreach ($places as $id => $nm)<option value="{{ $id }}">{{ $nm }}</option>@endforeach</select><div class="err" role="alert"></div></div>
                <div class="form-group" data-f="variation_id"><label for="cam_var">@lang('campaign.kit_product') *</label><select name="variation_id" id="cam_var" class="form-control" style="width:100%"></select><p class="help-block" style="margin-bottom:0">@lang('campaign.kit_product_h')</p><div class="err" role="alert"></div></div></div>
            <div data-if="source=given">@include('registers.partials.f', ['k' => 'name', 'label' => __('campaign.kit_name'), 'need' => 1, 'pre' => 'ki'])</div>
            @else @include('registers.partials.f', ['k' => 'name', 'label' => __('campaign.kit_name'), 'need' => 1, 'pre' => 'ki']) @endif
            <div class="form-group"><label for="cam_kt">@lang('campaign.kit_for')</label><select name="test" id="cam_kt" class="form-control"><option value="">@lang('campaign.kit_other')</option>@foreach ($serves as $k => $nm)<option value="{{ $k }}">{{ $nm }}</option>@endforeach</select></div>
            <div class="row"><div class="col-xs-6 col-sm-4">@include('registers.partials.f', ['k' => 'taken', 'type' => 'number', 'label' => __('campaign.f_taken'), 'need' => 1, 'pre' => 'ki', 'max' => 6])</div><div class="col-xs-6 col-sm-4">@include('registers.partials.f', ['k' => 'batch', 'label' => __('campaign.f_batch'), 'pre' => 'ki', 'max' => 60])</div><div class="col-xs-12 col-sm-4">@include('registers.partials.f', ['k' => 'expires_on', 'type' => 'date', 'label' => __('campaign.f_expires_on'), 'pre' => 'ki'])</div></div>
        @endcomponent
        @foreach ($c->kits as $k)
            @component('blood.partials.win', ['id' => 'w_ks' . $k->id, 'title' => $k->name, 'url' => url($u . '/kits/' . $k->id . '/settle'), 'save' => __('messages.save')])<p style="margin-top:0">{{ __('campaign.kit_took', ['n' => $W::qty($k->taken)]) }}</p><div class="row"><div class="col-xs-6">@include('registers.partials.f', ['k' => 'back', 'type' => 'number', 'label' => __('campaign.f_back'), 'v' => $k->back ? $W::qty($k->back) : '', 'pre' => 'ks' . $k->id])</div><div class="col-xs-6">@include('registers.partials.f', ['k' => 'lost', 'type' => 'number', 'label' => __('campaign.f_lost'), 'v' => $k->lost ? $W::qty($k->lost) : '', 'pre' => 'ks' . $k->id])</div></div>@if ($k->transaction_id)<p class="mc-mute">@lang('campaign.kit_back_h')</p>@endif @endcomponent
            @component('blood.partials.win', ['id' => 'w_kr' . $k->id, 'title' => $k->name, 'url' => url($u . '/kits/' . $k->id . '/remove'), 'save' => __('messages.delete'), 'cls' => 'btn-danger'])<p style="margin-top:0">@lang('campaign.kit_remove_h')</p>@endcomponent
        @endforeach
    @endif
    @if ($man)
        @component('blood.partials.win', ['id' => 'w_end', 'title' => __('campaign.end'), 'url' => url($u . '/do/end'), 'save' => __('messages.save')])
            <div data-f="costs"><b>@lang('campaign.costs')</b><p class="mc-mute" style="margin:2px 0 8px">@lang('campaign.costs_h')</p>@for ($i = 0; $i < max(5, count((array) $c->costs) + 2); $i++)<div class="cam-row k"><input name="costs[{{ $i }}][what]" class="form-control" maxlength="120" placeholder="@lang('campaign.cost_what')" aria-label="@lang('campaign.cost_what')" value="{{ $c->costs[$i]['what'] ?? '' }}"><input name="costs[{{ $i }}][amount]" inputmode="decimal" class="form-control" maxlength="14" placeholder="@lang('campaign.cost_amount')" aria-label="@lang('campaign.cost_amount')" value="{{ isset($c->costs[$i]) ? (float) $c->costs[$i]['amount'] : '' }}"></div>@endfor<div class="err" role="alert"></div></div>
            @include('registers.partials.f', ['k' => 'remarks', 'type' => 'area', 'label' => __('campaign.remarks'), 'v' => $c->remarks, 'max' => 3000, 'rows' => 4])
        @endcomponent
    @endif
@endif
@if ($man)@component('blood.partials.win', ['id' => 'w_close', 'title' => __($open ? 'campaign.close' : 'campaign.reopen'), 'url' => url($u . '/do/close'), 'save' => __($open ? 'campaign.close' : 'campaign.reopen')])<p style="margin-top:0">{{ __($open ? 'campaign.close_h' : 'campaign.reopen_h') }}</p>@endcomponent @endif
@include('registers.partials.js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    var s = jQuery('#cam_var'); if (!s.length) { return; }
    s.select2({ ajax: { url: @json(url('campaigns/products')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term, location_id: document.getElementById('cam_loc').value }; }, processResults: function (d) { return { results: d.results }; } }, minimumInputLength: 2, width: '100%', dropdownParent: jQuery('#w_kit .modal-content') });
});
</script>
@endsection
