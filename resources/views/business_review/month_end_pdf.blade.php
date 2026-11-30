<!doctype html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('control.title') }} — {{ $biz->name }}</title>
    @include('business_review.partials.styles')
    <style>
        @page { margin: 11mm 11mm 13mm; }
        body { font-family: DejaVu Sans, sans-serif; margin: 0; }
        .br { font-size: 8.2pt; }
        .br-title { font-size: 15pt; } .br-biz { font-size: 12pt; } .br-kpi-val { font-size: 12pt; }
        .br-h { font-size: 10.5pt; margin-top: 14px; }
        .br-t th { font-size: 6.8pt; padding: 4px 5px; } .br-t td { padding: 3px 5px; }
        .br-kpi { border-radius: 6px; padding: 7px 7px; }
        .br-kpis { table-layout: fixed; } .br-kpis td { padding: 0 3px; }
        .me-warn { border: 1px solid #fecdca; background: #fef3f2; color: #912018; padding: 6px 8px; margin-top: 6px; }
        .no-print { display: none; }
    </style>
</head>
<body>
    @php $can = $can ?? []; @endphp
    @include('business_review.partials.month_end_body')
</body>
</html>
