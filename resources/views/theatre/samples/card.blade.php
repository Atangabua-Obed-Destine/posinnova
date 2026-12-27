{{-- the pieces taken, on the page of the operation ($b, $checks) --}}
@php
    $Pc = \App\Utils\TissueCare::class;
    $pc_all = $Pc::of($b);
    $pc_miss = $pc_all->isEmpty() && $Pc::missing($b);
    $pc_send = $pc_all->filter(fn ($s) => $Pc::state($s) === 'to_send')->values();
    $pc_can = $Pc::mayWrite() && $Pc::on($b->business_id);
    $pc_said = $pc_all->isEmpty() ? (optional($checks['sign_out'] ?? null)->notes['specimen'] ?? '') : '';
    $pc_ours = $pc_can && $pc_send->isNotEmpty() ? $Pc::ourTests($b->business_id) : collect();
    $pc_part = $pc_can && $pc_send->isNotEmpty() ? \App\ClinicPartnerFacility::forBusiness($b->business_id)->where('is_active', 1)->orderBy('name')->get()->filter(fn ($p) => $p->does('lab')) : collect();
    $pc_open = request()->boolean('send');
    $pc_fee = (float) \App\Utils\ClinicSettings::get($b->business_id, 'outside_slip_fee');
@endphp
<div class="th-card {{ $pc_miss ? 'warn' : '' }}" id="th_samples">
    <h3><i class="fas fa-microscope" aria-hidden="true"></i> @lang('tissue.title')
        <span class="go">
            @if ($pc_all->contains(fn ($s) => $s->plan === 'lab' && ! $s->closed_at))<a href="{{ url('theatre/' . $b->id . '/samples/labels') }}" target="_blank" class="btn btn-default btn-sm" id="pc_labels"><i class="fas fa-print" aria-hidden="true"></i> @lang('tissue.labels')</a>@endif
            @if ($pc_can)<button type="button" class="btn {{ $pc_miss ? 'btn-primary' : 'btn-default' }} btn-sm" data-th-show="pc_new"><i class="fas fa-plus" aria-hidden="true"></i> @lang('tissue.add')</button>@endif
        </span></h3>
    @if ($pc_miss)<p class="mc-red" style="font-weight:600">@lang('tissue.missing')</p>
    @elseif ($pc_all->isEmpty())<p class="mc-mute">@lang('tissue.none')</p>@endif

    @if ($pc_can)
        <form class="th-form" id="pc_new" data-url="{{ url('theatre/' . $b->id . '/samples') }}" style="display:none;margin:12px 0" autocomplete="off">
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            @include('theatre.samples.fields', ['id' => 'pcn', 'words' => $pc_said])
            <div class="form-group" data-if="plan=family"><label for="pcn_g">@lang('tissue.given_to')</label><input type="text" name="given_to" id="pcn_g" class="form-control" maxlength="150" placeholder="@lang('tissue.given_ph')"><p class="help-block" style="margin-bottom:0">@lang('tissue.given_h')</p></div>
            @include('theatre.partials.ask')
            <button type="submit" class="btn btn-success th-save" style="min-height:42px">@lang('messages.save')</button>
        </form>
    @endif

    <div style="margin-top:10px">@foreach ($pc_all as $s)@include('theatre.samples.row', ['where' => 'op'])@endforeach</div>

    @if ($pc_can && $pc_send->isNotEmpty())
        @unless ($pc_open)<button type="button" class="btn btn-success" id="pc_send_btn" data-th-show="pc_send" style="min-height:44px"><i class="fas fa-paper-plane" aria-hidden="true"></i> @lang('tissue.do_send')</button>@endunless
        <form class="th-form" id="pc_send" data-url="{{ url('theatre/' . $b->id . '/samples/send') }}" style="{{ $pc_open ? '' : 'display:none;' }}margin-top:12px;border-top:1px solid #eef2f6;padding-top:12px" autocomplete="off">
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="form-group" data-f="pieces"><b>@lang('tissue.which')</b><div class="mc-ch">@foreach ($pc_send as $s)<label><input type="checkbox" name="pieces[]" value="{{ $s->id }}" checked>{{ $s->piece }}</label>@endforeach</div><div class="err" role="alert"></div></div>
            @if ($pc_ours->isNotEmpty())
                <div class="form-group" data-f="place" role="radiogroup" aria-label="@lang('tissue.where')"><b>@lang('tissue.where') *</b><div class="mc-ch"><label><input type="radio" name="place" value="away" checked>@lang('tissue.elsewhere')</label><label><input type="radio" name="place" value="here">@lang('tissue.our_lab')</label></div><div class="err" role="alert"></div></div>
                <div data-if="place=here">
                    <div class="form-group" data-f="lab_test_ids"><b>@lang('tissue.tests') *</b><div class="mc-ch">@foreach ($pc_ours as $pt)<label><input type="checkbox" name="lab_test_ids[]" value="{{ $pt->id }}">{{ $pt->name }}{{ (float) $pt->fee > 0 ? ' · ' . (new \App\Utils\Util())->num_f($pt->fee, true) : '' }}</label>@endforeach</div><p class="help-block" style="margin-bottom:0">@lang('tissue.tests_h')</p><div class="err" role="alert"></div></div>
                </div>
            @else<input type="radio" name="place" value="away" checked style="display:none">@endif
            <div data-if="place=away">
                <div class="row">
                    @if ($pc_part->isNotEmpty())<div class="col-sm-6"><div class="form-group" data-f="facility"><label for="pcs_p">@lang('tissue.lab_name') *</label><select name="partner_id" id="pcs_p" class="form-control">@foreach ($pc_part as $p)<option value="{{ $p->id }}">{{ $p->name }}{{ $p->town ? ', ' . $p->town : '' }}</option>@endforeach<option value="">@lang('tissue.another_lab')</option></select>
                        <input type="text" name="facility" class="form-control" maxlength="150" placeholder="@lang('tissue.lab_ph')" aria-label="@lang('tissue.lab_name')" data-if="partner_id=" style="margin-top:6px"><div class="err" role="alert"></div></div></div>
                    @else<div class="col-sm-6"><div class="form-group" data-f="facility"><label for="pcs_f">@lang('tissue.lab_name') *</label><input type="text" name="facility" id="pcs_f" class="form-control" maxlength="150" placeholder="@lang('tissue.lab_ph')"><div class="err" role="alert"></div></div></div>@endif
                    <div class="col-sm-6"><div class="form-group" data-f="carrier"><label for="pcs_c">@lang('tissue.carrier') *</label><input type="text" name="carrier" id="pcs_c" class="form-control" maxlength="120" placeholder="@lang('tissue.carrier_ph')"><div class="err" role="alert"></div></div></div>
                    <div class="col-sm-6"><div class="form-group" data-f="carrier_phone"><label for="pcs_t">@lang('tissue.carrier_phone')</label><input type="tel" name="carrier_phone" id="pcs_t" class="form-control" maxlength="30"><div class="err" role="alert"></div></div></div>
                    <div class="col-sm-6"><div class="form-group" data-f="fee"><label for="pcs_m">@lang('tissue.fee')</label><input type="text" inputmode="decimal" name="fee" id="pcs_m" class="form-control" maxlength="12" value="{{ $pc_fee > 0 ? (new \App\Utils\Util())->num_f($pc_fee) : '' }}"><p class="help-block" style="margin-bottom:0">@lang('tissue.fee_h')</p><div class="err" role="alert"></div></div></div>
                    <div class="col-xs-6"><div class="form-group" data-f="sent_on"><label for="pcs_d">@lang('tissue.sent_on')</label><input type="date" name="sent_on" id="pcs_d" class="form-control" max="{{ today()->toDateString() }}" value="{{ today()->toDateString() }}"><div class="err" role="alert"></div></div></div>
                    <div class="col-xs-6"><div class="form-group" data-f="expected_on"><label for="pcs_e">@lang('tissue.expected_on')</label><input type="date" name="expected_on" id="pcs_e" class="form-control" min="{{ today()->toDateString() }}" value="{{ today()->addDays($Pc::days($b->business_id))->toDateString() }}"><div class="err" role="alert"></div></div></div>
                </div>
            </div>
            <button type="submit" class="btn btn-success th-save" style="min-height:44px">@lang('tissue.send_go')</button>
        </form>
    @endif
</div>
