{{--
    PosInnova hospital step 3: ICD-10 coded diagnoses on the consultation form (App\Utils\ClinicIcd10).
    The doctor searches by words (English or French, "palu", "hta") or by code; each pick is a chip:
    the first is the main diagnosis; confirmed or suspected; new case or follow-up (worked out, can be changed).
    A notifiable disease says so at once. The free-text diagnosis below stays as it was.
    $dx_rows, $visit, $c_edit
--}}
@php
    $dx_t = [
        'main' => __('phealth.dx_main'), 'make_main' => __('phealth.dx_make_main'), 'confirmed' => __('phealth.dx_confirmed'), 'suspected' => __('phealth.dx_suspected'),
        'new' => __('phealth.dx_new_case'), 'remove' => __('messages.delete'), 'suggest' => __('phealth.dx_suggest'), 'add' => __('phealth.dx_add'),
        'mape_now' => __('phealth.dx_mape_now'), 'mape_week' => __('phealth.dx_mape_week'), 'none' => __('phealth.dx_no_match'),
        'certainty' => __('phealth.dx_certainty'), 'used' => __('phealth.dx_used_here'),
    ];
@endphp
<div class="dx-wrap" id="dx_wrap">
    <input type="hidden" name="dx_present" value="1">
    <label for="dx_search">@lang('phealth.dx_label')</label>
    <div class="dx-search-row">
        <i class="fas fa-search" aria-hidden="true"></i>
        <input type="text" id="dx_search" class="form-control" autocomplete="off" placeholder="@lang('phealth.dx_search_ph')">
    </div>
    <div id="dx_list" class="dx-list" aria-live="polite"></div>
    <div id="dx_mape" class="dx-mape" hidden></div>
    <div id="dx_suggest" class="dx-suggest" hidden></div>
