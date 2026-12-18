@extends('layouts.app')
@section('title', __($r->kind === 'back' ? 'wardstock.back_title' : 'wardstock.req_title', ['ref' => $r->ref_no]))

@section('content')
@include('medicine_chart.partials.style')
@include('ward_stock.partials.style')
@php
    $S = \App\Utils\WardStock::class;
    $may_issue = $S::mayIssue(); $may_use = $S::mayUse();
    $when = fn ($t) => $t ? $t->format($t->isToday() ? 'H:i' : 'd/m/Y H:i') : '';
    $today = today()->toDateString();
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __($r->kind === 'back' ? 'wardstock.back_title' : 'wardstock.req_title', ['ref' => $r->ref_no]) }} <small>{{ optional($r->ward)->name }}</small></h1></section>
<section class="content ws-wrap" id="ws_request">
    <div class="ws-tools">
        @if ($may_issue)<a href="{{ url('ward-stock/requests') }}" class="btn btn-default"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('wardstock.requests_title')</a>@endif
        <a href="{{ url('ward-stock?ward=' . $r->ward_id) }}" class="btn btn-default"><i class="fas fa-box-open" aria-hidden="true"></i> {{ optional($r->ward)->name }}</a>
        <a href="{{ url('ward-stock/requests/' . $r->id . '/print') }}" target="_blank" class="btn btn-default"><i class="fas fa-print" aria-hidden="true"></i> @lang('wardstock.voucher')</a>
    </div>
    <div class="ws-box">
        <p style="margin:0"><span class="ws-st {{ $r->status }}">{{ __('wardstock.st_' . $r->status) }}</span> @if ($r->urgent)<span class="ws-st urgent">@lang('wardstock.urgent')</span>@endif</p>
        <p style="margin:6px 0 0">{{ __($r->kind === 'back' ? 'wardstock.sent_by' : 'wardstock.asked_by', ['name' => trim(optional($r->askedBy)->user_full_name), 'time' => $when($r->asked_at)]) }}@if ($r->note) · “{{ $r->note }}”@endif</p>
        @if ($r->issued_at)<p style="margin:2px 0 0">{{ __('wardstock.given_by', ['name' => trim(optional($r->issuedBy)->user_full_name), 'time' => $when($r->issued_at)]) }} · {{ optional($r->location)->name }}@if ($r->issue_note) · “{{ $r->issue_note }}”@endif @if ($r->transaction_id) · {{ __('wardstock.issued_dept', ['ref' => $r->ref_no]) }}@endif</p>@endif
        @if ($r->received_at)<p style="margin:2px 0 0">@lang('wardstock.col_received'): {{ trim(optional($r->receivedBy)->user_full_name) }}, {{ $when($r->received_at) }}@if ($r->receive_note) · “{{ $r->receive_note }}”@endif</p>@endif
        @if ($r->status === 'cancelled')<p class="ws-red" style="margin:4px 0 0">@lang('wardstock.st_cancelled'): {{ $r->cancel_why }}</p>@endif
    </div>

    @if ($r->kind === 'ask' && $r->status === 'sent' && $may_issue)
        {{-- the pharmacy gives --}}
        <form method="POST" action="{{ url('ward-stock/requests/' . $r->id . '/issue') }}" id="ws_issue" class="ws-box">@csrf
            <p class="ws-mute">@lang('wardstock.give_help')</p>
            <div class="form-group" style="max-width:420px"><label for="ws_loc">@lang('wardstock.from_pharmacy')</label>
                <select class="form-control" id="ws_loc" name="location_id" onchange="location.href='{{ url('ward-stock/requests/' . $r->id) }}?location_id=' + this.value">@foreach ($locations as $id => $n)<option value="{{ $id }}" {{ (int) $loc === (int) $id ? 'selected' : '' }}>{{ $n }}</option>@endforeach</select></div>
            <table class="table table-bordered ws-t stack">
                <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_asked')</th><th class="num">@lang('wardstock.col_pharmacy_has')</th><th class="num">@lang('wardstock.give')</th></tr></thead>
                <tbody>
                @foreach ($r->lines as $l)
                    @php $h = $has[$l->id] ?? 0; $def = max(0, min((float) $l->asked_qty, floor($h))); @endphp
                    <tr><td class="nm">{{ $S::name($l->variation) }} <small class="ws-mute">{{ $S::unit($l->variation) }}</small></td>
                        <td class="num" data-l="@lang('wardstock.col_asked')">{{ $S::qty($l->asked_qty) }}</td>
                        <td class="num {{ $h < $l->asked_qty ? 'ws-red' : '' }}" data-l="@lang('wardstock.col_pharmacy_has')"><b>{{ $S::qty($h) }}</b></td>
                        <td class="num" data-l="@lang('wardstock.give')"><input type="number" inputmode="decimal" min="0" step="any" max="{{ max(0, $h) }}" class="form-control ws-qty" style="display:inline-block" name="qty[{{ $l->id }}]" value="{{ old('qty.' . $l->id, $S::qty($def)) }}" aria-label="{{ $S::name($l->variation) }}"></td></tr>
                @endforeach
                </tbody>
            </table>
            <div class="form-group"><label for="ws_inote">@lang('wardstock.note')</label><input type="text" class="form-control" id="ws_inote" name="note" maxlength="500" value="{{ old('note') }}"></div>
            <button type="submit" class="btn btn-primary" style="min-height:46px;min-width:180px" id="ws_give"><i class="fas fa-check" aria-hidden="true"></i> @lang('wardstock.give')</button>
        </form>
    @elseif ($r->kind === 'back' && $r->status === 'sent' && $may_issue)
        {{-- the pharmacy takes back --}}
        <form method="POST" action="{{ url('ward-stock/requests/' . $r->id . '/take-back') }}" id="ws_take_back" class="ws-box">@csrf
            <p class="ws-mute">@lang('wardstock.take_back_help')</p>
            <div class="form-group" style="max-width:420px"><label for="ws_loc">@lang('wardstock.from_pharmacy')</label>
                <select class="form-control" id="ws_loc" name="location_id">@foreach ($locations as $id => $n)<option value="{{ $id }}" {{ (int) $loc === (int) $id ? 'selected' : '' }}>{{ $n }}</option>@endforeach</select></div>
            <table class="table table-bordered ws-t stack">
                <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_sent')</th><th class="num">@lang('wardstock.col_received')</th><th>@lang('wardstock.col_to')</th></tr></thead>
                <tbody>
                @foreach ($r->lines as $l)
                    @php $past = collect((array) $l->batches)->contains(fn ($b) => $b[0] && $b[0] < $today); @endphp
                    <tr><td class="nm">{{ $S::name($l->variation) }}<br><small class="ws-mute">{{ collect((array) $l->batches)->map(fn ($b) => ($b[0] ? \Carbon\Carbon::parse($b[0])->format('d/m/Y') : '—') . ' (' . $S::qty($b[1]) . ')')->implode(', ') }}</small></td>
                        <td class="num" data-l="@lang('wardstock.col_sent')">{{ $S::qty($l->issued_qty) }}</td>
                        <td class="num" data-l="@lang('wardstock.col_received')"><input type="number" inputmode="decimal" min="0" step="any" max="{{ (float) $l->issued_qty }}" class="form-control ws-qty" style="display:inline-block" name="l[{{ $l->id }}][qty]" value="{{ old('l.' . $l->id . '.qty', $S::qty($l->issued_qty)) }}" aria-label="{{ $S::name($l->variation) }}"></td>
                        <td data-l="@lang('wardstock.col_to')">
                            @if ($past)<input type="hidden" name="l[{{ $l->id }}][to]" value="destroy"><span class="ws-st exp">@lang('wardstock.expired_destroy')</span>
                            @else<div class="mc-ch" style="margin:0"><label><input type="radio" name="l[{{ $l->id }}][to]" value="shelf" {{ old('l.' . $l->id . '.to', $r->note && str_starts_with($r->note, __('wardstock.why_damaged')) ? 'destroy' : 'shelf') === 'shelf' ? 'checked' : '' }}> @lang('wardstock.to_shelf')</label><label><input type="radio" name="l[{{ $l->id }}][to]" value="destroy" {{ old('l.' . $l->id . '.to', $r->note && str_starts_with($r->note, __('wardstock.why_damaged')) ? 'destroy' : 'shelf') === 'destroy' ? 'checked' : '' }}> @lang('wardstock.to_destroy')</label></div>@endif
                        </td></tr>
                @endforeach
                </tbody>
            </table>
            <div class="form-group"><label for="ws_tnote">@lang('wardstock.what_happened')</label><input type="text" class="form-control" id="ws_tnote" name="note" maxlength="500" value="{{ old('note') }}"></div>
            <button type="submit" class="btn btn-primary" style="min-height:46px;min-width:180px"><i class="fas fa-check" aria-hidden="true"></i> @lang('wardstock.take_back')</button>
        </form>
    @elseif ($r->kind === 'ask' && $r->status === 'issued' && $may_use)
        {{-- the ward confirms --}}
        <form method="POST" action="{{ url('ward-stock/requests/' . $r->id . '/receive') }}" class="ws-box arrived">@csrf
            <h4>@lang('wardstock.arrived_title')</h4><p class="ws-mute">@lang('wardstock.receive_help')</p>
            <table class="table table-bordered ws-t stack">
                <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_given')</th><th class="num">@lang('wardstock.col_received')</th></tr></thead>
                <tbody>
                @foreach ($r->lines->where('issued_qty', '>', 0) as $l)
                    <tr><td class="nm">{{ $S::name($l->variation) }}</td><td class="num" data-l="@lang('wardstock.col_given')">{{ $S::qty($l->issued_qty) }}</td>
                        <td class="num" data-l="@lang('wardstock.col_received')"><input type="number" inputmode="decimal" min="0" step="any" max="{{ (float) $l->issued_qty }}" class="form-control ws-qty" style="display:inline-block" name="qty[{{ $l->id }}]" value="{{ old('qty.' . $l->id, $S::qty($l->issued_qty)) }}" aria-label="{{ $S::name($l->variation) }}"></td></tr>
                @endforeach
                </tbody>
            </table>
            <div class="form-group"><label for="ws_rnote">@lang('wardstock.what_happened')</label><input type="text" class="form-control" id="ws_rnote" name="note" maxlength="500" value="{{ old('note') }}"></div>
            <button type="submit" class="btn btn-primary" style="min-height:46px"><i class="fas fa-check" aria-hidden="true"></i> @lang('wardstock.confirm')</button>
        </form>
    @else
        <table class="table table-bordered ws-t stack">
            <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">{{ $r->kind === 'back' ? __('wardstock.col_sent') : __('wardstock.col_asked') }}</th>@if ($r->kind === 'ask')<th class="num">@lang('wardstock.col_given')</th>@endif<th class="num">@lang('wardstock.col_received')</th>@if ($r->kind === 'back')<th>@lang('wardstock.col_to')</th>@endif</tr></thead>
            <tbody>
            @foreach ($r->lines as $l)
                <tr><td class="nm">{{ $S::name($l->variation) }}</td>
                    <td class="num" data-l="@lang('wardstock.col_asked')">{{ $S::qty($l->asked_qty) }}</td>
                    @if ($r->kind === 'ask')<td class="num" data-l="@lang('wardstock.col_given')">{{ $l->issued_qty !== null ? $S::qty($l->issued_qty) : '—' }}</td>@endif
                    <td class="num {{ $l->received_qty !== null && $l->received_qty < $l->issued_qty ? 'ws-red' : '' }}" data-l="@lang('wardstock.col_received')">{{ $l->received_qty !== null ? $S::qty($l->received_qty) : '—' }}</td>
                    @if ($r->kind === 'back')<td data-l="@lang('wardstock.col_to')">{{ $l->back_to ? __('wardstock.to_' . $l->back_to) : '' }}</td>@endif</tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($r->status === 'sent' && ($may_issue || $may_use))
        <form method="POST" action="{{ url('ward-stock/requests/' . $r->id . '/cancel') }}" class="ws-box" id="ws_refuse" style="max-width:560px">@csrf
            <label for="ws_why" style="font-weight:700">{{ $may_issue && $r->kind === 'ask' ? __('wardstock.why_refused') : __('wardstock.why_call_off') }}</label>
            <div class="mc-bar" style="margin:4px 0 0"><input type="text" class="form-control" id="ws_why" name="why" maxlength="300" style="flex:1 1 260px" value="{{ old('why') }}">
                <button type="submit" class="btn btn-danger">{{ $may_issue && $r->kind === 'ask' ? __('wardstock.refuse') : __('wardstock.call_off') }}</button></div>
        </form>
    @endif
</section>
@endsection
