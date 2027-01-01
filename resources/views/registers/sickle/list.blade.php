@extends('layouts.app')
@section('title', __('sickle.menu'))

@section('content')
@include('acts.style')
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('sickle.menu')</h1></section>
<section class="content th-page rg-page">
    @include('registers.sickle.tabs', ['on' => 'all'])
    <form method="GET" class="th-bar"><input type="search" name="q" value="{{ $f['q'] }}" class="form-control" style="max-width:260px;min-height:42px" placeholder="@lang('sickle.search')" aria-label="@lang('sickle.search')"><select name="status" class="form-control" style="width:auto;min-height:42px" aria-label="@lang('sickle.status')">@foreach (['open', 'ended', 'all'] as $s)<option value="{{ $s }}" {{ $f['status'] === $s ? 'selected' : '' }}>{{ __('sickle.st_' . $s) }}</option>@endforeach</select><button class="btn btn-default">@lang('blood.search')</button></form>
    <div class="th-card">@forelse ($list as $x)@include('acts.row', ['p' => $x->patient, 'url' => url('registers/sickle/' . $x->id), 'sub' => collect([$x->number, \App\Utils\SickleCare::typeWords($x), $x->status === 'ended' ? __('sickle.ended_on', ['date' => optional($x->ended_on)->format('d/m/Y')]) : ($x->next_on ? __('dental.next_is', ['date' => $x->next_on->format('d/m/Y')]) : null)])->filter()->implode(' · '), 'tag' => \App\Utils\Registers::dead($x->patient) ? ['', __('sickle.died')] : null, 'wa' => null, 'call' => 0])@empty<p class="mc-mute">@lang('sickle.none')</p>@endforelse</div>
    {{ $list->links() }}
</section>
@include('acts.js')
@endsection
