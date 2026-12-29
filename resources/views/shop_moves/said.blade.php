{{-- who said it last and when, what they wrote, and whether the other shop knows --}}
@php
    $who = (string) $m->by_staff;
    $who = $m->byUs() ? ($lists['people'][$who] ?? $who) : $who;
    $when = optional($m->lastAt())->format('d/m H:i');
@endphp
<div class="sm-by">{{ $who !== '' ? __('shopmoves.by_when', ['by' => $who, 'when' => $when]) : $when }}</div>
@if ($m->state !== 'refused' && ! empty($m->to_place['name']) && ($m->direction === 'out' || count($places) > 1))
    <div class="sm-by sm-to"><i class="fas fa-map-marker-alt"></i> {{ __('shopmoves.for_place', ['place' => $m->to_place['name']]) }}</div>
@endif
@if ($m->note)
    <div class="sm-said">“{{ $m->note }}”</div>
@endif
@if ($m->sync_error === 'changed')
    <div class="sm-sync">{{ __('shopmoves.sync_changed') }}</div>
@elseif ($m->sync_error === 'conflict')
    <div class="sm-sync bad">{{ __('shopmoves.sync_conflict') }}</div>
@elseif (in_array($m->sync_error, ['gone', 'gone_short'], true))
    <div class="sm-sync bad">{{ __('shopmoves.sync_'.$m->sync_error) }}</div>
@elseif ($m->sync_error)
    <div class="sm-sync bad">{{ __('shopmoves.sync_failed', ['why' => $m->sync_error]) }}</div>
@elseif (! $m->synced)
    <div class="sm-sync wait"><i class="fas fa-clock"></i> {{ __('shopmoves.waiting_net', ['shop' => $m->sister_name]) }}</div>
@endif
