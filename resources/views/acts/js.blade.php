{{-- the forms of the dentist and of physiotherapy: those of the theatre and the blood bank; a button may fill in its window first (data-set); a patient to look for (.ac-find, data-url, data-go) --}}
@include('blood.partials.js')
<script>
document.addEventListener('click', function (e) {
    var b = e.target.closest('[data-set]'); if (!b) { return; } var w = document.getElementById(b.dataset.thOpen), s = JSON.parse(b.dataset.set); if (!w) { return; }
    Object.keys(s).forEach(function (k) { var x = w.querySelector('[data-say="' + k + '"]'); if (x) { x.textContent = s[k]; return; } [].forEach.call(w.querySelectorAll('[name="' + k + '"]'), function (i) { if (i.type === 'radio') { i.checked = i.value === String(s[k]); } else { i.value = s[k]; } }); });
    var any = w.querySelector('select, input'); if (any) { any.dispatchEvent(new Event('change', { bubbles: true })); }
}, true);
document.addEventListener('DOMContentLoaded', function () {
    jQuery('.ac-find').each(function () {
        var s = jQuery(this), go = s.data('go');
        s.select2({ ajax: { url: s.data('url'), dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } }, minimumInputLength: 2, placeholder: @json(__('lang_v1.search_patient')), width: '100%' });
        if (go) { s.on('select2:select', function (e) { location.href = go + e.params.data.id; }); }
    });
});
</script>
