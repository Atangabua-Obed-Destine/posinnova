@extends('layouts.app')
@section('title', __('opshare.rules'))

@section('content')
@include('theatre.partials.style')
@include('theatre.shares.style')
@php
    $S = \App\Utils\StaffShares::class;
    $set = fn ($k) => \App\Utils\ClinicSettings::get($bid, $k);
    $num = fn ($r) => $r && $r->kind !== 'none' ? ($r->kind === 'pct' ? $S::pct($r->amount) : (new \App\Utils\Util())->num_f($r->amount)) : '';
    $on = $S::on($bid);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('opshare.rules') <small>@lang('opshare.title')</small></h1></section>
<section class="content th-page" id="ss_rules_page">
    @if ($on)<div class="th-bar"><a href="{{ url('theatre/shares') }}" class="btn btn-default"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('opshare.back')</a></div>
    @elseif (\App\Utils\TheatreSafety::mayPlan())@include('theatre.partials.tabs', ['on' => 'shares'])@endif
    <form class="th-form" id="ss_form" data-url="{{ url('theatre/shares/rules') }}" autocomplete="off">
        <div class="th-card"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <label class="ss-tick" style="margin:0;font-size:16px"><input type="checkbox" name="share_on" id="ss_on" value="1" {{ $set('share_on') ? 'checked' : '' }}><span>@lang('opshare.on')<small>@lang('opshare.on_h')</small></span></label>
        </div>
        <div class="th-card">
            <h3>@lang('opshare.roles')</h3><p class="mc-mute">@lang('opshare.roles_h')</p>
            <div style="margin-top:8px">
            @foreach ($S::ROLES as $role)
                @php $r = $usual[$role] ?? null; $k = optional($r)->kind ?: 'none'; $rb = $r && $r->kind === 'pct' ? $r->base : ($role === 'anaesthetist' ? 'anaesthesia' : 'operation'); @endphp
                <div class="ss-rule" data-role="{{ $role }}" data-f="r_{{ $role }}"><b>{{ __('opshare.role_' . $role) }}</b>
                    <select class="form-control k" name="r[{{ $role }}][kind]" aria-label="{{ __('opshare.role_' . $role) }}: @lang('opshare.kind')">@foreach ($S::KINDS as $x)<option value="{{ $x }}" {{ $k === $x ? 'selected' : '' }}>{{ __('opshare.kind_' . $x) }}</option>@endforeach</select>
                    <div class="input-group a"><input type="text" inputmode="decimal" class="form-control" name="r[{{ $role }}][amount]" value="{{ $num($r) }}" maxlength="15" aria-label="{{ __('opshare.role_' . $role) }}: @lang('opshare.amount')"><span class="input-group-addon u"></span></div>
                    <select class="form-control b" name="r[{{ $role }}][base]" aria-label="{{ __('opshare.role_' . $role) }}: @lang('opshare.base')">@foreach ($S::BASES as $x)<option value="{{ $x }}" {{ $rb === $x ? 'selected' : '' }}>{{ __('opshare.base_' . $x) }}</option>@endforeach</select>
                    <span class="ex"></span><div class="err" role="alert"></div></div>
            @endforeach
            </div>
            @if ($example)<p style="border-top:1px solid #eef2f6;padding-top:10px"><span class="mc-mute">{{ __('opshare.example', ['op' => $example->name, 'price' => $S::money($example->fee + $example->anaesthesia_fee)]) }}</span> <b id="ss_ex_left"></b></p>@endif
        </div>
        <div class="th-card">
            <h3>@lang('opshare.when')</h3>
            <div class="mc-ch">@foreach ($S::WHEN as $k)<label><input type="radio" name="share_when" value="{{ $k }}" {{ $set('share_when') === $k ? 'checked' : '' }}>{{ __('opshare.when_' . $k) }}</label>@endforeach</div>
            <label class="ss-tick" style="margin-top:16px"><input type="checkbox" name="share_less_items" value="1" {{ $set('share_less_items') ? 'checked' : '' }}><span>@lang('opshare.less_items')<small>@lang('opshare.less_items_h')</small></span></label>
            <label class="ss-tick"><input type="checkbox" name="share_show" value="1" {{ $set('share_show') ? 'checked' : '' }}><span>@lang('opshare.show')<small>@lang('opshare.show_h')</small></span></label>
            @if ($payroll)<input type="hidden" name="has_taxed" value="1"><label class="ss-tick"><input type="checkbox" name="share_taxed" value="1" {{ $taxed ? 'checked' : '' }}><span>@lang('opshare.taxed')</span></label>@endif
            <button type="submit" class="btn btn-success th-save" style="margin-top:16px;min-height:44px;min-width:130px">@lang('messages.save')</button>
        </div>
    </form>

    <div class="th-card" id="more">
        <h3>@lang('opshare.more')</h3><p class="mc-mute">@lang('opshare.more_h')</p>
        @if ($more->isEmpty())<p>@lang('opshare.more_none')</p>@endif
        <div style="margin-top:8px">
        @foreach ($more as $r)
            <div class="ss-line"><div class="m"><b>{{ __('opshare.role_' . $r->role) }}: {{ $S::ruleWords($r->kind, $r->amount, $r->base) }}</b><small>{{ $r->user_id ? trim((string) optional($r->person)->user_full_name) : __('opshare.all_people') }} · {{ $r->procedure_id ? optional($r->procedure)->name : __('opshare.all_ops') }}</small></div>
                <div class="x"><button type="button" class="btn btn-default btn-sm" data-q="@lang('opshare.remove_q')" data-th-post="{{ url('theatre/shares/exceptions/' . $r->id . '/remove') }}">@lang('opshare.remove')</button></div></div>
        @endforeach
        </div>
        <button type="button" class="btn btn-default" data-th-show="ss_more" style="margin-top:10px;min-height:42px"><i class="fas fa-plus" aria-hidden="true"></i> @lang('opshare.more_add')</button>
        <form class="th-form" id="ss_more" data-url="{{ url('theatre/shares/exceptions') }}" style="display:none;margin-top:14px;border-top:1px solid #e5e7eb;padding-top:14px" autocomplete="off">
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="row">
                <div class="col-sm-4"><div class="form-group" data-f="role"><label for="sx_r">@lang('opshare.role')</label><select name="role" id="sx_r" class="form-control">@foreach ($S::ROLES as $x)<option value="{{ $x }}">{{ __('opshare.role_' . $x) }}</option>@endforeach</select><div class="err" role="alert"></div></div></div>
                <div class="col-sm-4"><div class="form-group" data-f="for"><label for="sx_p">@lang('opshare.which_op')</label><select name="procedure_id" id="sx_p" class="form-control"><option value="">@lang('opshare.all_ops')</option>@foreach ($procedures as $p)<option value="{{ $p->id }}">{{ $p->name }}</option>@endforeach</select><div class="err" role="alert"></div></div></div>
                <div class="col-sm-4"><div class="form-group"><label for="sx_u">@lang('opshare.which_person')</label><select name="user_id" id="sx_u" class="form-control"><option value="">@lang('opshare.all_people')</option>@foreach ($people as $u)<option value="{{ $u->id }}">{{ trim($u->user_full_name) }}</option>@endforeach</select></div></div>
            </div>
            <div class="ss-rule" data-f="amount" style="border:0;padding-top:0"><b>@lang('opshare.kind')</b>
                <select class="form-control k" name="kind" aria-label="@lang('opshare.kind')">@foreach (['pct', 'fixed', 'none'] as $x)<option value="{{ $x }}">{{ __('opshare.kind_' . $x) }}</option>@endforeach</select>
                <div class="input-group a"><input type="text" inputmode="decimal" class="form-control" name="amount" maxlength="15" aria-label="@lang('opshare.amount')"><span class="input-group-addon u"></span></div>
                <select class="form-control b" name="base" aria-label="@lang('opshare.base')">@foreach ($S::BASES as $x)<option value="{{ $x }}">{{ __('opshare.base_' . $x) }}</option>@endforeach</select>
                <span class="ex"></span><div class="err" role="alert"></div></div>
            <button type="submit" class="btn btn-success th-save" style="margin-top:6px;min-height:42px">@lang('messages.save')</button>
        </form>
    </div>
