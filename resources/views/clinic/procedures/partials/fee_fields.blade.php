{{--
    PosInnova: free / another price / why, for one consultation fee (App\Utils\VisitFee). $vf_id: a number for the ids;
    $vf_keep: the words of "as billed" in the consultation form, or null (nothing is chosen for the user then);
    $vf_mine: this form came back refused.
    Sends vf_mode (keep | free | other), vf_amount, vf_reason.
--}}
@php $vf_now = ($vf_mine ?? true) ? old('vf_mode', $vf_keep ? 'keep' : null) : ($vf_keep ? 'keep' : null); @endphp
<div class="vf-fields" data-vf="{{ $vf_id }}">
    <div class="vf-modes" role="radiogroup" aria-label="{{ __('visitfee.f_title') }}">
        @if ($vf_keep)<label class="vf-opt"><input type="radio" name="vf_mode" value="keep" @checked($vf_now === 'keep')> {{ $vf_keep }}</label>@endif
        <label class="vf-opt"><input type="radio" name="vf_mode" value="free" required @checked($vf_now === 'free')> @lang('visitfee.how_free')</label>
        <label class="vf-opt"><input type="radio" name="vf_mode" value="other" @checked($vf_now === 'other')> @lang('visitfee.how_other')</label>
    </div>
    <div class="vf-more">
        <div class="vf-amt"><label for="vf_amount_{{ $vf_id }}">@lang('visitfee.amount') *</label>
            <input type="text" inputmode="decimal" name="vf_amount" id="vf_amount_{{ $vf_id }}" class="form-control" maxlength="20" autocomplete="off" value="{{ ($vf_mine ?? true) ? old('vf_amount') : '' }}"></div>
        <div class="vf-rsn"><label for="vf_reason_{{ $vf_id }}">@lang('visitfee.why') *</label>
            <input type="text" name="vf_reason" id="vf_reason_{{ $vf_id }}" class="form-control pi-caps" maxlength="255" placeholder="{{ __('visitfee.why_ph') }}" value="{{ ($vf_mine ?? true) ? old('vf_reason') : '' }}"></div>
        <small class="text-muted vf-told">@lang('visitfee.told')</small>
    </div>
</div>
@once
<style>
    .vf-modes { display:flex; flex-wrap:wrap; gap:8px; margin-bottom:8px; }
    .vf-opt { display:inline-flex; align-items:center; gap:6px; margin:0; min-height:40px; padding:6px 14px; border:1px solid #d0d5dd; border-radius:999px; background:#fff; font-weight:600; cursor:pointer; }
    .vf-opt input { margin:0; }
    .vf-opt.is-on { border-color:#6941c6; background:#f4f3ff; color:#5925dc; }
    .vf-more { display:flex; flex-wrap:wrap; gap:8px 12px; margin-bottom:10px; }
    .vf-more[hidden], .vf-amt[hidden] { display:none !important; }
    .vf-amt { flex:0 1 150px; } .vf-rsn { flex:1 1 240px; min-width:0; } .vf-told { width:100%; }
</style>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.vf-fields').forEach(function (f) {
        function look() {
            var on = f.querySelector('input[name=vf_mode]:checked'), v = on ? on.value : 'keep';
            f.querySelectorAll('.vf-opt').forEach(function (l) { l.classList.toggle('is-on', l.querySelector('input').checked); });
            var amt = f.querySelector('.vf-amt'), more = f.querySelector('.vf-more');
            more.hidden = v === 'keep'; amt.hidden = v !== 'other';
            amt.querySelector('input').required = v === 'other'; f.querySelector('.vf-rsn input').required = v !== 'keep';
        }
        f.addEventListener('change', look); look();
    });
});
</script>
@endonce
