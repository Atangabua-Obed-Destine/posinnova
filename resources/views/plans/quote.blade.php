@extends('layouts.app')
@section('title', __('plans.quotation'))

{{-- PosInnova, administrator: writing a quotation. The totals follow as you type; the server counts again. --}}
@section('content')
@include('superadmin::layouts.nav')
<section class="content">
    @include('subscription_pay.partials.css')
    @php
        $v = fn ($k, $new = null) => old($k, $q ? $q->$k : $new);
        $n = fn ($x) => $x === null || $x === '' ? '' : (is_numeric($x) ? number_format((float) $x, 0, '', ' ') : $x);
        $lines = array_values((array) old('lines', $q ? $q->lines : $start['lines']));
        $mods = (array) old('modules', old('lines') ? [] : ($q ? $q->modules : $start['modules']));
        $interval = $v('interval', $start['interval'] ?? 'years');
    @endphp
    <style>
        .ql { display: grid; grid-template-columns: 1fr 74px 130px 150px 40px; gap: 8px; margin-bottom: 8px; align-items: start; } .ql .form-control { min-height: 42px; } .ql-h { color: #475467; font-size: 13px; font-weight: 600; margin-bottom: 4px; }
        .ql-x { min-height: 42px; border: 0; background: none; color: #b42318; font-size: 18px; cursor: pointer; }
        @media (max-width: 767px) { .ql { grid-template-columns: 64px 1fr 1fr 36px; border-bottom: 1px solid #e4e7ec; padding-bottom: 10px; } .ql > :first-child { grid-column: 1 / -1; } .ql-h { display: none; } }
    </style>
    <div class="sp-wrap" style="max-width:860px;">
        <p><a href="{{ url('superadmin/quotations/'.$r->id) }}">&larr; {{ $r->name }}</a></p>
        <h1 style="margin:0 0 6px;font-size:23px;font-weight:800;">{{ $q ? __('plans.quotation').' '.$q->number : __('plans.v_write') }}</h1>
        @if (! $q && ! empty($start['copied']))<p class="sp-muted">@lang('plans.w_copied')</p>@endif
        @if ($unused > 0)<div class="sp-note">@lang('plans.v_unused', ['amount' => \App\Utils\SubscriptionPay::money($unused)])</div>@endif
        <form method="POST" action="{{ url('superadmin/quotations/'.$r->id.'/write'.($q ? '/'.$q->id : '')) }}" id="q_form">@csrf
            <div class="sp-card">
                <h2>@lang('plans.w_lines')</h2>
                <div class="ql ql-h"><span>@lang('plans.c_what')</span><span>@lang('plans.w_qty')</span><span>@lang('plans.w_price')</span><span>@lang('plans.w_when')</span><span></span></div>
                <div id="q_lines">@foreach ($lines as $i => $l)
                    <div class="ql">
                        <input class="form-control" name="lines[{{ $i }}][what]" maxlength="180" value="{{ $l['what'] ?? '' }}" aria-label="@lang('plans.c_what')" placeholder="@lang('plans.c_what')">
                        <input class="form-control ql-q" name="lines[{{ $i }}][qty]" inputmode="numeric" value="{{ $l['qty'] ?? 1 }}" aria-label="@lang('plans.w_qty')">
                        <input class="form-control ql-p" name="lines[{{ $i }}][price]" inputmode="numeric" value="{{ $n($l['price'] ?? 0) }}" aria-label="@lang('plans.w_price')">
                        <select class="form-control ql-e" name="lines[{{ $i }}][every]" aria-label="@lang('plans.w_when')"><option value="once">@lang('plans.w_once')</option><option value="period" @selected(($l['every'] ?? '') === 'period')>@lang('plans.w_period')</option></select>
                        <button type="button" class="ql-x" aria-label="@lang('messages.delete')">&times;</button>
                    </div>@endforeach</div>
                <button type="button" class="sp-btn alt" id="q_add" style="width:auto;min-height:40px;"><i class="fas fa-plus" aria-hidden="true"></i> @lang('plans.w_add')</button>
                <div class="row" style="margin-top:16px;">
                    <div class="col-sm-4 form-group"><label for="q_int">@lang('plans.w_interval')</label><select class="form-control" id="q_int" name="interval"><option value="years">@lang('plans.w_years')</option><option value="months" @selected($interval === 'months')>@lang('plans.w_months')</option></select></div>
                    <div class="col-sm-4 form-group"><label for="q_disc">@lang('plans.c_discount')</label><input class="form-control" id="q_disc" name="discount" inputmode="numeric" value="{{ $n($v('discount', 0)) }}"></div>
                    <div class="col-sm-4 form-group"><label for="q_first">@lang('plans.w_first')</label><input class="form-control" id="q_first" name="first_payment" inputmode="numeric" value="{{ $n($v('first_payment')) }}" placeholder="@lang('plans.w_first_all')"></div>
                </div>
                <table class="sp-sum" aria-live="polite"><tr><td>@lang('plans.c_once')</td><td id="t_once"></td></tr><tr><td id="t_per_l" data-years="@lang('plans.c_year')" data-months="@lang('plans.c_month')"></td><td id="t_per"></td></tr><tr class="tot"><td>@lang('plans.c_total')</td><td id="t_all"></td></tr></table>
            </div>
            <div class="sp-card">
                <h2>@lang('plans.w_gets')</h2>
                <div class="row">
                    <div class="col-xs-6 col-sm-3 form-group"><label for="q_br">@lang('plans.w_branches')</label><input type="number" min="0" class="form-control" id="q_br" name="branches" value="{{ $v('branches', $r->branches ?: 0) }}"></div>
                    <div class="col-xs-6 col-sm-3 form-group"><label for="q_us">@lang('plans.w_users')</label><input type="number" min="0" class="form-control" id="q_us" name="users" value="{{ $v('users', 0) }}"></div>
                    <div class="col-sm-6"><p class="help-block" style="margin-top:28px;">@lang('plans.w_zero')</p></div>
                </div>
                <b>@lang('plans.w_modules')</b>
                <div class="row">@foreach ($modules as $k => $name)<div class="col-sm-6"><div class="checkbox" style="margin:6px 0;"><label><input type="checkbox" name="modules[]" value="{{ $k }}" @checked(in_array($k, $mods, true))> {{ $name }}</label></div></div>@endforeach</div>
                <div class="form-group" style="margin-top:12px;"><label for="q_note">@lang('plans.w_note')</label><textarea class="form-control" id="q_note" name="note" rows="4" maxlength="3000" placeholder="@lang('plans.w_note_ph')">{{ $v('note') }}</textarea></div>
                <div class="row">
                    <div class="col-xs-6 col-sm-4 form-group"><label for="q_until">@lang('plans.q_until')</label><input type="date" class="form-control" id="q_until" name="valid_until" min="{{ now()->format('Y-m-d') }}" value="{{ old('valid_until', $q ? $q->valid_until->format('Y-m-d') : now()->addDays(\App\Utils\PlanQuotes::VALID_DAYS)->format('Y-m-d')) }}"></div>
                    <div class="col-xs-6 col-sm-4 form-group"><label for="q_lang">@lang('plans.w_lang')</label><select class="form-control" id="q_lang" name="lang"><option value="fr">Français</option><option value="en" @selected($v('lang', $r->lang) === 'en')>English</option></select></div>
                </div>
            </div>
            <div class="sp-row" style="flex-wrap:wrap;margin-bottom:30px;"><button type="submit" name="then" value="send" class="sp-btn" id="q_send">@lang('plans.w_send')</button>@if (! $q || $q->status === 'draft')<button type="submit" class="sp-btn alt" id="q_save">@lang('plans.w_draft')</button>@endif</div>
        </form>
    </div>
</section>
@endsection

@section('javascript')
<script type="text/javascript">
    $(document).ready(function() {
        var box = $('#q_lines'), next = {{ count($lines) + 1 }};
        function num(v) { return +String(v || '').replace(/[.,]\d{1,2}$/, '').replace(/\D/g, '') || 0; }
        function show(n) { return String(Math.round(n)).replace(/\B(?=(\d{3})+(?!\d))/g, ' ') + ' FCFA'; }
        function count() {
            var s = { once: 0, period: 0 };
            box.find('.ql').each(function() { if ($.trim($(this).find('input').first().val()) !== '') { s[$(this).find('.ql-e').val()] += Math.max(1, num($(this).find('.ql-q').val())) * num($(this).find('.ql-p').val()); } });
            $('#t_once').text(show(s.once)); $('#t_per').text(show(s.period)); $('#t_per_l').text($('#t_per_l').data($('#q_int').val()));
            $('#t_all').text(show(Math.max(0, s.once + s.period - num($('#q_disc').val()))));
        }
        $('#q_add').on('click', function() {
            var l = box.find('.ql').last().clone(), i = next++;
            l.find('input,select').each(function() { this.name = this.name.replace(/\[\d+\]/, '[' + i + ']'); });
            l.find('input').first().val(''); l.find('.ql-q').val(1); l.find('.ql-p').val(0); l.find('.ql-e').val('once');
            box.append(l); l.find('input').first().focus();
        });
        box.on('click', '.ql-x', function() { if (box.find('.ql').length > 1) { $(this).closest('.ql').remove(); } else { $(this).closest('.ql').find('input').val(''); } count(); });
        $('#q_form').on('input change', count).on('submit', function() { var f = this; setTimeout(function() { $(f).find('button[type=submit]').prop('disabled', true); }, 0); });
        box.on('blur', '.ql-p', function() { this.value = String(num(this.value)).replace(/\B(?=(\d{3})+(?!\d))/g, ' '); });
        count();
    });
</script>
@endsection
