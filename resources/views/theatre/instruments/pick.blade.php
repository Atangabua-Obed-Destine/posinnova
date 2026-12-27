{{-- a set to put in the machine: $s, $pick; the pieces are counted before it goes in --}}
<div class="st-pick" data-f="found_{{ $s->id }}">
    <label><input type="checkbox" name="sets[]" value="{{ $s->id }}" {{ in_array($s->id, $pick, true) ? 'checked' : '' }}><span>{{ $s->name }}<span class="mc-mute">{{ $C::line($s) }}</span></span></label>
    @if ($s->pieces)
        <div class="cnt" style="display:none"><div class="row2"><label for="fd{{ $s->id }}" style="margin:0">@lang('sterile.found')</label><input type="text" inputmode="numeric" name="found[{{ $s->id }}]" id="fd{{ $s->id }}" class="form-control n" maxlength="3" data-n="{{ $s->pieces }}"><span class="mc-mute">{{ __('sterile.of_n', ['n' => $s->pieces]) }}</span>
            <input type="text" name="found_note[{{ $s->id }}]" class="form-control w" maxlength="180" placeholder="@lang('sterile.found_ph')" aria-label="@lang('sterile.found_ph')" style="display:none"></div><div class="err" role="alert"></div>
            @if ($s->content)<details><summary>@lang('sterile.content')</summary><div style="white-space:pre-line">{{ $s->content }}</div></details>@endif</div>
    @elseif ($s->content)<div class="cnt" style="display:none"><details open><summary>@lang('sterile.content')</summary><div style="white-space:pre-line">{{ $s->content }}</div></details></div>@endif
</div>
