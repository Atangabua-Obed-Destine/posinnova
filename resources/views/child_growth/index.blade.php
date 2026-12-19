@extends('layouts.app')
@section('title', __('cgrowth.title'))
@php
    $G = \App\Utils\ChildGrowth::class;
    $R = \App\Utils\Registers::class;
    $rec = $G::mayRecord(auth()->user());
    $place = optional($business)->name;
    $phoneBtns = function ($c, $date) use ($place, $R, $G) {
        $phone = $R::phone($c);
        if (! $phone) {
            return '<span class="text-muted">' . e(__('cgrowth.no_phone')) . '</span>';
        }
        $h = '<a class="btn btn-default" href="tel:' . e(preg_replace('/[^\d+]/', '', $phone)) . '"><i class="fa fa-phone"></i> ' . e(__('cgrowth.call')) . '</a>';
        if ($date && ($wa = $R::whatsapp($c->business_id, $phone, $G::message($c, $date, $place)))) {
            $h .= ' <a class="btn btn-success gr-wa" href="' . e($wa) . '" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> ' . e(__('cgrowth.whatsapp')) . '</a>';
        }

        return $h;
    };
    $dueWords = fn ($d) => $d === null ? '' : ($d > 0 ? trans_choice('cgrowth.in_days', $d, ['n' => $d]) : ($d === 0 ? __('cgrowth.today') : trans_choice('cgrowth.days_late', -$d, ['n' => -$d])));
    $lastLine = function ($v) use ($G) {
        if (! $v) { return ''; }

        return collect([$v->measured_at->format('d/m/Y'), $v->weight_kg ? $G::kg($v->weight_kg) : null, $v->muac_mm ? __('cgrowth.f_muac_mm') . ' ' . $v->muac_mm . ' mm' : null,
            $v->status ? __('cgrowth.st_' . $v->status) : null])->filter()->implode(' · ');
    };
@endphp

