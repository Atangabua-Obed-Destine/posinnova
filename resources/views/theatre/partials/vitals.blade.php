<div class="row" style="margin-top:8px">
    @foreach (array_keys(\App\Utils\TheatreSafety::VITALS) as $k)
        <div class="col-xs-6 col-sm-4"><div class="form-group" data-f="{{ $k }}"><label for="{{ $pre . $k }}">{{ __('theatre.v_' . $k) }}</label><input type="text" inputmode="decimal" class="form-control" name="{{ $k }}" id="{{ $pre . $k }}" maxlength="5"><div class="err"></div></div></div>
    @endforeach
</div>
