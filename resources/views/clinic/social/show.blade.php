@extends('layouts.app')
@section('title', $c->ref_no . ' · ' . optional($c->patient)->name)

@section('content')
@include('clinic.social.partials.style')
@php
    $m = fn ($x) => '<span class="display_currency" data-currency_symbol="true">' . e((float) $x) . '</span>';
    $d = fn ($x) => $x ? $x->format('d/m/Y') : '—';
    $plan_only = $c->planOnly();
    $reduced = round($c->shares->where('kind', 'reduction')->sum(fn ($r) => $r->left()), 4);
    $sponsored = round($c->shares->where('kind', 'sponsor')->sum(fn ($r) => $r->left()), 4);
    $running = $plan && ! $c->plan_ended_at;
    $outside = $running ? round($due - $plan['left'], 4) : 0;
    $can_approve = \App\Utils\SocialHelp::canApprove();
@endphp
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ optional($c->patient)->name }}
        <small>{{ $c->ref_no }}@if(optional(optional($c->patient)->patientDetails)->file_number) · {{ $c->patient->patientDetails->file_number }}@endif</small>
    </h1>
</section>
<section class="content" id="so_show" style="max-width:1080px">
    <div class="so-banner so-{{ $c->status }}" role="status" id="so_status">
        <strong>{{ __($c->status === 'approved' && $plan_only ? 'social.st_plan' : 'social.st_' . $c->status) }}</strong>
        <div>{{ __('social.asked_by', ['by' => optional($c->askedBy)->user_full_name, 'date' => $c->created_at->format('d/m/Y H:i')]) }}</div>
        @if($c->decided_by)<div>{{ __('social.decided_by', ['by' => optional($c->decidedBy)->user_full_name, 'date' => optional($c->decided_at)->format('d/m/Y H:i')]) }}</div>@endif
        @if($c->decision_note)<div style="margin-top:4px"><em>« {{ $c->decision_note }} »</em></div>@endif
        @if($c->may_leave && $c->status === 'approved')<div style="margin-top:4px"><i class="fas fa-door-open" aria-hidden="true"></i> @lang('social.may_leave')</div>@endif
    </div>

    <div class="so-figs">
        <div><small>@lang('social.owed_when_asked')</small><b>{!! $m($c->debt) !!}</b></div>
        @if($c->status === 'approved')
            @if($reduced > 0)<div><small>@lang('social.k_reduction')</small><b class="so-green">{!! $m($reduced) !!}</b></div>@endif
            @if($sponsored > 0)<div><small>{{ __('social.k_sponsor', ['name' => $c->sponsor_name]) }}</small><b class="so-green">{!! $m($sponsored) !!}</b></div>@endif
        @else
            @if($c->ask_reduction > 0)<div><small>@lang('social.reduction')</small><b>{!! $m($c->ask_reduction) !!}</b></div>@endif
            @if($c->ask_sponsor > 0)<div><small>{{ __('social.k_sponsor', ['name' => $c->sponsor_name]) }}</small><b>{!! $m($c->ask_sponsor) !!}</b></div>@endif
            @if($c->plan_every)<div><small>@lang('social.plan_title')</small><b style="font-size:14px">@if($c->plan_down > 0){!! __('social.plan_fig_down', ['amount' => $m($c->plan_down)]) !!} @endif @if($c->plan_count){{ trans_choice('social.plan_fig', $c->plan_count, ['n' => $c->plan_count, 'every' => __('social.every_' . $c->plan_every)]) }}@endif</b></div>@endif
        @endif
        <div><small>@lang('social.owed_now_total')</small><b class="{{ $due > 0.004 ? 'so-red' : 'so-green' }}" id="so_due_now">{!! $m($due) !!}</b></div>
    </div>

    <div class="so-acts no-print" style="margin-bottom:14px">
        @if($c->status === 'approved')<a class="btn btn-primary" href="{{ url('clinic/social/' . $c->id . '/agreement') }}" target="_blank" id="so_print"><i class="fas fa-print" aria-hidden="true"></i> @lang('social.print')</a>@endif
        @if($due > 0.004 && $c->status !== 'asked' && auth()->user()->can('sell.payments') && auth()->user()->can('patient.view_bill'))
            <a class="btn btn-success" id="so_pay" href="{{ action([\App\Http\Controllers\ClinicAccountController::class, 'show'], [$c->contact_id]) }}"><i class="fas fa-money-bill-alt" aria-hidden="true"></i> @lang('social.take_payment')</a>
        @endif
        @if($whatsapp)
            <a class="btn btn-default" id="so_wa" href="{{ $whatsapp }}" target="_blank" rel="noopener" data-done="{{ url('clinic/social/' . $c->id . '/reminded') }}"><i class="fab fa-whatsapp" style="color:#16a34a" aria-hidden="true"></i> @lang('social.remind')</a>
        @endif
        @if($c->status === 'asked' && $private)
            <a class="btn btn-default" href="{{ url('clinic/social/' . $c->id . '/edit') }}"><i class="fas fa-pen" aria-hidden="true"></i> @lang('social.edit')</a>
            <form method="POST" action="{{ url('clinic/social/' . $c->id . '/cancel') }}" id="so_withdraw">@csrf<button class="btn btn-default">@lang('social.withdraw')</button></form>
        @endif
        @if($c->reminded_at)<span class="so-mute">{{ __('social.reminded', ['date' => $c->reminded_at->format('d/m/Y H:i')]) }}</span>@endif
    </div>

    @if($decide)
        @component('components.widget', ['class' => 'box-warning', 'title' => __('social.decide_title')])
            @if($due <= 0.004)
                <p>@lang('social.nothing_owed')</p>
            @else
            <p class="help-block" style="margin-top:0">@lang('social.decide_help')</p>
            <form method="POST" action="{{ url('clinic/social/' . $c->id . '/approve') }}" id="so_approve" data-record-confirm="default">
                @csrf
                @include('clinic.social.partials.amounts', ['kr' => 'reduction', 'ks' => 'sponsor_amount', 'v' => $c])
                @if($c->admission && $c->admission->status === 'active')
                    <label class="so-check"><input type="checkbox" name="may_leave" value="1" id="so_leave" @checked(old('_token') ? old('may_leave') : true)> <span>@lang('social.may_leave')</span></label>
                    <p class="help-block" style="margin-top:0">@lang('social.may_leave_help')</p>
                @endif
                <div class="form-group"><label for="decision_note">@lang('social.decision_note')</label>
                    <input type="text" class="form-control" id="decision_note" name="decision_note" maxlength="500" value="{{ old('decision_note') }}"></div>
                <div class="so-acts">
                    <button type="submit" class="btn btn-success" id="so_yes"><i class="fas fa-check" aria-hidden="true"></i> @lang('social.approve')</button>
                    <button type="button" class="btn btn-default" id="so_no" data-toggle="collapse" data-target="#so_refuse_box"><i class="fas fa-times" aria-hidden="true"></i> @lang('social.refuse')</button>
                </div>
            </form>
            @endif
            <form method="POST" action="{{ url('clinic/social/' . $c->id . '/refuse') }}" id="so_refuse_box" class="{{ $due <= 0.004 ? '' : 'collapse' }}" style="margin-top:12px">
                @csrf
                <div class="form-group"><label for="so_why_not">@lang('social.why_not')</label>
                    <input type="text" class="form-control" id="so_why_not" name="decision_note" maxlength="500" required minlength="3"></div>
                <button class="btn btn-danger" style="min-height:42px">@lang('social.confirm_refuse')</button>
            </form>
        @endcomponent
    @elseif($own)
        <p class="so-mute"><i class="fas fa-info-circle" aria-hidden="true"></i> @lang('social.own_request')</p>
    @endif

    @if($plan)
        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.plan_title')])
            @if($c->plan_ended_at)
                <p class="so-mute">{{ __('social.plan_ended', ['date' => $d($c->plan_ended_at), 'why' => $c->plan_ended_why]) }}</p>
            @else
                <div class="so-figs">
                    <div><small>@lang('social.plan_paid')</small><b class="so-green" id="so_plan_paid">{!! $m($plan['paid']) !!}</b></div>
                    <div><small>@lang('social.plan_left')</small><b id="so_plan_left">{!! $m($plan['left']) !!}</b></div>
                    @if($plan['late'] > 0.004)<div><small>@lang('social.plan_late')</small><b class="so-red" id="so_plan_late">{!! $m($plan['late']) !!}</b></div>@endif
                </div>
                @if($plan['done'])<p class="so-green"><i class="fas fa-check-circle" aria-hidden="true"></i> @lang('social.plan_done')</p>@endif
                @if($outside > 0.004)
                    <p id="so_outside">{!! __('social.plan_outside', ['amount' => $m($outside)]) !!}
                        @if($private)<a href="{{ url('clinic/social/create?contact=' . $c->contact_id) }}">@lang('social.plan_new')</a>@endif</p>
                @endif
            @endif
            <div class="table-responsive"><table class="table so-table" id="so_plan_table">
                <thead><tr><th>@lang('social.col_no')</th><th>@lang('social.col_date')</th><th class="text-right">@lang('social.col_amount')</th><th class="text-right">@lang('social.col_paid')</th><th></th></tr></thead>
                <tbody>
                    @foreach($plan['rows'] as $r)
                        <tr><td>{{ $r['no'] }}</td><td>{{ $d($r['date']) }}</td><td class="text-right">{!! $m($r['amount']) !!}</td><td class="text-right">{!! $r['paid'] > 0 ? $m($r['paid']) : '' !!}</td>
                            <td>@if(! $c->plan_ended_at || $r['state'] === 'paid')<span class="label label-{{ ['paid' => 'success', 'late' => 'danger', 'today' => 'warning', 'partly' => 'info', 'coming' => 'default'][$r['state']] }}">@lang('social.s_' . $r['state'])</span>@endif</td></tr>
                    @endforeach
                </tbody>
            </table></div>
        @endcomponent
    @endif

    <div class="row">
        <div class="col-md-6">
            @component('components.widget', ['class' => 'box-solid', 'title' => __('social.family_title')])
                <dl class="so-dl">
                    <dt>@lang('social.family_name')</dt><dd>{{ $c->family_name }}@if($c->family_link) ({{ $c->family_link }})@endif</dd>
                    <dt>@lang('social.family_phone')</dt><dd><a href="tel:{{ preg_replace('/[^\d+]/', '', (string) $c->family_phone) }}">{{ $c->family_phone }}</a></dd>
                    @if($c->family_place)<dt>@lang('social.family_place')</dt><dd>{{ $c->family_place }}</dd>@endif
                </dl>
            @endcomponent
        </div>
        @if($private && ($c->reasons || $c->situation || $c->household))
            <div class="col-md-6" id="so_private">
                @component('components.widget', ['class' => 'box-solid', 'title' => __('social.why_title')])
                    <p>@foreach($c->reasons ?: [] as $r)<span class="label label-info" style="display:inline-block;margin:0 4px 4px 0;font-size:12.5px">{{ __('social.r_' . $r) }}</span>@endforeach</p>
                    @if($c->situation)<p style="white-space:pre-line">{{ $c->situation }}</p>@endif
                    @if($c->household)<p class="so-mute">{{ __('social.household_n', ['n' => $c->household]) }}</p>@endif
                @endcomponent
            </div>
        @endif
    </div>

    @if($c->shares->isNotEmpty())
        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.what_changed')])
            <div class="table-responsive"><table class="table table-condensed so-table">
                <tbody>
                    @foreach($c->shares as $r)
                        <tr><td>{{ $numbers[$r->transaction_id] ?? '—' }}</td><td>{{ $r->kind === 'sponsor' ? __('social.k_sponsor', ['name' => $c->sponsor_name]) : __('social.k_reduction') }}</td>
                            <td class="text-right">− {!! $m($r->amount) !!}</td>
                            <td class="so-mute">@if($r->undone > 0){!! __('social.back_on_bill', ['amount' => $m($r->undone), 'why' => e($r->undone_why)]) !!}@endif</td></tr>
                    @endforeach
                </tbody>
            </table></div>
            @if($sponsor)
                <p id="so_sponsor">{!! __('social.sponsor_standing', ['name' => e($c->sponsor_name), 'paid' => $m($sponsor['paid']), 'due' => $m($sponsor['due'])]) !!}
                    @if($c->sponsor_contact_id && (auth()->user()->can('customer.view') || auth()->user()->can('customer.view_own')))<a href="{{ action([\App\Http\Controllers\ContactController::class, 'show'], [$c->sponsor_contact_id]) }}">@lang('social.sponsor_account')</a>@endif</p>
            @endif
            @if($can_approve && ($reduced > 0.004 || ($sponsor && $sponsor['due'] > 0.004)))
                <div class="so-acts">
                    @foreach(['sponsor' => $sponsor && $sponsor['due'] > 0.004, 'reduction' => $reduced > 0.004] as $kind => $on)
                        @if($on)<button type="button" class="btn btn-default btn-sm" data-toggle="collapse" data-target="#so_back_{{ $kind }}">@lang($kind === 'sponsor' ? 'social.sponsor_wont_pay' : 'social.withdraw_reduction')</button>@endif
                    @endforeach
                </div>
                @foreach(['sponsor' => $sponsor && $sponsor['due'] > 0.004, 'reduction' => $reduced > 0.004] as $kind => $on)
                    @if($on)
                        <form method="POST" action="{{ url('clinic/social/' . $c->id . '/put-back') }}" id="so_back_{{ $kind }}" class="collapse" style="margin-top:10px;max-width:520px">
                            @csrf<input type="hidden" name="kind" value="{{ $kind }}">
                            <p><strong>@lang($kind === 'sponsor' ? 'social.sponsor_wont_pay' : 'social.withdraw_reduction')</strong> · @lang('social.back_help')</p>
                            <div class="form-group"><label for="so_why_{{ $kind }}">@lang('social.why_back')</label><input type="text" class="form-control" id="so_why_{{ $kind }}" name="why" maxlength="250" required minlength="3"></div>
                            <button class="btn btn-warning" style="min-height:42px">@lang('social.put_back')</button>
                        </form>
                    @endif
                @endforeach
            @endif
        @endcomponent
    @endif

    @if($private)
        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.papers')])
            @include('clinic.partials.attachments', ['type' => 'social_case', 'owner' => $c])
        @endcomponent
    @endif

    @if($earlier->isNotEmpty() && $private)
        @component('components.widget', ['class' => 'box-solid', 'title' => __('social.earlier')])
            <ul class="list-unstyled" style="margin:0">
                @foreach($earlier as $e)
                    <li style="padding:4px 0"><a href="{{ url('clinic/social/' . $e->id) }}">{{ $e->ref_no }}</a> · {{ $d($e->created_at) }} · {{ __($e->status === 'approved' && $e->planOnly() ? 'social.st_plan' : 'social.st_' . $e->status) }}</li>
                @endforeach
            </ul>
        @endcomponent
    @endif
</section>
@endsection

@section('javascript')
<script>
$(function () {
    $('#so_wa').on('click', function () { $.post(this.dataset.done, { _token: '{{ csrf_token() }}' }); });
    $('#so_withdraw').on('submit', function () { return window.confirm(@json(__('social.withdraw_sure'))); });
});
</script>
@endsection
