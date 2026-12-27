{{-- one wound: $b the operation, $s where it stands, $where = 'board' | 'op', $bed (still in a bed) --}}
@php
    $W = \App\Utils\WoundCare::class;
    $f = $W::of($b);
    $pd = optional($b->patient)->patientDetails;
    $wd_op = $b->done_name ?: $b->procedure_name;
    $wd_ask = $W::toJudge($b);
    $wd_open = $W::infected($b);
    $wd_w = $W::mayWrite();
    $wd_live = ! in_array($s['st'], ['off', 'closed'], true);
    $wd_who = optional($b->patient)->name . ' · ' . $wd_op;
    $wd_tel = fn ($p) => preg_replace('/[^\d+]/', '', (string) $p);
    $wd_first = in_array($s['st'], ['due', 'again', 'treat'], true);
    $wd_msg = in_array($s['st'], ['due', 'again'], true) ? 'ask' : ($s['st'] === 'judge' ? 'come' : ($s['st'] === 'treat' && $s['due'] ? 'again' : ($s['stitches'] ? 'stitches' : null)));
    $wd_wa = $wd_msg && $wd_live && ! $bed && $wd_w ? $W::whatsapp($b, $wd_msg) : null;
    $wd_col = $s['st'] === 'judge' ? ($wd_ask->level > 1 ? 'mc-red' : 'mc-amber') : ($s['st'] === 'treat' || $s['late'] ? 'mc-red' : ($s['st'] === 'done' ? 'mc-green' : ''));
