@php
    $who = '<div class="mc-who"><b>' . e(optional($r->patient)->name) . '</b> <span class="mc-mute">' . e(optional($pd)->file_number) . '</span> ' . ($r->patient_group ? '<span class="bl-g">' . e($r->patient_group) . '</span>' : '') . '</div>';
    $bagline = fn ($g) => '<div class="mc-who"><b>' . e(optional($r->patient)->name) . '</b> <span class="mc-mute">' . e(optional($pd)->file_number) . '</span> ' . ($r->patient_group ? '<span class="bl-g">' . e($r->patient_group) . '</span>' : '') . '<div style="margin-top:4px">' . e(__('blood.the_bag')) . ' <b>' . e($g->number) . '</b> <span class="bl-g">' . e($g->blood_group) . '</span> ' . e(__('blood.until', ['date' => $g->expires_on->format('d/m/Y')])) . '</div></div>';
@endphp
@if ($open && ($ask || $work))
    @component('blood.partials.win', ['id' => 'w_units', 'title' => __('blood.change_units'), 'url' => url('blood-bank/requests/' . $r->id . '/units'), 'save' => __('messages.save')])
        <label for="wu_n">@lang('blood.how_many')</label><select name="units" id="wu_n" class="form-control">@for ($n = max(1, $c['out'] + $c['kept']); $n <= 20; $n++)<option {{ $n === (int) $r->units ? 'selected' : '' }}>{{ $n }}</option>@endfor</select>
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_cancel', 'title' => __('blood.cancel_request'), 'url' => url('blood-bank/requests/' . $r->id . '/cancel'), 'save' => __('blood.cancel_request'), 'cls' => 'btn-danger'])
        {!! $who !!}<label>@lang('blood.why_cancel')</label><div class="mc-ch" style="margin-top:2px">@foreach ($C::CANCEL as $k)<label><input type="radio" name="reason" value="{{ $k }}">{{ __('blood.c_' . $k) }}</label>@endforeach</div>
        <label for="wc_n" style="margin-top:10px">@lang('blood.details')</label><input type="text" name="note" id="wc_n" class="form-control" maxlength="240">
    @endcomponent
@endif
@if ($work && $open)
    @component('blood.partials.win', ['id' => 'w_group', 'title' => __('blood.step_group'), 'url' => url('blood-bank/requests/' . $r->id . '/group'), 'save' => __('messages.save')])
        {!! $who !!}
        @include('blood.partials.yesno', ['name' => 'label', 'f' => 'label', 'q' => __('blood.q_label'), 'help' => __('blood.q_label_h'), 'good' => 'yes'])
        <div class="th-q" data-f="patient_group"><div class="q">@lang('blood.q_group')</div>@include('blood.partials.groups', ['name' => 'patient_group'])<div class="err" role="alert"></div></div>
    @endcomponent
    @component('blood.partials.win', ['id' => 'w_match', 'title' => __($fresh ? 'blood.choose_bag' : 'blood.no_time'), 'url' => url('blood-bank/requests/' . $r->id . '/match'), 'save' => __('messages.save'), 'cls' => $fresh ? 'btn-primary' : 'btn-danger'])
        {!! $who !!}
        @if (! $fresh)<div class="th-warn" style="margin:0 0 10px">@lang('blood.no_time_h')</div>@endif
        <div data-f="bag_id">
            @forelse ($choices as $x)
                <label class="bl-pick"><input type="radio" name="bag_id" value="{{ $x['bag']->id }}"><span style="flex:1 1 auto;min-width:0"><b>{{ $x['bag']->number }}</b> <span class="bl-g">{{ $x['bag']->blood_group }}</span> {{ $x['bag']->volume ? $x['bag']->volume . ' ml' : '' }} <span class="mc-mute">{{ __('blood.until', ['date' => $x['bag']->expires_on->format('d/m')]) }}</span>
                    @if ($x['own'])<span class="th-tag ok">@lang('blood.brought_for')</span>@elseif ($x['other'])<span class="th-tag urgent">@lang('blood.for_other')</span>@elseif ($x['fit'] === 'same')<span class="th-tag ok">@lang('blood.same_group')</span>@elseif ($x['fit'] === 'ask')<span class="th-tag urgent">@lang('blood.with_reason')</span>@else<span class="th-tag">@lang('blood.goes_with')</span>@endif
                    @if ($x['bag']->expires_on->lte(today()->addDays($B::SOON)))<span class="th-tag urgent">@lang('blood.use_first')</span>@endif</span></label>
            @empty<p class="mc-red" style="font-weight:600">@lang('blood.none_fits')</p>@endforelse
            <div class="err" role="alert"></div></div>
        @if ($cells)
            <div class="th-q" data-f="crossmatch" style="margin-top:10px"><div class="q">@lang('blood.q_match')</div>
                <div class="mc-ch">@if ($fresh)<label class="g"><input type="radio" name="crossmatch" value="ok">@lang('blood.x_ok')</label><label class="b"><input type="radio" name="crossmatch" value="bad">@lang('blood.x_bad')</label>@endif<label><input type="radio" name="crossmatch" value="none" {{ $fresh ? '' : 'checked' }}>@lang('blood.x_none')</label></div><div class="err" role="alert"></div></div>
        @endif
    @endcomponent
