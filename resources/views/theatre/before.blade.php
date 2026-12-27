@extends('layouts.app')
@section('title', __('oppre.title'))

@section('content')
@include('theatre.partials.style')
@php
    $S = \App\Utils\TheatreSafety::class;
    $P = \App\Utils\SurgeryPlan::class;
    $book = $S::mayBook();
    $ask = $P::mayAsk();
    $visit = $P::mayVisit();
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
    $set = fn ($k) => \App\Utils\ClinicSettings::get($bid, $k);
    $num = fn ($x) => (new \App\Utils\Util())->num_f($x);
@endphp
<style>
    .op-ask { display: block; } .op-ask .acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 10px; } .op-ask .acts .btn { min-height: 42px; display: inline-flex; align-items: center; gap: 7px; white-space: normal; } .op-ask:target { box-shadow: 0 0 0 3px #a5f3fc; }
    .op-ask:hover, .op-ask:focus { box-shadow: none; } .op-wait { background: #fffaeb; border: 1px solid #fedf89; border-radius: 9px; padding: 7px 11px; margin-top: 7px; color: #7a2e0e; font-weight: 600; } .op-wait.due { background: #fef3f2; border-color: #fecdca; color: #912018; }
    @media (max-width: 600px) { .op-ask .acts .btn { flex: 1 1 46%; justify-content: center; } }
</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('oppre.title') <small>@lang('oppre.sub')</small></h1></section>
<section class="content th-page" id="op_before">
    @if ($S::mayPlan())@include('theatre.partials.tabs', ['on' => 'before'])@endif

    <div class="mc-hd"><i class="fas fa-calendar-plus" aria-hidden="true"></i> @lang('oppre.asks') ({{ $asks->count() }})</div>
    @if ($asks->isEmpty())<div class="th-card mc-mute">@lang('oppre.asks_none')</div>@endif
    @foreach ($asks as $a)
        @php
            $pd = optional($a->patient)->patientDetails;
            $due = $a->call_on && $a->call_on->lte(today());
            $badge = $P::badge($a);
            $v = $a->anaesthesiaVisits->first();
            $wa = \App\Utils\ClinicAppointments::whatsappLink($bid, optional($a->patient)->mobile, __('oppre.wa_ask', ['patient' => optional($a->patient)->name, 'op' => $a->procedure_name]) . "\n" . session('business.name'));
        @endphp
        <div class="th-row op-ask {{ $a->urgency === 'emergency' ? 'emergency' : '' }}" id="ask{{ $a->id }}">
            <div class="th-op">{{ $a->procedure_name }} @if ($a->side && $a->side !== 'none')<span class="th-tag side">{{ mb_strtoupper(__('theatre.side_' . $a->side)) }}</span>@endif @if ($a->urgency !== 'planned')<span class="th-tag {{ $a->urgency }}">{{ __('theatre.urg_' . $a->urgency) }}</span>@endif</div>
            <div style="margin-top:3px"><b>@can('patient.view')<a href="{{ url('patients/' . $a->contact_id) }}">{{ optional($a->patient)->name }}</a>@else{{ optional($a->patient)->name }}@endcan</b> <span class="mc-mute">{{ collect([optional($pd)->file_number, optional($pd)->sex, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null, optional($a->patient)->mobile])->filter()->implode(' · ') }}</span></div>
            @if ($a->diagnosis)<div class="mc-mute">{{ $a->diagnosis }}</div>@endif
            @if ($a->note)<div style="white-space:pre-line">{{ $a->note }}</div>@endif
            <div class="mc-mute">{{ __('oppre.asked_by', ['name' => $name($a->by) ?: '—', 'date' => $a->asked_at->format('d/m/Y')]) }} · {{ $a->asked_at->isToday() ? __('theatre.today') : trans_choice('oppre.days_ago', $a->asked_at->copy()->startOfDay()->diffInDays(today()), ['n' => $a->asked_at->copy()->startOfDay()->diffInDays(today())]) }}</div>
            @if ($badge)<div class="{{ $badge[1] }}" style="font-weight:600">{{ $badge[0] }}</div>@endif
            @if ($a->waiting || $a->call_on || $a->waiting_note)<div class="op-wait {{ $due ? 'due' : '' }}">{{ $a->waiting ? __('oppre.wait_for') . ' ' . __('oppre.wt_' . $a->waiting) : __('oppre.wait_note') }}{{ $a->waiting_note ? ': ' . $a->waiting_note : '' }}@if ($a->call_on) · {{ __($due ? 'oppre.call_due' : 'oppre.call_on_day', ['date' => $a->call_on->format('d/m/Y')]) }}@endif</div>@endif
            <div class="acts">
                @if ($book)<a class="btn btn-success op-day" href="{{ url('theatre/create?ask=' . $a->id) }}"><i class="fas fa-calendar-alt" aria-hidden="true"></i> @lang('oppre.choose_day')</a>@endif
                @if ($visit)<a class="btn {{ $v ? 'btn-default' : 'btn-primary' }} op-visit" href="{{ url('theatre/asks/' . $a->id . '/anaesthesia') }}"><i class="fas fa-user-md" aria-hidden="true"></i> @lang($v ? 'oppre.visit_again' : 'oppre.visit')</a>@endif
                @if ($v && $v->decision === 'fit_if' && ! $v->cond_done_at)<button type="button" class="btn btn-default" data-th-post="{{ url('theatre/anaesthesia/' . $v->id . '/done') }}"><i class="fas fa-check" aria-hidden="true"></i> @lang('oppre.cond_do')</button>@endif
                @if ($ask || $visit)<button type="button" class="btn btn-default op-w" data-th-open="op_wait" data-id="{{ $a->id }}" data-who="{{ optional($a->patient)->name }} · {{ $a->procedure_name }}" data-w="{{ $a->waiting }}" data-on="{{ optional($a->call_on)->toDateString() }}" data-note="{{ $a->waiting_note }}"><i class="fas fa-hourglass-half" aria-hidden="true"></i> @lang('oppre.wait_set')</button>@endif
                @if ($wa)<a class="btn btn-default" target="_blank" rel="noopener" href="{{ $wa }}"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#15803d"></i> @lang('oppre.write_patient')</a>@endif
                @if ($ask)<button type="button" class="btn btn-default op-w" data-th-open="op_drop" data-id="{{ $a->id }}" data-who="{{ optional($a->patient)->name }} · {{ $a->procedure_name }}"><i class="fas fa-ban" aria-hidden="true"></i> @lang('oppre.drop')</button>@endif
            </div>
        </div>
    @endforeach

    <div class="mc-hd" id="to_see"><i class="fas fa-user-md" aria-hidden="true"></i> @lang('oppre.see') ({{ $see->count() }})</div>
    <p class="mc-mute">@lang('oppre.see_h')</p>
    @forelse ($see as $b)
        @include('theatre.partials.row', ['dated' => true])
        @if ($visit)<div style="margin:-4px 0 12px;text-align:right"><a class="btn btn-primary" style="min-height:42px;display:inline-flex;align-items:center;gap:7px" href="{{ url('theatre/' . $b->id . '/anaesthesia') }}"><i class="fas fa-user-md" aria-hidden="true"></i> @lang($b->anaesthesiaVisits->isEmpty() ? 'oppre.visit' : 'oppre.visit_again')</a></div>@endif
    @empty
        <div class="th-card mc-mute">@lang('oppre.see_none')</div>
    @endforelse

    @if ($closed->isNotEmpty())
        <details class="th-card" style="margin-top:16px"><summary style="cursor:pointer;font-weight:700">@lang('oppre.closed') ({{ $closed->count() }})</summary>
            @foreach ($closed as $a)
                <div style="display:flex;gap:10px;align-items:center;border-top:1px solid #eef2f6;padding:9px 0"><div style="flex:1 1 auto;min-width:0"><b>{{ optional($a->patient)->name }}</b> · {{ $a->procedure_name }}<div class="mc-mute">{{ __('oppre.dr_' . $a->drop_reason) }}{{ $a->drop_note ? ': ' . $a->drop_note : '' }} · {{ $a->closed_at->format('d/m/Y') }}</div></div>
                    @if ($ask)<button type="button" class="btn btn-default btn-sm" style="min-height:40px" data-th-post="{{ url('theatre/asks/' . $a->id . '/reopen') }}">@lang('oppre.reopen')</button>@endif</div>
            @endforeach
        </details>
    @endif

    @if (\App\Utils\TheatreCosts::mayManage())
        <div class="th-card" id="op_habits" style="margin-top:18px">
            <h3><i class="fas fa-cog" aria-hidden="true"></i> @lang('oppre.habits') <span class="go"><button type="button" class="btn btn-default btn-sm" data-th-show="op_set">@lang('messages.edit')</button></span></h3>
            <p class="mc-mute">{{ __('oppre.need_' . $set('anv_need')) }} · {{ trans_choice('oppre.good_days', (int) $set('anv_days'), ['n' => (int) $set('anv_days')]) }} · {{ (float) $set('anv_fee') > 0 ? __('oppre.fee_is', ['amount' => \App\Utils\TheatreCosts::money($set('anv_fee'))]) : __('oppre.fee_none') }}</p>
            <form class="th-form" id="op_set" data-url="{{ url('theatre/before/settings') }}" style="display:none;margin-top:12px" autocomplete="off">
                <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                <div class="form-group" data-f="anv_need"><b>@lang('oppre.need_q')</b><div class="mc-ch">@foreach ($P::NEED as $k)<label><input type="radio" name="anv_need" value="{{ $k }}" {{ $set('anv_need') === $k ? 'checked' : '' }}>{{ __('oppre.need_' . $k) }}</label>@endforeach</div><p class="help-block">@lang('oppre.need_h')</p><div class="err" role="alert"></div></div>
                <div class="row">
                    @foreach (['anv_days', 'anv_food', 'anv_water', 'anv_arrive'] as $k)
                        <div class="col-sm-3 col-xs-6"><div class="form-group" data-f="{{ $k }}"><label for="{{ $k }}">{{ __('oppre.' . $k) }}</label><input type="text" inputmode="numeric" name="{{ $k }}" id="{{ $k }}" class="form-control" maxlength="3" value="{{ (int) $set($k) }}"><div class="err" role="alert"></div></div></div>
                    @endforeach
                    <div class="col-sm-4 col-xs-12"><div class="form-group" data-f="anv_fee"><label for="anv_fee">@lang('oppre.anv_fee')</label><input type="text" inputmode="decimal" name="anv_fee" id="anv_fee" class="form-control" maxlength="12" value="{{ (float) $set('anv_fee') > 0 ? $num($set('anv_fee')) : '' }}"><p class="help-block">@lang('oppre.anv_fee_h')</p><div class="err" role="alert"></div></div></div>
                    <div class="col-xs-12"><div class="form-group"><label for="anv_words">@lang('oppre.anv_words')</label><textarea name="anv_words" id="anv_words" class="form-control" rows="3" maxlength="800" placeholder="@lang('oppre.anv_words_ph')">{{ $set('anv_words') }}</textarea></div></div>
                </div>
                <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
            </form>
        </div>
    @endif
</section>

<div class="modal fade th-win mc-win" id="op_wait" tabindex="-1" role="dialog" aria-labelledby="op_wait_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-base="{{ url('theatre/asks') }}" data-end="waiting" data-url="">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="op_wait_t">@lang('oppre.wait_set')</h4></div>
        <div class="modal-body"><p class="op-who" style="font-weight:700"></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div data-f="waiting"><div class="mc-ch" style="margin:0 0 12px">@foreach ($P::WAITING as $k)<label><input type="radio" name="waiting" value="{{ $k }}">{{ __('oppre.wt_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
            <div class="form-group"><label for="ow_n">@lang('oppre.wait_words')</label><input type="text" name="waiting_note" id="ow_n" class="form-control" maxlength="240"></div>
            <div class="form-group" data-f="call_on" style="margin:0"><label for="ow_d">@lang('oppre.call_on')</label><input type="date" name="call_on" id="ow_d" class="form-control" style="max-width:220px" min="{{ today()->toDateString() }}"><p class="help-block">@lang('oppre.call_on_h')</p><div class="err" role="alert"></div></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
    </form></div></div>
<div class="modal fade th-win mc-win" id="op_drop" tabindex="-1" role="dialog" aria-labelledby="op_drop_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-base="{{ url('theatre/asks') }}" data-end="drop" data-url="">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="op_drop_t">@lang('oppre.drop_t')</h4></div>
        <div class="modal-body"><p class="op-who" style="font-weight:700"></p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div data-f="drop_reason"><b>@lang('oppre.why')</b><div class="mc-ch" style="margin:6px 0 12px">@foreach ($P::DROPS as $k)<label><input type="radio" name="drop_reason" value="{{ $k }}">{{ __('oppre.dr_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
            <div class="form-group" data-f="drop_note" style="margin:0"><label for="od_n">@lang('oppre.words')</label><input type="text" name="drop_note" id="od_n" class="form-control" maxlength="240"><div class="err" role="alert"></div></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-danger th-save">@lang('oppre.drop')</button></div>
    </form></div></div>
<script>
// the two windows serve every line: filled in before they open
document.addEventListener('click', function (e) {
    var b = e.target.closest('.op-w'); if (!b) { return; }
    var f = document.querySelector('#' + b.dataset.thOpen + ' form'); f.reset(); f.dataset.url = f.dataset.base + '/' + b.dataset.id + '/' + f.dataset.end; f.querySelector('.op-who').textContent = b.dataset.who;
    if (f.elements.waiting_note) { f.elements.waiting_note.value = b.dataset.note || ''; f.elements.call_on.value = b.dataset.on || ''; [].forEach.call(f.querySelectorAll('[name=waiting]'), function (r) { r.checked = r.value === b.dataset.w; }); }
}, true);
</script>
@include('theatre.partials.js')
@endsection
