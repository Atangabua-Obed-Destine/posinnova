@if (! empty($cost_check) && ($cost_check['zero_cost_value'] > 0 || $cost_check['suspect_products'] > 0 || ($cost_check['uncosted_value'] ?? 0) > 0))
    {{-- PosInnova: costs that make this profit wrong (BusinessInsights::costCheck): sales from stock with no
         purchase price (counted as 100% profit), purchase prices typed far above the selling price --}}
    @php $plu = new \App\Utils\Util(); @endphp
    <div class="col-xs-12">
        <div id="pl_cost_warning" style="border:1px solid #fecdca;background:#fef3f2;color:#912018;border-radius:10px;padding:10px 14px;margin-bottom:14px;font-size:13.5px;">
            <i class="fas fa-exclamation-triangle"></i>
            @if ($cost_check['zero_cost_value'] > 0)
                <strong>{{ __('insights.pl_warn_title') }}</strong>
                {{ trans_choice('insights.pl_warn_text', $cost_check['zero_cost_products'], ['n' => $cost_check['zero_cost_products'], 'amount' => $plu->num_f($cost_check['zero_cost_value'], true)]) }}
            @endif
            @if (($cost_check['uncosted_value'] ?? 0) > 0)
                <strong>{{ __('insights.warn_unc_title') }}</strong>
                {{ trans_choice('insights.warn_unc_text', $cost_check['uncosted_products'], ['n' => $cost_check['uncosted_products'], 'amount' => $plu->num_f($cost_check['uncosted_value'], true)]) }}
            @endif
            @if ($cost_check['suspect_products'] > 0)
                <strong>{{ __('insights.warn_suspect_title') }}</strong>
                {{ trans_choice('insights.warn_suspect_text', $cost_check['suspect_products'], ['n' => $cost_check['suspect_products'], 'amount' => $plu->num_f($cost_check['suspect_loss'], true)]) }}
            @endif
            <a href="{{ $cost_check['link'] }}" class="no-print" style="font-weight:700;white-space:nowrap;">{{ __('insights.pl_warn_link') }} &rarr;</a>
        </div>
    </div>
@endif
<div class="col-md-6">
    @component('components.widget')
        @include('report.partials.opening_stock_report_table')
    @endcomponent
</div>

<div class="col-md-6">
    @component('components.widget')
        @include('report.partials.clossing_stock_report_table')
    @endcomponent
</div>
<br>
<div class="col-xs-12">
    @component('components.widget')
        @include('report.partials.net_gross_profit_report_details')
    @endcomponent
</div>
