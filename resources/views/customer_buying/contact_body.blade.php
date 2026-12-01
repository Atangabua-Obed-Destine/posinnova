{{-- PosInnova: "What they buy" on a customer's page (App\Utils\CustomerBuying::customer), loaded by AJAX. --}}
@php
    $m = fn ($n) => $n === null ? '—' : $tu->num_f($n, true);
    $q = fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ','), '0'), '.');
    $dt = fn ($c) => $c ? $tu->format_date($c->format('Y-m-d')) : '—';
    $pill = ['due' => ['#fffaeb', '#b54708'], 'late' => ['#fef3f2', '#b42318'], 'ok' => ['#ecfdf3', '#067647']];
@endphp
<style>
    .cb { padding: 6px 4px; }
    .cb-bar { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-bottom: 12px; }
    .cb-bar a { border: 1px solid #d0d5dd; border-radius: 999px; padding: 4px 12px; font-weight: 600; font-size: 13px; color: #344054; background: #fff; }
    .cb-bar a.on { background: #101828; border-color: #101828; color: #fff; }
    .cb-bar form { display: inline-flex; gap: 6px; align-items: center; margin-left: 6px; }
    .cb-bar input { height: 30px; border: 1px solid #d0d5dd; border-radius: 8px; padding: 0 6px; }
    .cb-kpis { display: grid; grid-template-columns: repeat(auto-fill, minmax(170px, 1fr)); gap: 10px; margin-bottom: 14px; }
    .cb-kpi { border: 1px solid #eaecf0; border-radius: 12px; padding: 10px 12px; background: #fcfcfd; }
    .cb-kpi .l { font-size: 12px; color: #475467; font-weight: 600; } .cb-kpi .v { font-size: 18px; font-weight: 700; color: #101828; } .cb-kpi .s { font-size: 12px; color: #667085; }
    .cb h4 { font-size: 15px; font-weight: 700; margin: 16px 0 6px; color: #101828; }
    .cb table { width: 100%; border-collapse: collapse; font-size: 13.5px; }
    .cb th { text-align: left; font-size: 11.5px; text-transform: uppercase; color: #667085; padding: 6px 8px; border-bottom: 1px solid #d0d5dd; background: #f9fafb; }
    .cb td { padding: 6px 8px; border-bottom: 1px solid #f2f4f7; vertical-align: top; }
    .cb .num { text-align: right; white-space: nowrap; }
    .cb-pill { display: inline-block; border-radius: 999px; padding: 1px 8px; font-size: 11.5px; font-weight: 700; }
    .cb-up { color: #067647; font-weight: 700; } .cb-down { color: #b42318; font-weight: 700; }
    .cb-note { background: #eff8ff; border: 1px solid #b2ddff; color: #194185; border-radius: 10px; padding: 9px 12px; margin: 6px 0 12px; font-size: 13px; }
    .cb-scroll { overflow-x: auto; }
</style>
<div class="cb" id="cb_content" data-period="{{ $period }}">
    <div class="cb-bar">
        @foreach ($presets as $k => $r)
            <a href="#" data-cb-period="{{ $k }}" class="{{ $period === $k ? 'on' : '' }}">{{ __('buying.p_' . $k) }}</a>
        @endforeach
        <form id="cb_custom">
            <input type="date" id="cb_start" value="{{ $d['start']->format('Y-m-d') }}" aria-label="{{ __('review.from') }}">
            <input type="date" id="cb_end" value="{{ $d['end']->format('Y-m-d') }}" aria-label="{{ __('review.to') }}">
            <button type="submit" class="btn btn-default btn-xs">{{ __('review.show') }}</button>
        </form>
        <span class="text-muted" style="margin-left:auto;font-size:12.5px;">{{ $dt($d['start']) }} – {{ $dt($d['end']) }}</span>
    </div>

    <div class="cb-kpis">
        <div class="cb-kpi" id="cb_kpi_spent"><div class="l">{{ __('buying.spent') }}</div><div class="v">{{ $m($d['spent']) }}</div>
            <div class="s">@if ($d['change'] !== null)<span class="{{ $d['change'] >= 0 ? 'cb-up' : 'cb-down' }}">{{ $d['change'] >= 0 ? '▲' : '▼' }} {{ number_format(abs($d['change']), 0) }}%</span> {{ __('buying.vs_before') }}@else{{ __('buying.nothing_before') }}@endif</div></div>
        <div class="cb-kpi" id="cb_kpi_visits"><div class="l">{{ __('buying.visits') }}</div><div class="v">{{ $d['visits'] }}</div>
            <div class="s">{{ __('buying.basket', ['amount' => $m($d['basket'])]) }}</div></div>
        <div class="cb-kpi" id="cb_kpi_rhythm"><div class="l">{{ __('buying.comes') }}</div><div class="v">{{ $d['visit_every'] ? trans_choice('buying.every_days', $d['visit_every'], ['n' => $d['visit_every']]) : '—' }}</div>
            <div class="s">{{ $d['visit_every'] ? __('buying.over_year') : __('buying.no_rhythm') }}</div></div>
        <div class="cb-kpi" id="cb_kpi_last"><div class="l">{{ __('buying.last_visit') }}</div><div class="v">{{ $d['last'] ? $dt($d['last']) : '—' }}</div>
            <div class="s">@if ($d['since_visit'] !== null){{ trans_choice('buying.days_ago', $d['since_visit'], ['n' => $d['since_visit']]) }}@endif @if ($d['visit_state'] === 'late')<span class="cb-pill" style="background:#fef3f2;color:#b42318;">{{ __('buying.late_visit') }}</span>@endif</div></div>
    </div>

    @if ($d['due'])
        <div class="cb-note" id="cb_due_note"><i class="fas fa-bell"></i> {{ trans_choice('buying.due_note', count($d['due']), ['n' => count($d['due']), 'list' => implode(', ', array_map(fn ($p) => $p['name'], array_slice($d['due'], 0, 4)))]) }}</div>
    @endif

    <h4>{{ __('buying.h_products') }}</h4>
    @if ($d['products'])
        <div class="cb-scroll">
        <table id="cb_products">
            <thead><tr><th>{{ __('buying.c_product') }}</th><th class="num">{{ __('buying.c_times') }}</th><th class="num">{{ __('buying.c_qty') }}</th><th class="num">{{ __('buying.c_amount') }}</th>
                <th class="num">{{ __('buying.c_share') }}</th><th>{{ __('buying.c_last') }}</th><th>{{ __('buying.c_rhythm') }}</th></tr></thead>
            <tbody>
            @foreach (array_slice($d['products'], 0, 25) as $p)
                <tr data-vid="{{ $p['vid'] }}"><td><strong>{{ $p['name'] }}</strong>@if ($p['category'])<div class="text-muted small">{{ $p['category'] }}</div>@endif</td>
                    <td class="num">{{ $p['times'] }}</td><td class="num">{{ $q($p['qty']) }}</td><td class="num">{{ $m($p['amount']) }}</td>
                    <td class="num">{{ $p['share'] === null ? '—' : number_format($p['share'], 0) . '%' }}</td><td>{{ $dt($p['last']) }}</td>
                    <td>@if ($p['every']){{ trans_choice('buying.every_days', $p['every'], ['n' => $p['every']]) }}
                        <div class="small">{{ __('buying.next', ['date' => $dt($p['next'])]) }}
                            @if ($p['state'] && $p['state'] !== 'ok')<span class="cb-pill" style="background:{{ $pill[$p['state']][0] }};color:{{ $pill[$p['state']][1] }};">{{ __('buying.state_' . $p['state']) }}</span>@endif</div>
                    @else<span class="text-muted">—</span>@endif</td></tr>
            @endforeach
            </tbody>
        </table>
        </div>
        @if (count($d['products']) > 25)<p class="text-muted small">{{ __('buying.more', ['n' => count($d['products']) - 25]) }}</p>@endif
    @else
        <p class="text-muted" id="cb_none">{{ __('buying.none') }}</p>
    @endif

    @if ($d['categories'])
        <h4>{{ __('buying.h_categories') }}</h4>
        <table id="cb_categories" style="max-width:640px;">
            <tbody>
            @foreach (array_slice($d['categories'], 0, 8) as $c)
                <tr><td>{{ $c['name'] ?: __('buying.no_category') }}</td><td class="num">{{ $m($c['amount']) }}</td><td class="num" style="width:70px;">{{ $c['share'] === null ? '' : number_format($c['share'], 0) . '%' }}</td></tr>
            @endforeach
            </tbody>
        </table>
    @endif

    @if ($d['stopped'])
        <h4>{{ __('buying.h_stopped') }}</h4>
        <p class="text-muted small">{{ __('buying.i_stopped') }}</p>
        <table id="cb_stopped">
            <thead><tr><th>{{ __('buying.c_product') }}</th><th>{{ __('buying.c_rhythm') }}</th><th>{{ __('buying.c_last') }}</th></tr></thead>
            <tbody>
            @foreach ($d['stopped'] as $p)
                <tr><td>{{ $p['name'] }}</td><td>{{ trans_choice('buying.every_days', $p['every'], ['n' => $p['every']]) }}</td>
                    <td>{{ $dt($p['last']) }} <span class="text-muted small">({{ trans_choice('buying.days_ago', $p['since'], ['n' => $p['since']]) }})</span></td></tr>
            @endforeach
            </tbody>
        </table>
    @endif
    <p class="text-muted small" style="margin-top:12px;">{{ __('buying.foot') }}</p>
</div>
