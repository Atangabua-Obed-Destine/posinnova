@extends('layouts.app')
@section('title', __('oxygen.t_bottles'))

@section('content')
@include('oxygen.style')
@php
    $O = \App\Utils\OxygenCare::class; $keep = $O::mayKeep(); $money = $O::mayMoney(); $set = fn ($k) => \App\Utils\ClinicSettings::get($bid, $k);
    $btn = fn ($s, $w) => 'data-th-open="oxb_' . $w . '" data-url="' . url('oxygen/' . ($w === 'machine' ? 'machines/' . $s->id : 'sources/' . $s->id . '/' . $w)) . '" data-v="' . e(json_encode(['who' => $O::label($s), 'bar' => $s->kind === 'bottle' ? round($O::gauge($s)) : null, 'ward' => $s->ward_id, 'name' => $s->name, 'kind' => $s->kind, 'max' => $s->max_lpm, 'bottle' => $s->kind === 'bottle'], JSON_UNESCAPED_UNICODE)) . '"';
    $ox_wards = function ($id, $on = null) use ($wards) { $h = '<select name="ward_id" id="' . $id . '" class="form-control"><option value="">' . e(__('oxygen.the_store')) . '</option>'; foreach ($wards as $k => $n) { $h .= '<option value="' . $k . '"' . ((int) $on === (int) $k ? ' selected' : '') . '>' . e($n) . '</option>'; } return $h . '</select>'; };
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('oxygen.t_bottles') <small>@lang('oxygen.sub_bottles')</small></h1></section>
<section class="content th-page" id="ox_bottles">
    @include('oxygen.tabs', ['on' => 'bottles'])
    @include('oxygen.left', ['n' => null])
    @if ($keep)
        <div class="th-bar"><button type="button" class="btn btn-success" data-th-open="oxb_receive" id="ox_receive"><i class="fas fa-truck" aria-hidden="true"></i> @lang('oxygen.do_receive')</button>
            <button type="button" class="btn btn-default oxb" data-th-open="oxb_machine" data-url="{{ url('oxygen/machines') }}" data-v="{}" id="ox_machine"><i class="fas fa-plug" aria-hidden="true"></i> @lang('oxygen.do_machine')</button></div>
    @endif
    @if ($groups->isEmpty())<div class="th-card mc-mute">@lang('oxygen.no_source')</div>@endif

    @foreach (['using' => 'fa-lungs', 'part' => 'fa-adjust', 'full' => 'fa-check-circle', 'broken' => 'fa-exclamation-triangle'] as $g => $i)
        @continue(empty($groups[$g]))
        <div class="mc-hd" id="oxg_{{ $g }}"><i class="fas {{ $i }}" aria-hidden="true"></i> {{ __('oxygen.s_' . $g . '_t') }} ({{ $groups[$g]->count() }})</div>
        <div class="th-card" style="padding:6px 12px">
            <table class="ox-tbl"><thead><tr><th>@lang('oxygen.number')</th><th>@lang('oxygen.where')</th><th>@lang('oxygen.gauge')</th><th>@lang('oxygen.lasting')</th><th></th></tr></thead><tbody>
            @foreach ($groups[$g]->sortBy(fn ($s) => [$s->ward_id ? 1 : 0, optional($s->ward)->name, $s->id]) as $s)
                @php $end = $O::endsAt($s); @endphp
                <tr data-s="{{ $s->id }}"><td><b>{{ $O::label($s) }}</b> <span class="mc-mute">{{ $O::n($s->size_l) }} L</span></td><td>{{ $s->ward ? $s->ward->name : ($g === 'using' ? $O::place($s->flows->whereNull('to_at')->first()->course) : __('oxygen.the_store')) }}@if ($g === 'using')<br><span class="mc-mute">{{ $s->flows->whereNull('to_at')->map(fn ($f) => optional(optional($f->course)->patient)->name . ' (' . $O::n($f->lpm) . ' L/min)')->implode(', ') }}</span>@endif</td>
                    <td>{{ round($O::gauge($s)) }} bar <span class="mc-mute">/ {{ $s->full_bar }}</span></td><td>@if ($end)<b class="{{ $end->lt(now()->addMinutes($O::warnMin($bid))) ? 'mc-red' : '' }}">{{ $end->lte(now()) ? __('oxygen.should_be_empty') : __('oxygen.ends', ['time' => $O::clock($end)]) }}</b>@else{{ __('oxygen.at_5', ['span' => $O::span($O::left($s) / 5)]) }}@endif</td>
                    <td class="a"><button type="button" class="btn btn-default btn-sm oxb" {!! $btn($s, 'read') !!}>@lang('oxygen.do_read')</button> @if ($g !== 'using')<button type="button" class="btn btn-default btn-sm oxb" {!! $btn($s, 'place') !!}>@lang('oxygen.do_place')</button> @if ($keep)<button type="button" class="btn btn-default btn-sm oxb" {!! $btn($s, 'gone') !!}>@lang('oxygen.do_gone')</button>@endif @endif</td></tr>
            @endforeach</tbody></table>
        </div>
    @endforeach

    @if (! empty($groups['empty']))
        <div class="mc-hd" id="oxg_empty"><i class="fas fa-undo" aria-hidden="true"></i> @lang('oxygen.s_empty_t') ({{ $groups['empty']->count() }})</div>
        <form class="th-card th-form" data-url="{{ url('oxygen/back') }}" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="mc-ch" style="margin:0">@foreach ($groups['empty'] as $s)<label><input type="checkbox" name="ids[]" value="{{ $s->id }}" {{ $keep ? 'checked' : 'disabled' }}>{{ $s->name }}<span class="mc-mute" style="font-weight:400">&nbsp;· {{ $O::n($s->size_l) }} L · {{ $s->ward ? $s->ward->name : __('oxygen.the_store') }}</span></label>@endforeach</div>
            @if ($keep)<div class="ox-row" style="margin-top:12px;align-items:flex-end"><div class="form-group" style="margin:0"><label for="ox_bn">@lang('oxygen.back_note')</label><input type="text" name="note" id="ox_bn" class="form-control" maxlength="250"></div><button type="submit" class="btn btn-success th-save" style="min-height:44px">@lang('oxygen.do_back')</button></div>@endif
        </form>
    @endif

    @if (! empty($groups['machines']))
        <div class="mc-hd" id="oxg_machines"><i class="fas fa-plug" aria-hidden="true"></i> @lang('oxygen.machines') ({{ $groups['machines']->count() }})</div>
        <div class="th-card" style="padding:6px 12px"><table class="ox-tbl"><tbody>
            @foreach ($groups['machines'] as $s)
                @php $use = $s->flows->whereNull('to_at'); @endphp
                <tr data-s="{{ $s->id }}"><td><b>{{ $s->name }}</b> <span class="mc-mute">{{ $s->kind === 'wall' ? __('oxygen.k_wall') : __('oxygen.gives', ['n' => $O::n($s->max_lpm)]) }}</span></td><td>{{ $s->ward ? $s->ward->name : __('oxygen.no_ward') }}</td>
                    <td>@if ($s->broken_at)<span class="th-tag r">@lang('oxygen.broken')</span>@elseif ($use->isNotEmpty()){{ $use->map(fn ($f) => optional(optional($f->course)->patient)->name . ' (' . $O::n($f->lpm) . ' L/min)')->implode(', ') }}@else<span class="th-tag ok">@lang('oxygen.free')</span>@endif</td>
                    <td class="a">@if ($s->broken_at)@if ($keep)<button type="button" class="btn btn-default btn-sm" data-th-post="{{ url('oxygen/sources/' . $s->id . '/works') }}">@lang('oxygen.do_works')</button>@endif @elseif ($use->isEmpty())<button type="button" class="btn btn-default btn-sm" data-th-post="{{ url('oxygen/sources/' . $s->id . '/broken') }}" data-q="@lang('oxygen.broken_q')">@lang('oxygen.do_broken')</button>@endif
                        @if ($keep)<button type="button" class="btn btn-default btn-sm oxb" {!! $btn($s, 'machine') !!}>@lang('messages.edit')</button> @if ($use->isEmpty())<button type="button" class="btn btn-default btn-sm oxb" {!! $btn($s, 'gone') !!}>@lang('oxygen.do_gone')</button>@endif @endif</td></tr>
            @endforeach</tbody></table></div>
    @endif

    @if ($keep && $came->isNotEmpty())
        <div class="mc-hd"><i class="fas fa-truck" aria-hidden="true"></i> @lang('oxygen.came')</div>
        <div class="th-card" style="padding:6px 12px"><table class="ox-tbl" id="ox_came"><tbody>@foreach ($came as $d)<tr><td><b>{{ \Carbon\Carbon::parse($d->d)->format('d/m/Y') }}</b></td><td>{{ trans_choice('oxygen.n_bottles', $d->n, ['n' => $d->n]) }} · {{ $O::n($d->size_l) }} L, {{ $d->full_bar }} bar · {{ $d->a === $d->b ? $d->a : __('oxygen.from_to', ['a' => $d->a, 'b' => $d->b]) }}</td><td>{{ $d->supplier }}@if ($money && $d->cost > 0) · {{ \App\Utils\TheatreCosts::money($d->cost) }}@endif</td><td>{{ $d->still ? __('oxygen.still', ['n' => $d->still]) : __('oxygen.all_used') }}</td></tr>@endforeach</tbody></table></div>
    @endif

    @if ($money)
        <div class="th-card" style="margin-top:18px"><h3><i class="fas fa-cog" aria-hidden="true"></i> @lang('oxygen.settings') <span class="go"><button type="button" class="btn btn-default btn-sm" data-th-show="ox_set">@lang('messages.edit')</button></span></h3>
            <p class="mc-mute" id="ox_is">{{ $set('oxy_bill') === 'none' ? __('oxygen.set_free') : __('oxygen.price_is', ['price' => \App\Utils\TheatreCosts::money($set('oxy_price')), 'per' => __('oxygen.per_' . $set('oxy_bill'))]) }}. {{ __('oxygen.set_is', ['min' => $set('oxy_warn'), 'low' => $set('oxy_low')]) }}</p>
            <form class="th-form" id="ox_set" data-url="{{ url('oxygen/settings') }}" style="display:none;margin-top:12px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                <div class="form-group" role="radiogroup" aria-label="@lang('oxygen.set_bill')"><b>@lang('oxygen.set_bill')</b><div class="mc-ch">@foreach ($O::BILL as $k)<label><input type="radio" name="oxy_bill" value="{{ $k }}" {{ $set('oxy_bill') === $k ? 'checked' : '' }}>{{ __('oxygen.bill_' . $k) }}</label>@endforeach</div></div>
                <div class="form-group" data-f="oxy_price"><label for="oxy_price">@lang('oxygen.set_price')</label><input type="text" inputmode="decimal" name="oxy_price" id="oxy_price" class="form-control" style="max-width:200px" value="{{ $set('oxy_price') ? $set('oxy_price') + 0 : '' }}"><p class="help-block">@lang('oxygen.set_price_h')</p><div class="err" role="alert"></div></div>
                <div class="ox-row"><div class="form-group" data-f="oxy_warn"><label for="oxy_warn">@lang('oxygen.set_warn')</label><select name="oxy_warn" id="oxy_warn" class="form-control">@foreach ([30, 60, 120, 180] as $m)<option value="{{ $m }}" {{ (int) $set('oxy_warn') === $m ? 'selected' : '' }}>{{ $O::span($m) }}</option>@endforeach</select></div>
                    <div class="form-group" data-f="oxy_low"><label for="oxy_low">@lang('oxygen.set_low')</label><input type="text" inputmode="numeric" name="oxy_low" id="oxy_low" class="form-control" value="{{ $set('oxy_low') }}"><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="oxy_every"><label for="oxy_every">@lang('oxygen.set_every')</label><select name="oxy_every" id="oxy_every" class="form-control">@foreach ($O::EVERY as $h)<option value="{{ $h }}" {{ (int) $set('oxy_every') === $h ? 'selected' : '' }}>{{ $h }} h</option>@endforeach</select></div></div>
                <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button></form></div>
    @endif