@endphp
<div class="th-row wd-row {{ ($wd_ask && $wd_ask->level > 1) || $s['st'] === 'treat' ? 'emergency' : ($s['st'] === 'done' ? 'ok' : ($wd_live ? '' : 'off')) }}" id="wd{{ $b->id }}">
    @if ($where === 'board')
        <div><b>@can('patient.view')<a href="{{ url('patients/' . $b->contact_id) }}">{{ optional($b->patient)->name }}</a>@else{{ optional($b->patient)->name }}@endcan</b> <span class="mc-mute">{{ optional($pd)->file_number }}</span>
            @if ($bed)<span class="th-tag"><i class="fas fa-bed" aria-hidden="true"></i> {{ $bed['say'] }}</span>@endif</div>
        <div class="th-op"><a href="{{ url('theatre/' . $b->id) }}#th_wound">{{ $wd_op }}</a></div>
    @endif
    <div class="mc-mute">{{ collect([__('wound.since', ['date' => $W::opDay($b)->format('d/m/Y'), 'n' => $W::days($b)]), $where === 'board' ? trim((string) optional($b->surgeon)->user_full_name) : null, $f->wound_class ? __('wound.k_' . $f->wound_class) : null, $f->left_in ? __('wound.left_in') : null])->filter()->implode(' · ') }}</div>
    @if ($wd_live && $s['st'] !== 'done' && ! $bed)
        <div class="wd-tel">@if (optional($b->patient)->mobile)<a href="tel:{{ $wd_tel($b->patient->mobile) }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ $b->patient->mobile }}</a> <span class="mc-mute">{{ \App\Utils\ClinicFamily::contactLine($b->patient) }}</span>@else<span class="mc-red">@lang('wound.no_phone')</span>@endif
            @if (optional($pd)->next_of_kin_phone && $wd_tel($pd->next_of_kin_phone) !== $wd_tel(optional($b->patient)->mobile)) · <a href="tel:{{ $wd_tel($pd->next_of_kin_phone) }}">{{ $pd->next_of_kin_phone }}</a> <span class="mc-mute">{{ $pd->next_of_kin_name }}</span>@endif</div>
    @endif
    <div class="wd-line {{ $wd_col }}">{{ $W::line($b, $s) }}@if ($s['late'] && $s['on'] && in_array($s['st'], ['due', 'again'], true)) · {{ trans_choice('wound.late', $s['on']->diffInDays(today()), ['n' => $s['on']->diffInDays(today())]) }}@endif</div>
    @if ($wd_ask && $where === 'board')<div class="mc-mute">{{ __('wound.w_' . $wd_ask->how) }} · {{ __('theatre.by_at', ['name' => trim((string) optional($wd_ask->by)->user_full_name), 'time' => $wd_ask->checked_at->format('d/m H:i')]) }}</div>@if ($wd_ask->note)<div>{{ $wd_ask->note }}</div>@endif
    @elseif ($s['st'] === 'treat' && ($wd_said = $W::said($b)))<div>{{ $wd_said->judged_words }}@if ($f->germ) · <b>{{ $f->germ }}</b>@endif</div>@endif
    @if ($f->stitches_on && $wd_live)<div class="{{ $s['stitches'] ? 'mc-amber' : 'mc-mute' }}" @if ($s['stitches']) style="font-weight:600" @endif><i class="fas fa-cut" aria-hidden="true"></i> {{ __($f->stitches_out_at ? 'wound.st_out' : 'wound.st_on', ['date' => ($f->stitches_out_at ?: $f->stitches_on)->format('d/m/Y')]) }}</div>@endif

    @if ($where === 'op' && $b->woundChecks->isNotEmpty())
        <div class="wd-hist">@foreach ($b->woundChecks->reverse() as $c)
            <div><b>{{ $c->checked_at->format('d/m/Y H:i') }}</b> <span class="mc-mute">{{ __('wound.day', ['n' => $W::days($b, $c->checked_at)]) }} · {{ $c->answered ? __('wound.w_' . $c->how) : __('wound.nobody') }} · {{ trim((string) optional($c->by)->user_full_name) }}</span>
                @if ($c->answered)
                    <div class="{{ ['mc-green', 'mc-amber', 'mc-red'][$c->level] }}" style="font-weight:600">{{ $W::signsLine($c) }}</div>
                    @if ($c->note)<div>{{ $c->note }}</div>@endif
                    @if ($c->judged_at)<div><b>{{ __('wound.j_' . $c->judged) }}</b>{{ $c->judged_words ? ': ' . $c->judged_words : '' }}{{ $c->again_on ? ' · ' . __('wound.again', ['date' => $c->again_on->format('d/m/Y')]) : '' }} <span class="mc-mute">({{ __('theatre.by_at', ['name' => trim((string) optional($c->judge)->user_full_name), 'time' => $c->judged_at->format('d/m H:i')]) }})</span></div>@endif
                @endif
                @if ($wd_live && $wd_w && $W::removable($c, auth()->user()))<button type="button" class="btn btn-link btn-sm" style="padding:4px 0" data-th-post="{{ url('theatre/wounds/checks/' . $c->id . '/remove') }}" data-q="{{ __('wound.remove_q') }}">@lang('wound.do_remove')</button>@endif</div>
        @endforeach</div>
    @endif

    @if ($wd_w)<div class="acts">
        @if ($wd_ask && $W::mayJudge())<button type="button" class="btn btn-success wd-w" data-th-open="wd_judge" data-url="{{ url('theatre/wounds/checks/' . $wd_ask->id . '/judge') }}" data-who="{{ $wd_who }}" data-says="{{ $W::signsLine($wd_ask) }}{{ $wd_ask->note ? "\n" . $wd_ask->note : '' }}" data-open="{{ $wd_open ? 1 : '' }}" data-v="{{ json_encode(['depth' => $f->depth, 'germ' => $f->germ]) }}"><i class="fas fa-user-md" aria-hidden="true"></i> @lang('wound.do_judge')</button>@endif
        @if ($wd_live)<button type="button" class="btn {{ $wd_first && $s['due'] ? 'btn-success' : 'btn-default' }} wd-w" data-th-open="wd_look" data-url="{{ url('theatre/' . $b->id . '/wound/look') }}" data-who="{{ $wd_who }}" data-open="{{ $wd_open ? 1 : '' }}" data-v="{{ json_encode(['how' => $bed || $where === 'op' ? 'seen' : 'phone', 'depth' => $f->depth, 'germ' => $f->germ]) }}"><i class="fas fa-pen" aria-hidden="true"></i> {{ __($bed || $where === 'op' ? 'wound.do_look' : 'wound.do_answers') }}</button>@endif
        @if ($s['stitches'])<button type="button" class="btn {{ $s['st'] === 'judge' || ($wd_first && $s['due']) ? 'btn-default' : 'btn-success' }}" data-th-post="{{ url('theatre/' . $b->id . '/wound/stitches') }}" data-q="{{ __('wound.stitches_q') }}"><i class="fas fa-cut" aria-hidden="true"></i> @lang('wound.do_stitches')</button>@endif
        @if ($wd_first && $s['due'] && ! $bed && ! $s['tried'])<button type="button" class="btn btn-default" data-th-post="{{ url('theatre/' . $b->id . '/wound/tried') }}"><i class="fas fa-phone-slash" aria-hidden="true"></i> @lang('wound.do_tried')</button>@endif
        @if ($wd_wa)<a class="btn btn-default wd-wa" target="_blank" rel="noopener" href="{{ $wd_wa }}"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#15803d"></i> {{ __('wound.do_wa_' . $wd_msg) }}</a>@endif
        @if ($s['st'] === 'closed' && $f->closed_at)<button type="button" class="btn btn-default" data-th-post="{{ url('theatre/' . $b->id . '/wound/reopen') }}">@lang('wound.do_reopen')</button>
        @elseif ($s['st'] !== 'closed')
            @if ($where === 'op' && ($wd_live || ! optional($b->procedure)->no_wound || $W::mayAlways()))<button type="button" class="btn btn-default wd-w" data-th-open="wd_kind" data-url="{{ url('theatre/' . $b->id . '/wound/kind') }}" data-who="{{ $wd_who }}" data-v="{{ json_encode(['wound_class' => (string) $f->wound_class, 'left_in' => $f->left_in ? '1' : '', 'stitches_on' => optional($f->stitches_on)->toDateString(), 'no_wound' => $wd_live ? '' : '1']) }}"><i class="fas fa-sliders-h" aria-hidden="true"></i> @lang('wound.do_kind')</button>@endif
            @if ($wd_live && ! in_array($s['st'], ['done', 'unknown'], true) && ($where === 'op' || $s['tries'] > 1))<button type="button" class="btn btn-default wd-w" data-th-open="wd_close" data-url="{{ url('theatre/' . $b->id . '/wound/close') }}" data-who="{{ $wd_who }}">@lang('wound.do_close')</button>@endif
        @endif
    </div>@endif
</div>
