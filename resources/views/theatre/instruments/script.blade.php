<script>
// PosInnova: sterilisation: only the questions that matter are shown; one window serves every line
(function () {
    function val(f, n) { var e = f.querySelector('[name="' + n + '"]:checked'); return e ? e.value : ''; }
    function show(f) { [].forEach.call(f.querySelectorAll('[data-sif]'), function (d) { var p = d.dataset.sif.split('='); d.style.display = p[1].split(',').indexOf(val(f, p[0])) >= 0 ? '' : 'none'; }); }
    document.addEventListener('change', function (e) { var f = e.target.closest('form.st-f'); if (f) { show(f); } });
    document.addEventListener('click', function (e) {
        var b = e.target.closest('.st-w'); if (!b) { return; }
        var f = document.querySelector('#' + b.dataset.thOpen + ' form'), v = JSON.parse(b.dataset.v || '{}'), a = f.querySelector('.th-askbox'), go = f.querySelector('.th-save'), s = f.querySelector('[name=since]');
        f.reset(); delete f.dataset.sure; if (!go.dataset.t) { go.dataset.t = go.textContent; } go.textContent = go.dataset.t; if (a) { a.style.display = 'none'; }
        [].forEach.call(f.querySelectorAll('.st-dry'), function (d) { d.style.display = b.dataset.bath ? 'none' : ''; });
        f.dataset.url = b.dataset.url; f.querySelector('.st-who').textContent = b.dataset.who; if (s) { s.max = b.dataset.max || ''; }
        Object.keys(v).forEach(function (k) { [].forEach.call(f.querySelectorAll('[name="' + k + '"]'), function (i) { if (i.type === 'radio') { i.checked = i.value === String(v[k]); } else { i.value = v[k] === null ? '' : v[k]; } }); });
        show(f);
    }, true);
    [].forEach.call(document.querySelectorAll('form.st-f'), show);
})();
</script>
