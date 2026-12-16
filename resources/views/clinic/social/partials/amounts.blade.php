{{--
    What is asked, or decided: the reduction, somebody else's part, the payment plan (App\Utils\SocialHelp).
    $due: owed now; $kr / $ks: the names of the two amounts; $v: the request whose values are shown, or null; $sponsors.
--}}
@php
    $so_u = app(\App\Utils\Util::class);
    $so_typed = old('_token') !== null;
    $so_col = ['reduction' => 'ask_reduction', 'sponsor_amount' => 'ask_sponsor'];
    $so_val = fn ($k, $else = '') => $so_typed ? old($k) : ($v ? $v->{$so_col[$k] ?? $k} : $else);
    $so_amt = fn ($k) => $so_typed ? old($k) : ((float) $so_val($k, 0) > 0 ? $so_u->num_f((float) $so_val($k, 0)) : '');
    $so_plan = $so_typed ? (bool) old('plan') : ($v && $v->plan_every !== null);
    $so_first = $so_val('plan_first');
    $so_says = ['much' => __('social.err_too_much', ['due' => $so_u->num_f((float) $due, true)]), 'nothing' => __('social.err_nothing_asked'),
        'sponsor' => __('social.err_sponsor'), 'down' => __('social.err_down', ['rest' => '#'])];
@endphp
<div id="so_amounts" data-due="{{ (float) $due }}" data-url="{{ url('clinic/social/schedule') }}">
    <div class="so-part">
        <h4><label for="{{ $kr }}">@lang('social.reduction')</label></h4>
        <p class="help-block" style="margin-top:0">@lang('social.reduction_help')</p>
        <input type="text" class="form-control input_number" inputmode="decimal" id="{{ $kr }}" name="{{ $kr }}" data-so="reduction" value="{{ $so_amt($kr) }}"
            style="max-width:240px" placeholder="0" data-confirm-label="@lang('social.reduction')">
        <div class="so-quick">
            @foreach([25, 50, 75, 100] as $p)<button type="button" class="btn btn-default btn-sm" data-so-pct="{{ $p }}">{{ $p }} %</button>@endforeach
        </div>
    </div>
    <div class="so-part">
        <h4><label for="{{ $ks }}">@lang('social.sponsor_amount')</label></h4>
        <p class="help-block" style="margin-top:0">@lang('social.sponsor_help')</p>
        <input type="text" class="form-control input_number" inputmode="decimal" id="{{ $ks }}" name="{{ $ks }}" data-so="sponsor" value="{{ $so_amt($ks) }}"
            style="max-width:240px" placeholder="0" data-confirm-label="@lang('social.sponsor_amount')">
        <div class="row" id="so_sponsor_who" style="display:none;margin-top:8px">
            <div class="col-sm-7 form-group"><label for="sponsor_name">@lang('social.sponsor_name')</label>
                <input type="text" class="form-control" id="sponsor_name" name="sponsor_name" maxlength="191" list="so_sponsors" autocomplete="off" value="{{ $so_val('sponsor_name') }}" data-confirm-label="@lang('social.sponsor_name')">
                <datalist id="so_sponsors">
                    @foreach($sponsors as $s)<option value="{{ $s->name }}" data-phone="{{ $s->mobile }}"></option>@endforeach
                </datalist></div>
            <div class="col-sm-5 form-group"><label for="sponsor_phone">@lang('social.sponsor_phone')</label>
                <input type="tel" class="form-control" id="sponsor_phone" name="sponsor_phone" maxlength="60" value="{{ $so_val('sponsor_phone') }}"></div>
        </div>
    </div>
    <div class="so-sum">@lang('social.family_pays'): <b id="so_rest"></b></div>
    <div class="so-part" id="so_plan_box">
        <label class="so-check"><input type="checkbox" name="plan" value="1" id="so_plan" @checked($so_plan)> <span>@lang('social.plan_tick')</span></label>
        <div id="so_plan_fields" style="display:none;margin-top:8px">
            <div class="row">
                <div class="col-sm-3 col-xs-6 form-group"><label for="plan_down">@lang('social.plan_down')</label>
                    <input type="text" class="form-control input_number" inputmode="decimal" id="plan_down" name="plan_down" value="{{ $so_amt('plan_down') }}" placeholder="0" data-confirm-label="@lang('social.plan_down')"></div>
                <div class="col-sm-3 col-xs-6 form-group"><label for="plan_count">@lang('social.plan_count')</label>
                    <input type="number" class="form-control" id="plan_count" name="plan_count" min="1" max="{{ \App\Utils\SocialHelp::MAX_PAYMENTS }}" value="{{ $so_val('plan_count', 3) ?: 3 }}" data-confirm-label="@lang('social.plan_count')"></div>
                <div class="col-sm-3 col-xs-6 form-group"><label for="plan_every">@lang('social.plan_every')</label>
                    <select class="form-control" id="plan_every" name="plan_every" data-confirm-label="@lang('social.plan_every')">
                        @foreach(['month', 'two_weeks', 'week'] as $e)<option value="{{ $e }}" @selected($so_val('plan_every', 'month') === $e)>@lang('social.every_' . $e)</option>@endforeach
                    </select></div>
                <div class="col-sm-3 col-xs-6 form-group"><label for="plan_first">@lang('social.plan_first')</label>
                    <input type="date" class="form-control" id="plan_first" name="plan_first" min="{{ now()->toDateString() }}" max="{{ now()->addMonths(6)->toDateString() }}"
                        value="{{ $so_typed ? $so_first : ($so_first ? \Carbon\Carbon::parse($so_first)->toDateString() : now()->addMonthNoOverflow()->toDateString()) }}" data-confirm-label="@lang('social.plan_first')"></div>
            </div>
            <div id="so_preview" aria-live="polite"></div>
        </div>
    </div>
