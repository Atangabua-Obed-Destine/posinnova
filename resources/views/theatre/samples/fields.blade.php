{{-- what a piece is: $id (prefix), $words (first words) --}}
@php $Pc = \App\Utils\TissueCare::class; @endphp
<div class="row">
    <div class="col-sm-9 col-xs-8"><div class="form-group" data-f="piece"><label for="{{ $id }}_p">@lang('tissue.piece') *</label><input type="text" name="piece" id="{{ $id }}_p" class="form-control" maxlength="150" value="{{ $words ?? '' }}" placeholder="@lang('tissue.piece_ph')"><div class="err" role="alert"></div></div></div>
    <div class="col-sm-3 col-xs-4"><div class="form-group" data-f="pots"><label for="{{ $id }}_n">@lang('tissue.pots')</label><input type="text" inputmode="numeric" name="pots" id="{{ $id }}_n" class="form-control" maxlength="2" value="1"><div class="err" role="alert"></div></div></div>
</div>
<div class="form-group" data-f="plan" role="radiogroup" aria-label="@lang('tissue.plan')"><b>@lang('tissue.plan') *</b><div class="mc-ch">@foreach ($Pc::PLANS as $k)<label><input type="radio" name="plan" value="{{ $k }}" {{ $k === 'lab' ? 'checked' : '' }}>{{ __('tissue.p_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
<div data-if="plan=lab">
    <div class="form-group" data-f="exam" role="radiogroup" aria-label="@lang('tissue.exam')"><b>@lang('tissue.exam') *</b><div class="mc-ch">@foreach ($Pc::EXAMS as $k)<label><input type="radio" name="exam" value="{{ $k }}" {{ $k === 'histo' ? 'checked' : '' }}>{{ __('tissue.x_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
    <div class="form-group" data-f="kept_in" role="radiogroup" aria-label="@lang('tissue.kept')"><b>@lang('tissue.kept') *</b><div class="mc-ch">@foreach ($Pc::KEPT as $k)<label><input type="radio" name="kept_in" value="{{ $k }}">{{ __('tissue.k_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
    <div class="form-group" data-f="looking"><label for="{{ $id }}_l">@lang('tissue.looking')</label><input type="text" name="looking" id="{{ $id }}_l" class="form-control" maxlength="500" placeholder="@lang('tissue.looking_ph')"><div class="err" role="alert"></div></div>
    <div class="form-group mc-ch"><label class="b"><input type="checkbox" name="worry" value="1">@lang('tissue.worry')</label></div>
</div>
