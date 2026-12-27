{{-- PosInnova: on her labour (page, or $short on the board): where the caesarean stands (App\Utils\CaesareanCare). $w --}}
@if (\App\Utils\CaesareanCare::ready() && $w->status === 'open')
    @php
        $Cs = \App\Utils\CaesareanCare::class;
        $cs_c = $Cs::live($w->business_id, $w->contact_id);
        $cs_o = $Cs::operation($w);
        $cs_s = $cs_o ? ($cs_o->status === 'in_progress' ? 'running' : 'over') : ($cs_c ? $Cs::state($cs_c) : null);
        $cs_b = $cs_o ?: optional($cs_c)->booking;
        $cs_was = $Cs::previousWords($w->business_id, $w->contact_id, $w->started_at);
        $cs_ok = $cs_c && $Cs::on($w->business_id) && $Cs::mayDecide(auth()->user()) && in_array($cs_s, ['asked', 'booked'], true);
        $cs_t = fn ($d) => $d ? $d->format($d->isToday() ? 'H:i' : 'd/m H:i') : '';
    @endphp
    @if ($cs_was)<p class="lb-bad cs-was"><i class="fa fa-exclamation-triangle"></i> {{ $cs_was }}@if (empty($short)) @lang('caesar.previous_h')@endif</p>@endif
    @if (in_array($cs_s, ['asked', 'booked', 'running', 'over'], true))
        <div class="cs-now" style="background:#eff8ff;border:1px solid #b2ddff;border-radius:10px;padding:10px 12px;margin:8px 0;color:#1849a9;font-weight:600">
            <i class="fa fa-procedures"></i> {{ __('caesar.s_' . $cs_s, ['time' => $cs_t(optional($cs_c)->decided_at), 'at' => $cs_t($cs_s === 'booked' ? optional($cs_b)->scheduled_at : ($cs_s === 'over' ? optional($cs_b)->ended_at : optional($cs_b)->started_at))]) }}
            @if ($cs_s === 'running') <span style="font-weight:400">@lang('caesar.paused')</span>@endif
            @if ($cs_c)<div style="font-weight:400">{{ $Cs::why($cs_c) }}</div>@endif
            @if (empty($short))
                <div class="lb-btns">
                    @if ($cs_b && $cs_s !== 'asked' && \App\Utils\TheatreSafety::maySee(auth()->user()))<a class="btn btn-default" href="{{ url('theatre/' . $cs_b->id) }}" id="lbr_cs_op"><i class="fa fa-procedures"></i> @lang('caesar.see_op')</a>@endif
                    @if ($cs_ok)
                        <a class="btn btn-default" href="{{ url('caesareans/new?labour_watch_id=' . $w->id) }}" id="lbr_cs_change"><i class="fa fa-pencil-alt"></i> @lang('caesar.change')</a>
                        <button type="button" class="btn btn-default" data-th-show="lbr_cs_back" id="lbr_cs_back_btn">@lang('caesar.back')</button>
                    @endif
                </div>
                @if ($cs_ok)
                    @include('maternity.caesarean.back_form', ['cs_c' => $cs_c, 'fid' => 'lbr_cs_back'])
                    @include('theatre.partials.js')
                @endif
            @endif
        </div>
    @endif
@endif