</section>
<script>
// what each rule gives, said while it is written
(function () {
    var OP = {{ (float) optional($example)->fee }}, AN = {{ (float) optional($example)->anaesthesia_fee }}, ZERO = {!! json_encode($S::money(0)) !!}, SEP = {!! json_encode(session('currency.thousand_separator', ' ')) !!}, DEC = {!! json_encode(session('currency.decimal_separator', '.')) !!};
    var T = {!! json_encode(['left' => __('opshare.example_left'), 'over' => __('opshare.example_over')]) !!}, CUR = {!! json_encode(session('currency.symbol', '')) !!}, page = document.getElementById('ss_rules_page');
    function money(n) { return ZERO.replace(/0([.,]0+)?/, Math.round(n).toString().replace(/\B(?=(\d{3})+(?!\d))/g, SEP)); }
    function read(v, pct) { v = v.trim(); return parseFloat(pct ? v.replace(',', '.') : v.split(SEP).join('').replace(/\s/g, '').replace(DEC, '.')) || 0; }
    function look() {
        var sum = 0, phone = window.innerWidth < 761;
        [].forEach.call(document.querySelectorAll('.ss-rule'), function (r) {
            var k = r.querySelector('.k').value, a = r.querySelector('.a'), b = r.querySelector('.b'), n = read(a.querySelector('input').value, k === 'pct'), base = { operation: OP, anaesthesia: AN, total: OP + AN }[b.value], v = k === 'pct' ? base * n / 100 : (k === 'fixed' ? n : 0);
            a.style[phone ? 'display' : 'visibility'] = k === 'none' ? (phone ? 'none' : 'hidden') : ''; b.style[phone ? 'display' : 'visibility'] = k === 'pct' ? '' : (phone ? 'none' : 'hidden');
            r.querySelector('.u').textContent = k === 'pct' ? '%' : CUR; if (OP + AN > 0) { r.querySelector('.ex').textContent = v > 0 ? '= ' + money(v) : ''; } if (r.dataset.role) { sum += v; }
        });
        var e = document.getElementById('ss_ex_left'); if (e) { var over = sum > OP + AN; e.textContent = over ? T.over : T.left.replace(':amount', money(OP + AN - sum)); e.className = over ? 'mc-red' : ''; }
    }
    page.addEventListener('input', look); page.addEventListener('change', look); look();
})();
</script>
@include('theatre.partials.js')
@endsection
