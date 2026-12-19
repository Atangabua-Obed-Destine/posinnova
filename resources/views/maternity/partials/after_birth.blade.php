{{-- PosInnova: the minutes after the birth, on the birth record: the baby needed help to breathe; the medicine against
     bleeding (the third stage); what was taken for it from the labour ward's cupboard. Uses $ward, $cupboard, $in_care. --}}
@include('maternity.labour.partials.style')
@component('components.widget', ['class' => 'box-solid', 'title' => __('labour.after_birth')])
    <div id="del_after_birth">
        <label class="lb-chip" style="display:block;margin-bottom:10px"><input type="checkbox" name="needed_help" value="1" id="del_needed_help" @if (old('needed_help')) checked @endif style="position:static;opacity:1;width:20px;height:20px;vertical-align:-4px;margin-right:6px">
            <b>@lang('labour.needed_help')</b></label>
        <p class="help-block" style="margin-top:-6px">@lang('labour.needed_help_h')</p>

        <div class="form-group" style="margin-top:12px">
            <label>@lang('labour.ut_title')</label>
            <div class="lb-chips" role="radiogroup" id="del_uterotonic">
                @foreach (\App\Http\Controllers\DeliveryController::UTEROTONICS as $u)
                    <label class="lb-chip {{ $u === 'none' ? 'bad' : '' }}"><input type="radio" name="uterotonic" value="{{ $u }}" @if (old('uterotonic') === $u) checked @endif><span>@lang('labour.ut_' . $u)</span></label>
                @endforeach
            </div>
            <p class="help-block">@lang('labour.ut_help')</p>
        </div>
        <div class="form-group" id="del_ut_min_box" style="max-width:240px">
            <label for="del_ut_min">@lang('labour.ut_min')</label>
            <input type="number" inputmode="numeric" min="0" max="60" class="form-control" id="del_ut_min" name="uterotonic_min" value="{{ old('uterotonic_min', 1) }}">
        </div>
        @if (! empty($ward) && ! empty($cupboard))
            @include('maternity.labour.partials.cupboard', ['cbWard' => $ward, 'cbRows' => $cupboard, 'cbInCare' => $in_care, 'cbBid' => $ward->business_id,
                'cbTitle' => __('labour.cb_title_birth', ['ward' => $ward->name]), 'cbId' => 'del_cupboard', 'cbHelp' => __('labour.cb_help_birth')])
        @endif
    </div>
@endcomponent
