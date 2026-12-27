{{-- what the doctor says of the wound. $id. (.wd-o1: an infection is open; .wd-o0: none) --}}
<div class="form-group" data-f="judged" role="radiogroup" aria-label="@lang('wound.judged_q')"><b>@lang('wound.judged_q')</b><div class="mc-ch">
    @foreach ([['fine', 'o0', 'j_fine'], ['watch', 'o0', 'j_watch'], ['infected', 'o0', 'j_infected'], ['infected', 'o1', 'j_still'], ['healed', 'o1', 'j_healed'], ['fine', 'o1', 'j_never']] as [$k, $o, $t])<label class="wd-{{ $o }} {{ $k === 'infected' ? 'b' : '' }}"><input type="radio" name="judged" value="{{ $k }}">{{ __('wound.' . $t) }}</label>@endforeach
</div><div class="err" role="alert"></div></div>
<div data-wif="judged=infected">
    <div class="form-group" data-f="depth" role="radiogroup" aria-label="@lang('wound.depth')"><b>@lang('wound.depth') *</b><div class="mc-ch wd-col">@foreach (\App\Utils\WoundCare::DEPTHS as $k)<label><input type="radio" name="depth" value="{{ $k }}"><span>{{ __('wound.d_' . $k) }}<small>{{ __('wound.dh_' . $k) }}</small></span></label>@endforeach</div><div class="err" role="alert"></div></div>
</div>
<div data-wif="judged=fine,watch,infected,healed"><div class="form-group" data-f="judged_words"><label for="{{ $id }}_w">@lang('wound.words')</label><textarea name="judged_words" id="{{ $id }}_w" class="form-control" rows="2" maxlength="500" placeholder="@lang('wound.words_ph')"></textarea><div class="err" role="alert"></div></div></div>
<div data-wif="judged=watch,infected"><div class="form-group" data-f="again_on"><label for="{{ $id }}_a">@lang('wound.again_on')</label><input type="date" name="again_on" id="{{ $id }}_a" class="form-control" style="max-width:220px" min="{{ today()->addDay()->toDateString() }}"><div class="err" role="alert"></div></div></div>
<div data-wif="judged=infected"><div class="row">
    <div class="col-sm-6"><div class="form-group" data-f="infected_on"><label for="{{ $id }}_i">@lang('wound.infected_on')</label><input type="date" name="infected_on" id="{{ $id }}_i" class="form-control" max="{{ today()->toDateString() }}"><p class="help-block" style="margin-bottom:0">@lang('wound.infected_on_h')</p><div class="err" role="alert"></div></div></div>
    <div class="col-sm-6"><div class="form-group" data-f="germ"><label for="{{ $id }}_g">@lang('wound.germ')</label><input type="text" name="germ" id="{{ $id }}_g" class="form-control" maxlength="150" placeholder="@lang('wound.germ_ph')"><div class="err" role="alert"></div></div></div>
</div></div>
