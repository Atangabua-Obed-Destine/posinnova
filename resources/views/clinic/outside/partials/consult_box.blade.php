{{--
    PosInnova: in the consultation form, what is to be done in another facility (App\Utils\OutsideTests).
    $out_contact_id: the patient; $out_consultation: the consultation being continued, or null.
    The tests and scans of the hospital's lists are ticked "done outside" in their own boxes above; here the doctor
    types what the hospital does not do at all, says where to send the patient, and is reminded of what is still
    awaited from before.
--}}
@php
    $out_bid = (int) session('user.business_id');
    $out_awaited = \App\Utils\OutsideTests::awaitedFor($out_bid, $out_contact_id);
    $out_partners = \App\ClinicPartnerFacility::forBusiness($out_bid)->where('is_active', 1)->orderBy('name')->get();
    $out_free = array_values(array_filter((array) old('outside_free', []), fn ($r) => trim((string) ($r['name'] ?? '')) !== ''));
    if (! $out_free) { $out_free = [['name' => '', 'kind' => 'lab']]; }
    $out_asked = $out_consultation ? \App\ClinicOutsideTest::forBusiness($out_bid)->where('consultation_id', $out_consultation->id)->where('status', '!=', 'cancelled')->get() : collect();
@endphp
<style>
    .out-tick { display:inline-flex; align-items:center; gap:4px; margin:0 0 0 20px; font-weight:normal; font-size:12px; color:#92400e; cursor:pointer; }
    #out_box .out-row { display:flex; gap:8px; margin-bottom:6px; flex-wrap:wrap; }
    #out_box .out-row input[type=text] { flex:1 1 240px; min-width:0; }
    #out_box .out-row select { flex:0 0 150px; }
    #out_awaited li { margin-bottom:4px; }
</style>
<div class="cf-sec" id="cf_sec_outside" data-step="{{ __('outside.step') }}">
@component('components.widget', ['class' => 'box-solid', 'title' => __('outside.box_title')])
    <div id="out_box">
        <p class="cf-hint">@lang('outside.box_hint')</p>

        @if($out_awaited->isNotEmpty())
            <div class="alert alert-warning" id="out_awaited" style="padding:8px 12px">
                <strong>@lang('outside.awaited_title')</strong>
                <ul style="margin:4px 0 0 16px;padding:0">
                    @foreach($out_awaited as $a)
                        <li>{{ $a->name }} · {{ __('outside.asked_on', ['date' => $a->requested_at->format('d/m/Y'), 'days' => $a->waitingDays()]) }}
                            @if($a->sentTo()) · {{ $a->sentTo() }} @endif
                            · <a href="{{ url('clinic/outside-tests/'.$a->id) }}" target="_blank">@lang('outside.record_result')</a></li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if($out_asked->isNotEmpty())
            <p><strong>@lang('outside.asked_here')</strong>
                @foreach($out_asked->groupBy('slip_no') as $slip => $rows)
                    {{ $rows->pluck('name')->implode(', ') }}
                    <a href="{{ url('clinic/outside-tests/'.$rows->first()->id.'/slip') }}" target="_blank" class="btn btn-xs btn-default"><i class="fas fa-print"></i> @lang('outside.print_slip')</a>
                @endforeach
            </p>
        @endif

        <label>@lang('outside.not_done_here')</label>
        <div id="out_free_rows">
            @foreach($out_free as $i => $row)
                <div class="out-row">
                    <input type="text" class="form-control" name="outside_free[{{ $i }}][name]" maxlength="150" value="{{ $row['name'] ?? '' }}" placeholder="{{ __('outside.free_ph') }}">
                    <select class="form-control" name="outside_free[{{ $i }}][kind]">
                        <option value="lab" @selected(($row['kind'] ?? 'lab') === 'lab')>@lang('outside.kind_lab')</option>
                        <option value="imaging" @selected(($row['kind'] ?? '') === 'imaging')>@lang('outside.kind_imaging')</option>
                    </select>
                </div>
            @endforeach
        </div>
        <button type="button" class="btn btn-default btn-sm" id="out_add_row"><i class="fas fa-plus"></i> @lang('outside.add_row')</button>

        <div class="row" style="margin-top:12px">
            <div class="col-sm-6">
                <div class="form-group">
                    <label for="outside_partner_id">@lang('outside.send_to')</label>
                    <select class="form-control" name="outside_partner_id" id="outside_partner_id">
                        <option value="">@lang('outside.send_to_none')</option>
                        @foreach($out_partners as $p)
                            <option value="{{ $p->id }}" @selected((int) old('outside_partner_id') === $p->id)>{{ $p->name }}@if($p->town) · {{ $p->town }}@endif ({{ __('outside.does_'.$p->does) }})</option>
                        @endforeach
                    </select>
                </div>
            </div>
            <div class="col-sm-6">
                <div class="form-group" id="out_facility_wrap">
                    <label for="outside_facility_name">@lang('outside.facility_typed')</label>
                    <input type="text" class="form-control" name="outside_facility_name" id="outside_facility_name" maxlength="150" value="{{ old('outside_facility_name') }}" placeholder="{{ __('outside.facility_ph') }}">
                </div>
            </div>
        </div>
        <div class="form-group" style="margin-bottom:0">
            <label for="outside_notes">@lang('outside.notes')</label>
            <textarea class="form-control pi-points pi-quiet" name="outside_notes" id="outside_notes" rows="1" maxlength="1000" placeholder="{{ __('outside.notes_ph') }}">{{ old('outside_notes') }}</textarea>
        </div>
    </div>
@endcomponent
</div>
<script>
(function () {
    // ticking "done outside" ticks the test itself (it is asked, elsewhere); unticking the test unticks "outside"
    document.addEventListener('change', function (e) {
        var t = e.target;
        if (t.classList && t.classList.contains('out-tick-box') && t.checked) {
            var main = t.closest('.checkbox').querySelector('input[name="lab_test_ids[]"], input[name="imaging_catalogue_ids[]"]');
            if (main && !main.checked) { main.checked = true; main.dispatchEvent(new Event('change', { bubbles: true })); }
        }
        if (t.matches && t.matches('input[name="lab_test_ids[]"], input[name="imaging_catalogue_ids[]"]') && !t.checked) {
            var out = t.closest('.checkbox').querySelector('.out-tick-box');
            if (out) { out.checked = false; }
        }
        if (t.id === 'outside_partner_id') {
            document.getElementById('out_facility_wrap').style.display = t.value ? 'none' : '';
        }
    });
    var p = document.getElementById('outside_partner_id');
    if (p && p.value) { document.getElementById('out_facility_wrap').style.display = 'none'; }
    var add = document.getElementById('out_add_row');
    if (add) {
        add.addEventListener('click', function () {
            var box = document.getElementById('out_free_rows'), rows = box.querySelectorAll('.out-row');
            if (rows.length >= {{ \App\Utils\OutsideTests::MAX_PER_SLIP }}) { return; }
            var n = rows.length, row = rows[0].cloneNode(true);
            row.querySelectorAll('input, select').forEach(function (el) {
                el.name = el.name.replace(/outside_free\[\d+\]/, 'outside_free[' + n + ']');
                if (el.tagName === 'INPUT') { el.value = ''; }
            });
            box.appendChild(row);
            row.querySelector('input').focus();
        });
    }
})();
</script>
