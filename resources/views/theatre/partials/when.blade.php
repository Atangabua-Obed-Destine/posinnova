{{-- "now" or another time (24 hours, lists): sent as "at" --}}
<div class="form-group th-when" style="margin-bottom:0">
    <label>@lang('theatre.when_done')</label>
    <div class="mc-ch" style="margin-top:4px">
        <label><input type="radio" name="at_k" value="now" checked>{{ ! empty($keep) ? $keep : __('theatre.now') }}</label>
        <label><input type="radio" name="at_k" value="other">@lang('theatre.other_time')</label>
    </div>
    <div class="mc-at" style="display:none">
        <select class="form-control at-d" aria-label="@lang('theatre.day')">@foreach (['today', 'yesterday', 'days_ago'] as $i => $k)<option value="{{ now()->subDays($i)->toDateString() }}">{{ __('theatre.' . $k) }}</option>@endforeach</select>
        <select class="form-control at-h" aria-label="@lang('theatre.hour')">@for ($i = 0; $i < 24; $i++)<option {{ $i === now()->hour ? 'selected' : '' }}>{{ sprintf('%02d', $i) }}</option>@endfor</select><b>:</b>
        <select class="form-control at-m" aria-label="@lang('theatre.minutes')">@for ($i = 0; $i < 60; $i += 5)<option {{ $i === 5 * intdiv(now()->minute, 5) ? 'selected' : '' }}>{{ sprintf('%02d', $i) }}</option>@endfor</select>
    </div>
    <div class="err" data-f="at"></div>
</div>
