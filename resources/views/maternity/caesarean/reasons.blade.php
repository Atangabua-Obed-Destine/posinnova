{{-- Why a caesarean: reasons to tick, and a few words. $c (what is already written, or null), $id --}}
@php $cs_has = (array) optional($c)->reasons; @endphp
<div class="th-q" data-f="reasons">
    <div class="q" id="{{ $id }}_rq">@lang('caesar.why') *</div>
    <div class="mc-mute">@lang('caesar.why_h')</div>
    <div class="mc-ch cs-why" role="group" aria-labelledby="{{ $id }}_rq">
        @foreach (\App\Utils\CaesareanCare::REASONS as $r)<label><input type="checkbox" name="reasons[]" value="{{ $r }}" {{ in_array($r, $cs_has, true) ? 'checked' : '' }}>{{ __('caesar.r_' . $r) }}</label>@endforeach
    </div>
    <div class="err" role="alert"></div>
</div>
<div class="form-group" data-f="words"><label for="{{ $id }}_w">@lang('caesar.words')</label>
    <input type="text" class="form-control" name="words" id="{{ $id }}_w" maxlength="480" value="{{ optional($c)->words }}"><div class="err" role="alert"></div></div>
