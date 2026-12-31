@extends('layouts.app')
@section('title', __('campaign.tab_slip'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php $K = \App\Utils\Campaigns::class; $R = \App\Utils\Registers::class; [$c, $no, $p] = $x ?: [null, null, null]; $yrs = $p && $p->age_months !== null ? ($p->age_months < 24 ? 'm' : 'y') : 'y'; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('campaign.tab_slip')</h1></section>
<section class="content th-page rg-page" id="cam_slip">
    @include('campaigns.tabs', ['on' => 'slip'])
    <div class="th-card now"><form method="GET"><label for="slip_code" style="font-size:16px">@lang('campaign.slip_q')</label><div style="display:flex;gap:8px;flex-wrap:wrap"><input name="code" id="slip_code" class="form-control cam-no" style="max-width:240px;text-transform:uppercase" maxlength="16" placeholder="A1-0045-K" value="{{ $code }}" {{ $x ? '' : 'autofocus' }}><button class="btn btn-primary btn-lg">@lang('blood.search')</button></div><p class="help-block" style="margin-bottom:0">@lang('campaign.slip_h')</p></form></div>
    @if ($code !== '' && ! $x)<div class="th-warn" role="alert">@lang('campaign.e_slip')</div>@endif
    @if ($x && $p && $p->contact_id)<div class="th-card"><h3>{{ __('campaign.came_on', ['date' => optional($p->arrived_at)->format('d/m/Y'), 'name' => optional($p->patient)->name]) }}<span class="go">@can('visit.create')<a class="btn btn-primary" href="{{ url('visits/create?contact_id=' . $p->contact_id) }}">@lang('clinic.check_in_patient')</a>@endcan</span></h3></div>
    @elseif ($x)
        <form class="th-form" id="slip_form" data-url="{{ url('campaigns/slip') }}" autocomplete="off"><input type="hidden" name="code" value="{{ $K::slip($c, $no) }}">
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="th-card"><h3>{{ $K::slip($c, $no) }} <span class="th-sub">{{ $p && $p->sex ? collect([$p->name, __('reg.sex_' . $p->sex), $K::age($p->age_months), $p->seen_on->format('d/m/Y')])->filter()->implode(' · ') : __('campaign.slip_not_typed') }}</span></h3>
                <p class="mc-mute" style="margin-bottom:10px">@lang('campaign.slip_same')</p>
                @include('registers.partials.chips', ['k' => 'which', 'q' => __('campaign.slip_file'), 'opts' => ['file' => __('campaign.has_file'), 'new' => __('campaign.new_file')], 'v' => $same->isNotEmpty() ? 'file' : null, 'need' => 1])
                <div data-if="which=file" style="display:none">@if ($same->isNotEmpty())<p style="font-weight:600">@lang('campaign.same_phone') {{ $same->map(fn ($s) => $s->name . ' (' . $R::line($s, false) . ')')->implode('; ') }}</p>@endif @include('registers.partials.find', ['k' => 'contact_id', 'label' => __('reg.patient'), 'p' => $same->count() === 1 ? $same->first() : null])</div>
                <div data-if="which=new" style="display:none"><div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'name', 'label' => __('campaign.person_name'), 'v' => optional($p)->name, 'need' => 1, 'max' => 150])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('campaign.phone'), 'v' => optional($p)->phone, 'max' => 40])</div></div>
                    <div class="row"><div class="col-sm-6">@include('registers.partials.chips', ['k' => 'sex', 'q' => __('reg.pp_sex'), 'opts' => ['F' => __('reg.sex_F'), 'M' => __('reg.sex_M')], 'v' => optional($p)->sex, 'plain' => 1, 'need' => 1])</div><div class="col-sm-6"><div class="form-group" data-f="age"><label for="sl_age">@lang('campaign.age') *</label><div style="display:flex;gap:6px;max-width:230px"><input name="age" id="sl_age" class="form-control" inputmode="numeric" maxlength="3" value="{{ $p && $p->age_months !== null ? ($yrs === 'm' ? $p->age_months : intdiv($p->age_months, 12)) : '' }}"><select name="age_unit" class="form-control" aria-label="@lang('campaign.age_unit')"><option value="y">@lang('campaign.years')</option><option value="m" {{ $yrs === 'm' ? 'selected' : '' }}>@lang('campaign.months')</option></select></div><div class="err" role="alert"></div></div></div></div></div>
                @include('theatre.partials.ask')<button type="submit" class="btn btn-success btn-lg th-save">@lang('campaign.slip_go')</button></div>
        </form>
    @endif
</section>
@include('registers.partials.js')
@endsection
