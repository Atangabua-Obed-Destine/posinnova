@extends('layouts.app')
@section('title', __('wardstock.requests_title'))

@section('content')
@include('ward_stock.partials.style')
@php $S = \App\Utils\WardStock::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('wardstock.requests_title') <small>@lang('wardstock.requests_sub')</small></h1></section>
<section class="content ws-wrap" id="ws_requests">
    <div class="ws-tools"><a href="{{ url('ward-stock') }}" class="btn btn-default"><i class="fas fa-box-open" aria-hidden="true"></i> @lang('wardstock.title')</a>
        @if ($S::mayManage() || auth()->user()->can('hospital_report.ward'))<a href="{{ url('ward-stock/report') }}" class="btn btn-default"><i class="fas fa-chart-bar" aria-hidden="true"></i> @lang('wardstock.b_report')</a>@endif</div>
    <div class="ws-box wait">
        @forelse ($open as $r)
            <div class="ws-req">
                <div><b>{{ optional($r->ward)->name }}</b> · {{ $r->ref_no }}
                    @if ($r->urgent)<span class="ws-st urgent">@lang('wardstock.urgent')</span>@endif
                    <span class="ws-st {{ $r->status }}">{{ $r->kind === 'back' ? __('wardstock.back_waiting_title') : __('wardstock.st_' . $r->status) }}</span>
                    <br><small class="ws-mute">{{ $r->lines->map(fn ($l) => $S::qty($r->status === 'issued' ? $l->issued_qty : $l->asked_qty) . ' × ' . $S::name($l->variation_id))->implode(', ') }}</small>
                    <br><small class="ws-mute">{{ __($r->kind === 'back' ? 'wardstock.sent_by' : 'wardstock.asked_by', ['name' => trim(optional($r->askedBy)->user_full_name), 'time' => $r->asked_at->format($r->asked_at->isToday() ? 'H:i' : 'd/m H:i')]) }}@if ($r->note) · “{{ $r->note }}”@endif</small></div>
                <a href="{{ url('ward-stock/requests/' . $r->id) }}" class="btn btn-primary">{{ $r->status === 'sent' && $S::mayIssue() ? ($r->kind === 'back' ? __('wardstock.take_back') : __('wardstock.give')) : __('wardstock.open') }}</a>
            </div>
        @empty
            <p class="ws-mute" style="margin:0">@lang('wardstock.no_requests')</p>
        @endforelse
    </div>
    @if ($recent->isNotEmpty())
        <h4>@lang('wardstock.recent')</h4>
        <table class="table table-bordered ws-t stack">
            <tbody>
            @foreach ($recent as $r)
                <tr><td class="nm"><a href="{{ url('ward-stock/requests/' . $r->id) }}">{{ $r->ref_no }}</a> · {{ optional($r->ward)->name }}</td>
                    <td data-l=""><span class="ws-st {{ $r->status }}">{{ __('wardstock.st_' . $r->status) }}</span></td>
                    <td data-l="">{{ $r->lines->count() }} · {{ $r->updated_at->format('d/m H:i') }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
</section>
@endsection
