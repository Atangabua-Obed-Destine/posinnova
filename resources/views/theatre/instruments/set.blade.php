{{-- a set: $s (or null), $fid, $procedures --}}
<form class="th-form st-f" id="{{ $fid }}" data-url="{{ url('theatre/instruments/sets' . ($s ? '/' . $s->id : '')) }}" style="display:none;margin-top:12px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
    <div class="row">
        <div class="col-sm-8"><div class="form-group" data-f="name"><label for="{{ $fid }}_n">@lang('sterile.name') *</label><input type="text" name="name" id="{{ $fid }}_n" class="form-control" maxlength="120" value="{{ optional($s)->name }}" placeholder="@lang('sterile.set_ph')"><div class="err" role="alert"></div></div></div>
        <div class="col-sm-4"><div class="form-group" data-f="pieces"><label for="{{ $fid }}_p">@lang('sterile.pieces')</label><input type="text" inputmode="numeric" name="pieces" id="{{ $fid }}_p" class="form-control" maxlength="3" value="{{ optional($s)->pieces }}"><div class="err" role="alert"></div></div></div>
    </div>
    <div class="form-group"><label for="{{ $fid }}_c">@lang('sterile.content')</label><textarea name="content" id="{{ $fid }}_c" class="form-control" rows="4" maxlength="5000" placeholder="@lang('sterile.content_ph')">{{ optional($s)->content }}</textarea><p class="help-block" style="margin-bottom:0">@lang('sterile.content_h')</p></div>
    @if ($procedures->isNotEmpty())<div class="form-group"><label for="{{ $fid }}_o">@lang('sterile.for_ops')</label><select name="procedure_ids[]" id="{{ $fid }}_o" class="form-control select2" multiple style="width:100%">@foreach ($procedures as $pr)<option value="{{ $pr->id }}" {{ in_array((int) $pr->id, array_map('intval', (array) optional($s)->procedure_ids), true) ? 'selected' : '' }}>{{ $pr->name }}</option>@endforeach</select><p class="help-block" style="margin-bottom:0">@lang('sterile.for_ops_h')</p></div>@endif
    <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
</form>
