{{-- PosInnova: Business Plus beside the plans on sale: a quotation, not a price --}}
<div class="sp-plan" id="sp_plus" style="background:#0b1a2e;border-color:#0b1a2e;color:#fff;">
    <h3 style="color:#fff;">@lang('plans.plus_card_t')</h3>
    <p style="margin:8px 0 18px;color:#c3cede;flex:1;">@lang('plans.plus_card_s')</p>
    <a class="sp-btn" style="background:#e8b54a;color:#0b1a2e !important;" href="{{ route('plus.ask', array_filter(['lang' => request()->lang])) }}">@lang('plans.ask_quote')</a>
</div>