@section('content')
@include('maternity.labour.partials.style')
@include('child_growth.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('cgrowth.title')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('cgrowth.sub')</small></h1>
</section>
<section class="content" id="gr_board">
    <div class="lb-sec">
        <form method="GET" action="{{ url('child-growth/find') }}" id="gr_find" class="row" style="margin-bottom:8px">
            <div class="col-xs-12 col-sm-8 form-group" style="margin-bottom:6px">
                <label for="gr_who">@lang('cgrowth.find')</label>
                <select name="contact_id" id="gr_who" class="form-control" style="width:100%" required></select>
            </div>
            <div class="col-xs-12 col-sm-4 form-group" style="margin-bottom:6px;padding-top:24px">
                <button type="submit" class="btn btn-primary" style="min-height:42px;width:100%"><i class="fa fa-folder-open"></i> @lang('cgrowth.open_child')</button>
            </div>
        </form>
        <p class="text-muted" style="margin:0 0 8px">@lang('cgrowth.find_help')</p>
    </div>

    @if ($board['urgent'])
        <div id="gr_urgent">
            <h3 class="gr-h" style="color:#b42318"><i class="fa fa-exclamation-triangle"></i> @lang('cgrowth.sec_urgent')</h3>
            <p class="text-muted" style="margin-top:-4px">@lang('cgrowth.sec_urgent_help')</p>
            @foreach ($board['urgent'] as $x)
                <div class="lb-card danger" data-contact="{{ $x->contact->id }}">
                    <h3><a href="{{ url('child-growth/child/' . $x->contact->id) }}">{{ $x->contact->name }}</a> <small>{{ $R::ageWords($R::born($x->contact)) }}</small></h3>
                    <p class="lb-meta">{{ $lastLine($x->last) }}</p>
                    @if ($x->last)<ul class="lb-signs">@foreach (collect($G::signs($x->last))->where('level', 'danger') as $s)<li class="danger">{{ $s['text'] }}</li>@endforeach</ul>@endif
                    <div class="lb-btns"><a class="btn btn-default" href="{{ url('child-growth/child/' . $x->contact->id) }}">@lang('cgrowth.open')</a></div>
                </div>
            @endforeach
        </div>
    @endif

    @foreach (['treat' => '', 'falter' => 'warn', 'late' => 'warn', 'soon' => ''] as $k => $tone)
        <div id="gr_{{ $k }}">
            <h3 class="gr-h">@lang('cgrowth.sec_' . $k)</h3>
            <p class="text-muted" style="margin-top:-4px">@lang('cgrowth.sec_' . $k . '_help')</p>
            @forelse ($board[$k] as $x)
                @php $c = $x->contact; @endphp
                <div class="lb-card {{ $k === 'treat' && $x->days !== null && $x->days < 0 ? 'danger' : $tone }}" data-contact="{{ $c->id }}">
                    <h3><a href="{{ url('child-growth/child/' . $c->id) }}">{{ $c->name }}</a> <small>{{ $R::ageWords($R::born($c)) }}</small>
                        @if ($k === 'treat')<span class="gr-plan {{ $x->child->plan }}">{{ __('cgrowth.p_' . $x->child->plan) }}</span>@endif</h3>
                    <p class="lb-meta">{{ $lastLine($x->last) }}</p>
                    @if ($x->child->next_due)
                        <p class="lb-meta">{{ __('cgrowth.due_on', ['date' => $x->child->next_due->format('d/m/Y')]) }} · <b>{{ $dueWords($x->days) }}</b>@if ($p = $R::phone($c)) · {{ $p }}@endif</p>
                    @endif
                    @if ($k === 'treat' && $x->child->plan_since)
                        <p class="lb-meta">{{ __('cgrowth.in_treatment', ['date' => $x->child->plan_since->format('d/m/Y'), 'weight' => $x->child->plan_weight ? $G::kg($x->child->plan_weight) : '-']) }}</p>
                    @endif
                    <div class="lb-btns">
                        @if (in_array($k, ['late', 'treat', 'soon', 'falter'], true)){!! $phoneBtns($c, $x->child->next_due) !!}@endif
                        @if ($rec)<a class="btn btn-primary" href="{{ url('child-growth/child/' . $c->id . '/weigh') }}"><i class="fa fa-weight"></i> @lang('cgrowth.weigh')</a>@endif
                        <a class="btn btn-default" href="{{ url('child-growth/child/' . $c->id) }}">@lang('cgrowth.open')</a>
                    </div>
                </div>
            @empty
                <div class="lb-card"><p class="lb-meta">@lang('cgrowth.none_' . $k)</p></div>
            @endforelse
        </div>
    @endforeach

    @if ($board['vaccinated']->isNotEmpty())
        <div id="gr_vaccinated">
            <h3 class="gr-h">@lang('cgrowth.sec_vaccinated')</h3>
            <p class="text-muted" style="margin-top:-4px">@lang('cgrowth.sec_vaccinated_help')</p>
            @foreach ($board['vaccinated'] as $c)
                <div class="lb-card warn" data-contact="{{ $c->id }}">
                    <h3><a href="{{ url('child-growth/child/' . $c->id) }}">{{ $c->name }}</a> <small>{{ $R::ageWords($R::born($c)) }}</small></h3>
                    @if ($rec)<div class="lb-btns"><a class="btn btn-primary" href="{{ url('child-growth/child/' . $c->id . '/weigh') }}"><i class="fa fa-weight"></i> @lang('cgrowth.weigh')</a></div>@endif
                </div>
            @endforeach
        </div>
    @endif

    <div id="gr_today">
        <h3 class="gr-h">@lang('cgrowth.sec_today')</h3>
        @forelse ($board['today'] as $v)
            <div class="lb-card {{ $G::urgent($v) ? 'danger' : (in_array($v->status, ['sam', 'mam'], true) ? 'warn' : '') }}">
                <h3><a href="{{ url('child-growth/child/' . $v->contact_id) }}">{{ optional($v->contact)->name }}</a> <small>{{ $v->measured_at->format('H:i') }}</small></h3>
                <p class="lb-meta">{{ $lastLine($v) }}</p>
            </div>
        @empty
            <div class="lb-card"><p class="lb-meta">@lang('cgrowth.none_today')</p></div>
        @endforelse
    </div>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('#gr_who').select2({
        ajax: {
            url: '{{ url('child-growth/search') }}', dataType: 'json', delay: 250,
            data: function (params) { return { q: params.term }; },
            processResults: function (data) { return { results: data.results }; },
        },
        minimumInputLength: 1, placeholder: {!! json_encode(__('cgrowth.find_ph')) !!}, width: '100%',
    }).on('select2:select', function () { $('#gr_find').submit(); });
});
</script>
@endsection
