{{-- PosInnova: the nurse puts an unidentified person right at once (a wrong sex sent him to the women's ward), or gives
     the name when papers or the family are found. $visit, $pd (patient details). ClinicEmergencyController::person --}}
<div class="modal fade" id="em_person_modal" tabindex="-1" role="dialog" aria-labelledby="em_person_t">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <form method="POST" action="{{ action([\App\Http\Controllers\ClinicEmergencyController::class, 'person'], [$visit->id]) }}">
                @csrf
                <div class="modal-header">
                    <button type="button" class="close" data-dismiss="modal" aria-label="{{ __('messages.close') }}">&times;</button>
                    <h4 class="modal-title" id="em_person_t">@lang('wardcare.correct_person')</h4>
                </div>
                <div class="modal-body">
                    <p class="text-muted">@lang('wardcare.correct_help')</p>
                    <div class="row">
                        <div class="col-sm-7"><div class="form-group">
                            <label for="ep_name">@lang('wardcare.real_name')</label>
                            <input type="text" class="form-control" id="ep_name" name="name" maxlength="180" autocomplete="off">
                        </div></div>
                        <div class="col-sm-5"><div class="form-group">
                            <label for="ep_phone">@lang('wardcare.phone')</label>
                            <input type="tel" class="form-control" id="ep_phone" name="phone" maxlength="30" inputmode="tel">
                        </div></div>
                        <div class="col-sm-7"><div class="form-group">
                            <label>@lang('emergency.sex')</label>
                            <div style="display:flex;flex-wrap:wrap;gap:4px 16px;min-height:40px;align-items:center">
                                @foreach (['M', 'F', 'U'] as $sx)
                                    <label style="font-weight:600;margin:0;min-height:40px;display:inline-flex;align-items:center;gap:6px;cursor:pointer">
                                        <input type="radio" name="sex" value="{{ $sx }}" {{ ($pd->sex ?: 'U') === $sx ? 'checked' : '' }}> {{ __('emergency.sex_' . $sx) }}</label>
                                @endforeach
                            </div>
                        </div></div>
                        <div class="col-sm-5"><div class="form-group">
                            <label for="ep_age">@lang('emergency.age')</label>
                            <input type="number" class="form-control" id="ep_age" name="age" min="0" max="120" inputmode="numeric" value="{{ $pd->date_of_birth ? \Carbon::parse($pd->date_of_birth)->age : '' }}">
                        </div></div>
                        <div class="col-sm-12"><div class="form-group">
                            <label for="ep_desc">@lang('emergency.description')</label>
                            <input type="text" class="form-control" id="ep_desc" name="description" maxlength="250" value="{{ $pd->unidentified_note }}">
                        </div></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="submit" class="tw-dw-btn tw-dw-btn-primary tw-text-white">@lang('messages.save')</button>
                    <button type="button" class="tw-dw-btn tw-dw-btn-neutral tw-text-white" data-dismiss="modal">@lang('messages.close')</button>
                </div>
            </form>
        </div>
    </div>
</div>
