{{-- one piece: $s; $where = 'op' (the page of the operation) or 'board' --}}
@php
    $Pc = \App\Utils\TissueCare::class;
    $st = $Pc::state($s);
    $pc_late = $Pc::late($s);
    $pc_know = $Pc::mayKnow();
    $pc_w = $Pc::mayWrite();
    $pc_r = $Pc::mayRead();
    $pc_url = $Pc::resultUrl($s);
    $pd = optional($s->patient)->patientDetails;
    $dead = optional($pd)->deceased_at;
    $pc_who = trim((string) optional($s->doctor)->user_full_name);
    $pc_res = $pc_know ? $Pc::result($s) : [];
    $pc_att = $pc_know ? ($s->outside_test_id ? optional($s->outside)->attachments : optional($s->labRequest)->attachments) : null;
    $pc_label = $s->piece . ' · ' . optional($s->patient)->name;
    $pc_wa = $st === 'to_tell' && $pc_r && ! $dead ? \App\Utils\ClinicAppointments::whatsappLink($s->business_id, optional($s->patient)->mobile, __('tissue.wa_come', ['patient' => optional($s->patient)->name, 'doctor' => $pc_who ?: __('tissue.the_doctor'), 'hospital' => session('business.name')], optional($pd)->whatsapp_language ?: app()->getLocale())) : null;