</div>
<style>
    .dx-wrap { border: 1px solid #d0d5dd; border-radius: 12px; padding: 10px 12px; margin-bottom: 12px; background: #f9fafb; }
    .dx-wrap > label { font-weight: 700; }
    .dx-search-row { position: relative; }
    .dx-search-row i { position: absolute; left: 10px; top: 11px; color: #98a2b3; }
    .dx-search-row input { padding-left: 32px; }
    .dx-list { display: flex; flex-direction: column; gap: 6px; margin-top: 8px; }
    .dx-chip { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; background: #fff; border: 1px solid #d0d5dd; border-radius: 10px; padding: 6px 10px; }
    .dx-chip.is-main { border-color: #1570ef; box-shadow: inset 4px 0 0 #1570ef; }
    .dx-code { font-family: monospace; font-weight: 700; background: #eff8ff; color: #175cd3; border-radius: 6px; padding: 1px 6px; }
    .dx-title { flex: 1 1 200px; font-weight: 600; }
    .dx-main { font-size: 11px; font-weight: 700; color: #175cd3; text-transform: uppercase; }
    .dx-chip select { height: 32px; border-radius: 8px; border: 1px solid #d0d5dd; }
    .dx-chip label { margin: 0; font-weight: 500; display: flex; align-items: center; gap: 4px; }
    .dx-chip .dx-x, .dx-chip .dx-up { border: 0; background: none; color: #667085; min-width: 32px; min-height: 32px; }
    .dx-chip .dx-x:hover { color: #b42318; }
    .dx-tag { font-size: 11px; font-weight: 700; border-radius: 999px; padding: 1px 8px; }
    .dx-tag-now { background: #b42318; color: #fff; }
    .dx-tag-week { background: #fedf89; color: #7a2e0e; }
    .dx-tag-used { background: #ecfdf3; color: #067647; font-weight: 600; }
    .dx-mape { margin-top: 8px; border-radius: 10px; padding: 8px 10px; font-weight: 600; }
    .dx-mape.is-now { background: #fef3f2; border: 1px solid #f04438; color: #912018; }
    .dx-mape.is-week { background: #fffaeb; border: 1px solid #fedf89; color: #7a2e0e; }
    .dx-suggest { margin-top: 8px; font-size: 13px; }
    .dx-suggest button { margin: 2px 6px 2px 0; border: 1px dashed #1570ef; background: #fff; color: #175cd3; border-radius: 8px; padding: 3px 10px; min-height: 30px; }
    .ui-autocomplete .dx-ac-code { font-family: monospace; font-weight: 700; color: #175cd3; margin-right: 6px; }
    .ui-autocomplete .dx-ac-other { display: block; font-size: 12px; color: #667085; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    var T = @json($dx_t);
    var URL = @json(action([\App\Http\Controllers\ClinicPublicHealthController::class, 'icdSearch']));
    var CTX = { contact_id: {{ (int) $visit->contact_id }}, consultation_id: {{ (int) optional($c_edit)->id }} };
    var $list = $('#dx_list'), n = 0;
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"]/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;' }[c]; }); }

    function has(code) { return $list.find('.dx-chip[data-code="' + code + '"]').length > 0; }
    function refresh() {
        var $c = $list.children('.dx-chip');
        $c.removeClass('is-main').find('.dx-main').remove();
        $c.find('.dx-up').show();
        $c.first().addClass('is-main').find('.dx-up').hide().end().find('.dx-code').after('<span class="dx-main">' + esc(T.main) + '</span>');
        // the notifiable diseases among the codes
        var now = [], week = [];
        $c.each(function () {
            var m = $(this).data('mape');
            if (m) { ($(this).data('immediate') ? now : week).push($(this).data('mapeLabel')); }
        });
        var $m = $('#dx_mape');
        if (now.length) {
            $m.attr('class', 'dx-mape is-now').html('<i class="fas fa-bullhorn"></i> ' + esc(T.mape_now.replace(':disease', now.join(', ')))).prop('hidden', false);
        } else if (week.length) {
            $m.attr('class', 'dx-mape is-week').html('<i class="fas fa-clipboard-list"></i> ' + esc(T.mape_week.replace(':disease', week.join(', ')))).prop('hidden', false);
        } else {
            $m.prop('hidden', true);
        }
        suggest();
    }
    function add(d) {
        if (!d || !d.code || has(d.code)) { return; }
        var i = n++;
        var tag = d.mape ? '<span class="dx-tag ' + (d.immediate ? 'dx-tag-now' : 'dx-tag-week') + '">' + esc(d.mape_label) + '</span>' : '';
        var isNew = d['new'] === null || d['new'] === undefined ? (d.new_case === undefined ? 1 : (d.new_case ? 1 : 0)) : parseInt(d['new'], 10);
        var $c = $('<div class="dx-chip">').attr('data-code', d.code).data({ mape: d.mape || '', immediate: d.immediate ? 1 : 0, mapeLabel: d.mape_label || '' }).html(
            '<input type="hidden" name="dx[' + i + '][code]" value="' + esc(d.code) + '">' +
            '<input type="hidden" name="dx[' + i + '][new]" class="dx-new-v" value="' + (d['new'] === null || d['new'] === undefined ? '' : isNew) + '">' +
            '<span class="dx-code">' + esc(d.code) + '</span><span class="dx-title">' + esc(d.title) + '</span>' + tag +
            '<select name="dx[' + i + '][certainty]" aria-label="' + esc(T.certainty) + '"><option value="confirmed">' + esc(T.confirmed) + '</option><option value="suspected"' + (d.certainty === 'suspected' ? ' selected' : '') + '>' + esc(T.suspected) + '</option></select>' +
            '<label><input type="checkbox" class="dx-new"' + (isNew ? ' checked' : '') + '> ' + esc(T['new']) + '</label>' +
            '<button type="button" class="dx-up" title="' + esc(T.make_main) + '" aria-label="' + esc(T.make_main) + '"><i class="fas fa-arrow-up"></i></button>' +
            '<button type="button" class="dx-x" title="' + esc(T.remove) + '" aria-label="' + esc(T.remove) + ' ' + esc(d.code) + '"><i class="fas fa-times"></i></button>');
        $list.append($c);
        refresh();
    }
    $list.on('change', '.dx-new', function () { $(this).closest('.dx-chip').find('.dx-new-v').val(this.checked ? 1 : 0); });
    $list.on('click', '.dx-x', function () { $(this).closest('.dx-chip').remove(); refresh(); });
    $list.on('click', '.dx-up', function () { $list.prepend($(this).closest('.dx-chip')); refresh(); });

    // the free-text diagnosis follows the codes: a picked title goes in when the text does not say it yet
    function addText(title) {
        var $t = $('#diagnosis'), v = $t.val() || '';
        if (v.toLowerCase().indexOf(String(title).toLowerCase()) >= 0) { return; }
        $t.val(v.replace(/\s+$/, '') + (v.trim() ? '\n' : '') + title).trigger('input');
    }

    $('#dx_search').autocomplete({
        minLength: 2, delay: 200, autoFocus: true,
        source: function (req, res) {
            $.getJSON(URL, $.extend({ q: req.term }, CTX)).done(function (d) { res(d && d.length ? d : [{ none: true }]); }).fail(function () { res([]); });
        },
        focus: function () { return false; },
        select: function (e, ui) {
            if (!ui.item.none) { add(ui.item); addText(ui.item.title); }
            $(this).val('');
            return false;
        },
    }).autocomplete('instance')._renderItem = function (ul, item) {
        if (item.none) { return $('<li class="ui-state-disabled">').append('<div>' + esc(T.none) + '</div>').appendTo(ul); }
        var tag = item.mape ? ' <span class="dx-tag ' + (item.immediate ? 'dx-tag-now' : 'dx-tag-week') + '">' + esc(item.mape_label) + '</span>' : '';
        if (item.used) { tag += ' <span class="dx-tag dx-tag-used">' + esc(T.used) + '</span>'; }
        return $('<li>').append('<div><span class="dx-ac-code">' + esc(item.code) + '</span>' + esc(item.title) + tag + '<span class="dx-ac-other">' + esc(item.other) + '</span></div>').appendTo(ul);
    };

    // what the doctor wrote without a code: the best code for each line, to add in one tap
    var sugT = null, asked = {};
    function suggest() {
        clearTimeout(sugT);
        sugT = setTimeout(function () {
            var titles = $list.find('.dx-title').map(function () { return $(this).text().toLowerCase(); }).get();
            var lines = ($('#diagnosis').val() || '').split(/\n|;/).map(function (x) { return x.trim(); }).filter(function (x) {
                return x.length >= 3 && titles.indexOf(x.toLowerCase()) < 0;
            }).slice(0, 4);
            var $s = $('#dx_suggest');
            if (!lines.length) { $s.prop('hidden', true).empty(); return; }
            var found = [], left = lines.length;
            lines.forEach(function (line) {
                var done = function (d) {
                    if (d && d[0] && !has(d[0].code)) { found.push(d[0]); }
                    if (--left === 0) {
                        if (!found.length) { $s.prop('hidden', true).empty(); return; }
                        $s.html(esc(T.suggest) + ' ').prop('hidden', false);
                        found.forEach(function (it) {
                            $('<button type="button">').html('<b>' + esc(it.code) + '</b> ' + esc(it.title) + ' · ' + esc(T.add)).on('click', function () { add(it); $(this).remove(); }).appendTo($s);
                        });
                    }
                };
                if (asked[line]) { done(asked[line]); return; }
                $.getJSON(URL, $.extend({ q: line, limit: 1 }, CTX)).done(function (d) { asked[line] = d; done(d); }).fail(function () { done(null); });
            });
        }, 500);
    }
    $(document).on('change blur', '#diagnosis', suggest);

    window.ConsultForm = window.ConsultForm || {};
    window.ConsultForm.addDx = add;
    window.ConsultForm.readDx = function () {
        return $list.children('.dx-chip').map(function () {
            var $c = $(this);
            return { code: $c.data('code') || $c.attr('data-code'), title: $c.find('.dx-title').text(), certainty: $c.find('select').val(),
                'new': $c.find('.dx-new-v').val(), new_case: $c.find('.dx-new').is(':checked') ? 1 : 0,
                mape: $c.data('mape'), immediate: $c.data('immediate'), mape_label: $c.data('mapeLabel') };
        }).get();
    };
    window.ConsultForm.setDx = function (rows) { $list.empty(); (rows || []).forEach(add); refresh(); };
    window.ConsultForm.dxText = function () { return $list.children('.dx-chip').map(function () { return $(this).find('.dx-code').text() + ' ' + $(this).find('.dx-title').text() + ($(this).find('select').val() === 'suspected' ? ' (' + T.suspected + ')' : ''); }).get().join('\n'); };

    @json($dx_rows).forEach(add);
    refresh();
});
</script>
