@extends('layouts.app')
@section('title', $p->name . ' · ' . __('dental.menu'))

@section('content')
@include('acts.style')
@php
    $D = \App\Utils\DentalCare::class; $B = \App\Utils\ActBill::class; $C = \App\Utils\ClinicProcedures::class; $u = url('dental/' . $p->id); $pd = $p->patientDetails; $me = auth()->user();
    $open = $items->filter(fn ($i) => $D::open($i))->values(); $done = $items->filter(fn ($i) => $i->done_at || $i->dropped_at)->sortByDesc(fn ($i) => $i->done_at ?: $i->dropped_at); $pays = $items->mapWithKeys(fn ($i) => [$i->id => $D::pay($i)]);
    $asked = $D::asked($file); $risks = $D::risks($file); $al = \App\Utils\ClinicAllergies::summary($pd); $tone = ['none' => '', 'free' => 'ok', 'due' => 'urgent', 'partial' => 'urgent', 'paid' => 'ok'];
    $own = $open->filter(fn ($i) => $D::code($i->act) === '' && $i->teeth)->pluck('id')->implode('|'); $prices = \App\Utils\PatientPrice::canSet(); $actOpts = $acts->mapWithKeys(fn ($a) => [$a->id => $C::displayName($a) . ' · ' . $B::money($a->fee)]);
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $p->name }} <small>{{ collect([optional($pd)->file_number, optional($pd)->date_of_birth ? \App\Utils\Registers::ageWords(\Carbon\Carbon::parse($pd->date_of_birth)) : null, $p->mobile])->filter()->implode(' · ') }}</small></h1></section>
<section class="content th-page" id="dn_page">
    <p class="no-print"><a href="{{ url('dental') }}">&larr; @lang('dental.menu')</a>@can('patient.view') · <a href="{{ url('patients/' . $p->id) }}">@lang('dental.the_file')</a>@endcan</p>
    @if ($al['text'] !== '' && $al['status'] !== 'none')<div class="ac-strip"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> <b>@lang('lang_v1.known_allergies'):</b> {{ $al['text'] }}</div>@endif
    @if ($risks)<div class="ac-strip" id="dn_risks"><b>@lang('dental.careful'):</b> {{ implode(', ', $risks) }}{{ $file->health_note ? ' · ' . $file->health_note : '' }}</div>@endif
    @if ($work)
    <div class="th-bar no-print">
        <button type="button" class="btn btn-success" data-th-open="w_work" id="dn_work"><i class="fas fa-check" aria-hidden="true"></i> @lang('dental.do_work')</button>
        <button type="button" class="btn btn-primary" data-th-open="w_plan" id="dn_plan"><i class="fas fa-plus" aria-hidden="true"></i> @lang('dental.do_plan')</button>
        <button type="button" class="btn {{ $asked ? 'btn-default' : 'btn-warning' }}" data-th-open="w_health" id="dn_health">{{ $asked ? __('dental.asked_on', ['date' => $file->health_at->format('d/m/Y')]) : __('dental.do_health') }}</button>
        <button type="button" class="btn btn-default" data-th-open="w_next">{{ $file->next_on ? __('dental.next_is', ['date' => $file->next_on->format('d/m/Y')]) : __('dental.do_next') }}</button>
        @if ($file->next_on && ($wa = $D::reminder($file, $clinic)))<a class="btn btn-default" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" style="color:#15803d" aria-hidden="true"></i> @lang('dental.remind')</a>@endif
    </div>@endif
    <div class="th-card" id="dn_chart"><h3>@lang('dental.h_chart')</h3>@if ($work)<p class="mc-mute no-print" style="margin:2px 0 10px">@lang('dental.tap')</p>@endif
        @include('dental.chart', ['tap' => $work])
        <div class="tt-key"><span><i style="background:#dc2626"></i>@lang('dental.key_need')</span><span><i style="background:#2563eb"></i>@lang('dental.key_fixed')</span><span><i style="background:#d97706"></i>@lang('dental.s_watch')</span><span><b style="color:#64748b">&times;</b> @lang('dental.s_missing')</span></div>
        @if ($marks->isNotEmpty())<details {{ $marks->count() <= 8 ? 'open' : '' }} id="dn_marks"><summary>{{ trans_choice('dental.n_marks', $marks->count(), ['n' => $marks->count()]) }}</summary>
            @foreach ($marks->sortBy('tooth') as $m)<div class="bl-line"><div class="m"><b>{{ $m->tooth }}</b> <span class="th-tag {{ ['need' => 'r', 'fixed' => 'side', 'gone' => ''][$D::kind($m->state)] }}">{{ $D::markWords($m) }}</span> {{ $m->note }}<div class="mc-mute">{{ $D::toothWords($m->tooth) }} · {{ $m->created_at->format('d/m/Y') }}</div></div>
                @if ($work)<div class="go no-print"><button type="button" class="btn btn-default btn-sm" data-th-open="w_unmark" data-set="{{ json_encode(['mark' => $m->id, 'what_mark' => $m->tooth . ' · ' . $D::markWords($m)]) }}">@lang('dental.no_more')</button></div>@endif</div>@endforeach</details>@endif
    </div>
    <div class="th-card" id="dn_items"><h3>@lang('dental.h_plan')<span class="go no-print">@if ($open->isNotEmpty())<a class="btn btn-default" href="{{ $u }}/paper/plan" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('dental.paper_plan')</a>@endif</span></h3>
        @if ($open->isEmpty())<p class="mc-mute">@lang('dental.no_plan')</p>@else
        <form class="th-form" data-url="{{ $u }}/bill" id="dn_bill">@php $can = $open->contains(fn ($i) => $pays[$i->id] === 'none' && $i->price > 0); @endphp
        <div data-f="items"><div class="err" role="alert"></div></div>
        @foreach ($open as $i)<div class="bl-line"><div class="m">@if ($work && $pays[$i->id] === 'none' && $i->price > 0)<label style="display:flex;gap:10px;align-items:center;margin:0;cursor:pointer"><input type="checkbox" name="items[]" value="{{ $i->id }}" style="width:20px;height:20px;margin:0;flex:none"><b>{{ $D::itemWords($i) }}</b></label>@else<b>{{ $D::itemWords($i) }}</b>@endif
                <div>{{ $B::money($i->price) }} <span class="th-tag {{ $tone[$pays[$i->id]] }}">{{ __('dental.p_' . $pays[$i->id]) }}</span> @if ($i->step === 1)<span class="th-tag r">@lang('dental.step_1')</span>@elseif ($i->step === 3)<span class="th-tag">@lang('dental.step_3')</span>@endif @if ($i->works->isNotEmpty())<span class="th-tag run">{{ trans_choice('dental.begun', $i->works->count(), ['n' => $i->works->count()]) }}</span>@endif {{ $i->note }}@if ($i->price_why) <span class="mc-mute">({{ $i->price_why }})</span>@endif</div></div>
            @if ($work)<div class="go no-print"><button type="button" class="btn btn-success" data-th-open="w_work" data-set="{{ json_encode(['item' => $i->id]) }}">@lang('dental.do_it')</button><button type="button" class="btn btn-default" data-th-open="w_drop" data-set="{{ json_encode(['item' => $i->id, 'what_item' => $D::itemWords($i)]) }}">@lang('dental.drop')</button></div>@endif</div>@endforeach
        <div class="ac-tot"><span>@lang('dental.total') <b>{{ $B::money($open->sum('price')) }}</b></span>@if ($work && $can)<button type="submit" class="btn btn-primary th-save">@lang('dental.to_bill')</button>@endif</div>
        @if ($work && $can)<p class="mc-mute">@lang('dental.to_bill_h')</p>@endif<div class="alert alert-danger th-msg" role="alert" style="display:none"></div></form>@endif
    </div>
    @if ($works->isNotEmpty() || $done->isNotEmpty())<div class="th-card" id="dn_works"><h3>@lang('dental.h_done')@if ($works->whereNull('struck_at')->where('after', 'missing')->isNotEmpty())<span class="go no-print"><a class="btn btn-default" href="{{ $u }}/paper/advice" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('dental.paper_advice')</a></span>@endif</h3>
        @foreach ($works as $w)<div class="bl-line {{ $w->struck_at ? 'ac-struck' : '' }}"><div class="m"><b>{{ $w->worked_at->format('d/m/Y') }}{{ $w->item ? ' · ' . $D::itemWords($w->item) : '' }}</b> @if ($w->finished)<span class="th-tag ok">@lang('dental.finished')</span>@elseif ($w->item)<span class="th-tag run">@lang('dental.goes_on')</span>@endif
                @if ($w->item && $w->finished && ! $w->struck_at && $pays->get($w->item_id) !== 'free')<span class="th-tag {{ $tone[$pays->get($w->item_id, 'none')] }}">{{ __('dental.p_' . $pays->get($w->item_id, 'none')) }}</span>@endif
                @if ($w->did)<div style="white-space:pre-line">{{ $w->did }}</div>@endif
                <div class="mc-mute">{{ collect([trim((string) optional($w->by)->user_full_name), $w->numb && $w->numb !== 'none' ? __('dental.nb_' . $w->numb) . ($w->numb_n ? ' × ' . ($w->numb_n + 0) : '') : null, $w->why_anyway ? __('dental.anyway') . ' ' . $w->why_anyway : null, $w->struck_at ? __('dental.struck') . ' ' . $w->struck_why : null])->filter()->implode(' · ') }}</div></div>
            <div class="go no-print">@if ($work && $w->item && $w->finished && ! $w->struck_at && $pays->get($w->item_id) === 'none' && $w->item->price > 0)<button type="button" class="btn btn-primary" data-th-open="w_bill1" data-set="{{ json_encode(['items[]' => $w->item_id, 'what_bill' => $D::itemWords($w->item)]) }}">@lang('dental.to_bill_1')</button>@endif
                @if ($work && $D::mayStrike($w))<button type="button" class="btn btn-default" data-th-open="w_strike" data-set="{{ json_encode(['work' => $w->id]) }}">@lang('dental.strike')</button>@endif</div></div>@endforeach
        @foreach ($done->whereNotNull('dropped_at') as $i)<div class="bl-line ac-struck"><div class="m"><b>{{ $D::itemWords($i) }}</b><div class="mc-mute">{{ __('dental.dropped', ['date' => $i->dropped_at->format('d/m/Y'), 'why' => $i->dropped_why]) }}</div></div></div>@endforeach
        @foreach ($done->whereNotNull('done_at')->filter(fn ($i) => $i->works->where('finished', true)->isEmpty()) as $i)<div class="bl-line"><div class="m"><b>{{ $i->done_at->format('d/m/Y') }} · {{ $D::itemWords($i) }}</b> <span class="th-tag ok">@lang('dental.finished')</span><div style="white-space:pre-line">{{ optional($i->procedure)->findings }}</div></div></div>@endforeach
    </div>@endif
