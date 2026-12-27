{{-- a machine: $m (or null), $fid --}}
<form class="th-form st-f" id="{{ $fid }}" data-url="{{ url('theatre/instruments/machines' . ($m ? '/' . $m->id : '')) }}" style="display:none;margin-top:12px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
    <div class="form-group" data-f="name"><label for="{{ $fid }}_n">@lang('sterile.name') *</label><input type="text" name="name" id="{{ $fid }}_n" class="form-control" maxlength="100" value="{{ optional($m)->name }}" placeholder="@lang('sterile.machine_ph')"><div class="err" role="alert"></div></div>
    <div class="form-group" data-f="kind" role="radiogroup" aria-label="@lang('sterile.kind')"><b>@lang('sterile.kind') *</b><div class="mc-ch">@foreach (\App\Utils\SterileCare::KINDS as $k)<label><input type="radio" name="kind" value="{{ $k }}" {{ optional($m)->kind === $k || (! $m && $k === 'steam') ? 'checked' : '' }}>{{ __('sterile.k_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
    <div class="row">
        <div class="col-xs-6" data-sif="kind=steam,dry"><div class="form-group" data-f="temp"><label for="{{ $fid }}_t">@lang('sterile.temp') *</label><input type="text" inputmode="numeric" name="temp" id="{{ $fid }}_t" class="form-control" maxlength="3" value="{{ optional($m)->temp }}" placeholder="121"><div class="err" role="alert"></div></div></div>
        <div class="col-xs-6" data-sif="kind=steam,dry,chemical"><div class="form-group" data-f="minutes"><label for="{{ $fid }}_m">@lang('sterile.minutes') *</label><input type="text" inputmode="numeric" name="minutes" id="{{ $fid }}_m" class="form-control" maxlength="4" value="{{ optional($m)->minutes }}" placeholder="30"><div class="err" role="alert"></div></div></div>
    </div>
    <p class="mc-mute" data-sif="kind=steam,dry">@lang('sterile.machine_h')</p><p class="mc-mute" data-sif="kind=chemical">@lang('sterile.bath_h')</p>
    @if ($m)<div class="form-group mc-ch"><label class="b"><input type="checkbox" name="off" value="1" {{ $m->is_active ? '' : 'checked' }}>@lang('sterile.off')</label></div>
        <div class="form-group" data-f="off_note" data-sif="off=1"><label for="{{ $fid }}_o">@lang('sterile.off_note') *</label><input type="text" name="off_note" id="{{ $fid }}_o" class="form-control" maxlength="180" value="{{ $m->off_note }}"><div class="err" role="alert"></div></div>@endif
    @include('theatre.partials.ask')
    <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
</form>
