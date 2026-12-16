@php
    $a = $admission;
    $st = $statement;
    $pd = optional($a->patient)->patientDetails;
    $prec = (int) session('business.currency_precision', 0);
    $sym = session('currency')['symbol'] ?? '';
    $f = function ($x) use ($prec, $sym) {
        $sep = session('currency') ?: ['thousand_separator' => ',', 'decimal_separator' => '.'];

        return trim($sym . ' ' . number_format((float) $x, $prec, $sep['decimal_separator'] ?? '.', $sep['thousand_separator'] ?? ','));
    };
    $pm = app(\App\Utils\Util::class)->payment_types(null, false, $a->business_id);
    $logo = ! empty($business->logo) ? asset('uploads/business_logos/' . $business->logo) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@lang('inpatient.bill_title') · {{ $a->ref_no }}</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 12.5px; color: #1f2937; margin: 24px; }
        .hd { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #111827; padding-bottom: 10px; margin-bottom: 12px; }
        .hd img { max-height: 60px; max-width: 160px; }
        .hd h1 { margin: 0; font-size: 20px; }
        .hd p { margin: 2px 0; color: #4b5563; }
        .who { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        .who td { padding: 3px 6px; vertical-align: top; }
        .who b { color: #111827; }
        table.l { width: 100%; border-collapse: collapse; margin-top: 6px; }
        table.l th, table.l td { border: 1px solid #d1d5db; padding: 5px 7px; text-align: left; }
        table.l th { background: #f3f4f6; }
        table.l td.r, table.l th.r { text-align: right; white-space: nowrap; }
        tr.cat th { background: #e5e7eb; }
        .tot { margin-top: 12px; margin-left: auto; width: 360px; border-collapse: collapse; }
        .tot td { padding: 5px 7px; border-bottom: 1px solid #e5e7eb; }
        .tot td.r { text-align: right; white-space: nowrap; }
        .tot tr.big td { font-size: 15px; font-weight: bold; border-bottom: 2px solid #111827; }
        h3 { font-size: 13.5px; margin: 16px 0 4px; }
        .foot { margin-top: 36px; display: flex; justify-content: space-between; color: #4b5563; font-size: 11.5px; }
        .sign { margin-top: 40px; border-top: 1px solid #111827; width: 220px; padding-top: 4px; }
        @media print { .no-print { display: none; } body { margin: 10px; } }
    </style>
</head>
<body>
    <div class="no-print" style="text-align:center; margin-bottom:12px;">
        <button onclick="window.print()" style="padding:8px 18px; cursor:pointer; font-size:14px;">@lang('lang_v1.print')</button>
    </div>

    <div class="hd">
        @if($logo)<img src="{{ $logo }}" alt="">@endif
        <div>
            <h1>{{ $business->name }}</h1>
            <p><b>@lang('inpatient.bill_title')</b> · {{ $a->ref_no }}</p>
        </div>
    </div>

    <table class="who">
        <tr>
            <td><b>{{ optional($a->patient)->name }}</b><br>@lang('lang_v1.file_number'): {{ optional($pd)->file_number ?: '—' }}</td>
            <td>{{ __('inpatient.stay_from_to', ['from' => \Carbon::parse($a->admission_date)->format('d/m/Y H:i'), 'to' => $a->discharge_date ? \Carbon::parse($a->discharge_date)->format('d/m/Y H:i') : __('inpatient.still_in')]) }}
                <br>@lang('lang_v1.ward'): {{ optional($a->ward)->name }}@if($a->bed) · {{ $a->bed->bed_number }}@endif</td>
            <td>@if($insurer)@lang('inpatient.insurer_pays'): <b>{{ $insurer['insurer']->name }}</b> ({{ rtrim(rtrim(number_format($insurer['pct'], 2), '0'), '.') }}%)@if($insurer['number'])<br>N° {{ $insurer['number'] }}@endif @endif</td>
        </tr>
    </table>

    <table class="l">
        <thead>
            <tr>
                <th>@lang('inpatient.date')</th><th>@lang('inpatient.invoice')</th><th>@lang('inpatient.what')</th>
                <th class="r">@lang('inpatient.patient_pays')</th>
                @if($st['insurer'] > 0)<th class="r">@lang('inpatient.insurer_pays')</th>@endif
                <th class="r">@lang('inpatient.paid')</th><th class="r">@lang('inpatient.due')</th>
            </tr>
        </thead>
        @forelse($st['groups'] as $cat => $g)
            <tbody>
                <tr class="cat">
                    <th colspan="3">{{ __('inpatient.cat_' . $cat) }}</th>
                    <th class="r">{{ $f($g['charges']) }}</th>
                    @if($st['insurer'] > 0)<th class="r">{{ $f($g['insurer']) }}</th>@endif
                    <th class="r">{{ $f($g['paid']) }}</th><th class="r">{{ $f($g['due']) }}</th>
                </tr>
                @foreach($g['lines'] as $t)
                    <tr>
                        <td>{{ \Carbon::parse($t->transaction_date)->format('d/m/Y') }}</td>
                        <td>{{ $t->invoice_no }}</td>
                        <td>{{ $t->what }}</td>
                        <td class="r">{{ $f($t->final_total) }}</td>
                        @if($st['insurer'] > 0)<td class="r">{{ $t->insurer_amount > 0 ? $f($t->insurer_amount) : '' }}</td>@endif
                        <td class="r">{{ $f($t->paid_amount) }}</td><td class="r">{{ $f($t->due) }}</td>
                    </tr>
                @endforeach
            </tbody>
        @empty
            <tbody><tr><td colspan="7">@lang('inpatient.no_charges')</td></tr></tbody>
        @endforelse
    </table>

    <table class="tot">
        <tr><td>@lang('inpatient.total_charges')</td><td class="r">{{ $f($st['gross']) }}</td></tr>
        @if($st['insurer'] > 0)<tr><td>@lang('inpatient.insurer_pays')</td><td class="r">− {{ $f($st['insurer']) }}</td></tr>@endif
        @if(($st['help'] ?? 0) > 0)<tr><td>@lang('social.help_given')</td><td class="r">− {{ $f($st['help']) }}</td></tr>@endif
        @if(($st['sponsor'] ?? 0) > 0)<tr><td>@lang('social.help_sponsor')</td><td class="r">− {{ $f($st['sponsor']) }}</td></tr>@endif
        <tr><td>@lang('inpatient.patient_pays')</td><td class="r">{{ $f($st['charges']) }}</td></tr>
        <tr><td>@lang('inpatient.paid')</td><td class="r">− {{ $f($st['paid']) }}</td></tr>
        <tr><td>@lang('inpatient.due')</td><td class="r">{{ $f($st['due']) }}</td></tr>
        @if($st['credit'] > 0)<tr><td>@lang('inpatient.held')</td><td class="r">{{ $f($st['credit']) }}</td></tr>@endif
        @if($st['balance'] > 0.004)
            <tr class="big"><td>@lang('inpatient.to_pay')</td><td class="r">{{ $f($st['balance']) }}</td></tr>
        @elseif($st['balance'] < -0.004)
            <tr class="big"><td>@lang('inpatient.held_for_patient')</td><td class="r">{{ $f(-$st['balance']) }}</td></tr>
        @else
            <tr class="big"><td>@lang('inpatient.nothing_owed')</td><td class="r">{{ $f(0) }}</td></tr>
        @endif
    </table>

    @if($st['money']->count())
        <h3>@lang('inpatient.money_received')</h3>
        <table class="l">
            <thead><tr><th>@lang('inpatient.date')</th><th></th><th>@lang('inpatient.method')</th><th class="r">@lang('inpatient.amount')</th><th>@lang('inpatient.ref')</th></tr></thead>
            <tbody>
                @foreach($st['money'] as $mv)
                    <tr>
                        <td>{{ \Carbon::parse($mv->created_at)->format('d/m/Y H:i') }}</td>
                        <td>{{ __('inpatient.money_' . $mv->kind) }}</td>
                        <td>{{ $pm[$mv->method] ?? $mv->method }}</td>
                        <td class="r">{{ $mv->kind === 'refund' ? '− ' : '' }}{{ $f($mv->amount) }}</td>
                        <td>{{ $mv->ref }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="foot">
        <div class="sign">@lang('inpatient.signature')</div>
        <div>{{ __('inpatient.printed_on', ['date' => now()->format('d/m/Y H:i')]) }} · {{ auth()->user()->user_full_name }}</div>
    </div>
</body>
</html>
