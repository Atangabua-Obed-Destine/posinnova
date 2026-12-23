{{-- PosInnova: the lines of a quotation, for the administrator. $q --}}
@php $names = (new \App\Utils\ModuleUtil())->availableModules(); $every = $q->interval === 'months' ? 'month' : 'year'; @endphp
<table class="sp-sum">
    @foreach ($q->lines as $l)<tr><td>{{ $l['what'] }}@if ($l['qty'] > 1) &times; {{ $l['qty'] }}@endif<small>@lang('plans.c_'.($l['every'] === 'once' ? 'once' : $every))</small></td><td>{{ $m($l['qty'] * $l['price']) }}</td></tr>@endforeach
    @if ($q->discount > 0)<tr><td>@lang('plans.c_discount')</td><td>&minus; {{ $m($q->discount) }}</td></tr>@endif
    <tr class="tot"><td>@lang('plans.c_total')</td><td>{{ $m($q->total) }}</td></tr>
</table>
<p class="sp-muted">@if ($q->renewal > 0)@lang('plans.c_then_'.$every, ['amount' => $m($q->renewal)]) @endif{{ trans_choice('plans.g_branches', $q->branches, ['n' => $q->branches]) }}, {{ trans_choice('plans.g_users', $q->users, ['n' => $q->users]) }}@if ($q->modules), {{ implode(', ', array_map(fn ($k) => $names[$k]['name'] ?? $k, (array) $q->modules)) }}@endif. @lang('plans.q_until') {{ $q->valid_until->format('d/m/Y') }}.</p>
