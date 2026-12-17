{{-- given to the person: the next appointment. It names no illness. --}}
@include('medicine_chart.print_head', ['title' => __('reg.card_next'), 'sub' => $c->number, 'back' => url('registers/' . $program . '/' . $c->id)])
<p class="no-print" style="text-align:center"><a href="?lang=en">English</a> · <a href="?lang=fr">Français</a></p>
@php $loc = \App\BusinessLocation::where('business_id', $c->business_id)->orderBy('id')->first(); @endphp
<div style="border:2px solid #111827;border-radius:10px;padding:18px;max-width:430px;margin:20px auto">
    <div style="font-size:18px;font-weight:bold">{{ optional($c->patient)->name }}</div><div class="mute">{{ __('reg.number') }} {{ $c->number }}</div>
    <p style="font-size:15px;margin:14px 0 4px">@lang('reg.card_come')</p>
    <div style="font-size:30px;font-weight:bold">{{ $c->next_on ? $c->next_on->format('d/m/Y') : '…… / …… / ………' }}</div>
    @if ($c->next_on)<div>{{ $c->next_on->locale(app()->getLocale())->isoFormat('dddd') }}</div>@endif
    <table style="margin-top:12px"><thead><tr><th>@lang('reg.card_other')</th><th>@lang('reg.card_sign')</th></tr></thead><tbody>@for ($i = 0; $i < 5; $i++)<tr><td class="box"></td><td class="box"></td></tr>@endfor</tbody></table>
    <p class="mute" style="margin-bottom:0">@lang('reg.card_h') {{ optional($loc)->mobile }}</p>
</div>
</body></html>
