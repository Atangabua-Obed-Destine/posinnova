{{-- the forms of the registers: those of the theatre and the blood bank, and the lists of patients to search in --}}
@include('blood.partials.js')
<style>
    .rg-home { display: grid; grid-template-columns: repeat(auto-fit, minmax(260px, 1fr)); gap: 12px; } .rg-home > a { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 18px; color: #111827; display: block; } .rg-home > a:hover, .rg-home > a:focus { box-shadow: 0 0 0 2px #67e8f9; text-decoration: none; color: #111827; }
    .rg-home h3 { margin: 0 0 4px; font-size: 18px; font-weight: 700; } .rg-home i { color: #0e7490; font-size: 22px; margin-bottom: 8px; display: block; } .rg-home ul { list-style: none; margin: 10px 0 0; padding: 0; } .rg-home li { padding: 3px 0; } .rg-home li b { font-size: 17px; }
    .rg-page { max-width: 900px; } .rg-sub { margin-top: -4px; }
    .rg-dose { display: flex; flex-wrap: wrap; gap: 7px; margin: 8px 0 0; } .rg-dose span { border: 1px solid #e5e7eb; border-radius: 9px; padding: 6px 10px; background: #f8fafc; color: #475569; font-size: 13.5px; } .rg-dose span b { display: block; color: #111827; font-size: 14.5px; } .rg-dose .done { background: #ecfdf3; border-color: #abefc6; color: #14532d; } .rg-dose .due { background: #ecfeff; border-color: #67e8f9; color: #155e75; } .rg-dose .late { background: #fef3f2; border-color: #fecdca; color: #912018; } .rg-dose .past { opacity: .65; }
    .rg-pick { display: flex; flex-wrap: wrap; align-items: center; gap: 8px 14px; border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; margin-bottom: 7px; } .rg-pick:has(> label input:checked) { border-color: #0e7490; box-shadow: inset 0 0 0 1px #0e7490; background: #ecfeff; } .rg-pick > label { display: flex; align-items: center; gap: 10px; margin: 0; flex: 1 1 230px; cursor: pointer; font-weight: 600; font-size: 15px; } .rg-pick > label input { width: 22px; height: 22px; margin: 0; flex: none; } .rg-pick select, .rg-pick input[type=text] { width: auto; max-width: 100%; min-height: 42px; }
    .rg-inj { display: grid; grid-template-columns: 1.2fr 1fr 1.2fr .8fr 1.8fr 42px; gap: 6px; margin-bottom: 6px; } .rg-inj .btn { min-height: 42px; padding: 0; }
    .rg-days { display: grid; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 4px 14px; } .rg-days .form-group { margin-bottom: 6px; }
    .rg-tbl { overflow-x: auto; } .rg-tbl .th-tbl { min-width: 460px; }
    .select2-container { max-width: 100%; }
    @media (max-width: 767px) { .rg-inj { grid-template-columns: 1fr 1fr; border: 1px solid #e5e7eb; border-radius: 10px; padding: 8px; } .rg-inj input.n { grid-column: 1 / -1; } .rg-inj .btn { grid-column: 2; } }
    @media print { .no-print, .main-sidebar, .main-header, #pi_bubble { display: none !important; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    function look(only) { return { url: @json(url('registers/find-patient')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term, only: only }; }, processResults: function (d) { return { results: d.results }; } }; }
    jQuery('.rg-find').each(function () {
        var s = jQuery(this), w = s.closest('.modal'), go = s.data('go');
        s.select2({ ajax: look(s.data('only')), minimumInputLength: 2, placeholder: @json(__('lang_v1.search_patient')), width: '100%', dropdownParent: w.length ? w.find('.modal-content') : jQuery(document.body) });
        if (go) { s.on('select2:select', function (e) { location.href = go + e.params.data.id; }); }
    });
});
</script>
