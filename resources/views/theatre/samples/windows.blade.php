{{-- the windows of the steps of a piece: they serve every line, filled in before they open --}}
@php $Pc = \App\Utils\TissueCare::class; @endphp
<style>
    .pc-row { display: block; } .pc-row:hover, .pc-row:focus { box-shadow: none; } .pc-row:target { box-shadow: 0 0 0 3px #a5f3fc; } .pc-row > div { margin-top: 3px; } .pc-row .acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; } .pc-row .acts:empty { display: none; }
    .pc-row .acts .btn { min-height: 42px; display: inline-flex; align-items: center; gap: 7px; white-space: normal; } .pc-line { font-weight: 600; } .pc-res { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 9px; padding: 8px 11px; }
    .pc-says { background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 9px; padding: 9px 12px; white-space: pre-line; max-height: 260px; overflow: auto; margin-bottom: 12px; }
    @media (max-width: 600px) { .pc-row .acts .btn { flex: 1 1 46%; justify-content: center; } }
</style>
@php $pc_win = [
    'read' => ['tissue.do_read', 'messages.save', 'btn-success'], 'tell' => ['tissue.do_tell', 'messages.save', 'btn-success'], 'given' => ['tissue.do_give', 'messages.save', 'btn-success'], 'expect' => ['tissue.do_expect', 'messages.save', 'btn-success'],
    'fix' => ['theatre.do_fix', 'messages.save', 'btn-success'], 'unsend' => ['tissue.do_unsend', 'tissue.do_unsend', 'btn-danger'], 'close' => ['tissue.close_t', 'messages.save', 'btn-danger'],
]; @endphp
@foreach ($pc_win as $w => [$pc_title, $pc_go, $pc_cls])
    @continue(in_array($w, ['read', 'tell'], true) ? ! $Pc::mayRead() : ! ($Pc::mayWrite() || $Pc::mayRead()))
    <div class="modal fade th-win mc-win" id="ts_{{ $w }}" tabindex="-1" role="dialog" aria-labelledby="ts_{{ $w }}_t"><div class="modal-dialog" role="document">
        <form class="modal-content" autocomplete="off" data-base="{{ url('theatre/samples') }}" data-end="{{ $w }}" data-url="">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="ts_{{ $w }}_t">@lang($pc_title)</h4></div>
            <div class="modal-body"><p class="pc-who" style="font-weight:700"></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                @if ($w === 'read')
                    <div class="pc-says" style="display:none"></div>
                    <div class="form-group" data-f="finding" role="radiogroup" aria-label="@lang('tissue.finding')"><b>@lang('tissue.finding') *</b><div class="mc-ch">@foreach ($Pc::FINDINGS as $k)<label class="{{ $k === 'cancer' ? 'b' : '' }}"><input type="radio" name="finding" value="{{ $k }}">{{ __('tissue.f_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="next_words"><label for="ts_nw">@lang('tissue.next')</label><textarea name="next_words" id="ts_nw" class="form-control" rows="2" maxlength="500" placeholder="@lang('tissue.next_ph')"></textarea><div class="err" role="alert"></div></div>
                    <div class="form-group mc-ch"><label><input type="checkbox" name="told" value="1">@lang('tissue.told_now')</label></div>
                @endif
                @if ($w === 'read' || $w === 'tell')
                    <div @if ($w === 'read') data-if="told=1" @endif>
                        <div class="form-group" data-f="told_who" role="radiogroup" aria-label="@lang('tissue.told_who')"><b>@lang('tissue.told_who') *</b><div class="mc-ch"><label><input type="radio" name="told_who" value="patient" checked>@lang('tissue.w_patient')</label><label><input type="radio" name="told_who" value="family">@lang('tissue.w_family')</label></div><div class="err" role="alert"></div></div>
                        <div class="form-group" data-f="told_name" data-if="told_who=family"><label for="ts_{{ $w }}_tn">@lang('tissue.told_name') *</label><input type="text" name="told_name" id="ts_{{ $w }}_tn" class="form-control" maxlength="150"><div class="err" role="alert"></div></div>
                        <div class="form-group" data-f="told_on" style="margin:0"><label for="ts_{{ $w }}_to">@lang('tissue.told_on')</label><input type="date" name="told_on" id="ts_{{ $w }}_to" class="form-control" style="max-width:220px" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}"><div class="err" role="alert"></div></div>
                    </div>
                @elseif ($w === 'given')
                    <div class="form-group" data-f="given_to" style="margin:0"><label for="ts_gt">@lang('tissue.given_to') *</label><input type="text" name="given_to" id="ts_gt" class="form-control" maxlength="150" placeholder="@lang('tissue.given_ph')"><div class="err" role="alert"></div></div>
                @elseif ($w === 'expect')
                    <div class="form-group" data-f="expected_on" style="margin:0"><label for="ts_eo">@lang('tissue.expected_on')</label><input type="date" name="expected_on" id="ts_eo" class="form-control" style="max-width:220px" min="{{ today()->toDateString() }}"><p class="help-block">@lang('tissue.expect_h')</p><div class="err" role="alert"></div></div>
                @elseif ($w === 'unsend')
                    <div class="form-group" data-f="why" style="margin:0"><label for="ts_uw">@lang('tissue.why') *</label><input type="text" name="why" id="ts_uw" class="form-control" maxlength="240"><p class="help-block">@lang('tissue.unsend_h')</p><div class="err" role="alert"></div></div>
                @elseif ($w === 'close')
                    <div class="form-group" data-f="close_reason" role="radiogroup" aria-label="@lang('tissue.why')"><b>@lang('tissue.why') *</b><div class="mc-ch">@foreach ($Pc::CLOSE as $k)<label><input type="radio" name="close_reason" value="{{ $k }}">{{ __('tissue.c_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="close_note" style="margin:0"><label for="ts_cn">@lang('tissue.close_words')</label><input type="text" name="close_note" id="ts_cn" class="form-control" maxlength="240"><div class="err" role="alert"></div></div>
                @elseif ($w === 'fix')
                    @include('theatre.samples.fields', ['id' => 'ts_fx'])
                @endif
                @include('theatre.partials.ask')
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn {{ $pc_cls }} th-save">@lang($pc_go)</button></div>
        </form></div></div>
@endforeach
<script>
// PosInnova: pieces taken in an operation: only the questions that matter are shown; one window serves every line
(function () {
    function val(f, n) { var e = f.querySelector('[name="' + n + '"]:checked') || f.querySelector('select[name="' + n + '"]'); return e ? e.value : ''; }
    function show(f) { [].forEach.call(f.querySelectorAll('[data-if]'), function (d) { var p = d.dataset.if.split('='); d.style.display = val(f, p[0]) === p[1] ? '' : 'none'; }); }
    document.addEventListener('change', function (e) { var f = e.target.closest('form'); if (f && f.querySelector('[data-if]')) { show(f); } });
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.pc-w'); if (!b) { return; }
        var f = document.querySelector('#' + b.dataset.thOpen + ' form'), v = JSON.parse(b.dataset.v || '{}'), s = f.querySelector('.pc-says'), a = f.querySelector('.th-askbox'), go = f.querySelector('.th-save');
        f.reset(); delete f.dataset.sure; if (!go.dataset.t) { go.dataset.t = go.textContent; } go.textContent = go.dataset.t; if (a) { a.style.display = 'none'; }
        f.dataset.url = f.dataset.base + '/' + b.dataset.id + '/' + f.dataset.end; f.querySelector('.pc-who').textContent = b.dataset.who;
        if (s) { s.textContent = b.dataset.res || ''; s.style.display = b.dataset.res ? '' : 'none'; }
        Object.keys(v).forEach(function (k) { [].forEach.call(f.querySelectorAll('[name="' + k + '"]'), function (i) { if (i.type === 'radio' || i.type === 'checkbox') { i.checked = i.value === String(v[k]); } else { i.value = v[k] === null ? '' : v[k]; } }); });
        show(f);
    }, true);
    [].forEach.call(document.querySelectorAll('form'), function (f) { if (f.querySelector('[data-if]')) { show(f); } });
})();
</script>
