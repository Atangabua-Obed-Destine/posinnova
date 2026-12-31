@include('medicine_chart.print_head', ['title' => __('campaign.report') . ': ' . $c->name, 'sub' => $c->number . ' · ' . $c->starts_on->format('d/m/Y') . ($c->ends_on->eq($c->starts_on) ? '' : ' – ' . $c->ends_on->format('d/m/Y')) . ($c->place ? ' · ' . $c->place : ''), 'back' => url('campaigns/' . $c->id . '/report')])
<style>h3 { margin: 14px 0 5px; font-size: 14px; break-after: avoid; } .num { width: auto; min-width: 55%; } .num td:not(:first-child), .num th:not(:first-child), .num tr + tr th { text-align: right; }</style>
<p class="no-print" style="text-align:center"><a href="?lang=en">English</a> · <a href="?lang=fr">Français</a></p>
<p>{{ collect([$c->partner ? __('campaign.with', ['who' => $c->partner]) : null, $c->lead ? __('campaign.led_by', ['who' => trim($c->lead->user_full_name)]) : null, $c->team])->filter()->implode(' · ') }}</p>
<p style="font-size:14px"><b>{{ $x['people'] }}</b> @lang('campaign.people'){{ $c->target ? ' ' . __('campaign.target_of', ['n' => $c->target]) : '' }}</p>
@include('campaigns.numbers', ['tb' => 'num'])
<table style="margin-top:22px;break-inside:avoid"><tbody><tr><td style="height:64px;width:50%">@lang('campaign.sign_lead')</td><td>@lang('campaign.sign_head')</td></tr></tbody></table>
</body></html>
