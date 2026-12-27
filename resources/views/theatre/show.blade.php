@extends('layouts.app')
@section('title', $b->procedure_name . ' · ' . optional($b->patient)->name)

@section('content')
@include('theatre.partials.style')
@php
    $S = \App\Utils\TheatreSafety::class;
    $pd = optional($b->patient)->patientDetails;
    $run = $S::mayRun();
    $prep = $S::mayPrepare();
    $book = $S::mayBook();
    $old_kind = $checks->isEmpty() && $b->status === 'completed'; // recorded before the checks existed
    $warn = $old_kind ? [] : $S::warnings($b);
    if (in_array($b->status, ['scheduled', 'in_progress'], true)) {
        $warn = array_diff($warn, [__('theatre.w_consent')]); // said by the first card
        foreach ($facts['labs']->where('result_flag', 'critical')->take(3) as $l) {
            $warn[] = __('theatre.w_critical', ['test' => $l->test_name, 'value' => \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', strip_tags((string) $l->result_value)), 60), 'date' => \Carbon\Carbon::parse($l->resulted_at)->format('d/m')]);
        }
    }
    $open = in_array($b->status, ['scheduled', 'in_progress'], true);
    $wins = []; // the windows to put on the page
    $name = fn ($u) => trim((string) optional($u)->user_full_name);
    $t = fn ($d) => $d ? $d->format($d->isToday() ? 'H:i' : 'd/m/Y H:i') : '';
    $tag = ['scheduled' => '', 'in_progress' => 'run', 'completed' => 'ok', 'cancelled' => ''][$b->status];
@endphp
<section class="content th-page" id="th_show">
    <div class="th-card">
        <div class="th-bar" style="margin-bottom:6px">
            @if ($S::mayPlan())<a href="{{ url('theatre?day=' . $b->scheduled_at->toDateString()) }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('theatre.back')</a>@endif
            @if ($b->admission_id && auth()->user()->can('admission.view'))<a href="{{ url('admissions/' . $b->admission_id) }}" class="btn btn-default btn-sm"><i class="fas fa-bed" aria-hidden="true"></i> {{ optional(optional($b->admission)->ward)->name }}{{ optional($b->admission)->bed ? ', ' . __('theatre.bed', ['bed' => $b->admission->bed->bed_number]) : '' }}</a>@endif
            <span class="push"></span>
            @if ($b->status === 'scheduled' && $book)<a href="{{ url('theatre/' . $b->id . '/edit') }}" class="btn btn-default btn-sm" id="th_edit"><i class="fas fa-calendar-alt" aria-hidden="true"></i> @lang('theatre.edit')</a>@endif
            @if ($b->status === 'scheduled' && ($book || $run))<button type="button" class="btn btn-default btn-sm" data-th-open="th_cancel"><i class="fas fa-ban" aria-hidden="true"></i> @lang('theatre.cancel_short')</button>@endif
            @unless ($old_kind)<a href="{{ url('theatre/' . $b->id . '/paper/checklist') }}" target="_blank" class="btn btn-default btn-sm"><i class="fas fa-print" aria-hidden="true"></i> @lang('theatre.p_checklist')</a>@endunless
        </div>
        <div class="th-big">{{ $b->procedure_name }} @if ($b->side && $b->side !== 'none')<span class="th-tag side" style="font-size:16px">{{ mb_strtoupper(__('theatre.side_' . $b->side)) }}</span>@endif
            @if ($b->urgency !== 'planned')<span class="th-tag {{ $b->urgency }}">{{ __('theatre.urg_' . $b->urgency) }}</span>@endif
            <span class="th-tag {{ $tag }}" id="th_status">{{ $b->status === 'completed' && $b->outcome ? __('theatre.o_' . $b->outcome) : __('lang_v1.theatre_status_' . $b->status) }}</span></div>
        <div class="th-op" style="margin-top:4px">@can('patient.view')<a href="{{ url('patients/' . $b->contact_id) }}">{{ optional($b->patient)->name }}</a>@else{{ optional($b->patient)->name }}@endcan
            <span class="th-sub">{{ collect([optional($pd)->file_number, optional($pd)->sex, optional($pd)->date_of_birth ? __('theatre.p_age', ['n' => \Carbon\Carbon::parse($pd->date_of_birth)->age]) : null, $b->ref_no])->filter()->implode(' · ') }}</span></div>
        <p class="mc-mute" style="font-size:15px">{{ collect([$b->scheduled_at->copy()->locale(app()->getLocale())->isoFormat('ddd D MMM, HH:mm'), $b->room, $b->admission_id ? null : __('theatre.outpatient')])->filter()->implode(' · ') }}</p>
        @include('clinic.partials.allergies_of', ['contact' => $b->patient])
    </div>

    @if ($b->status === 'cancelled')
        <div class="th-warn" id="th_cancelled">{{ __('theatre.cancelled_by', ['name' => $name($b->canceller) ?: '—', 'time' => $t($b->cancelled_at), 'why' => $b->cancel_reason ? __('theatre.x_' . $b->cancel_reason) : '—']) }}{{ $b->cancel_note ? ' · ' . $b->cancel_note : '' }}
            @if ($book)<div style="margin-top:8px"><button type="button" class="btn btn-default btn-sm" data-th-post="{{ url('theatre/' . $b->id . '/restore') }}">@lang('theatre.restore')</button>
                @if (\App\Utils\SurgeryPlan::ready() && ($kept = \App\SurgeryAsk::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->first()) && $kept->status === 'open')<a class="btn btn-default btn-sm" href="{{ url('theatre/before') }}#ask{{ $kept->id }}" id="th_kept">@lang('oppre.kept')</a>
                @elseif (\App\Utils\SurgeryPlan::ready() && $b->cancel_reason !== 'died' && ! \App\TheatreBooking::forBusiness($b->business_id)->where('contact_id', $b->contact_id)->where('procedure_id', $b->procedure_id)->where('id', '>', $b->id)->where('status', '!=', 'cancelled')->exists())<button type="button" class="btn btn-default btn-sm" data-th-post="{{ url('theatre/' . $b->id . '/keep') }}" id="th_keep">@lang('oppre.keep')</button>@endif</div>@endif</div>
    @elseif ($warn)
        <div class="th-warn" id="th_warn"><ul>@foreach ($warn as $w)<li>{{ $w }}</li>@endforeach</ul></div>
    @endif

    <div class="row">
        <div class="col-md-8">
            @if ($old_kind)
                <div class="th-card mc-mute">@lang('theatre.w_old')</div>
            @else
            {{-- consent --}}
            <div class="th-card {{ $b->consent_by === 'refused' ? 'warn' : '' }}" id="th_c_consent">
                <h3><span class="th-dot {{ $b->consent_by === 'refused' ? 'bad' : ($b->consent_by ? 'ok' : ($open ? 'on' : '')) }}"><i class="fas {{ $b->consent_by === 'refused' ? 'fa-times' : ($b->consent_by ? 'fa-check' : 'fa-signature') }}" aria-hidden="true"></i></span> @lang('theatre.consent')
                    <span class="go">
                        @if ($open)<a href="{{ url('theatre/' . $b->id . '/paper/consent') }}" target="_blank" class="btn btn-default btn-sm"><i class="fas fa-print" aria-hidden="true"></i> @lang('theatre.consent_print')</a>@endif
                        @if ($prep && $open)<button type="button" class="btn {{ $b->consent_by ? 'btn-default' : 'btn-primary' }} btn-sm" data-th-open="th_consent">{{ __($b->consent_by ? 'theatre.consent_again' : 'theatre.consent_do') }}</button>@endif
                    </span></h3>
                @if ($b->consent_by)
                    <p><b class="{{ $b->consent_by === 'refused' ? 'mc-red' : '' }}">{{ __('theatre.c_' . $b->consent_by) }}</b>{{ $b->consent_name ? ', ' . $b->consent_name : '' }}{{ $b->consent_note ? ' · ' . $b->consent_note : '' }} <span class="th-sub">({{ __('theatre.by_at', ['name' => $name($b->consentRecorder), 'time' => $t($b->consent_at)]) }})</span></p>
                @else
                    <p class="mc-mute">@lang('theatre.consent_no') {{ $open ? __('theatre.consent_help') : '' }}</p>
                @endif
                @if (($prep && $b->status !== 'cancelled') || $b->attachments->isNotEmpty())
                    <details {{ $b->attachments->isNotEmpty() ? 'open' : '' }}><summary>@lang('theatre.consent_files') {{ $b->attachments->count() ? '(' . $b->attachments->count() . ')' : '' }}</summary>@include('clinic.partials.attachments', ['type' => 'theatre_booking', 'owner' => $b, 'readonly' => ! $prep])</details>
                @endif
            </div>

            {{-- the anaesthetist's visit, what the patient does before (App\Utils\SurgeryPlan) --}}
            @if ($b->status !== 'cancelled' && \App\Utils\SurgeryPlan::ready())@include('theatre.partials.anaesthesia_card')@endif

            {{-- the steps --}}
            @foreach ($S::STEPS as $i => $s)
                @php
                    $c = $checks[$s] ?? null;
                    $mine = $s === 'ready' ? $prep : $run;
                    $hot = $next === $s && $b->consent_by !== 'refused';
                    $can = ! $c && $mine && $b->consent_by !== 'refused' && ($hot || ($s === 'sign_in' && $next === 'ready'));
                    $fix = $c && $mine && $S::correctable($b, $s);
                    $passed = ! $c && ! $can && ! $hot && ($b->status !== 'scheduled' || ($s === 'ready' && isset($checks['sign_in']))) && in_array($s, ['ready', 'sign_in', 'time_out'], true);
                    $is_bad = $c && ($c->skipped || $c->why_anyway || array_intersect((array) $c->answers, $S::BAD));
                    if ($can || $fix) {
                        $wins[$s] = $fix ? $c : null;
                    }
                    $hide = $s === 'recovery' && ! $c && ! $hot && $b->status === 'completed';
                @endphp
                @continue($hide || ($b->status === 'cancelled' && ! $c))
                <div class="th-card {{ $hot ? 'now' : '' }}" id="th_c_{{ $s }}">
                    <h3 class="{{ ! $c && ! $hot ? 'th-later' : '' }}"><span class="th-dot {{ $c ? ($c->skipped ? 'bad' : 'ok') : ($hot ? 'on' : '') }}">@if ($c)<i class="fas {{ $c->skipped ? 'fa-forward' : 'fa-check' }}" aria-hidden="true"></i>@else{{ $i + 1 }}@endif</span> {{ __('theatre.s_' . $s) }}
                        @if ($c)<span class="th-sub">{{ $c->skipped ? __('theatre.not_filled') . ' · ' : '' }}{{ __('theatre.by_at', ['name' => $name($c->by), 'time' => $t($c->done_at)]) }}</span>@elseif ($passed)<span class="th-sub">@lang('theatre.not_filled')</span>@endif
                        <span class="go">
                            @if ($can)<button type="button" class="btn {{ $hot ? 'btn-success' : 'btn-default' }}" data-th-open="th_{{ $s }}">{{ __('theatre.do_' . $s) }}</button>@endif
                            @if ($fix)<button type="button" class="btn btn-default btn-sm" data-th-open="th_{{ $s }}">@lang('theatre.do_fix')</button>@endif
                        </span></h3>
                    @if (! $c && ! $passed)<p class="mc-mute">{{ __('theatre.h_' . $s) }}</p>@endif
                    @if ($c && $c->why_anyway)<p class="mc-red"><b>@lang('theatre.why_was')</b> {{ $c->why_anyway }}</p>@endif
                    @if ($c && $c->answers)
                        <details {{ $is_bad ? 'open' : '' }}><summary>@lang('theatre.more')</summary><ul class="th-ans">
                            @foreach ($c->answers as $item => $v)<li><span>{{ __('theatre.i_' . $s . '_' . $item, ['n' => $b->blood_units]) }}{{ ! empty($c->notes[$item]) ? ' · ' . $c->notes[$item] : '' }}</span><b class="{{ in_array($v, $S::BAD, true) ? 'bad' : 'mc-green' }}">{{ __('theatre.a_' . $v) }}</b></li>@endforeach
                            @if ($s === 'recovery' && ! empty($c->notes['coma_id']) && ($cr = \App\ComaScore::find($c->notes['coma_id'])))<li><span>@lang('theatre.coma')</span><b style="color:{{ \App\Utils\ComaScore::colour($cr) }}">{{ \App\Utils\ComaScore::line($cr) }}</b></li>@endif
                            @if ($s === 'recovery' && $c->notes)<li><span>@lang('theatre.to')</span><b>{{ __('theatre.to_' . ($c->notes['to'] ?? 'ward')) }}{{ ! empty($c->notes['handed_to']) ? ' · ' . $c->notes['handed_to'] : '' }}</b></li>@endif
                        </ul></details>
                    @endif
                    @if ($s === 'time_out' && $b->status === 'scheduled' && $run && $b->consent_by !== 'refused')
                        <p style="margin-top:10px"><button type="button" class="btn btn-danger btn-sm" data-th-open="th_now" style="white-space:normal"><i class="fas fa-bolt" aria-hidden="true"></i> @lang('theatre.start_now')</button></p>
                    @endif
                    @if ($s === 'time_out' && $b->started_at)
                        <p class="mc-mute">{{ collect([$b->surgeon ? __('theatre.surgeon') . ': ' . $name($b->surgeon) : null, $b->anaesthetist ? __('theatre.anaesthetist') . ': ' . $name($b->anaesthetist) : null])->merge($b->team->map(fn ($m) => __('theatre.r_' . $m->role) . ': ' . ($m->user_id ? $name($m->by) : $m->name)))->filter()->implode(' · ') }}</p>
                    @endif
                </div>
            @endforeach

            {{-- a caesarean: why, and the birth (App\Utils\CaesareanCare) --}}
            @if ($b->status !== 'cancelled' && \App\Utils\CaesareanCare::is($b))@include('theatre.partials.birth_card')@endif

            {{-- the sets of instruments opened (App\Utils\SterileCare) --}}
            @if ($b->status !== 'cancelled' && \App\Utils\SterileCare::used($b->business_id) && (\App\Utils\SterileCare::takes($b) || \App\Utils\SterileCare::of($b)->isNotEmpty()))@include('theatre.instruments.card')@endif

            {{-- the pieces taken (App\Utils\TissueCare) --}}
            @if (\App\Utils\TissueCare::ready() && \App\Utils\TissueCare::takes($b))@include('theatre.samples.card')@endif

            {{-- the anaesthesia chart --}}
            @if ($S::takesReadings($b) || $b->readings->isNotEmpty())
                <div class="th-card" id="th_readings">
                    <h3><i class="fas fa-heartbeat" aria-hidden="true"></i> @lang('theatre.readings') @if ($run && $S::takesReadings($b))<span class="go"><button type="button" class="btn btn-primary btn-sm" data-th-open="th_reading"><i class="fas fa-plus" aria-hidden="true"></i> @lang('theatre.reading_add')</button></span>@endif</h3>
                    @if ($b->readings->isEmpty())
                        <p class="mc-mute">@lang('theatre.no_reading') @lang('theatre.readings_h')</p>
                    @else
                        @php $th_coma = $S::comaByTime($b); @endphp
                        <div class="table-responsive" style="margin-top:8px"><table class="th-tbl"><thead><tr><th>@lang('theatre.time')</th>@if ($th_coma)<th>@lang('theatre.coma')</th>@endif<th>@lang('theatre.v_bp')</th><th>@lang('theatre.v_pulse')</th><th>@lang('theatre.v_spo2')</th><th>@lang('theatre.v_respiratory_rate')</th><th>@lang('theatre.v_temperature')</th><th>@lang('theatre.given')</th><th></th></tr></thead><tbody>
                            @foreach ($b->readings as $r)
                                @php $rc = $th_coma[$r->taken_at->format('Y-m-d H:i')] ?? null; @endphp
                                <tr class="{{ \App\Utils\WardCare::danger($r, \App\Utils\VisitChecks::ageOf($b->contact_id)) || ($rc && \App\Utils\ComaScore::deep($rc)) ? 'mc-red' : '' }}"><td><b>{{ $r->taken_at->format('H:i') }}</b></td>@if ($th_coma)<td>@if ($rc)<b style="color:{{ \App\Utils\ComaScore::colour($rc) }}" title="{{ \App\Utils\ComaScore::line($rc) }}">{{ \App\Utils\ComaScore::short($rc) ?: '•' }}</b>@endif</td>@endif<td>{{ $r->bp_systolic ? $r->bp_systolic . '/' . ($r->bp_diastolic ?: '–') : '' }}</td><td>{{ $r->pulse }}</td><td>{{ $r->spo2 }}</td><td>{{ $r->respiratory_rate }}</td><td>{{ $r->temperature ? (float) $r->temperature : '' }}</td><td>{{ $r->given }}</td>
                                    <td>@if ($run && (int) $r->recorded_by === (int) auth()->id() && $r->created_at->gt(now()->subDay()))<button type="button" class="btn btn-default btn-xs" data-th-post="{{ url('theatre/' . $b->id . '/reading/' . $r->id . '/remove') }}" data-q="@lang('theatre.reading_remove_q')" aria-label="@lang('theatre.reading_remove')" title="@lang('theatre.reading_remove')"><i class="fas fa-times" aria-hidden="true"></i></button>@endif</td></tr>
                            @endforeach
                        </tbody></table></div>
                    @endif
                </div>
            @endif
            @endif

            {{-- the wound, once the operation is over (App\Utils\WoundCare) --}}
            @if ($b->status === 'completed' && $b->outcome !== 'died' && \App\Utils\WoundCare::on($b->business_id) && \App\Utils\WoundCare::maySee())@include('theatre.wounds.card')@endif

            {{-- the report --}}
            @if (in_array($b->status, ['in_progress', 'completed'], true))
                @php
                    $write = $run && $S::reportOpen($b);
                    $has = $b->intraop_notes || $b->postop_notes;
                @endphp
                <div class="th-card {{ $b->status === 'completed' && ! $b->reported_at ? 'now' : '' }}" id="report">
                    <h3><i class="fas fa-file-medical" aria-hidden="true"></i> @lang('theatre.report') @if ($b->reported_at && $b->reported_by)<span class="th-sub">{{ __('theatre.report_by', ['name' => $name($b->reporter), 'time' => $t($b->reported_at)]) }}</span>@endif
                        <span class="go">@if ($has)<a href="{{ url('theatre/' . $b->id . '/paper/report') }}" target="_blank" class="btn btn-default btn-sm"><i class="fas fa-print" aria-hidden="true"></i> @lang('theatre.p_report')</a>@endif
                        @if ($write)<button type="button" class="btn {{ $has ? 'btn-default' : 'btn-primary' }} btn-sm" data-th-show="th_report">{{ __($has ? 'theatre.report_change' : 'theatre.report_write') }}</button>@endif</span></h3>
                    @if ($has)
                        @foreach (['done_name' => 'done_name', 'intraop_notes' => 'found_done', 'complications' => 'complications', 'specimens' => 'specimens', 'postop_notes' => 'after'] as $f => $l)
                            @if ($b->{$f})<p style="white-space:pre-line"><b>{{ __('theatre.' . $l) }}</b><br>{{ $b->{$f} }}</p>@endif
                        @endforeach
                        @if ($b->blood_loss !== null)<p><b>@lang('theatre.blood_loss')</b> {{ $b->blood_loss }}</p>@endif
                    @else
                        <p class="mc-mute">@lang('theatre.report_none')</p>
                    @endif
                    @if ($b->admission_id && optional($b->admission)->status === 'active' && auth()->user()->can('consultation.create'))<p class="mc-mute">@lang('theatre.after_rx') <a href="{{ url('admissions/' . $b->admission_id . '/round') }}">@lang('theatre.write_round')</a></p>@endif
                    @if ($write)
                        <form class="th-form" id="th_report" data-url="{{ url('theatre/' . $b->id . '/report') }}" style="display:none;margin-top:12px" autocomplete="off">
                            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                            <div class="form-group" data-f="intraop_notes"><label for="rp_i">@lang('theatre.found_done') *</label><textarea name="intraop_notes" id="rp_i" class="form-control pi-points" rows="6" maxlength="10000">{{ $b->intraop_notes }}</textarea><div class="err" role="alert"></div></div>
                            <div class="form-group"><label for="rp_c">@lang('theatre.complications')</label><textarea name="complications" id="rp_c" class="form-control pi-points" rows="2" maxlength="3000" placeholder="@lang('theatre.complications_ph')">{{ $b->complications }}</textarea></div>
                            <div class="form-group"><label for="rp_p">@lang('theatre.after')</label><textarea name="postop_notes" id="rp_p" class="form-control pi-points" rows="3" maxlength="10000">{{ $b->postop_notes }}</textarea></div>
                            <div class="row">
                                <div class="col-sm-6"><div class="form-group"><label for="rp_s">@lang('theatre.specimens')</label><input type="text" name="specimens" id="rp_s" class="form-control" maxlength="240" value="{{ $b->specimens ?: (optional($checks['sign_out'] ?? null)->notes['specimen'] ?? '') }}"></div></div>
                                <div class="col-sm-6"><div class="form-group" data-f="blood_loss"><label for="rp_b">@lang('theatre.blood_loss')</label><input type="text" inputmode="numeric" name="blood_loss" id="rp_b" class="form-control" maxlength="5" value="{{ $b->blood_loss }}"><div class="err" role="alert"></div></div></div>
                                <div class="col-sm-12"><div class="form-group"><label for="rp_d">@lang('theatre.done_name')</label><input type="text" name="done_name" id="rp_d" class="form-control" maxlength="180" value="{{ $b->done_name }}"></div></div>
                            </div>
                            <p class="mc-mute">@lang('theatre.report_until')</p>
                            <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button>
                        </form>
                    @endif
                </div>
            @endif

            {{-- notes added, moves --}}
            @if ($b->notesAdded->isNotEmpty() || ($run && $b->status !== 'scheduled'))
                <div class="th-card" id="th_notes">
                    <h3>@lang('theatre.notes') @if ($run)<span class="go"><button type="button" class="btn btn-default btn-sm" data-th-show="th_note">@lang('theatre.note_add')</button></span>@endif</h3>
                    @foreach ($b->notesAdded as $n)
                        <p style="white-space:pre-line">@if ($n->kind === 'moved')<b>@lang('theatre.moved')</b>{{ $n->reason ? ' (' . __('theatre.x_' . $n->reason) . ')' : '' }}: @endif{{ $n->body }} <span class="th-sub">({{ __('theatre.by_at', ['name' => $name($n->by), 'time' => $t($n->created_at)]) }})</span></p>
                    @endforeach
                    @if ($run)
                        <form class="th-form" id="th_note" data-url="{{ url('theatre/' . $b->id . '/note') }}" style="display:none;margin-top:10px" autocomplete="off"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div><textarea name="body" class="form-control pi-points" rows="3" maxlength="5000" placeholder="@lang('theatre.note_ph')" aria-label="@lang('theatre.note_add')"></textarea><button type="submit" class="btn btn-success th-save" style="margin-top:8px">@lang('messages.save')</button></form>
                    @endif
                </div>
            @endif
        </div>

        <div class="col-md-4">
            @if (\App\Utils\TheatreCosts::ready())@include('theatre.costs.card')@endif
            @include('blood.partials.of_patient', ['contact_id' => $b->contact_id])
            <div class="th-card" style="margin-top:10px"><h3>@lang('theatre.facts')</h3>
                <dl class="th-facts" style="margin:10px 0 0">
                    <dt>@lang('theatre.diagnosis')</dt><dd>{{ $b->diagnosis ?: '—' }}</dd>
                    <dt>@lang('theatre.blood_group')</dt><dd><b class="{{ $facts['blood_group'] ? '' : 'mc-amber' }}">{{ $facts['blood_group'] ?: __('theatre.bg_unknown') }}</b></dd>
                    @if ($b->blood_units)<dt>@lang('theatre.blood_units')</dt><dd><b>{{ $b->blood_units }}</b>
                        @if (! $b->ended_at && ! in_array($b->status, ['cancelled', 'completed'], true) && \App\Utils\BloodBank::on($b->business_id) && \App\Utils\BloodCare::mayAsk() && ! \App\Utils\BloodCare::ofPatient($b->business_id, $b->contact_id)->contains(fn ($r) => $r->status !== 'cancelled'))
                            <div style="margin-top:6px"><a href="{{ url('blood-bank/ask?operation=' . $b->id) }}" class="btn btn-sm btn-primary" id="th_blood"><i class="fas fa-tint" aria-hidden="true"></i> @lang('blood.ask')</a></div>
                        @endif</dd>@endif
                    @if ($b->preop_notes)<dt>@lang('theatre.notes_before')</dt><dd style="white-space:pre-line">{{ $b->preop_notes }}</dd>@endif
                    <dt>@lang('theatre.last_results')</dt><dd>
                        @forelse ($facts['labs'] as $l)
                            <div>{{ $l->test_name }}: <b class="{{ in_array($l->result_flag, ['critical', 'high', 'low'], true) ? 'mc-red' : '' }}">{{ \Illuminate\Support\Str::limit(preg_replace('/\s+/', ' ', strip_tags((string) $l->result_value)), 60) }} {{ $l->unit }}</b> <span class="th-sub">{{ \Carbon\Carbon::parse($l->resulted_at)->format('d/m') }}</span></div>
                        @empty
                            <span class="mc-mute">@lang('theatre.no_results')</span>
                        @endforelse</dd>
                    @if ($facts['earlier']->isNotEmpty())<dt>@lang('theatre.earlier')</dt><dd>@foreach ($facts['earlier'] as $o)<div><a href="{{ url('theatre/' . $o->id) }}">{{ $o->done_name ?: $o->procedure_name }}</a> <span class="th-sub">{{ ($o->started_at ?: $o->scheduled_at)->format('d/m/Y') }}</span>@if ($o->complications)<div class="mc-amber">{{ \Illuminate\Support\Str::limit($o->complications, 120) }}</div>@endif</div>@endforeach</dd>@endif
                    <dt>@lang('theatre.surgeon')</dt><dd>{{ $name($b->surgeon) ?: __('theatre.not_said') }}</dd>
                    <dt>@lang('theatre.anaesthetist')</dt><dd>{{ $name($b->anaesthetist) ?: __('theatre.not_said') }}</dd>
                    <dt>@lang('theatre.anaesthesia')</dt><dd>{{ $b->anaesthesia ? __('theatre.an_' . $b->anaesthesia) : __('theatre.not_said') }}</dd>
                    @if ($b->started_at)
                        <dt>@lang('theatre.p_start_end')</dt><dd>{{ $b->started_at->format('d/m H:i') }}{{ $b->ended_at ? ' – ' . $b->ended_at->format('H:i') . ' · ' . $S::minutes($b->started_at->diffInMinutes($b->ended_at)) : '' }}
                            @if ($S::delay($b) > 30 && $b->urgency === 'planned')<div class="mc-amber">{{ __('theatre.late_by', ['time' => $S::minutes($S::delay($b))]) }}</div>@endif</dd>
                    @endif
                    <dt>@lang('lang_v1.total_fee')</dt><dd><span class="display_currency" data-currency_symbol="true">{{ $b->fee_charged && $b->charged_amount !== null ? $b->charged_amount : $b->total_fee }}</span> @if ($b->fee_charged)<span class="label label-success">{{ __($b->charged_amount !== null && (float) $b->charged_amount == 0 ? 'theatre.not_billed' : 'theatre.billed') }}</span>@endif</dd>
                </dl>
                @if ($b->outcome === 'died' && auth()->user()->can('clinic_document.issue'))<p style="margin-top:12px"><a class="btn btn-default" href="{{ url('clinic/documents/create?type=death_certificate&contact_id=' . $b->contact_id) }}">@lang('theatre.died_next')</a></p>@endif
            </div>
        </div>
    </div>
</section>

@foreach ($wins as $s => $c)
    @include('theatre.partials.check_win', ['step' => $s, 'old' => $c])
@endforeach
@include('theatre.partials.windows')
@if ($b->status === 'completed' && $b->outcome !== 'died' && \App\Utils\WoundCare::on($b->business_id) && \App\Utils\WoundCare::maySee())@include('theatre.wounds.windows')@endif
@if (\App\Utils\TissueCare::ready() && \App\Utils\TissueCare::takes($b))@include('theatre.samples.windows')@endif
@include('theatre.partials.js')
@include('clinic.partials.points_js')
@endsection
