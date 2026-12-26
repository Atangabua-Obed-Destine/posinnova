@extends('layouts.app')
@section('title', __('opcost.title') . ' · ' . $b->procedure_name)

@section('content')
@include('theatre.partials.style')
@php
    $C = \App\Utils\TheatreCosts::class;
    $W = \App\Utils\WardStock::class;
    $plan = $C::mayPlan() && $open;
    $tick = $C::mayTick() && $open;
    $name = fn ($u) => trim((string) optional($u)->user_full_name) ?: '—';
    $t = fn ($x) => $x->format($x->isToday() ? 'H:i' : 'd/m/Y H:i');
    $pd = optional($b->patient)->patientDetails;
    $n = count($kit['rows']);
    $old = $e && (int) $e->procedure_id !== (int) $b->procedure_id;
    $num = fn ($x) => (new \App\Utils\Util())->num_f($x);
@endphp
<style>
    .oc-line { display: flex; gap: 10px; align-items: center; border-top: 1px solid #eef2f6; padding: 9px 0; } .oc-line .m { flex: 1 1 auto; min-width: 0; overflow-wrap: anywhere; } .oc-line .m small { display: block; color: #4b5563; font-size: 13px; } .oc-line .x { flex: none; text-align: right; white-space: nowrap; } .oc-line .btn { min-height: 40px; }
    .oc-sum { font-size: 16px; font-weight: 700; } .oc-big { font-size: 24px; font-weight: 800; line-height: 1.2; } .oc-acts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; } .oc-acts .btn { min-height: 42px; display: inline-flex; align-items: center; gap: 7px; white-space: normal; }
    .oc-bar { height: 10px; border-radius: 6px; background: #e2e8f0; overflow: hidden; margin: 8px 0; } .oc-bar i { display: block; height: 100%; background: #15803d; }
    .oc-other { display: flex; gap: 8px; margin-bottom: 8px; } .oc-other .a { flex: 1 1 auto; min-width: 0; } .oc-other .b { flex: 0 0 130px; } .oc-fig { background: #f8fafc; border: 1px solid #e5e7eb; border-radius: 10px; padding: 10px 14px; margin: 4px 0 14px; }
    .oc-use td { vertical-align: middle !important; } .oc-use input { width: 90px; min-height: 40px; }
    @media (max-width: 600px) { .oc-line { flex-wrap: wrap; } .oc-line .m { flex-basis: 60%; } .oc-acts .btn { flex: 1 1 100%; justify-content: center; } .oc-use tr { display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; border-top: 1px solid #e5e7eb; padding: 9px 0; } .oc-use td { border: 0 !important; padding: 0 !important; } .oc-use td:first-child { flex-basis: 100%; } }
</style>
<section class="content th-page" id="oc_show">
    <div class="th-card">
        <div class="th-bar" style="margin-bottom:6px">
            @if (\App\Utils\TheatreSafety::maySee())<a href="{{ url('theatre/' . $b->id) }}" class="btn btn-default btn-sm"><i class="fas fa-arrow-left" aria-hidden="true"></i> @lang('opcost.back_op')</a>@endif
            @if ($cash || \App\Utils\TheatreSafety::mayPlan())<a href="{{ url('theatre/money') }}" class="btn btn-default btn-sm">@lang('opcost.back_list')</a>@endif
            @if ($cash && auth()->user()->can('patient.view_bill'))<a href="{{ url('clinic/accounts/' . $b->contact_id) }}" class="btn btn-default btn-sm push">@lang('opcost.bill_pay')</a>@endif
        </div>
        <div class="th-big">{{ optional($b->patient)->name }} <span class="th-sub">{{ optional($pd)->file_number }}</span></div>
        <div class="th-op" style="margin-top:4px">{{ $b->procedure_name }}{{ $b->side && $b->side !== 'none' ? ', ' . mb_strtolower(__('theatre.side_' . $b->side)) : '' }} <span class="th-sub">{{ collect([$b->scheduled_at->copy()->locale(app()->getLocale())->isoFormat('ddd D MMM YYYY, HH:mm'), optional(optional($b->admission)->ward)->name, $b->ref_no])->filter()->implode(' · ') }}</span>
            @if ($b->status !== 'scheduled')<span class="th-tag {{ ['in_progress' => 'run', 'completed' => 'ok'][$b->status] ?? '' }}">{{ __('lang_v1.theatre_status_' . $b->status) }}</span>@endif</div>
    </div>

    <div class="row">
        <div class="col-md-5 col-md-push-7">
            {{-- the deposit --}}
            <div class="th-card {{ in_array($d['state'], ['part', 'nothing'], true) && $open ? 'now' : '' }}" id="oc_deposit">
                <h3><i class="fas fa-hand-holding-usd" aria-hidden="true"></i> @lang('opcost.deposit')</h3>
                @if ($d['asked'] > 0)
                    <div class="oc-big {{ $d['left'] > 0 ? 'mc-amber' : 'mc-green' }}" style="margin-top:8px" id="oc_given">{{ $C::money($d['given']) }} <span class="th-sub">/ {{ $C::money($d['asked']) }}</span></div>
                    <div class="oc-bar" aria-hidden="true"><i style="width:{{ min(100, round($d['given'] / $d['asked'] * 100)) }}%"></i></div>
                    <p>{{ $d['state'] === 'ok' ? __('opcost.deposit_ok') : ($d['state'] === 'agreed' ? __('opcost.deposit_agreed') : ($open ? __('opcost.deposit_part', ['left' => $C::money($d['left'])]) : '')) }}</p>
                @else
                    <p class="mc-mute">@lang('opcost.deposit_none') @if ($open)@lang('opcost.deposit_none_h')@endif</p>
                @endif
                @if ($d['held'] > 0)<p class="{{ $open ? '' : 'mc-amber' }}" id="oc_held"><b>{{ __($open ? 'opcost.held' : 'opcost.held_over', ['amount' => $C::money($d['held'])]) }}</b></p>@endif
                @if ($d['stay'] && $open)<p class="mc-mute">@lang('opcost.on_stay') @if (auth()->user()->can('admission.view'))<a href="{{ url('admissions/' . $d['stay']->id) }}#adm_bill">@lang('opcost.see_stay')</a>@endif</p>@endif
                @foreach ($b->money as $m)
                    <div class="oc-line"><div class="m"><b>{{ __('opcost.m_' . $m->kind, ['ref' => $m->ref]) }}</b><small>{{ collect([$t($m->created_at), in_array($m->kind, ['deposit', 'refund'], true) ? ($methods[$m->method] ?? $m->method) : null, $name($m->by), in_array($m->kind, ['deposit', 'refund'], true) ? $m->ref : null, $m->note])->filter()->implode(' · ') }}</small></div>
                        <div class="x"><b>{{ $m->kind === 'deposit' ? '' : '-' }}{{ $C::money($m->amount) }}</b>@if (in_array($m->kind, ['deposit', 'refund'], true))<br><a href="{{ url('theatre/' . $b->id . '/costs/paper/receipt?m=' . $m->id) }}" target="_blank" rel="noopener">@lang('opcost.receipt')</a>@endif</div></div>
                @endforeach
                @if ($cash)
                    <div class="oc-acts">
                        @if ($open)<button type="button" class="btn btn-success" data-th-open="oc_receive"><i class="fas fa-plus" aria-hidden="true"></i> @lang('opcost.receive')</button>@endif
                        @if ($d['held'] > 0)<button type="button" class="btn btn-default" data-th-open="oc_refund">@lang('opcost.give_back')</button>@endif
                    </div>
                @endif
            </div>

            {{-- its bills --}}
            @if ($invoices->isNotEmpty())
                <div class="th-card" id="oc_bills"><h3><i class="fas fa-file-invoice" aria-hidden="true"></i> @lang('opcost.bill')</h3>
                    @foreach ($invoices as $i)<div class="oc-line"><div class="m"><b>{{ $i->invoice_no }}</b><small>{{ (int) $i->id === (int) $b->fee_transaction_id ? $b->procedure_name : __('opcost.used') }}</small></div>
                        <div class="x"><b>{{ $C::money($i->final_total) }}</b><br><span class="{{ $i->due > 0.004 ? 'mc-amber' : 'mc-green' }}">{{ $i->due > 0.004 ? __('opcost.bill_due', ['due' => $C::money($i->due)]) : __('opcost.bill_paid') }}</span></div></div>@endforeach
                </div>
            @endif
            @if ($b->status === 'completed' && \App\Utils\StaffShares::on($b->business_id) && \App\Utils\StaffShares::mayManage())@include('theatre.shares.of_op')@endif
        </div>

        <div class="col-md-7 col-md-pull-5">
            {{-- the kit --}}
            <div class="th-card" id="oc_kit">
                <h3><i class="fas fa-briefcase-medical" aria-hidden="true"></i> @lang('opcost.kit') <span class="th-tag">{{ __('opcost.mode_' . $kit['mode']) }}</span>
                    @if ($n && $kit['mode'] === 'family')<span class="go"><a href="{{ url('theatre/' . $b->id . '/costs/paper/list') }}" target="_blank" rel="noopener" class="btn btn-default btn-sm"><i class="fas fa-print" aria-hidden="true"></i> @lang('opcost.kit_print')</a></span>@endif</h3>
                <p class="mc-mute">{{ __('opcost.mode_' . $kit['mode'] . '_h') }}</p>
                @if (! $n)<p>@lang('opcost.kit_none')</p>@endif
                @foreach ($kit['rows'] as $r)
                    @php $l = $r['line']; @endphp
                    <div class="oc-line" data-line="{{ $l->id }}">
                        <div class="m"><b>{{ $W::qty($l->qty) }} × {{ $l->name }}</b>
                            <small>{{ collect([$r['total'] !== null ? $C::money($r['total']) : null, ! $r['sold'] ? __('opcost.not_sold') : ($r['stock'] === null || $kit['mode'] !== 'family' ? null : ($r['stock'] > 0 ? __('opcost.in_stock', ['n' => $W::qty($r['stock'])]) : __('opcost.no_stock')))])->filter()->implode(' · ') }}</small></div>
                        @if ($kit['mode'] === 'family')
                            <div class="x">
                                @if ($r['state'] === 'here')<span class="mc-green" title="{{ __('opcost.here_by', ['name' => $name($l->gotBy)]) }}"><i class="fas fa-check" aria-hidden="true"></i> @lang('opcost.here')</span>
                                    @if ($tick)<button type="button" class="btn btn-default btn-sm" data-th-post="{{ url('theatre/' . $b->id . '/kit/here/' . $l->id . '?no=1') }}" aria-label="@lang('opcost.mark_not'): {{ $l->name }}" title="@lang('opcost.mark_not')"><i class="fas fa-undo" aria-hidden="true"></i></button>@endif
                                @else
                                    @if ($r['state'] === 'bought')<span class="mc-green">@lang('opcost.bought')</span>@elseif ($open)<span class="mc-amber">@lang('opcost.missing')</span>@endif
                                    @if ($tick)<button type="button" class="btn btn-default btn-sm oc-here" data-th-post="{{ url('theatre/' . $b->id . '/kit/here/' . $l->id) }}" aria-label="@lang('opcost.mark_here'): {{ $l->name }}"><i class="fas fa-check" aria-hidden="true"></i> @lang('opcost.mark_here')</button>@endif
                                @endif
                            </div>
                        @endif
                    </div>
                @endforeach
                @if ($n)
                    <p class="oc-sum" style="border-top:1px solid #e5e7eb;padding-top:9px">{{ __('opcost.kit_price', ['total' => $C::money($kit['total'])]) }}@if ($kit['unknown']) <span class="th-sub">+ {{ trans_choice('opcost.kit_price_unknown', $kit['unknown'], ['n' => $kit['unknown']]) }}</span>@endif</p>
                    @if ($kit['mode'] === 'family' && $open)<p class="{{ $kit['missing'] ? 'mc-amber' : 'mc-green' }}" style="font-weight:600" id="oc_kit_state">{{ $kit['missing'] ? trans_choice('opcost.kit_missing', count($kit['missing']), ['n' => count($kit['missing'])]) : __('opcost.kit_ok') }}</p>@endif
                @endif
                <div class="oc-acts">
                    @if ($tick && $kit['mode'] === 'family' && $kit['rows'] && collect($kit['rows'])->contains(fn ($r) => $r['state'] !== 'here'))<button type="button" class="btn btn-success" id="oc_all_here" data-th-post="{{ url('theatre/' . $b->id . '/kit/here') }}"><i class="fas fa-check-double" aria-hidden="true"></i> @lang('opcost.kit_all_here')</button>@endif
                    @if ($plan)<button type="button" class="btn btn-default" data-th-show="oc_kit_form">{{ __($n ? 'opcost.kit_change' : 'opcost.kit_write') }}</button>@endif
                </div>
                @if ($plan)
                    <form class="th-form" id="oc_kit_form" data-url="{{ url('theatre/' . $b->id . '/kit') }}" style="display:none;margin-top:14px;border-top:1px solid #e5e7eb;padding-top:14px" autocomplete="off">
                        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                        <b>@lang('opcost.mode')</b>
                        <div class="mc-ch" style="margin:6px 0 14px">@foreach ($C::MODES as $k)<label><input type="radio" name="kit_mode" value="{{ $k }}" {{ $kit['mode'] === $k ? 'checked' : '' }}>{{ __('opcost.mode_' . $k) }}</label>@endforeach</div>
                        @include('theatre.costs.editor', ['rows' => collect($kit['rows'])->map(fn ($r) => ['v' => $r['line']->variation_id, 'name' => $r['line']->name, 'qty' => $W::qty($r['line']->qty), 'price' => $r['sold'] || ! $r['price'] ? '' : $num($r['price']), 'words' => $r['sold'] && $r['price'] ? $C::money($r['price']) : ''])->all()])
                        <button type="submit" class="btn btn-success th-save" style="margin-top:12px;min-height:42px">@lang('messages.save')</button>
                    </form>
                @endif
            </div>

            {{-- the estimate --}}
            <div class="th-card" id="oc_estimate">
                <h3><i class="fas fa-calculator" aria-hidden="true"></i> @lang('opcost.estimate')</h3>
                @if ($e)
                    @if ($old)<p class="mc-red" style="font-weight:600">@lang('opcost.estimate_old')</p>@endif
                    @foreach ($e->lines as $l)<div class="oc-line"><div class="m">{{ $C::lineName($l) }}</div><div class="x">{{ $C::money($l['amount']) }}</div></div>@endforeach
                    <div class="oc-line oc-sum"><div class="m">@lang('opcost.total')</div><div class="x" id="oc_total">{{ $C::money($e->total) }}</div></div>
                    @if ($e->insurer_total > 0)
                        <div class="oc-line"><div class="m">@lang('opcost.insurer_part')<small>{{ $e->insurer }}</small></div><div class="x">-{{ $C::money($e->insurer_total) }}</div></div>
                        <div class="oc-line oc-sum"><div class="m">@lang('opcost.family_pays')</div><div class="x">{{ $C::money($e->total - $e->insurer_total) }}</div></div>
                    @endif
                    @if ($e->kit_total > 0)<div class="oc-line"><div class="m">@lang('opcost.kit_to_buy')</div><div class="x">{{ $C::money($e->kit_total) }}</div></div>@endif
                    <div class="oc-line"><div class="m">@lang('opcost.deposit_before')</div><div class="x"><b>{{ $C::money($e->deposit) }}</b></div></div>
                    @if ($e->note)<p style="white-space:pre-line">{{ $e->note }}</p>@endif
                    <p class="mc-mute">{{ __('opcost.estimate_by', ['name' => $name($e->by), 'date' => $e->created_at->format('d/m/Y H:i')]) }} · {{ $e->ref_no }}</p>
                @else
                    <p class="mc-mute">@lang('opcost.estimate_none') @if ($open)@lang('opcost.estimate_h')@endif</p>
                @endif
                <div class="oc-acts">
                    @if ($e)<a href="{{ url('theatre/' . $b->id . '/costs/paper/estimate') }}" target="_blank" rel="noopener" class="btn btn-default"><i class="fas fa-print" aria-hidden="true"></i> @lang('opcost.estimate_print')</a>
                        @if ($wa && ! $old)<a href="{{ $wa }}" target="_blank" rel="noopener" class="btn btn-default" id="oc_wa"><i class="fab fa-whatsapp" aria-hidden="true" style="color:#15803d"></i> @lang('opcost.estimate_wa')</a>@endif @endif
                    @if ($plan)<button type="button" class="btn {{ $e && ! $old ? 'btn-default' : 'btn-primary' }}" data-th-show="oc_est_form">{{ __($e ? 'opcost.estimate_again' : 'opcost.estimate_do') }}</button>@endif
                </div>
                @if ($plan)
                    <form class="th-form" id="oc_est_form" data-url="{{ url('theatre/' . $b->id . '/estimate') }}" data-preview="{{ url('theatre/' . $b->id . '/estimate/preview') }}" style="display:none;margin-top:14px;border-top:1px solid #e5e7eb;padding-top:14px" autocomplete="off">
                        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                        <p class="mc-mute" style="margin:0 0 10px">@if ((float) $b->total_fee > 0){{ __('opcost.l_operation', ['op' => $b->procedure_name]) }}: <b>{{ $C::money($b->fee) }}</b>@if ((float) $b->anaesthesia_fee > 0) · @lang('opcost.l_anaesthesia'): <b>{{ $C::money($b->anaesthesia_fee) }}</b>@endif · @lang('opcost.estimate_fees')@else @lang('opcost.estimate_nofee')@endif
                            @if ($kit['mode'] === 'included')<br>@lang('opcost.kit_in_price')@endif</p>
                        <div class="row" data-f="nights">
                            <div class="col-xs-5 col-sm-4"><div class="form-group"><label for="oe_n">@lang('opcost.nights')</label><input type="text" inputmode="numeric" name="nights" id="oe_n" class="form-control" maxlength="3" value="{{ $start['nights'] ?: '' }}"></div></div>
                            <div class="col-xs-7 col-sm-8"><div class="form-group"><label for="oe_w">@lang('opcost.ward')</label><select name="ward_id" id="oe_w" class="form-control"><option value=""></option>@foreach ($wards as $w)<option value="{{ $w->id }}" {{ (int) $start['ward_id'] === (int) $w->id ? 'selected' : '' }}>{{ __('opcost.ward_rate', ['ward' => $w->name, 'rate' => $C::money($w->daily_rate)]) }}</option>@endforeach</select></div></div>
                            <div class="col-xs-12"><div class="err" role="alert"></div></div>
                        </div>
                        <div class="form-group" data-f="other"><label>@lang('opcost.others')</label><div id="oe_others">
                            @foreach (array_merge($start['other'], [['label' => '', 'amount' => '']]) as $o)<div class="oc-other"><input type="text" name="other[label][]" class="form-control a" maxlength="150" value="{{ $o['label'] }}" placeholder="@lang('opcost.other_ph')" aria-label="@lang('opcost.others')"><input type="text" inputmode="decimal" name="other[amount][]" class="form-control b" maxlength="14" value="{{ $o['amount'] !== '' ? $num($o['amount']) : '' }}" placeholder="@lang('opcost.amount')" aria-label="@lang('opcost.amount')"></div>@endforeach
                        </div><button type="button" class="btn btn-default btn-sm" id="oe_add"><i class="fas fa-plus" aria-hidden="true"></i> @lang('opcost.add_other')</button><div class="err" role="alert"></div></div>
                        <div class="oc-fig" aria-live="polite"><div class="oc-line" style="border:0;padding:2px 0"><div class="m">@lang('opcost.total')</div><div class="x oc-sum" id="oe_total">…</div></div><div id="oe_ins" class="mc-mute"></div><div class="oc-line" id="oe_pat_row" style="border:0;padding:2px 0;display:none"><div class="m">@lang('opcost.family_pays')</div><div class="x oc-sum" id="oe_pat"></div></div></div>
                        <div class="form-group" data-f="deposit"><label for="oe_d">@lang('opcost.deposit_ask')</label><input type="text" inputmode="decimal" name="deposit" id="oe_d" class="form-control" maxlength="14" style="max-width:220px" value="{{ $start['deposit'] !== null ? $num($start['deposit']) : '' }}"><input type="hidden" name="deposit_auto" id="oe_auto" value="{{ $start['deposit'] !== null ? '' : 1 }}"><button type="button" class="btn btn-link btn-sm" id="oe_usual" style="padding-left:0;display:none"></button><div class="err" role="alert"></div></div>
                        <div class="form-group"><label for="oe_note">@lang('opcost.note')</label><textarea name="note" id="oe_note" class="form-control" rows="2" maxlength="500">{{ $start['note'] }}</textarea></div>
                        <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
                    </form>
                @endif
            </div>

            {{-- used in theatre --}}
            @if ($used->isNotEmpty() || $C::takesUse($b))
                <div class="th-card {{ $C::nothingUsed($b) ? 'now' : '' }}" id="oc_used">
                    <h3><i class="fas fa-box-open" aria-hidden="true"></i> @lang('opcost.used')</h3>
                    @if ($cupboard)<p class="mc-mute">{{ __('opcost.used_h', ['ward' => $cupboard->name]) }}</p>@endif
                    @if ($C::nothingUsed($b))<p class="mc-amber" style="font-weight:600">{{ __($kit['mode'] === 'included' ? 'opcost.used_missing_i' : 'opcost.used_missing') }}</p>@elseif ($used->isEmpty())<p>@lang('opcost.used_none')</p>@endif
                    @foreach ($used->groupBy(fn ($m) => $m->token ?: 'm' . $m->id) as $g)
                        <div style="border-top:1px solid #eef2f6;padding:9px 0"><div style="display:flex;gap:8px;align-items:center"><span class="th-sub" style="flex:1 1 auto">{{ __('theatre.by_at', ['name' => $name($g->first()->doneBy), 'time' => $t($g->first()->done_at)]) }}</span>
                            @if ($W::mayVoid($g->first()))<button type="button" class="btn btn-default btn-sm" style="min-height:36px" data-th-open="oc_x{{ $g->first()->id }}">@lang('opcost.cross')</button>@endif</div>
                            @foreach ($g as $m)<div style="display:flex;gap:10px"><span style="flex:1 1 auto"><b>{{ $W::qty($m->units) }}</b> × {{ $W::name($m->variation) }}</span><span class="{{ $m->reason === 'bill' ? '' : 'mc-mute' }}">{{ $m->reason === 'bill' ? $C::money($m->units * $m->unit_price) : __('opcost.how_' . $m->reason) }}</span></div>@endforeach</div>
                    @endforeach
                    @if ($used->where('reason', 'bill')->isNotEmpty())<p class="oc-sum" style="border-top:1px solid #e5e7eb;padding-top:8px">@lang('opcost.used_total'): {{ $C::money($used->where('reason', 'bill')->sum(fn ($m) => $m->units * $m->unit_price)) }}</p>@endif
                    @if ($C::mayUse() && $C::takesUse($b))
                        @if (! $cupboard)<p>@lang('opcost.no_cupboard') @if ($C::mayManage())<a href="{{ url('theatre/money') }}#habits">@lang('opcost.choose_cupboard')</a>@endif</p>
                        @elseif (! $shelf)<p>@lang('opcost.used_empty') <a href="{{ url('ward-stock?ward=' . $cupboard->id) }}">@lang('opcost.used_to_cupboard')</a></p>
                        @else<div class="oc-acts"><button type="button" class="btn {{ $used->isEmpty() ? 'btn-primary' : 'btn-default' }}" data-th-open="oc_use"><i class="fas fa-pen" aria-hidden="true"></i> {{ __($used->isEmpty() ? 'opcost.used_write' : 'opcost.used_more') }}</button></div>@endif
                    @endif
                </div>
            @endif
        </div>
    </div>
</section>

@if ($cash && ($open || $d['held'] > 0))
    @foreach (array_filter(['receive' => $open, 'refund' => $d['held'] > 0]) as $w => $x)
        <div class="modal fade th-win mc-win" id="oc_{{ $w }}" tabindex="-1" role="dialog" aria-labelledby="oc_{{ $w }}_t"><div class="modal-dialog" role="document">
            <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . ($w === 'receive' ? '/deposit' : '/give-back')) }}"><input type="hidden" name="token" value="{{ \Illuminate\Support\Str::random(20) }}">
                <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="oc_{{ $w }}_t">{{ __($w === 'receive' ? 'opcost.receive' : 'opcost.give_back_t') }}</h4></div>
                <div class="modal-body">@include('theatre.partials.who')
                    @if ($w === 'receive')<p class="mc-mute">{{ __($d['stay'] ? 'opcost.receive_stay_h' : 'opcost.receive_h') }}</p>@endif
                    @if (! $register)<div class="alert alert-warning" style="padding:10px 14px">@lang('opcost.register_closed')</div>@endif
                    <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                    <div class="form-group" data-f="amount"><label for="oc_{{ $w }}_a">@lang('opcost.amount')</label><input type="text" inputmode="decimal" name="amount" id="oc_{{ $w }}_a" class="form-control input-lg" maxlength="14" value="{{ $w === 'receive' ? ($d['left'] > 0 ? $num($d['left']) : '') : $num($d['held']) }}"><div class="err" role="alert"></div></div>
                    <div class="form-group" data-f="method"><label for="oc_{{ $w }}_m">@lang('opcost.method')</label><select name="method" id="oc_{{ $w }}_m" class="form-control">@foreach ($methods as $k => $v)<option value="{{ $k }}" {{ $k === 'cash' ? 'selected' : '' }}>{{ $v }}</option>@endforeach</select><div class="err" role="alert"></div></div>
                    @if ($w === 'receive')<div class="form-group"><label for="oc_{{ $w }}_r">@lang('opcost.reference')</label><input type="text" name="transaction_no" id="oc_{{ $w }}_r" class="form-control" maxlength="100" placeholder="@lang('opcost.reference_ph')"></div>@endif
                    <div class="form-group" style="margin:0"><label for="oc_{{ $w }}_n">@lang('opcost.note_short')</label><input type="text" name="note" id="oc_{{ $w }}_n" class="form-control" maxlength="150"></div></div>
                <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn {{ $w === 'receive' ? 'btn-success' : 'btn-danger' }} th-save">{{ __($w === 'receive' ? 'messages.save' : 'opcost.give_back') }}</button></div>
            </form></div></div>
    @endforeach
@endif

@if ($shelf)
    @php
        $done = $used->groupBy('variation_id')->map->sum('units');
        $line = function ($r) use ($C, $W, $kit, $done) {
            $left = max(0, $r['need'] - (float) ($done[$r['v']] ?? 0));
            $fill = $kit['mode'] !== 'family' && $left > 0 ? min($left, $r['usable']) : 0;
            $how = $kit['mode'] === 'included' || ! $r['bill'] ? 'free' : 'bill';

            return compact('r', 'fill', 'how');
        };
        $main = array_map($line, array_values(array_filter($shelf, fn ($r) => $r['need'] > 0)));
        $rest = array_map($line, array_values(array_filter($shelf, fn ($r) => $r['need'] <= 0)));
    @endphp
    <div class="modal fade th-win mc-win" id="oc_use" tabindex="-1" role="dialog" aria-labelledby="oc_use_t"><div class="modal-dialog modal-lg" role="document">
        <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/used') }}"><input type="hidden" name="token" value="{{ \Illuminate\Support\Str::random(20) }}">
            <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="oc_use_t">@lang('opcost.used_write')</h4></div>
            <div class="modal-body">@include('theatre.partials.who')
                <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
                @foreach (['main' => $main, 'rest' => $rest] as $part => $list)
                    @continue(! $list)
                    @if ($part === 'main')<b>@lang('opcost.used_kit')</b>@else<details {{ $main ? '' : 'open' }} style="margin-top:12px"><summary style="cursor:pointer;font-weight:600;color:#0e7490;padding:6px 0">{{ trans_choice('opcost.used_others', count($list), ['n' => count($list)]) }}</summary>@endif
                    <table class="table oc-use" style="margin:6px 0 0"><tbody>
                        @foreach ($list as ['r' => $r, 'fill' => $fill, 'how' => $how])
                            <tr><td><b>{{ $r['name'] }}</b><div class="mc-mute" style="font-size:13px">{{ __('opcost.used_have', ['n' => $W::qty($r['usable']) . ' ' . $r['unit']]) }}{{ $r['need'] > 0 ? ' · ' . __('opcost.used_need', ['n' => $W::qty($r['need'])]) : '' }}</div></td>
                                <td><input type="text" inputmode="decimal" name="item_{{ $r['v'] }}" class="form-control" maxlength="8" value="{{ $fill > 0 ? $W::qty($fill) : '' }}" aria-label="@lang('opcost.how_many'): {{ $r['name'] }}"></td>
                                <td>@if ($kit['mode'] === 'included')<input type="hidden" name="how_{{ $r['v'] }}" value="free"><span class="mc-mute">@lang('opcost.how_free')</span>@else<select name="how_{{ $r['v'] }}" class="form-control" style="min-height:40px" aria-label="{{ $r['name'] }}"><option value="bill" {{ $how === 'bill' ? 'selected' : '' }}>{{ __('opcost.how_bill', ['price' => $C::money($r['price'])]) }}</option><option value="lend">@lang('opcost.how_lend')</option>@if (! $r['bill'])<option value="free" {{ $how === 'free' ? 'selected' : '' }}>@lang('opcost.how_free')</option>@endif</select>@endif</td></tr>
                        @endforeach
                    </tbody></table>
                    @if ($part === 'rest')</details>@endif
                @endforeach
                <div class="form-group" style="margin-top:12px"><label for="ou_n">@lang('opcost.note_short')</label><input type="text" name="note" id="ou_n" class="form-control" maxlength="150"></div>
                @include('theatre.partials.ask')
            </div>
            <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
        </form></div></div>
@endif
@foreach ($used->groupBy(fn ($m) => $m->token ?: 'm' . $m->id) as $g)
    @if ($W::mayVoid($g->first()))
        <div class="modal fade th-win mc-win" id="oc_x{{ $g->first()->id }}" tabindex="-1" role="dialog" aria-label="@lang('opcost.cross_t')"><div class="modal-dialog" role="document">
            <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/used/' . $g->first()->id . '/cross') }}">
                <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title">@lang('opcost.cross_t')</h4></div>
                <div class="modal-body"><p>@lang('opcost.cross_h')</p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div><label for="ox_{{ $g->first()->id }}">@lang('opcost.cross_why')</label><input type="text" name="why" id="ox_{{ $g->first()->id }}" class="form-control" maxlength="250"></div>
                <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-danger th-save">@lang('opcost.cross')</button></div>
            </form></div></div>
    @endif
@endforeach
@include('theatre.partials.js')
@if ($plan)
<script>
// the figures of the estimate while it is written; the usual deposit is proposed until another is typed
(function () {
    var f = document.getElementById('oc_est_form'), dep = document.getElementById('oe_d'), us = document.getElementById('oe_usual'), auto = document.getElementById('oe_auto'), tot = document.getElementById('oe_total'), timer, seq = 0, usual = '', csrf = @json(csrf_token()), W = {!! json_encode(__('opcost.deposit_usual', ['amount' => '%a']), JSON_HEX_TAG) !!};
    function go() {
        tot.textContent = '…'; var n = ++seq, fd = new FormData(f); fd.append('_token', csrf);
        fetch(f.dataset.preview, { method: 'POST', body: fd, credentials: 'same-origin', headers: { 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' } }).then(function (r) { return r.json(); }).then(function (d) {
            if (n !== seq || !d.success) { return; }
            tot.textContent = d.total; document.getElementById('oe_ins').textContent = d.insurer || ''; document.getElementById('oe_pat').textContent = d.patient; document.getElementById('oe_pat_row').style.display = d.insurer ? '' : 'none';
            usual = d.usual > 0 ? d.usual_words : ''; if (auto.value) { dep.value = usual; }
            us.textContent = W.replace('%a', usual); us.style.display = usual && dep.value !== usual ? '' : 'none';
        }).catch(function () {});
    }
    f.addEventListener('input', function (e) { if (e.target === dep) { auto.value = ''; us.style.display = usual && dep.value !== usual ? '' : 'none'; return; } if (e.target.name === 'note') { return; } tot.textContent = '…'; clearTimeout(timer); timer = setTimeout(go, 350); });
    f.addEventListener('change', function (e) { if (e.target.id === 'oe_w') { go(); } });
    us.addEventListener('click', function () { dep.value = usual; auto.value = 1; us.style.display = 'none'; });
    document.getElementById('oe_add').addEventListener('click', function () { var b = document.getElementById('oe_others'), c = b.lastElementChild.cloneNode(true); [].forEach.call(c.querySelectorAll('input'), function (i) { i.value = ''; }); b.appendChild(c); c.querySelector('input').focus(); });
    document.addEventListener('click', function (e) { if (e.target.closest('[data-th-show=oc_est_form]')) { go(); } });
})();
</script>
@endif
@endsection
