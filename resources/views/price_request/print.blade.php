@php
    use App\Utils\PriceRequests as PR;
    $m = fn ($n) => PR::money($n);
    $q = fn ($n) => PR::qty($n);
    $sups = $cmp['suppliers']->filter(fn ($s) => $s->status === 'answered');
    $cur = session('currency.symbol') ?: 'FCFA';
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
<meta charset="utf-8">
<title>{{ $pr->ref_no }} · {{ __('rfq.print_title') }}</title>
<style>
body { font-family: Arial, Helvetica, sans-serif; font-size: 12px; color: #111; margin: 18px; }
h1 { font-size: 18px; margin: 0; }
.hd { display: flex; justify-content: space-between; border-bottom: 2px solid #111; padding-bottom: 8px; margin-bottom: 10px; }
table { width: 100%; border-collapse: collapse; margin-top: 8px; }
th, td { border: 1px solid #999; padding: 4px 6px; vertical-align: top; text-align: left; }
th { background: #eee; }
td.best { background: #dff5e6; font-weight: bold; }
td.pick { outline: 2px solid #1570ef; outline-offset: -2px; }
.r { text-align: right; }
.small { font-size: 10.5px; color: #444; }
.sign { display: flex; gap: 40px; margin-top: 40px; }
.sign div { flex: 1; border-top: 1px solid #111; padding-top: 4px; }
@media print { .noprint { display: none; } body { margin: 8mm; } @page { size: landscape; } }
</style>
</head>
<body>
<div class="noprint" style="margin-bottom:10px;"><button onclick="window.print()">{{ __('rfq.print') }}</button></div>
<div class="hd">
    <div><h1>{{ $business->name }}</h1><div>{{ __('rfq.print_title') }} — {{ $pr->ref_no }}@if ($pr->title) · {{ $pr->title }}@endif</div></div>
    <div class="r">{{ __('rfq.deadline') }}: {{ $pr->deadline ? $pr->deadline->format('d/m/Y H:i') : '-' }}<br>{{ __('rfq.print_on', ['date' => now()->format('d/m/Y H:i')]) }}@if ($pr->location)<br>{{ $pr->location->name }}@endif</div>
</div>
<table>
    <thead><tr><th>#</th><th>{{ __('rfq.col_item') }}</th><th>{{ __('rfq.f_qty') }}</th>
        @foreach ($sups as $s)<th>{{ $s->name }}@if ($s->delivery_days !== null)<div class="small">{{ trans_choice('rfq.delivery_days', $s->delivery_days, ['n' => $s->delivery_days]) }}</div>@endif</th>@endforeach
        <th>{{ __('rfq.col_before') }}</th></tr></thead>
    <tbody>
    @foreach ($cmp['rows'] as $i => $r)
        <tr><td>{{ $i + 1 }}</td><td>{{ $r['line']->name }}</td><td>{{ $q($r['line']->quantity) }} {{ $r['line']->unit_name }}</td>
            @foreach ($sups as $s)
                @php $a = $r['cells'][$s->id] ?? null; @endphp
                @if (! $a)<td class="small">—</td>
                @elseif (! $a->available)<td class="small">{{ __('rfq.cell_no') }}</td>
                @else
                    <td class="r {{ $r['best'] && $r['best']['answer'] === $a->id ? 'best' : '' }} {{ $a->awarded ? 'pick' : '' }}">{{ $m($a->unit_price) }}
                        <div class="small">= {{ $m($a->unit_price * $r['line']->quantity) }}@if ($a->is_substitute)<br>{{ __('rfq.instead') }} {{ $a->offered_name }}@endif @if ($a->brand)<br>{{ $a->brand }}@endif @if ($a->expiry)<br>{{ __('rfq.exp', ['date' => $a->expiry->format('m/Y')]) }}@endif</div></td>
                @endif
            @endforeach
            <td class="r small">{{ $r['last_paid'] !== null ? $m($r['last_paid']) : '—' }}</td></tr>
    @endforeach
    </tbody>
    <tfoot><tr><th colspan="3">{{ __('rfq.total') }}</th>
        @foreach ($sups as $s)<th class="r">{{ $m($cmp['totals'][$s->id]['total']) }}<div class="small">{{ __('rfq.covered', ['n' => $cmp['totals'][$s->id]['covered'], 'of' => $cmp['lines']->count()]) }}</div></th>@endforeach
        <th class="r">{{ __('rfq.best_mix') }}<br>{{ $m($cmp['best_total']) }}</th></tr></tfoot>
</table>
<div class="small" style="margin-top:6px;">{{ __('rfq.prices_per_unit', ['cur' => $cur]) }} {{ __('rfq.print_legend') }}</div>
@if (! empty($cmp['extras']))
    <h3 style="margin-top:14px;">{{ __('rfq.extras') }}</h3>
    <table><thead><tr><th>{{ __('rfq.col_supplier') }}</th><th>{{ __('rfq.col_item') }}</th><th>{{ __('rfq.col_price') }}</th><th>{{ __('rfq.col_details') }}</th></tr></thead><tbody>
    @foreach ($cmp['extras'] as $x)
        <tr><td>{{ $x['supplier']->name }}</td><td>{{ $x['answer']->offered_name }} {{ $x['answer']->offered_unit }}</td><td class="r">{{ $m($x['answer']->unit_price) }}</td><td class="small">{{ $x['answer']->brand }} {{ $x['answer']->note }}</td></tr>
    @endforeach
    </tbody></table>
@endif
<div class="sign"><div>{{ __('rfq.print_prepared') }}</div><div>{{ __('rfq.print_checked') }}</div><div>{{ __('rfq.print_approved') }}</div></div>
</body>
</html>