@endphp
<div class="th-row pc-row {{ $s->worry && $s->plan === 'lab' && ! in_array($st, ['done', 'closed'], true) ? 'emergency' : (['done' => 'ok', 'closed' => 'off'][$st] ?? '') }}" id="pc{{ $s->id }}">
    @if ($where === 'board')<div><b>@can('patient.view')<a href="{{ url('patients/' . $s->contact_id) }}">{{ optional($s->patient)->name }}</a>@else{{ optional($s->patient)->name }}@endcan</b> <span class="mc-mute">{{ collect([optional($pd)->file_number, optional($s->patient)->mobile])->filter()->implode(' · ') }}</span>@if ($dead) <span class="th-tag">@lang('tissue.dead')</span>@endif</div>@endif
    <div class="th-op">{{ $s->piece }} @if ($s->pots > 1)<span class="th-tag">{{ trans_choice('tissue.n_pots', $s->pots, ['n' => $s->pots]) }}</span>@endif @if ($s->worry && $s->plan === 'lab')<span class="th-tag r">@lang('tissue.worry')</span>@endif</div>
    <div class="mc-mute">{{ collect([$s->ref_no, $s->plan === 'lab' ? __('tissue.x_' . $s->exam) . ', ' . mb_strtolower(__('tissue.k_' . $s->kept_in)) : null, $where === 'board' ? __('tissue.taken', ['date' => $s->taken_at->format('d/m/Y')]) : null, $where === 'board' && $pc_who ? $pc_who : null])->filter()->implode(' · ') }}
        @if ($where === 'board') · <a href="{{ url('theatre/' . $s->theatre_booking_id) }}#th_samples">{{ optional($s->booking)->procedure_name }}</a>@endif</div>
    @if ($s->looking)<div class="mc-mute">{{ $s->looking }}</div>@endif
    <div class="pc-line {{ $pc_late || in_array($st, ['to_read', 'to_tell'], true) ? 'mc-red' : ($st === 'to_send' || $st === 'to_give' ? 'mc-amber' : '') }}">{{ $Pc::line($s) }}@if ($pc_late) · {{ trans_choice('tissue.late', $s->expected_on->diffInDays(today()), ['n' => $s->expected_on->diffInDays(today())]) }}@endif</div>
    @if ($st === 'waiting' && $s->carrier)<div class="mc-mute">{{ __('tissue.carried', ['name' => $s->carrier]) }}@if ($s->carrier_phone) · <a href="tel:{{ preg_replace('/[^\d+]/', '', $s->carrier_phone) }}">{{ $s->carrier_phone }}</a>@endif @if (optional(optional($s->outside)->partner)->phone) · {{ __('tissue.lab_phone') }} <a href="tel:{{ preg_replace('/[^\d+]/', '', $s->outside->partner->phone) }}">{{ $s->outside->partner->phone }}</a>@endif</div>@endif
    @if ($pc_res)
        <div class="pc-res">@foreach ($pc_res as $pc_t => $pc_v)<div><b>{{ $pc_t }}</b><div style="white-space:pre-line">{{ \Illuminate\Support\Str::limit($pc_v, 600) }}</div></div>@endforeach
            @if ($pc_att && $pc_att->isNotEmpty() && $pc_url)<a href="{{ $pc_url }}"><i class="fas fa-paperclip" aria-hidden="true"></i> {{ trans_choice('tissue.papers', $pc_att->count(), ['n' => $pc_att->count()]) }}</a>@endif
            @if ($s->read_at && $st !== 'to_read')<div style="margin-top:4px"><b class="{{ $s->finding === 'cancer' ? 'mc-red' : '' }}">{{ __('tissue.f_' . $s->finding) }}</b>{{ $s->next_words ? ' · ' . $s->next_words : '' }} <span class="th-sub">({{ __('theatre.by_at', ['name' => trim((string) optional($s->reader)->user_full_name), 'time' => $s->read_at->format('d/m/Y H:i')]) }})</span></div>@endif</div>
    @endif
    <div class="acts">
        @if ($st === 'to_read' && $pc_r)<button type="button" class="btn btn-success pc-w" data-th-open="ts_read" data-id="{{ $s->id }}" data-who="{{ $pc_label }}" data-res="{{ collect($pc_res)->map(fn ($v, $k) => $k . "\n" . $v)->implode("\n") }}"><i class="fas fa-check" aria-hidden="true"></i> @lang('tissue.do_read')</button>@endif
        @if ($st === 'to_tell' && $pc_r)<button type="button" class="btn btn-success pc-w" data-th-open="ts_tell" data-id="{{ $s->id }}" data-who="{{ $pc_label }}" data-v="{{ json_encode(['told_who' => $dead ? 'family' : 'patient']) }}"><i class="fas fa-comment-medical" aria-hidden="true"></i> @lang('tissue.do_tell')</button>
            @if ($pc_wa)<a class="btn btn-default pc-wa" target="_blank" rel="noopener" href="{{ $pc_wa }}"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#15803d"></i> @lang('tissue.do_come')</a>@endif @endif
        @if ($st === 'to_send' && $pc_w && $where === 'board')<a class="btn btn-success pc-go" href="{{ url('theatre/' . $s->theatre_booking_id . '?send=1') }}#th_samples"><i class="fas fa-paper-plane" aria-hidden="true"></i> @lang('tissue.do_send')</a>@endif
        @if ($st === 'to_give' && $pc_w)<button type="button" class="btn btn-success pc-w" data-th-open="ts_given" data-id="{{ $s->id }}" data-who="{{ $pc_label }}"><i class="fas fa-hands" aria-hidden="true"></i> @lang('tissue.do_give')</button>@endif
        @if ($st === 'waiting' && $pc_url && ($s->outside_test_id ? \App\Utils\OutsideTests::canRecord() : auth()->user()->can('lab_result.enter')))<a class="btn {{ $pc_late ? 'btn-primary' : 'btn-default' }} pc-result" href="{{ $s->outside_test_id ? $pc_url : url('lab-requests/' . $s->lab_request_id . '/result') }}"><i class="fas fa-file-medical" aria-hidden="true"></i> @lang('tissue.do_result')</a>
        @elseif ($pc_url && $st !== 'closed')<a class="btn btn-default" href="{{ $pc_url }}"><i class="fas fa-file-medical" aria-hidden="true"></i> @lang('tissue.see_request')</a>@endif
        @if ($st === 'waiting' && $pc_w)
            <button type="button" class="btn btn-default pc-w" data-th-open="ts_expect" data-id="{{ $s->id }}" data-who="{{ $pc_label }}"><i class="fas fa-calendar-alt" aria-hidden="true"></i> @lang('tissue.do_expect')</button>
            @if ($s->outside_test_id)<a class="btn btn-default" target="_blank" href="{{ url('clinic/outside-tests/' . $s->outside_test_id . '/slip') }}"><i class="fas fa-print" aria-hidden="true"></i> @lang('tissue.slip')</a><button type="button" class="btn btn-default pc-w" data-th-open="ts_unsend" data-id="{{ $s->id }}" data-who="{{ $pc_label }}">@lang('tissue.do_unsend')</button>@endif
        @endif
        @if (in_array($st, ['to_send', 'to_give'], true) && $pc_w)<button type="button" class="btn btn-default pc-w" data-th-open="ts_fix" data-id="{{ $s->id }}" data-who="{{ $pc_label }}" data-v="{{ json_encode(['piece' => $s->piece, 'pots' => $s->pots, 'plan' => $s->plan, 'exam' => $s->exam ?: 'histo', 'kept_in' => $s->kept_in, 'looking' => $s->looking, 'worry' => $s->worry ? '1' : '']) }}">@lang('theatre.do_fix')</button>@endif
        @if ((in_array($st, ['to_send', 'to_give', 'waiting'], true) || ($st === 'done' && $s->plan !== 'lab')) && ($pc_w || $pc_r))<button type="button" class="btn btn-default pc-w" data-th-open="ts_close" data-id="{{ $s->id }}" data-who="{{ $pc_label }}">@lang('tissue.do_close')</button>@endif
        @if ($st === 'closed' && ($pc_w || $pc_r))<button type="button" class="btn btn-default" data-th-post="{{ url('theatre/samples/' . $s->id . '/reopen') }}">@lang('tissue.do_reopen')</button>@endif
    </div>
</div>
