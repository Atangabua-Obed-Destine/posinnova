{{-- The income report (paxhitestbed income.report, admin.account.report-pdf): the filtered list as a
     document, every row, with the period, the filters and the totals by method. Rendered by mpdf. --}}
@php $money = fn ($v) => \App\Ledger\Ledger::money($v); @endphp
<html>
<head>
<meta charset="utf-8">
<style>
    body { font-family: sans-serif; font-size: 10pt; color: #0f172a; }
    h1 { font-size: 15pt; margin: 0; color: #1856a4; }
    .muted { color: #64748b; font-size: 9pt; }
    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
    th { background: #eff6ff; color: #1856a4; text-align: left; font-size: 8.5pt; padding: 5px; border-bottom: 1px solid #93c5fd; }
    td { padding: 5px; border-bottom: 1px solid #e2e8f0; font-size: 9pt; }
    .n { text-align: right; white-space: nowrap; }
    .tot td { font-weight: bold; border-top: 2px solid #1856a4; }
    .box { border: 1px solid #e2e8f0; padding: 8px 10px; margin-top: 8px; }
</style>
</head>
<body>
    <div class="muted">{{ $businessName }}</div>
    <h1>@lang('ledger_income.report_title')</h1>
    <div class="muted">
        {{ $filter['label'] }}@if($filter['start'] && $filter['end']) · {{ \Carbon\Carbon::parse($filter['start'])->format('d/m/Y') }} – {{ \Carbon\Carbon::parse($filter['end'])->format('d/m/Y') }}@endif
        @if($filter['title'] !== '') · @lang('ledger_income.title'): “{{ $filter['title'] }}”@endif
        @if($categories) · @lang('ledger_income.category'): {{ implode(', ', $categories) }}@endif
    </div>

    <div class="box">
        <b>@lang('ledger_income.total'): {{ $money($summary['total']) }}</b> · {{ number_format($summary['count']) }} @lang('ledger_income.records')
        @foreach($summary['methods'] as $m)
            <br><span class="muted">{{ $m['label'] }}: {{ $money($m['total']) }} ({{ $m['count'] }})</span>
        @endforeach
    </div>

    <table>
        <thead>
            <tr>
                <th>#</th><th>@lang('ledger_income.date')</th><th>@lang('ledger_income.title')</th><th>@lang('ledger_income.category')</th>
                <th>@lang('ledger_income.payment_method')</th><th>@lang('ledger_income.invoice_id')</th><th class="n">@lang('ledger_income.amount')</th>
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $k => $r)
                <tr>
                    <td>{{ $k + 1 }}</td><td>{{ $r->date->format('d/m/Y') }}</td><td>{{ $r->title }}</td><td>{{ $r->category->title ?? '—' }}</td>
                    <td>{{ $methods[$r->payment_method] ?? __('ledger_income.not_recorded') }}</td><td>{{ $r->invoice_id }}</td><td class="n">{{ $money($r->amount) }}</td>
                </tr>
            @empty
                <tr><td colspan="7" class="muted">@lang('ledger_income.no_records')</td></tr>
            @endforelse
            <tr class="tot"><td colspan="6">@lang('ledger_income.total')</td><td class="n">{{ $money($summary['total']) }}</td></tr>
        </tbody>
    </table>
    <p class="muted" style="margin-top:12px;">@lang('ledger_income.generated', ['date' => now()->format('d/m/Y H:i'), 'user' => optional(auth()->user())->user_full_name])</p>
</body>
</html>
