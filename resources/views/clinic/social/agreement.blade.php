@php
    $p = $c->patient;
    $pd = optional($p)->patientDetails;
    $u = app(\App\Utils\Util::class);
    $f = fn ($x) => $u->num_f((float) $x, true);
    $logo = ! empty($business->logo) ? asset('uploads/business_logos/' . $business->logo) : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $c->ref_no }} · @lang('social.paper_title')</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 13.5px; color: #111827; margin: 28px auto; max-width: 780px; padding: 0 14px; line-height: 1.5; }
        .hd { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #111827; padding-bottom: 10px; }
        .hd img { max-height: 64px; max-width: 170px; } .hd h1 { margin: 0; font-size: 19px; } .hd p { margin: 2px 0; color: #4b5563; font-size: 12px; }
        .title { text-align: center; margin: 18px 0 2px; font-size: 17px; font-weight: bold; } .num { text-align: center; color: #374151; margin-bottom: 14px; }
        table.f { width: 100%; border-collapse: collapse; margin-bottom: 12px; } table.f th, table.f td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; } table.f th { background: #f9fafb; }
        .r { text-align: right !important; white-space: nowrap; } .big td { font-weight: bold; font-size: 15px; }
        .sign { display: flex; justify-content: space-between; margin-top: 30px; gap: 20px; } .sign div { width: 46%; border-top: 1px solid #111827; margin-top: 60px; padding-top: 4px; font-size: 12px; }
        .note { font-size: 12px; color: #4b5563; } .bar { text-align: center; margin-bottom: 12px; }
        .bar a, .bar button { display: inline-block; padding: 9px 18px; font-size: 14px; margin: 0 4px; cursor: pointer; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111827; text-decoration: none; }
        @media print { .no-print { display: none !important; } body { margin: 10px; } }
    </style>
</head>
<body>
    <div class="bar no-print"><button type="button" onclick="window.print()">@lang('social.paper_print')</button><a href="{{ url('clinic/social/' . $c->id) }}">@lang('social.paper_back')</a></div>
    <div class="hd">
        @if($logo)<img src="{{ $logo }}" alt="">@endif
        <div><h1>{{ $business->name }}</h1>
            @if($location)<p>{{ trim(implode(', ', array_filter([$location->landmark, $location->city, $location->state]))) }}@if($location->mobile) · {{ $location->mobile }}@endif</p>@endif</div>
    </div>
    <div class="title">@lang('social.paper_title')</div>
    <div class="num">{{ $c->ref_no }} · {{ optional($c->decided_at)->format('d/m/Y') }}</div>

    <table class="f">
        <tr><th>@lang('social.paper_patient')</th><td>{{ optional($p)->name }}</td><th>@lang('social.paper_file')</th><td>{{ optional($pd)->file_number ?: '—' }}</td></tr>
        @if($c->admission)<tr><th>@lang('social.paper_stay')</th><td colspan="3">{{ $c->admission->ref_no }} · {{ optional($c->admission->ward)->name }} · {{ \Carbon\Carbon::parse($c->admission->admission_date)->format('d/m/Y') }}@if($c->admission->discharge_date) → {{ \Carbon\Carbon::parse($c->admission->discharge_date)->format('d/m/Y') }}@endif</td></tr>@endif
    </table>
    <table class="f">
        <tr><td>@lang('social.paper_bill')</td><td class="r">{{ $f($c->debt) }}</td></tr>
        @if($reduction > 0)<tr><td>@lang('social.paper_reduction')</td><td class="r">− {{ $f($reduction) }}</td></tr>@endif
        @if($sponsor > 0)<tr><td>{{ __('social.paper_sponsor', ['name' => $c->sponsor_name]) }}</td><td class="r">− {{ $f($sponsor) }}</td></tr>@endif
        <tr class="big"><td>@lang('social.paper_family')</td><td class="r">{{ $f($plan ? $plan['total'] : $due) }}</td></tr>
    </table>

    @if($plan && (! $plan['done'] || $plan['total'] > 0))
        <p>{{ __('social.paper_promise', ['name' => $c->family_name, 'link' => $c->family_link ? ' ('.$c->family_link.')' : '', 'place' => $c->family_place ?: '……………………', 'phone' => $c->family_phone, 'hospital' => $business->name,
            'amount' => $f($plan['total']), 'patient' => optional($p)->name]) }}</p>
        <table class="f"><thead><tr><th>@lang('social.col_no')</th><th>@lang('social.col_date')</th><th class="r">@lang('social.col_amount')</th></tr></thead>
            <tbody>@foreach($plan['rows'] as $r)<tr><td>{{ $r['no'] }}</td><td>{{ $r['date']->format('d/m/Y') }}</td><td class="r">{{ $f($r['amount']) }}</td></tr>@endforeach</tbody></table>
        <p class="note">@lang('social.paper_note')</p>
    @elseif($due > 0.004)
        <p>{{ __('social.paper_balance', ['amount' => $f($due)]) }}</p>
    @else
        <p>@lang('social.paper_promise_none')</p>
    @endif

    <div class="sign"><div>@lang('social.paper_sign_family')<br>{{ $c->family_name }}</div><div>@lang('social.paper_sign_hospital')<br>{{ optional($c->decidedBy ?: $c->askedBy)->user_full_name }}</div></div>
</body>
</html>
