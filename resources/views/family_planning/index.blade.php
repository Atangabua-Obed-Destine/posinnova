@extends('layouts.app')
@section('title', __('fp.title'))
@php
    $FP = \App\Utils\FamilyPlanning::class;
    $rec = $FP::mayRecord(auth()->user());
    $place = optional($business)->name;
    $phoneBtns = function ($c, $date) use ($place) {
        $phone = \App\Utils\Registers::phone($c);
        if (! $phone) {
            return '<span class="text-muted">' . e(__('fp.no_phone')) . '</span>';
        }
        $h = '<a class="btn btn-default" href="tel:' . e(preg_replace('/[^\d+]/', '', $phone)) . '"><i class="fa fa-phone"></i> ' . e(__('fp.call')) . '</a>';
        if ($date && ($wa = \App\Utils\Registers::whatsapp($c->business_id, $phone, \App\Utils\FamilyPlanning::message($c, $date, $place)))) {
            $h .= ' <a class="btn btn-success fp-wa" href="' . e($wa) . '" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> ' . e(__('fp.whatsapp')) . '</a>';
        }

        return $h;
    };
    $dueWords = function ($d) {
        if (! $d) { return ''; }
        $n = abs($d['days']);

        return $d['days'] > 0 ? trans_choice('fp.in_days', $n, ['n' => $n]) : ($d['days'] === 0 ? __('fp.today') : trans_choice('fp.days_late', $n, ['n' => $n]));
    };
@endphp

@section('content')
@include('maternity.labour.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('fp.title')
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('fp.sub')</small></h1>
</section>
<section class="content" id="fp_board">
    <div class="lb-sec">
        <form method="GET" action="{{ url('family-planning/find') }}" id="fp_find" class="row" style="margin-bottom:8px">
            <div class="col-xs-12 col-sm-8 form-group" style="margin-bottom:6px">
                <label for="fp_who">@lang('fp.find')</label>
                <select name="contact_id" id="fp_who" class="form-control" style="width:100%" required></select>
            </div>
            <div class="col-xs-12 col-sm-4 form-group" style="margin-bottom:6px;padding-top:24px">
                <button type="submit" class="btn btn-primary" style="min-height:42px;width:100%"><i class="fa fa-folder-open"></i> @lang('fp.open_client')</button>
            </div>
        </form>
        <p class="text-muted" style="margin:0 0 8px">@lang('fp.find_help')</p>
    </div>

    @if ($board['chosen'])
        <h3 style="font-size:18px;font-weight:700" id="fp_chosen">@lang('fp.sec_chosen')</h3>
        @foreach ($board['chosen'] as $x)
            <div class="lb-card" data-contact="{{ $x->contact->id }}">
                <h3><a href="{{ url('family-planning/client/' . $x->contact->id) }}">{{ $x->contact->name }}</a></h3>
                <p class="lb-meta">{{ __('fp.chosen_line', ['method' => __('postnatal.o_fp_method_' . $x->choice), 'date' => $x->at->format('d/m/Y')]) }}</p>
                @if ($rec)
                    <div class="lb-btns"><a class="btn btn-primary fp-record" href="{{ url('family-planning/client/' . $x->contact->id . '/visit?action=start' . ($x->method ? '&method=' . $x->method : '')) }}"><i class="fa fa-plus"></i> @lang('fp.record_it')</a></div>
                @endif
            </div>
        @endforeach
    @endif

    @foreach (['late' => 'warn', 'soon' => '', 'remove' => 'warn', 'lost' => 'danger'] as $k => $tone)
        <div id="fp_{{ $k }}">
            <h3 style="font-size:18px;font-weight:700;margin-top:22px">@lang('fp.sec_' . $k)</h3>
            <p class="text-muted" style="margin-top:-4px">@lang('fp.sec_' . $k . '_help')</p>
            @forelse ($board[$k] as $x)
                @php
                    $c = $x->contact;
                    $date = $k === 'remove' ? $x->out['date'] : $x->due['date'];
                @endphp
                <div class="lb-card {{ $tone }}" data-contact="{{ $c->id }}">
                    <h3><a href="{{ url('family-planning/client/' . $c->id) }}">{{ $c->name }}</a>
                        <small>{{ $FP::label($x->client->method) }}</small></h3>
                    <p class="lb-meta">
                        @if ($k === 'remove')
                            {{ __('fp.out_on', ['date' => $date->format('d/m/Y')]) }} · <b>{{ $dueWords($x->out) }}</b>
                        @else
                            {{ __('fp.due_on', ['date' => $date->format('d/m/Y')]) }} · <b>{{ $dueWords($x->due) }}</b>
                        @endif
                        @if ($p = \App\Utils\Registers::phone($c)) · {{ $p }}@endif
                    </p>
                    <div class="lb-btns">
                        {!! $phoneBtns($c, $date) !!}
                        <a class="btn btn-default" href="{{ url('family-planning/client/' . $c->id) }}">@lang('fp.open')</a>
                    </div>
                </div>
            @empty
                <div class="lb-card"><p class="lb-meta">@lang('fp.none_' . $k)</p></div>
            @endforelse
        </div>
    @endforeach

    <div id="fp_today">
        <h3 style="font-size:18px;font-weight:700;margin-top:22px">@lang('fp.sec_today')</h3>
        @forelse ($board['today'] as $v)
            <div class="lb-card">
                <h3><a href="{{ url('family-planning/client/' . $v->contact_id) }}">{{ optional($v->contact)->name }}</a> <small>{{ $v->visit_at->format('H:i') }}</small></h3>
                <p class="lb-meta">{{ __('fp.a_' . $v->action) }}@if ($v->method): {{ $FP::label($v->method) }}@endif</p>
            </div>
        @empty
            <div class="lb-card"><p class="lb-meta">@lang('fp.none_today')</p></div>
        @endforelse
    </div>

    @if ($FP::mayManage(auth()->user()))
        <details class="lb-sec" id="fp_settings" style="margin-top:22px">
            <summary style="cursor:pointer;font-weight:700;padding:4px 0 10px">@lang('fp.settings')</summary>
            <form method="POST" action="{{ url('family-planning/settings') }}">
                @csrf
                <div class="form-group">
                    <label for="fp_ward">@lang('fp.cupboard')</label>
                    <select name="fp_ward_id" id="fp_ward" class="form-control" style="max-width:360px">
                        <option value="">@lang('fp.cupboard_none')</option>
                        @foreach ($wards as $w)<option value="{{ $w->id }}" @if (optional($ward)->id === $w->id) selected @endif>{{ $w->name }}</option>@endforeach
                    </select>
                    <p class="help-block">@lang('fp.cupboard_help')</p>
                </div>
                <button type="submit" class="btn btn-primary" id="fp_settings_save">@lang('messages.save')</button>
            </form>
        </details>
    @endif
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('#fp_who').select2({
        ajax: {
            url: '{{ route('patients.search') }}', dataType: 'json', delay: 250,
            data: function (params) { return { q: params.term }; },
            processResults: function (data) { return { results: data.results }; },
        },
        minimumInputLength: 1, placeholder: {!! json_encode(__('lang_v1.search_patient')) !!}, width: '100%',
    }).on('select2:select', function () { $('#fp_find').submit(); });
});
</script>
@endsection
