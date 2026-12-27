{{-- PosInnova: open bills at the till (App\Utils\OpenBills). Included by the till (new sale and edit) when the business uses them. --}}
@php $ob_edit = $ob_edit ?? null; @endphp
<link rel="stylesheet" href="{{ asset('css/open-bills.css?v=' . $asset_v . filemtime(public_path('css/open-bills.css'))) }}">
<script>
    window.PI_OB = {!! json_encode([
        'l' => __('openbills'), 'url' => url('open-bills'), 'print' => route('sell.printInvoice', ['__ID__']), 'till' => url('pos/__ID__/edit'), 'edit' => (bool) $ob_edit,
        'mayPrint' => auth()->user()->can('print_invoice'), 'autoPrint' => ! empty($ob_auto_print),
    ]) !!};
</script>
<script src="{{ asset('js/open-bills.js?v=' . $asset_v . filemtime(public_path('js/open-bills.js'))) }}"></script>
