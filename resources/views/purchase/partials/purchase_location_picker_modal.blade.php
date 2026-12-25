{{-- PosInnova: per-line destination location picker for purchases.
Click-based list (mirrors the POS picker) so the user just taps a location instead of using a dropdown. --}}
<style>
    #pi_purchase_loc_list .pi-place{white-space:normal;padding:12px 14px}
    #pi_purchase_loc_list .pi-place-own{border:2px solid #2563eb;background:#eff5ff}
    #pi_purchase_loc_list .pi-place-say{font-size:12px;color:#5b6472;margin-top:2px}
    .pi-row-location-badge{white-space:normal;text-align:left}
    .pi-row-location-badge.label-warning{display:block !important;width:fit-content;margin:4px auto 2px !important;line-height:1.25}
    .pi-row-location-badge.label-warning + .pi-row-change-location{margin-left:0 !important}
</style>
<div class="modal fade" id="pi_purchase_location_picker_modal" tabindex="-1" role="dialog" aria-labelledby="piPurchaseLocLabel"
    data-own="{{ __('stockbook.this_purchase') }}" data-other="{{ __('stockbook.other_place') }}" data-not="{{ __('stockbook.not_here') }}"
    data-in-stock="{{ __('stockbook.in_stock') }}" data-none="{{ __('stockbook.no_place') }}" data-failed="{{ __('messages.something_went_wrong') }}">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="Close"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="piPurchaseLocLabel">
                    <i class="fa fa-map-marker"></i>
                    @lang('stockbook.pick')
                </h4>
            </div>
            <div class="modal-body">
                <p class="text-muted small">@lang('stockbook.pick_say')</p>
                <h5 id="pi_purchase_loc_product_name" style="margin-top:0;font-weight:600;"></h5>
                <div id="pi_purchase_loc_list" class="list-group" style="margin-top:10px;"></div>
                {{-- internal state --}}
                <input type="hidden" id="pi_pending_product_id">
                <input type="hidden" id="pi_pending_variation_id">
                <input type="hidden" id="pi_editing_row_index" value="">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button>
            </div>
        </div>
    </div>
</div>