</section>

{{-- ============ the windows ============ --}}
@foreach (['receive' => 'do_receive', 'machine' => 'do_machine', 'read' => 'do_read', 'place' => 'do_place', 'gone' => 'do_gone'] as $w => $h)
    @continue(! $keep && in_array($w, ['receive', 'machine', 'gone'], true))
    <div class="modal fade th-win mc-win" id="oxb_{{ $w }}" tabindex="-1" role="dialog" aria-labelledby="oxb_{{ $w }}_t"><div class="modal-dialog" role="document">
        <form class="modal-content" autocomplete="off" data-url="{{ $w === 'receive' ? url('oxygen/receive') : '' }}">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="oxb_{{ $w }}_t">{{ __('oxygen.' . $h) }}</h4></div>
            <div class="modal-body"><p class="ox-who" style="font-weight:700"></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                @if ($w === 'receive')
                    <div class="ox-row"><div class="form-group" data-f="count"><label for="oxr_n">@lang('oxygen.count') *</label><input type="text" inputmode="numeric" name="count" id="oxr_n" class="form-control" maxlength="3"><div class="err" role="alert"></div></div>
                        <div class="form-group" data-f="received_on"><label for="oxr_d">@lang('oxygen.received_on')</label><input type="date" name="received_on" id="oxr_d" class="form-control" value="{{ now()->toDateString() }}" max="{{ now()->toDateString() }}"><div class="err" role="alert"></div></div></div>
                    <div class="form-group"><b>@lang('oxygen.sizes')</b><div class="mc-ch" style="margin-top:6px">@foreach ([[50, 200], [40, 150], [20, 200], [10, 200], [5, 200]] as [$z, $p])<button type="button" class="btn btn-default btn-sm ox-size" style="min-height:40px" data-z="{{ $z }}" data-p="{{ $p }}">{{ $z }} L · {{ $p }} bar</button>@endforeach</div></div>
                    <div class="ox-row"><div class="form-group" data-f="size_l"><label for="oxr_s">@lang('oxygen.size') *</label><div class="ox-num"><input type="text" inputmode="decimal" name="size_l" id="oxr_s" class="form-control" value="{{ optional($last)->size_l }}" maxlength="5"> L</div><div class="err" role="alert"></div></div>
                        <div class="form-group" data-f="full_bar"><label for="oxr_b">@lang('oxygen.full_bar') *</label><div class="ox-num"><input type="text" inputmode="numeric" name="full_bar" id="oxr_b" class="form-control" value="{{ optional($last)->full_bar }}" maxlength="3"> bar</div><div class="err" role="alert"></div></div></div>
                    <p class="help-block" id="oxr_holds" data-t="@lang('oxygen.holds')"></p>
                    <div class="form-group" data-f="ward_id"><label for="oxr_w">@lang('oxygen.put_where')</label>{!! $ox_wards('oxr_w') !!}</div>
                    <div class="ox-row"><div class="form-group" data-f="supplier"><label for="oxr_f">@lang('oxygen.supplier')</label><input type="text" name="supplier" id="oxr_f" class="form-control" list="oxr_l" maxlength="120" value="{{ optional($last)->supplier }}"><datalist id="oxr_l">@foreach ($suppliers as $x)<option value="{{ $x }}">@endforeach</datalist></div>
                        <div class="form-group" data-f="cost"><label for="oxr_c">@lang('oxygen.cost')</label><input type="text" inputmode="decimal" name="cost" id="oxr_c" class="form-control" value="{{ $money && optional($last)->cost ? $last->cost + 0 : '' }}"><div class="err" role="alert"></div></div></div>
                    <p class="mc-mute">@lang('oxygen.numbers_h')</p>
                @elseif ($w === 'machine')
                    <div class="form-group mc-ch"><label><input type="radio" name="kind" value="machine" checked>@lang('oxygen.k_machine')</label><label><input type="radio" name="kind" value="wall">@lang('oxygen.k_wall')</label></div>
                    <div class="form-group" data-f="name"><label for="oxm_n">@lang('oxygen.name') *</label><input type="text" name="name" id="oxm_n" class="form-control" maxlength="60" placeholder="@lang('oxygen.name_ph')"><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="max_lpm"><label for="oxm_x">@lang('oxygen.max_lpm')</label><div class="ox-num"><input type="text" inputmode="decimal" name="max_lpm" id="oxm_x" class="form-control" maxlength="5"> L/min</div><p class="help-block">@lang('oxygen.max_lpm_h')</p><div class="err" role="alert"></div></div>
                    <div class="form-group"><label for="oxm_w">@lang('oxygen.where')</label>{!! $ox_wards('oxm_w') !!}</div>
                @elseif ($w === 'read')
                    <div class="form-group" data-f="bar"><label for="oxg_b">@lang('oxygen.gauge_shows')</label><div class="ox-num"><input type="text" inputmode="decimal" name="bar" id="oxg_b" class="form-control" maxlength="5"> bar</div><p class="help-block ox-exp" data-t="@lang('oxygen.gauge_exp')"></p><div class="mc-ch"><label><input type="checkbox" name="flat" value="1">@lang('oxygen.old_empty')</label></div><div class="err" role="alert"></div></div>
                    <p class="mc-mute">@lang('oxygen.read_h')</p>
                @elseif ($w === 'place')
                    <div class="form-group"><label for="oxl_w">@lang('oxygen.put_where')</label>{!! $ox_wards('oxl_w') !!}</div>
                @else
                    <div class="form-group" data-f="gone_why" role="radiogroup" aria-label="@lang('oxygen.why')"><b>@lang('oxygen.why') *</b><div class="mc-ch">@foreach ($O::GONE as $k)<label><input type="radio" name="gone_why" value="{{ $k }}">{{ __('oxygen.gone_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="gone_note" style="margin:0"><label for="oxx_n">@lang('oxygen.note')</label><input type="text" name="gone_note" id="oxx_n" class="form-control" maxlength="250"><div class="err" role="alert"></div></div>
                @endif
                @include('theatre.partials.ask')
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
        </form></div></div>
@endforeach
<script>
// PosInnova: the bottles of oxygen: one window serves every line; the size says how much a bottle holds
(function () {
    function n(v) { v = parseFloat(String(v || '').replace(',', '.')); return isNaN(v) ? 0 : v; }
    function holds() { var s = document.getElementById('oxr_s'), h = document.getElementById('oxr_holds'); if (! s) { return; } var l = n(s.value) * n(document.getElementById('oxr_b').value); h.textContent = l ? h.dataset.t.split(':litres').join(Math.round(l).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ' ')).split(':m3').join(String(Math.round(l / 100) / 10)).split(':h').join(Math.floor(l / 300)) : ''; }
    document.addEventListener('input', function (e) { if (e.target.closest('#oxb_receive')) { holds(); } });
    document.addEventListener('click', function (e) {
        var z = e.target.closest('.ox-size'); if (z) { document.getElementById('oxr_s').value = z.dataset.z; document.getElementById('oxr_b').value = z.dataset.p; holds(); return; }
        var b = e.target.closest('.oxb'); if (! b) { return; }
        var f = document.querySelector('#' + b.dataset.thOpen + ' form'), v = JSON.parse(b.dataset.v), q = function (k) { return f.querySelector('[name="' + k + '"]'); }, x = f.querySelector('.ox-exp'), go = f.querySelector('.th-save'), ask = f.querySelector('.th-askbox');
        f.reset(); f.dataset.url = b.dataset.url; delete f.dataset.sure; ask.style.display = 'none'; go.dataset.t = go.dataset.t || go.textContent; go.textContent = go.dataset.t; go.disabled = false; f.querySelector('.ox-who').textContent = v.who || '';
        if (x) { x.textContent = x.dataset.t.split(':bar').join(v.bar); } if (q('ward_id')) { q('ward_id').value = v.ward || ''; } if (q('name')) { q('name').value = v.name || ''; q('max_lpm').value = v.max || ''; f.querySelector('[name=kind][value=' + (v.kind === 'wall' ? 'wall' : 'machine') + ']').checked = true; }
    }, true);
    holds();
})();
</script>
@include('theatre.partials.js')
@endsection
