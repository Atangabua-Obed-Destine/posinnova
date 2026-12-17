<script>
// PosInnova theatre: every form is sent in the background; what is refused or asked is said in place
(function () {
    var CSRF = @json(csrf_token()), T = { wrong: @json(__('messages.something_went_wrong')), sure: @json(__('theatre.sure')), anyway: @json(__('theatre.go_on')) };
    function say(f, m) { var e = f.querySelector('.th-msg'); if (!e) { if (m) { toastr.error(m); } return; } e.textContent = m || ''; e.style.display = m ? '' : 'none'; }
    function clear(f) { say(f, ''); [].forEach.call(f.querySelectorAll('.err'), function (e) { e.textContent = ''; }); [].forEach.call(f.querySelectorAll('.miss'), function (e) { e.classList.remove('miss'); }); }
    function words(f) {
        [].forEach.call(f.querySelectorAll('.th-words'), function (w) {
            var q = w.closest('.th-q'), c = q.querySelector('input[type=radio]:checked'), on = JSON.parse(w.dataset.on), l = c && on[c.value];
            w.style.display = l ? '' : 'none'; if (l) { w.placeholder = l; w.setAttribute('aria-label', l); }
        });
        var o = f.querySelector('[name=outcome]:checked'), ch = f.querySelector('.th-charge');
        if (ch) { var early = o && o.value !== 'done'; ch.style.display = early ? '' : 'none'; f.querySelector('.th-bill-all').style.display = early ? 'none' : ''; var p = f.querySelector('[name=charge]:checked'); f.querySelector('.th-part').style.display = early && p && p.value === 'part' ? '' : 'none'; }
        var by = f.querySelector('[name=by]:checked'); if (f.querySelector('.th-cname')) { var v = by ? by.value : ''; f.querySelector('.th-cname').style.display = v && v !== 'patient' && v !== 'refused' ? '' : 'none'; f.querySelector('.th-cname label').textContent = f.dataset[v === 'doctors' ? 'doctors' : 'name']; }
        var k = f.querySelector('[name=at_k]:checked'); if (k) { f.querySelector('.mc-at').style.display = k.value === 'other' ? '' : 'none'; }
    }
    function send(f) {
        var b = f.querySelector('.th-save'); if (b.disabled) { return; } b.disabled = true; clear(f);
        var fd = new FormData(f), k = f.querySelector('[name=at_k]:checked'); fd.delete('at_k');
        [].forEach.call(f.querySelectorAll('.th-words'), function (w) { if (w.style.display === 'none') { fd.delete(w.name); } });
        if (k && k.value === 'other') { fd.append('at', f.querySelector('.at-d').value + ' ' + f.querySelector('.at-h').value + ':' + f.querySelector('.at-m').value); }
        if (f.dataset.sure) { fd.append('sure', 1); } fd.append('_token', CSRF); if (f.dataset.method) { fd.append('_method', f.dataset.method); }
        fetch(f.dataset.url, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
            if (d.success) { window.onbeforeunload = null; if (d.go) { location.href = d.go; } else { location.reload(); } return; }
            b.disabled = false; var first = null, n = 0, ask = f.querySelector('.th-askbox ul'); ask = ask && ask.parentNode;
            Object.keys(d.errors || {}).forEach(function (i) { n++; var q = f.querySelector('[data-f="' + i + '"]'); if (!q) { return; } q.classList.add('miss'); (q.classList.contains('err') ? q : q.querySelector('.err')).textContent = d.errors[i]; if (!first) { first = q; } });
            if (d.ask && d.ask.length && ask) {
                ask.querySelector('ul').innerHTML = ''; d.ask.forEach(function (m) { var li = document.createElement('li'); li.textContent = m; ask.querySelector('ul').appendChild(li); });
                ask.style.display = ''; ask.querySelector('.w').style.display = d.why ? '' : 'none'; f.dataset.sure = 1; b.textContent = d.label || (d.why ? T.anyway : T.sure); ask.scrollIntoView({ block: 'center' }); if (d.why) { ask.querySelector('input').focus({ preventScroll: true }); } return;
            }
            say(f, d.msg || T.wrong); if (first) { first.scrollIntoView({ block: 'center' }); } else { var m = f.querySelector('.th-msg'); if (m) { m.scrollIntoView({ block: 'center' }); } }
        }).catch(function () { b.disabled = false; say(f, T.wrong); });
    }
    document.addEventListener('click', function (e) {
        var o = e.target.closest('[data-th-open]');
        if (o) { e.preventDefault(); var w = document.getElementById(o.dataset.thOpen), f = w.querySelector('form'); clear(f); words(f); jQuery(w).modal('show'); return; }
        var s = e.target.closest('[data-th-show]');
        if (s) { e.preventDefault(); var x = document.getElementById(s.dataset.thShow); x.style.display = ''; s.style.display = 'none'; if (window.PiPoints) { PiPoints.init(x); } var i = x.querySelector('input,textarea'); if (i) { i.focus(); } return; }
        var p = e.target.closest('[data-th-post]');
        if (p) { e.preventDefault(); if (p.disabled || (p.dataset.q && !window.confirm(p.dataset.q))) { return; } p.disabled = true; var fd = new FormData(); fd.append('_token', CSRF);
            fetch(p.dataset.thPost, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) { if (d.success) { location.reload(); } else { p.disabled = false; toastr.error(d.msg || T.wrong); } }).catch(function () { p.disabled = false; toastr.error(T.wrong); }); }
    });
    function changed(e) {
        var f = e.target.closest('.th-win form, form.th-form'); if (!f) { return; } words(f);
        var q = e.target.closest('.miss'); if (q) { q.classList.remove('miss'); var r = q.querySelector('.err'); if (r) { r.textContent = ''; } }
        var w = e.target.closest('.th-q'); w = w && e.target.type === 'radio' && w.querySelector('.th-words'); if (w && w.style.display !== 'none') { w.focus(); }
    }
    // (jQuery comes after this script; the lists to search in send their change through it only)
    document.addEventListener('DOMContentLoaded', function () { jQuery(document).on('change', changed); });
    document.addEventListener('submit', function (e) { if (e.target.matches('.th-win form, form.th-form')) { e.preventDefault(); send(e.target); } });
    [].forEach.call(document.querySelectorAll('form.th-form'), words);
})();
</script>
