{{--
    PosInnova: in the consultation form, finding a test or exam this hospital has not set up, in the whole shared list
    (App\Utils\SharedTests). Each one found is asked either "done elsewhere" (a slip, App\Utils\OutsideTests) or
    "we do it here, not set up yet" (the lab / imaging is asked to set its price; the patient is billed then).
    $stp_kind: lab | imaging.  Sends {kind}_pick[] = "s12:out", "o5:here".
--}}
@php
    $stp_bid = (int) session('user.business_id');
    $stp_can_out = \App\Utils\OutsideTests::available() && \App\Utils\OutsideTests::canRequest();
    $stp_old = \App\Utils\SharedTests::describePicks($stp_bid, $stp_kind, (array) old($stp_kind.'_pick', []));
@endphp
<div class="stp-find" id="stp_find_{{ $stp_kind }}" data-kind="{{ $stp_kind }}" data-out="{{ $stp_can_out ? 1 : 0 }}">
    <label for="stp_q_{{ $stp_kind }}" style="margin-top:6px">
        <i class="fas fa-search"></i> @lang($stp_kind === 'lab' ? 'shared_tests.find_lab' : 'shared_tests.find_img')
    </label>
    <div class="stp-find-wrap">
        <input type="search" class="form-control stp-find-q" id="stp_q_{{ $stp_kind }}" autocomplete="off" maxlength="80"
               placeholder="{{ __($stp_kind === 'lab' ? 'shared_tests.find_lab_ph' : 'shared_tests.find_img_ph') }}">
        <div class="stp-find-res" role="listbox" hidden></div>
    </div>
    <p class="help-block small" style="margin:4px 0 0">@lang('shared_tests.find_help')</p>
    <div class="stp-picks">
        @foreach($stp_old as $i => $p)
            <div class="stp-pick" data-key="{{ $p['key'] }}">
                <div class="stp-pick-name"><strong>{{ $p['name'] }}</strong> <small class="text-muted">{{ $p['group'] }}</small></div>
                <input type="hidden" name="{{ $stp_kind }}_pick[]" value="{{ $p['key'] }}:{{ $p['how'] }}">
                <div class="stp-pick-how">
                    @if($stp_can_out)
                        <label><input type="radio" name="stp_how_{{ $stp_kind }}_{{ $p['key'] }}" value="out" @checked($p['how'] === 'out')> @lang('shared_tests.how_out')</label>
                    @endif
                    <label><input type="radio" name="stp_how_{{ $stp_kind }}_{{ $p['key'] }}" value="here" @checked($p['how'] === 'here' || ! $stp_can_out)> @lang('shared_tests.how_here')</label>
                    <button type="button" class="btn btn-link btn-xs stp-pick-del" title="{{ __('shared_tests.remove') }}"><i class="fas fa-times"></i></button>
                </div>
            </div>
        @endforeach
    </div>
</div>

@once
@php($stpF = ['none' => __('shared_tests.find_none'), 'out' => __('shared_tests.how_out'), 'here' => __('shared_tests.how_here'),
    'remove' => __('shared_tests.remove'), 'here_note' => __('shared_tests.how_here_note'), 'off' => __('shared_tests.search_switched_off'),
    'out_short' => __('shared_tests.out_short'), 'here_short' => __('shared_tests.here_short'), 'already' => __('shared_tests.already_picked'),
    'done_here' => __('shared_tests.done_here_tick'), 'proc' => __('procedures.finder_is_proc')])
