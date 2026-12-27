@extends('layouts.app')
@section('title', __('openbills.removed_t'))

@section('content')
@php
    $u = new \App\Utils\Util(); $m = fn ($n) => $u->num_f($n, true);
    $after = function ($e) { $x = max(array_column($e->items ?: [['m' => 0]], 'm') ?: [0]); return $x >= 120 ? __('openbills.after_h', ['n' => intdiv($x, 60)]) : __('openbills.after_min', ['n' => $x]); };
    $q = fn ($n) => rtrim(rtrim(number_format((float) $n, 3, '.', ''), '0'), '.');
@endphp
<style>
    .obr-bar { display: flex; gap: 10px; flex-wrap: wrap; align-items: center; margin-bottom: 14px; }
    .obr-bar .form-control { width: auto; min-height: 42px; }
    .obr-bar label { margin: 0; }
    .obr-card { background: #fff; border: 1px solid #dde4e8; border-radius: 12px; padding: 16px; margin-bottom: 14px; }
    .obr-card h3 { margin: 0 0 8px; font-size: 16px; font-weight: 700; }
    .obr-p { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; border-bottom: 1px solid #eef2f4; }
    .obr-t { width: 100%; }
    .obr-t th { text-align: left; font-size: 13.5px; color: #4b5c67; font-weight: 600; padding: 6px 8px 6px 0; }
    .obr-t td { padding: 9px 8px 9px 0; border-top: 1px solid #eef2f4; vertical-align: top; }
    .obr-t .r { text-align: right; white-space: nowrap; }
    @media (max-width: 767px) {
        .obr-t thead { display: none; }
        .obr-t tr { display: block; padding: 10px 0; border-top: 1px solid #dde4e8; }
        .obr-t td { display: flex; justify-content: space-between; gap: 14px; border: 0; padding: 3px 0; text-align: right; }
        .obr-t td::before { content: attr(data-l); color: #4b5c67; text-align: left; flex: none; }
    }
</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('openbills.removed_t') <small>@lang('openbills.removed_h')</small></h1></section>
<section class="content" id="ob_removed">
    <form method="GET" action="{{ url('open-bills/removed') }}" class="obr-bar no-print">
        <label for="obr_f">@lang('theatre.f_from')</label><input type="date" class="form-control" name="from" id="obr_f" value="{{ $from->toDateString() }}">
        <label for="obr_t">@lang('theatre.f_to')</label><input type="date" class="form-control" name="to" id="obr_t" value="{{ $to->toDateString() }}">
        <select name="who" class="form-control" aria-label="@lang('openbills.c_who')"><option value="">@lang('openbills.everyone')</option>@foreach ($people as $id => $n)<option value="{{ $id }}" @selected($id == $who)>{{ $n }}</option>@endforeach</select>
        <button class="btn btn-primary" style="min-height:42px">@lang('theatre.f_show')</button>
    </form>
    @if ($rows->isEmpty())
        <div class="obr-card">@lang('openbills.removed_none')</div>
    @else
        <div class="obr-card"><h3>@lang('openbills.removed_who')</h3>
            @foreach ($rows->groupBy('user_id')->sortByDesc(fn ($g) => $g->sum('amount')) as $id => $g)<div class="obr-p"><span>{{ $people[$id] ?? '-' }}</span><b>{{ __('openbills.removed_sum', ['n' => $g->count(), 'total' => $m($g->sum('amount'))]) }}</b></div>@endforeach
        </div>
        <div class="obr-card">
            <table class="obr-t"><thead><tr><th>@lang('openbills.c_when')</th><th>@lang('openbills.c_bill')</th><th>@lang('openbills.c_items')</th><th>@lang('openbills.c_why')</th><th>@lang('openbills.c_who')</th><th>@lang('openbills.c_after')</th><th class="r">@lang('openbills.c_amount')</th></tr></thead><tbody>
                @foreach ($rows as $e)
                    <tr><td data-l="@lang('openbills.c_when')">{{ $e->created_at->format('d/m H:i') }}</td><td data-l="@lang('openbills.c_bill')"><span>{{ $e->bill }}<br><small>{{ $e->invoice_no }}</small></span></td>
                        <td data-l="@lang('openbills.c_items')"><span>{{ collect($e->items ?: [])->map(fn ($x) => $q($x['q']) . ' ' . $x['n'])->implode(', ') }}@if ($e->kind === 'cancel')<br><b>@lang('openbills.cancelled')</b>@endif</span></td>
                        <td data-l="@lang('openbills.c_why')">{{ $e->reason === 'other' ? $e->note : __('openbills.r_' . $e->reason) }}</td><td data-l="@lang('openbills.c_who')">{{ optional($e->user)->first_name }}</td>
                        <td data-l="@lang('openbills.c_after')">{{ $after($e) }}</td><td data-l="@lang('openbills.c_amount')" class="r"><b>{{ $m($e->amount) }}</b></td></tr>
                @endforeach</tbody></table>
        </div>
    @endif
</section>
@endsection
