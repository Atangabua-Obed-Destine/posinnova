{{--
    PosInnova: ticking procedures at the front desk (check-in, or a check-in changed to "procedure only"): the clinic's
    list with its prices, a filter, what there is to pay. $pk_list: ClinicProcedures::offered(); $pk_have: the ids of those
    already asked on this visit; $pk_paid: those paid at an earlier visit and still to do (nothing to pay again; the
    check-in page gives them once the patient is picked: PkPick.paid). Sends proc_ids[]; the price for one patient comes from clinic.partials.patient_price.
--}}
@php
    $pk_have = $pk_have ?? [];
    $pk_old = array_map('intval', (array) old('proc_ids', []));
    $pk_sorted = $pk_list->sortBy(fn ($p) => mb_strtolower(\App\Utils\ClinicProcedures::displayName($p)));
@endphp
<div class="pk-box" id="pk_box">
    @if ($pk_list->count() > 6)
        <div class="pk-find"><i class="fas fa-search" aria-hidden="true"></i>
            <input type="search" id="pk_q" class="form-control" autocomplete="off" maxlength="80" placeholder="{{ __('procedures.ci_find') }}" aria-label="{{ __('procedures.ci_find') }}"></div>
    @endif
    <div class="pk-list">
        @foreach ($pk_sorted as $p)
            @php $pk_is = in_array((int) $p->id, $pk_have, true); @endphp
            <div class="checkbox pk-item {{ $pk_is ? 'is-have' : '' }}" data-id="{{ $p->id }}" data-find="{{ \App\Utils\ClinicProcedures::findText($p) }}">
                <label>
                    <input type="checkbox" name="proc_ids[]" value="{{ $p->id }}" class="pk-tick" data-pp-fee="{{ (float) $p->fee }}" @checked(! $pk_is && in_array((int) $p->id, $pk_old, true)) @disabled($pk_is)>
                    <span class="pk-name">{{ \App\Utils\ClinicProcedures::displayName($p) }}</span>
                    <span class="pk-price">@if ((float) $p->fee > 0) @format_currency($p->fee) @else @lang('procedures.free') @endif</span>
                    <span class="label label-success pk-paid">@lang('procedures.paid_to_do')</span>
                    @if ($pk_is)<span class="label label-info">@lang('procedures.to_do')</span>@endif
                </label>
            </div>
        @endforeach
    </div>
    <p class="pk-none text-muted" id="pk_none" hidden>@lang('procedures.find_none')</p>
    <div class="pk-total" id="pk_total" aria-live="polite">@lang('procedures.ci_total'): <strong id="pk_sum">0</strong></div>
</div>
<style>
    .pk-find { position:relative; max-width:360px; margin-bottom:8px; }
    .pk-find i { position:absolute; left:11px; top:50%; transform:translateY(-50%); color:#94a3b8; }
    .pk-find input { padding-left:32px; }
    .pk-list { display:grid; grid-template-columns:repeat(auto-fill, minmax(260px, 1fr)); gap:8px; max-height:420px; overflow:auto; }
    .pk-item { margin:0 !important; border:1px solid #e2e8f0; border-radius:10px; background:#fff; }
    .pk-item > label { display:flex; align-items:flex-start; justify-content:space-between; gap:4px 10px; width:100%; min-height:44px; padding:11px 12px 9px 34px; font-weight:600; line-height:1.35; }
    .pk-item > label > input[type=checkbox] { margin-top:2px; }
    .pk-name { flex:1 1 auto; min-width:0; }
    .pk-item.is-on { border-color:#2563eb; background:#eff6ff; }
    .pk-item.is-have { opacity:.7; }
    .pk-item.pk-hide { display:none; }
    .pk-price { margin-left:auto; color:#1d4ed8; font-weight:700; white-space:nowrap; }
    .pk-item:not(.is-paid) .pk-paid, .pk-item.is-paid .pk-price, .pk-item.is-paid .pp-row { display:none; }
    .pk-paid { white-space:normal; margin-left:auto; }
    .pk-item .pp-row { margin:0 12px 8px 34px; }
    .pk-total { margin-top:10px; font-size:16px; }
    .pk-total strong { color:#1d4ed8; font-size:18px; }
    .pk-none[hidden] { display:none !important; }
    @media (max-width:600px) { .pk-list { grid-template-columns:1fr; } }
</style>
<script>
(function () {
    var box = document.getElementById('pk_box'), q = document.getElementById('pk_q'), items = [].slice.call(box.querySelectorAll('.pk-item'));
    var norm = function (s) { return (s || '').toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').replace(/œ/g, 'oe').replace(/[^a-z0-9]+/g, ' ').trim(); };
    function money(v) { return typeof __currency_trans_from_en === 'function' ? __currency_trans_from_en(v, true) : Number(v).toLocaleString(); }
    // what the ticked ones cost, with the price typed for this patient when there is one
    window.PkPick = {
        sum: function () {
            return items.reduce(function (t, c) {
                var cb = c.querySelector('.pk-tick');
                if (! cb.checked || cb.disabled || c.classList.contains('is-paid')) { return t; }
                var own = c.querySelector('.pp-edit:not([hidden]) .pp-fee');
                return t + (own && own.value.trim() !== '' ? Number(own.value) || 0 : Number(cb.getAttribute('data-pp-fee')) || 0);
            }, 0);
        },
        // paid at an earlier visit, still to do: never paid twice
        paid: function (ids) { items.forEach(function (c) { c.classList.toggle('is-paid', ids.indexOf(Number(c.getAttribute('data-id'))) >= 0); }); look(); },
        names: function () { return items.filter(function (c) { return c.querySelector('.pk-tick').checked && ! c.querySelector('.pk-tick').disabled; }).map(function (c) { return c.querySelector('.pk-name').textContent.trim(); }); }
    };
    function look() {
        items.forEach(function (c) { c.classList.toggle('is-on', c.querySelector('.pk-tick').checked); });
        document.getElementById('pk_sum').textContent = money(PkPick.sum());
    }
    var paid = {!! json_encode(array_values($pk_paid ?? [])) !!};
    if (paid.length) { PkPick.paid(paid); }
    box.addEventListener('change', look);
    box.addEventListener('input', look);
    box.addEventListener('click', function () { setTimeout(look, 60); });
    if (q) {
        q.addEventListener('input', function () {
            var words = norm(q.value).split(' ').filter(Boolean), n = 0;
            items.forEach(function (c) {
                var hay = ' ' + c.getAttribute('data-find') + ' ', ok = c.querySelector('.pk-tick').checked || words.every(function (w) { return hay.indexOf(' ' + w) !== -1; });
                c.classList.toggle('pk-hide', ! ok);
                if (ok) { n++; }
            });
            document.getElementById('pk_none').hidden = n > 0;
        });
        q.addEventListener('keydown', function (e) { if (e.key === 'Enter') { e.preventDefault(); } });
    }
    if (document.readyState === 'loading') { document.addEventListener('DOMContentLoaded', function () { setTimeout(look, 80); }); } else { setTimeout(look, 80); }
})();
</script>
