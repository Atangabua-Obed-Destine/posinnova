{{-- the windows of the sterilisation: they serve every line, filled in before they open --}}
@php $C = \App\Utils\SterileCare::class; $st_ch = fn ($name, $list, $pre, $red = []) => collect($list)->map(fn ($k) => '<label class="' . (in_array($k, $red, true) ? 'b' : '') . '"><input type="radio" name="' . $name . '" value="' . $k . '">' . e(__('sterile.' . $pre . $k)) . '</label>')->implode(''); @endphp
@include('theatre.instruments.style')
@foreach (['finish' => 'btn-success', 'fail' => 'btn-danger', 'spoil' => 'btn-danger', 'open' => 'btn-success', 'checked' => 'btn-success'] as $w => $cls)
    @continue($w === 'checked' ? ! $C::mayCheck() : ! $C::mayWork())
    <div class="modal fade th-win mc-win" id="st_{{ $w }}" tabindex="-1" role="dialog" aria-labelledby="st_{{ $w }}_t"><div class="modal-dialog" role="document">
        <form class="modal-content st-f" autocomplete="off" data-url="">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="st_{{ $w }}_t">{{ __('sterile.t_' . $w) }}</h4></div>
            <div class="modal-body"><p class="st-who" style="font-weight:700"></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                @if ($w === 'finish')
                    <div class="form-group" data-f="end" role="radiogroup" aria-label="@lang('sterile.end_q')"><b>@lang('sterile.end_q') *</b><div class="mc-ch">{!! $st_ch('end', ['ok', 'stopped'], 'end_', ['stopped']) !!}</div><div class="err" role="alert"></div></div>
                    <div data-sif="end=ok">
                        <div class="form-group" data-f="strip" role="radiogroup" aria-label="@lang('sterile.strip_q')"><b>@lang('sterile.strip_q') *</b><div class="mc-ch">{!! $st_ch('strip', $C::STRIP, 'strip_', ['no']) !!}</div><p class="help-block" style="margin-bottom:0">@lang('sterile.strip_h')</p><div class="err" role="alert"></div></div>
                        <div class="form-group st-dry" data-f="dry" role="radiogroup" aria-label="@lang('sterile.dry_q')"><b>@lang('sterile.dry_q') *</b><div class="mc-ch">{!! $st_ch('dry', ['yes', 'no'], 'dry_', ['no']) !!}</div><div class="err" role="alert"></div></div>
                    </div>
                    <div class="form-group"><label for="st_fn">@lang('sterile.note')</label><input type="text" name="note" id="st_fn" class="form-control" maxlength="240"></div>
                    @include('theatre.partials.when')
                @elseif ($w === 'fail')
                    <p>@lang('sterile.fail_h')</p>
                    <div class="form-group" data-f="fail_reason" role="radiogroup" aria-label="@lang('sterile.fail_q')"><b>@lang('sterile.fail_q') *</b><div class="mc-ch">{!! $st_ch('fail_reason', $C::FAIL, 'f_') !!}</div><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="fail_note"><label for="st_ff">@lang('sterile.note')</label><input type="text" name="fail_note" id="st_ff" class="form-control" maxlength="240"><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="since" style="margin:0"><label for="st_fs">@lang('sterile.since_q')</label><input type="date" name="since" id="st_fs" class="form-control" style="max-width:220px"><p class="help-block" style="margin-bottom:0">@lang('sterile.since_h')</p><div class="err" role="alert"></div></div>
                @elseif ($w === 'spoil')
                    <div class="form-group" data-f="spoiled" role="radiogroup" aria-label="@lang('sterile.spoil_q')" style="margin:0"><b>@lang('sterile.spoil_q') *</b><div class="mc-ch">{!! $st_ch('spoiled', $C::SPOILED, 'sp_') !!}</div><div class="err" role="alert"></div></div>
                @elseif ($w === 'open')
                    <p class="mc-mute">@lang('sterile.open_h')</p>
                    <div class="form-group" data-f="used_for"><label for="st_of">@lang('sterile.open_for') *</label><input type="text" name="used_for" id="st_of" class="form-control" maxlength="120" placeholder="@lang('sterile.open_ph')"><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="who" style="margin:0"><label for="st_ow">@lang('sterile.open_who') *</label><input type="text" name="who" id="st_ow" class="form-control" maxlength="60" placeholder="@lang('sterile.open_who_ph')"><p class="help-block" style="margin-bottom:0">@lang('sterile.open_who_h')</p><div class="err" role="alert"></div></div><div data-f="sets"><div class="err" role="alert"></div></div>
                @else
                    <div class="form-group" data-f="checked_words" style="margin:0"><label for="st_cw">@lang('sterile.checked_q') *</label><textarea name="checked_words" id="st_cw" class="form-control" rows="2" maxlength="240" placeholder="@lang('sterile.checked_ph')"></textarea><div class="err" role="alert"></div></div>
                @endif
                @include('theatre.partials.ask')
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn {{ $cls }} th-save">@lang('messages.save')</button></div>
        </form></div></div>
@endforeach
@include('theatre.instruments.script')
