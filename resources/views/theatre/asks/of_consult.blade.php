{{-- PosInnova: on the page of a consultation: the operation asked for, what became of it, or ask now. $c --}}
@if (\App\Utils\SurgeryPlan::on($c->business_id) && (\App\Utils\SurgeryPlan::mayAsk() || \App\Utils\TheatreSafety::maySee()))
    @php
        $op_a = \App\Utils\SurgeryPlan::ofConsultation($c);
        $op_dead = optional(optional($c->patient)->patientDetails)->deceased_at;
        $op_new = \App\Utils\SurgeryPlan::mayAsk() && ! $op_dead && (! $op_a || $op_a->status === 'dropped');
        $op_day = \App\Utils\TheatreSafety::mayBook();
    @endphp
    @if ($op_a || $op_new)
        @include('theatre.partials.style')
        <div class="th-card" id="cons_op" style="display:flex;flex-wrap:wrap;gap:8px 14px;align-items:center">
            <i class="fas fa-procedures" aria-hidden="true"></i>
            <div style="flex:1 1 260px;min-width:0">
                @if ($op_a && $op_a->status !== 'dropped')
                    <b>{{ __('oppre.needs', ['op' => $op_a->procedure_name . ($op_a->side && $op_a->side !== 'none' ? ', ' . mb_strtolower(__('theatre.side_' . $op_a->side)) : '')]) }}</b> @if ($op_a->urgency !== 'planned')<span class="th-tag {{ $op_a->urgency }}">{{ __('theatre.urg_' . $op_a->urgency) }}</span>@endif
                    <div class="mc-mute">{{ $op_a->status === 'booked' && $op_a->booking ? __('oppre.has_day', ['date' => $op_a->booking->scheduled_at->format('d/m/Y H:i')]) : __('oppre.no_day') }}{{ $op_a->waiting ? ' · ' . __('oppre.wait_for') . ' ' . __('oppre.wt_' . $op_a->waiting) : '' }}</div>
                @elseif ($op_a)
                    {{ $op_a->procedure_name }}: <b>@lang('oppre.dropped_is')</b> ({{ __('oppre.dr_' . $op_a->drop_reason) }})
                @else
                    @lang('oppre.box_q')
                @endif
            </div>
            @if ($op_a && $op_a->status === 'booked' && \App\Utils\TheatreSafety::maySee())<a href="{{ url('theatre/' . $op_a->theatre_booking_id) }}" class="btn btn-default" id="cons_op_open">@lang('oppre.open_op')</a>
            @elseif ($op_a && $op_a->status === 'open' && $op_day)<a href="{{ url('theatre/create?ask=' . $op_a->id) }}" class="btn btn-success" id="cons_op_day"><i class="fas fa-calendar-alt" aria-hidden="true"></i> @lang('oppre.choose_day')</a>@endif
            @if ($op_a && $op_a->status === 'open')<a href="{{ url('theatre/before') }}#ask{{ $op_a->id }}" class="btn btn-default">@lang('oppre.see_list')</a>@endif
            @if ($op_new)<button type="button" class="btn btn-default" data-th-open="op_new" id="cons_op_ask"><i class="fas fa-plus" aria-hidden="true"></i> @lang('oppre.ask_do')</button>@endif
        </div>
        @if ($op_new)
            <div class="modal fade th-win mc-win" id="op_new" tabindex="-1" role="dialog" aria-labelledby="op_new_t"><div class="modal-dialog" role="document">
                <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/asks') }}">
                    <input type="hidden" name="consultation_id" value="{{ $c->id }}"><input type="hidden" name="diagnosis" value="{{ \Illuminate\Support\Str::limit(trim(preg_replace('/\s+/', ' ', (string) $c->diagnosis)), 240, '') }}">
                    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="op_new_t">@lang('oppre.box')</h4></div>
                    <div class="modal-body"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                        @include('theatre.asks.fields', ['pre' => '', 'id' => 'opn', 'o' => [], 'procs' => \App\Procedure::forBusiness($c->business_id)->active()->orderBy('name')->get(['id', 'name'])])
                        @if ($op_day)<div class="mc-ch"><label><input type="checkbox" name="day" value="1">@lang('oppre.day_now')</label></div>@endif</div>
                    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
                </form></div></div>
            <style>#op_new:has(.op-sel option:not([value=""]):checked) .op-name { display: none; }</style>
            @include('theatre.partials.js')
        @endif
    @endif
@endif
