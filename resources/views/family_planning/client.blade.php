@extends('layouts.app')
@section('title', $c->name . ' · ' . __('fp.title'))
@php
    $FP = \App\Utils\FamilyPlanning::class;
    $m = $state['method'];
    $ended = $client && $client->ended_at;
    $phone = \App\Utils\Registers::phone($c);
    $age = \App\Utils\Registers::age($c);
    $days = function ($d) {
        if (! $d) { return ''; }
        $n = abs($d['days']);

        return $d['days'] > 0 ? trans_choice('fp.in_days', $n, ['n' => $n]) : ($d['days'] === 0 ? __('fp.today') : trans_choice('fp.days_late', $n, ['n' => $n]));
    };
    $tone = ['upcoming' => 'ok', 'soon' => 'alert', 'late' => 'action', 'lost' => 'action'];
    $go = fn ($a, $method = null) => url('family-planning/client/' . $c->id . '/visit?action=' . $a . ($method ? '&method=' . $method : ''));
@endphp

@section('content')
@include('maternity.labour.partials.style')
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ $c->name }}
        <small class="tw-text-sm md:tw-text-base tw-text-gray-700 tw-font-semibold">@lang('fp.title')</small></h1>
</section>
<section class="content">
    <div class="lb-card {{ $due && in_array($due['state'], ['late', 'lost'], true) ? 'warn' : '' }}" id="fp_state">
        <p class="lb-meta">{{ collect([$age !== null ? trans_choice('fp.years', $age, ['n' => $age]) : null, optional($c->patientDetails)->file_number, $phone])->filter()->implode(' · ') }}
            · <a href="{{ url('family-planning/client/' . $c->id . '/card') }}" target="_blank" id="fp_card_link"><i class="fa fa-print"></i> @lang('fp.card')</a></p>
        @if ($birth && $birth->delivery_date->gt(now()->subYear()))
            <p class="lb-meta">{{ __('fp.birth_line', ['date' => $birth->delivery_date->format('d/m/Y'), 'weeks' => (int) floor($birth->delivery_date->diffInDays(now()) / 7)]) }}</p>
        @endif
        @if ($m)
            <h3 style="margin-top:8px">{{ $FP::label($m) }} <small>{{ __('fp.since', ['date' => $state['since']->format('d/m/Y')]) }}</small></h3>
        @else
            <h3 style="margin-top:8px">@lang('fp.no_method_now')</h3>
        @endif
        @if ($state['next_due'] && ! $ended)
            <p><span class="lb-place {{ $tone[optional($due)['state'] ?? 'upcoming'] ?? '' }}">{{ __('fp.next_visit', ['date' => $state['next_due']->format('d/m/Y')]) }}@if ($due) · {{ $days($due) }}@endif</span></p>
        @endif
        @if ($state['removal_due'])
            <p><span class="lb-place {{ $out ? 'alert' : '' }}">{{ __('fp.out_on', ['date' => $state['removal_due']->format('d/m/Y')]) }}@if ($out) · {{ $days($out) }}@endif</span></p>
        @endif
        @if ($ended)
            <p><span class="lb-place">{{ __('fp.ended', ['date' => \Carbon\Carbon::parse($client->ended_at)->format('d/m/Y'), 'reason' => __('fp.r_' . $client->end_reason)]) }}</span> {{ $client->end_note }}</p>
        @endif
        @if ($rec)
            <div class="lb-btns" id="fp_actions">
                @if ($m)
                    @if ($FP::unit($m))<a class="btn btn-primary" id="fp_resupply" href="{{ $go('resupply', $m) }}"><i class="fa fa-redo"></i> {{ __('fp.do_resupply_' . $FP::group($m)) }}</a>@endif
                    <a class="btn btn-default" id="fp_check" href="{{ $go('check') }}">@lang('fp.do_check')</a>
                    @if ($FP::isLarc($m))
                        <a class="btn btn-default" id="fp_remove_btn" href="{{ $go('remove') }}">{{ __('fp.do_remove_' . $FP::group($m)) }}</a>
                    @else
                        <a class="btn btn-default" id="fp_stop" href="{{ $go('stop') }}">@lang('fp.do_stop')</a>
                    @endif
                    <a class="btn btn-default" id="fp_switch" href="{{ $go('start') }}">@lang('fp.do_switch')</a>
                @else
                    <a class="btn btn-primary" id="fp_start" href="{{ $go('start') }}"><i class="fa fa-plus"></i> @lang('fp.do_start')</a>
                @endif
                <a class="btn btn-default" id="fp_counsel" href="{{ $go('counsel') }}">@lang('fp.do_counsel')</a>
                @if ($phone && $state['next_due'] && ! $ended && ($wa = \App\Utils\Registers::whatsapp($c->business_id, $phone, $FP::message($c, $state['next_due'], optional($business)->name))))
                    <a class="btn btn-success" id="fp_wa" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp"></i> @lang('fp.whatsapp')</a>
                @endif
            </div>
        @endif
    </div>

    <h4 style="margin-top:18px">@lang('fp.history')</h4>
    <div class="table-responsive"><table class="table table-bordered table-condensed lb-tbl" id="fp_history">
        <thead><tr><th style="width:96px">@lang('fp.col_date')</th><th>@lang('fp.col_what')</th><th style="width:130px">@lang('fp.col_by')</th></tr></thead>
        <tbody>
        @forelse ($visits->reverse() as $v)
            @php
                $bits = [];
                if ($v->qty && $FP::unit($v->method)) { $bits[] = (float) $v->qty . ' ' . trans_choice('fp.u_' . $FP::unit($v->method), (int) ceil($v->qty)); }
                if ($v->client_kind) { $bits[] = __('fp.k_' . $v->client_kind); }
                if ($v->postpartum48) { $bits[] = __('fp.pp48'); }
                if ($v->bp_systolic) { $bits[] = __('fp.f_bp') . ' ' . $v->bp_systolic . '/' . $v->bp_diastolic; }
                if ($v->weight) { $bits[] = (float) $v->weight . ' kg'; }
                if ($v->pregnancy) { $bits[] = __('fp.p_' . $v->pregnancy); }
                if ($v->breastfeeding !== null) { $bits[] = __($v->breastfeeding ? 'fp.bf_yes' : 'fp.bf_no'); }
                foreach ((array) $v->conditions as $k) { $bits[] = __('fp.c_' . $k); }
                foreach ((array) $v->side_effects as $k) { $bits[] = __('fp.s_' . $k); }
                if ($v->reason) { $bits[] = __('fp.why_' . $v->reason); }
                if ($v->old_removed) { $bits[] = __('fp.old_removed_done'); }
                if ($v->consent) { $bits[] = __('fp.consent_done'); }
                if ($v->next_due) { $bits[] = __('fp.next_visit', ['date' => $v->next_due->format('d/m/Y')]); }
                if ($v->stock_token) { $bits[] = __('fp.from_cupboard'); }
            @endphp
            <tr id="fp_v{{ $v->id }}" class="{{ $v->struck_at ? 'lb-struck' : '' }}">
                <td><b>{{ $v->visit_at->format('d/m/Y') }}</b><br><span class="text-muted">{{ $v->visit_at->format('H:i') }}</span></td>
                <td><b>{{ __('fp.a_' . $v->action) }}@if ($v->method): {{ $FP::label($v->method) }}@endif</b>
                    @if ($bits)<br>{{ implode(' · ', $bits) }}@endif
                    @foreach ((array) $v->warnings as $w)<br><span class="lb-bad"><i class="fa fa-exclamation-triangle"></i> {{ $w }}</span>@endforeach
                    @if ($v->note)<br><i>{{ $v->note }}</i>@endif
                    @if ($v->struck_at)<br><span class="why">{{ __('fp.struck_line', ['who' => optional($v->struckBy)->user_full_name, 'why' => $v->struck_reason]) }}</span>@endif
                </td>
                <td>{{ optional($v->recordedBy)->user_full_name }}
                    @if ($rec && ! $v->struck_at && (int) $v->recorded_by === (int) auth()->id())
                        <details class="fp-strike"><summary style="cursor:pointer;color:#d92d20">@lang('fp.strike')</summary>
                            <form method="POST" action="{{ url('family-planning/visits/' . $v->id . '/strike') }}">
                                @csrf
                                <input type="text" name="strike_reason" class="form-control input-sm" required minlength="3" maxlength="255" placeholder="@lang('fp.strike_why')" aria-label="@lang('fp.strike_why')">
                                <button type="submit" class="btn btn-xs btn-danger" style="margin-top:4px">@lang('fp.strike')</button>
                            </form>
                        </details>
                    @endif
                </td>
            </tr>
        @empty
            <tr><td colspan="3" class="text-muted">@lang('fp.no_visits')</td></tr>
        @endforelse
        </tbody>
    </table></div>

    @if ($rec && $client && ! $ended)
        <details class="lb-sec" id="fp_end" style="margin-top:18px" @if (old('end_reason')) open @endif>
            <summary style="cursor:pointer;font-weight:700;padding:4px 0 10px">@lang('fp.end')</summary>
            <p class="text-muted">@lang('fp.end_help')</p>
            <form method="POST" action="{{ url('family-planning/client/' . $c->id . '/end') }}" id="fp_end_form">
                @csrf
                <div class="lb-chips" role="radiogroup" style="margin-bottom:10px">
                    @foreach ($FP::END as $r)<label class="lb-chip"><input type="radio" name="end_reason" value="{{ $r }}" @if (old('end_reason') === $r) checked @endif><span>@lang('fp.r_' . $r)</span></label>@endforeach
                </div>
                <div class="form-group"><label for="fp_end_note">@lang('fp.end_note')</label>
                    <input type="text" class="form-control" id="fp_end_note" name="end_note" maxlength="255" value="{{ old('end_note') }}"></div>
                <button type="submit" class="btn btn-warning" id="fp_end_go">@lang('fp.end')</button>
            </form>
        </details>
    @endif
</section>
@endsection
