@extends('layouts.app')
@section('title', $c->name . ' · ' . __('cgrowth.title'))
@php
    $cl = app()->getLocale() === 'fr' ? ' :' : ':';
    $G = \App\Utils\ChildGrowth::class;
    $R = \App\Utils\Registers::class;
    $born = $R::born($c);
    $sex = $R::sex($c);
    $phone = $R::phone($c);
    $ended = $state && $state->ended_at;
    $dead = $R::dead($c);
    $over = $born && $G::age($born, now()) >= $G::MAX_DAYS;
    $zc = fn ($z, $low = -2) => $z === null ? 'none' : ($z < -3 || $z > 3 ? 'danger' : ($z < $low || $z > 2 ? 'warn' : ''));
    $zt = fn ($z) => $z === null ? '–' : ($z > 0 ? '+' : '') . number_format($z, 1);
    $days = $state && $state->next_due ? (int) today()->diffInDays($state->next_due, false) : null;
    $mother = optional($c->patientDetails)->mother_contact_id ? \App\Contact::find($c->patientDetails->mother_contact_id) : null;
    $charts = [];
    if ($sex && $born) {
        $charts['wfa'] = $G::points($c, $live, 'wfa');
        $charts['hfa'] = $G::points($c, $live, 'hfa');
        $charts['wfh'] = $G::points($c, $live, 'wfh');
        $charts['hcfa'] = $G::points($c, $live, 'hcfa');
    }
@endphp

