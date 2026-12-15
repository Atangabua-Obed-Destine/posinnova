{{-- PosInnova: the customer statement of invoices (SellController::customerStatement, App\Utils\CustomerStatement). Written for mPDF: tables, no flex. --}}
<html>
<head>
<meta charset="utf-8">
<style>
    @page { margin: 14mm 12mm 18mm 12mm; footer: html_pi_footer; }
    body { font-family: sans-serif; font-size: 9pt; color: #1f2937; }
@include('sell.partials.statement_css')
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

@include('sell.partials.statement_body')

</body>
</html>
