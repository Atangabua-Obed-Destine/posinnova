{{-- PosInnova: a stay service (injection, dressing...) charged on the stay; used by the bill and by staff who do not see the bill. $a, $services --}}
<div class="modal fade" id="ib_service_modal" tabindex="-1" role="dialog" aria-labelledby="ib_service_title">
    <div class="modal-dialog" role="document">
        <form method="POST" action="{{ action([\App\Http\Controllers\AdmissionController::class, 'addService'], [$a->id]) }}" class="modal-content" data-record-confirm="default">
            @csrf
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button>
                <h4 class="modal-title" id="ib_service_title">@lang('inpatient.add_service')</h4>
            </div>
            <div class="modal-body">
                <div class="form-group">
                    <label for="ib_service_id">@lang('inpatient.service')</label>
                    <select class="form-control" id="ib_service_id" name="service_id" required data-confirm-label="@lang('inpatient.service')">
                        @foreach($services as $s)<option value="{{ $s->id }}" data-price="{{ (float) $s->price }}">{{ $s->name }} · @format_currency($s->price)</option>@endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="ib_service_qty">@lang('inpatient.quantity')</label>
                    <input type="number" class="form-control" id="ib_service_qty" name="quantity" value="1" min="1" step="1" required data-confirm-label="@lang('inpatient.quantity')">
                </div>
                <div class="form-group">
                    <label for="ib_service_note">@lang('inpatient.note')</label>
                    <input type="text" class="form-control" id="ib_service_note" name="note" maxlength="120">
                </div>
                <p class="ib-meta">@lang('inpatient.charges'): <b id="ib_service_total"></b></p>
                <input type="hidden" id="ib_service_amount" data-confirm-amount value="0">
            </div>
            <div class="modal-footer">
                <button type="submit" class="tw-dw-btn tw-bg-green-600 tw-text-white tw-border-none">@lang('messages.save')</button>
                <button type="button" class="tw-dw-btn tw-dw-btn-outline" data-dismiss="modal">@lang('messages.close')</button>
            </div>
        </form>
    </div>
</div>