</div>
<script>
window.addEventListener('load', function () {
    var $ = window.jQuery, box = document.getElementById('so_amounts'), due = parseFloat(box.dataset.due) || 0, timer = null, seq = 0;
    var red = box.querySelector('[data-so=reduction]'), spo = box.querySelector('[data-so=sponsor]'), plan = document.getElementById('so_plan');
    var el = function (id) { return document.getElementById(id); };
    var says = @json($so_says);
    function read(x) { return Math.max(0, parseFloat(__number_uf(x.value || '0')) || 0); }
    function rest() { return Math.max(0, Math.round((due - read(red) - read(spo)) * 10000) / 10000); }
    function draw() {
        el('so_sponsor_who').style.display = read(spo) > 0 ? '' : 'none';
        var r = rest(), over = read(red) + read(spo) > due + 0.004;
        el('so_rest').textContent = __currency_trans_from_en(r, true);
        el('so_rest').className = over ? 'so-red' : '';
        el('so_plan_box').style.display = r > 0 ? '' : 'none';
        var on = plan.checked && r > 0, gives = read(red) + read(spo) > 0;
        el('so_plan_fields').style.display = on ? '' : 'none';
        // what is hidden is not sent, and cannot stop the form
        $('#so_plan_fields').find('input, select').prop('disabled', !on);
        $('#so_sponsor_who').find('input').prop('disabled', read(spo) <= 0);
        // said at once, beside the field, before the confirm window
        red.setCustomValidity(over ? says.much : (!gives && !on ? says.nothing : ''));
        el('sponsor_name').setCustomValidity(read(spo) > 0 && !el('sponsor_name').value.trim() ? says.sponsor : '');
        el('plan_down').setCustomValidity(on && read(el('plan_down')) > r + 0.004 ? says.down.replace('#', __currency_trans_from_en(r, true)) : '');
        $(document).trigger('so:changed', [{ gives: gives, plan: on }]);
        clearTimeout(timer);
        if (on) { timer = setTimeout(preview, 250); }
    }
    function preview() {
        var mine = ++seq;
        // amounts are sent as this business writes them
        $.getJSON(box.dataset.url, { total: __number_f(rest()), plan_down: el('plan_down').value, plan_count: el('plan_count').value, plan_every: el('plan_every').value, plan_first: el('plan_first').value }).done(function (rows) {
            if (mine !== seq) { return; }
            var $p = $('#so_preview').empty();
            if (!rows.length) { return; }
            $p.append($('<b>').text(@json(__('social.plan_preview'))));
            var $b = $('<table class="table table-condensed" style="max-width:420px;margin:6px 0 0"><tbody></tbody></table>').appendTo($p).find('tbody');
            rows.forEach(function (r, i) {
                $('<tr>').append($('<td>').text(i + 1), $('<td>').text(r.date + (r.today ? ' (' + @json(__('social.today')) + ')' : '')), $('<td class="text-right">').append($('<b>').text(r.amount))).appendTo($b);
            });
        });
    }
    $(box).on('input change', 'input, select', draw);
    $(box).on('click', '[data-so-pct]', function () {
        red.value = __number_f(Math.max(0, Math.min(due - read(spo), Math.round(due * this.dataset.soPct / 100))));
        draw();
    });
    $('#sponsor_name').on('change', function () {
        var v = this.value, o = $('#so_sponsors option').filter(function () { return this.value === v; })[0];
        if (o && o.dataset.phone && !$('#sponsor_phone').val()) { $('#sponsor_phone').val(o.dataset.phone); }
    });
    // the page's number settings are set a moment after it loads
    (function ready() { if (typeof __currency_decimal_separator === 'undefined') { setTimeout(ready, 50); } else { draw(); } })();
});
</script>
