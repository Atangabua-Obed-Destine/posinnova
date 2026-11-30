{{-- PosInnova: the "Reports" card of every home (shop, hospital, hotel) — the month so far and one-tap shortcuts to the
     reports this person may open (App\Utils\HomeReports). Nothing is shown to someone with no report. --}}
@php
    $hr_tiles = [];
    $hr_fig = null;
    try {
        $hr_tiles = \App\Utils\HomeReports::tiles(auth()->user());
        $hr_fig = $hr_tiles ? \App\Utils\HomeReports::figures(auth()->user(), session('user.business_id')) : null;
    } catch (\Throwable $e) {
        \Illuminate\Support\Facades\Log::warning('Home reports card failed', ['error' => $e->getMessage()]);
    }
    $hr_tu = new \App\Utils\TransactionUtil();
    $hr_delta = function ($ch) {
        if ($ch === null) {
            return '';
        }
        if (abs($ch) < 0.5) {
            return '<span class="hr-flat">= 0%</span>';
        }

        return '<span class="' . ($ch > 0 ? 'hr-up' : 'hr-down') . '">' . ($ch > 0 ? '▲' : '▼') . ' ' . number_format(abs($ch), abs($ch) < 10 ? 1 : 0) . '%</span>';
    };
@endphp
@if ($hr_tiles)
<style>
    .hr-card { background: #fff; border: 1px solid #eaecf0; border-radius: 16px; padding: 16px 18px; margin: 16px 0; box-shadow: 0 1px 2px rgba(16,24,40,.05); }
    .hr-head { display: flex; justify-content: space-between; align-items: baseline; gap: 10px; flex-wrap: wrap; margin-bottom: 10px; }
    .hr-title { font-size: 17px; font-weight: 700; color: #101828; margin: 0; }
    .hr-head a { font-size: 13px; font-weight: 600; }
    .hr-figs { display: flex; flex-wrap: wrap; gap: 10px; margin-bottom: 12px; }
    .hr-fig { flex: 1 1 180px; border: 1px solid #eaecf0; border-radius: 12px; padding: 10px 12px; background: #fcfcfd; color: #101828; }
    .hr-fig:hover { border-color: #84adff; text-decoration: none; color: #101828; }
    .hr-fig .l { font-size: 12px; color: #475467; font-weight: 600; }
    .hr-fig .v { font-size: 19px; font-weight: 700; white-space: nowrap; }
    .hr-fig .s { font-size: 12px; color: #667085; }
    .hr-warn { border: 1px solid #fecdca; background: #fef3f2; color: #912018; border-radius: 10px; padding: 8px 12px; margin: -2px 0 12px; font-size: 13px; }
    .hr-warn a { font-weight: 700; white-space: nowrap; }
    .hr-up { color: #067647; font-weight: 700; } .hr-down { color: #b42318; font-weight: 700; } .hr-flat { color: #667085; }
    .hr-tiles { display: grid; grid-template-columns: repeat(auto-fill, minmax(210px, 1fr)); gap: 10px; }
    .hr-tile { position: relative; display: flex; gap: 10px; align-items: flex-start; border: 1px solid #eaecf0; border-radius: 12px; padding: 10px 12px; color: #1d2939; background: #fff; }
    .hr-tile:hover { border-color: #84adff; background: #f5f8ff; text-decoration: none; color: #101828; }
    .hr-tile i { width: 32px; height: 32px; border-radius: 9px; background: #eef4ff; color: #3538cd; display: inline-flex; align-items: center; justify-content: center; flex: none; margin-top: 1px; }
    .hr-tile strong { display: block; font-size: 13.5px; color: #101828; }
    .hr-tile span.d { display: block; font-size: 12px; color: #667085; line-height: 1.35; }
    .hr-badge { position: absolute; top: -8px; right: 8px; background: #d92d20; color: #fff; font-size: 11px; font-weight: 700; border-radius: 999px; padding: 1px 8px; }
    @media (max-width: 600px) { .hr-tiles { grid-template-columns: 1fr; } .hr-card { padding: 14px; } }
</style>
<div class="hr-card no-print" id="home_reports">
    <div class="hr-head">
        <h2 class="hr-title"><i class="fas fa-chart-pie" style="color:#3538cd;"></i> {{ __('home_reports.title') }}</h2>
        <span>
            @if (\App\Utils\Ai\BusinessAssistant::available(auth()->user(), session('user.business_id')))
                <a href="#" data-pi-ask="" id="home_reports_ask" style="margin-right:12px;"><span aria-hidden="true">✨</span> {{ __('ai.ask_btn') }}</a>
            @endif
            <a href="{{ url('reports/guide') }}">{{ __('rguide.menu') }} &rarr;</a>
        </span>
    </div>
    @if ($hr_fig)
        <div class="hr-figs">
            <a class="hr-fig" id="home_reports_sales" href="{{ url('reports/financial-summary?period=this_month') }}">
                <div class="l">{{ __('home_reports.sales_month') }}</div>
                <div class="v">{{ $hr_tu->num_f($hr_fig['sales'], true) }}</div>
                <div class="s">{!! $hr_delta($hr_fig['sales_change']) !!} {{ __('home_reports.vs', ['from' => $hr_fig['prev_from']->format('d/m'), 'to' => $hr_fig['prev_to']->format('d/m')]) }}</div>
            </a>
            <a class="hr-fig" id="home_reports_profit" href="{{ url('reports/profit-loss?start_date=' . $hr_fig['from']->format('Y-m-d') . '&end_date=' . $hr_fig['to']->format('Y-m-d')) }}">
                <div class="l">{{ __('home_reports.profit_month') }}</div>
                <div class="v {{ $hr_fig['profit'] < 0 ? 'hr-down' : '' }}">{{ $hr_tu->num_f($hr_fig['profit'], true) }}</div>
                <div class="s">{!! $hr_delta($hr_fig['profit_change']) !!} @if ($hr_fig['margin'] !== null) · {{ __('home_reports.margin', ['pct' => number_format($hr_fig['margin'], 1)]) }} @endif</div>
            </a>
        </div>
        @if (! empty($hr_fig['unreliable']))
            <div class="hr-warn" id="home_reports_unreliable">
                <i class="fas fa-exclamation-triangle"></i> {{ __('home_reports.unreliable', ['amount' => $hr_tu->num_f($hr_fig['unreliable'], true)]) }}
                <a href="{{ $hr_fig['check_url'] }}">{{ __('home_reports.unreliable_fix') }} &rarr;</a>
            </div>
        @endif
    @endif
    <div class="hr-tiles">
        @foreach ($hr_tiles as $t)
            <a class="hr-tile" href="{{ $t['url'] }}" data-key="{{ $t['key'] }}">
                @if ($t['badge'])<span class="hr-badge">{{ $t['badge'] }}</span>@endif
                <i class="fas {{ $t['icon'] }}"></i>
                <span><strong>{{ $t['name'] }}</strong><span class="d">{{ $t['sub'] }}</span></span>
            </a>
        @endforeach
    </div>
</div>
@endif
