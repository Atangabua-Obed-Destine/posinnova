{{-- the sets opened for an operation, on its page ($b) --}}
@php
    $C = \App\Utils\SterileCare::class;
    $st_of = $C::of($b);
    $st_can = $C::mayWork() && $C::takes($b);
    $st_all = $st_can ? $C::sets($b->business_id)->filter(fn ($s) => in_array($C::state($s->last), ['ready', 'expired', 'in'], true)) : collect();
    [$st_mine, $st_others] = $st_all->partition(fn ($s) => $b->procedure_id && in_array((int) $b->procedure_id, array_map('intval', (array) $s->procedure_ids), true));
    if ($st_mine->isEmpty()) {
        [$st_mine, $st_others] = [$st_others, collect()];
    }
    $st_miss = $st_of->isEmpty() && in_array($b->status, ['in_progress', 'completed'], true) && $C::takes($b);
    $st_bad = $st_of->contains(fn ($p) => $p->batch && $p->batch->failed_at && ! $p->checked_at);
@endphp
<div class="th-card {{ $st_bad || $st_miss ? 'warn' : '' }}" id="th_sterile">
    <h3><i class="fas fa-briefcase-medical" aria-hidden="true"></i> @lang('sterile.title') <span class="go">
        @if ($st_can && $st_all->isNotEmpty())<button type="button" class="btn {{ $st_miss ? 'btn-primary' : 'btn-default' }} btn-sm" data-th-show="th_st_use"><i class="fas fa-plus" aria-hidden="true"></i> @lang('sterile.use')</button>@endif</span></h3>
    @if ($st_of->isEmpty())<p class="{{ $st_miss ? 'mc-red' : 'mc-mute' }}">{{ __($st_miss ? 'sterile.use_miss' : 'sterile.use_none') }}</p>@endif
    @foreach ($st_of as $p)
        @continue(! $p->batch)
        @php $bad = (bool) $p->batch->failed_at; $wait = ! $p->batch->done_at && ! $bad; @endphp
        <div style="border-top:1px solid #eef2f6;padding-top:9px;margin-top:9px"><b>{{ optional($p->set)->name }}</b> <span class="mc-mute">{{ $p->batch->ref_no }} · {{ optional($p->batch->machine)->name }} · {{ $p->batch->started_at->format('d/m/Y') }}</span>
            <div class="{{ $bad ? 'mc-red' : ($wait || $p->why_anyway || $p->batch->strip === 'none' ? 'mc-amber' : 'mc-green') }}" style="font-weight:600">{{ $bad ? __('sterile.failed', ['why' => __('sterile.f_' . $p->batch->fail_reason)]) : ($wait ? __('sterile.waiting') : __($p->batch->strip === 'none' ? 'sterile.no_proof' : 'sterile.proved')) }}{{ $p->why_anyway ? ' · ' . $p->why_anyway : '' }}</div>
            @if ($p->checked_at)<div class="mc-green">{{ __('sterile.checked_by', ['name' => trim((string) optional($p->checker)->user_full_name), 'date' => $p->checked_at->format('d/m/Y')]) }}: {{ $p->checked_words }}</div>
            @elseif ($bad && $b->status !== 'scheduled')<div><a href="{{ url('theatre/instruments') }}#chkb{{ $b->id }}">@lang('sterile.see_check')</a></div>
            @elseif ($st_can)<button type="button" class="btn btn-default btn-sm" style="min-height:38px;margin-top:5px" data-th-post="{{ url('theatre/instruments/packs/' . $p->id . '/not-opened') }}" data-q="{{ __('sterile.not_opened_q', ['set' => optional($p->set)->name]) }}">@lang('sterile.do_not_opened')</button>@endif</div>
    @endforeach
    @if ($st_can && $st_all->isEmpty() && $st_of->isEmpty())<p class="mc-red">@lang('sterile.nothing_ready')</p>
    @elseif ($st_can && $st_all->isNotEmpty())
        <form class="th-form" id="th_st_use" data-url="{{ url('theatre/' . $b->id . '/instruments') }}" style="display:none;margin-top:12px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="form-group" data-f="sets"><b>@lang('sterile.use_q')</b><div class="mc-ch">@foreach ($st_mine as $s)@include('theatre.instruments.chip')@endforeach</div>
                @if ($st_others->isNotEmpty())<details><summary>@lang('sterile.others') ({{ $st_others->count() }})</summary><div class="mc-ch">@foreach ($st_others as $s)@include('theatre.instruments.chip')@endforeach</div></details>@endif<div class="err" role="alert"></div></div>
            @include('theatre.partials.ask')
            <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
        </form>
    @endif
</div>