@endif
@foreach ($live as $i)
    @php $g = $i->bag; $wid = fn ($k) => 'w_' . $k . $i->id; $u = url('blood-bank/issues/' . $i->id); @endphp
    @if ($work && $i->status === 'held')
        @php [$fee, $less] = $C::price($i); @endphp
        @component('blood.partials.win', ['id' => $wid('out'), 'title' => __('blood.give_out'), 'url' => $u . '/out', 'save' => __('blood.give_out'), 'cls' => 'btn-success'])
            {!! $bagline($g) !!}
            @include('blood.partials.yesno', ['name' => 'seen', 'f' => 'seen', 'q' => __('blood.q_seen'), 'help' => __('blood.q_seen_h'), 'good' => 'yes', 'yes' => __('blood.all_right'), 'no' => __('blood.not_right')])
            <div class="form-group" data-f="taken_by"><label for="to{{ $i->id }}">@lang('blood.who_takes') *</label><input type="text" name="taken_by" id="to{{ $i->id }}" class="form-control" maxlength="140"><div class="err" role="alert"></div></div>
            <p class="mc-mute">@if ($fee > 0)@lang('blood.on_bill') <b class="display_currency" data-currency_symbol="true">{{ $fee }}</b>{{ $less ? ' (' . __('blood.family_gave') . ')' : '' }}@elseif ($g->paid_elsewhere)@lang('blood.paid_there')@else @lang('blood.no_price')@endif</p>
            <p class="mc-mute"><i class="fas fa-clock" aria-hidden="true"></i> @lang('blood.start_soon')</p>
        @endcomponent
    @endif
    @if ($work && $i->status === 'out')
        @component('blood.partials.win', ['id' => $wid('back'), 'title' => __('blood.it_came_back'), 'url' => $u . '/back', 'save' => __('messages.save')])
            {!! $bagline($g) !!}
            @include('blood.partials.yesno', ['name' => 'cold', 'f' => 'cold', 'q' => __('blood.q_cold'), 'help' => __('blood.q_cold_h'), 'good' => 'yes'])
            <div class="form-group" data-f="back_why"><label for="bw{{ $i->id }}">@lang('blood.why_back') *</label><input type="text" name="back_why" id="bw{{ $i->id }}" class="form-control" maxlength="180"><div class="err" role="alert"></div></div>
        @endcomponent
    @endif
    @if ($give && $i->status === 'out')
        @component('blood.partials.win', ['id' => $wid('start'), 'title' => __('blood.start'), 'url' => $u . '/start', 'save' => __('blood.start'), 'cls' => 'btn-success'])
            {!! $bagline($g) !!}
            <p class="mc-mute" style="margin-top:0">@lang('blood.bedside_h')</p>
            @foreach ($C::CHECKS as $k)@include('blood.partials.yesno', ['name' => 'c[' . $k . ']', 'f' => 'c_' . $k, 'q' => __('blood.ch_' . $k, ['name' => optional($r->patient)->name, 'bag' => $g->number, 'g' => $g->blood_group, 'p' => $r->patient_group ?: '?', 'date' => $g->expires_on->format('d/m/Y')]), 'good' => 'yes'])@endforeach
            @include('blood.partials.yesno', ['name' => 'c[agree]', 'f' => 'c_agree', 'q' => __('blood.ch_agree'), 'good' => 'yes', 'extra' => ['urgent' => __('blood.ch_agree_urgent')]])
            <div class="form-group"><label for="st2{{ $i->id }}">@lang('blood.second')</label>@include('theatre.partials.staff', ['name' => 'second_id', 'id' => 'st2' . $i->id, 'empty' => __('blood.choose')])<input type="text" name="second_name" class="form-control" style="margin-top:6px" maxlength="140" placeholder="@lang('blood.second_other')" aria-label="@lang('blood.second_other')"></div>
            <label>@lang('blood.signs_before')</label>@include('theatre.partials.vitals', ['pre' => 'sv' . $i->id])
            @include('theatre.partials.when')
        @endcomponent
    @endif
    @if ($give && $i->status === 'running')
        @component('blood.partials.win', ['id' => $wid('read'), 'title' => __('blood.write_signs'), 'url' => $u . '/reading', 'save' => __('messages.save')])
            {!! $bagline($g) !!}<p class="mc-mute" style="margin-top:0">@lang('blood.signs_h')</p>@include('theatre.partials.vitals', ['pre' => 'rv' . $i->id])@include('theatre.partials.when')
        @endcomponent
        @component('blood.partials.win', ['id' => $wid('end'), 'title' => __('blood.end'), 'url' => $u . '/end', 'save' => __('messages.save'), 'cls' => 'btn-success'])
            {!! $bagline($g) !!}
            <div class="th-q" data-f="how"><div class="q">@lang('blood.q_how')</div><div class="mc-ch"><label class="g"><input type="radio" name="how" value="done">@lang('blood.how_done')</label><label class="b"><input type="radio" name="how" value="stopped">@lang('blood.how_stopped')</label></div><div class="err" role="alert"></div></div>
            <div data-if="how=stopped" style="display:none"><div class="form-group" data-f="stop_why"><label for="sw{{ $i->id }}">@lang('blood.why_stopped') *</label><input type="text" name="stop_why" id="sw{{ $i->id }}" class="form-control" maxlength="180"><div class="err" role="alert"></div></div></div>
            <div class="form-group" data-f="ml"><label for="ml{{ $i->id }}">@lang('blood.ml_given')</label><input type="text" inputmode="numeric" name="ml" id="ml{{ $i->id }}" class="form-control" style="max-width:160px" maxlength="4" placeholder="{{ $g->volume }}"><div class="err" role="alert"></div></div>
            <label>@lang('blood.signs_after')</label>@include('theatre.partials.vitals', ['pre' => 'ev' . $i->id])
            @include('theatre.partials.when')
        @endcomponent
    @endif
    @if (($give || $work) && $i->started_at && (! $i->ended_at || $i->ended_at->gt(now()->subDays(14))))
        @component('blood.partials.win', ['id' => $wid('react'), 'title' => __('blood.a_reaction'), 'url' => $u . '/reaction', 'save' => __('blood.reaction_send'), 'cls' => 'btn-danger'])
            {!! $bagline($g) !!}
            <div class="th-q" data-f="signs"><div class="q">@lang('blood.q_signs')</div><div class="mc-ch">@foreach ($C::SIGNS as $k)<label class="{{ in_array($k, $C::GRAVE, true) ? 'b' : '' }}"><input type="checkbox" name="signs[]" value="{{ $k }}">{{ __('blood.s_' . $k) }}</label>@endforeach</div><div class="err" role="alert"></div></div>
            <div class="th-q" data-f="severity"><div class="q">@lang('blood.q_sev')</div><div class="mc-ch"><label><input type="radio" name="severity" value="mild">@lang('blood.sev_mild')</label><label class="b"><input type="radio" name="severity" value="serious">@lang('blood.sev_serious')</label></div><div class="err" role="alert"></div></div>
            @if ($i->status === 'running')@include('blood.partials.yesno', ['name' => 'stopped', 'f' => 'stopped', 'q' => __('blood.q_stopped'), 'good' => 'yes'])@endif
            <div class="form-group" data-f="reaction_done"><label for="rd{{ $i->id }}">@lang('blood.what_done')</label><textarea name="reaction_done" id="rd{{ $i->id }}" class="form-control" rows="2" maxlength="900" placeholder="@lang('blood.what_done_ph')"></textarea><div class="err" role="alert"></div></div>
            <label>@lang('blood.signs_now')</label>@include('theatre.partials.vitals', ['pre' => 'xv' . $i->id])
            @include('theatre.partials.when')
        @endcomponent
        @if ($work && $i->reaction_at && ! $i->finding)
            @component('blood.partials.win', ['id' => $wid('find'), 'title' => __('blood.write_finding'), 'url' => $u . '/finding', 'save' => __('messages.save')])
                {!! $bagline($g) !!}<p class="mc-mute">@lang('blood.finding_h')</p><textarea name="finding" class="form-control" rows="3" maxlength="950" aria-label="@lang('blood.found')"></textarea>
            @endcomponent
        @endif
    @endif
@endforeach
