@extends('layouts.app')
@section('title', $r->name)

{{-- PosInnova, administrator: one client who asks for Business Plus, step by step: what they said, the quotation, their
     answer and payments, the business, the plan --}}
@section('content')
@include('superadmin::layouts.nav')
<section class="content">
    @include('subscription_pay.partials.css')
    @php
        $C = \App\Http\Controllers\PlanAdminController::class;
        $PQ = \App\Utils\PlanQuotes::class;
        $m = fn ($n) => \App\Utils\SubscriptionPay::money($n);
        $d = fn ($x) => $x->format('d/m/Y');
        $chip = ['draft' => 'grey', 'sent' => 'warn', 'accepted' => '', 'declined' => 'bad', 'replaced' => 'grey'];
        $won = $q && $q->status === 'accepted' ? $q : null;
        $wa = 'https://wa.me/'.$PQ::waNumber($r->phone);
        $steps = ['ask' => true, 'quote' => (bool) $q && $q->status !== 'draft', 'yes' => (bool) $won, 'setup' => $won && $r->business_id, 'live' => $r->status === 'live'];
        $at = array_search(false, $steps, true);
    @endphp
    <div class="sp-wrap">
        <p><a href="{{ action([$C, 'index']) }}">&larr; @lang('plans.menu')</a></p>
        <ol class="sp-steps" style="justify-content:flex-start;">@foreach ($steps as $k => $done)<li class="{{ $done ? 'done' : ($k === $at ? 'now' : '') }}"><i>@if ($done)&#10003;@else{{ $loop->iteration }}@endif</i>@lang('plans.step_'.$k)</li>@endforeach</ol>

        <div class="sp-card">
            <div class="sp-now">
                <div><h2 style="font-size:21px;">{{ $r->name }}</h2><div class="sp-muted">@lang('bizlogin.type_'.$r->business_type){{ $r->city ? ', '.$r->city : '' }}. @lang('plans.src_'.$r->source), {{ $d($r->created_at) }}</div></div>
                <span class="sp-chip {{ $r->status === 'lost' ? 'bad' : ($r->status === 'new' ? 'warn' : '') }}">@lang('plans.st_'.$r->status)</span>
            </div>
            <table class="sp-sum" style="margin-top:10px;">
                <tr><td>@lang('plans.w_person')</td><td>{{ $r->person }}</td></tr>
                <tr><td>@lang('plans.f_phone')</td><td><a href="tel:{{ preg_replace('/[^\d+]/', '', $r->phone) }}">{{ $r->phone }}</a>, <a href="{{ $wa }}" target="_blank" rel="noopener">WhatsApp</a></td></tr>
                @if ($r->email)<tr><td>@lang('plans.f_email')</td><td><a href="mailto:{{ $r->email }}">{{ $r->email }}</a></td></tr>@endif
                <tr><td>@lang('plans.v_size')</td><td>{{ trans_choice('plans.v_branches', (int) $r->branches ?: 1, ['n' => (int) $r->branches ?: 1]) }}@if ($r->users), {{ trans_choice('plans.v_users', $r->users, ['n' => $r->users]) }}@endif</td></tr>
                @if ($r->needs)<tr><td>@lang('plans.v_needs')</td><td>{{ implode(', ', array_map(fn ($n) => __('plans.need_'.$n), (array) $r->needs)) }}</td></tr>@endif
            </table>
            @if ($r->message)<div class="sp-note" style="white-space:pre-line;">{{ $r->message }}</div>@endif
            <form method="POST" action="{{ action([$C, 'update'], [$r->id]) }}" style="margin-top:12px;">@csrf
                <label for="v_notes">@lang('plans.v_notes')</label><textarea class="form-control" id="v_notes" name="notes" rows="2" maxlength="4000">{{ $r->notes }}</textarea>
                <div class="sp-row" style="margin-top:8px;flex-wrap:wrap;"><button type="submit" class="sp-btn alt">@lang('messages.save')</button>
                    @if ($r->status === 'lost')<button type="submit" name="to" value="talking" class="sp-btn alt">@lang('plans.v_reopen')</button>
                    @elseif (! in_array($r->status, ['won', 'live'], true))<button type="submit" name="to" value="lost" class="sp-btn alt">@lang('plans.v_lost')</button>@endif</div>
            </form>
        </div>

        {{-- the quotation --}}
        <div class="sp-card" id="quote">
            <div class="sp-now"><h2>@lang('plans.quotation')@if ($q) {{ $q->number }} <span class="sp-chip {{ $chip[$q->status] ?? 'grey' }}">@lang($q->expired() ? 'plans.qs_expired' : 'plans.qs_'.$q->status)</span>@endif</h2>
                @if (! $q || in_array($q->status, ['declined', 'replaced'], true) || ($q->expired()))<a class="sp-btn" id="pl_write" href="{{ url('superadmin/quotations/'.$r->id.'/write') }}">@lang($q ? 'plans.v_write2' : 'plans.v_write')</a>@endif</div>
            @if ($unused > 0 && ! $won)<div class="sp-note">@lang('plans.v_unused', ['amount' => $m($unused)])</div>@endif
            @if ($q)
                @include('plans.partials.lines', ['q' => $q])
                @if ($q->status === 'sent')<p class="sp-muted">{{ $q->opened_at ? __('plans.v_opened', ['date' => $q->opened_at->format('d/m/Y H:i')]) : __('plans.v_unopened') }}</p>@endif
                @if ($q->answered_at)<div class="sp-note {{ $won ? 'good' : 'bad' }}">@lang($won ? 'plans.p_yes' : 'plans.v_said_no', ['name' => $q->answered_by, 'date' => $d($q->answered_at)])@if ($q->answer_note)<br>&laquo; {{ $q->answer_note }} &raquo;@endif</div>@endif
                <div class="sp-row" style="flex-wrap:wrap;margin-top:10px;">
                    @if (in_array($q->status, ['sent', 'accepted'], true))
                        @if ($q->status === 'sent')<a class="sp-btn" id="pl_wa" target="_blank" rel="noopener" href="{{ $PQ::whatsapp($q) }}"><i class="fab fa-whatsapp" aria-hidden="true"></i> @lang('plans.v_wa')</a>@endif
                        <button type="button" class="sp-btn alt" id="pl_copy" data-url="{{ $q->url() }}?lang={{ $q->lang }}" data-done="@lang('subpay.a_copied')">@lang('plans.v_copy')</button>
                    @endif
                    <a class="sp-btn alt" target="_blank" href="{{ $q->url() }}?lang={{ $q->lang }}">@lang('plans.v_see')</a>
                    <a class="sp-btn alt" target="_blank" href="{{ $q->url() }}/pdf?lang={{ $q->lang }}">PDF</a>
                    @if (in_array($q->status, ['draft', 'sent'], true))<a class="sp-btn alt" href="{{ url('superadmin/quotations/'.$r->id.'/write/'.$q->id) }}">@lang('messages.edit')</a>@endif
                    @if ($q->status === 'draft')
                        <form method="POST" action="{{ action([$C, 'quoteDelete'], [$r->id, $q->id]) }}" onsubmit="return confirm(@js(__('plans.v_del_ask')));">@csrf<button type="submit" class="sp-btn alt">@lang('messages.delete')</button></form>
                    @endif
                </div>
            @endif
            @php $old = $r->quotes->filter(fn ($x) => ! $q || $x->id !== $q->id); @endphp
            @if ($old->isNotEmpty())<details class="sp-fold" style="margin-top:12px;"><summary>@lang('plans.v_older')</summary>@foreach ($old as $x)<p style="margin:6px 0;"><a target="_blank" href="{{ $x->url() }}">{{ $x->number }}</a>: {{ $m($x->total) }}, @lang('plans.qs_'.$x->status)</p>@endforeach</details>@endif
        </div>

        @if ($won)
            {{-- the money --}}
            <div class="sp-card" id="money">
                <h2>@lang('plans.m_t')</h2>
                <table class="sp-sum">
                    @foreach ($won->payments->where('status', 'successful') as $p)<tr><td>{{ $d($p->paid_at) }}, {{ $p->environment === 'hand' ? __('plans.med_'.$p->medium) : 'Mobile Money' }}@if ($p->environment === 'sandbox') <span class="sp-chip warn">@lang('subpay.a_test_tag')</span>@endif<small>{{ $p->environment === 'hand' ? $p->reason : $p->trans_id }}</small></td><td>{{ $m($p->price) }}</td></tr>@endforeach
                    <tr class="tot"><td>@lang($won->left() > 0 ? 'plans.p_left' : 'plans.p_all')</td><td>{{ $m($won->left() > 0 ? $won->left() : $won->paid()) }}</td></tr>
                </table>
                @if ($won->left() > 0)
                    <details class="sp-fold"><summary id="pl_hand">@lang('plans.m_hand')</summary>
                        <form method="POST" action="{{ action([$C, 'pay'], [$r->id, $won->id]) }}" class="row" style="margin-top:10px;">@csrf
                            <div class="col-sm-3 form-group"><label for="m_amount">@lang('plans.c_amount')</label><input class="form-control" id="m_amount" name="amount" inputmode="numeric" required value="{{ old('amount', number_format($won->toPay(), 0, '', ' ')) }}"></div>
                            <div class="col-sm-3 form-group"><label for="m_med">@lang('plans.m_how')</label><select class="form-control" id="m_med" name="medium">@foreach (['cash', 'bank', 'momo'] as $k)<option value="{{ $k }}">@lang('plans.med_'.$k)</option>@endforeach</select></div>
                            <div class="col-sm-4 form-group"><label for="m_note">@lang('plans.m_note')</label><input class="form-control" id="m_note" name="note" maxlength="240"></div>
                            <div class="col-sm-2 form-group"><label class="hidden-xs">&nbsp;</label><button type="submit" class="sp-btn" style="min-height:44px;">@lang('messages.save')</button></div>
                        </form></details>
                @endif
            </div>

            {{-- the business and its plan --}}
            <div class="sp-card" id="setup">
                <h2>@lang('plans.b_t')</h2>
                @if ($r->business)
                    <p><b><a href="{{ action([\Modules\Superadmin\Http\Controllers\BusinessController::class, 'show'], [$r->business->id]) }}">{{ $r->business->name }}</a></b></p>
                    @if ($r->status === 'live')
                        <div class="sp-note good" id="pl_live">@lang('plans.b_live', ['date' => $won->subscription ? $d($won->subscription->end_date) : ''])</div>
                    @else
                        <p>@lang('plans.b_start_s', ['date' => $d($won->interval === 'months' ? \Carbon::today()->addMonthNoOverflow() : \Carbon::today()->addYear())])</p>
                        @if ($won->paid() <= 0)<div class="sp-note warn">@lang('plans.b_unpaid')</div>@endif
                        <div class="sp-row" style="flex-wrap:wrap;"><form method="POST" action="{{ action([$C, 'start'], [$r->id, $won->id]) }}">@csrf<button type="submit" class="sp-btn" id="pl_start">@lang('plans.b_start')</button></form>
                            @if ($r->source !== 'app')<form method="POST" action="{{ action([$C, 'unlink'], [$r->id]) }}">@csrf<button type="submit" class="sp-btn alt">@lang('plans.b_unlink')</button></form>@endif</div>
                    @endif
                @else
                    <p class="sp-muted">@lang('plans.b_none')</p>
                    <a class="sp-btn" id="pl_create" style="width:auto;display:inline-flex;" href="{{ action([\Modules\Superadmin\Http\Controllers\BusinessController::class, 'create'], ['plan_request' => $r->id]) }}">@lang('plans.b_create')</a>
                    @if ($matches->isNotEmpty())
                        <form method="POST" action="{{ action([$C, 'link'], [$r->id]) }}" style="margin-top:14px;max-width:520px;">@csrf<label for="b_id">@lang('plans.b_exists')</label>
                            <div class="sp-row"><select class="form-control" id="b_id" name="business_id">@foreach ($matches as $b)<option value="{{ $b->id }}">{{ $b->name }} ({{ $d($b->created_at) }})</option>@endforeach</select><button type="submit" class="sp-btn alt">@lang('plans.b_link')</button></div></form>
                    @endif
                @endif
            </div>
        @endif
    </div>
</section>
@endsection

@section('javascript')
<script type="text/javascript">
    $(document).ready(function() {
        $('#pl_copy').on('click', function() {
            var b = $(this), u = b.data('url');
            (navigator.clipboard ? navigator.clipboard.writeText(u) : Promise.reject()).catch(function() { window.prompt('', u); });
            b.text(b.data('done'));
        });
    });
</script>
@endsection
