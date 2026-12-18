<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" data-theme="light">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>{{ $record->ref_no }} · {{ $record->deceased_name }}</title>
<style>
    body { font-family: Arial, Helvetica, sans-serif; color: #111; margin: 24px; font-size: 13px; line-height: 1.45; }
    h1 { font-size: 18px; margin: 0; } h2 { font-size: 16px; margin: 14px 0 6px; text-transform: uppercase; letter-spacing: .02em; } h3 { font-size: 14px; margin: 16px 0 6px; }
    table { width: 100%; border-collapse: collapse; } td, th { border: 1px solid #555; padding: 5px 8px; text-align: left; vertical-align: top; } th { background: #f1f5f9; width: 34%; }
    td.n { text-align: right; white-space: nowrap; }
    .ack { border: 2px solid #111; padding: 10px 12px; margin-top: 14px; }
    .sig { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; margin-top: 30px; } .sig div { border-top: 1px solid #111; padding-top: 6px; min-height: 56px; }
    .muted { color: #555; } .no-print { margin-bottom: 14px; }
    @media print { .no-print { display: none; } body { margin: 10mm; } }
</style>
</head>
<body>
@php
    $u = app(\App\Utils\Util::class);
    $money = fn ($n) => $u->num_f($n, true);
    $owing = (float) $record->release_balance > 0;
@endphp
<div class="no-print"><button onclick="window.print()">@lang('morgue.print')</button></div>
<h1>{{ $business->name }}</h1>
<h2>@lang('morgue.paper_title')</h2>
<p class="muted">{{ $record->ref_no }} · @lang('morgue.paper_printed', ['date' => now()->format('d/m/Y H:i')])</p>

<h3>@lang('morgue.paper_deceased')</h3>
<table>
    <tr><th>@lang('lang_v1.deceased_name')</th><td>{{ $record->deceased_name }}@if ($record->deceased_age) · {{ $record->deceased_age }} @lang('morgue.years')@endif @if (in_array($record->deceased_sex, ['M', 'F'], true)) · {{ $record->deceased_sex }}@endif @if (optional($record->contact)->patientDetails) · {{ optional(optional($record->contact)->patientDetails)->file_number }}@endif</td></tr>
    <tr><th>@lang('lang_v1.date_of_death')</th><td>{{ optional($record->date_of_death)->format('d/m/Y H:i') }}@if ($record->certifiedBy) · @lang('lang_v1.certified_by') {{ $record->certifiedBy->user_full_name }}@endif</td></tr>
    <tr><th>@lang('lang_v1.received_at')</th><td>{{ optional($record->received_at)->format('d/m/Y H:i') }}</td></tr>
    <tr><th>@lang('lang_v1.released_at')</th><td>{{ optional($record->released_at)->format('d/m/Y H:i') }} · @lang('lang_v1.release_authorized_by'): {{ $record->release_authorized_by }}</td></tr>
</table>

<h3>@lang('morgue.paper_taker')</h3>
<table>
    <tr><th>@lang('morgue.taker_name')</th><td>{{ $record->released_to }}@if ($record->released_to_link) ({{ $record->released_to_link }})@endif</td></tr>
    <tr><th>@lang('morgue.id_no')</th><td>{{ $record->released_to_id_no ?: '……………………………' }}</td></tr>
    <tr><th>@lang('lang_v1.phone')</th><td>{{ $record->released_to_phone ?: '……………………………' }}</td></tr>
    <tr><th>@lang('morgue.burial_place')</th><td>{{ $record->burial_place ?: '……………………………' }}</td></tr>
</table>

@if ($owing)
    <div class="ack">
        <h3 style="margin-top:0">@lang('morgue.ack_title')</h3>
        <p>{{ __('morgue.ack_text', ['name' => $record->debtor_name, 'link' => $record->debtor_link ?: '…………', 'id' => $record->debtor_id_no ?: '……………………', 'phone' => $record->debtor_phone, 'place' => $record->debtor_place ?: '……………………', 'deceased' => $record->deceased_name, 'hospital' => $business->name, 'amount' => $money($record->release_balance)]) }}
            @if ($record->pay_by) {{ __('morgue.ack_by', ['date' => \Carbon\Carbon::parse($record->pay_by)->format('d/m/Y')]) }}@else {{ __('morgue.ack_plan') }}@endif</p>
        <table>
            @foreach ($invoices as $i)<tr><td>{{ __('morgue.paper_invoice', ['no' => $i->invoice_no]) }} {{ \App\Utils\ClinicCashier::describe($i) }}</td><td class="n">{{ __('morgue.paper_inv_total') }} {{ $money($i->final_total) }}</td></tr>@endforeach
            <tr><th>@lang('morgue.paper_owed_at_release')</th><td class="n"><b>{{ $money($record->release_balance) }}</b></td></tr>
            @if (abs($owed_now - (float) $record->release_balance) > 0.004)<tr><th>@lang('morgue.paper_owed_today')</th><td class="n"><b>{{ $money($owed_now) }}</b></td></tr>@endif
        </table>
        <p class="muted" style="margin:6px 0 0"><small>@lang('morgue.ack_allowed', ['name' => optional($owing_by)->user_full_name ?: '—'])@if ($record->release_balance_reason) · {{ $record->release_balance_reason }}@endif</small></p>
        <div class="sig"><div>@lang('morgue.sig_debtor')<br><small class="muted">@lang('morgue.sig_read')</small></div><div>@lang('morgue.sig_witness')</div><div>@lang('morgue.sig_hospital')</div></div>
    </div>
@else
    <p style="margin-top:14px"><b>@lang('morgue.paper_paid')</b></p>
    <div class="sig"><div>@lang('morgue.sig_taker')</div><div>@lang('morgue.sig_morgue')</div><div>@lang('morgue.sig_hospital')</div></div>
@endif
</body>
</html>