</section>
@if ($work)
@component('blood.partials.win', ['id' => 'w_mark', 'title' => __('dental.w_mark'), 'url' => $u . '/mark', 'save' => __('messages.save')])
    <p style="margin-top:0;font-weight:700" data-say="tooth_words"></p>
    @include('registers.partials.f', ['k' => 'teeth', 'label' => __('dental.f_teeth'), 'pre' => 'dm_', 'max' => 120, 'help' => __('dental.f_teeth_h')])
    @include('registers.partials.chips', ['k' => 'state', 'q' => __('dental.q_need'), 'opts' => collect($D::NEED)->mapWithKeys(fn ($s) => [$s => __('dental.s_' . $s)])->all(), 'plain' => 1])
    @include('registers.partials.chips', ['k' => 'state', 'q' => __('dental.q_fixed'), 'opts' => collect(array_merge($D::FIXED, $D::GONE))->mapWithKeys(fn ($s) => [$s => __('dental.s_' . $s)])->all(), 'plain' => 1])
    <div data-if="state={{ implode('|', $D::ON_SURFACE) }}">@include('registers.partials.chips', ['k' => 'surfaces[]', 'q' => __('dental.q_surfaces'), 'opts' => collect($D::SURFACES)->mapWithKeys(fn ($s) => [$s => __('dental.su_' . $s)])->all(), 'plain' => 1, 'many' => 1])</div>
    @include('registers.partials.f', ['k' => 'note', 'label' => __('dental.f_note'), 'pre' => 'dm_', 'max' => 190])
    @include('dental.plan_fields', ['pre' => 'dm_', 'label' => __('dental.f_act_too'), 'nd' => 0])