@section('content')
@include('maternity.labour.partials.style')
@include('child_growth.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $c->name }}
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('cgrowth.title')</small></h1>
</section>
<section class="content">
    <div class="lb-card {{ $last && $G::urgent($last) ? 'danger' : ($last && in_array($last->status, ['sam', 'mam'], true) ? 'warn' : '') }}" id="gr_state">
        <p class="lb-meta">{{ $R::line($c, false) }}@if ($phone) · {{ $phone }}@endif
            @if ($mother) · @lang('cgrowth.mother'){{ $cl }} {{ $mother->name }}@endif
            · <a href="{{ url('child-growth/child/' . $c->id . '/card') }}" target="_blank" id="gr_card_link"><i class="fa fa-print"></i> @lang('cgrowth.card')</a>
            @if (\App\Utils\Registers::may('vaccine'))· <a href="{{ url('registers/vaccines/card/' . $c->id) }}" id="gr_vac_link"><i class="fa fa-syringe"></i> @lang('cgrowth.vac_card')</a>@endif</p>
        @if (! $born || ! $sex)
            <div class="alert alert-warning" style="margin:8px 0">@lang('cgrowth.err_profile') <a href="{{ url('patients/' . $c->id . '/edit') }}">@lang('messages.edit')</a></div>
        @endif
        @if ($dead)<div class="alert alert-danger" style="margin:8px 0">@lang('cgrowth.err_dead')</div>@endif
        @if ($over && ! $dead)<p class="lb-meta"><b>@lang('cgrowth.over5')</b></p>@endif
        @if ($last)
            <h3 style="margin-top:8px">{{ __('cgrowth.last', ['date' => $last->measured_at->format('d/m/Y H:i')]) }}</h3>
            <p style="margin:4px 0">
                @if ($last->weight_kg)<b style="font-size:17px">{{ $G::kg($last->weight_kg) }}</b>@endif
                @if ($last->height_cm) · <b>{{ (float) $last->height_cm }} cm</b> <span class="text-muted">({{ __($last->lying ? 'cgrowth.lying' : 'cgrowth.standing') }})</span>@endif
                @if ($last->muac_mm) · @lang('cgrowth.f_muac_mm') <span class="gr-tape {{ $G::tape($last->muac_mm) }}">{{ $last->muac_mm }} mm</span>@endif
                @if ($last->head_cm) · @lang('cgrowth.z_hcz') {{ (float) $last->head_cm }} cm @endif
            </p>
            <p style="margin:4px 0" id="gr_z">
                <span class="gr-z {{ $zc($last->waz) }}" title="@lang('cgrowth.z_waz_h')">@lang('cgrowth.z_waz') {{ $zt($last->waz) }}</span>
                <span class="gr-z {{ $zc($last->haz) }}" title="@lang('cgrowth.z_haz_h')">@lang('cgrowth.z_haz') {{ $zt($last->haz) }}</span>
                <span class="gr-z {{ $last->whz !== null && $last->whz < -2 ? ($last->whz < -3 ? 'danger' : 'warn') : $zc($last->whz) }}" title="@lang('cgrowth.z_whz_h')">@lang('cgrowth.z_whz') {{ $zt($last->whz) }}</span>
                @if ($last->hcz !== null)<span class="gr-z {{ $zc($last->hcz) }}">@lang('cgrowth.z_hcz') {{ $zt($last->hcz) }}</span>@endif
            </p>
            @if ($last->status)<p style="margin:4px 0"><span class="lb-place {{ ['sam_c' => 'action', 'sam' => 'action', 'mam' => 'alert', 'ok' => 'ok'][$last->status] }}" id="gr_status">{{ __('cgrowth.st_' . $last->status) }}</span>
                @if ($state && $state->plan)<span class="gr-plan {{ $state->plan }}">{{ __('cgrowth.p_' . $state->plan) }}</span>@endif</p>@endif
            @php $signs = collect($G::signs($last))->except(['sam_c', 'sam', 'mam']); @endphp
            @if ($signs->isNotEmpty())<ul class="lb-signs">@foreach ($signs as $s)<li class="{{ $s['level'] }}">{{ $s['text'] }}</li>@endforeach</ul>@endif
            @if ($state && $state->plan && in_array($state->plan, ['otp', 'tsfp'], true) && $state->plan_since)
                <p class="lb-meta">{{ __('cgrowth.in_treatment', ['date' => $state->plan_since->format('d/m/Y'), 'weight' => $state->plan_weight ? $G::kg($state->plan_weight) : '-']) }}</p>
            @endif
        @else
            <h3 style="margin-top:8px">@lang('cgrowth.never')</h3>
        @endif
        @if ($state && $state->next_due && ! $ended && ! $dead)
            <p><span class="lb-place {{ $days !== null && $days < 0 ? 'action' : ($days !== null && $days <= 7 ? 'alert' : 'ok') }}" id="gr_next">{{ __('cgrowth.next', ['date' => $state->next_due->format('d/m/Y')]) }} · {{ $days > 0 ? trans_choice('cgrowth.in_days', $days, ['n' => $days]) : ($days === 0 ? __('cgrowth.today') : trans_choice('cgrowth.days_late', -$days, ['n' => -$days])) }}</span></p>
        @endif
        @if ($ended)
            <p><span class="lb-place">{{ __('cgrowth.ended', ['date' => $state->ended_at->format('d/m/Y'), 'reason' => __('cgrowth.r_' . $state->end_reason)]) }}</span> {{ $state->end_note }}</p>
        @endif
        @if ($vitA || $worm)
            <div class="gr-sup" id="gr_sup">
                @foreach (['vit_a' => $vitA, 'deworm' => $worm] as $k => $s)
                    @if ($s)<span class="{{ $s['due'] ? 'due' : '' }}">{{ __('cgrowth.sup_' . $k) }}{{ $cl }} {{ $s['due'] ? __('cgrowth.sup_due') : __('cgrowth.sup_given', ['date' => $s['last']->format('d/m/Y')]) }}@if ($s['due'] && $s['last']) ({{ __('cgrowth.sup_last', ['date' => $s['last']->format('d/m/Y')]) }})@endif</span>@endif
                @endforeach
            </div>
        @endif
        <div class="lb-btns" id="gr_actions">
            @if ($rec && ! $dead && ! $over && $born && $sex)<a class="btn btn-primary" id="gr_weigh" href="{{ url('child-growth/child/' . $c->id . '/weigh') }}"><i class="fa fa-weight"></i> @lang('cgrowth.weigh')</a>@endif
            @if ($phone && $state && $state->next_due && ! $ended && ! $dead && ($wa = $R::whatsapp($c->business_id, $phone, $G::message($c, $state->next_due, optional($business)->name))))
                <a class="btn btn-success" id="gr_wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> @lang('cgrowth.whatsapp')</a>
            @endif
        </div>
    </div>

    @if ($charts)
        <div class="lb-sec" id="gr_charts">
            <div class="gr-tabs" role="tablist">
                @foreach (['wfa', 'hfa', 'wfh', 'hcfa'] as $i => $k)
                    <button type="button" class="{{ $i === 0 ? 'on' : '' }}" data-chart="gr_c_{{ $k }}" role="tab">{{ __('cgrowth.ch_' . $k) }}</button>
                @endforeach
            </div>
            @foreach (['wfa', 'hfa', 'wfh', 'hcfa'] as $i => $k)
                <div class="gr-pane" data-pane="gr_c_{{ $k }}" @if ($i) style="display:none" @endif>
                    @include('child_growth.partials.chart', ['gInd' => $k, 'gSex' => $sex, 'gPoints' => $charts[$k], 'gTitle' => __('cgrowth.ch_' . $k . '_t', ['sex' => __('cgrowth.sex_' . $sex)]), 'gId' => 'gr_c_' . $k])
                </div>
            @endforeach
            <p class="text-muted" style="margin:0 0 8px">@lang('cgrowth.chart_help')</p>
        </div>
    @endif

    <h4 style="margin-top:18px">@lang('cgrowth.history')</h4>
    <div class="table-responsive"><table class="table table-bordered table-condensed lb-tbl" id="gr_history">
        <thead><tr><th style="width:96px">@lang('cgrowth.col_date')</th><th>@lang('cgrowth.col_what')</th><th style="width:130px">@lang('cgrowth.col_by')</th></tr></thead>
        <tbody>
        @forelse ($visits->reverse() as $v)
            @php
                $bits = [];
                if ($v->weight_kg) { $bits[] = $G::kg($v->weight_kg); }
                if ($v->height_cm) { $bits[] = (float) $v->height_cm . ' cm (' . __($v->lying ? 'cgrowth.lying' : 'cgrowth.standing') . ')'; }
                if ($v->muac_mm) { $bits[] = __('cgrowth.f_muac_mm') . ' ' . $v->muac_mm . ' mm'; }
                if ($v->head_cm) { $bits[] = __('cgrowth.z_hcz') . ' ' . (float) $v->head_cm . ' cm'; }
                if ($v->oedema !== null) { $bits[] = __('cgrowth.oed_short') . ' ' . ($v->oedema === '0' ? __('cgrowth.oed_none') : $v->oedema); }
                $zs = collect(['waz', 'haz', 'whz', 'hcz'])->filter(fn ($k) => $v->$k !== null)->map(fn ($k) => __('cgrowth.z_' . $k) . ' ' . $zt($v->$k))->implode(' · ');
                $more = [];
                if ($v->feeding) { $more[] = __('cgrowth.fd_' . $v->feeding); }
                if ($v->appetite) { $more[] = __('cgrowth.ap_' . $v->appetite); }
                if ($v->vit_a) { $more[] = __('cgrowth.given_vita'); }
                if ($v->deworm) { $more[] = __('cgrowth.given_worm'); }
                if ($v->rutf) { $more[] = trans_choice('cgrowth.given_rutf', $v->rutf, ['n' => $v->rutf]); }
                if ($v->plan) { $more[] = __('cgrowth.p_' . $v->plan); }
                if ($v->exit === 'cured') { $more[] = __('cgrowth.exit_cured'); }
                if ($v->next_due) { $more[] = __('cgrowth.next', ['date' => $v->next_due->format('d/m/Y')]); }
            @endphp
            <tr id="gv{{ $v->id }}" class="{{ $v->struck_at ? 'lb-struck' : '' }}">
                <td><b>{{ $v->measured_at->format('d/m/Y') }}</b><br><span class="text-muted">{{ $v->measured_at->format('H:i') }} · {{ $R::ageWords($born, $v->measured_at) }}</span></td>
                <td><b>{{ implode(' · ', $bits) }}</b>@if ($v->status) <span class="lb-place {{ ['sam_c' => 'action', 'sam' => 'action', 'mam' => 'alert', 'ok' => 'ok'][$v->status] }}">{{ __('cgrowth.st_' . $v->status) }}</span>@endif
                    @if ($zs)<br>{{ $zs }}@endif
                    @if (! empty($v->danger))<br><span class="lb-bad">{{ __('cgrowth.s_danger', ['what' => implode(', ', array_map(fn ($k) => __('cgrowth.d_' . $k), $v->danger))]) }}</span>@endif
                    @if ($v->trend && $v->trend !== 'up')<br><span class="lb-bad">{{ __('cgrowth.s_' . $v->trend) }}</span>@endif
                    @if ($more)<br>{{ implode(' · ', $more) }}@endif
                    @foreach ((array) $v->warnings as $w)<br><span class="lb-bad"><i class="fa fa-exclamation-triangle"></i> {{ $w }}</span>@endforeach
                    @if ($v->note)<br><i>{{ $v->note }}</i>@endif
                    @if ($v->struck_at)<br><span class="why">{{ __('cgrowth.struck_line', ['who' => optional($v->struckBy)->user_full_name, 'why' => $v->struck_reason]) }}</span>@endif
                </td>
                <td>{{ optional($v->recordedBy)->user_full_name }}
                    @if ($rec && ! $v->struck_at && (int) $v->recorded_by === (int) auth()->id())
                        <details class="gr-strike"><summary style="cursor:pointer;color:#d92d20">@lang('cgrowth.strike')</summary>
                            <form method="POST" action="{{ url('child-growth/visits/' . $v->id . '/strike') }}">
                                @csrf
                                <input type="text" name="strike_reason" class="form-control input-sm" required minlength="3" maxlength="255" placeholder="@lang('cgrowth.strike_why')" aria-label="@lang('cgrowth.strike_why')">
                                <button type="submit" class="btn btn-xs btn-danger" style="margin-top:4px">@lang('cgrowth.strike')</button>
                            </form>
                        </details>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="3" class="text-muted">@lang('cgrowth.no_visits')</td></tr>
        @endforelse
        </tbody>
    </table></div>

    @if ($rec && $state && ! $ended)
        <details class="lb-sec" id="gr_end" style="margin-top:18px" @if (old('end_reason')) open @endif>
            <summary style="cursor:pointer;font-weight:700;padding:4px 0 10px">@lang('cgrowth.end')</summary>
            <p class="text-muted">@lang('cgrowth.end_help')</p>
            <form method="POST" action="{{ url('child-growth/child/' . $c->id . '/end') }}" id="gr_end_form">
                @csrf
                <div class="lb-chips" role="radiogroup" style="margin-bottom:10px">
                    @foreach ($G::END as $r)<label class="lb-chip"><input type="radio" name="end_reason" value="{{ $r }}" @if (old('end_reason') === $r) checked @endif><span>@lang('cgrowth.r_' . $r)</span></label>@endforeach
                </div>
                <div class="form-group"><label for="gr_end_note">@lang('cgrowth.end_note')</label>
                    <input type="text" class="form-control" id="gr_end_note" name="end_note" maxlength="255" value="{{ old('end_note') }}"></div>
                <button type="submit" class="btn btn-warning" id="gr_end_go">@lang('cgrowth.end')</button>
            </form>
        </details>
    @endif
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('.gr-tabs button').on('click', function () {
        var id = $(this).attr('data-chart');
        $('.gr-tabs button').removeClass('on'); $(this).addClass('on');
        $('.gr-pane').hide(); $('.gr-pane[data-pane=' + id + ']').show();
    });
});
</script>
@endsection
