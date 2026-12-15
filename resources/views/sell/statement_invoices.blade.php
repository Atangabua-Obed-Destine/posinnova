{{-- PosInnova: the customer's invoices, each exactly as its Print button prints it (SellController::customerStatementInvoices),
     one per sheet after the statement, to save as a PDF from the browser's print window and send to the customer. --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('statement.title') }} - {{ $customer['name'] }} - {{ $file_period }}</title>{{-- the saved PDF's name --}}
    @include('layouts.partials.css')
    <style>
        html, body { background: #e5e7eb !important; margin: 0; min-height: 100%; }
        .pi-st-bar { position: sticky; top: 0; z-index: 10; background: #fff; border-bottom: 1px solid #d1d5db; box-shadow: 0 2px 6px rgba(0,0,0,.06);
            padding: 10px 16px; display: flex; flex-wrap: wrap; align-items: center; gap: 10px 18px; font-size: 14px; }
        .pi-st-bar .pi-st-what { flex: 1 1 260px; }
        .pi-st-bar .pi-st-what strong { font-size: 15px; }
        .pi-st-bar label { font-weight: normal; margin: 0; cursor: pointer; white-space: nowrap; }
        .pi-st-bar .pi-st-hint { flex-basis: 100%; color: #6b7280; font-size: 12.5px; }
        .pi-sheet { background: #fff; width: 210mm; max-width: calc(100% - 16px); margin: 14px auto; padding: 10mm; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
        .pi-sheet .invoice { margin: 0; border: none; padding: 0; }
        .pi-stmt { font-family: sans-serif; font-size: 9pt; color: #1f2937; }
        .pi-stmt table { border-collapse: collapse; }
        .pi-stmt .s-box { border: 1px solid #d1d5db !important; }
        .pi-st-missing { color: #b91c1c; padding: 20px 0; }
        .pi-st-warn { max-width: 210mm; margin: 14px auto; background: #fef3c7; border: 1px solid #f59e0b; padding: 12px 16px; border-radius: 6px; }
@include('sell.partials.statement_css')
        @media print {
            @page { margin: 10mm; }
            html, body { background: #fff !important; }
            /* the app's print rules turn everything black on white (the invoices print so, as from their Print
               button); the statement page keeps its own look */
            .pi-stmt, .pi-stmt * { font-family: Arial, Helvetica, sans-serif !important; -webkit-print-color-adjust: exact; print-color-adjust: exact; }
            .pi-stmt .s-biz-name, .pi-stmt .s-box-title, .pi-stmt .s-owes-val { color: #0f766e !important; }
            .pi-stmt .s-muted, .pi-stmt .s-kv td.k, .pi-stmt .s-note { color: #6b7280 !important; }
            .pi-stmt table.s-inv th { background: #0f766e !important; color: #fff !important; }
            .pi-stmt table.s-inv tr.s-alt td { background: #f9fafb !important; }
            .pi-stmt table.s-inv tr.s-total td { background: #f0fdfa !important; }
            .pi-stmt .s-st-paid { color: #047857 !important; } .pi-stmt .s-st-partial { color: #b45309 !important; }
            .pi-stmt .s-st-due, .pi-stmt .s-st-overdue { color: #b91c1c !important; }
            .pi-stmt .s-due-cell { background: #fef3c7 !important; } .pi-stmt .s-due-cell .s-due-val { color: #b45309 !important; }
            .pi-stmt .s-zero-cell { background: #ecfdf5 !important; } .pi-stmt .s-zero-cell .s-due-val { color: #047857 !important; }
            .pi-st-bar, .pi-st-warn { display: none !important; }
            .pi-sheet { width: auto; max-width: none; margin: 0; padding: 0; box-shadow: none; page-break-after: always; break-after: page; }
            .pi-sheet:last-child { page-break-after: auto; break-after: auto; }
        }
    </style>
</head>
<body>
    <div class="pi-st-bar" id="pi_st_bar">
        <div class="pi-st-what">
            <strong>{{ __('statement.as_printed') }}</strong><br>
            {{ $customer['name'] }} · {{ $period }} · {{ $status_text }} · {{ $count }} {{ mb_strtolower(__('statement.invoices_count')) }}
        </div>
        <label><input type="checkbox" id="pi_st_cover" @checked($cover)> {{ __('statement.cover') }}</label>
        <label><input type="checkbox" id="pi_st_balance" @checked($show_balance)> {{ __('statement.show_balance') }}</label>
        <button type="button" class="tw-dw-btn tw-dw-btn-primary tw-text-white" id="pi_st_save" onclick="window.print()">
            <i class="fas fa-file-pdf"></i> {{ __('statement.save_pdf') }}
        </button>
        <div class="pi-st-hint">{{ __('statement.save_pdf_hint') }}</div>
    </div>

    @if($too_many)
        <div class="pi-st-warn">{{ __('statement.too_many', ['count' => $count, 'max' => $max]) }}</div>
    @endif

    @if($cover)
        <div class="pi-sheet pi-stmt">
            @include('sell.partials.statement_body')
        </div>
    @endif

    @foreach($receipts as $r)
        <div class="pi-sheet" data-invoice="{{ $r['invoice_no'] }}">
            @if($r['html'] !== null)
                <section class="invoice">{!! $r['html'] !!}</section>
            @else
                <div class="pi-st-missing">{{ __('statement.cannot_draw', ['no' => $r['invoice_no']]) }}</div>
            @endif
        </div>
    @endforeach

    <script>
        // the ticks: the same page again with them
        (function () {
            function go() {
                var u = new URL(window.location.href);
                u.searchParams.set('cover', document.getElementById('pi_st_cover').checked ? '1' : '0');
                u.searchParams.set('balance', document.getElementById('pi_st_balance').checked ? '1' : '0');
                window.location.replace(u.toString());
            }
            document.getElementById('pi_st_cover').addEventListener('change', go);
            document.getElementById('pi_st_balance').addEventListener('change', go);
        })();
    </script>
</body>
</html>
