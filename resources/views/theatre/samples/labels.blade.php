{{-- a label for each pot. $b, $list, $business --}}
@php $pd = optional($b->patient)->patientDetails; @endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@lang('tissue.labels')</title>
    <style>
        body { font-family: Arial, sans-serif; color: #111827; margin: 14px; } .bar { margin-bottom: 14px; } .bar button, .bar a { padding: 9px 18px; font-size: 14px; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111827; text-decoration: none; display: inline-block; }
        .all { display: flex; flex-wrap: wrap; gap: 4mm; } .lb { width: 70mm; min-height: 40mm; box-sizing: border-box; border: 1px dashed #6b7280; padding: 2.5mm 3mm; font-size: 10.5px; line-height: 1.3; break-inside: avoid; overflow-wrap: anywhere; }
        .lb .n { font-size: 13.5px; font-weight: bold; } .lb .p { font-size: 12.5px; font-weight: bold; margin: 1mm 0; } .lb .t { display: flex; justify-content: space-between; gap: 6px; font-weight: bold; } .h { font-size: 12.5px; color: #374151; max-width: 640px; }
        @@media print { .no-print { display: none !important; } body { margin: 6mm; } }
    </style>
</head>
<body>
    <div class="bar no-print"><button type="button" onclick="window.print()">@lang('medchart.paper_print')</button> <a href="{{ url('theatre/' . $b->id) }}#th_samples">@lang('medchart.paper_back')</a><p class="h">@lang('tissue.labels_h')</p></div>
    <div class="all">
        @foreach ($list as $s)@for ($i = 1; $i <= $s->pots; $i++)
            <div class="lb"><div class="t"><span>{{ $s->ref_no }}</span><span>{{ $s->pots > 1 ? __('tissue.pot_of', ['i' => $i, 'n' => $s->pots]) : '' }}</span></div>
                <div class="n">{{ optional($b->patient)->name }}</div><div>{{ collect([optional($pd)->file_number, optional($pd)->sex, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null])->filter()->implode(' · ') }}</div>
                <div class="p">{{ $s->piece }}</div><div>{{ __('tissue.x_' . $s->exam) }} · {{ __('tissue.k_' . $s->kept_in) }}</div>
                <div>{{ $s->taken_at->format('d/m/Y H:i') }}{{ $s->doctor ? ' · ' . trim($s->doctor->user_full_name) : '' }}</div><div>{{ $business->name }}</div></div>
        @endfor @endforeach
    </div>
</body></html>
