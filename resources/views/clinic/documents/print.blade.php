@php
    use App\Utils\ClinicDocuments as Docs;
    $d = $doc->fields;
    $t = $doc->type;
    $patient = $doc->patient;
    $issuer = optional($doc->issuer)->user_full_name;
    $logo = ! empty($business->logo) ? asset('uploads/business_logos/' . $business->logo) : null;
    $city = optional($location)->city ?: optional($location)->name;
    $v = fn ($k) => Docs::show($t, $k, $d[$k] ?? null);
    $row = function ($k) use ($v) {
        $val = $v($k);
        return $val === '' ? '' : '<tr><th>' . e(__('hdocs.f_' . $k)) . '</th><td>' . nl2br(e($val)) . '</td></tr>';
    };
    $age = $pd && $pd->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $doc->number }} · {{ __('hdocs.t_' . $t) }}</title>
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
        table.f { width: 100%; border-collapse: collapse; }
        table.f th, table.f td { border: 1px solid #d1d5db; padding: 6px 8px; text-align: left; vertical-align: top; }
        table.f th { width: 38%; background: #f9fafb; font-weight: 600; }
        .sent { font-size: 14px; line-height: 1.6; margin: 10px 0; }
        .box { border: 2px solid #111827; padding: 8px 10px; margin-top: 12px; }
        .box h3 { margin: 0 0 6px; font-size: 13px; }
        .note { font-size: 11.5px; color: #4b5563; margin-top: 10px; }
        .sign { display: flex; justify-content: space-between; margin-top: 36px; gap: 20px; }
        .sign div { width: 45%; }
        .sign .line { border-top: 1px solid #111827; margin-top: 50px; padding-top: 4px; font-size: 12px; }
        .void { border: 3px solid #b42318; color: #b42318; font-size: 22px; font-weight: bold; text-align: center; padding: 8px; margin: 10px 0; transform: rotate(-2deg); }
        .bar { text-align: center; margin-bottom: 12px; }
        .bar a, .bar button { display: inline-block; padding: 8px 18px; font-size: 14px; margin: 0 4px; cursor: pointer; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111827; text-decoration: none; }
        @media print { .no-print { display: none !important; } body { margin: 12px; } }
    </style>
</head>
<body>
    <div class="bar no-print">
        @if(! $doc->voided_at)<a href="{{ action([\App\Http\Controllers\ClinicDocumentController::class, 'show'], [$doc->id]) }}?print=1" id="doc_print">@lang('hdocs.print')</a>@endif
        <a href="javascript:history.back()">@lang('hdocs.back')</a>
        <small style="color:#6b7280">{{ __('hdocs.copies', ['n' => $doc->prints]) }}</small>
        @if(in_array($t, ['injury_certificate', 'healing_certificate'], true))<br><small><a href="?lang=en" style="border:0;padding:0">English</a> · <a href="?lang=fr" style="border:0;padding:0">Français</a></small>@endif
    </div>
    @if(! $doc->voided_at && auth()->user()->can('clinic_document.void'))
        <details class="no-print" style="max-width:520px;margin:0 auto 12px">
            <summary style="cursor:pointer;color:#b42318">@lang('hdocs.void')</summary>
            <form method="POST" action="{{ action([\App\Http\Controllers\ClinicDocumentController::class, 'void'], [$doc->id]) }}" style="margin-top:8px">
                @csrf
                <label for="void_reason">@lang('hdocs.void_reason')</label>
                <input type="text" id="void_reason" name="reason" maxlength="250" required style="width:100%;padding:8px;margin:4px 0 8px">
                <button type="submit" style="padding:8px 16px;border:1px solid #b42318;color:#b42318;background:#fff;border-radius:6px">@lang('hdocs.void')</button>
            </form>
        </details>
    @endif
    @if(session('status'))<div class="no-print" style="text-align:center;margin-bottom:8px;color:{{ session('status')['success'] ? '#067647' : '#b42318' }}">{{ session('status')['msg'] }}</div>@endif

    <div class="hd">
        @if($logo)<img src="{{ $logo }}" alt="">@endif
        <div>
            <h1>{{ $business->name }}</h1>
            @if($location)<p>{{ trim(implode(', ', array_filter([$location->landmark, $location->city, $location->state]))) }}@if($location->mobile) · {{ $location->mobile }}@endif</p>@endif
        </div>
    </div>

    <div class="title">{{ __('hdocs.h_' . $t) }}</div>
    <div class="num">{{ __('hdocs.number') }} {{ $doc->number }}</div>

    @if($doc->voided_at)
        <div class="void">{{ __('hdocs.voided') }}</div>
        <p style="text-align:center;color:#b42318">{{ __('hdocs.voided_on', ['date' => $doc->voided_at->format('d/m/Y H:i'), 'by' => optional(\App\User::find($doc->voided_by))->user_full_name, 'reason' => $doc->void_reason]) }}</p>
    @endif

    @if(! in_array($t, ['birth_declaration', 'death_certificate', 'injury_certificate', 'healing_certificate'], true))
        <table class="who">
            <tr>
                <td><b>{{ __('hdocs.patient') }}:</b> {{ $patient->name }}</td>
                <td>@if($pd && $pd->file_number)<b>{{ __('hdocs.file_no') }}:</b> {{ $pd->file_number }}@endif</td>
                <td>@if($age !== null)<b>{{ __('hdocs.age_years', ['n' => $age]) }}</b>@endif @if($pd && $pd->sex) · {{ __('emergency.sex_' . ($pd->sex === 'Other' ? 'U' : $pd->sex)) }}@endif</td>
            </tr>
        </table>
    @endif

    @switch($t)
        @case('medical_certificate')
            <p class="sent">{{ __('hdocs.mc_sentence', ['doctor' => $issuer, 'name' => $patient->name, 'date' => $v('examined_on')]) }}</p>
            <table class="f">{!! $row('findings') !!}{!! $row('conclusion') !!}{!! ($d['fitness'] ?? 'none') !== 'none' ? $row('fitness') : '' !!}{!! $row('restriction') !!}{!! $row('purpose') !!}</table>
            @break
        @case('sick_leave')
            <p class="sent">{{ __('hdocs.sl_sentence', ['doctor' => $issuer, 'name' => $patient->name, 'days' => $d['days'] ?? '', 'from' => $v('from'), 'to' => \Carbon::parse($d['to'])->format('d/m/Y'), 'resume' => \Carbon::parse($d['resume'])->format('d/m/Y')]) }}</p>
            @if(! empty($d['show_reason']) && ! empty($d['reason']))<table class="f">{!! $row('reason') !!}</table>@endif
            @break
        @case('referral')
            <table class="f">
                {!! $row('to_facility') !!}{!! $row('to_department') !!}{!! $row('urgency') !!}{!! $row('ref_reason') !!}{!! $row('history') !!}
                {!! $row('ref_findings') !!}{!! $row('investigations') !!}{!! $row('treatment') !!}{!! $row('vitals') !!}{!! $row('transport') !!}{!! $row('accompanied') !!}
            </table>
            @if(\App\Utils\HospitalReferrals::ready() && ($sr = \App\HospitalReferral::where('document_id', $doc->id)->whereNull('cancelled_at')->with(['appointment', 'doctor'])->first()))
                @php $sr_when = \App\Utils\HospitalReferrals::whenWords($sr); @endphp
                <div class="box" style="overflow:hidden">
                    @if($sr->token)<img alt="{{ __('refer.paper_scan') }}" style="float:right;width:92px;height:92px;margin-left:10px" src="data:image/png;base64,{{ DNS2D::getBarcodePNG(\App\Utils\HospitalReferrals::url($sr), 'QRCODE', 4, 4) }}">@endif
                    @if($sr_when)<h3>{{ __('refer.paper_time') }} {{ $sr_when }}@if($sr->doctor) · {{ trim($sr->doctor->user_full_name) }}@endif</h3>@endif
                    <div>{{ $sr->to_name }}@if($sr->to_phone) · &#9742; {{ $sr->to_phone }}@endif</div>
                    @if($sr->token)<div style="margin-top:6px">{{ __('refer.paper_code') }} <b style="font-size:16px;letter-spacing:.1em">{{ $sr->code }}</b><br><small>{{ __('refer.paper_scan') }}</small></div>@endif
                </div>
            @endif
            @break
        @case('counter_referral')
            <table class="f">{!! $row('from_facility') !!}{!! $row('date_seen') !!}{!! $row('cr_diagnosis') !!}{!! $row('cr_treatment') !!}{!! $row('recommendations') !!}{!! $row('follow_up') !!}</table>
            @break
        @case('birth_declaration')
            <table class="f">
                {!! $row('child_name') !!}{!! $row('child_sex') !!}{!! $row('birth_at') !!}{!! $row('birth_place') !!}{!! $row('birth_weight') !!}{!! $row('multiple') !!}
            </table>
            <br>
            <table class="f">
                {!! $row('mother_name') !!}{!! $row('mother_born') !!}{!! $row('mother_job') !!}{!! $row('mother_home') !!}{!! $row('mother_nation') !!}{!! $row('mother_id') !!}
            </table>
            @if(! empty($d['father_name']))
                <br>
                <table class="f">
                    {!! $row('father_name') !!}{!! $row('father_born') !!}{!! $row('father_job') !!}{!! $row('father_home') !!}{!! $row('father_nation') !!}{!! $row('father_id') !!}
                </table>
            @endif
            <br>
            <table class="f">{!! $row('attendant') !!}{!! $row('attendant_role') !!}{!! $row('declarant') !!}{!! $row('declarant_rel') !!}</table>
            <p class="note">{{ __('hdocs.birth_note') }}</p>
            @break
        @case('death_certificate')
            <table class="f">
                {!! $row('deceased') !!}{!! $row('sex') !!}{!! $row('born_age') !!}{!! $row('home') !!}{!! $row('death_at') !!}{!! $row('death_place') !!}
            </table>
            <div class="box">
                <h3>{{ __('hdocs.death_note') }}</h3>
                <table class="f">
                    {!! $row('cause_a') !!}{!! $row('cause_b') !!}{!! $row('cause_c') !!}{!! $row('cause_other') !!}{!! $row('manner') !!}
                    {!! ($d['pregnancy'] ?? 'na') !== 'na' ? $row('pregnancy') : '' !!}{!! $row('autopsy') !!}
                </table>
            </div>
            @break
        @case('injury_certificate')
        @case('healing_certificate')
            @include('registers.injury.paper_body')
            @break
    @endswitch

    <p class="sent" style="margin-top:16px">{{ __('hdocs.certify') }}</p>
    <div class="sign">
        <div><div class="line">{{ __('hdocs.done_at', ['place' => $city ?: $business->name, 'date' => optional($doc->issued_at)->format('d/m/Y')]) }}</div></div>
        <div><div class="line">{{ implode(', ', array_filter([$issuer, $d['doctor_title'] ?? null, ! empty($d['doctor_no']) ? __('reg.order_no', ['no' => $d['doctor_no']]) : null])) }} · {{ __('hdocs.signature') }} / {{ __('hdocs.stamp') }}</div></div>
    </div>
    <script>
        // opened as a printed copy (counted): print it
        if (/[?&]print=1/.test(location.search)) { window.addEventListener('load', function () { setTimeout(function () { window.print(); }, 200); }); }
    </script>
</body>
</html>
