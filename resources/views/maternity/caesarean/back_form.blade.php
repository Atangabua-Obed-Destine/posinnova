{{-- "Not needed any more": why. $cs_c, $fid --}}
<form class="th-form" id="{{ $fid }}" style="display:none;margin-top:10px;font-weight:400;color:#1f2937" autocomplete="off" data-url="{{ url('caesareans/' . $cs_c->id . '/back') }}">
    <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
    <div class="form-group" data-f="note"><label for="{{ $fid }}_n">@lang('caesar.back_why')</label>
        <input type="text" name="note" id="{{ $fid }}_n" class="form-control" maxlength="240" placeholder="@lang('caesar.back_ph')"><div class="err" role="alert" style="color:#b42318;font-weight:600"></div></div>
    <p class="mc-mute">@lang('caesar.back_h')</p>
    <button type="submit" class="btn btn-warning th-save" style="min-height:42px">@lang('caesar.back')</button>
</form>
