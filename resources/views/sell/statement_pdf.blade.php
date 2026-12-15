{{-- PosInnova: the customer statement of invoices (SellController::customerStatement, App\Utils\CustomerStatement). Written for mPDF: tables, no flex. --}}
@php $m = $money; $n = $num; $cur = $currency ? ' (' . $currency . ')' : ''; @endphp
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 12mm 18mm 12mm; footer: html_pi_footer; }
    body { font-family: sans-serif; font-size: 9pt; color: #1f2937; }
    .muted { color: #6b7280; }
    .head td { vertical-align: top; }
    .biz-name { font-size: 15pt; font-weight: bold; color: #0f766e; }
    .title { font-size: 14pt; font-weight: bold; color: #111827; text-align: right; letter-spacing: 0.5px; }
    .box { border: 1px solid #d1d5db; padding: 7px 9px; }
    .box-title { font-size: 7.5pt; text-transform: uppercase; color: #0f766e; font-weight: bold; letter-spacing: 0.6px; margin-bottom: 3px; }
    .cust-name { font-size: 11.5pt; font-weight: bold; }
    .kv td { padding: 1px 0; }
    .kv td.k { color: #6b7280; padding-right: 8px; }
    .sum td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: center; }
    .sum .lbl { font-size: 7.5pt; text-transform: uppercase; color: #6b7280; letter-spacing: 0.5px; }
    .sum .val { font-size: 11.5pt; font-weight: bold; }
    .sum .due { background: #fef3c7; }
    .sum .due .val { color: #b45309; }
    .sum .zero { background: #ecfdf5; }
    .sum .zero .val { color: #047857; }
    table.inv { width: 100%; border-collapse: collapse; margin-top: 4mm; }
    table.inv th { background: #0f766e; color: #fff; font-size: 8pt; font-weight: bold; padding: 5px 5px; text-align: left; }
    table.inv td { padding: 4px 5px; border-bottom: 1px solid #e5e7eb; }
    table.inv .num { text-align: right; white-space: nowrap; }
    table.inv tr.alt td { background: #f9fafb; }
    table.inv tr.total td { font-weight: bold; border-top: 2px solid #0f766e; border-bottom: none; background: #f0fdfa; }
    .st { font-size: 7.5pt; font-weight: bold; }
    .st-paid { color: #047857; } .st-partial { color: #b45309; } .st-due { color: #b91c1c; } .st-overdue { color: #b91c1c; }
    table.items { width: 100%; border-collapse: collapse; }
    table.items td { padding: 2px 4px; border: none; font-size: 8pt; color: #374151; }
    table.items th { padding: 2px 4px; font-size: 7pt; color: #6b7280; text-transform: uppercase; font-weight: normal; background: none; border-bottom: 1px solid #e5e7eb; text-align: left; }
    td.items-cell { padding: 0 5px 6px 22px !important; border-bottom: 1px solid #d1d5db !important; }
    .owes { margin-top: 5mm; border: 1px solid #0f766e; padding: 8px 10px; }
    .owes .val { font-size: 13pt; font-weight: bold; color: #0f766e; }
    .note { font-size: 8pt; color: #6b7280; margin-top: 2px; }
    .thanks { margin-top: 4mm; font-size: 9.5pt; }
</style>
</head>
<body>

<htmlpagefooter name="pi_footer">
    <table width="100%" style="font-size: 7.5pt; color: #6b7280; border-top: 1px solid #e5e7eb; padding-top: 3px;">
        <tr>
            <td>{{ $business['name'] }} · {{ __('statement.title') }} · {{ $customer['name'] }}</td>
            <td style="text-align: right;">{{ __('statement.page') }}</td>
        </tr>
    </table>
</htmlpagefooter>

{{-- the business, the title --}}
<table width="100%" class="head">
    <tr>
        <td width="52%">
            @if($business['logo'])
                <img src="{{ $business['logo'] }}" style="max-height: 18mm; max-width: 55mm; margin-bottom: 2mm;"><br>
            @endif
            <span class="biz-name">{{ $business['name'] }}</span><br>
            @if($business['address'])<span class="muted">{{ $business['address'] }}</span><br>@endif
            @if($business['phone'])<span class="muted">{{ __('statement.phone') }}: {{ $business['phone'] }}</span><br>@endif
            @if($business['email'])<span class="muted">{{ __('statement.email') }}: {{ $business['email'] }}</span><br>@endif
            @if($business['tax'])<span class="muted">{{ $business['tax'] }}</span>@endif
        </td>
        <td width="48%" style="text-align: right;">
            <div class="title">{{ mb_strtoupper(__('statement.title')) }}</div>
            <div class="muted" style="margin-top: 2px;">{{ __('statement.printed_on') }}: {{ $printed_on }}</div>
        </td>
    </tr>
</table>

{{-- the customer, what the statement covers --}}
<table width="100%" style="margin-top: 5mm;" cellspacing="0">
    <tr>
        <td width="55%" class="box" style="vertical-align: top;">
            <div class="box-title">{{ __('statement.bill_to') }}</div>
            <div class="cust-name">{{ $customer['name'] }}</div>
            <table class="kv">
                @if($customer['person'])<tr><td colspan="2">{{ $customer['person'] }}</td></tr>@endif
                @if($customer['address'])<tr><td colspan="2">{{ $customer['address'] }}</td></tr>@endif
                @if($customer['mobile'])<tr><td class="k">{{ __('statement.phone') }}</td><td>{{ $customer['mobile'] }}</td></tr>@endif
                @if($customer['email'])<tr><td class="k">{{ __('statement.email') }}</td><td>{{ $customer['email'] }}</td></tr>@endif
                @if($customer['code'])<tr><td class="k">{{ __('statement.customer_no') }}</td><td>{{ $customer['code'] }}</td></tr>@endif
                @if($customer['tax'])<tr><td class="k">{{ __('statement.tax_no') }}</td><td>{{ $customer['tax'] }}</td></tr>@endif
            </table>
        </td>
        <td width="3%"></td>
        <td width="42%" class="box" style="vertical-align: top;">
            <div class="box-title">{{ __('statement.details') }}</div>
            <table class="kv">
                <tr><td class="k">{{ __('statement.period') }}</td><td>{{ $period }}</td></tr>
                <tr><td class="k">{{ __('statement.showing') }}</td><td>{{ $status_text }}@if($only_subscriptions), {{ __('statement.subscriptions') }}@endif</td></tr>
                <tr><td class="k">{{ __('statement.invoices_count') }}</td><td>{{ $count }}</td></tr>
            </table>
        </td>
    </tr>
</table>

{{-- the totals at a glance --}}
<table width="100%" class="sum" style="margin-top: 5mm; border-collapse: collapse;">
    <tr>
        @php $lbl = 'font-size: 7.5pt; text-transform: uppercase; color: #6b7280;'; $val = 'font-size: 12.5pt; font-weight: bold;'; $owed = $totals['due'] > 0.004; @endphp
        <td><span style="{{ $lbl }}">{{ __('statement.invoiced') }}</span><br><span style="{{ $val }}">{{ $m($totals['invoiced']) }}</span></td>
        <td><span style="{{ $lbl }}">{{ __('statement.paid') }}</span><br><span style="{{ $val }}">{{ $m($totals['paid']) }}</span></td>
        @if($any_returns)
            <td><span style="{{ $lbl }}">{{ __('statement.returned') }}</span><br><span style="{{ $val }}">{{ $m($totals['returned']) }}</span></td>
        @endif
        <td style="background: {{ $owed ? '#fef3c7' : '#ecfdf5' }};"><span style="{{ $lbl }}">{{ __('statement.balance_due') }}</span><br><span style="{{ $val }} color: {{ $owed ? '#b45309' : '#047857' }};">{{ $m($totals['due']) }}</span></td>
    </tr>
</table>

{{-- the invoices --}}
@if(! $count)
    <p class="muted" style="margin-top: 6mm;">{{ __('statement.none') }}</p>
@else
<table class="inv">
    <thead>
        <tr>
            <th width="11%">{{ __('statement.col_date') }}</th>
            <th>{{ __('statement.col_invoice') }}</th>
            <th width="11%">{{ __('statement.col_due_date') }}</th>
            <th class="num" width="14%" style="text-align: right;">{{ __('statement.col_total') }}{{ $cur }}</th>
            <th class="num" width="14%" style="text-align: right;">{{ __('statement.col_paid') }}{{ $cur }}</th>
            @if($any_returns)<th class="num" width="12%" style="text-align: right;">{{ __('statement.col_returned') }}{{ $cur }}</th>@endif
            <th class="num" width="14%" style="text-align: right;">{{ __('statement.col_due') }}{{ $cur }}</th>
            <th width="10%">{{ __('statement.col_status') }}</th>
        </tr>
    </thead>
    <tbody>
    @foreach($rows as $i => $r)
        <tr class="{{ ! $with_items && $i % 2 ? 'alt' : '' }}">
            <td>{{ $r['date'] }}</td>
            <td><strong>{{ $r['invoice_no'] }}</strong></td>
            <td>{{ $r['due_date'] }}</td>
            <td class="num">{{ $n($r['total']) }}</td>
            <td class="num">{{ $n($r['paid']) }}</td>
            @if($any_returns)<td class="num">{{ $r['returned'] > 0.004 ? $n($r['returned']) : '' }}</td>@endif
            <td class="num"><strong>{{ $n($r['due']) }}</strong></td>
            <td><span class="st st-{{ $r['state'] }}">{{ __('statement.st_' . $r['state']) }}</span></td>
        </tr>
        @if($with_items && ! empty($items[$r['id']]))
        <tr>
            <td colspan="{{ $any_returns ? 8 : 7 }}" class="items-cell">
                <table class="items">
                    <tr>
                        <th>{{ __('statement.col_item') }}</th>
                        <th style="text-align: right;" width="16%">{{ __('statement.col_qty') }}</th>
                        <th style="text-align: right;" width="17%">{{ __('statement.col_price') }}{{ $cur }}</th>
                        <th style="text-align: right;" width="17%">{{ __('statement.col_line_total') }}{{ $cur }}</th>
                    </tr>
                    @foreach($items[$r['id']] as $it)
                    <tr>
                        <td>{{ $it['name'] }}@if($it['returned']) <span class="muted">({{ __('statement.returned_qty', ['qty' => $it['returned']]) }})</span>@endif</td>
                        <td style="text-align: right;">{{ $it['qty'] }}</td>
                        <td style="text-align: right;">{{ $it['price'] }}</td>
                        <td style="text-align: right;">{{ $it['total'] }}</td>
                    </tr>
                    @endforeach
                </table>
            </td>
        </tr>
        @endif
    @endforeach
        <tr class="total">
            <td colspan="3">{{ __('statement.totals') }} ({{ $count }})</td>
            <td class="num">{{ $n($totals['invoiced']) }}</td>
            <td class="num">{{ $n($totals['paid']) }}</td>
            @if($any_returns)<td class="num">{{ $n($totals['returned']) }}</td>@endif
            <td class="num">{{ $n($totals['due']) }}</td>
            <td></td>
        </tr>
    </tbody>
</table>
@endif

{{-- what the customer owes today, on everything --}}
<table width="100%" class="owes">
    <tr>
        <td>
            <strong>{{ __('statement.owes_today') }}</strong>
            @if($filtered)<div class="note">{{ __('statement.owes_today_note') }}</div>@endif
        </td>
        <td style="text-align: right;" width="32%"><span style="font-size: 14pt; font-weight: bold; color: #0f766e;">{{ $m($owes_today) }}</span></td>
    </tr>
</table>

<div class="thanks">
    @if($totals['due'] > 0.004)
        {{ __('statement.please_pay', ['amount' => $m($totals['due'])]) }}
    @else
        {{ __('statement.nothing_owed') }}
    @endif
</div>
<div class="note" style="margin-top: 3mm;">{{ __('statement.printed_by', ['date' => $printed_on, 'name' => $printed_by]) }}</div>

</body>
</html>
