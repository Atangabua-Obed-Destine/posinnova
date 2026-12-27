{{-- PosInnova: a caesarean, on the page of the operation: why it was decided, and the birth (App\Utils\CaesareanCare). $b, $run, $book, $name, $t --}}
@php
    $Cs = \App\Utils\CaesareanCare::class;
    $cs_c = $Cs::of($b);
    $cs_bb = $Cs::births($b);
    $cs_wr = $Cs::mayWriteBirth();
    $cs_miss = $b->status === 'completed' && $b->outcome !== 'stopped' && $cs_bb->isEmpty();
    $cs_ed = ($run || $book || $cs_wr) && $Cs::on($b->business_id);
    $cs_cut = $cs_c && $b->started_at && $cs_c->urgency !== 'planned' ? (int) floor(($b->started_at->timestamp - $cs_c->decided_at->timestamp) / 60) : null;
    $cs_min = $Cs::minutes($cs_c, optional($cs_bb->first())->delivery_date);
    $cs_prev = $Cs::previousWords($b->business_id, $b->contact_id, $b->started_at ?: $b->scheduled_at);
    $cs_born = $cs_c && $b->status === 'scheduled' ? $Cs::bornSince($cs_c) : null;
@endphp
<div class="th-card {{ $cs_miss ? 'warn' : '' }}" id="th_birth">
    <h3><span class="th-dot {{ $cs_bb->isNotEmpty() ? 'ok' : ($cs_miss ? 'bad' : ($b->status === 'in_progress' ? 'on' : '')) }}"><i class="fas fa-baby" aria-hidden="true"></i></span> @lang('caesar.birth')
        <span class="go">
            @if ($Cs::takesBirth($b) && $cs_wr)
                @if ($cs_bb->isEmpty())<a class="btn {{ $cs_miss || $b->status === 'in_progress' ? 'btn-success' : 'btn-default' }}" id="th_birth_do" href="{{ url('deliveries/create?theatre_booking_id=' . $b->id) }}"><i class="fas fa-baby" aria-hidden="true"></i> @lang('caesar.record')</a>
                @elseif ($b->status === 'in_progress' || ($b->ended_at && $b->ended_at->gt(now()->subDays(3))))<a class="btn btn-default btn-sm" id="th_birth_more" href="{{ url('deliveries/create?another=1&theatre_booking_id=' . $b->id) }}">@lang('caesar.another')</a>@endif
            @endif
        </span></h3>
    @if ($cs_born)<p class="mc-red" style="font-weight:600">{{ __('caesar.born_since', ['time' => $cs_born->delivery_date->format('d/m H:i')]) }}</p>@endif
    @foreach ($cs_bb as $d)
        <p style="margin:6px 0 0"><b>@if ($cs_wr || auth()->user()->can('antenatal.view'))<a href="{{ url('deliveries/' . $d->id) }}">{{ optional($d->baby)->name ?: $d->ref_no }}</a>@else{{ optional($d->baby)->name ?: $d->ref_no }}@endif</b>, {{ __('caesar.born', ['time' => $t($d->delivery_date)]) }}
            <span class="th-sub">{{ collect([$d->baby_sex === 'M' ? __('lang_v1.male') : ($d->baby_sex === 'F' ? __('lang_v1.female') : null), $d->baby_weight ? ($d->baby_weight + 0) . ' kg' : null, $d->apgar_1min !== null ? 'Apgar ' . $d->apgar_1min . ($d->apgar_5min !== null ? ' / ' . $d->apgar_5min : '') : null, $d->baby_outcome && $d->baby_outcome !== 'alive' ? __('lang_v1.baby_outcome_' . $d->baby_outcome) : null])->filter()->implode(' · ') }}</span></p>
    @endforeach
    @if ($cs_miss)<p class="mc-red" style="font-weight:600;margin-top:8px">@lang('caesar.no_birth') @unless ($cs_wr) @lang('caesar.no_birth_who') @endunless</p>
    @elseif ($b->status === 'in_progress' && $cs_bb->isEmpty())<p class="mc-mute" style="margin-top:8px">@lang('caesar.no_birth_yet') @unless ($cs_wr) @lang('caesar.no_birth_who') @endunless</p>@endif

    @if ($cs_c)
        <p style="margin:10px 0 0"><b>@lang('caesar.card_why'):</b> {{ $Cs::why($cs_c) }}</p>
        <p class="mc-mute">@lang('caesar.decided') {{ __('caesar.decided_by', ['time' => $t($cs_c->decided_at), 'name' => $name($cs_c->by) ?: '—']) }}
            @if ($cs_c->watch && \App\Utils\Partograph::mayView(auth()->user())) · <a href="{{ url('labour/' . $cs_c->labour_watch_id) }}">@lang('caesar.labour')</a>@endif</p>
        @if ($cs_min !== null || ($cs_cut !== null && $cs_cut >= 0))<p id="th_birth_min"><b>{{ $cs_min !== null ? __('caesar.to_birth', ['min' => $S::minutes($cs_min)]) : __('caesar.to_cut', ['min' => $S::minutes($cs_cut)]) }}</b></p>@endif
    @elseif ($cs_ed)<p class="mc-amber" style="margin-top:10px;font-weight:600">@lang('caesar.card_none')</p>@endif
    @if ($cs_prev)<p class="mc-red" style="font-weight:600"><i class="fas fa-exclamation-triangle" aria-hidden="true"></i> {{ $cs_prev }}</p>@endif
    @if ($cs_ed)
        <button type="button" class="btn btn-default btn-sm" data-th-show="th_cs_why" style="min-height:40px">{{ __($cs_c ? 'caesar.card_fix' : 'caesar.card_write') }}</button>
        <form class="th-form" id="th_cs_why" style="display:none;margin-top:10px" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/caesarean') }}">
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            @include('maternity.caesarean.reasons', ['c' => $cs_c, 'id' => 'thcs'])
            <div class="form-group" data-f="decided_at"><label for="thcs_at">@lang('caesar.decided_at')</label>
                <input type="datetime-local" class="form-control" style="max-width:260px" name="decided_at" id="thcs_at" value="{{ ($cs_c ? $cs_c->decided_at : $b->created_at)->format('Y-m-d\TH:i') }}">
                <p class="help-block" style="margin-bottom:0">@lang('caesar.decided_at_h')</p><div class="err" role="alert"></div></div>
            <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
        </form>
    @endif
</div>
