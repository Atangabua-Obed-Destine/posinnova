@php($FP = \App\Utils\FamilyPlanning::class)
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('fp.card') }} · {{ $c->name }}</title>
    <style>
        @page { size: A6 portrait; margin: 8mm; }
        body { font-family: Arial, sans-serif; color: #101828; font-size: 12px; margin: 0; }
        .card { max-width: 105mm; margin: 0 auto; border: 1px solid #98a2b3; border-radius: 6px; padding: 8px 10px; }
        h1 { font-size: 15px; margin: 0 0 2px; } h2 { font-size: 13px; margin: 8px 0 4px; }
        .muted { color: #475467; } .big { font-size: 16px; font-weight: 700; margin: 2px 0; }
        table { width: 100%; border-collapse: collapse; margin-top: 4px; } td, th { border: 1px solid #d0d5dd; padding: 3px 4px; text-align: left; font-size: 11px; }
        .noprint { text-align: center; margin: 10px; } @media print { .noprint { display: none; } }
    </style>
</head>
<body>
<div class="noprint"><button onclick="window.print()">{{ __('fp.print') }}</button></div>
<div class="card" id="fp_card">
    <h1>{{ optional($business)->name }}</h1>
    <div class="muted">{{ collect([optional($location)->city, optional($location)->mobile])->filter()->implode(' · ') }}</div>
    <h2>{{ __('fp.card_title') }}</h2>
    <div class="big">{{ $c->name }}</div>
    <div class="muted">{{ optional($c->patientDetails)->file_number }}</div>
    @if ($state['method'])
        <p style="margin:6px 0 2px"><b>{{ $FP::label($state['method']) }}</b> · {{ __('fp.since', ['date' => $state['since']->format('d/m/Y')]) }}</p>
    @endif
    @if ($state['next_due'])<p class="big">{{ __('fp.card_next', ['date' => $state['next_due']->format('d/m/Y')]) }}</p>@endif
    @if ($state['removal_due'])<p style="margin:2px 0"><b>{{ __('fp.out_on', ['date' => $state['removal_due']->format('d/m/Y')]) }}</b></p>@endif
    <table>
        <tr><th>{{ __('fp.col_date') }}</th><th>{{ __('fp.col_what') }}</th><th>{{ __('fp.card_next_short') }}</th></tr>
        @foreach ($visits as $v)
            <tr><td>{{ $v->visit_at->format('d/m/Y') }}</td><td>{{ __('fp.a_' . $v->action) }}@if ($v->method): {{ $FP::label($v->method) }}@endif</td><td>{{ optional($v->next_due)->format('d/m/Y') }}</td></tr>
        @endforeach
    </table>
    <p class="muted" style="margin-top:6px">{{ __('fp.card_foot') }}</p>
</div>
</body>
</html>
