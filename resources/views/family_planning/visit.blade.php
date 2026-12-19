@extends('layouts.app')
@section('title', __('fp.visit_title', ['name' => $c->name]))
@php
    $FP = \App\Utils\FamilyPlanning::class;
    $sex = \App\Utils\Registers::sex($c);
    $colon = app()->getLocale() === 'fr' ? ' :' : ':';
    $cur = $state['method'];
    $when = old('when', 'now');
    $acts = $cur ? array_values(array_filter(['resupply', 'check', $FP::isLarc($cur) ? 'remove' : 'stop', 'start', 'counsel'], fn ($a) => $a !== 'resupply' || $FP::unit($cur)))
        : array_values(array_filter(['start', $seenHere ? null : 'resupply', 'counsel']));
    $methods = array_filter($FP::METHODS, fn ($x, $k) => $sex === 'M' ? ! empty($x['men']) : ($sex === 'F' ? empty($x['only_men']) : true), ARRAY_FILTER_USE_BOTH);
    $info = [];
    foreach ($methods as $k => $x) {
        $info[$k] = ['g' => $x['group'], 'unit' => isset($x['unit']) ? trans_choice('fp.u_' . $x['unit'], 2) : null, 'def' => $x['default'] ?? null, 'max' => $x['max'] ?? null, 'items' => $match[$k] ?? []];
    }
    $chip = fn ($name, $value, $text, $bad = false) => '<label class="lb-chip' . ($bad ? ' bad' : '') . '"><input type="radio" name="' . $name . '" value="' . e($value) . '"' . ((string) old($name) === (string) $value ? ' checked' : '') . '><span>' . e($text) . '</span></label>';
    $tickbox = fn ($name, $text) => '<label class="lb-tick"><input type="checkbox" name="' . $name . '" value="1"' . (old($name) ? ' checked' : '') . '> ' . e($text) . '</label>';
@endphp