@endcomponent
@component('blood.partials.win', ['id' => 'w_plan', 'title' => __('dental.do_plan'), 'url' => $u . '/plan', 'save' => __('messages.save')])
    @include('registers.partials.f', ['k' => 'teeth', 'label' => __('dental.f_teeth'), 'pre' => 'dp_', 'max' => 120, 'help' => __('dental.f_teeth_plan_h')])
    @include('dental.plan_fields', ['pre' => 'dp_', 'label' => __('dental.f_act'), 'nd' => 1])
@endcomponent
@component('blood.partials.win', ['id' => 'w_health', 'title' => __('dental.do_health'), 'url' => $u . '/health', 'save' => __('messages.save')])
    <p class="mc-mute" style="margin-top:0">@lang('dental.health_h')</p>
    @foreach ($D::questions($p->id) as $k)@include('registers.partials.chips', ['k' => 'h_' . $k, 'q' => __('dental.h_' . $k), 'opts' => ['no' => __('reg.yn_no'), 'yes' => __('reg.yn_yes')], 'bad' => ['yes'], 'v' => $asked ? ($file->health[$k] ?? null) : null])@endforeach
    @include('registers.partials.f', ['k' => 'health_note', 'label' => __('dental.f_health_note'), 'pre' => 'dh_', 'max' => 300, 'v' => $file->health_note, 'hint' => __('dental.f_health_note_x')])
