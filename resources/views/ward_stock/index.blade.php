@extends('layouts.app')
@section('title', __('wardstock.title'))

@section('content')
@include('medicine_chart.partials.style')
@include('ward_stock.partials.style')
@php
    $S = \App\Utils\WardStock::class;
    $may_use = $S::mayUse(); $may_issue = $S::mayIssue(); $may_manage = $S::mayManage();
    $bid = session('user.business_id');
    $sym = session('currency.symbol');
    $money = fn ($n) => number_format(round((float) $n), 0, '.', ',') . ' ' . $sym;
@endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('wardstock.title') <small>@lang('wardstock.sub')</small></h1></section>
<section class="content ws-wrap" id="ws_page">
    @if (\App\Utils\MedicineChart::ready() && \App\Utils\MedicineChart::maySee())
        @include('medicine_chart.partials.tabs', ['on' => 'wardstock'])
    @else
        <form method="GET" action="{{ url('ward-stock') }}" class="mc-bar no-print">
            <select name="ward" class="form-control" id="mc_ward" aria-label="@lang('wardstock.choose_ward')" onchange="this.form.submit()">
                <option value="0">@lang('wardstock.all_wards')</option>
                @foreach ($wards as $id => $n)@if ($id)<option value="{{ $id }}" {{ (int) $ward_id === (int) $id ? 'selected' : '' }}>{{ $n }}</option>@endif @endforeach
            </select>
            @if ($may_issue)<a href="{{ url('ward-stock/requests') }}" class="btn btn-default"><i class="fas fa-inbox" aria-hidden="true"></i> @lang('wardstock.b_requests')</a>@endif
        </form>
    @endif

    @if (! $w)
        <div class="ws-box">
            <h4>@lang('wardstock.choose_ward')</h4>
            @if (count($wards) > 1)
                <div class="ws-chooser">@foreach ($wards as $id => $n)@if ($id)<a href="{{ url('ward-stock?ward=' . $id) }}">{{ $n }}</a>@endif @endforeach</div>
            @else
                <p class="ws-mute">@lang('wardstock.no_wards')</p>
            @endif
            @if ($may_issue)<p style="margin-top:12px"><a href="{{ url('ward-stock/requests') }}" class="btn btn-default"><i class="fas fa-inbox" aria-hidden="true"></i> @lang('wardstock.b_requests')</a></p>@endif
        </div>
    @else
        @php
            $c = collect($rows);
            $n_low = $c->filter(fn ($r) => $r['low'] && ! $r['on_way'])->count();
            $n_exp = $c->filter(fn ($r) => $r['expired'] > 0 || $r['soon'])->count();
            $usable = $c->filter(fn ($r) => $r['usable'] > 0)->values();
            $items_js = $c->map(fn ($r) => ['v' => $r['v'], 'name' => $r['name'], 'unit' => $r['unit'], 'usable' => $r['usable'], 'have' => $r['have'], 'bill' => $r['bill'], 'price' => $r['price'],
                'keep' => $r['keep'], 'ask' => $suggest[$r['v']] ?? 0,
                'batches' => $r['batches']->map(fn ($b) => ['id' => $b->id, 'exp' => optional($b->expiry)->format('d/m/Y'), 'past' => $b->expiry && $b->expiry->lt(today()), 'n' => $S::qty($b->qty)])->values()])->values();
            $pts_js = $patients->map(fn ($a) => ['id' => $a->contact_id, 'name' => (string) optional($a->patient)->name, 'file' => (string) optional(optional($a->patient)->patientDetails)->file_number, 'allergy' => trim((string) optional(optional($a->patient)->patientDetails)->known_allergies),
                'place' => $a->bed ? __('medchart.bed', ['bed' => $a->bed->bed_number]) : ''])->values();
        @endphp
        <div class="ws-figs">
            <div><small>@lang('wardstock.n_items')</small><b>{{ $c->count() }}</b></div>
            <div class="{{ $n_low ? 'warn' : '' }}"><small>@lang('wardstock.n_low')</small><b>{{ $n_low }}</b></div>
            <div class="{{ $c->filter(fn ($r) => $r['expired'] > 0)->count() ? 'bad' : ($n_exp ? 'warn' : '') }}"><small>@lang('wardstock.n_expiring')</small><b>{{ $n_exp }}</b></div>
            <div class="{{ $loans->count() ? 'warn' : '' }}"><small>@lang('wardstock.n_lent')</small><b>{{ $loans->count() }}</b></div>
            <div><small>@lang('wardstock.value')</small><b style="font-size:18px">{{ $money($c->sum('value')) }}</b></div>
        </div>

        {{-- deliveries to confirm --}}
        @foreach ($open->where('kind', 'ask')->where('status', 'issued') as $r)
            <div class="ws-box arrived" id="ws_arrived_{{ $r->id }}">
                <h4><i class="fas fa-truck" aria-hidden="true"></i> @lang('wardstock.arrived_title') · {{ $r->ref_no }} <small>{{ __('wardstock.given_by', ['name' => trim(optional($r->issuedBy)->user_full_name), 'time' => $r->issued_at->format($r->issued_at->isToday() ? 'H:i' : 'd/m H:i')]) }}</small></h4>
                <p class="ws-mute" style="margin:0 0 8px">@lang('wardstock.arrived_help')</p>
                @if ($r->issue_note)<p style="margin:0 0 8px"><i class="fas fa-comment" aria-hidden="true"></i> <b>@lang('wardstock.pharmacy_says')</b> “{{ $r->issue_note }}”</p>@endif
                @if ($may_use)
                <form method="POST" action="{{ url('ward-stock/requests/' . $r->id . '/receive') }}">
                    @csrf
                    <table class="table table-condensed ws-t stack">
                        <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_asked')</th><th class="num">@lang('wardstock.col_given')</th><th class="num">@lang('wardstock.col_received')</th></tr></thead>
                        <tbody>
                        @foreach ($r->lines->where('issued_qty', '>', 0) as $l)
                            <tr><td class="nm">{{ $S::name($l->variation_id) }}</td><td class="num" data-l="@lang('wardstock.col_asked')">{{ $S::qty($l->asked_qty) }}</td><td class="num {{ (float) $l->issued_qty < (float) $l->asked_qty ? 'ws-red' : '' }}" data-l="@lang('wardstock.col_given')">{{ $S::qty($l->issued_qty) }}</td>
                                <td class="num" data-l="@lang('wardstock.col_received')"><input type="number" inputmode="decimal" min="0" step="any" max="{{ (float) $l->issued_qty }}" name="qty[{{ $l->id }}]" value="{{ old('qty.' . $l->id, $S::qty($l->issued_qty)) }}" class="form-control ws-qty" style="display:inline-block" aria-label="{{ $S::name($l->variation_id) }}"></td></tr>
                        @endforeach
                        </tbody>
                    </table>
                    <div class="form-group"><label for="ws_rn_{{ $r->id }}">@lang('wardstock.what_happened')</label><input type="text" maxlength="500" class="form-control" id="ws_rn_{{ $r->id }}" name="note" value="{{ old('note') }}"></div>
                    <button type="submit" class="btn btn-primary" style="min-height:44px"><i class="fas fa-check" aria-hidden="true"></i> @lang('wardstock.confirm')</button>
                </form>
                @endif
            </div>
        @endforeach

        {{-- what the pharmacy has not done yet --}}
        @php $waiting = $open->where('status', 'sent'); @endphp
        @if ($waiting->isNotEmpty())
            <div class="ws-box wait">
                @foreach ($waiting as $r)
                    <div class="ws-req">
                        <div><b>{{ $r->kind === 'back' ? __('wardstock.back_waiting_title') : __('wardstock.waiting_title') }}</b> · {{ $r->ref_no }} @if ($r->urgent)<span class="ws-st urgent">@lang('wardstock.urgent')</span>@endif
                            <br><small class="ws-mute">{{ $r->lines->map(fn ($l) => $S::qty($l->asked_qty) . ' × ' . $S::name($l->variation_id))->implode(', ') }} · {{ __($r->kind === 'back' ? 'wardstock.sent_by' : 'wardstock.asked_by', ['name' => trim(optional($r->askedBy)->user_full_name), 'time' => $r->asked_at->format($r->asked_at->isToday() ? 'H:i' : 'd/m H:i')]) }}</small></div>
                        <div style="display:flex;gap:6px">
                            <a href="{{ url('ward-stock/requests/' . $r->id) }}" class="btn btn-default btn-sm">@lang('wardstock.open')</a>
                            @if ($may_use)<button type="button" class="btn btn-default btn-sm" data-ws="cancel" data-id="{{ $r->id }}" data-ref="{{ $r->ref_no }}">@lang('wardstock.call_off')</button>@endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif

        {{-- what to do --}}
        <div class="ws-tools">
            @if ($may_use)
                <button type="button" class="btn btn-main" data-ws="use" id="ws_b_use"><i class="fas fa-user-injured" aria-hidden="true"></i> @lang('wardstock.b_use')</button>
                <button type="button" class="btn btn-default" data-ws="ask" id="ws_b_ask"><i class="fas fa-paper-plane" aria-hidden="true"></i> @lang('wardstock.b_ask') @if (count($suggest))<span class="ws-st low">{{ count($suggest) }}</span>@endif</button>
                <a href="{{ url('ward-stock/' . $w->id . '/count') }}" class="btn btn-default" id="ws_b_count"><i class="fas fa-clipboard-check" aria-hidden="true"></i> @lang('wardstock.b_count')</a>
                @if ($other_wards->isNotEmpty())<button type="button" class="btn btn-default" data-ws="send" id="ws_b_send"><i class="fas fa-people-carry" aria-hidden="true"></i> @lang('wardstock.b_send')</button>@endif
                <button type="button" class="btn btn-default" data-ws="back" id="ws_b_back"><i class="fas fa-undo" aria-hidden="true"></i> @lang('wardstock.b_back')</button>
            @endif
            <a href="{{ url('ward-stock/' . $w->id . '/list') }}" class="btn btn-default" id="ws_b_list"><i class="fas fa-list-ul" aria-hidden="true"></i> @lang('wardstock.b_list')</a>
            <a href="{{ url('ward-stock/history?ward=' . $w->id) }}" class="btn btn-default"><i class="fas fa-history" aria-hidden="true"></i> @lang('wardstock.b_history')</a>
            @if ($may_issue)<a href="{{ url('ward-stock/requests') }}" class="btn btn-default"><i class="fas fa-inbox" aria-hidden="true"></i> @lang('wardstock.b_requests')</a>@endif
            @if ($may_manage || auth()->user()->can('hospital_report.ward'))<a href="{{ url('ward-stock/report') }}" class="btn btn-default"><i class="fas fa-chart-bar" aria-hidden="true"></i> @lang('wardstock.b_report')</a>@endif
            <button type="button" class="btn btn-default" onclick="window.print()"><i class="fas fa-print" aria-hidden="true"></i> @lang('wardstock.b_print')</button>
        </div>

        {{-- lent to families --}}
        @if ($loans->isNotEmpty())
            <div class="ws-box loans" id="ws_loans">
                <h4><i class="fas fa-hand-holding" aria-hidden="true"></i> @lang('wardstock.loans_title') <small>@lang('wardstock.loans_help')</small></h4>
                @foreach ($loans as $l)
                    <div class="ws-req">
                        <div><b>{{ optional($l->patient)->name }}</b> · {{ $S::qty($l->owed) }} × {{ $S::name($l->variation) }}
                            <br><small class="{{ $l->done_at->lt(now()->subDays($S::LOAN_DAYS)) ? 'ws-red' : 'ws-mute' }}">{{ __('wardstock.since', ['time' => $l->done_at->format('d/m H:i')]) }} · {{ trim(optional($l->doneBy)->user_full_name) }}</small></div>
                        @if ($may_use)
                        <div style="display:flex;gap:6px;flex-wrap:wrap">
                            <button type="button" class="btn btn-default btn-sm" data-ws="loan_back" data-x="{{ json_encode(['id' => $l->id, 'name' => $S::name($l->variation), 'who' => optional($l->patient)->name, 'owed' => (float) $l->owed], JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-undo" aria-hidden="true"></i> @lang('wardstock.brought_back')</button>
                            <button type="button" class="btn btn-default btn-sm" data-ws="loan_bill" data-x="{{ json_encode(['id' => $l->id, 'name' => $S::name($l->variation), 'who' => optional($l->patient)->name, 'owed' => (float) $l->owed, 'price' => $S::price($l->variation)], JSON_UNESCAPED_UNICODE) }}"><i class="fas fa-file-invoice" aria-hidden="true"></i> @lang('wardstock.put_on_bill')</button>
                        </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif

        {{-- the cupboard --}}
        @if ($c->isEmpty())
            <div class="ws-box text-center" style="padding:26px">@lang('wardstock.empty')</div>
        @else
            <div class="ws-filter no-print">
                <input type="search" class="form-control" id="ws_find" placeholder="@lang('wardstock.filter')" aria-label="@lang('wardstock.filter')">
                <label><input type="checkbox" id="ws_only"> @lang('wardstock.only_problems')</label>
                <small class="ws-mute">{{ $last_count ? __('wardstock.last_count', ['time' => $last_count->done_at->format('d/m H:i'), 'name' => trim(optional($last_count->doneBy)->user_full_name)]) : __('wardstock.never_counted') }}</small>
            </div>
            <table class="table table-bordered ws-t stack" id="ws_table">
                <thead><tr><th>@lang('wardstock.col_item')</th><th class="num">@lang('wardstock.col_have')</th><th class="num">@lang('wardstock.col_keep')</th><th></th><th class="num">@lang('wardstock.col_price')</th><th class="no-print"></th></tr></thead>
                <tbody>
                @foreach ($rows as $r)
                    @php $bad = ($r['low'] && ! $r['on_way']) || $r['out'] || $r['expired'] > 0 || $r['soon']; @endphp
                    <tr data-name="{{ mb_strtolower($r['name']) }}" data-bad="{{ $bad ? 1 : 0 }}" data-v="{{ $r['v'] }}">
                        <td class="nm">{{ $r['name'] }} @if (! $r['listed'])<small class="ws-mute">· @lang('wardstock.st_not_listed')</small>@endif</td>
                        <td class="num" data-l="@lang('wardstock.col_have')"><span><span class="have {{ $r['out'] ? 'ws-red' : '' }}">{{ $S::qty($r['have']) }}</span> <small>{{ $r['unit'] }}</small></span></td>
                        <td class="num" data-l="@lang('wardstock.col_keep')">{{ $r['keep'] ? $S::qty($r['keep']) : '—' }}</td>
                        <td data-l="">
                            @if ($r['out'])<span class="ws-st out">@lang('wardstock.st_out')</span>@elseif ($r['low'] && ! $r['on_way'])<span class="ws-st low">@lang('wardstock.st_low')</span>@endif
                            @if ($r['expired'] > 0)<span class="ws-st exp">{{ __('wardstock.st_expired', ['n' => $S::qty($r['expired'])]) }}</span>@endif
                            @if ($r['soon'])<span class="ws-st soon">{{ __('wardstock.st_soon', ['date' => $r['soon']->format('d/m/Y')]) }}</span>@endif
                            @if ($r['on_way'] > 0)<span class="ws-st way">{{ __('wardstock.st_on_way', ['n' => $S::qty($r['on_way'])]) }}</span>@endif
                        </td>
                        <td class="num" data-l="@lang('wardstock.col_price')">@if ($r['bill']){{ $money($r['price']) }}@else<span class="ws-st free">@lang('wardstock.st_free')</span>@endif</td>
                        <td class="no-print ws-row-act" data-l="">
                            @if ($may_use)
                                @if ($r['usable'] > 0)<button type="button" class="btn btn-default btn-sm" data-ws="use" data-v="{{ $r['v'] }}">@lang('wardstock.b_use_one')</button>@endif
                                @if ($r['have'] > 0)<button type="button" class="btn btn-default btn-sm" data-ws="out" data-v="{{ $r['v'] }}" data-reason="{{ $r['expired'] > 0 ? 'expired' : '' }}">@lang('wardstock.b_take_out')</button>@endif
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        @endif
    @endif
</section>
@if ($w)
    @include('ward_stock.partials.windows', ['w' => $w, 'items_js' => $items_js, 'pts_js' => $pts_js, 'other_wards' => $other_wards])
@endif
@endsection

@section('javascript')
<script>
(function () {
    var f = document.getElementById('ws_find'), o = document.getElementById('ws_only');
    function run() {
        var q = (f.value || '').trim().toLowerCase();
        [].forEach.call(document.querySelectorAll('#ws_table tbody tr'), function (tr) { tr.style.display = (!q || tr.dataset.name.indexOf(q) >= 0) && (!o.checked || tr.dataset.bad === '1') ? '' : 'none'; });
    }
    if (f) { f.addEventListener('input', run); o.addEventListener('change', run); }
})();
</script>
@endsection