<style>
    .stp-find { border-top:1px dashed #cbd5e1; margin-top:10px; padding-top:8px; }
    .stp-find-wrap { position:relative; max-width:560px; }
    .stp-find-res { position:absolute; left:0; right:0; top:100%; z-index:30; background:#fff; border:1px solid #cbd5e1; border-radius:6px; box-shadow:0 8px 20px rgba(0,0,0,.12); max-height:300px; overflow:auto; }
    .stp-find-res button { display:block; width:100%; text-align:left; border:0; background:#fff; padding:7px 10px; border-bottom:1px solid #f1f5f9; }
    .stp-find-res button:hover, .stp-find-res button:focus { background:#eff6ff; outline:none; }
    .stp-find-res button small { color:#64748b; display:block; }
    .stp-find-res .stp-none { padding:8px 10px; color:#64748b; }
    .stp-pick { display:flex; flex-wrap:wrap; gap:6px 14px; align-items:center; border:1px solid #fcd34d; background:#fffbeb; border-radius:6px; padding:6px 10px; margin-top:6px; }
    .stp-pick-name { flex:1 1 220px; min-width:0; }
    .stp-pick-how { display:flex; flex-wrap:wrap; gap:4px 12px; align-items:center; }
    .stp-pick-how label { font-weight:normal; margin:0; cursor:pointer; display:inline-flex; gap:4px; align-items:center; }
    .stp-pick-note { flex-basis:100%; font-size:12px; color:#92400e; }
    .stp-find-res button.stp-local small { color:#047857; }
    .checkbox.stp-flash { background:#d1fae5; border-radius:4px; transition:background .3s; }
    h5.stp-cat-h { margin:10px 0 2px; font-weight:700; color:#475569; font-size:12.5px; text-transform:uppercase; letter-spacing:.03em; }
</style>
<script>
window.StpPicks = (function () {
    var L = {!! json_encode($stpF) !!};
    var esc = function (s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); };
    var note = function (pick) {
        var how = pick.querySelector('input[type=radio]:checked'), n = pick.querySelector('.stp-pick-note');
        if (how && how.value === 'here') {
            if (! n) { n = document.createElement('div'); n.className = 'stp-pick-note'; pick.appendChild(n); }
            n.textContent = L.here_note;
        } else if (n) { n.remove(); }
    };
    var sync = function (pick) {
        var how = pick.querySelector('input[type=radio]:checked');
        pick.querySelector('input[type=hidden]').value = pick.getAttribute('data-key') + ':' + (how ? how.value : 'here');
        note(pick);
    };
    var add = function (box, it) {
        var kind = box.getAttribute('data-kind'), list = box.querySelector('.stp-picks');
        if (list.querySelector('.stp-pick[data-key="' + it.key + '"]')) { if (window.toastr) { toastr.info(L.already); } return; }
        var canOut = box.getAttribute('data-out') === '1', rn = 'stp_how_' + kind + '_' + it.key;
        var d = document.createElement('div');
        d.className = 'stp-pick';
        d.setAttribute('data-key', it.key);
        d.innerHTML = '<div class="stp-pick-name"><strong>' + esc(it.name) + '</strong> <small class="text-muted">' + esc(it.group) + '</small></div>'
            + '<input type="hidden" name="' + kind + '_pick[]" value="">'
            + '<div class="stp-pick-how">'
            + (canOut ? '<label><input type="radio" name="' + rn + '" value="out" checked> ' + esc(L.out) + '</label>' : '')
            + '<label><input type="radio" name="' + rn + '" value="here"' + (canOut ? '' : ' checked') + '> ' + esc(L.here) + '</label>'
            + '<button type="button" class="btn btn-link btn-xs stp-pick-del" title="' + esc(L.remove) + '"><i class="fas fa-times"></i></button></div>';
        list.appendChild(d);
        sync(d);
    };
    var timer = null;
    var norm = function (s) {
        return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/œ/g, 'oe').replace(/[^a-z0-9]+/g, ' ').trim();
    };
    // what this hospital does, already in the box above: ticked from here too
    var local = function (box, v) {
        var words = norm(v).split(' ').filter(Boolean), sec = box.closest('.cf-sec') || document;
        if (! words.length) { return []; }
        // the procedures the clinic does are found too: they are ticked in their own box, never asked of the lab
        var cands = [].slice.call(sec.querySelectorAll('.checkbox[data-find]')), ps = document.getElementById('cf_sec_proc');
        if (ps && ps !== sec) { cands = cands.concat([].slice.call(ps.querySelectorAll('.checkbox[data-find]'))); }
        return cands.filter(function (c) {
            var hay = ' ' + c.getAttribute('data-find') + ' ';
            return words.every(function (w) { return hay.indexOf(' ' + w) !== -1; });
        }).slice(0, 8).map(function (c) {
            var l = c.querySelector('label');
            return { local: c, proc: !! c.closest('#cf_sec_proc'), name: l ? l.textContent.replace(/\s+/g, ' ').trim() : '' };
        });
    };
    var run = function (box) {
        var input = box.querySelector('.stp-find-q'), res = box.querySelector('.stp-find-res'), v = input.value.trim();
        if (v.length < 2) { res.hidden = true; res.innerHTML = ''; return; }
        var here = local(box, v);
        $.getJSON('{{ url('clinic/shared-tests/search') }}', { kind: box.getAttribute('data-kind'), q: v }, function (r) {
            if (input.value.trim() !== v) { return; }
            var items = here.concat((r && r.items) || []);
            res.innerHTML = items.length ? items.map(function (it, i) {
                return '<button type="button" data-i="' + i + '"' + (it.local ? ' class="stp-local"' : '') + '><strong>' + esc(it.name) + '</strong>'
                    + '<small>' + esc(it.proc ? L.proc : (it.local ? L.done_here : [it.group, it.other, it.note].filter(Boolean).join(' · '))) + '</small></button>';
            }).join('') : '<div class="stp-none">' + esc(L.none) + '</div>';
            res._items = items;
            res.hidden = false;
        });
    };
    var tickLocal = function (c) {
        var cb = c.querySelector('input[type=checkbox]');
        if (cb && ! cb.checked) { cb.checked = true; cb.dispatchEvent(new Event('change', { bubbles: true })); }
        c.scrollIntoView({ block: 'center', behavior: 'smooth' });
        c.classList.add('stp-flash');
        setTimeout(function () { c.classList.remove('stp-flash'); }, 1600);
    };
    document.addEventListener('input', function (e) {
        var box = e.target.closest && e.target.closest('.stp-find');
        if (! box || ! e.target.classList.contains('stp-find-q')) { return; }
        clearTimeout(timer);
        timer = setTimeout(function () { run(box); }, 250);
    });
    document.addEventListener('click', function (e) {
        var b = e.target.closest && e.target.closest('.stp-find-res button');
        if (b) {
            var box = b.closest('.stp-find'), res = box.querySelector('.stp-find-res'), it = res._items[parseInt(b.getAttribute('data-i'), 10)];
            if (it.proc && ! it.local) { if (window.PbProcedures) { PbProcedures.open(it.name); } } else if (it.local) { tickLocal(it.local); } else { add(box, it); }
            res.hidden = true;
            box.querySelector('.stp-find-q').value = '';
            return;
        }
        var del = e.target.closest && e.target.closest('.stp-pick-del');
        if (del) { del.closest('.stp-pick').remove(); return; }
        document.querySelectorAll('.stp-find-res').forEach(function (r) { if (! r.contains(e.target)) { r.hidden = true; } });
    });
    document.addEventListener('change', function (e) {
        var pick = e.target.closest && e.target.closest('.stp-pick');
        if (pick && e.target.type === 'radio') { sync(pick); }
    });
    document.addEventListener('keydown', function (e) {
        if (! e.target.classList || ! e.target.classList.contains('stp-find-q')) { return; }
        var res = e.target.closest('.stp-find').querySelector('.stp-find-res');
        if (e.key === 'Enter') { e.preventDefault(); var f = res.querySelector('button'); if (f && ! res.hidden) { f.click(); } }
        if (e.key === 'ArrowDown') { var g = res.querySelector('button'); if (g) { e.preventDefault(); g.focus(); } }
        if (e.key === 'Escape') { res.hidden = true; }
    });
    var init = function () { document.querySelectorAll('.stp-pick').forEach(sync); };
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', init); } else { init(); }
    return {
        // for the summary shown before finishing: "Lipid profile (done elsewhere)"
        text: function (kind) {
            return [].map.call(document.querySelectorAll('#stp_find_' + kind + ' .stp-pick'), function (p) {
                var how = p.querySelector('input[type=radio]:checked');
                return p.querySelector('.stp-pick-name strong').textContent + ' (' + (how && how.value === 'out' ? L.out_short : L.here_short) + ')';
            });
        }
    };
})();
</script>
@endonce
