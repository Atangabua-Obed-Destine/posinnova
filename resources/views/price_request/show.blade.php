@extends('layouts.app')
@section('title', $pr->ref_no.' · '.__('rfq.title'))

@section('content')
@include('price_request.partials.styles')
@php
    use App\Utils\PriceRequests as PR;
    $st = $pr->stage();
    $open = $pr->takesAnswers();
    $choose = PR::canChoose($pr) && $can_make;
    $m = fn ($n) => PR::money($n);
    $q = fn ($n) => PR::qty($n);
    $cur = session('currency.symbol') ?: 'FCFA';
    $answeredSups = $cmp['suppliers']->filter(fn ($s) => $s->status === 'answered');
    $J = fn ($v) => json_encode($v, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_UNICODE);
    $left = $pr->deadline && $pr->deadline->isFuture() ? $pr->deadline->diffForHumans(null, \Carbon\CarbonInterface::DIFF_RELATIVE_TO_NOW, false, 2) : null;
@endphp
<section class="content rq" id="rq_show" data-id="{{ $pr->id }}" data-stage="{{ $st }}">
    <div class="rq-head">
        <div>
            <h1><i class="fas fa-file-invoice-dollar" style="color:#1570ef;"></i> {{ $pr->ref_no }} <span class="rq-pill {{ $st }}" id="rq_stage">{{ __('rfq.st_'.$st) }}</span></h1>
            <p>{{ $pr->title ?: __('rfq.no_title') }} · {{ trans_choice('rfq.n_items', $pr->lines->count(), ['n' => $pr->lines->count()]) }}@if ($pr->location) · {{ $pr->location->name }}@endif</p>
            <p class="rq-small">{{ __('rfq.deadline') }}: <b>{{ $pr->deadline ? $pr->deadline->format('d/m/Y H:i') : '-' }}</b>@if ($open && $left) ({{ $left }})@endif · {{ __('rfq.made_by', ['name' => optional($pr->creator)->user_full_name ?? optional($pr->creator)->first_name, 'date' => $pr->created_at->format('d/m/Y')]) }}</p>
        </div>
        <div class="rq-acts">
            <a href="{{ url('price-requests') }}" class="rq-btn">{{ __('rfq.back') }}</a>
            @if ($pr->suppliers->whereNotNull('answered_at')->isNotEmpty())
                <a href="{{ url('price-requests/'.$pr->id.'/print') }}" target="_blank" class="rq-btn" id="rq_print"><i class="fas fa-print"></i> {{ __('rfq.print') }}</a>
            @endif
            @if ($can_make && in_array($pr->status, ['draft', 'waiting'], true))
                <a href="{{ url('price-requests/'.$pr->id.'/edit') }}" class="rq-btn" id="rq_edit"><i class="fas fa-pen"></i> {{ __('rfq.edit') }}</a>
            @endif
            @if ($can_make && $pr->status === 'draft')
                <form method="POST" action="{{ url('price-requests/'.$pr->id.'/send') }}" style="display:contents;">@csrf
                    <button class="rq-btn pri" id="rq_send"><i class="fas fa-paper-plane"></i> {{ PR::approvalOn($pr->business_id) && ! $can_approve ? __('rfq.f_save_approval') : __('rfq.send') }}</button></form>
            @endif
        </div>
    </div>

    @if ($pr->status === 'draft')
        <div class="rq-note" id="rq_note_draft">{{ __('rfq.note_draft') }}</div>
    @elseif ($pr->status === 'waiting')
        <div class="rq-note amber" id="rq_note_waiting"><i class="fas fa-file-signature"></i> {{ __('rfq.note_waiting') }}
            @if ($can_approve)
                <div style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">
                    <form method="POST" action="{{ url('price-requests/'.$pr->id.'/approve') }}">@csrf<button class="rq-btn ok" id="rq_approve"><i class="fas fa-check"></i> {{ __('rfq.approve') }}</button></form>
                    <form method="POST" action="{{ url('price-requests/'.$pr->id.'/refuse') }}">@csrf<button class="rq-btn bad" id="rq_refuse">{{ __('rfq.refuse') }}</button></form>
                </div>
            @endif
        </div>
    @elseif ($open)
        <div class="rq-note green" id="rq_note_open">{{ __($pr->open_link && $pr->suppliers->isEmpty() ? 'rfq.note_open_link' : 'rfq.note_open', ['date' => $pr->deadline->format('d/m/Y H:i')]) }}</div>
    @elseif ($st === 'closed')
        <div class="rq-note amber" id="rq_note_closed">{{ $can_make ? __('rfq.note_closed') : __('rfq.note_closed_view') }}</div>
    @elseif ($st === 'ordered')
        <div class="rq-note" id="rq_note_ordered"><i class="fas fa-check-circle"></i> {{ __('rfq.note_ordered') }}</div>
    @elseif ($st === 'cancelled')
        <div class="rq-note red" id="rq_note_cancelled">{{ __('rfq.note_cancelled') }}</div>
    @endif

    @if ($pr->notes)
        <div class="rq-card"><div class="rq-small rq-muted" style="font-weight:600;">{{ __('rfq.f_notes') }}</div><div style="white-space:pre-wrap;">{{ $pr->notes }}</div></div>
    @endif

    {{-- ------------------------------------------------ the suppliers and their links --}}
    <div class="rq-card" id="suppliers">
        <h3><i class="fas fa-truck" style="color:#475467;"></i> {{ __('rfq.suppliers') }}
            <span class="rq-pill">{{ __('rfq.answered_of', ['n' => $cmp['answered'], 'of' => $cmp['suppliers']->count()]) }}</span></h3>
        @if ($pr->open_link && in_array($st, ['draft', 'waiting', 'open'], true))
            {{-- the open link: any supplier, in Contacts or not, types their name and phone and answers --}}
            @php $openUrl = \App\Utils\PriceRequests::openUrl($pr); @endphp
            <div id="rq_open_box" style="border:1px solid #b2ddff;background:#f5faff;border-radius:12px;padding:12px;margin:0 0 12px;">
                <div style="font-weight:700;"><i class="fas fa-share-alt" style="color:#1570ef;"></i> {{ __('rfq.open_title') }}</div>
                <div class="rq-small rq-muted">{{ $open ? __('rfq.open_sub') : __('rfq.open_not_yet') }}</div>
                @if ($open)
                    <div style="margin:8px 0;word-break:break-all;font-weight:600;" id="rq_open_url">{{ $openUrl }}</div>
                    <div style="display:flex;gap:6px;flex-wrap:wrap;">
                        <a class="rq-btn sm wa" id="rq_open_wa" target="_blank" rel="noopener" href="https://wa.me/?text={{ rawurlencode(\App\Utils\PriceRequests::openMessage($pr)) }}"><i class="fab fa-whatsapp"></i> {{ __('rfq.open_share_wa') }}</a>
                        <button type="button" class="rq-btn sm" id="rq_open_copy" data-text="{{ \App\Utils\PriceRequests::openMessage($pr) }}"
                            onclick="var b=this; navigator.clipboard.writeText(b.dataset.text).then(function(){ b.innerHTML='<i class=&quot;fas fa-check&quot;></i> '+{{ $J(__('rfq.open_copied')) }}; });"><i class="fas fa-copy"></i> {{ __('rfq.open_copy') }}</button>
                    </div>
                @endif
            </div>
        @endif
        @if ($open && $pr->suppliers->where('source', '!=', 'link')->isNotEmpty())<div class="rq-hint" style="margin:-6px 0 8px;">{{ __('rfq.send_hint') }}</div>@endif
        @foreach ($cmp['suppliers'] as $s)
            @php
                $sst = $s->status === 'invited' && $s->sent_at ? 'sent' : $s->status;
                $sstLbl = __('rfq.s_'.$sst);
            @endphp
            <div class="rq-row rq-supplier" id="sup{{ $s->id }}" data-status="{{ $s->status }}" style="align-items:flex-start;">
                <div style="flex:2;min-width:220px;">
                    <b>{{ $s->name }}</b> <span class="rq-pill {{ $s->status }}">{{ $sstLbl }}</span>
                    @if ($s->source === 'link')<span class="rq-pill" style="background:#eff8ff;color:#175cd3;">{{ __('rfq.s_via_link') }}</span>@endif
                    @if (! $s->contact_id)
                        @php $twin = \App\Utils\PriceRequests::contactByPhone($pr->business_id, $s->phone); @endphp
                        @if ($twin)<span class="rq-pill" style="background:#ecfdf3;color:#067647;">{{ __('rfq.s_in_contacts', ['name' => $twin->supplier_business_name ?: $twin->name]) }}</span>
                        @else<span class="rq-pill new">{{ __('rfq.f_s_new') }}</span>@endif
                    @endif
                    <div class="rq-small rq-muted">{{ $s->phone }}@if ($s->phone && $s->email) · @endif{{ $s->email }}</div>
                    <div class="rq-small rq-muted">
                        {!! implode(' · ', array_filter([
                            $s->sent_at ? e(__('rfq.s_sent_at', ['at' => $s->sent_at->format('d/m H:i')])) : null,
                            $s->opened_at ? e(__('rfq.s_opened_at', ['at' => $s->opened_at->format('d/m H:i')])) : null,
                            $s->answered_at ? '<b style="color:#067647;">'.e(__('rfq.s_answered_at', ['at' => $s->answered_at->format('d/m H:i')])).'</b>' : null,
                            $s->reminded_at ? e(__('rfq.s_reminded_at', ['at' => $s->reminded_at->format('d/m H:i')])) : null,
                        ])) !!}
                    </div>
                    @if ($s->answered_at && $s->status === 'answered')
                        <div class="rq-small" style="margin-top:4px;">
                            @if ($s->delivery_days !== null)<span class="rq-pill">{{ trans_choice('rfq.delivery_days', $s->delivery_days, ['n' => $s->delivery_days]) }}</span>@endif
                            @if ($s->valid_until)<span class="rq-pill">{{ __('rfq.valid_until', ['date' => $s->valid_until->format('d/m/Y')]) }}</span>@endif
                            @if ($s->prices_include_tax !== null)<span class="rq-pill">{{ $s->prices_include_tax ? __('rfq.tax_in') : __('rfq.tax_out') }}</span>@endif
                            @if ($s->attachment)<a href="{{ url('price-requests/'.$pr->id.'/suppliers/'.$s->id.'/file') }}" target="_blank" class="rq-pill" style="background:#eff8ff;color:#175cd3;padding:12px 12px;display:inline-block;margin-top:4px;"><i class="fas fa-paperclip"></i> {{ __('rfq.attachment') }}</a>@endif
                        </div>
                    @endif
                    @if ($s->note)<div class="rq-small" style="margin-top:4px;background:#f9fafb;border-radius:8px;padding:6px 8px;white-space:pre-wrap;">{{ $s->note }}</div>@endif
                    @if ($s->purchase_order_id)<div class="rq-small" style="margin-top:4px;"><i class="fas fa-shopping-cart"></i> {{ __('rfq.has_order') }}</div>@endif
                </div>
                @if ($can_make && $open)
                    <div style="display:flex;flex-wrap:wrap;gap:6px;">
                        @php $remind = $s->sent_at && ! $s->answered_at; @endphp
                        <a href="{{ url('price-requests/'.$pr->id.'/suppliers/'.$s->id.'/send/wa'.($remind ? '?remind=1' : '')) }}" target="_blank" rel="noopener" class="rq-btn sm wa rq-send-wa" data-sid="{{ $s->id }}"><i class="fab fa-whatsapp"></i> {{ $remind ? __('rfq.remind') : ($s->sent_at ? __('rfq.send_again') : __('rfq.send_wa')) }}</a>
                        @if ($s->email)
                            <a href="{{ url('price-requests/'.$pr->id.'/suppliers/'.$s->id.'/send/mail'.($remind ? '?remind=1' : '')) }}" class="rq-btn sm rq-send-mail"><i class="fas fa-envelope"></i> {{ __('rfq.send_mail') }}</a>
                        @endif
                        <button type="button" class="rq-btn sm rq-copy" data-url="{{ url('price-requests/'.$pr->id.'/suppliers/'.$s->id.'/copied') }}" data-remind="{{ $remind ? 1 : 0 }}" data-link="{{ $s->link() }}"><i class="fas fa-link"></i> {{ __('rfq.copy') }}</button>
                        @if (! $s->answered_at)
                            <form method="POST" action="{{ url('price-requests/'.$pr->id.'/suppliers/'.$s->id) }}" onsubmit="return confirm({{ $J(__('rfq.remove_confirm', ['name' => $s->name])) }});">@csrf @method('DELETE')
                                <button class="rq-x" title="{{ __('rfq.f_remove') }}" aria-label="{{ __('rfq.f_remove') }}">&times;</button></form>
                        @endif
                    </div>
                @endif
            </div>
        @endforeach
        @if ($can_make && in_array($st, ['draft', 'waiting', 'open'], true))
            <details style="margin-top:10px;" id="rq_add_sup" @if (old('suppliers')) open @endif>
                <summary class="rq-btn sm" style="display:inline-flex;list-style:none;"><i class="fas fa-user-plus"></i> {{ __('rfq.add_suppliers') }}</summary>
                <form method="POST" action="{{ url('price-requests/'.$pr->id.'/suppliers') }}" style="margin-top:10px;" id="rq_add_sup_form">@csrf
                    <div class="rq-search" style="max-width:420px;"><input class="rq-in" id="rq_sfind" placeholder="{{ __('rfq.f_sfind_ph') }}"><div class="rq-drop" id="rq_sfind_drop"></div></div>
                    <div class="rq-grid" style="margin-top:8px;">
                        <input type="hidden" name="suppliers[0][contact_id]" id="rq_as_cid">
                        <input class="rq-in" name="suppliers[0][name]" id="rq_as_name" placeholder="{{ __('rfq.f_s_name_ph') }}" maxlength="185">
                        <input class="rq-in" name="suppliers[0][phone]" id="rq_as_phone" placeholder="{{ __('rfq.f_s_phone_ph') }}" inputmode="tel" maxlength="38">
                        <input class="rq-in" name="suppliers[0][email]" id="rq_as_email" type="email" placeholder="{{ __('rfq.f_s_email_ph') }}" maxlength="185">
                        <button class="rq-btn pri" id="rq_as_save">{{ __('rfq.add') }}</button>
                    </div>
                </form>
            </details>
        @endif
        @if ($can_make && $st === 'open' && $open)
            <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:12px;border-top:1px solid #f2f4f7;padding-top:12px;">
                <form method="POST" action="{{ url('price-requests/'.$pr->id.'/close') }}" onsubmit="return confirm({{ $J(__('rfq.close_confirm')) }});">@csrf<button class="rq-btn" id="rq_close"><i class="fas fa-lock"></i> {{ __('rfq.close') }}</button></form>
            </div>
        @endif
        @if ($can_make && $st === 'closed')
            <details style="margin-top:12px;" id="rq_reopen_box">
                <summary class="rq-btn sm" style="display:inline-flex;list-style:none;"><i class="fas fa-lock-open"></i> {{ __('rfq.reopen') }}</summary>
                <form method="POST" action="{{ url('price-requests/'.$pr->id.'/reopen') }}" style="display:flex;gap:8px;flex-wrap:wrap;margin-top:8px;">@csrf
                    <input class="rq-in" type="datetime-local" name="deadline" value="{{ now()->addDays(2)->setTime(18, 0)->format('Y-m-d\TH:i') }}" style="width:auto;" required aria-label="{{ __('rfq.f_deadline') }}">
                    <button class="rq-btn">{{ __('rfq.reopen_go') }}</button>
                    <span class="rq-hint">{{ __('rfq.reopen_hint') }}</span>
                </form>
            </details>
        @endif
    </div>

    {{-- ------------------------------------------------ the list and the answers side by side --}}
    <div class="rq-card" id="compare">
        <h3><i class="fas fa-balance-scale" style="color:#475467;"></i> {{ $answeredSups->isNotEmpty() ? __('rfq.compare') : __('rfq.items') }}</h3>
        @if ($answeredSups->isEmpty())
            <div class="rq-scroll"><table class="rq-table" id="rq_items">
                <thead><tr><th>#</th><th>{{ __('rfq.col_item') }}</th><th>{{ __('rfq.f_qty') }}</th><th>{{ __('rfq.col_last_paid') }}</th></tr></thead>
                <tbody>
                @foreach ($cmp['rows'] as $i => $r)
                    <tr><td>{{ $i + 1 }}</td><td><b>{{ $r['line']->name }}</b> @if ($r['line']->isNew())<span class="rq-pill new">{{ __('rfq.f_new_item') }}</span>@endif
                        @if ($r['line']->description)<div class="rq-small rq-muted">{{ $r['line']->description }}</div>@endif</td>
                        <td>{{ $q($r['line']->quantity) }} {{ $r['line']->unit_name }}</td>
                        <td>{{ $r['last_paid'] !== null ? $m($r['last_paid']) : '—' }}</td></tr>
                @endforeach
                </tbody></table></div>
            @if ($cmp['suppliers']->where('status', 'declined')->isNotEmpty())
                <div class="rq-hint" style="margin-top:8px;">{{ __('rfq.some_declined') }}</div>
            @endif
        @else
            @if ($open)<div class="rq-note amber rq-small">{{ __('rfq.still_open_compare', ['date' => $pr->deadline->format('d/m/Y H:i')]) }}</div>@endif
            <form method="POST" action="{{ url('price-requests/'.$pr->id.'/choose') }}" id="rq_choose_form">@csrf
            <div class="rq-scroll">
                <table class="rq-table rq-cmp" id="rq_cmp">
                    <thead><tr>
                        <th style="min-width:180px;">{{ __('rfq.col_item') }}</th>
                        @foreach ($answeredSups as $s)
                            <th style="min-width:150px;" data-sid="{{ $s->id }}">{{ $s->name }}
                                <div style="text-transform:none;font-weight:400;letter-spacing:0;">@if ($s->delivery_days !== null){{ trans_choice('rfq.delivery_days', $s->delivery_days, ['n' => $s->delivery_days]) }}@endif @if ($s->prices_include_tax !== null && ! $s->prices_include_tax) · {{ __('rfq.tax_out') }}@endif</div></th>
                        @endforeach
                        <th style="min-width:120px;">{{ __('rfq.col_before') }}</th>
                        @if ($choose)<th style="min-width:110px;">{{ __('rfq.col_order_qty') }}</th>@endif
                    </tr></thead>
                    <tbody>
                    @foreach ($cmp['rows'] as $r)
                        @php $line = $r['line']; $picked = null; @endphp
                        <tr class="rq-cmp-row" data-line="{{ $line->id }}" data-qty="{{ (float) $line->quantity }}">
                            <td><b>{{ $line->name }}</b> @if ($line->isNew())<span class="rq-pill new">{{ __('rfq.f_new_item') }}</span>@endif
                                <div class="rq-small rq-muted">{{ $q($line->quantity) }} {{ $line->unit_name }}</div>
                                @if ($choose)<label class="rq-small rq-muted" style="font-weight:400;cursor:pointer;margin-top:4px;display:block;"><input type="radio" name="pick[{{ $line->id }}]" value="" class="rq-pick-none"> {{ __('rfq.pick_none') }}</label>@endif
                            </td>
                            @foreach ($answeredSups as $s)
                                @php $a = $r['cells'][$s->id] ?? null; @endphp
                                @if (! $a)
                                    <td class="rq-muted rq-small">{{ __('rfq.cell_none') }}</td>
                                @elseif (! $a->available)
                                    <td class="rq-small" style="color:#b42318;">{{ __('rfq.cell_no') }}</td>
                                @else
                                    @php
                                        $isBest = $r['best'] && $r['best']['answer'] === $a->id;
                                        if ($a->awarded) { $picked = $a; }
                                    @endphp
                                    <td class="rq-cell {{ $isBest ? 'best' : '' }} {{ $a->is_substitute ? 'sub' : '' }}" data-aid="{{ $a->id }}" data-sid="{{ $s->id }}" data-price="{{ (float) $a->unit_price }}" data-exact="{{ $a->is_substitute ? 0 : 1 }}">
                                        <label style="font-weight:400;cursor:{{ $choose ? 'pointer' : 'default' }};display:block;margin:0;">
                                            @if ($choose)<input type="radio" name="pick[{{ $line->id }}]" value="{{ $a->id }}" class="rq-pick" @checked($a->awarded)> @endif
                                            <b style="font-size:15px;">{{ $m($a->unit_price) }}</b>@if ($isBest) <span class="rq-pill open">{{ __('rfq.best') }}</span>@endif
                                            <div class="rq-small rq-muted">= {{ $m($a->unit_price * $line->quantity) }}</div>
                                            @if ($a->is_substitute)<div class="rq-small"><span class="rq-pill sub">{{ __('rfq.instead') }}</span> {{ $a->offered_name }}</div>@endif
                                            @if ($a->quantity !== null && (float) $a->quantity < (float) $line->quantity)<div class="rq-small" style="color:#b54708;">{{ __('rfq.only', ['n' => $q($a->quantity)]) }}</div>@endif
                                            @if ($a->brand)<div class="rq-small rq-muted">{{ $a->brand }}</div>@endif
                                            @if ($a->expiry)<div class="rq-small {{ $a->expiry->lt(now()->addMonths(6)) ? '' : 'rq-muted' }}" @if ($a->expiry->lt(now()->addMonths(6))) style="color:#b54708;" @endif>{{ __('rfq.exp', ['date' => $a->expiry->format('m/Y')]) }}</div>@endif
                                            @if ($a->note)<div class="rq-small rq-muted" style="font-style:italic;">{{ $a->note }}</div>@endif
                                        </label>
                                    </td>
                                @endif
                            @endforeach
                            <td class="rq-small">
                                @if ($r['last_paid'] !== null)<div>{{ __('rfq.last_paid') }} <b>{{ $m($r['last_paid']) }}</b></div>@endif
                                @if ($r['last_quote'])<div class="rq-muted">{{ __('rfq.last_quote', ['price' => $m($r['last_quote']['price']), 'name' => $r['last_quote']['supplier'], 'date' => $r['last_quote']['at']->format('d/m/Y')]) }}</div>@endif
                                @if ($r['last_paid'] === null && ! $r['last_quote'])<span class="rq-muted">—</span>@endif
                                @if (! $r['best'])<div style="color:#b42318;">{{ __('rfq.no_offer') }}</div>@endif
                            </td>
                            @if ($choose)
                                <td><input class="rq-in rq-lqty" name="lqty[{{ $line->id }}]" value="{{ $q($picked ? $picked->award_qty : $line->quantity) }}" inputmode="decimal" style="width:90px;" aria-label="{{ __('rfq.col_order_qty') }}: {{ $line->name }}"></td>
                            @endif
                        </tr>
                    @endforeach
                    </tbody>
                    <tfoot>
                        <tr style="background:#f9fafb;">
                            <td><b>{{ __('rfq.total') }}</b></td>
                            @foreach ($answeredSups as $s)
                                @php $t = $cmp['totals'][$s->id]; @endphp
                                <td class="{{ $cmp['cheapest_full'] === $s->id ? 'best' : '' }}"><b>{{ $m($t['total']) }}</b>
                                    <div class="rq-small rq-muted">{{ __('rfq.covered', ['n' => $t['covered'], 'of' => $cmp['lines']->count()]) }}@if ($t['subs']) · {{ trans_choice('rfq.n_subs', $t['subs'], ['n' => $t['subs']]) }}@endif</div>
                                    @if ($cmp['cheapest_full'] === $s->id)<span class="rq-pill open">{{ __('rfq.cheapest_full') }}</span>@endif
                                    @if ($choose)<button type="button" class="rq-btn sm rq-all-from" data-sid="{{ $s->id }}" style="margin-top:6px;">{{ __('rfq.all_from') }}</button>@endif
                                </td>
                            @endforeach
                            <td colspan="{{ $choose ? 2 : 1 }}" class="rq-small"><b>{{ __('rfq.best_mix') }}</b><br>{{ $m($cmp['best_total']) }} {{ $cur }}
                                @if ($cmp['missing'])<div style="color:#b42318;">{{ trans_choice('rfq.n_missing', $cmp['missing'], ['n' => $cmp['missing']]) }}</div>@endif</td>
                        </tr>
                    </tfoot>
                </table>
            </div>
            <div class="rq-hint">{{ __('rfq.prices_per_unit', ['cur' => $cur]) }}</div>

            @if (! empty($cmp['extras']))
                <h4 style="margin:16px 0 8px;font-weight:700;font-size:15px;" id="rq_extras_h">{{ __('rfq.extras') }}</h4>
                <div class="rq-scroll"><table class="rq-table" id="rq_extras">
                    <thead><tr>@if ($choose)<th></th>@endif<th>{{ __('rfq.col_supplier') }}</th><th>{{ __('rfq.col_item') }}</th><th>{{ __('rfq.col_price') }}</th><th>{{ __('rfq.col_details') }}</th>@if ($choose)<th>{{ __('rfq.col_order_qty') }}</th>@endif</tr></thead>
                    <tbody>
                    @foreach ($cmp['extras'] as $x)
                        @php $a = $x['answer']; @endphp
                        <tr data-aid="{{ $a->id }}">
                            @if ($choose)<td><input type="hidden" name="extra[{{ $a->id }}]" value="0"><input type="checkbox" name="extra[{{ $a->id }}]" value="1" class="rq-extra" style="width:20px;height:20px;" @checked($a->awarded) aria-label="{{ __('rfq.take_extra', ['name' => $a->offered_name]) }}"></td>@endif
                            <td>{{ $x['supplier']->name }}</td>
                            <td><b>{{ $a->offered_name }}</b>@if ($a->offered_unit) <span class="rq-muted">({{ $a->offered_unit }})</span>@endif</td>
                            <td><b>{{ $m($a->unit_price) }}</b></td>
                            <td class="rq-small">@if ($a->quantity){{ __('rfq.can_supply', ['n' => $q($a->quantity)]) }} @endif @if ($a->brand)· {{ $a->brand }} @endif @if ($a->expiry)· {{ __('rfq.exp', ['date' => $a->expiry->format('m/Y')]) }} @endif @if ($a->note)<div class="rq-muted">{{ $a->note }}</div>@endif</td>
                            @if ($choose)<td><input class="rq-in" name="qty[{{ $a->id }}]" value="{{ $q($a->award_qty ?: ($a->quantity ?: 1)) }}" inputmode="decimal" style="width:90px;" aria-label="{{ __('rfq.col_order_qty') }}: {{ $a->offered_name }}"></td>@endif
                        </tr>
                    @endforeach
                    </tbody></table></div>
            @endif

            @if ($choose)
                <div class="rq-foot" style="justify-content:flex-start;">
                    <button type="button" class="rq-btn" id="rq_pick_best"><i class="fas fa-magic"></i> {{ __('rfq.pick_best') }}</button>
                    <button type="submit" class="rq-btn pri" id="rq_choose_save" style="margin-left:auto;"><i class="fas fa-check"></i> {{ __('rfq.save_choices') }}</button>
                </div>
            @elseif ($open && $can_make)
                <div class="rq-hint" style="margin-top:8px;">{{ __('rfq.choose_after') }}</div>
            @endif
            </form>
        @endif
    </div>

    {{-- ------------------------------------------------ what will be ordered, and the orders made --}}
    @if ($plan && ($plan['groups'] || $plan['blocks'] || $orders->isNotEmpty()))
        <div class="rq-card" id="orders">
            <h3><i class="fas fa-shopping-cart" style="color:#475467;"></i> {{ $st === 'ordered' ? __('rfq.orders_made_h') : __('rfq.to_order') }}</h3>
            @if ($orders->isNotEmpty())
                @foreach ($orders as $o)
                    <div class="rq-row rq-po" data-po="{{ $o['t']->id }}">
                        <div style="flex:1;"><b>{{ $o['t']->ref_no }}</b> · {{ $o['s']->name }}<div class="rq-small rq-muted">{{ $m($o['t']->final_total) }} {{ $cur }} · {{ __('rfq.st_po_'.$o['t']->status) }}</div></div>
                        <a href="{{ url('purchase-order') }}" class="rq-btn sm">{{ __('rfq.open_orders') }}</a>
                        <a href="{{ url('download-purchase-order/'.$o['t']->id.'/pdf') }}" target="_blank" class="rq-btn sm"><i class="fas fa-file-pdf"></i> PDF</a>
                    </div>
                @endforeach
            @else
                @foreach ($plan['blocks'] as $b)
                    @php
                        $isLine = ! $b['answer']->isOffer() && $b['line'];
                        $what = $isLine ? 'line' : 'answer';
                        $wid = $isLine ? $b['line']->id : $b['answer']->id;
                        $unitName = $isLine ? $b['line']->unit_name : ($b['answer']->offered_unit ?: optional($b['line'])->unit_name);
                    @endphp
                    <div class="rq-note amber rq-block" data-what="{{ $what }}" data-id="{{ $wid }}">
                        <b>{{ $b['name'] }}</b> ({{ $b['supplier']->name }}) — {{ __('rfq.needs_product') }}
                        @if ($unitName)<div class="rq-small">{{ __('rfq.priced_per', ['unit' => $unitName, 'price' => $m($b['answer']->unit_price)]) }}</div>@endif
                        <div style="display:flex;flex-wrap:wrap;gap:8px;margin-top:8px;align-items:flex-start;">
                            <div class="rq-search" style="flex:1;min-width:220px;"><input class="rq-in rq-link-find" placeholder="{{ __('rfq.link_find_ph') }}"><div class="rq-drop"></div></div>
                            @if ($add_product)
                                <button type="button" class="rq-btn rq-link-new" data-name="{{ $b['name'] }}" data-unit="{{ $unitName }}" data-cost="{{ (float) $b['answer']->unit_price }}"><i class="fas fa-plus"></i> {{ __('rfq.link_new') }}</button>
                            @else
                                <span class="rq-small">{{ __('rfq.link_new_ask') }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
                @foreach ($plan['groups'] as $g)
                    <div class="rq-row rq-group" style="display:block;" data-sid="{{ $g['supplier']->id }}">
                        <b>{{ $g['supplier']->name }}</b> @if (! $g['supplier']->contact_id && ! \App\Utils\PriceRequests::contactByPhone($pr->business_id, $g['supplier']->phone))<span class="rq-pill new">{{ __('rfq.becomes_contact') }}</span>@endif
                        <span style="float:right;font-weight:700;">{{ $m($g['total']) }} {{ $cur }}</span>
                        <div class="rq-small rq-muted" style="clear:both;">
                            @foreach ($g['items'] as $it){{ $it['name'] }} — {{ $q($it['qty']) }} × {{ $m($it['price']) }}@if (! $loop->last) · @endif @endforeach
                        </div>
                    </div>
                @endforeach
                @if ($plan['groups'] && $can_make && ! $plan['blocks'])
                    <form method="POST" action="{{ url('price-requests/'.$pr->id.'/order') }}" style="margin-top:12px;" onsubmit="return confirm({{ $J(trans_choice('rfq.order_confirm', count($plan['groups']), ['n' => count($plan['groups'])])) }});">@csrf
                        <button class="rq-btn ok" id="rq_order"><i class="fas fa-shopping-cart"></i> {{ trans_choice('rfq.make_orders', count($plan['groups']), ['n' => count($plan['groups'])]) }}</button>
                        <div class="rq-hint">{{ __('rfq.make_orders_hint') }}</div>
                    </form>
                @endif
            @endif
        </div>
    @endif

    @if ($can_make && in_array($st, ['draft', 'waiting', 'open', 'closed'], true))
        <form method="POST" action="{{ url('price-requests/'.$pr->id.'/cancel') }}" style="text-align:right;" onsubmit="return confirm({{ $J(__('rfq.cancel_confirm')) }});">@csrf
            <button class="rq-btn sm bad" id="rq_cancel">{{ __('rfq.cancel') }}</button></form>
    @endif
</section>
<style>
.rq-cmp td.best { background: #ecfdf3; }
.rq-cmp td.sub { background: #fffcf5; }
.rq-cmp td.rq-on { box-shadow: inset 0 0 0 2px #1570ef; }
.rq-cmp th:first-child, .rq-cmp td:first-child { position: sticky; left: 0; background: #fff; z-index: 1; box-shadow: 1px 0 0 #eaecf0; }
.rq-cmp thead th:first-child { background: #f9fafb; }
.rq-cmp tfoot td:first-child { background: #f9fafb; }
</style>
@endsection

@section('javascript')
<script>
(function () {
    var T = {!! $J(['copied' => __('rfq.copied'), 'copy_fail' => __('rfq.copy_fail'), 'linked' => __('rfq.linked_js'), 'none_found' => __('rfq.f_none_found'), 'per' => __('rfq.link_per')]) !!};
    var csrf = document.querySelector('meta[name="csrf-token"]') ? document.querySelector('meta[name="csrf-token"]').content : '{{ csrf_token() }}';
    function esc(s) { return String(s == null ? '' : s).replace(/[&<>"']/g, function (c) { return {'&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'}[c]; }); }
    function post(url, data) {
        var fd = new FormData(); fd.append('_token', csrf);
        Object.keys(data || {}).forEach(function (k) { fd.append(k, data[k]); });
        return fetch(url, {method: 'POST', body: fd, headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'}).then(function (r) { return r.json(); });
    }
    function toast(ok, t) { if (window.toastr) { ok ? toastr.success(t) : toastr.error(t); } else { alert(t); } }

    // copy the supplier's message with their link (and stamp it as sent)
    document.querySelectorAll('.rq-copy').forEach(function (b) {
        b.addEventListener('click', function () {
            post(b.dataset.url, {remind: b.dataset.remind}).then(function (r) {
                var text = r && r.text ? r.text : b.dataset.link;
                var done = function () { toast(true, T.copied); };
                if (navigator.clipboard && window.isSecureContext) {
                    navigator.clipboard.writeText(text).then(done, function () { window.prompt(T.copy_fail, b.dataset.link); });
                } else {
                    var ta = document.createElement('textarea'); ta.value = text; document.body.appendChild(ta); ta.select();
                    try { document.execCommand('copy'); done(); } catch (e) { window.prompt(T.copy_fail, b.dataset.link); }
                    ta.remove();
                }
            });
        });
    });
    // after WhatsApp opens in another tab, show the new state here
    document.querySelectorAll('.rq-send-wa').forEach(function (a) { a.addEventListener('click', function () { setTimeout(function () { location.reload(); }, 1500); }); });

    // choosing: highlight, best prices, all from one supplier
    var form = document.getElementById('rq_choose_form');
    function mark() {
        document.querySelectorAll('.rq-cmp td.rq-cell').forEach(function (td) {
            var r = td.querySelector('.rq-pick'); td.classList.toggle('rq-on', !!(r && r.checked));
        });
    }
    if (form) {
        form.addEventListener('change', mark);
        var best = document.getElementById('rq_pick_best');
        best && best.addEventListener('click', function () {
            document.querySelectorAll('.rq-cmp-row').forEach(function (tr) {
                var min = null;
                tr.querySelectorAll('td.rq-cell[data-exact="1"]').forEach(function (td) { if (min === null || +td.dataset.price < +min.dataset.price) { min = td; } });
                if (min) { min.querySelector('.rq-pick').checked = true; }
            });
            mark();
        });
        // nothing chosen yet: start from the best prices (the buyer changes what they want, then saves)
        if (best && !form.querySelector('.rq-pick:checked') && !form.querySelector('.rq-extra:checked')) { best.click(); }
        mark();
        document.querySelectorAll('.rq-all-from').forEach(function (b) {
            b.addEventListener('click', function () {
                document.querySelectorAll('.rq-cmp-row').forEach(function (tr) {
                    var td = tr.querySelector('td.rq-cell[data-sid="' + b.dataset.sid + '"]');
                    if (td) { td.querySelector('.rq-pick').checked = true; } else { var n = tr.querySelector('.rq-pick-none'); n && (n.checked = true); }
                });
                mark();
            });
        });
    }

    // a product for things not in the system: pick one, or add it (the "Add a product" flow, prefilled)
    var linkUrl = '{{ url('price-requests/'.$pr->id.'/link') }}';
    function linkTo(block, vid, unit) {
        post(linkUrl, {what: block.dataset.what, id: block.dataset.id, variation_id: vid, sub_unit_id: unit || ''}).then(function (r) {
            if (r && r.ok) { toast(true, T.linked.replace(':name', r.name)); location.hash = 'orders'; location.reload(); }
            else { toast(false, (r && r.errors || []).join(' ')); }
        });
    }
    document.querySelectorAll('.rq-block').forEach(function (block) {
        var input = block.querySelector('.rq-link-find'), drop = block.querySelector('.rq-drop'), timer = null;
        input.addEventListener('input', function () {
            clearTimeout(timer);
            var q = input.value.trim();
            if (q.length < 2) { drop.style.display = 'none'; return; }
            timer = setTimeout(function () {
                fetch('{{ url('price-requests/find/products') }}?q=' + encodeURIComponent(q) + '&location_id={{ (int) $pr->location_id }}', {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.json(); }).then(function (rows) {
                        drop.innerHTML = rows.length ? '' : '<a href="#" onclick="return false;">' + esc(T.none_found) + '</a>';
                        // one row per unit the product is bought in: the supplier's price must be for that unit
                        rows.forEach(function (r) {
                            (r.units && r.units.length ? r.units : [{id: r.unit_id, name: ''}]).forEach(function (u) {
                                var a = document.createElement('a'); a.href = '#';
                                a.innerHTML = '<b>' + esc(r.name) + '</b>' + (u.name ? ' — ' + esc(T.per.replace(':unit', u.name)) : '') + '<div class="s">' + esc(r.sku || '') + '</div>';
                                a.onclick = function (e) { e.preventDefault(); drop.style.display = 'none'; linkTo(block, r.vid, u.id); };
                                drop.appendChild(a);
                            });
                        });
                        drop.style.display = 'block';
                    });
            }, 220);
        });
        var nb = block.querySelector('.rq-link-new');
        nb && nb.addEventListener('click', function () {
            if (!window.piAddProduct) { return; }
            window.piAddProduct('', {name: nb.dataset.name, unit: nb.dataset.unit, cost: nb.dataset.cost, done: function (r) { if (r && r.variation_id) { linkTo(block, r.variation_id); } }});
        });
    });

    // add a supplier from Contacts (fills the small form)
    var sf = document.getElementById('rq_sfind');
    if (sf) {
        var sd = document.getElementById('rq_sfind_drop'), st = null;
        sf.addEventListener('input', function () {
            clearTimeout(st);
            var q = sf.value.trim();
            if (q.length < 2) { sd.style.display = 'none'; return; }
            st = setTimeout(function () {
                fetch('{{ url('price-requests/find/suppliers') }}?q=' + encodeURIComponent(q), {headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'}, credentials: 'same-origin'})
                    .then(function (r) { return r.json(); }).then(function (rows) {
                        sd.innerHTML = '';
                        rows.forEach(function (r) {
                            var a = document.createElement('a'); a.href = '#'; a.innerHTML = '<b>' + esc(r.name) + '</b><div class="s">' + esc(r.phone || '') + '</div>';
                            a.onclick = function (e) {
                                e.preventDefault(); sd.style.display = 'none'; sf.value = '';
                                document.getElementById('rq_as_cid').value = r.id; document.getElementById('rq_as_name').value = r.name;
                                document.getElementById('rq_as_phone').value = r.phone || ''; document.getElementById('rq_as_email').value = r.email || '';
                            };
                            sd.appendChild(a);
                        });
                        sd.style.display = rows.length ? 'block' : 'none';
                    });
            }, 220);
        });
        document.getElementById('rq_as_name').addEventListener('input', function () { document.getElementById('rq_as_cid').value = ''; });
    }
})();
</script>
@endsection
