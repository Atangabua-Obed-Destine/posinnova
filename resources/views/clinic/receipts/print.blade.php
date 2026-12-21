@php
    // PosInnova: one receipt for all of a patient's bills (App\Utils\PatientReceipt). Small receipt printer or A4;
    // "each" prints every invoice in the clinic's own layout, one after the other.
    $small = $paper === 'small';
    $link = function (array $over) use ($self, $query, $paper, $each, $lang) {
        $q = array_merge($query, ['paper' => $paper, 'lang' => $lang], $each !== null ? ['each' => 1] : [], $over);
        $q = array_filter($q, fn ($v) => $v !== null && $v !== '');

        return $self.'?'.http_build_query($q);
    };
    $title = $paid_in_full ? __('preceipt.title_receipt') : __('preceipt.title_bill');
@endphp
<!DOCTYPE html>
<html lang="{{ $lang }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $title }} · {{ $patient['name'] }}</title>
    @if ($each !== null)
        {{-- the clinic's own invoice layouts need the app's styles --}}
        @include('layouts.partials.css')
    @endif
    <style>
        body { font-family: Arial, Helvetica, sans-serif; color: #111; background: #fff !important; margin: 0; }
        .pr-bar { position: sticky; top: 0; z-index: 5; background: #f1f5f9; border-bottom: 1px solid #cbd5e1; padding: 8px 10px;
            display: flex; flex-wrap: wrap; gap: 6px; align-items: center; justify-content: center; font-size: 14px; }
        .pr-bar a, .pr-bar button { display: inline-block; padding: 7px 12px; border-radius: 8px; border: 1px solid #94a3b8; background: #fff;
            color: #0f172a; text-decoration: none; cursor: pointer; font-size: 14px; line-height: 1.2; }
        .pr-bar .on { background: #0f766e; border-color: #0f766e; color: #fff; font-weight: 700; }
        .pr-bar .go { background: #16a34a; border-color: #16a34a; color: #fff; font-weight: 700; font-size: 15px; }
        .pr-bar .sep { width: 1px; height: 26px; background: #cbd5e1; margin: 0 4px; }
        .pr-paper { margin: 14px auto; background: #fff; }
        .pr-a4 .pr-paper { max-width: 190mm; padding: 6mm; font-size: 13px; }
        .pr-small .pr-paper { width: 72mm; padding: 2mm; font-size: 11.5px; }
        .pr-head { text-align: center; border-bottom: 2px solid #111; padding-bottom: 6px; margin-bottom: 8px; }
        .pr-head img { max-height: 70px; max-width: 60%; }
        .pr-small .pr-head img { max-height: 48px; }
        .pr-head h1 { margin: 4px 0 2px; font-size: 1.45em; }
        .pr-head p { margin: 1px 0; font-size: .92em; color: #333; }
        .pr-title { text-align: center; font-size: 1.3em; font-weight: 800; letter-spacing: .04em; text-transform: uppercase; margin: 6px 0; }
        .pr-meta { width: 100%; border-collapse: collapse; margin-bottom: 8px; }
        .pr-meta td { padding: 1px 0; vertical-align: top; }
        .pr-meta td.k { color: #444; white-space: nowrap; padding-right: 6px; }
        .pr-a4 .pr-meta td.k { width: 18%; }
        table.pr-items { width: 100%; border-collapse: collapse; }
        table.pr-items th { text-align: left; border-bottom: 1px solid #111; font-size: .88em; padding: 3px 2px; }
        table.pr-items td { padding: 3px 2px; vertical-align: top; border-bottom: 1px dotted #bbb; }
        table.pr-items .n { text-align: right; white-space: nowrap; }
        table.pr-items tr.bill td { border-bottom: 0; padding-top: 7px; font-size: .85em; color: #444; font-weight: 700; }
        table.pr-items tr.sub td { font-size: .88em; color: #333; border-bottom: 1px solid #999; }
        .pr-x { font-size: .85em; color: #555; }
        .pr-tot { width: 100%; border-collapse: collapse; margin-top: 8px; }
        .pr-tot td { padding: 3px 2px; }
        .pr-tot td.n { text-align: right; white-space: nowrap; }
        .pr-tot tr.big td { font-size: 1.25em; font-weight: 800; border-top: 2px solid #111; }
        .pr-tot tr.due td { font-size: 1.2em; font-weight: 800; color: #b91c1c; }
        .pr-tot tr.ok td { font-weight: 800; color: #15803d; text-align: center; font-size: 1.1em; }
        .pr-pay { margin-top: 10px; }
        .pr-pay h3 { font-size: 1em; margin: 0 0 3px; border-bottom: 1px solid #111; }
        .pr-pay table { width: 100%; border-collapse: collapse; font-size: .92em; }
        .pr-pay td { padding: 2px; vertical-align: top; }
        .pr-note { margin-top: 8px; font-size: .9em; }
        .pr-foot { margin-top: 12px; text-align: center; font-size: .88em; color: #333; }
        .pr-empty { text-align: center; padding: 40px 10px; font-size: 16px; color: #555; }
        .pr-each { margin: 10px auto; max-width: 210mm; }
        .pr-each-one { page-break-after: always; break-after: page; padding: 6px 0; }
        .pr-each-one:last-child { page-break-after: auto; break-after: auto; }
        .pr-each-fail { color: #b91c1c; padding: 10px; border: 1px dashed #b91c1c; }
        @media print {
            .pr-bar { display: none !important; }
            .pr-paper { margin: 0 auto; padding: 0 !important; }
            .pr-each { margin: 0; }
            body { -webkit-print-color-adjust: exact; print-color-adjust: exact; }
        }
        @if ($small)
            @page { margin: 2mm; }
        @else
            @page { size: A4; margin: 12mm; }
        @endif
    </style>
</head>
<body class="{{ $small ? 'pr-small' : 'pr-a4' }}">
    <div class="pr-bar" id="pr_bar">
        <button type="button" class="go" id="pr_print" onclick="window.print()">&#128424; @lang('preceipt.btn_print')</button>
        <span class="sep"></span>
        <a href="{{ $link(['each' => null]) }}" class="{{ $each === null ? 'on' : '' }}" id="pr_together">@lang('preceipt.together')</a>
        <a href="{{ $link(['each' => 1]) }}" class="{{ $each !== null ? 'on' : '' }}" id="pr_each">@lang('preceipt.each')</a>
        @if ($each === null)
            <span class="sep"></span>
            <a href="{{ $link(['paper' => 'small']) }}" class="{{ $small ? 'on' : '' }}" id="pr_small">@lang('preceipt.paper_small')</a>
            <a href="{{ $link(['paper' => 'a4']) }}" class="{{ $small ? '' : 'on' }}" id="pr_a4">@lang('preceipt.paper_a4')</a>
        @endif
        <span class="sep"></span>
        <a href="{{ $link(['lang' => 'en']) }}" class="{{ $lang === 'en' ? 'on' : '' }}" lang="en">English</a>
        <a href="{{ $link(['lang' => 'fr']) }}" class="{{ $lang === 'fr' ? 'on' : '' }}" lang="fr">Français</a>
        <span class="sep"></span>
        <button type="button" onclick="window.close()">@lang('preceipt.close')</button>
    </div>

    @if ($count === 0)
        <div class="pr-empty" id="pr_empty">@lang('preceipt.no_bills')</div>
    @elseif ($each !== null)
        <div class="pr-each" id="pr_each_list">
            @foreach ($each as $one)
                <div class="pr-each-one">
                    @if ($one['html'])
                        {!! $one['html'] !!}
                    @else
                        <div class="pr-each-fail">{{ __('preceipt.each_failed', ['no' => $one['invoice_no']]) }}</div>
                    @endif
                </div>
            @endforeach
        </div>
    @else
        <div class="pr-paper" id="pr_paper">
            <div class="pr-head">
                @if ($business['logo'])<img src="{{ $business['logo'] }}" alt="">@endif
                <h1>{{ $business['name'] }}</h1>
                @if ($business['place'] && mb_strtolower($business['place']) !== mb_strtolower($business['name']))<p>{{ $business['place'] }}</p>@endif
                @if ($business['address'])<p>{{ $business['address'] }}</p>@endif
                @if ($business['phone'])<p>{{ __('preceipt.phone_line', ['n' => $business['phone']]) }}</p>@endif
                @if ($business['tax'])<p>{{ $business['tax'] }}</p>@endif
            </div>

            <div class="pr-title" id="pr_title">{{ $title }}</div>

            <table class="pr-meta">
                <tr><td class="k">@lang('preceipt.patient')</td><td><strong id="pr_patient">{{ $patient['name'] }}</strong></td></tr>
                @if ($patient['file'])<tr><td class="k">@lang('preceipt.file_no')</td><td>{{ $patient['file'] }}</td></tr>@endif
                @if ($visit)
                    <tr><td class="k">@lang('preceipt.visit')</td><td>{{ $visit['ref'] }} · {{ $visit['date'] }}</td></tr>
                    @if ($visit['doctor'])<tr><td class="k">@lang('preceipt.doctor')</td><td>{{ $visit['doctor'] }}</td></tr>@endif
                @endif
            </table>

            <table class="pr-items" id="pr_items">
                <thead><tr><th>@lang('preceipt.col_item')</th><th class="n">@lang('preceipt.col_amount')</th></tr></thead>
                <tbody>
                    @foreach ($bills as $b)
                        <tr class="bill"><td colspan="2">{{ __('preceipt.bill_no', ['no' => $b['invoice_no']]) }} · {{ $b['date'] }}</td></tr>
                        @foreach ($b['items'] as $it)
                            <tr>
                                <td>{{ $it['name'] }}
                                    @if ($it['many'])<br><span class="pr-x">{{ $it['qty'] }} × {{ $it['price'] }}</span>@endif
                                    @if ($it['returned'])<br><span class="pr-x">{{ __('preceipt.returned', ['n' => $it['returned']]) }}</span>@endif
                                </td>
                                <td class="n">{{ $it['total'] }}</td>
                            </tr>
                        @endforeach
                        @if ($b['reduction'])
                            <tr><td>@lang('preceipt.reduction')</td><td class="n">-{{ $b['reduction'] }}</td></tr>
                        @endif
                        @if (count($bills) > 1)
                            <tr class="sub"><td>@lang('preceipt.total') {{ $b['invoice_no'] }}@if ($b['due'] > 0.004) · {{ __('preceipt.bill_due', ['amount' => $b['due_text']]) }}@endif</td><td class="n">{{ $b['total'] }}</td></tr>
                        @endif
                    @endforeach
                </tbody>
            </table>

            <table class="pr-tot" id="pr_totals">
                <tr class="big"><td>@lang('preceipt.total')@if ($count > 1) <span class="pr-x">({{ trans_choice('preceipt.n_bills', $count, ['n' => $count]) }})</span>@endif</td><td class="n" id="pr_total">{{ $totals['total'] }}</td></tr>
                <tr><td>@lang('preceipt.paid')</td><td class="n" id="pr_paid">{{ $totals['paid'] }}</td></tr>
                @if ($paid_in_full)
                    <tr class="ok"><td colspan="2" id="pr_full">&#10004; @lang('preceipt.paid_full')</td></tr>
                @else
                    <tr class="due"><td>@lang('preceipt.due')</td><td class="n" id="pr_due">{{ $totals['due_text'] }}</td></tr>
                @endif
            </table>

            @if ($totals['insurer'])
                <div class="pr-note" id="pr_insurer">{{ __('preceipt.insurer', ['names' => $totals['insurers'], 'amount' => $totals['insurer']]) }}</div>
            @endif

            @if (! empty($payments))
                <div class="pr-pay" id="pr_payments">
                    <h3>@lang('preceipt.payments')</h3>
                    <table>
                        @foreach ($payments as $p)
                            <tr><td>{{ $p['date'] }}<br><span class="pr-x">{{ $p['method'] }}@if ($p['ref']) · {{ $p['ref'] }}@endif</span></td><td style="text-align:right;white-space:nowrap;">{{ $p['amount'] }}</td></tr>
                        @endforeach
                    </table>
                </div>
            @endif

            <div class="pr-foot">
                <div>@lang('preceipt.thanks')</div>
                <div class="pr-x">{{ __('preceipt.printed', ['name' => $printed_by, 'date' => $printed_at]) }}</div>
            </div>
        </div>
    @endif

    <script>
        // opened from a "Receipt" button: straight to the printer once the logo is in (or after 3 s)
        (function () {
            if (!/[?&]print=1(&|$)/.test(location.search) || {{ $count }} === 0) { return; }
            var done = false;
            function go() { if (!done) { done = true; setTimeout(function () { window.print(); }, 150); } }
            var imgs = Array.prototype.slice.call(document.images), left = imgs.length;
            if (!left) { return go(); }
            imgs.forEach(function (im) {
                if (im.complete) { if (--left === 0) { go(); } }
                else { im.addEventListener('load', function () { if (--left === 0) { go(); } }); im.addEventListener('error', function () { if (--left === 0) { go(); } }); }
            });
            setTimeout(go, 3000);
        })();
    </script>
</body>
</html>
