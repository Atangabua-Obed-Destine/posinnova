@include('medicine_chart.print_head', ['title' => __('blood.card'), 'sub' => $d->name, 'back' => url('blood-bank/donors/' . $d->id)])
<p class="no-print" style="text-align:center"><a href="?lang=en">English</a> · <a href="?lang=fr">Français</a></p>
@php [$state, $from] = \App\Utils\BloodBank::canGive($d); @endphp
<div style="border:2px solid #b42318;border-radius:10px;padding:18px;max-width:430px;margin:20px auto">
    <div style="font-size:18px;font-weight:bold">{{ $d->name }}</div>
    @if ($d->blood_group)<div style="font-size:40px;font-weight:bold;color:#b42318">{{ $d->blood_group }}</div>@endif
    <p style="font-size:14px">{{ trans_choice('blood.card_thanks', $d->given->count(), ['n' => $d->given->count(), 'place' => $business->name]) }}</p>
    <table><thead><tr><th>@lang('blood.card_dates')</th></tr></thead><tbody>@foreach ($d->given->take(12) as $x)<tr><td>{{ $x->came_at->format('d/m/Y') }}</td></tr>@endforeach</tbody></table>
    @if ($state === 'later')<p><b>{{ __('blood.card_next', ['date' => $from->format('d/m/Y')]) }}</b></p>@endif
</div>
</body></html>