@endcomponent
@component('blood.partials.win', ['id' => 'w_work', 'title' => __('dental.do_work'), 'url' => $u . '/work', 'save' => __('messages.save'), 'cls' => 'btn-success'])
    <div class="form-group" data-f="item"><label for="dw_item">@lang('dental.f_item') *</label><select name="item" id="dw_item" class="form-control">@if ($open->count() !== 1)<option value="">@lang('blood.choose')</option>@endif @foreach ($open as $i)<option value="{{ $i->id }}">{{ $D::itemWords($i) }}</option>@endforeach<option value="note">@lang('dental.only_note')</option></select><p class="help-block" style="margin-bottom:0">@lang('dental.f_item_h')</p><div class="err" role="alert"></div></div>
    @include('registers.partials.f', ['k' => 'did', 'label' => __('dental.f_did'), 'type' => 'area', 'pre' => 'dw_', 'max' => 2000, 'hint' => __('dental.f_did_x')])
    @include('registers.partials.chips', ['k' => 'numb', 'q' => __('dental.q_numb'), 'opts' => collect($D::NUMB)->mapWithKeys(fn ($s) => [$s => __('dental.nb_' . $s)])->all(), 'plain' => 1, 'v' => 'none'])
    <div data-if="numb=lido|lidoadr|arti|other">@include('registers.partials.f', ['k' => 'numb_n', 'label' => __('dental.f_numb_n'), 'type' => 'number', 'pre' => 'dw_'])</div>
    @if ($open->isNotEmpty())<div data-if="item={{ $open->pluck('id')->implode('|') }}">@include('registers.partials.chips', ['k' => 'finished', 'q' => __('dental.q_finished'), 'opts' => ['yes' => __('dental.fin_yes'), 'no' => __('dental.fin_no')], 'need' => 1])</div>@endif
    @if ($own !== '')<div data-if="item={{ $own }}"><div data-if="finished=yes">@include('registers.partials.chips', ['k' => 'after', 'q' => __('dental.q_after'), 'opts' => ['' => __('dental.as_before')] + collect(array_merge($D::FIXED, ['missing']))->mapWithKeys(fn ($s) => [$s => __('dental.s_' . $s)])->all(), 'plain' => 1])</div></div>@endif
    <div class="row"><div class="col-sm-5">@include('registers.partials.f', ['k' => 'next_on', 'label' => __('dental.f_next'), 'type' => 'date', 'pre' => 'dw_'])</div><div class="col-sm-7">@include('registers.partials.f', ['k' => 'next_why', 'label' => __('dental.f_next_why'), 'pre' => 'dw_', 'max' => 150])</div></div>
@endcomponent
@component('blood.partials.win', ['id' => 'w_unmark', 'title' => __('dental.no_more'), 'url' => $u . '/unmark', 'save' => __('messages.save')])<input type="hidden" name="mark"><p style="margin-top:0;font-weight:700" data-say="what_mark"></p>@include('registers.partials.chips', ['k' => 'why', 'q' => __('dental.q_unmark'), 'opts' => ['over' => __('dental.um_over'), 'mistake' => __('dental.um_mistake')], 'v' => 'over', 'plain' => 1])@endcomponent
@component('blood.partials.win', ['id' => 'w_drop', 'title' => __('dental.drop'), 'url' => $u . '/drop', 'save' => __('dental.drop'), 'cls' => 'btn-danger'])<input type="hidden" name="item"><p style="margin-top:0;font-weight:700" data-say="what_item"></p>@include('registers.partials.f', ['k' => 'why_drop', 'label' => __('dental.f_why'), 'need' => 1, 'pre' => 'dd_', 'hint' => __('dental.f_why_drop_x')])@endcomponent
@component('blood.partials.win', ['id' => 'w_bill1', 'title' => __('dental.to_bill_1'), 'url' => $u . '/bill', 'save' => __('dental.to_bill_1')])<input type="hidden" name="items[]"><p style="margin-top:0;font-weight:700" data-say="what_bill"></p>@endcomponent
@component('blood.partials.win', ['id' => 'w_strike', 'title' => __('dental.strike'), 'url' => $u . '/strike', 'save' => __('dental.strike'), 'cls' => 'btn-danger'])<input type="hidden" name="work"><p style="margin-top:0">@lang('dental.strike_h')</p>@include('registers.partials.f', ['k' => 'why_strike', 'label' => __('dental.f_why'), 'need' => 1, 'pre' => 'ds_'])@endcomponent
@component('blood.partials.win', ['id' => 'w_next', 'title' => __('dental.do_next'), 'url' => $u . '/next', 'save' => __('messages.save')])@include('registers.partials.f', ['k' => 'next_on', 'label' => __('dental.f_next'), 'type' => 'date', 'pre' => 'dn_', 'v' => optional($file->next_on)->toDateString(), 'help' => __('dental.next_h')])@include('registers.partials.f', ['k' => 'next_why', 'label' => __('dental.f_next_why'), 'pre' => 'dn_', 'max' => 150, 'v' => $file->next_why])@endcomponent
@endif
@include('acts.js')
@endsection
