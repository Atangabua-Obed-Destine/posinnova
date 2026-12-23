{{-- PosInnova: the quotation on paper (mPDF: tables, simple css) --}}
@php
    $m = fn ($n) => \App\Utils\SubscriptionPay::money($n);
    $d = fn ($x) => $x->format('d/m/Y');
    $every = $q->interval === 'months' ? 'month' : 'year';
    $names = (new \App\Utils\ModuleUtil())->availableModules();
@endphp
<style>
    body { font-family: dejavusans, sans-serif; font-size: 10pt; color: #0b1a2e; } table { width: 100%; border-collapse: collapse; } td, th { vertical-align: top; }
    .g { color: #4a5a70; font-size: 9pt; } .bill td { padding: 7px 0; border-bottom: 1px solid #e3e8ef; } .bill .sec td { font-weight: bold; padding-top: 13px; border-bottom: 1px solid #aab6c6; } .r { text-align: right; } .tot td { font-size: 13pt; font-weight: bold; border: 0; padding-top: 11px; }
    h2 { font-size: 11pt; margin: 18px 0 5px; } .box { background-color: #f3f5f9; padding: 9px 11px; }
</style>
<table><tr>
    <td style="width:58%"><b style="font-size:14pt">{{ $seller['name'] }}</b><br><span class="g">{{ $seller['address'] ?: config('constants.innova_address') }}<br>{{ $seller['phone'] }}<br>{{ $seller['email'] }}</span></td>
    <td class="r"><span style="font-size:17pt">@lang('plans.quotation')</span><br><b>{{ $q->number }}</b><br><span class="g">@lang('plans.q_date'): {{ $d($q->sent_at ?: $q->created_at) }}<br>@lang('plans.q_until'): {{ $d($q->valid_until) }}</span></td>
</tr></table>
<div style="border-top:3px solid #e8b54a;margin:13px 0"></div>
<p><span class="g">@lang('plans.q_for')</span><br><b style="font-size:12pt">{{ $r->name }}</b><br>{{ $r->person }}, {{ $r->phone }}@if ($r->city)<br>{{ $r->city }}@endif</p>

<h2>Business Plus</h2>
<table class="bill">
    @foreach (['once' => __('plans.c_once'), 'period' => __('plans.c_'.$every)] as $kind => $title)
        @php $some = array_filter($q->lines, fn ($l) => $l['every'] === $kind); @endphp
        @if ($some)
            <tr class="sec"><td>{{ $title }}</td><td class="r">{{ $m($sums[$kind]) }}</td></tr>
            @foreach ($some as $l)<tr><td>{{ $l['what'] }}@if ($l['qty'] > 1) <span class="g">({{ $l['qty'] }} × {{ $m($l['price']) }})</span>@endif</td><td class="r">{{ $l['price'] > 0 ? $m($l['qty'] * $l['price']) : __('plans.c_included') }}</td></tr>@endforeach
        @endif
    @endforeach
    @if ($sums['discount'] > 0)<tr><td>@lang('plans.c_discount')</td><td class="r">- {{ $m($sums['discount']) }}</td></tr>@endif
    <tr class="tot"><td>@lang('plans.c_total')</td><td class="r">{{ $m($q->total) }}</td></tr>
</table>
@if ($q->renewal > 0 || $q->first_payment !== null)<div class="box" style="margin-top:10px">
    @if ($q->renewal > 0)@lang('plans.c_then_'.$every, ['amount' => $m($q->renewal)])<br>@endif
    @if ($q->first_payment !== null)@lang('plans.c_first', ['amount' => $m($q->first_payment), 'rest' => $m($q->total - $q->first_payment)])@endif
</div>@endif

<h2>@lang('plans.q_gets')</h2>
<p>{{ trans_choice('plans.g_branches', $q->branches, ['n' => $q->branches]) }}, {{ trans_choice('plans.g_users', $q->users, ['n' => $q->users]) }}. @lang('plans.g_lite')@if ($q->modules), {{ implode(', ', array_map(fn ($k) => $names[$k]['name'] ?? $k, (array) $q->modules)) }}@endif.</p>
@if ($q->note)<p>{!! nl2br(e($q->note)) !!}</p>@endif

@if ($q->status === 'accepted')<div class="box" style="margin-top:14px"><b>@lang('plans.p_yes', ['name' => $q->answered_by, 'date' => $d($q->answered_at)])</b></div>
@else
    <h2>@lang('plans.a_t')</h2><p>@lang('plans.pdf_how')<br><a href="{{ $q->url() }}">{{ $q->url() }}</a></p>
    <table style="margin-top:26px"><tr><td style="width:55%">@lang('plans.pdf_name'): ______________________</td><td>@lang('plans.pdf_sign'): ______________________</td></tr></table>
@endif
