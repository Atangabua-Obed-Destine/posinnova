{{-- a label for each set of a load. $l, $business --}}
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>@lang('sterile.labels')</title>
    <style>
        body { font-family: Arial, sans-serif; color: #111827; margin: 14px; } .bar { margin-bottom: 14px; } .bar button, .bar a { padding: 9px 18px; font-size: 14px; border: 1px solid #9ca3af; background: #fff; border-radius: 6px; color: #111827; text-decoration: none; display: inline-block; }
        .all { display: flex; flex-wrap: wrap; gap: 4mm; } .lb { width: 70mm; min-height: 36mm; box-sizing: border-box; border: 1px dashed #6b7280; padding: 2.5mm 3mm; font-size: 10.5px; line-height: 1.35; break-inside: avoid; overflow-wrap: anywhere; }
        .lb .n { font-size: 14px; font-weight: bold; } .lb .p { font-size: 12.5px; font-weight: bold; margin: 1mm 0; } .h { font-size: 12.5px; color: #374151; max-width: 640px; }
        @@media print { .no-print { display: none !important; } body { margin: 6mm; } }
    </style>
</head>
<body>
    <div class="bar no-print"><button type="button" onclick="window.print()">@lang('medchart.paper_print')</button> <a href="{{ url('theatre/instruments') }}">@lang('medchart.paper_back')</a><p class="h">@lang('sterile.labels_h')</p></div>
    <div class="all">
        @foreach ($l->packs as $p)
            <div class="lb"><div>{{ $l->ref_no }} · {{ optional($l->machine)->name }}</div><div class="n">{{ optional($p->set)->name }}</div><div class="p">{{ __('sterile.lb_until', ['date' => $p->expires_on->format('d/m/Y')]) }}</div>
                <div>{{ __('sterile.lb_done', ['date' => $l->started_at->format('d/m/Y H:i')]) }}{{ $l->starter ? ' · ' . trim($l->starter->user_full_name) : '' }}</div>@if ($p->found !== null)<div>{{ trans_choice('sterile.n_pieces', $p->found, ['n' => $p->found]) }}{{ $p->found_note ? ' (' . $p->found_note . ')' : '' }}</div>@endif
                <div>@lang('sterile.lb_open')</div><div>{{ $business->name }}</div></div>
        @endforeach
    </div>
</body></html>
