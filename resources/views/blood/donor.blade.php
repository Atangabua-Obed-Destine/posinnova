@extends('layouts.app')
@section('title', $d->name)

@section('content')
@include('theatre.partials.style')
@php [$state, $from, $why] = $can; $B = \App\Utils\BloodBank::class; $name = fn ($u) => trim((string) optional($u)->user_full_name); @endphp
<section class="content th-page" style="max-width:900px" id="bl_donor">
    <div class="th-card">
        <div class="th-bar" style="margin-bottom:6px"><a href="{{ url('blood-bank/donors') }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('blood.tab_donors')</a>
            <button type="button" class="btn btn-default btn-sm push" data-th-open="w_donor">@lang('messages.edit')</button>@if ($d->given->isNotEmpty())<a class="btn btn-default btn-sm" target="_blank" href="{{ url('blood-bank/donors/' . $d->id . '/card') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('blood.card')</a>@endif</div>
        <div><span class="th-big">{{ $d->name }}</span> @if ($d->blood_group)<span class="bl-g" style="font-size:18px">{{ $d->blood_group }}</span>@endif
            @if ($state === 'ok')<span class="th-tag ok">@lang('blood.can_give')</span>@elseif ($state === 'later')<span class="th-tag urgent">{{ __('blood.from_day', ['date' => $from->format('d/m/Y')]) }}</span>@else<span class="th-tag r">@lang('blood.fit_never')</span>@endif</div>
        <div class="mc-mute">{{ collect([$d->sex ? __($d->sex === 'M' ? 'blood.man' : 'blood.woman') : null, $d->age !== null ? __('theatre.p_age', ['n' => $d->age]) : null, $d->phone, $d->id_number, $d->address])->filter()->implode(' · ') }}</div>
        @if ($why)<p>{{ $why }}</p>@endif
        @if ($state === 'ok')<p><a class="btn btn-success" style="min-height:42px" href="{{ url('blood-bank/donate?donor_id=' . $d->id) }}">@lang('blood.gives_today')</a></p>@endif
    </div>
    @foreach ($d->donations->where('call_back', true)->whereNull('told_at') as $x)
        <div class="th-card warn"><h3><i class="fas fa-user-clock mc-amber" aria-hidden="true"></i> @lang('blood.must_tell')</h3><p>@lang('blood.must_tell_h')</p><p><button type="button" class="btn btn-primary" style="min-height:42px" data-th-post="{{ url('blood-bank/donations/' . $x->id . '/told') }}" data-q="@lang('blood.told_q')">@lang('blood.told')</button></p></div>
    @endforeach
    <div class="th-card"><h3>{{ trans_choice('blood.times_given', $d->given->count(), ['n' => $d->given->count()]) }}</h3>
        @forelse ($d->donations as $x)
            <div class="bl-line"><div class="m"><b>{{ $x->came_at->format('d/m/Y H:i') }}</b> · @if ($x->outcome === 'given')<b class="mc-green">@lang('blood.gave')</b> @foreach ($x->bags as $g)<a href="{{ url('blood-bank/bags/' . $g->id) }}">{{ $g->number }}</a> <span class="mc-mute">({{ __('blood.st_' . $g->status) }})</span>{{ $loop->last ? '' : ', ' }}@endforeach @else<b class="mc-amber">@lang('blood.did_not')</b> {{ $x->refused_why }}@endif
                <div class="mc-mute">{{ collect([$x->patient ? __('blood.for_name', ['name' => $x->patient->name]) : __('blood.kind_free'), $x->weight ? ($x->weight + 0) . ' kg' : null, $x->hb ? __('blood.hb_is', ['n' => $x->hb + 0]) : null, $x->bp_systolic ? $x->bp_systolic . '/' . $x->bp_diastolic : null, $x->why_anyway, $x->donor_unwell, $name($x->by)])->filter()->implode(' · ') }}</div>
                @if ($x->told_at)<div class="mc-mute">{{ __('blood.told_by', ['name' => $name($x->teller), 'date' => $x->told_at->format('d/m/Y')]) }}</div>@endif</div></div>
        @empty<p class="mc-mute">@lang('blood.nothing')</p>@endforelse
    </div>
    @if ($d->notes)<div class="th-card"><h3>@lang('blood.changes')</h3><p style="white-space:pre-line">{{ $d->notes }}</p></div>@endif
</section>
@component('blood.partials.win', ['id' => 'w_donor', 'title' => __('messages.edit'), 'url' => url('blood-bank/donors/' . $d->id), 'save' => __('messages.save')])
    <div class="row">
        <div class="col-sm-8"><div class="form-group" data-f="name"><label for="ed_n">@lang('blood.f_name') *</label><input type="text" class="form-control" name="name" id="ed_n" value="{{ $d->name }}" maxlength="140"><div class="err" role="alert"></div></div></div>
        <div class="col-sm-4"><div class="form-group"><label for="ed_p">@lang('blood.f_phone')</label><input type="tel" class="form-control" name="phone" id="ed_p" value="{{ $d->phone }}" maxlength="30"></div></div>
        <div class="col-xs-6 col-sm-4"><div class="form-group"><label for="ed_s">@lang('blood.f_sex')</label><select class="form-control" name="sex" id="ed_s"><option value="M" {{ $d->sex === 'M' ? 'selected' : '' }}>@lang('blood.man')</option><option value="F" {{ $d->sex === 'F' ? 'selected' : '' }}>@lang('blood.woman')</option></select></div></div>
        <div class="col-xs-6 col-sm-4"><div class="form-group" data-f="age"><label for="ed_a">@lang('blood.f_age')</label><input type="text" inputmode="numeric" class="form-control" name="age" id="ed_a" value="{{ $d->age }}" maxlength="2"><div class="err" role="alert"></div></div></div>
        <div class="col-xs-12 col-sm-4"><div class="form-group"><label for="ed_i">@lang('blood.f_id_number')</label><input type="text" class="form-control" name="id_number" id="ed_i" value="{{ $d->id_number }}" maxlength="50"></div></div>
        <div class="col-xs-12"><div class="form-group"><label for="ed_ad">@lang('blood.f_address')</label><input type="text" class="form-control" name="address" id="ed_ad" value="{{ $d->address }}" maxlength="180"></div></div>
    </div>
    <label>@lang('blood.may_give')</label><div class="mc-ch" style="margin-top:2px">@foreach (['ok', 'later', 'never'] as $k)<label class="{{ $k === 'never' ? 'b' : '' }}"><input type="radio" name="fit" value="{{ $k }}" {{ $d->fit === $k ? 'checked' : '' }}>{{ __('blood.fit_' . $k) }}</label>@endforeach</div>
    <div data-if="fit=later" style="{{ $d->fit === 'later' ? '' : 'display:none' }}"><div class="form-group" data-f="fit_from" style="margin-top:10px"><label for="ed_f">@lang('blood.from_when') *</label><input type="date" class="form-control" style="max-width:200px" name="fit_from" id="ed_f" value="{{ optional($d->fit_from)->toDateString() }}"><div class="err" role="alert"></div></div></div>
    <div class="form-group" data-f="fit_why" style="margin-top:10px"><label for="ed_w">@lang('blood.why_change')</label><input type="text" class="form-control" name="fit_why" id="ed_w" maxlength="240"><div class="err" role="alert"></div></div>
@endcomponent
@include('blood.partials.js')
@endsection
