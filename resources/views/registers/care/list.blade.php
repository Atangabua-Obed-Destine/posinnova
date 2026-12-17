@extends('layouts.app')
@section('title', __('reg.pg_' . $program))

@section('content')
@include('theatre.partials.style')
@php $R = \App\Utils\Registers::class; $F = \App\Utils\CareFollow::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('reg.pg_' . $program) }} <small>@lang('reg.tab_people')</small></h1></section>
<section class="content th-page">
    @include('registers.care.tabs', ['on' => 'all'])
    <form method="GET" class="th-bar no-print"><input type="search" name="q" value="{{ $f['q'] ?? '' }}" class="form-control" style="width:260px;max-width:100%;min-height:42px" placeholder="@lang('reg.find_person')" aria-label="@lang('reg.find_person')">
        <select name="status" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('reg.state')">@foreach (array_merge(['open'], $F::ENDS[$program], ['all', 'void']) as $k)<option value="{{ $k }}" {{ $f['status'] === $k ? 'selected' : '' }}>{{ __($k === 'all' ? 'reg.all' : ($k === 'void' ? 'reg.voided' : 'reg.end_' . $k)) }}</option>@endforeach</select>
        <input type="date" name="from" value="{{ $f['from'] ?? '' }}" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('reg.f_entered_on') ≥"><input type="date" name="to" value="{{ $f['to'] ?? '' }}" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('reg.f_entered_on') ≤"><button class="btn btn-default">@lang('blood.search')</button></form>
    <div class="th-card rg-tbl"><table class="th-tbl"><thead><tr><th>@lang('reg.number')</th><th>@lang('reg.person')</th><th>@lang('reg.f_entered_on')</th><th>@lang('reg.f_treatment_on')</th><th>@lang('reg.f_next_on')</th><th>@lang('reg.state')</th></tr></thead><tbody>
        @forelse ($list as $c)<tr><td><a href="{{ url('registers/' . $program . '/' . $c->id) }}"><b>{{ $c->number }}</b></a></td><td>{{ optional($c->patient)->name }}<div class="mc-mute">{{ $R::line($c->patient, false) }}{{ $c->mother ? ' · ' . __('reg.mother') . ': ' . $c->mother->name : '' }}</div></td><td>{{ $c->entered_on->format('d/m/Y') }}</td><td>{{ optional($c->treatment_on)->format('d/m/Y') }}<div class="mc-mute">{{ $c->regimen }}</div></td>
            <td class="{{ $c->next_on && $c->next_on->lt(today()) ? 'mc-red' : '' }}">{{ optional($c->next_on)->format('d/m/Y') }}</td><td>{{ $c->voided_at ? __('reg.voided') : __('reg.end_' . $c->status) }}{{ $c->ended_on ? ' · ' . $c->ended_on->format('d/m/Y') : '' }}</td></tr>
        @empty<tr><td colspan="6" class="text-center" style="padding:24px"><b>@lang('reg.nothing')</b></td></tr>@endforelse
    </tbody></table></div>{{ $list->links() }}
</section>
@include('registers.partials.js')
@endsection
