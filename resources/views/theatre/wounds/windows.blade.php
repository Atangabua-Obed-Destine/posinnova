{{-- the windows about a wound: they serve every line, filled in before they open --}}
@php $W = \App\Utils\WoundCare::class; $wd_win = ['look' => ['wound.look_t', 'btn-success'], 'judge' => ['wound.do_judge', 'btn-success'], 'kind' => ['wound.do_kind', 'btn-success'], 'close' => ['wound.do_close', 'btn-danger']]; @endphp
<style>
    .wd-row { display: block; } .wd-row:hover, .wd-row:focus { box-shadow: none; } .wd-row:target { box-shadow: 0 0 0 3px #a5f3fc; } .wd-row > div { margin-top: 3px; } .wd-row .acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; } .wd-row .acts:empty { display: none; }
    .wd-row .acts .btn { min-height: 42px; display: inline-flex; align-items: center; gap: 7px; white-space: normal; } .wd-line { font-weight: 600; } .wd-tel a { font-weight: 600; display: inline-block; padding: 5px 0; } .wd-hist { border-top: 1px solid #eef2f6; margin-top: 8px !important; } .wd-hist > div { border-bottom: 1px solid #eef2f6; padding: 8px 0; }
    .th-card .wd-row { border: 0; background: none; padding: 0; margin: 8px 0 0; border-radius: 0; }
    .wd-qs { border: 1px solid #e5e7eb; border-radius: 10px; margin: 8px 0 12px; } .wd-qs > div { display: flex; flex-wrap: wrap; align-items: center; gap: 4px 12px; padding: 9px 12px; border-top: 1px solid #eef2f6; } .wd-qs > div:first-child { border-top: 0; } .wd-qs .q { flex: 1 1 210px; font-weight: 600; } .wd-qs .mc-ch { margin: 0; } .wd-qs .miss { background: #fef3f2; } .wd-qs .err { flex-basis: 100%; }
    .wd-says { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 9px; padding: 9px 12px; white-space: pre-line; margin-bottom: 12px; font-weight: 600; } .wd-tell { border-radius: 9px; padding: 9px 12px; margin-bottom: 12px; font-weight: 600; background: #fffaeb; border: 1px solid #fedf89; color: #7a2e0e; } .wd-tell.d { background: #fef3f2; border-color: #fecdca; color: #912018; }
    .wd-col label span small { display: block; font-weight: 400; color: #4b5563; } .wd-win details summary { cursor: pointer; color: #0e7490; font-weight: 600; padding: 4px 0; }
    @media (max-width: 600px) { .wd-row .acts .btn { flex: 1 1 46%; justify-content: center; } .wd-col label { width: 100%; } }
</style>
@foreach ($wd_win as $w => [$wd_t, $wd_cls])
    @continue($w === 'judge' ? ! $W::mayJudge() : ! $W::mayWrite())
    <div class="modal fade th-win mc-win wd-win" id="wd_{{ $w }}" tabindex="-1" role="dialog" aria-labelledby="wd_{{ $w }}_t"><div class="modal-dialog" role="document">
        <form class="modal-content wd-f" autocomplete="off" data-url="">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="wd_{{ $w }}_t">@lang($wd_t)</h4></div>
            <div class="modal-body"><p class="wd-who" style="font-weight:700"></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                @if ($w === 'look')
                    <div class="form-group" data-f="how" role="radiogroup" aria-label="@lang('wound.how')"><b>@lang('wound.how')</b><div class="mc-ch">@foreach ($W::HOW as $k)<label><input type="radio" name="how" value="{{ $k }}">{{ __('wound.w_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div data-wif="how=phone"><details><summary>@lang('wound.script')</summary><p style="margin:4px 0 10px">{{ __('wound.script_1', ['me' => trim((string) auth()->user()->user_full_name), 'hospital' => session('business.name')]) }}<br>@lang('wound.script_2')</p></details></div>
                    <button type="button" class="btn btn-default wd-good" style="min-height:44px"><i class="fas fa-check mc-green" aria-hidden="true"></i> @lang('wound.all_good_btn')</button>
                    <div class="wd-qs">@foreach ($W::QUESTIONS as $q => $as)<div data-f="s_{{ $q }}" role="radiogroup" aria-label="{{ __('wound.q_' . $q) }}"><span class="q">{{ __('wound.q_' . $q) }}</span><span class="mc-ch">@foreach ($as as $i => $a)<label class="{{ $i && ($a === 'pus' || $q === 'open') ? 'b' : '' }}"><input type="radio" name="s_{{ $q }}" value="{{ $a }}" data-bad="{{ $i }}">{{ __('wound.' . ($q === 'fluid' ? 'fl_' . $a : $a)) }}</label>@endforeach</span><div class="err" role="alert"></div></div>@endforeach</div>
                    <div class="wd-tell" style="display:none" data-one="@lang('wound.tell_1')" data-two="@lang('wound.tell_2')" role="status"></div>
                    @if ($W::mayJudge())<div class="wd-doc" style="display:none">@include('theatre.wounds.judge_fields', ['id' => 'wdl'])</div>@endif
                    <div class="form-group" data-f="note"><label for="wdl_n">@lang('wound.note')</label><input type="text" name="note" id="wdl_n" class="form-control" maxlength="500" placeholder="@lang('wound.note_ph')"><div class="err" role="alert"></div></div>
                    @include('theatre.partials.when')
                @elseif ($w === 'judge')
                    <div class="wd-says"></div>
                    @include('theatre.wounds.judge_fields', ['id' => 'wdj'])
                @elseif ($w === 'kind')
                    <div class="form-group" data-f="wound_class" role="radiogroup" aria-label="@lang('wound.class')"><b>@lang('wound.class')</b><div class="mc-ch wd-col">@foreach ($W::CLASSES as $k)<label><input type="radio" name="wound_class" value="{{ $k }}"><span>{{ __('wound.k_' . $k) }}<small>{{ __('wound.kh_' . $k) }}</small></span></label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="stitches_on"><label for="wdk_s">@lang('wound.stitches_on')</label><input type="date" name="stitches_on" id="wdk_s" class="form-control" style="max-width:220px"><div class="err" role="alert"></div></div>
                    <div class="form-group"><div class="mc-ch"><label><input type="checkbox" name="left_in" value="1">@lang('wound.left_in_q')</label></div><p class="help-block">@lang('wound.left_in_h')</p></div>
                    <div class="form-group" data-f="no_wound" style="margin:0"><div class="mc-ch"><label><input type="checkbox" name="no_wound" value="1">@lang('wound.no_wound')</label></div><div class="err" role="alert"></div>
                        @if ($W::mayAlways())<div class="mc-ch" data-wif="no_wound=1" style="margin-top:8px"><label><input type="checkbox" name="always" value="1">@lang('wound.always')</label></div>@endif</div>
                @else
                    <div class="form-group" data-f="close_reason" role="radiogroup" aria-label="@lang('wound.why')"><b>@lang('wound.why') *</b><div class="mc-ch">@foreach ($W::CLOSE as $k)<label><input type="radio" name="close_reason" value="{{ $k }}">{{ __('wound.c_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="close_note" style="margin:0"><label for="wdc_n">@lang('wound.close_note')</label><input type="text" name="close_note" id="wdc_n" class="form-control" maxlength="250"><div class="err" role="alert"></div></div>
                @endif
                @include('theatre.partials.ask')
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn {{ $wd_cls }} th-save">@lang('messages.save')</button></div>
        </form></div></div>
@endforeach
<script>
// PosInnova: the wound after an operation: only the questions that matter are shown; one window serves every line
(function () {
    function val(f, n) { var e = f.querySelector('[name="' + n + '"]:checked'); return e ? e.value : ''; }
    function show(f) {
        var tell = f.querySelector('.wd-tell'), doc = f.querySelector('.wd-doc');
        if (tell) {
            var bad = [].filter.call(f.querySelectorAll('.wd-qs input:checked'), function (i) { return +i.dataset.bad; }).length;
            var two = val(f, 's_fluid') === 'pus' || val(f, 's_open') === 'yes' || (val(f, 's_fever') === 'yes' && bad > 1);
            tell.style.display = bad ? '' : 'none'; tell.className = 'wd-tell' + (two ? ' d' : ''); tell.textContent = two ? tell.dataset.two : tell.dataset.one;
            if (doc) { var on = bad || f.dataset.open; doc.style.display = on ? '' : 'none'; if (!on) { [].forEach.call(doc.querySelectorAll('[name=judged]'), function (i) { i.checked = false; }); } }
        }
        [].forEach.call(f.querySelectorAll('[data-wif]'), function (d) { var p = d.dataset.wif.split('='); d.style.display = p[1].split(',').indexOf(val(f, p[0])) >= 0 ? '' : 'none'; });
    }
    function unask(f) { var a = f.querySelector('.th-askbox'), go = f.querySelector('.th-save'); delete f.dataset.sure; if (a) { a.style.display = 'none'; } if (go.dataset.t) { go.textContent = go.dataset.t; } }
    document.addEventListener('change', function (e) { var f = e.target.closest('form.wd-f'); if (f) { if (e.target.type === 'radio') { unask(f); } show(f); } });
    document.addEventListener('click', function (e) {
        var g = e.target.closest('.wd-good'), b = e.target.closest('.wd-w');
        if (g) { var x = g.closest('form'); [].forEach.call(x.querySelectorAll('.wd-qs input[data-bad="0"]'), function (i) { i.checked = true; }); [].forEach.call(x.querySelectorAll('.wd-qs .miss'), function (q) { q.classList.remove('miss'); q.querySelector('.err').textContent = ''; }); show(x); return; }
        if (!b) { return; }
        var f = document.querySelector('#' + b.dataset.thOpen + ' form'), v = JSON.parse(b.dataset.v || '{}'), go = f.querySelector('.th-save'), s = f.querySelector('.wd-says');
        f.reset(); if (!go.dataset.t) { go.dataset.t = go.textContent; } unask(f);
        f.dataset.url = b.dataset.url; f.dataset.open = b.dataset.open || ''; f.querySelector('.wd-who').textContent = b.dataset.who; if (s) { s.textContent = b.dataset.says || ''; }
        [].forEach.call(f.querySelectorAll('.wd-o0'), function (d) { d.style.display = b.dataset.open ? 'none' : ''; }); [].forEach.call(f.querySelectorAll('.wd-o1'), function (d) { d.style.display = b.dataset.open ? '' : 'none'; });
        Object.keys(v).forEach(function (k) { [].forEach.call(f.querySelectorAll('[name="' + k + '"]'), function (i) { if (i.type === 'radio' || i.type === 'checkbox') { i.checked = v[k] !== null && v[k] !== '' && i.value === String(v[k]); } else { i.value = v[k] === null ? '' : v[k]; } }); });
        show(f);
    }, true);
})();
</script>
