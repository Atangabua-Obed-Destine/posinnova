{{-- what the forms of the blood bank add to theatre.partials.js: fields shown by an answer (data-if="name=a|b"), a question asked again after a change --}}
@include('theatre.partials.js')
<style>
    .bl-g { display: inline-block; min-width: 42px; text-align: center; border-radius: 7px; padding: 2px 8px; font-weight: 800; background: #b42318; color: #fff; } .bl-g.none { background: #fffaeb; color: #93370d; border: 1px solid #fedf89; font-weight: 700; }
    .bl-grid { display: grid; grid-template-columns: repeat(8, 1fr); gap: 8px; } .bl-grid > a, .bl-grid > div { background: #fff; border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 6px; text-align: center; color: #111827; } .bl-grid b { display: block; font-size: 25px; line-height: 1.2; } .bl-grid small { display: block; color: #4b5563; }
    .bl-grid .low { background: #fffaeb; border-color: #fedf89; } .bl-grid .zero { background: #fef3f2; border-color: #fecdca; } .bl-grid .zero b { color: #b42318; }
    .bl-line { display: flex; flex-wrap: wrap; gap: 6px 12px; align-items: center; border-top: 1px solid #eef2f6; padding: 11px 0; } .bl-line:first-of-type { border-top: 0; } .bl-line .m { flex: 1 1 240px; min-width: 0; overflow-wrap: anywhere; } .bl-line .go { display: flex; flex-wrap: wrap; gap: 6px; } .bl-line .btn { min-height: 42px; font-weight: 600; }
    .bl-pick { border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; margin-bottom: 7px; display: flex; gap: 10px; align-items: center; cursor: pointer; font-weight: 400; } .bl-pick:has(input:checked) { border-color: #0e7490; box-shadow: inset 0 0 0 1px #0e7490; background: #ecfeff; } .bl-pick input { width: 20px; height: 20px; margin: 0; flex: none; }
    .bl-do { background: #fef3f2; border: 1px solid #fecdca; border-radius: 10px; padding: 10px 14px; color: #7a1d12; margin: 10px 0; } .bl-do ol { margin: 4px 0 0; padding-left: 20px; }
    .th-card h3 .btn { white-space: normal; } .bl-sign { display: flex; flex-wrap: wrap; gap: 4px 14px; }
    @media (max-width: 700px) { .bl-grid { grid-template-columns: repeat(4, 1fr); } .bl-line .go { width: 100%; } .bl-line .go .btn { flex: 1 1 auto; } }
</style>
<script>
(function () {
    function shown(f) {
        [].forEach.call(f.querySelectorAll('[data-if]'), function (x) {
            var p = x.dataset.if.split('='), v = [].map.call(f.querySelectorAll('[name="' + p[0] + '"]'), function (i) { return i.type === 'radio' || i.type === 'checkbox' ? (i.checked ? i.value : '') : i.value; });
            var on = p[1].split('|').some(function (a) { return v.indexOf(a) >= 0; });
            x.style.display = on ? '' : 'none'; [].forEach.call(x.querySelectorAll('input,select,textarea'), function (i) { i.disabled = !on; });
        });
    }
    function all() { [].forEach.call(document.querySelectorAll('.th-win form, form.th-form'), function (f) { var b = f.querySelector('.th-save'); if (b && !b.dataset.word) { b.dataset.word = b.textContent; } shown(f); }); }
    all();
    document.addEventListener('DOMContentLoaded', function () {
        all();
        jQuery(document).on('change', function (e) {
            var f = e.target.closest && e.target.closest('.th-win form, form.th-form'); if (!f) { return; } shown(f);
            if (f.dataset.sure && !e.target.closest('.th-askbox')) { delete f.dataset.sure; var a = f.querySelector('.th-askbox ul'); a = a && a.parentNode; if (a) { a.style.display = 'none'; } var b = f.querySelector('.th-save'); b.textContent = b.dataset.word; }
        });
        var h = document.getElementById(location.hash.slice(1)); if (h && h.classList.contains('th-win')) { jQuery(h).modal('show'); }
    });
})();
</script>
