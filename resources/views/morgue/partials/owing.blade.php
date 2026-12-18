{{-- Bodies released while money was owed: what is left, who answers for it, by when. --}}
@php $BR = \App\Utils\BodyRelease::class; @endphp
@if ($BR::ready() && $BR::mayFollow(auth()->user()))
    @php $owing = $BR::owing((int) session('user.business_id')); @endphp
    @if ($owing->isNotEmpty())
        <div class="tw-bg-white tw-shadow-sm tw-rounded-xl tw-ring-1 tw-ring-amber-200 tw-p-4 tw-mb-4" id="mg_owing">
            <p class="tw-font-semibold tw-mb-1"><i class="fas fa-hand-holding-usd" style="color:#b54708" aria-hidden="true"></i> @lang('morgue.owing_title')
                <small class="tw-text-gray-500">· @format_currency($owing->sum('owed_now'))</small></p>
            <p class="tw-text-sm tw-text-gray-500 tw-mb-2">@lang('morgue.owing_help')</p>
            {{-- one row each, readable on a phone: who and how much first, then who answers and by when --}}
            @foreach ($owing as $o)
                @php $late = $o->pay_by && $o->pay_by < today()->toDateString(); @endphp
                <div class="mg-ow-row" style="border-top:1px solid #f1f1f1;padding:8px 0">
                    <div style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap">
                        <span><a href="{{ url('morgue/' . $o->id) }}" style="font-weight:600">{{ $o->deceased_name }}</a> <small class="text-muted">{{ $o->ref_no }} · @lang('morgue.col_released') {{ optional($o->released_at)->format('d/m/Y') }}</small></span>
                        <span style="white-space:nowrap"><b>@format_currency($o->owed_now)</b> <small class="text-muted">/ @format_currency($o->release_balance)</small></span>
                    </div>
                    <div class="tw-text-sm" style="display:flex;justify-content:space-between;gap:8px;flex-wrap:wrap;margin-top:2px">
                        <span>@lang('morgue.col_debtor'): {{ $o->debtor_name }}@if ($o->debtor_link) <small class="text-muted">({{ $o->debtor_link }})</small>@endif @if ($o->debtor_phone) · <a href="tel:{{ preg_replace('/[^\d+]/', '', $o->debtor_phone) }}"><i class="fas fa-phone" aria-hidden="true"></i> {{ $o->debtor_phone }}</a>@endif</span>
                        <span>@if ($o->pay_by)<span class="{{ $late ? 'text-danger' : 'text-muted' }}" style="{{ $late ? 'font-weight:700' : '' }}">@lang('morgue.pay_by') {{ \Carbon\Carbon::parse($o->pay_by)->format('d/m/Y') }}@if ($late) · @lang('morgue.late')@endif</span>@else<span class="text-muted">@lang('morgue.on_plan')</span>@endif</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
@endif
