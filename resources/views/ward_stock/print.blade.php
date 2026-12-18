<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $r->ref_no }} · {{ optional($r->ward)->name }}</title>
<style>
    body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; font-size: 13px; }
    h1 { font-size: 18px; margin: 0; } h2 { font-size: 15px; margin: 4px 0 14px; font-weight: 600; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; } th, td { border: 1px solid #555; padding: 6px 8px; text-align: left; } th { background: #f1f5f9; } td.n { text-align: right; width: 90px; }
    .sig { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 36px; } .sig div { border-top: 1px solid #111; padding-top: 6px; min-height: 50px; }
    .meta { margin-top: 8px; line-height: 1.6; } .no-print { margin-bottom: 14px; }
    @media print { .no-print { display: none; } body { margin: 10mm; } }
</style>
</head>
<body>
@php $S = \App\Utils\WardStock::class; @endphp
<div class="no-print"><button onclick="window.print()">@lang('wardstock.b_print')</button></div>
<h1>{{ $business->name }}</h1>
<h2>{{ __($r->kind === 'back' ? 'wardstock.back_title' : 'wardstock.req_title', ['ref' => $r->ref_no]) }} · {{ optional($r->ward)->name }} @if ($r->urgent)· @lang('wardstock.urgent')@endif</h2>
<div class="meta">
    {{ __($r->kind === 'back' ? 'wardstock.sent_by' : 'wardstock.asked_by', ['name' => trim(optional($r->askedBy)->user_full_name), 'time' => optional($r->asked_at)->format('d/m/Y H:i')]) }}@if ($r->note) · {{ $r->note }}@endif<br>
    @if ($r->issued_at){{ __('wardstock.given_by', ['name' => trim(optional($r->issuedBy)->user_full_name), 'time' => $r->issued_at->format('d/m/Y H:i')]) }} · {{ optional($r->location)->name }}@if ($r->issue_note) · <b>{{ $r->issue_note }}</b>@endif<br>@endif
    @if ($r->received_at)@lang('wardstock.col_received'): {{ trim(optional($r->receivedBy)->user_full_name) }}, {{ $r->received_at->format('d/m/Y H:i') }}@if ($r->receive_note) · {{ $r->receive_note }}@endif<br>@endif
    @lang('wardstock.st_' . $r->status)
</div>
<table>
    <thead><tr><th>@lang('wardstock.col_item')</th><th class="n">{{ $r->kind === 'back' ? __('wardstock.col_sent') : __('wardstock.col_asked') }}</th>@if ($r->kind === 'ask')<th class="n">@lang('wardstock.col_given')</th>@endif<th class="n">@lang('wardstock.col_received')</th></tr></thead>
    <tbody>
    @foreach ($r->lines as $l)
        <tr><td>{{ $S::name($l->variation) }} <small>· {{ $S::unit($l->variation) }}</small>@if ($l->batches)<br><small>@lang('wardstock.exp_short') {{ collect($l->batches)->map(fn ($b) => ($b[0] ? \Carbon\Carbon::parse($b[0])->format('d/m/Y') : '—') . ' (' . $S::qty($b[1]) . ')')->implode(', ') }}</small>@endif</td>
            <td class="n">{{ $S::qty($l->asked_qty) }}</td>
            @if ($r->kind === 'ask')<td class="n">{{ $l->issued_qty !== null ? $S::qty($l->issued_qty) : '' }}</td>@endif
            <td class="n">{{ $l->received_qty !== null ? $S::qty($l->received_qty) : '' }}</td></tr>
    @endforeach
    </tbody>
</table>
<div class="sig">@foreach ($r->kind === 'back' ? ['sig_sent', 'sig_taken'] : ['sig_asked', 'sig_given', 'sig_received'] as $k)<div><b>@lang('wardstock.' . $k)</b><br><small>@lang('wardstock.sig_help')</small></div>@endforeach</div>
</body>
</html>
