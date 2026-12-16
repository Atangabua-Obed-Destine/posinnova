{{--
    PosInnova: on a bill, what exists for a family that cannot pay (App\Utils\SocialHelp): the request waiting, the plan
    running, or a way to ask. $contact_id; $owes: something is owed now.
--}}
@if(\App\Utils\SocialHelp::available() && \App\Utils\SocialHelp::canView())
    @php
        $cp_bid = session('user.business_id');
        $cp_wait = \App\Utils\SocialHelp::waitingFor($cp_bid, $contact_id);
        $cp_plan = app(\App\Utils\SocialHelp::class)->planFor($cp_bid, $contact_id);
        $cp_m = fn ($x) => '<span class="display_currency" data-currency_symbol="true">' . e((float) $x) . '</span>';
        $cp_link = fn ($c) => '<a href="' . url('clinic/social/' . $c->id) . '">' . e($c->ref_no) . '</a>';
    @endphp
    <div class="cant-pay" style="margin:8px 0 12px">
        @if($cp_plan && ! $cp_plan['done'])
            <p class="cp-plan" style="margin:0 0 4px"><i class="fas fa-calendar-alt" aria-hidden="true"></i> <strong>@lang('social.plan_title')</strong> {!! $cp_link($cp_plan['case']) !!} ·
                @if($cp_plan['late'] > 0.004)<strong style="color:#b42318">{!! __('social.plan_late_since', ['amount' => $cp_m($cp_plan['late']), 'date' => $cp_plan['late_since']->format('d/m/Y')]) !!}</strong>
                @elseif($cp_plan['next']){!! $cp_plan['next']['today'] ? __('social.plan_next_today', ['amount' => $cp_m($cp_plan['next']['amount'])]) : __('social.plan_next', ['amount' => $cp_m($cp_plan['next']['amount']), 'date' => $cp_plan['next']['date']->format('d/m/Y')]) !!}@endif</p>
        @endif
        @if($cp_wait)
            <p class="cp-wait" style="margin:0;color:#92400e;font-weight:600"><i class="fas fa-hourglass-half" aria-hidden="true"></i> {!! __('social.waiting_here', ['ref' => $cp_link($cp_wait)]) !!}</p>
        @elseif($owes && \App\Utils\SocialHelp::canAsk())
            <p style="margin:0"><i class="fas fa-hands-helping" aria-hidden="true"></i> <a class="cp-ask" href="{{ url('clinic/social/create?contact=' . $contact_id) }}" title="{{ __('social.cant_pay_help') }}"><strong>@lang('social.cant_pay')</strong> @lang('social.ask_help_btn')</a></p>
        @endif
    </div>
@endif
