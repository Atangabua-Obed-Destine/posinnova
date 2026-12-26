{{-- PosInnova: on the page of an operation: where its money and its kit stand ($b, $open) --}}
@php
    $C = \App\Utils\TheatreCosts::class;
    $oc_k = $C::kit($b);
    $oc_d = $C::deposit($b);
    $oc_e = $b->estimates->first();
    $oc_n = count($oc_k['rows']);
@endphp
<div class="th-card {{ $oc_d['state'] === 'nothing' || ($open && $oc_k['mode'] === 'family' && $oc_k['missing']) ? 'warn' : '' }}" id="th_costs">
    <h3><i class="fas fa-wallet" aria-hidden="true"></i> @lang('opcost.title')</h3>
    <dl class="th-facts" style="margin:10px 0 0">
        <dt>@lang('opcost.estimate')</dt><dd>@if ($oc_e){{ $C::money($oc_e->total) }}@if ((int) $oc_e->procedure_id !== (int) $b->procedure_id)<div class="mc-amber">@lang('opcost.estimate_old')</div>@endif @else<span class="mc-mute">@lang('opcost.no_estimate')</span>@endif</dd>
        @if ($oc_d['asked'] > 0)<dt>@lang('opcost.deposit')</dt><dd class="{{ in_array($oc_d['state'], ['ok', 'agreed'], true) ? 'mc-green' : 'mc-amber' }}"><b>{{ __('opcost.b_deposit', ['got' => $C::money($oc_d['given']), 'asked' => $C::money($oc_d['asked'])]) }}</b>@if ($oc_d['state'] === 'agreed')<div>@lang('opcost.deposit_agreed')</div>@endif</dd>
        @elseif ($oc_d['given'] > 0)<dt>@lang('opcost.deposit')</dt><dd><b>{{ $C::money($oc_d['given']) }}</b></dd>@endif
        <dt>@lang('opcost.kit')</dt><dd>@if (! $oc_n)<span class="mc-mute">@lang('opcost.kit_none')</span>
            @elseif ($oc_k['mode'] === 'family')<b class="{{ $oc_k['missing'] ? 'mc-amber' : 'mc-green' }}">{{ $oc_k['missing'] ? __('opcost.b_kit', ['got' => $oc_n - count($oc_k['missing']), 'n' => $oc_n]) : __('opcost.b_kit_ok') }}</b>@if ($open && $oc_k['missing'])<div class="mc-mute">{{ __('opcost.still_missing', ['list' => \Illuminate\Support\Str::limit(implode(', ', $oc_k['missing']), 140)]) }}</div>@endif
            @else{{ __('opcost.mode_' . $oc_k['mode']) }}@endif</dd>
    </dl>
    @if ($C::nothingUsed($b))<p class="mc-amber" style="font-weight:600">{{ __($oc_k['mode'] === 'included' ? 'opcost.used_missing_i' : 'opcost.used_missing') }}</p>@endif
    <a href="{{ url('theatre/' . $b->id . '/costs') }}" class="btn btn-primary" id="th_to_costs" style="margin-top:12px;min-height:42px;display:inline-flex;align-items:center;white-space:normal">@lang('opcost.to_costs')</a>
</div>
