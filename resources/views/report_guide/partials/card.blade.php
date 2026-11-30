{{-- PosInnova: one report in the reports guide (lang rguide.r.{key}). $key, $url (null = cannot open), $in_panel (the
     "How to use this report" panel on the report itself), $available (key => [group, url]) for the related reports. --}}
@php
    $g = trans('rguide.r.' . $key);
    $g = is_array($g) ? $g : [];
    $in_panel = $in_panel ?? false;
    $avail = $available ?? [];
@endphp
<div class="rg-card" id="rg_{{ $key }}" data-key="{{ $key }}" data-text="{{ mb_strtolower(strip_tags(($g['name'] ?? '') . ' ' . ($g['q'] ?? '') . ' ' . implode(' ', $g['read'] ?? []) . ' ' . implode(' ', $g['act'] ?? []))) }}">
    @unless ($in_panel)
        <div class="rg-card-head">
            <div>
                <div class="rg-card-name">{{ $g['name'] ?? $key }}</div>
                <div class="rg-card-q">{{ $g['q'] ?? '' }}</div>
            </div>
            @if (! empty($url))
                <a href="{{ $url }}" class="rg-open no-print"><i class="fas fa-external-link-alt"></i> {{ __('rguide.open_report') }}</a>
            @endif
        </div>
    @else
        <div class="rg-card-q rg-card-q-panel">{{ $g['q'] ?? '' }}</div>
    @endunless
    <div class="rg-chips">
        @if (! empty($g['who']))<span class="rg-chip"><i class="fas fa-user"></i> {{ $g['who'] }}</span>@endif
        @if (! empty($g['when']))<span class="rg-chip"><i class="fas fa-clock"></i> {{ $g['when'] }}</span>@endif
    </div>
    <details class="rg-details" {{ $in_panel ? 'open' : '' }}>
        <summary>{{ __('rguide.how_read') }}</summary>
        @if (! empty($g['read']))
            <div class="rg-sub">{{ __('rguide.h_read') }}</div>
            <ol class="rg-list">@foreach ($g['read'] as $x)<li>{!! $x !!}</li>@endforeach</ol>
        @endif
        @if (! empty($g['signs']))
            <div class="rg-sub rg-sub-warn"><i class="fas fa-exclamation-triangle"></i> {{ __('rguide.h_signs') }}</div>
            <ul class="rg-list">@foreach ($g['signs'] as $x)<li>{!! $x !!}</li>@endforeach</ul>
        @endif
        @if (! empty($g['act']))
            <div class="rg-sub rg-sub-act"><i class="fas fa-check-circle"></i> {{ __('rguide.h_act') }}</div>
            <ul class="rg-list">@foreach ($g['act'] as $x)<li>{!! $x !!}</li>@endforeach</ul>
        @endif
        @if (! empty($g['tip']))
            <div class="rg-tip"><i class="fas fa-lightbulb"></i> {!! $g['tip'] !!}</div>
        @endif
        @php $rel = array_values(array_filter($g['related'] ?? [], fn ($k) => isset($avail[$k]))); @endphp
        @if ($rel)
            <div class="rg-related">{{ __('rguide.related') }}
                @foreach ($rel as $k)
                    <a href="{{ $in_panel ? $avail[$k]['url'] : '#rg_' . $k }}">{{ trans('rguide.r.' . $k . '.name') }}</a>@if (! $loop->last) · @endif
                @endforeach
            </div>
        @endif
    </details>
</div>
