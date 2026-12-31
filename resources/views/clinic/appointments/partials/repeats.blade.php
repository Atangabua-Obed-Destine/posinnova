{{-- how often the doctor comes: every week, some weeks of the month, chosen dates (App\Utils\VisitingDays) --}}
@php
    $V = \App\Utils\VisitingDays::class;
    $mine = (int) old('user_id') === (int) $id;
    $rep = $mine ? old('repeats', 'week') : 'week';
    $dates = $mine ? array_values(array_filter((array) old('dates', []))) : [];
@endphp
<div class="vd-rep" data-vd>
    <div class="vd-ch" role="radiogroup" aria-label="{{ __('visiting.how_often') }}">
        @foreach (['week', 'month', 'date'] as $r)<label><input type="radio" name="repeats" value="{{ $r }}" {{ $rep === $r ? 'checked' : '' }}> {{ __('visiting.rep_' . $r) }}</label>@endforeach
    </div>
    <div data-vd-if="month" {{ $rep === 'month' ? '' : 'hidden' }}>
        <b>@lang('visiting.which_weeks')</b>
        <div class="vd-ch">@foreach (['1', '2', '3', '4', 'L'] as $w)<label><input type="checkbox" name="weeks[]" value="{{ $w }}" {{ $mine && in_array($w, (array) old('weeks', [])) ? 'checked' : '' }}> {{ __('visiting.nth_' . $w) }}</label>@endforeach</div>
        <b>@lang('visiting.which_months')</b> <small class="text-muted">@lang('visiting.which_months_h')</small>
        <div class="vd-ch">@foreach (range(1, 12) as $m)<label><input type="checkbox" name="months[]" value="{{ $m }}" {{ $mine && in_array($m, (array) old('months', [])) ? 'checked' : '' }}> {{ $V::month($m, true) }}</label>@endforeach</div>
    </div>
    <div data-vd-if="date" {{ $rep === 'date' ? '' : 'hidden' }}>
        <b>@lang('visiting.which_dates')</b>
        <div class="vd-dates">
            @for ($i = 0; $i < max(2, count($dates)); $i++)<input type="date" name="dates[]" class="form-control input-sm" aria-label="{{ __('visiting.which_dates') }}" min="{{ \Carbon::today()->toDateString() }}" value="{{ $dates[$i] ?? '' }}">@endfor
            <button type="button" class="btn btn-sm btn-default" data-vd-more><i class="fas fa-plus"></i> @lang('visiting.more_dates')</button>
        </div>
    </div>
</div>
