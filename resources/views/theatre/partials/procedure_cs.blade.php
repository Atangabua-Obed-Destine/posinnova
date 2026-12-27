{{-- PosInnova: is this operation a caesarean? The birth is then written from it (App\Utils\CaesareanCare). $procedure or none --}}
@if (\App\Utils\CaesareanCare::ready())
    <div class="form-group">
        <input type="hidden" name="cs_asked" value="1">
        <label style="font-weight:600"><input type="checkbox" name="is_caesarean" value="1" {{ ! empty($procedure->is_caesarean) ? 'checked' : '' }}> @lang('caesar.is_one')</label>
        <p class="help-block" style="margin-bottom:0">@lang('caesar.is_one_h')</p>
    </div>
@endif
