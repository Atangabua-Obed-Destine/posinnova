<style>
    .vd-rep { margin-bottom: 10px; } .vd-rep b { display: block; margin-top: 8px; font-size: 13px; } .vd-rep b + small { display: block; }
    .vd-ch { display: flex; flex-wrap: wrap; gap: 6px; margin: 4px 0; } .vd-ch label { font-weight: 500; margin: 0; border: 1px solid #d1d5db; border-radius: 9px; background: #fff; padding: 7px 11px; cursor: pointer; } .vd-ch label:has(input:checked) { border-color: #0e7490; background: #ecfeff; }
    .vd-dates { display: flex; flex-wrap: wrap; gap: 8px; margin: 4px 0; } .vd-dates input { width: 160px; }
    .vd-next { background: #ecfeff; border-radius: 8px; padding: 8px 10px; color: #155e75; }
    @media (max-width: 767px) { .vd-ch label { padding: 10px 12px; } .vd-dates input { min-height: 42px; } }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('[data-vd]').forEach(function (box) {
        var form = box.closest('form'), days = form.querySelector('.vd-days');
        function show() {
            var v = box.querySelector('[name=repeats]:checked').value;
            box.querySelectorAll('[data-vd-if]').forEach(function (x) { x.hidden = x.getAttribute('data-vd-if') !== v; });
            days.style.display = v === 'date' ? 'none' : 'flex';
        }
        box.querySelectorAll('[name=repeats]').forEach(function (r) {
            r.addEventListener('change', function () {
                // the five working days are ticked for a weekly doctor only
                if (r.value === 'month') { days.querySelectorAll('input').forEach(function (c) { c.checked = false; }); }
                show();
            });
        });
        box.querySelector('[data-vd-more]').addEventListener('click', function () {
            var one = box.querySelector('[name="dates[]"]').cloneNode(); one.value = ''; this.parentNode.insertBefore(one, this); one.focus();
        });
        show();
    });
});
</script>
