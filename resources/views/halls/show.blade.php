@extends('layouts.app')
@section('title', $b->ref_no . ' · ' . ($b->name() ?: __('halls.st_closed')))

@section('content')
@include('halls.partials.styles')
@php
    $H = \App\Http\Controllers\HallController::class;
    $Halls = \App\Utils\Halls::class;
    $l = app()->getLocale() === 'fr' ? 'fr' : 'en';
    $m = fn ($n) => \App\Utils\HotelSite::money($b->business_id, $n);
    $to = fn ($do) => url('halls/bookings/' . $b->id . '/' . $do);
    $open = $b->open();
    $wait = in_array($b->status, ['request', 'quote', 'held'], true);
    $past = $b->ends_at->lt(now());
    $when = fn ($d) => $d->copy()->locale($l)->isoFormat('D MMM YYYY, HH:mm');
    $qty = $lines->where('kind', 'extra')->pluck('quantity', 'extra_id')->all();
    // extras offered today, and those already on this booking even when no longer offered
    $offer = $extras->concat(\App\HallExtra::whereIn('id', array_diff(array_keys($qty), $extras->pluck('id')->all()))->get());
    $first = $b->times->first();
@endphp
<style>@media (max-width: 991px) { #hl_show .hl-cols { display: flex; flex-direction: column; gap: 0; align-items: stretch; } #hl_show .hl-cols > div { display: contents; } #hl_do { order: 1; } #hl_cost { order: 2; } #hl_money { order: 3; } #hl_papers { order: 4; } #hl_hist { order: 5; } }</style>
<section class="content ht" id="hl_show" data-status="{{ $b->status }}">
    <div class="ht-head">
        <div><h1>{{ $b->name() ?: __('halls.st_closed') }} <span class="hl-st hl-st-{{ $b->status }}" style="vertical-align:4px">{{ __('halls.st_' . $b->status) }}</span></h1>
            <p>{{ $b->ref_no }} · {{ $b->hall->name }} · {{ $Halls::when($b) }}</p></div>
        <div class="ht-actions"><a class="ht-btn" href="{{ action([$H, 'index'], ['m' => $b->starts_at->format('Y-m')]) }}">{{ __('halls.menu_calendar') }}</a>
            @if ($book && $b->contact_id)<a class="ht-btn" href="{{ action([$H, 'create'], ['copy' => $b->id]) }}">{{ __('halls.b_again') }}</a>@endif</div>
    </div>

    @if ($b->status === 'closed')
        <div class="ht-card"><p>{{ $b->title }}</p>
            @if ($manage)<form method="post" action="{{ $to('cancel') }}">@csrf<button class="ht-btn pri" type="submit">{{ __('halls.open_again') }}</button></form>@endif</div>
    @else
    @if ($taken)<div class="ht-note red">{{ __('halls.taken_now', ['who' => ($taken->status === 'closed' ? __('halls.st_closed') : $taken->name()) . ' (' . $taken->ref_no . ')']) }}</div>
    @elseif ($wait && $past)<div class="ht-note amber">{{ __('halls.past_wait') }}</div>@endif
    @if ($b->accepted_at && $wait)<div class="ht-note green">{{ __('halls.accepted', ['date' => $when($b->accepted_at)]) }}</div>@endif
    @if ($f['back'] > 0 && $b->status !== 'confirmed')<div class="ht-note amber">{{ __('halls.back_due', ['n' => $m($f['back'])]) }}</div>@endif

    <div class="hl-cols">
        <div>
            <div class="ht-card" id="hl_facts">
                <div class="hl-bar" style="margin-bottom:14px"><h2 style="font-size:16px;text-transform:none">{{ __('halls.facts_h') }}</h2></div>
                <dl class="hl-facts">
                    <div><dt>{{ __('halls.c_who') }}</dt><dd>{{ $b->contact->name }}@if ($b->who)<br><span class="ht-muted ht-small">{{ __('halls.who_typed', ['name' => $b->who]) }}</span>@endif @if ($b->phone)<br><a class="ht-link" href="tel:{{ preg_replace('/[^\d+]/', '', $b->phone) }}">{{ $b->phone }}</a>@endif</dd></div>
                    <div><dt>{{ __('halls.c_event') }}</dt><dd>{{ __('halls.ev_' . $b->event) }}</dd></div>
                    <div><dt>{{ __('halls.c_when') }}</dt><dd>{{ $Halls::when($b) }}<br><span class="ht-muted ht-small">{{ __('halls.slot_' . $b->slot) }}{{ $b->days > 1 ? ' · ' . __('halls.days_n', ['n' => $b->days]) : '' }}</span></dd></div>
                    <div><dt>{{ __('halls.guests') }}</dt><dd>{{ $b->guests ?: '-' }}</dd></div>
                    @if ($b->status === 'held')<div><dt>{{ __('halls.st_held') }}</dt><dd>{{ $b->hold_until ? __('halls.until', ['t' => $when($b->hold_until)]) : __('halls.kept') }}</dd></div>@endif
                    @if ($b->cancel_why)<div><dt>{{ __('halls.st_cancelled') }}</dt><dd>{{ $b->cancel_why }}</dd></div>@endif
                    @if ($b->note)<div style="grid-column:1/-1"><dt>{{ __('halls.note') }}</dt><dd>{!! nl2br(e($b->note)) !!}</dd></div>@endif
                    @if ($b->team_note)<div style="grid-column:1/-1"><dt>{{ __('halls.team_note') }}</dt><dd>{!! nl2br(e($b->team_note)) !!}</dd></div>@endif
                </dl>
                @if ($open && $book)
                <details class="ht-more" id="hl_edit" style="margin-top:14px"><summary class="ht-btn" style="display:inline-flex">{{ __('halls.b_change') }}</summary>
                    <form method="post" action="{{ url('halls/bookings/' . $b->id) }}" style="margin-top:14px">@csrf
                        <div class="ht-fields">
                            <div class="ht-f"><label for="e_date">{{ __('halls.date') }}</label><input id="e_date" name="date" type="date" class="ht-in" value="{{ $b->starts_at->format('Y-m-d') }}" required></div>
                            <div class="ht-f"><label for="e_slot">{{ __('halls.part') }}</label><select id="e_slot" name="slot" class="ht-in">@foreach ($slots as $k => $t)<option value="{{ $k }}" {{ $b->slot === $k ? 'selected' : '' }}>{{ __('halls.slot_' . $k) }}{{ $k === 'hours' ? '' : ' (' . $t[0] . ' - ' . $t[1] . ')' }}</option>@endforeach</select></div>
                            <div class="ht-f" data-hours><label for="e_from">{{ __('halls.hour_from') }}</label><input id="e_from" name="from" type="time" class="ht-in" value="{{ $first->starts_at->format('H:i') }}"></div>
                            <div class="ht-f" data-hours><label for="e_to">{{ __('halls.hour_to') }}</label><input id="e_to" name="to" type="time" class="ht-in" value="{{ $first->ends_at->format('H:i') }}"></div>
                            <div class="ht-f"><label for="e_days">{{ __('halls.days') }}</label><input id="e_days" name="days" type="number" min="1" max="31" class="ht-in" value="{{ $b->days }}"></div>
                            <div class="ht-f"><label for="e_hall">{{ __('halls.hall') }}</label><select id="e_hall" name="hall_id" class="ht-in">@foreach ($halls->contains('id', $b->hall_id) ? $halls : $halls->concat([$b->hall]) as $h)<option value="{{ $h->id }}" {{ (int) $b->hall_id === (int) $h->id ? 'selected' : '' }}>{{ $h->name }}</option>@endforeach</select></div>
                            <div class="ht-f"><label for="e_guests">{{ __('halls.guests') }}</label><input id="e_guests" name="guests" type="number" min="0" class="ht-in" value="{{ $b->guests }}"></div>
                            <div class="ht-f"><label for="e_event">{{ __('halls.event') }}</label><select id="e_event" name="event" class="ht-in">@foreach (\App\HallBooking::EVENTS as $e)<option value="{{ $e }}" {{ $b->event === $e ? 'selected' : '' }}>{{ __('halls.ev_' . $e) }}</option>@endforeach</select></div>
                            <div class="ht-f"><label for="e_title">{{ __('halls.title') }}</label><input id="e_title" name="title" class="ht-in" maxlength="150" value="{{ $b->title }}"></div>
                            <div class="ht-f"><label for="e_caution">{{ __('halls.caution') }}</label><input id="e_caution" name="caution" class="ht-in" inputmode="decimal" value="{{ (float) $b->caution }}"></div>
                            <div class="ht-f"><label for="e_lang">{{ __('halls.lang') }}</label><select id="e_lang" name="lang" class="ht-in"><option value="fr" {{ $b->lang === 'fr' ? 'selected' : '' }}>Français</option><option value="en" {{ $b->lang === 'en' ? 'selected' : '' }}>English</option></select></div>
                            @if ($manage)<div class="ht-f"><label for="e_price">{{ __('halls.price_own') }}</label><input id="e_price" name="price" class="ht-in" inputmode="decimal" placeholder="{{ (float) $b->hall_price }}"></div>@endif
                        </div>
                        <div class="ht-fields"><div class="ht-f"><label for="e_note">{{ __('halls.note') }}</label><textarea id="e_note" name="note" class="ht-in" rows="2">{{ $b->note }}</textarea></div>
                            <div class="ht-f"><label for="e_team">{{ __('halls.team_note') }}</label><textarea id="e_team" name="team_note" class="ht-in" rows="2">{{ $b->team_note }}</textarea></div></div>
                        <button class="ht-btn pri" type="submit">{{ __('halls.b_save') }}</button>
                    </form></details>
                @endif
            </div>

            <div class="ht-card hl-sum" id="hl_cost"><h2>{{ __('halls.cost_h') }}</h2>
                @if ($b->status !== 'cancelled')
                <div class="ht-row"><span>{{ $b->hall->name }}<br><span class="ht-muted ht-small">{{ __('halls.slot_' . $b->slot) }}{{ $b->days > 1 ? ' · ' . __('halls.days_n', ['n' => $b->days]) : '' }}</span></span><strong>{{ $m($b->hall_price) }}</strong></div>
                @foreach ($lines as $x)
                    <div class="ht-row"><span>{{ $x->name }}<br><span class="ht-muted ht-small">{{ $x->quantity + 0 }} × {{ $m($x->price) }}{{ $x->per !== 'event' && $b->days > 1 ? ' × ' . __('halls.days_n', ['n' => $b->days]) : '' }}</span></span><strong>{{ $m($Halls::billed($x, $b) * $x->price) }}</strong></div>
                @endforeach
                @if ((float) $b->discount > 0)<div class="ht-row"><span>{{ __('halls.discount') }}<br><span class="ht-muted ht-small">{{ $b->discount_why }}</span></span><strong>- {{ $m($b->discount) }}</strong></div>@endif
                @endif
                <div class="ht-row tot"><span>{{ __('halls.total') }}</span><strong>{{ $m($f['total']) }}</strong></div>
                @if ($open && $book && $offer->isNotEmpty())
                <details class="ht-more" id="hl_extras" style="margin-top:12px"><summary class="ht-btn" style="display:inline-flex">{{ __('halls.s_extras') }}</summary>
                    <form method="post" action="{{ $to('extras') }}" style="margin-top:10px">@csrf
                        @foreach ($offer as $x)
                            <div class="hl-x"><span><span class="nm">{{ $x->name }}</span><br><span class="ht-muted ht-small">{{ $m($x->price) }} {{ __('halls.per_' . $x->per) }}{{ $x->quantity !== null ? ' · ' . __('halls.have_n', ['n' => $x->quantity]) : '' }}</span></span>
                                <input name="extras[{{ $x->id }}]" type="number" min="0" step="any" class="ht-in" value="{{ isset($qty[$x->id]) ? $qty[$x->id] + 0 : '' }}" placeholder="0" aria-label="{{ __('halls.how_many') }}: {{ $x->name }}"><span></span></div>
                        @endforeach
                        <button class="ht-btn pri" type="submit" style="margin-top:10px">{{ __('halls.b_save') }}</button></form></details>
                @endif
            </div>

            <div class="ht-card" id="hl_money"><h2>{{ __('halls.money_h') }}</h2>
                <div class="hl-sum">
                    <div class="ht-row"><span>{{ __('halls.paid') }}</span><strong>{{ $m($f['paid']) }}</strong></div>
                    <div class="ht-row"><span>{{ __('halls.left') }}@if ($f['left'] > 0 && $open && ! $past) <span class="ht-muted ht-small">{{ __('halls.due_by', ['date' => $b->starts_at->copy()->subDays((int) $s['balance_days'])->format('d/m/Y')]) }}</span>@endif</span><strong style="color:{{ $f['left'] > 0 ? '#b42318' : '#067647' }}" id="hl_left">{{ $m($f['left']) }}</strong></div>
                    @if ($f['caution_held'] > 0)<div class="ht-row"><span>{{ __('halls.caution_got') }}</span><strong>{{ $m($f['caution_held']) }}</strong></div>@endif
                    @if ($f['caution_left'] > 0)<div class="ht-row"><span>{{ __('halls.caution_wait') }}</span><strong>{{ $m($f['caution_left']) }}</strong></div>@endif
                </div>
                @if ($moves)
                <div class="ht-scroll" style="margin-top:10px"><table class="ht-t hl-stack"><tbody>
                    @foreach ($moves as $x)
                        <tr><td>{{ \Carbon\Carbon::parse($x['date'])->format('d/m/Y H:i') }}</td><td><strong>{{ __('halls.m_' . $x['kind'], ['no' => $x['invoice']]) }}</strong><br><span class="ht-muted ht-small">{{ implode(' · ', array_filter([$x['method'], $x['by'], $x['ref']])) }}</span></td>
                            <td class="num" style="font-weight:700;color:{{ $x['in'] ? '#067647' : ($x['out'] ? '#b42318' : '#475467') }}">{{ $x['in'] ? '+ ' : ($x['out'] ? '- ' : '') }}{{ $m($x['amount']) }}</td></tr>
                    @endforeach
                </tbody></table></div>
                @endif
                @if ($bills->isNotEmpty())<p style="margin:12px 0 0"><strong>{{ __('halls.bills') }}:</strong> @foreach ($bills as $t)<a class="ht-link" href="{{ url('sells/' . $t->id) }}" data-bill="{{ $t->id }}">{{ __('halls.bill_see', ['no' => $t->invoice_no]) }}</a>@if (! $loop->last), @endif @endforeach</p>@endif
            </div>

            <div class="ht-card" id="hl_hist"><h2>{{ __('halls.hist_h') }}</h2>
                <ul class="hl-hist">
                    @foreach ($events as $e)
                    @php
                        $d = (array) $e->data;
                        $key = 'h_' . $e->what;
                        if ($e->what === 'money' || $e->what === 'back') { $key .= '_' . ($d['part'] ?? 'advance'); }
                        if ($e->what === 'confirmed' && ! empty($d['why'])) { $key .= '_why'; }
                        if ($e->what === 'cancelled' && ! empty($d['keep'])) { $key .= '_keep'; }
                        if ($e->what === 'billed' && empty($d['no'])) { $key .= '_0'; }
                        if ($e->what === 'discount' && empty($d['n'])) { $key .= '_0'; }
                        foreach (['n', 'keep'] as $k) { if (isset($d[$k])) { $d[$k] = $m($d[$k]); } }
                        if ($e->what === 'price') { $d['from'] = $m($d['from'] ?? 0); $d['to'] = $m($d['to'] ?? 0); }
                        if ($e->what === 'made') { $d['as'] = __('halls.st_' . ($d['as'] ?? 'quote')); }
                        if (isset($d['until'])) { $d['until'] = $when(\Carbon\Carbon::parse($d['until'])); }
                    @endphp
                    <li>{{ __('halls.' . $key, array_map('strval', $d)) }}<small>{{ $when($e->created_at) }} · {{ $e->user && ! ($e->what === 'made' && $b->source === 'website') ? $e->user->user_full_name : ($e->what === 'accepted' || ($e->what === 'made' && $b->source === 'website') ? $b->asked() : __('halls.h_self')) }}</small></li>
                    @endforeach
                </ul>
            </div>
        </div>

        <div>
            <div class="ht-card hl-do" id="hl_do"><h2>{{ __('halls.do_h') }}</h2>
                @if ($book && $b->status === 'request')
                <details class="main" open><summary>{{ __('halls.quote_h') }}</summary><div><p class="ht-muted ht-small">{{ __('halls.quote_i') }}</p>
                    <form method="post" action="{{ $to('quote') }}">@csrf<button class="ht-btn pri" type="submit" id="hl_quote" style="width:100%">{{ __('halls.quote_b') }}</button></form></div></details>
                @endif
                @if ($book && ! in_array($b->status, ['cancelled'], true) && ($f['left'] > 0 || $f['caution_left'] > 0) && ! ($wait && ($past || $taken)))
                <details class="{{ $b->status === 'request' ? '' : 'main' }}" {{ $b->status !== 'request' && $f['left'] > 0 && ! $b->starts_at->isPast() || $f['billed'] ? 'open' : '' }}><summary>{{ __('halls.take_h') }}</summary><div>
                    <form method="post" action="{{ $to('money') }}" id="hl_take">@csrf
                        <div class="hl-seg" style="margin-bottom:12px">
                            @if ($f['left'] > 0)<label><input type="radio" name="part" value="advance" data-n="{{ $f['confirm'] > 0 ? $f['confirm'] : $f['left'] }}" checked><span>{{ __('halls.take_adv') }}<small>{{ $m($f['left']) }}</small></span></label>@endif
                            @if ($f['caution_left'] > 0)<label><input type="radio" name="part" value="caution" data-n="{{ $f['caution_left'] }}" {{ $f['left'] > 0 ? '' : 'checked' }}><span>{{ __('halls.take_cau') }}<small>{{ $m($f['caution_left']) }}</small></span></label>@endif
                        </div>
                        <div class="ht-fields"><div class="ht-f"><label for="t_amount">{{ __('halls.amount') }}</label><input id="t_amount" name="amount" class="ht-in" inputmode="decimal" value="{{ $f['left'] > 0 ? ($f['confirm'] > 0 ? $f['confirm'] : $f['left']) : $f['caution_left'] }}" required></div>
                            <div class="ht-f"><label for="t_method">{{ __('halls.method') }}</label><select id="t_method" name="method" class="ht-in">@foreach ($methods as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div></div>
                        <div class="ht-f"><label for="t_note">{{ __('halls.note_s') }}</label><input id="t_note" name="note" class="ht-in" maxlength="100"></div>
                        @if ($f['confirm'] > 0)<p class="ht-muted ht-small">{{ __('halls.confirm_from', ['n' => $m($f['confirm'])]) }}</p>@endif
                        <button class="ht-btn pri" type="submit" style="width:100%">{{ __('halls.take_b') }}</button></form></div></details>
                @endif
                @if ($book && $b->status === 'confirmed' && $b->starts_at->isPast())
                <details class="main" open><summary>{{ __('halls.end_h') }}</summary><div><p class="ht-muted">{{ __('halls.end_i') }}</p>
                    <form method="post" action="{{ $to('bill') }}">@csrf<button class="ht-btn pri" type="submit" id="hl_bill" style="width:100%">{{ __('halls.end_b') }}</button></form></div></details>
                @endif
                @if ($book && ($f['caution_held'] > 0 || $f['back'] > 0 || ($manage && $f['advance_held'] > 0)))
                <details {{ ($b->status === 'done' || $b->status === 'cancelled') ? 'open' : '' }} id="hl_back"><summary>{{ __('halls.back_h') }}</summary><div>
                    <form method="post" action="{{ $to('back') }}">@csrf
                        @php $adv = $manage ? $f['advance_held'] : $f['back']; @endphp
                        <div class="ht-f"><label for="r_part">{{ __('halls.chg_name') }}</label><select id="r_part" name="part" class="ht-in">
                            @if ($f['caution_held'] > 0)<option value="caution" data-n="{{ $f['caution_held'] }}">{{ __('halls.back_cau', ['n' => $m($f['caution_held'])]) }}</option>@endif
                            @if ($adv > 0)<option value="advance" data-n="{{ $adv }}" {{ $f['back'] > 0 ? 'selected' : '' }}>{{ __('halls.back_adv', ['n' => $m($adv)]) }}</option>@endif</select></div>
                        <div class="ht-fields"><div class="ht-f"><label for="r_amount">{{ __('halls.amount') }}</label><input id="r_amount" name="amount" class="ht-in" inputmode="decimal" value="{{ $f['back'] > 0 ? $f['back'] : ($f['caution_held'] ?: $adv) }}" required></div>
                            <div class="ht-f"><label for="r_method">{{ __('halls.method') }}</label><select id="r_method" name="method" class="ht-in">@foreach ($methods as $k => $n)<option value="{{ $k }}">{{ $n }}</option>@endforeach</select></div></div>
                        <button class="ht-btn" type="submit" style="width:100%">{{ __('halls.back_b') }}</button></form></div></details>
                @endif
                @if ($book && $b->status === 'done')
                <details id="hl_charge"><summary>{{ __('halls.chg_h') }}</summary><div><p class="ht-muted ht-small">{{ __('halls.chg_i') }}</p>
                    <form method="post" action="{{ $to('charge') }}">@csrf
                        <div class="ht-f"><label for="c_name">{{ __('halls.chg_name') }}</label><input id="c_name" name="name" class="ht-in" maxlength="150" placeholder="{{ __('halls.chg_name_ph') }}" required></div>
                        <div class="ht-f"><label for="c_amount">{{ __('halls.amount') }}</label><input id="c_amount" name="amount" class="ht-in" inputmode="decimal" required></div>
                        @if ($f['caution_held'] > 0)<label class="hl-tl"><input type="checkbox" name="from_caution" value="1" checked> {{ __('halls.chg_cau') }}</label>@endif
                        <button class="ht-btn" type="submit" style="width:100%;margin-top:8px">{{ __('halls.chg_b') }}</button></form></div></details>
                @endif
                @if ($book && $wait && ! $past && ! $taken)
                <details id="hl_hold"><summary>{{ __('halls.hold_h') }}</summary><div>
                    <form method="post" action="{{ $to('hold') }}">@csrf<div class="ht-f"><label for="k_until">{{ __('halls.hold_b') }}</label><input id="k_until" name="until" type="date" class="ht-in" min="{{ now()->format('Y-m-d') }}" value="{{ now()->addDays((int) $s['hold_days'])->format('Y-m-d') }}"></div>
                        <button class="ht-btn" type="submit" style="width:100%">{{ __('halls.hold_h') }}</button></form></div></details>
                @endif
                @if ($manage && $wait && ! $past && ! $taken)
                <details id="hl_confirm"><summary>{{ __('halls.conf_h') }}</summary><div>
                    <form method="post" action="{{ $to('confirm') }}">@csrf<div class="ht-f"><label for="f_why">{{ __('halls.conf_why') }}</label><input id="f_why" name="why" class="ht-in" maxlength="190" required></div><button class="ht-btn" type="submit" style="width:100%">{{ __('halls.conf_b') }}</button></form></div></details>
                @endif
                @if ($manage && $open)
                <details id="hl_disc"><summary>{{ __('halls.disc_h') }}</summary><div>
                    <form method="post" action="{{ $to('discount') }}">@csrf<div class="ht-f"><label for="d_amount">{{ __('halls.amount') }}</label><input id="d_amount" name="amount" class="ht-in" inputmode="decimal" value="{{ (float) $b->discount ?: '' }}"></div>
                        <div class="ht-f"><label for="d_why">{{ __('halls.disc_why') }}</label><input id="d_why" name="why" class="ht-in" maxlength="190" value="{{ $b->discount_why }}"></div><button class="ht-btn" type="submit" style="width:100%">{{ __('halls.b_save') }}</button></form></div></details>
                @endif
                @if ($manage && $b->status === 'done' && ! $lines->contains('kind', 'charge'))
                <details id="hl_undo"><summary>{{ __('halls.undo_h') }}</summary><div><p class="ht-muted ht-small">{{ __('halls.undo_i') }}</p>
                    <form method="post" action="{{ $to('undo') }}">@csrf<div class="ht-f"><label for="u_why">{{ __('halls.why') }}</label><input id="u_why" name="why" class="ht-in" maxlength="190" required></div><button class="ht-btn" type="submit" style="width:100%">{{ __('halls.undo_b') }}</button></form></div></details>
                @endif
                @if ($book && $open)
                <details class="bad" id="hl_cancel"><summary>{{ __('halls.can_h') }}</summary><div><p class="ht-muted ht-small">{{ __('halls.can_i') }} @if ($f['advance_held'] > 0){{ $keep > 0 ? __('halls.can_rule', ['n' => $m($keep)]) : __('halls.can_rule_0') }}@endif</p>
                    <form method="post" action="{{ $to('cancel') }}">@csrf<div class="ht-f"><label for="x_why">{{ __('halls.can_why') }}</label><input id="x_why" name="why" class="ht-in" maxlength="190" required></div>
                        @if ($manage && $f['advance_held'] > 0)<div class="ht-f"><label for="x_keep">{{ __('halls.can_keep') }}</label><input id="x_keep" name="keep" class="ht-in" inputmode="decimal" value="{{ $keep }}"></div>@endif
                        <button class="ht-btn danger" type="submit" style="width:100%">{{ __('halls.can_b') }}</button></form></div></details>
                @endif
            </div>

            <div class="ht-card" id="hl_papers"><h2>{{ __('halls.papers_h') }}</h2>
                <div class="ht-actions" style="margin-bottom:14px">
                    @if ($wait)<a class="ht-btn" target="_blank" rel="noopener" href="{{ $to('paper/quote') }}">{{ __('halls.b_quote') }}</a>@endif
                    @if (in_array($b->status, ['confirmed', 'done'], true))<a class="ht-btn" target="_blank" rel="noopener" href="{{ $to('paper/booking') }}">{{ __('halls.b_paper') }}</a>@endif
                    <a class="ht-btn" target="_blank" rel="noopener" href="{{ $to('paper/sheet') }}">{{ __('halls.b_sheet') }}</a>
                    @if ($rooms && $open)<a class="ht-btn" href="{{ url('hotel/groups/create') }}">{{ __('halls.b_rooms') }}</a>@endif
                </div>
                <h3>{{ __('halls.wa_send') }}</h3>
                @if (array_filter($wa))
                <div class="ht-actions" style="margin-bottom:12px">
                    @if ($wait && $b->status !== 'request')<a class="ht-btn ok" target="_blank" rel="noopener" href="{{ $wa['quote'] }}">{{ __('halls.wa_b_quote') }}</a>@endif
                    @if ($b->status === 'confirmed')<a class="ht-btn ok" target="_blank" rel="noopener" href="{{ $wa['confirmed'] }}">{{ __('halls.wa_b_confirmed') }}</a>@endif
                    @if (in_array($b->status, ['confirmed', 'done'], true) && $f['left'] > 0)<a class="ht-btn ok" target="_blank" rel="noopener" href="{{ $wa['reminder'] }}">{{ __('halls.wa_b_reminder') }}</a>@endif
                    @if ($b->status === 'done')<a class="ht-btn ok" target="_blank" rel="noopener" href="{{ $wa['thanks'] }}">{{ __('halls.wa_b_thanks') }}</a>@endif
                </div>
                @else<p class="ht-muted ht-small">{{ __('halls.wa_none') }}</p>@endif
                <button class="ht-btn sm" type="button" id="hl_copy" data-link="{{ \App\Utils\HallWhatsApp::page($b) }}" data-done="{{ __('halls.copied') }}">{{ __('halls.copy_link') }}</button>
                <p class="ht-muted ht-small" style="margin:14px 0 0">{{ $b->source === 'website' ? __('halls.made_web', ['date' => $when($b->created_at)]) : __('halls.made_by', ['how' => mb_strtolower(__('halls.src_' . $b->source)), 'who' => optional(\App\User::find($b->created_by))->user_full_name, 'date' => $when($b->created_at)]) }}</p>
            </div>
        </div>
    </div>
    @endif
</section>
@endsection

@section('javascript')
<script>
(function () {
    var $ = function (id) { return document.getElementById(id); };
    // the amount follows what it is for, until somebody types one
    document.querySelectorAll('#hl_take input[name="part"]').forEach(function (r) { r.addEventListener('change', function () { $('t_amount').value = r.dataset.n; }); });
    if ($('r_part')) { $('r_part').addEventListener('change', function () { $('r_amount').value = this.selectedOptions[0].dataset.n; }); }
    if ($('e_slot')) { var h = function () { document.querySelectorAll('#hl_edit [data-hours]').forEach(function (x) { x.hidden = $('e_slot').value !== 'hours'; }); }; $('e_slot').addEventListener('change', h); h(); }
    if ($('hl_copy')) { $('hl_copy').addEventListener('click', function () { var b = this, t = b.textContent, done = function () { b.textContent = b.dataset.done; setTimeout(function () { b.textContent = t; }, 1800); };
        if (navigator.clipboard && window.isSecureContext) { navigator.clipboard.writeText(b.dataset.link).then(done); return; }
        var i = document.createElement('input'); i.value = b.dataset.link; document.body.appendChild(i); i.select(); document.execCommand('copy'); i.remove(); done(); }); }
})();
</script>
@endsection
