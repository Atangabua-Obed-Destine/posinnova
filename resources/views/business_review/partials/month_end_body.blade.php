{{-- PosInnova: Month-end & control (App\Utils\MonthEndControl::build). Same markup on screen, on paper and in
     the PDF (dompdf: tables only). --}}
@php
    $m = fn ($n) => $n === null ? '—' : $tu->num_f($n, true);
    $dt = fn ($c) => $c ? $tu->format_date($c->format('Y-m-d')) : '';
    $dtm = fn ($c) => $c ? $tu->format_date($c->format('Y-m-d H:i'), true) : '';
    $pc = fn ($n) => $n === null ? '—' : number_format($n, 1) . '%';
    $screen = empty($pdf);
    $c = $d['cash'];
    $pill = ['todo' => 'bad', 'warn' => 'warn', 'ok' => 'ok'];
    $sale = function ($id, $ref) use ($screen, $can) {
        if (! $screen || ! $id || empty($can['sell'])) {
            return e($ref);
        }

        return '<a href="#" class="btn-modal" data-href="' . e(action([\App\Http\Controllers\SellController::class, 'show'], [$id])) . '" data-container=".view_modal">' . e($ref) . '</a>';
    };
    $none = fn ($text) => '<p class="br-muted br-small" style="margin:0 0 6px;">' . e($text) . '</p>';
    $more = fn ($sec) => $sec['n'] > count($sec['rows']) ? '<p class="br-muted br-small">' . e(__('control.more_rows', ['shown' => count($sec['rows']), 'n' => $sec['n']])) . '</p>' : '';
