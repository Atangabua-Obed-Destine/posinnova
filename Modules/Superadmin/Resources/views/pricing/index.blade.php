@extends('layouts.auth2')
@section('title', __('superadmin::lang.pricing'))
@section('right-max-width', 'auth-form--xl')

{{-- PosInnova: the plans on sale to everyone, in the visitor's language; choosing one leads to the sign-up form --}}
@section('content')
    @include('subscription_pay.partials.css')
    @php
        $lang = request()->lang;
        $kinds = $packages->pluck('interval')->unique()->values();
        $kinds = collect(['months', 'years', 'days'])->filter(fn ($k) => $kinds->contains($k))->values();
    @endphp
    <div class="tw-w-full">
        <div class="ia-head">
            <h1>@lang('subpay.plans_title')</h1>
            <p>@lang(\App\Utils\SubscriptionPay::sellsOnline() ? 'subpay.plans_lead' : 'subpay.plans_lead_off')</p>
        </div>
        <div class="sp-wrap" id="packages" style="margin-top:22px;">
            @if ($packages->isEmpty())
                <div class="sp-card" style="text-align:center;">@lang('subpay.plans_none')</div>
            @else
                @if ($kinds->count() > 1)
                    <div style="text-align:center;">
                        <div class="sp-tabs" role="tablist">
                            @foreach ($kinds as $i => $k)
                                <button type="button" role="tab" data-kind="{{ $k }}" class="{{ $i === 0 ? 'on' : '' }}" aria-selected="{{ $i === 0 ? 'true' : 'false' }}">@lang('subpay.tab_'.$k)</button>
                            @endforeach
                        </div>
                    </div>
                @endif
                <div class="sp-grid" style="padding-top:8px;">
                    @foreach ($packages as $package)
                        @include('subscription_pay.partials.plan', [
                            'href' => route('business.getRegister').'?package='.$package->id.($lang ? '&lang='.$lang : ''),
                            'label' => (float) $package->price > 0 ? __('subpay.choose') : __('subpay.start_free'), 'show_trial' => true,
                        ])
                    @endforeach
                    @if (\App\Utils\PlanLevel::selling())@include('subscription_pay.partials.plus')@endif
                </div>
            @endif
            <p class="sp-muted" style="text-align:center;margin-top:18px;">@lang('subpay.have_account') <a href="{{ route('login') }}{{ $lang ? '?lang='.$lang : '' }}"><b>@lang('business.sign_in')</b></a></p>
        </div>
    </div>
@stop

@section('javascript')
    <script type="text/javascript">
        $(document).ready(function() {
            $('.change_lang').click(function() {
                window.location = "{{ route('pricing') }}?lang=" + $(this).attr('value');
            });
            function show(kind) {
                $('.sp-tabs button').each(function() {
                    var on = $(this).data('kind') === kind;
                    $(this).toggleClass('on', on).attr('aria-selected', on ? 'true' : 'false');
                });
                $('.sp-plan[data-interval]').each(function() { this.hidden = $(this).data('interval') !== kind; });
            }
            $('.sp-tabs button').on('click', function() { show($(this).data('kind')); });
            if ($('.sp-tabs').length) { show($('.sp-tabs button.on').data('kind')); }
        });
    </script>
@endsection
