{{-- PosInnova: the small paper of one order, for the bar or the kitchen: only what is new --}}
<div style="width:100%;max-width:300px;font-family:Arial,sans-serif;color:#000;font-size:14px;line-height:1.35">
    <div style="text-align:center;font-weight:bold;font-size:17px">{{ __('openbills.ticket') }}</div>
    <div style="font-size:19px;font-weight:bold;margin-top:4px">{{ \App\Utils\OpenBills::fullTitle($t) }}</div>
    <div>{{ $t->invoice_no }} · {{ \Carbon\Carbon::parse($e->created_at)->format('d/m H:i') }} · {{ optional($e->user)->first_name }}</div>
    <div style="border-top:1px dashed #000;margin:6px 0"></div>
    @foreach ($lines as $l)
        <div style="font-size:16px"><b>{{ rtrim(rtrim(number_format($l['q'], 3, '.', ''), '0'), '.') }}</b> {{ $l['n'] }}@if (! empty($l['with']))<br><small>+ {{ $l['with'] }}</small>@endif @if (! empty($l['note']) && $l['note'] !== $l['n'])<br><small>{{ $l['note'] }}</small>@endif</div>
    @endforeach
    <div style="border-top:1px dashed #000;margin:6px 0"></div>
</div>