@endphp
<div class="br me">
    {{-- header --}}
    <table class="br-head">
        <tr>
            <td style="width:62%;">
                @if (! empty($logo))
                    <img src="{{ $logo }}" class="br-logo" alt=""><br>
                @endif
                <div class="br-biz">{{ $biz->name }}</div>
                @if ($location_name) <div class="br-sub">{{ $location_name }}</div> @endif
                <div class="br-title">{{ __('control.title') }}</div>
                <div class="br-sub">{{ $dt($d['start']) }} – {{ $dt($d['end']) }} · {{ trans_choice('review.days_n', $d['days'], ['n' => $d['days']]) }}</div>
            </td>
            <td class="br-meta">
                {{ __('review.prepared_with') }} <strong>I-NNOVA POS</strong><br>
                {{ __('review.generated', ['date' => $tu->format_date(now()->format('Y-m-d H:i'), true)]) }}<br>
                @if (! empty($prepared_by)) {{ __('review.by', ['name' => $prepared_by]) }}<br> @endif
            </td>
        </tr>
    </table>
    <div class="br-rule"></div>

    {{-- key figures --}}
    <table class="br-kpis br-keep">
        <tr>
            <td><div class="br-kpi" id="me_kpi_sales">
                <div class="br-kpi-label">{{ __('control.kpi_sales') }}</div>
                <div class="br-kpi-val">{{ $m($d['sales']['total']) }}</div>
                <div class="br-kpi-sub">{{ trans_choice('control.kpi_sales_sub', $d['sales']['n'], ['n' => number_format($d['sales']['n'])]) }}</div>
            </div></td>
            <td><div class="br-kpi" id="me_kpi_todo">
                <div class="br-kpi-label">{{ __('control.kpi_todo') }}</div>
                <div class="br-kpi-val {{ $d['todo'] ? 'br-neg' : 'br-pos' }}">{{ $d['todo'] }}</div>
                <div class="br-kpi-sub">{{ $d['todo'] ? __('control.kpi_todo_sub') : __('control.kpi_todo_none') }}</div>
            </div></td>
            <td><div class="br-kpi" id="me_kpi_exceptions">
                <div class="br-kpi-label">{{ __('control.kpi_exceptions') }}</div>
                <div class="br-kpi-val">{{ number_format($d['exceptions']) }}</div>
                <div class="br-kpi-sub">{{ __('control.kpi_exceptions_sub') }}</div>
            </div></td>
            <td><div class="br-kpi" id="me_kpi_cash">
                <div class="br-kpi-label">{{ __('control.kpi_cash') }}</div>
                <div class="br-kpi-val {{ $c['short'] >= 1 ? 'br-neg' : '' }}">{{ $c['short'] >= 1 ? '-' . $m($c['short']) : $m(0) }}</div>
                <div class="br-kpi-sub">{{ __('control.kpi_cash_sub', ['over' => $m($c['over']), 'n' => $c['closes']]) }}</div>
            </div></td>
        </tr>
    </table>

    {{-- checklist --}}
    <div class="br-h" id="me_checklist">{{ __('control.sec_checklist') }}</div>
    <p class="br-intro">{{ __('control.checklist_intro') }}</p>
    <table class="br-obs br-keep" id="me_checklist_table">
        @foreach ($d['checklist'] as $x)
            <tr data-key="{{ $x['key'] }}" data-state="{{ $x['state'] }}">
                <td style="width:84px;"><span class="br-pill {{ $pill[$x['state']] }}">{{ __('control.state_' . $x['state']) }}</span></td>
                <td>{{ $x['text'] }}
                    @if ($screen && ($x['anchor'] || $x['url']))
                        <a href="{{ $x['anchor'] ? '#' . $x['anchor'] : $x['url'] }}" class="me-go no-print">{{ $x['anchor'] ? __('control.see') : __('control.open') }} &rarr;</a>
                    @endif
                </td>
            </tr>
        @endforeach
    </table>

    {{-- per member of staff --}}
    <div class="br-h" id="me_staff">{{ __('control.sec_staff') }}</div>
    <p class="br-intro">{{ __('control.staff_intro') }}</p>
    @if ($d['staff'])
        <div class="br-scroll">
        <table class="br-t" id="me_staff_table">
            <thead><tr>
                <th>{{ __('control.x_by') }}</th><th class="num">{{ __('control.x_sales') }}</th><th class="num">{{ __('control.x_discount') }}</th>
                <th class="num">{{ __('control.x_refunded') }}</th><th class="num">{{ __('control.x_deleted') }}</th><th class="num">{{ __('control.x_edited') }}</th>
                <th class="num">{{ __('control.x_below_cost') }}</th><th class="num">{{ __('control.x_short') }}</th><th class="num">{{ __('control.x_over') }}</th>
                <th class="num">{{ __('control.x_not_counted') }}</th><th class="num">{{ __('control.x_late') }}</th>
            </tr></thead>
            <tbody>
            @foreach ($d['staff'] as $s)
                <tr data-uid="{{ $s['uid'] }}">
                    <td><strong>{{ $s['name'] }}</strong></td>
                    <td class="num">{{ $m($s['sales']) }}<div class="br-muted br-small">{{ trans_choice('control.kpi_sales_sub', $s['sales_n'], ['n' => $s['sales_n']]) }}</div></td>
                    <td class="num">{{ $s['discounts'] > 0.005 ? $m($s['discounts']) : '—' }}@if ($s['discount_pct'] !== null && $s['discounts'] > 0.005)<div class="br-small {{ $s['discount_pct'] >= $d['discount_pct'] ? 'br-neg' : 'br-muted' }}">{{ $pc($s['discount_pct']) }}</div>@endif</td>
                    <td class="num">{{ $s['refunds'] > 0.005 ? $m($s['refunds']) : '—' }}@if ($s['refund_pct'] !== null && $s['refunds'] > 0.005)<div class="br-muted br-small">{{ $pc($s['refund_pct']) }}</div>@endif</td>
                    <td class="num {{ $s['deleted'] ? 'br-neg' : '' }}">{{ $s['deleted'] ?: '—' }}</td>
                    <td class="num">{{ $s['edited'] ?: '—' }}</td>
                    <td class="num {{ $s['below_cost'] > 0.005 ? 'br-neg' : '' }}">{{ $s['below_cost'] > 0.005 ? $m($s['below_cost']) : '—' }}</td>
                    <td class="num {{ $s['short'] >= 1 ? 'br-neg' : '' }}">{{ $s['short'] >= 1 ? '-' . $m($s['short']) : '—' }}</td>
                    <td class="num">{{ $s['over'] >= 1 ? '+' . $m($s['over']) : '—' }}</td>
                    <td class="num">{{ $s['not_counted'] ?: '—' }}</td>
                    <td class="num">{{ $s['late'] ?: '—' }}</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
    @else
        {!! $none(__('control.none_staff')) !!}
    @endif

    {{-- cash at closing --}}
    <div class="br-h" id="me_cash">{{ __('control.sec_cash') }} <small>{{ trans_choice('control.cash_head', $c['closes'], ['n' => $c['closes']]) }}</small></div>
    <p class="br-intro">{{ __('control.cash_intro') }}</p>
    @if ($c['open'])
        <div class="me-warn br-keep" id="me_open_registers">
            <strong>{{ trans_choice('control.open_title', $c['open_n'], ['n' => $c['open_n']]) }}</strong> {{ __('control.open_text') }}
        </div>
        <table class="br-t" id="me_open_table" style="margin:6px 0 12px;">
            <thead><tr><th>{{ __('control.x_by') }}</th><th>{{ __('control.x_location') }}</th><th>{{ __('control.x_opened') }}</th><th class="num">{{ __('control.x_hours_open') }}</th><th class="num">{{ __('control.x_expected') }}</th></tr></thead>
            <tbody>
            @foreach ($c['open'] as $r)
                <tr><td>{{ $r['by'] }}</td><td>{{ $r['location'] }}</td><td>{{ $dtm($r['opened']) }}</td>
                    <td class="num {{ $r['long'] ? 'br-neg' : '' }}">{{ $r['hours'] >= 48 ? trans_choice('control.days_n', intdiv($r['hours'], 24), ['n' => intdiv($r['hours'], 24)]) : $r['hours'] . ' h' }}</td>
                    <td class="num">{{ $m($r['expected']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
    @if ($c['rows'])
        <div class="br-scroll">
        <table class="br-t" id="me_cash_table">
            <thead><tr><th>{{ __('control.x_closed') }}</th><th>{{ __('control.x_by') }}</th><th>{{ __('control.x_location') }}</th><th class="num">{{ __('control.x_expected') }}</th>
                <th class="num">{{ __('control.x_counted') }}</th><th class="num">{{ __('control.x_difference') }}</th><th>{{ __('control.x_count') }}</th></tr></thead>
            <tbody>
            @foreach ($c['rows'] as $r)
                <tr data-state="{{ $r['state'] }}">
                    <td>{{ $dtm($r['closed']) }}</td><td>{{ $r['by'] }}</td><td>{{ $r['location'] }}</td>
                    <td class="num">{{ $m($r['expected']) }}</td>
                    <td class="num">{{ $r['counted'] === null ? '—' : $m($r['counted']) }}</td>
                    <td class="num {{ $r['state'] === 'short' ? 'br-neg' : ($r['state'] === 'over' ? 'br-pos' : '') }}">
                        @if ($r['diff'] === null) — @else {{ $r['diff'] > 0 ? '+' : '' }}{{ $m($r['diff']) }} @endif
                    </td>
                    <td><span class="br-pill {{ ['blind' => 'ok', 'shown' => 'warn', 'old' => 'info'][$r['mode']] ?? 'bad' }}">{{ __('control.mode_' . ($r['mode'] ?: 'none')) }}</span>
                        @if ($r['note'])<div class="br-muted br-small">{{ \Illuminate\Support\Str::limit($r['note'], 80) }}</div>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table>
        </div>
        {!! $more($c + ['n' => $c['closes']]) !!}
    @else
        {!! $none(__('control.none_cash')) !!}
    @endif

    {{-- deletions --}}
    <div class="br-h" id="me_deleted">{{ __('control.sec_deleted') }} <small>{{ $d['deleted']['n'] }}</small></div>
    <p class="br-intro">{{ __('control.deleted_intro') }}@if (! $d['all_locations']) {{ __('control.deleted_scope') }}@endif</p>
    @if ($d['deleted']['rows'])
        <table class="br-t" id="me_deleted_table">
            <thead><tr><th>{{ __('control.x_when') }}</th><th>{{ __('control.x_kind') }}</th><th>{{ __('control.x_ref') }}</th><th>{{ __('control.x_by') }}</th><th class="num">{{ __('control.x_amount') }}</th></tr></thead>
            <tbody>
            @foreach ($d['deleted']['rows'] as $r)
                <tr data-kind="{{ $r['kind'] }}"><td>{{ $dtm($r['at']) }}</td><td>{{ __('control.del_' . $r['kind']) }}</td>
                    <td>{{ $r['ref'] }}@if ($r['of'])<span class="br-muted"> · {{ $r['of'] }}</span>@endif @if ($r['status'])<div class="br-muted br-small">{{ \Lang::has('lang_v1.' . $r['status']) ? __('lang_v1.' . $r['status']) : $r['status'] }}</div>@endif</td>
                    <td>{{ $r['by'] }}</td><td class="num">{{ $m($r['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['deleted']) !!}
    @else
        {!! $none(__('control.none_deleted')) !!}
    @endif

    {{-- changed after completion --}}
    <div class="br-h" id="me_edited">{{ __('control.sec_edited') }} <small>{{ $d['edited']['n'] }}</small></div>
    <p class="br-intro">{{ __('control.edited_intro') }}</p>
    @if ($d['edited']['rows'])
        <table class="br-t" id="me_edited_table">
            <thead><tr><th>{{ __('control.x_when') }}</th><th>{{ __('control.x_ref') }}</th><th>{{ __('control.x_date') }}</th><th>{{ __('control.x_by') }}</th>
                <th class="num">{{ __('control.x_before') }}</th><th class="num">{{ __('control.x_after') }}</th><th class="num">{{ __('control.x_change') }}</th></tr></thead>
            <tbody>
            @foreach ($d['edited']['rows'] as $r)
                <tr><td>{{ $dtm($r['at']) }}</td><td>{!! $r['type'] === 'sell' ? $sale($r['tid'], $r['ref']) : e($r['ref']) !!}<div class="br-muted br-small">{{ __('control.doc_' . $r['type']) }}</div></td>
                    <td>{{ $dt($r['date']) }}</td>
                    <td>{{ $r['by'] }}@if ($r['recorded_by'] !== $r['by'])<div class="br-muted br-small">{{ __('control.recorded_by', ['name' => $r['recorded_by']]) }}</div>@endif</td>
                    <td class="num">{{ $m($r['before']) }}</td><td class="num">{{ $m($r['after']) }}</td>
                    <td class="num {{ ($r['change'] ?? 0) < -0.005 ? 'br-neg' : '' }}">{{ $r['change'] === null || abs($r['change']) < 0.005 ? '—' : (($r['change'] > 0 ? '+' : '') . $m($r['change'])) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['edited']) !!}
    @else
        {!! $none(__('control.none_edited')) !!}
    @endif

    {{-- refunds --}}
    <div class="br-h" id="me_returns">{{ __('control.sec_returns') }} <small>{{ $d['returns']['n'] }} · {{ $m($d['returns']['total']) }}</small></div>
    @if ($d['returns']['rows'])
        <table class="br-t" id="me_returns_table">
            <thead><tr><th>{{ __('control.x_date') }}</th><th>{{ __('control.x_ref') }}</th><th>{{ __('control.x_of_invoice') }}</th><th>{{ __('control.x_customer') }}</th><th>{{ __('control.x_by') }}</th><th class="num">{{ __('control.x_amount') }}</th></tr></thead>
            <tbody>
            @foreach ($d['returns']['rows'] as $r)
                <tr><td>{{ $dt($r['date']) }}</td><td>{{ $r['ref'] }}</td><td>{{ $r['of'] }}@if ($r['sold'])<div class="br-muted br-small">{{ $dt($r['sold']) }}</div>@endif</td>
                    <td>{{ $r['customer'] }}</td><td>{{ $r['by'] }}</td><td class="num">{{ $m($r['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['returns']) !!}
    @else
        {!! $none(__('control.none_returns')) !!}
    @endif

    {{-- large discounts --}}
    <div class="br-h" id="me_discounts">{{ __('control.sec_discounts') }} <small>{{ __('control.discounts_head', ['pct' => rtrim(rtrim(number_format($d['discount_pct'], 1), '0'), '.'), 'n' => $d['discounts']['n']]) }}</small></div>
    <p class="br-intro">{{ __('control.discounts_intro', ['total' => $m($d['discounts']['total']), 'n' => $d['discounts']['sales']]) }}</p>
    @if ($d['discounts']['rows'])
        <table class="br-t" id="me_discounts_table">
            <thead><tr><th>{{ __('control.x_date') }}</th><th>{{ __('control.x_invoice') }}</th><th>{{ __('control.x_customer') }}</th><th>{{ __('control.x_by') }}</th>
                <th class="num">{{ __('control.x_before_discount') }}</th><th class="num">{{ __('control.x_discount') }}</th><th class="num">%</th></tr></thead>
            <tbody>
            @foreach ($d['discounts']['rows'] as $r)
                <tr><td>{{ $dt($r['date']) }}</td><td>{!! $sale($r['id'], $r['ref']) !!}</td><td>{{ $r['customer'] }}</td><td>{{ $r['by'] }}</td>
                    <td class="num">{{ $m($r['gross']) }}</td><td class="num br-neg">{{ $m($r['discount']) }}</td><td class="num">{{ $pc($r['pct']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['discounts']) !!}
    @else
        {!! $none(__('control.none_discounts')) !!}
    @endif

    {{-- below cost --}}
    <div class="br-h" id="me_below">{{ __('control.sec_below') }} <small>{{ $d['below_cost']['n'] }} · {{ $m($d['below_cost']['total']) }}</small></div>
    <p class="br-intro">{{ __('control.below_intro') }}</p>
    @if ($d['below_cost']['rows'])
        <table class="br-t" id="me_below_table">
            <thead><tr><th>{{ __('control.x_date') }}</th><th>{{ __('control.x_invoice') }}</th><th>{{ __('control.x_product') }}</th><th>{{ __('control.x_by') }}</th><th class="num">{{ __('control.x_loss') }}</th></tr></thead>
            <tbody>
            @foreach ($d['below_cost']['rows'] as $r)
                <tr><td>{{ $dt($r['date']) }}</td><td>{!! $sale($r['id'], $r['ref']) !!}</td><td>{{ $r['product'] }}@if ($r['lines'] > 1)<span class="br-muted"> {{ __('control.and_more', ['n' => $r['lines'] - 1]) }}</span>@endif</td>
                    <td>{{ $r['by'] }}</td><td class="num br-neg">-{{ $m($r['loss']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['below_cost']) !!}
    @else
        {!! $none(__('control.none_below')) !!}
    @endif

    {{-- selling prices changed --}}
    <div class="br-h" id="me_prices">{{ __('control.sec_prices') }} <small>{{ $d['prices']['n'] }}</small></div>
    <p class="br-intro">{{ __('control.prices_intro') }}</p>
    @if ($d['prices']['rows'])
        <table class="br-t" id="me_prices_table">
            <thead><tr><th>{{ __('control.x_when') }}</th><th>{{ __('control.x_product') }}</th><th>{{ __('control.x_by') }}</th><th class="num">{{ __('control.x_before') }}</th><th class="num">{{ __('control.x_after') }}</th><th class="num">%</th></tr></thead>
            <tbody>
            @foreach ($d['prices']['rows'] as $r)
                <tr data-down="{{ $r['to'] < $r['from'] ? 1 : 0 }}"><td>{{ $dtm($r['at']) }}</td>
                    <td>{{ $r['name'] }}@if ($r['group'])<span class="br-muted"> · {{ $r['group'] }}</span>@endif @if ($r['via'] === 'purchases')<div class="br-muted br-small">{{ __('control.via_purchase') }}</div>@endif</td>
                    <td>{{ $r['by'] }}</td><td class="num">{{ $m($r['from']) }}</td><td class="num">{{ $m($r['to']) }}</td>
                    <td class="num {{ $r['to'] < $r['from'] ? 'br-neg' : 'br-pos' }}">{{ $r['pct'] === null ? '—' : (($r['pct'] > 0 ? '+' : '') . number_format($r['pct'], 1) . '%') }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['prices']) !!}
    @else
        {!! $none(__('control.none_prices')) !!}
    @endif

    {{-- stock written off --}}
    <div class="br-h" id="me_adjustments">{{ __('control.sec_adjustments') }} <small>{{ $d['adjustments']['n'] }} · {{ $m($d['adjustments']['lost']) }}</small></div>
    @if ($d['adjustments']['rows'])
        <table class="br-t" id="me_adjustments_table">
            <thead><tr><th>{{ __('control.x_date') }}</th><th>{{ __('control.x_ref') }}</th><th>{{ __('control.x_location') }}</th><th>{{ __('control.x_by') }}</th><th>{{ __('control.x_reason') }}</th>
                <th class="num">{{ __('control.x_amount') }}</th><th class="num">{{ __('control.x_recovered') }}</th></tr></thead>
            <tbody>
            @foreach ($d['adjustments']['rows'] as $r)
                <tr><td>{{ $dt($r['date']) }}</td><td>{{ $r['ref'] }}</td><td>{{ $r['location'] }}</td><td>{{ $r['by'] }}</td>
                    <td>{{ $r['type'] ? (\Lang::has('stock_adjustment.' . $r['type']) ? __('stock_adjustment.' . $r['type']) : str_replace('_', ' ', $r['type'])) : '' }}@if ($r['note'])<div class="br-muted br-small">{{ \Illuminate\Support\Str::limit($r['note'], 90) }}</div>@endif</td>
                    <td class="num">{{ $m($r['amount']) }}</td><td class="num">{{ $r['recovered'] > 0.005 ? $m($r['recovered']) : '—' }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['adjustments']) !!}
    @else
        {!! $none(__('control.none_adjustments')) !!}
    @endif

    {{-- entered late --}}
    <div class="br-h" id="me_late">{{ __('control.sec_late') }} <small>{{ $d['late']['n'] }}</small></div>
    <p class="br-intro">{{ __('control.late_intro', ['days' => $d['late_days']]) }}</p>
    @if ($d['late']['rows'])
        <table class="br-t" id="me_late_table">
            <thead><tr><th>{{ __('control.x_date') }}</th><th>{{ __('control.x_entered') }}</th><th>{{ __('control.x_ref') }}</th><th>{{ __('control.x_by') }}</th><th class="num">{{ __('control.x_amount') }}</th></tr></thead>
            <tbody>
            @foreach ($d['late']['rows'] as $r)
                <tr><td>{{ $dt($r['date']) }}</td>
                    <td>{{ $dtm($r['at']) }}<div class="br-small {{ $r['after_end'] ? 'br-neg' : 'br-muted' }}">{{ trans_choice('control.days_later', $r['days'], ['n' => $r['days']]) }}@if ($r['after_end']) · {{ __('control.after_end') }}@endif</div></td>
                    <td>{{ $r['ref'] }}<div class="br-muted br-small">{{ __('control.doc_' . $r['type']) }}</div></td><td>{{ $r['by'] }}</td><td class="num">{{ $m($r['amount']) }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['late']) !!}
    @else
        {!! $none(__('control.none_late')) !!}
    @endif

    @if ($d['sensitive']['n'])
        <div class="br-h" id="me_sensitive">{{ __('control.sec_sensitive') }} <small>{{ $d['sensitive']['n'] }}</small></div>
        <table class="br-t" id="me_sensitive_table">
            <thead><tr><th>{{ __('control.x_when') }}</th><th>{{ __('control.x_kind') }}</th><th>{{ __('control.x_detail') }}</th><th>{{ __('control.x_by') }}</th></tr></thead>
            <tbody>
            @foreach ($d['sensitive']['rows'] as $r)
                <tr><td>{{ $dtm($r['at']) }}</td><td>{{ __('control.act_' . $r['what']) }}</td><td>{{ $r['about'] }}@if ($r['reason'])<div class="br-muted br-small">{{ $r['reason'] }}</div>@endif</td><td>{{ $r['by'] }}</td></tr>
            @endforeach
            </tbody>
        </table>
        {!! $more($d['sensitive']) !!}
    @endif

    {{-- for the accountant --}}
    <div class="br-h" id="me_tax">{{ __('control.sec_tax') }}</div>
    <table class="br-t br-keep" id="me_tax_table" style="max-width:560px;">
        <tbody>
            <tr><td>{{ __('control.tax_collected') }}</td><td class="num">{{ $m($d['tax']['collected']) }}</td></tr>
            <tr><td class="indent">{{ __('control.tax_on_purchases') }}</td><td class="num">{{ $m($d['tax']['on_purchases']) }}</td></tr>
            <tr><td class="indent">{{ __('control.tax_on_expenses') }}</td><td class="num">{{ $m($d['tax']['on_expenses']) }}</td></tr>
            <tr><td>{{ __('control.tax_paid') }}</td><td class="num">{{ $m($d['tax']['paid']) }}</td></tr>
            <tr class="total"><td>{{ __('control.tax_net') }}</td><td class="num">{{ $m($d['tax']['net']) }}</td></tr>
        </tbody>
    </table>
    <p class="br-muted br-small">{{ __('control.tax_note') }}</p>

    <div class="br-h" id="me_balances">{{ __('control.sec_balances', ['date' => $dt($d['end'])]) }}</div>
    <table class="br-two"><tr>
        @foreach (['customer' => 'owed_by_customers', 'supplier' => 'owed_to_suppliers'] as $side => $label)
            @php $b = $d['balances'][$side]; @endphp
            <td class="col {{ $side === 'customer' ? 'l' : 'r' }}">
                <table class="br-t" id="me_bal_{{ $side }}">
                    <thead><tr><th>{{ __('control.' . $label) }}</th><th class="num">{{ $m($b['total']) }}</th></tr></thead>
                    <tbody>
                        @foreach (['0_30' => '0–30', '31_60' => '31–60', '61_90' => '61–90', '90_plus' => '90+'] as $k => $lab)
                            <tr><td class="indent">{{ __('control.age_days', ['range' => $lab]) }}</td><td class="num {{ $k === '90_plus' && $b['ages'][$k] > 0.005 ? 'br-neg' : '' }}">{{ $m($b['ages'][$k]) }}</td></tr>
                        @endforeach
                        @foreach (array_slice($b['top'], 0, 5) as $t)
                            <tr><td class="br-small">{{ $t['name'] }}@if (! empty($t['days']))<span class="br-muted"> · {{ trans_choice('control.days_n', $t['days'], ['n' => $t['days']]) }}</span>@endif</td><td class="num br-small">{{ $m($t['due']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </td>
        @endforeach
    </tr></table>

    @if ($screen && ! empty($links))
        <div class="br-h no-print" id="me_links">{{ __('control.sec_links') }}</div>
        <table class="br-two no-print"><tr>
            @foreach (['shop' => 'links_shop', 'books' => 'links_books'] as $g => $label)
                @if (! empty($links[$g]))
                    <td class="col {{ $g === 'shop' ? 'l' : 'r' }}">
                        <div class="br-kpi-label" style="margin-bottom:4px;">{{ __('control.' . $label) }}</div>
                        @foreach ($links[$g] as $l)
                            <a href="{{ $l['url'] }}" class="me-link" target="_blank" rel="noopener">{{ $l['label'] }} &rarr;</a>
                        @endforeach
                    </td>
                @endif
            @endforeach
        </tr></table>
    @endif

    {{-- signatures: who prepared, checked and approved the month --}}
    <table class="br-sign br-keep" style="margin-top:20px;"><tr>
        <td><span>{{ __('control.sign_prepared') }}</span></td>
        <td><span>{{ __('control.sign_checked') }}</span></td>
        <td><span>{{ __('control.sign_approved') }}</span></td>
    </tr></table>
    <div class="br-foot">{{ __('control.foot') }}</div>
</div>