@section('content')
@include('maternity.labour.partials.style')
<style>.lb-tick { font-weight: 600; display: flex; align-items: center; gap: 10px; min-height: 40px; margin: 0; } .lb-tick input { width: 22px; height: 22px; margin: 0; flex: none; }
    .fp-grp { margin: 6px 0 4px; font-size: 12px; font-weight: 700; color: #667085; text-transform: uppercase; letter-spacing: .03em; }
    .fp-items td { vertical-align: middle !important; } .fp-items input { max-width: 110px; }
    /* the phone: one item per block, nothing cut off on the right */
    @media (max-width: 600px) { .fp-items thead { display: none; } .fp-items tr { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 12px; border-top: 1px solid #e5e7eb; padding: 10px 0; }
        .fp-items td { display: block; border: 0 !important; padding: 0 !important; white-space: normal !important; } .fp-items td:first-child { flex-basis: 100%; font-weight: 600; }
        .fp-items td[data-l]::before { content: attr(data-l) " "; color: #6b7280; font-weight: 400; } .fp-items td[data-l] input { display: inline-block; width: 90px; } }</style>
<section class="content-header">
    <h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">{{ __('fp.visit_title', ['name' => $c->name]) }}</h1>
    <p class="text-muted" style="margin:4px 0 0">
        @if ($cur){{ $FP::label($cur) }} · {{ __('fp.since', ['date' => $state['since']->format('d/m/Y')]) }}@else @lang('fp.no_method_now') @endif
        @if ($state['next_due']) · {{ __('fp.next_visit', ['date' => $state['next_due']->format('d/m/Y')]) }}@endif
    </p>
</section>
<section class="content">
    <form method="POST" action="{{ url('family-planning/client/' . $c->id . '/visit') }}" id="fp_visit_form" autocomplete="off">
        @csrf
        <div class="lb-sec">
            <label>@lang('fp.what_today')</label>
            <div class="lb-chips" role="radiogroup" id="fp_action">
                @foreach ($acts as $a)
                    <label class="lb-chip"><input type="radio" name="action" value="{{ $a }}" @if ($action === $a) checked @endif><span>{{ $a === 'resupply' && ! $cur ? __('fp.do_resupply_elsewhere') : ($a === 'start' && $cur ? __('fp.do_switch') : __('fp.a_' . $a)) }}</span></label>
                @endforeach
            </div>
            <div style="margin-top:10px">
                <div class="lb-chips" role="radiogroup">
                    <label class="lb-chip"><input type="radio" name="when" value="now" @if ($when !== 'other') checked @endif><span>@lang('fp.when_now')</span></label>
                    <label class="lb-chip"><input type="radio" name="when" value="other" @if ($when === 'other') checked @endif><span>@lang('fp.when_other')</span></label>
                </div>
                <div id="fp_when_at" style="margin-top:8px;@if ($when !== 'other') display:none @endif">
                    <input type="datetime-local" class="form-control" style="max-width:260px" name="visit_at" value="{{ old('visit_at', now()->format('Y-m-d\TH:i')) }}" max="{{ now()->addMinutes(2)->format('Y-m-d\TH:i') }}" aria-label="@lang('fp.when_other')">
                </div>
            </div>
        </div>

        <div class="lb-sec fp-s" id="fp_sec_method" data-for="start resupply">
            <h4><i class="fa fa-capsules"></i> @lang('fp.method')</h4>
            @foreach ($FP::GROUPS as $g)
                @php $in = array_filter($methods, fn ($x) => $x['group'] === $g); @endphp
                @if ($in)
                    <div class="fp-grp" data-group="{{ $g }}">@lang('fp.g_' . $g)</div>
                    <div class="lb-chips" role="radiogroup" data-group="{{ $g }}" style="margin-bottom:6px">
                        @foreach ($in as $k => $x)
                            <label class="lb-chip" data-m="{{ $k }}"><input type="radio" name="method" value="{{ $k }}" @if ($method === $k) checked @endif><span>@lang('fp.m_' . $k)</span></label>
                        @endforeach
                    </div>
                @endif
            @endforeach
            <div class="form-group fp-s" id="fp_sec_qty" style="margin-top:10px">
                <label for="fp_qty">@lang('fp.qty') <span id="fp_qty_unit" class="text-muted"></span></label>
                <input type="number" inputmode="numeric" min="1" step="1" class="form-control lb-num" id="fp_qty" name="qty" value="{{ old('qty') }}">
            </div>
            @if (! $seenHere)
                <div class="form-group fp-s" id="fp_sec_used" style="margin-top:6px">
                    <label>{{ __($sex === 'M' ? 'fp.used_before_m' : 'fp.used_before') }}</label>
                    <div class="lb-chips" role="radiogroup">{!! $chip('used_before', '0', __('fp.used_no')) !!}{!! $chip('used_before', '1', __('fp.used_yes')) !!}</div>
                </div>
            @endif
            @if ($FP::isLarc($cur))
                <div class="form-group fp-s" id="fp_sec_old" style="margin-top:6px">{!! $tickbox('old_removed', __('fp.old_removed', ['method' => $FP::label($cur)])) !!}</div>
            @endif
            <div class="form-group fp-s" id="fp_sec_consent" style="margin-top:6px">{!! $tickbox('consent', __('fp.consent')) !!}</div>
        </div>

        <div class="lb-sec fp-s" id="fp_sec_screen">
            <h4><i class="fa fa-stethoscope"></i> @lang('fp.screen')</h4>
            @if ($sex !== 'M')
                <div class="form-group">
                    <label>@lang('fp.pregnancy')</label>
                    <div class="lb-chips" role="radiogroup">
                        {!! $chip('pregnancy', 'checklist', __('fp.p_checklist')) !!}{!! $chip('pregnancy', 'test_neg', __('fp.p_test_neg')) !!}
                        {!! $chip('pregnancy', 'not_sure', __('fp.p_not_sure'), true) !!}{!! $chip('pregnancy', 'pregnant', __('fp.p_pregnant'), true) !!}
                    </div>
                    <details style="margin-top:6px"><summary style="cursor:pointer;color:#175cd3">@lang('fp.checklist')</summary>
                        <p class="text-muted" style="margin:6px 0">@lang('fp.checklist_help')</p>
                        <ol style="padding-left:20px;margin:0 0 8px">@foreach (range(1, 6) as $i)<li>@lang('fp.q' . $i)</li>@endforeach</ol>
                    </details>
                </div>
            @endif
            <div class="row">
                <div class="col-xs-12 col-sm-5 form-group">
                    <label for="fp_bp_systolic">@lang('fp.f_bp')</label>
                    <div class="lb-bp"><input type="number" inputmode="numeric" class="form-control lb-num" id="fp_bp_systolic" name="bp_systolic" min="60" max="260" value="{{ old('bp_systolic') }}" aria-label="@lang('fp.f_bp_systolic')"> <b>/</b>
                        <input type="number" inputmode="numeric" class="form-control lb-num" id="fp_bp_diastolic" name="bp_diastolic" min="30" max="180" value="{{ old('bp_diastolic') }}" aria-label="@lang('fp.f_bp_diastolic')"></div>
                </div>
                <div class="col-xs-6 col-sm-3 form-group">
                    <label for="fp_weight">@lang('fp.f_weight')</label>
                    <input type="number" inputmode="decimal" step="0.1" class="form-control lb-num" id="fp_weight" name="weight" min="20" max="250" value="{{ old('weight') }}">
                </div>
                @if ($sex !== 'M')
                    <div class="col-xs-6 col-sm-4 form-group">
                        <label for="fp_weeks_pp">@lang('fp.f_weeks_pp')</label>
                        <input type="number" inputmode="numeric" class="form-control lb-num" id="fp_weeks_pp" name="weeks_pp" min="0" max="520" value="{{ old('weeks_pp', $ctx['weeks_pp'] !== null && $ctx['weeks_pp'] < 104 ? $ctx['weeks_pp'] : '') }}">
                    </div>
                @endif
            </div>
            @if ($sex !== 'M')
                <div class="form-group">
                    <label>@lang('fp.breastfeeding')</label>
                    <div class="lb-chips" role="radiogroup">{!! $chip('breastfeeding', '1', __('fp.yes')) !!}{!! $chip('breastfeeding', '0', __('fp.no')) !!}</div>
                </div>
            @endif
            <div class="form-group">
                <label>@lang('fp.conditions')</label>
                <p class="text-muted" style="margin:0 0 6px">{{ __($sex === 'M' ? 'fp.conditions_help_m' : 'fp.conditions_help') }}</p>
                @foreach ($FP::CONDITIONS as $k)
                    @if ($sex !== 'M' || in_array($k, ['clot', 'heart_stroke', 'liver', 'diabetes_comp', 'smoker', 'enzyme_meds'], true))
                        {!! $tickbox('c_' . $k, __('fp.c_' . $k)) !!}
                    @endif
                @endforeach
            </div>
        </div>

        <div class="lb-sec fp-s" id="fp_sec_side" data-for="resupply check">
            <h4><i class="fa fa-comment-medical"></i> @lang('fp.side')</h4>
            @foreach ($FP::SIDE as $k){!! $tickbox('s_' . $k, __('fp.s_' . $k)) !!}@endforeach
        </div>

        <div class="lb-sec fp-s" id="fp_sec_reason" data-for="remove stop">
            <h4>@lang('fp.reason')</h4>
            <div class="lb-chips" role="radiogroup">@foreach ($FP::REASONS as $r){!! $chip('reason', $r, __('fp.why_' . $r)) !!}@endforeach</div>
            <p class="text-muted" style="margin-top:8px">@lang('fp.reason_help')</p>
        </div>

        @if ($ward && $cupboard)
            <div class="lb-sec fp-s" id="fp_sec_items" data-for="start resupply check remove stop counsel">
                <h4><i class="fa fa-box-open"></i> {{ __('fp.items', ['ward' => $ward->name]) }}</h4>
                @if (! $inCare)<p class="lb-bad" id="fp_not_in_care"><i class="fa fa-exclamation-circle"></i> @lang('fp.not_in_care')</p>@endif
                <div class="table-responsive"><table class="table table-condensed fp-items">
                    <thead><tr><th>@lang('fp.item')</th><th style="width:80px">@lang('fp.have')</th><th style="width:120px">@lang('fp.give')</th><th>@lang('fp.how')</th></tr></thead>
                    <tbody>
                    @foreach ($cupboard as $r)
                        <tr data-v="{{ $r['v'] }}">
                            <td>{{ $r['name'] }}</td>
                            <td data-l="{{ __('fp.have') . $colon }}">{{ \App\Utils\WardStock::qty($r['usable']) }} {{ $r['unit'] }}</td>
                            <td data-l="{{ __('fp.give') . $colon }}"><input type="number" inputmode="decimal" min="0" step="any" class="form-control input-sm" name="item_{{ $r['v'] }}" value="{{ old('item_' . $r['v']) }}" aria-label="{{ $r['name'] }}" @if (! $inCare) disabled @endif></td>
                            <td><div class="lb-chips" role="radiogroup">
                                <label class="lb-chip"><input type="radio" name="how_{{ $r['v'] }}" value="bill" @if (old('how_' . $r['v'], $r['bill'] ? 'bill' : 'free') === 'bill') checked @endif><span>{{ __('fp.bill', ['price' => \App\Utils\WardStock::money($c->business_id, $r['price'])]) }}</span></label>
                                @if (! $r['bill'])<label class="lb-chip"><input type="radio" name="how_{{ $r['v'] }}" value="free" @if (old('how_' . $r['v'], 'free') === 'free') checked @endif><span>@lang('fp.free')</span></label>@endif
                            </div></td>
                        </tr>
                    @endforeach
                    </tbody>
                </table></div>
            </div>
        @endif

        <div class="lb-sec fp-s" id="fp_sec_next" data-for="start resupply check remove stop counsel">
            <div class="form-group">
                <label for="fp_next">@lang('fp.next_date')</label>
                <input type="date" class="form-control" style="max-width:220px" id="fp_next" name="next_due" value="{{ old('next_due') }}" min="{{ now()->addDay()->toDateString() }}">
                <p class="help-block">@lang('fp.next_help')</p>
            </div>
            <div class="form-group">
                <label for="fp_note">@lang('fp.note')</label>
                <input type="text" class="form-control" id="fp_note" name="note" maxlength="255" value="{{ old('note') }}">
            </div>
        </div>

        <div class="lb-save">
            <button type="submit" class="btn btn-primary" id="fp_save"><i class="fa fa-check"></i> @lang('fp.save')</button>
            <a href="{{ url('family-planning/client/' . $c->id) }}" class="btn btn-default">@lang('messages.cancel')</a>
        </div>
    </form>
</section>
@endsection

@section('javascript')
<script>
$(function () {
    var INFO = {!! json_encode($info) !!};
    var CUR = {!! json_encode($cur) !!};
    var val = function (n) { var e = document.querySelector('input[name=' + n + ']:checked'); return e ? e.value : ''; };
    var lastM = null;
    function sync() {
        var a = val('action'), m = val('method'), i = INFO[m] || null, g = i ? i.g : null;
        var giving = a === 'start' || a === 'resupply';
        $('.fp-s[data-for]').each(function () { $(this).toggle(!!a && (' ' + this.getAttribute('data-for') + ' ').indexOf(' ' + a + ' ') >= 0); });
        // re-supply: only what is given again (pills, injections, condoms)
        $('#fp_sec_method label.lb-chip').each(function () { var k = this.getAttribute('data-m'); $(this).toggle(a !== 'resupply' || !!(INFO[k] && INFO[k].unit)); });
        $('#fp_sec_method .fp-grp, #fp_sec_method .lb-chips[data-group]').each(function () { var gg = this.getAttribute('data-group');
            $(this).toggle(a !== 'resupply' || Object.keys(INFO).some(function (k) { return INFO[k].g === gg && INFO[k].unit; })); });
        $('#fp_sec_qty').toggle(giving && !!(i && i.unit));
        $('#fp_qty_unit').text(i && i.unit ? '(' + i.unit + ')' : '');
        if (i && i.max) { $('#fp_qty').attr('max', i.max); }
        if (m !== lastM && i && i.def && giving) { $('#fp_qty').val(i.def); }
        $('#fp_sec_used').toggle(giving && m !== 'ecp');
        $('#fp_sec_old').toggle(a === 'start' && !!m && ['barrier', 'emergency'].indexOf(g) < 0);
        $('#fp_sec_consent').toggle(a === 'start' && g === 'permanent');
        $('#fp_sec_screen').toggle(a === 'start' || (a === 'resupply' && g === 'injection'));
        // the method's item in the cupboard: its quantity filled
        if (m !== lastM && i && giving) {
            $('.fp-items tr[data-v] input[type=number]').each(function () {
                var v = parseInt($(this).closest('tr').attr('data-v'), 10);
                if (i.items.indexOf(v) >= 0 && !this.disabled) { this.value = i.unit ? ($('#fp_qty').val() || i.def || 1) : 1; }
                else if (lastM && INFO[lastM] && INFO[lastM].items.indexOf(v) >= 0) { this.value = ''; }
            });
        }
        lastM = m;
    }
    $('#fp_qty').on('input', function () {
        var i = INFO[val('method')] || null; var q = this.value;
        if (i) { $('.fp-items tr[data-v]').each(function () { if (i.items.indexOf(parseInt(this.getAttribute('data-v'), 10)) >= 0) { $(this).find('input[type=number]').val(q); } }); }
    });
    $('input[name=action], input[name=method]').on('change click', function () { setTimeout(sync, 0); });
    $('input[name=when]').on('change', function () { $('#fp_when_at').toggle(this.value === 'other' && this.checked); });
    lastM = {!! json_encode(old('method') ? old('method') : null) !!};
    sync();
    @include('maternity.labour.partials.chips_js')
});
</script>
@endsection
