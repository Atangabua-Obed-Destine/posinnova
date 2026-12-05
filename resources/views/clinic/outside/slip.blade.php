@php
    $first = $tests->first();
    $patient = $first->patient;
    $pd = optional($patient)->patientDetails;
    $age = $pd && $pd->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : null;
    $logo = ! empty($business->logo) ? asset('uploads/business_logos/' . $business->logo) : null;
    $doctor = optional($first->requestedBy)->user_full_name;
    $to = $first->sentTo();
    $partner = $first->partner;
    $notes = $tests->pluck('clinical_notes')->filter()->unique()->implode("\n");
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $first->slip_no }} · @lang('outside.slip_title')</title>
    <style>
        body { font-family: DejaVu Sans, Arial, sans-serif; font-size: 13px; color: #111827; margin: 28px; }
        .hd { display: flex; align-items: center; gap: 14px; border-bottom: 2px solid #111827; padding-bottom: 10px; }
        .hd img { max-height: 64px; max-width: 170px; }
        .hd h1 { margin: 0; font-size: 19px; }
        .hd p { margin: 2px 0; color: #4b5563; font-size: 12px; }
        .title { text-align: center; margin: 18px 0 4px; font-size: 17px; font-weight: bold; letter-spacing: .5px; }
        .num { text-align: center; color: #374151; margin-bottom: 16px; }
        .who { width: 100%; border-collapse: collapse; margin-bottom: 14px; }
        .who td { padding: 3px 6px; }
        table.f { width: 100%; border-collapse: collapse; margin-bottom: 12px; }
        table.f th, table.f td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; vertical-align: top; }
        table.f th { background: #f9fafb; font-weight: 600; }
        .box { border: 1px solid #9ca3af; padding: 8px 10px; margin-top: 10px; white-space: pre-wrap; }
        .note { font-size: 11.5px; color: #4b5563; margin-top: 12px; }
        .sign { display: flex; justify-content: space-between; margin-top: 36px; gap: 20px; }
        .sign div { width: 45%; }
        .sign .line { border-top: 1px solid #111827; margin-top: 50px; padding-top: 4px; font-size: 12px; }
        .bar { text-align: center; margin-bottom: 12px; }
        .bar a, .bar button { display: inline-block; padding: 8px 18px; font-size: 14px; margin: 0 4px; cursor: pointer; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111827; text-decoration: none; }
        @media print { .no-print { display: none !important; } body { margin: 12px; } }
    </style>
</head>
<body>
    <div class="bar no-print">
        <button type="button" onclick="window.print()" id="slip_print">@lang('outside.print_slip')</button>
        <a href="javascript:history.back()">@lang('hdocs.back')</a>
    </div>

    <div class="hd">
        @if($logo)<img src="{{ $logo }}" alt="">@endif
        <div>
            <h1>{{ $business->name }}</h1>
            @if($location)<p>{{ trim(implode(', ', array_filter([$location->landmark, $location->city, $location->state]))) }}@if($location->mobile) · {{ $location->mobile }}@endif</p>@endif
        </div>
    </div>

    <div class="title">@lang('outside.slip_title')</div>
    <div class="num">{{ __('outside.slip_no') }} {{ $first->slip_no }} · {{ $first->requested_at->format('d/m/Y') }}</div>

    <table class="who">
        <tr><td><strong>@lang('outside.col_patient'):</strong> {{ optional($patient)->name }}</td>
            <td><strong>@lang('outside.sex_age'):</strong> {{ $pd && $pd->sex ? __('outside.sex_'.strtolower(substr($pd->sex, 0, 1))) : '—' }}{{ $age !== null ? ' · '.trans_choice('outside.years', $age, ['n' => $age]) : '' }}</td></tr>
        <tr><td><strong>@lang('outside.file_no'):</strong> {{ optional($pd)->file_number ?: '—' }}</td>
            <td><strong>@lang('outside.slip_to'):</strong> {{ $to ?: __('outside.slip_to_any') }}@if($partner && $partner->town) · {{ $partner->town }}@endif @if($partner && $partner->phone) · {{ $partner->phone }}@endif</td></tr>
    </table>

    @foreach(['lab', 'imaging'] as $k)
        @php($rows = $tests->where('kind', $k))
        @if($rows->isNotEmpty())
            <table class="f">
                <tr><th style="width:36px">#</th><th>{{ __('outside.slip_kind_'.$k) }}</th></tr>
                @foreach($rows->values() as $i => $row)
                    <tr><td>{{ $i + 1 }}</td><td>{{ $row->name }}</td></tr>
                @endforeach
            </table>
        @endif
    @endforeach

    @if($notes)
        <strong>@lang('outside.slip_notes')</strong>
        <div class="box">{{ $notes }}</div>
    @endif

    <p class="note">@lang('outside.slip_footer')</p>

    <div class="sign">
        <div><div class="line">{{ __('outside.slip_doctor') }}: {{ $doctor }}</div></div>
        <div><div class="line">@lang('outside.slip_stamp')</div></div>
    </div>
</body>
</html>
