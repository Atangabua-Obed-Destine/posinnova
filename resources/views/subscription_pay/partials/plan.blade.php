{{-- PosInnova: one plan as a card. $package, $permission_formatted, $href, $label, $current (bool) --}}
@php
    $sp = \App\Utils\SubscriptionPay::class;
    $free = (float) $package->price <= 0;
    $extra = [];
    foreach ((array) $package->custom_permissions as $perm => $v) {
        if (! empty($permission_formatted[$perm])) {
            $extra[] = $permission_formatted[$perm];
        }
    }
    $saves = $package->level === 'lite' ? \App\Utils\PlanLevel::saving($package) : 0;
    $months = $package->interval === 'years' ? 12 * (int) $package->interval_count : ($package->interval === 'months' ? (int) $package->interval_count : 0);
@endphp
<div class="sp-plan {{ $package->mark_package_as_popular == 1 || $saves > 0 ? 'sp-pop' : '' }} {{ ! empty($current) ? 'sp-cur' : '' }}" data-interval="{{ $package->interval }}" data-plan="{{ $package->id }}">
    @if (! empty($current))
        <span class="sp-tag sp-tag-cur">@lang('subpay.yours')</span>
    @elseif ($saves > 0)
        <span class="sp-tag">@lang('plans.saves', ['amount' => $sp::money($saves)])</span>
    @elseif ($package->mark_package_as_popular == 1)
        <span class="sp-tag">@lang('subpay.popular')</span>
    @endif
    <h3>{{ $package->name }}</h3>
    @if ($package->level === 'lite')<p class="sp-desc">@lang('plans.lite_desc')</p>@elseif (trim((string) $package->description) !== '')<p class="sp-desc">{{ $package->description }}</p>@endif
    <div class="sp-price">
        @if ($free)
            <b>@lang('subpay.free')</b> <span>{{ (int) $package->interval_count === 1 ? trans_choice('subpay.for_'.$package->interval, 1, ['n' => 1]) : $sp::period($package) }}</span>
        @else
            <b>{{ $sp::money($package->price) }}</b> <span>{{ $sp::period($package) }}</span>
            @if (! empty($show_trial) && $package->level === 'lite' && (int) $package->trial_days > 0)<small style="color:#05603a;font-weight:700;">@lang('plans.trial_free', ['n' => (int) $package->trial_days])</small>@endif
            @if ($months > 1)<small>@lang('subpay.a_month', ['amount' => $sp::money($package->price / $months)])</small>@endif
        @endif
    </div>
    <ul>
        @foreach (['locations' => $package->location_count, 'users' => $package->user_count, 'products' => $package->product_count, 'invoices' => $package->invoice_count] as $k => $n)
            <li>{{ trans_choice('subpay.inc_'.$k, (int) $n, ['n' => number_format((int) $n, 0, '', ' ')]) }}</li>
        @endforeach
        @foreach (array_slice($extra, 0, 4) as $x)<li>{{ $x }}</li>@endforeach
        @if (count($extra) > 4)
            <li class="sp-more"><details><summary>{{ trans_choice('subpay.inc_more', count($extra) - 4, ['n' => count($extra) - 4]) }}</summary>{{ implode(', ', array_slice($extra, 4)) }}</details></li>
        @endif
    </ul>
    @if ($package->enable_custom_link == 1)
        <a class="sp-btn" href="{{ $package->custom_link }}">{{ $package->custom_link_text }}</a>
    @else
        <a class="sp-btn" href="{{ $href }}">{{ $label }}</a>
    @endif
</div>
