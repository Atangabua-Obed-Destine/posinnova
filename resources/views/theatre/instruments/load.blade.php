@extends('layouts.app')
@section('title', __('sterile.new_load'))

@section('content')
@include('theatre.partials.style')
@include('theatre.instruments.style')
@php
    $C = \App\Utils\SterileCare::class;
    $first = $machines->count() === 1 ? $machines->first() : null;
    [$ready, $todo] = $sets->reject(fn ($s) => $C::state($s->last) === 'in')->partition(fn ($s) => $C::state($s->last) === 'ready');
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('sterile.new_load')</h1></section>
<section class="content th-page" style="max-width:820px">
    <p><a href="{{ url('theatre/instruments') }}" class="btn btn-default" style="min-height:42px"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('sterile.title')</a></p>
    @if ($machines->isEmpty() || $sets->isEmpty())
        <div class="th-card"><p>@lang('sterile.start_h')</p></div>
    @else
    <form class="th-form st-f" id="st_load" data-url="{{ url('theatre/instruments/loads') }}" autocomplete="off">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <div class="th-card">
            <div class="form-group" data-f="machine_id" role="radiogroup" aria-label="@lang('sterile.machine')"><b>@lang('sterile.machine') *</b><div class="mc-ch">@foreach ($machines as $m)<label><input type="radio" name="machine_id" value="{{ $m->id }}" data-kind="{{ $m->kind }}" data-temp="{{ $m->temp }}" data-minutes="{{ $m->minutes }}" {{ $first && $first->id === $m->id ? 'checked' : '' }}>{{ $m->name }}</label>@endforeach</div><div class="err" role="alert"></div></div>
            <div class="row">
                <div class="col-xs-6 st-temp"><div class="form-group" data-f="temp"><label for="st_t">@lang('sterile.temp') *</label><input type="text" inputmode="numeric" name="temp" id="st_t" class="form-control" maxlength="3"><div class="err" role="alert"></div></div></div>
                <div class="col-xs-6 st-min"><div class="form-group" data-f="minutes"><label for="st_m">@lang('sterile.minutes') *</label><input type="text" inputmode="numeric" name="minutes" id="st_m" class="form-control" maxlength="4"><div class="err" role="alert"></div></div></div>
            </div>
            <p class="mc-mute st-bath" style="display:none">@lang('sterile.bath_h')</p>
            @include('theatre.partials.when', ['keep' => __('sterile.starts_now')])
        </div>
        <div class="th-card">
            <div data-f="sets"><h3>@lang('sterile.which') *</h3><div class="err" role="alert"></div></div>
            <div style="margin-top:10px">@forelse ($todo as $s)@include('theatre.instruments.pick')@empty<p class="mc-mute">@lang('sterile.all_ready')</p>@endforelse</div>
            @if ($ready->isNotEmpty())<details {{ $ready->contains(fn ($s) => in_array($s->id, $pick, true)) ? 'open' : '' }}><summary>@lang('sterile.g_ready') ({{ $ready->count() }})</summary><div style="margin-top:8px">@foreach ($ready as $s)@include('theatre.instruments.pick')@endforeach</div></details>@endif
        </div>
        <div class="th-card">
            <div class="form-group" data-f="washed"><div class="mc-ch" style="margin-top:0"><label class="g"><input type="checkbox" name="washed" value="1">@lang('sterile.washed')</label></div><div class="err" role="alert"></div></div>
            <div class="form-group" style="margin:0"><label for="st_n">@lang('sterile.note')</label><input type="text" name="note" id="st_n" class="form-control" maxlength="240"></div>
            @include('theatre.partials.ask')
            <p style="margin-top:14px"><button type="submit" class="btn btn-success th-save" style="min-height:46px">@lang('sterile.go')</button></p>
        </div>
    </form>
    @endif
</section>
@include('theatre.instruments.script')
@include('theatre.partials.js')
<script>
(function () {
    var f = document.getElementById('st_load'); if (!f) { return; }
    function machine() {
        var m = f.querySelector('[name=machine_id]:checked'), k = m ? m.dataset.kind : '';
        f.querySelector('.st-temp').style.display = k === 'steam' || k === 'dry' || !k ? '' : 'none'; f.querySelector('.st-min').style.display = k === 'away' ? 'none' : ''; f.querySelector('.st-bath').style.display = k === 'chemical' ? '' : 'none';
        if (m) { f.temp.value = m.dataset.temp || ''; f.minutes.value = m.dataset.minutes || ''; }
    }
    function pick(i) { var c = i.closest('.st-pick').querySelector('.cnt'); if (c) { c.style.display = i.checked ? '' : 'none'; } }
    function less(i) { var v = i.value.trim(); i.closest('.cnt').querySelector('.w').style.display = v !== '' && v !== i.dataset.n ? '' : 'none'; }
    f.addEventListener('change', function (e) { if (e.target.name === 'machine_id') { machine(); } if (e.target.name === 'sets[]') { pick(e.target); } });
    f.addEventListener('input', function (e) { if (e.target.matches('.cnt .n')) { less(e.target); } });
    [].forEach.call(f.querySelectorAll('[name="sets[]"]'), pick); [].forEach.call(f.querySelectorAll('.cnt .n'), less); machine();
})();
</script>
@endsection
