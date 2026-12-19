{{--
    PosInnova labour ward: what is taken from the ward cupboard (oxytocin, drips, the delivery medicines), on the bill or
    free (only what the ward does not charge). The labour items first; the others folded away.
    Params: $cbWard, $cbRows (App\Utils\Partograph::cupboard), $cbInCare, $cbBid, $cbTitle, $cbId, $cbHelp (optional).
--}}
@php
    $colon = app()->getLocale() === 'fr' ? ' :' : ':';
    $main = array_values(array_filter($cbRows, fn ($r) => $r['labour']));
    $rest = array_values(array_filter($cbRows, fn ($r) => ! $r['labour']));
    $row = function ($r) use ($colon, $cbInCare, $cbBid) {
        $billed = old('how_' . $r['v'], $r['bill'] ? 'bill' : 'free') === 'bill';
        $h = '<tr data-v="' . $r['v'] . '"' . ($r['uterotonic'] ? ' data-utero="1"' : '') . '><td>' . e($r['name']) . '</td>'
            . '<td data-l="' . e(__('labour.cb_have') . $colon) . '">' . e(\App\Utils\WardStock::qty($r['usable']) . ' ' . $r['unit']) . '</td>'
            . '<td data-l="' . e(__('labour.cb_take') . $colon) . '"><input type="number" inputmode="decimal" min="0" step="any" class="form-control input-sm" name="item_' . $r['v'] . '" value="' . e(old('item_' . $r['v'])) . '" aria-label="' . e($r['name']) . '"' . ($cbInCare ? '' : ' disabled') . '></td>'
            . '<td><div class="lb-chips" role="radiogroup"><label class="lb-chip"><input type="radio" name="how_' . $r['v'] . '" value="bill"' . ($billed ? ' checked' : '') . '><span>' . e(__('labour.cb_bill', ['price' => \App\Utils\WardStock::money($cbBid, $r['price'])])) . '</span></label>'
            . (! $r['bill'] ? '<label class="lb-chip"><input type="radio" name="how_' . $r['v'] . '" value="free"' . (! $billed ? ' checked' : '') . '><span>' . e(__('labour.cb_free')) . '</span></label>' : '') . '</div></td></tr>';

        return $h;
    };
@endphp
<style>
    .cb-items td { vertical-align: middle !important; } .cb-items input { max-width: 110px; }
    @media (max-width: 600px) { .cb-items thead { display: none; } .cb-items tr { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; border-top: 1px solid #e5e7eb; padding: 10px 0; }
        .cb-items td { display: block; border: 0 !important; padding: 0 !important; white-space: normal !important; } .cb-items td:first-child { flex-basis: 100%; font-weight: 600; }
        .cb-items td[data-l]::before { content: attr(data-l) " "; color: #6b7280; font-weight: 400; } .cb-items td[data-l] input { display: inline-block; width: 90px; } }
</style>
<div class="lb-sec" id="{{ $cbId }}">
    <h4><i class="fa fa-box-open"></i> {{ $cbTitle }}</h4>
    @if (! empty($cbHelp))<p class="text-muted" style="margin-top:-6px">{{ $cbHelp }}</p>@endif
    @if (! $cbInCare)<p class="lb-bad cb-not-in-care"><i class="fa fa-exclamation-circle"></i> @lang('labour.cb_not_in_care')</p>@endif
    @if ($main)
        <div class="table-responsive"><table class="table table-condensed cb-items">
            <thead><tr><th>@lang('labour.cb_item')</th><th style="width:90px">@lang('labour.cb_have')</th><th style="width:120px">@lang('labour.cb_take')</th><th>@lang('labour.cb_how')</th></tr></thead>
            <tbody>@foreach ($main as $r){!! $row($r) !!}@endforeach</tbody>
        </table></div>
    @else
        <p class="text-muted">@lang('labour.cb_no_labour_items')</p>
    @endif
    @if ($rest)
        <details @if (collect($rest)->contains(fn ($r) => old('item_' . $r['v']))) open @endif><summary style="cursor:pointer;padding:6px 0;font-weight:600">{{ __('labour.cb_others', ['n' => count($rest)]) }}</summary>
            <div class="table-responsive"><table class="table table-condensed cb-items"><tbody>@foreach ($rest as $r){!! $row($r) !!}@endforeach</tbody></table></div>
        </details>
    @endif
</div>
