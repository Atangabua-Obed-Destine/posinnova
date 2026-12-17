@extends('layouts.app')
@section('title', __('blood.receive'))

@section('content')
@include('theatre.partials.style')
@php $B = \App\Utils\BloodBank::class; @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('blood.receive')</h1></section>
<section class="content th-page" style="max-width:940px">
    <form class="th-form" id="bl_receive_form" autocomplete="off" data-url="{{ url('blood-bank/receive') }}">
        <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
        <input type="hidden" name="request_id" value="{{ $request_id ?: '' }}">
        <div class="th-card">
            <div class="form-group" data-f="facility"><label for="rc_f">@lang('blood.which_place') *</label><input type="text" name="facility" id="rc_f" class="form-control" maxlength="140" list="rc_places"><datalist id="rc_places">@foreach ($places as $p)<option value="{{ $p }}">@endforeach</datalist><div class="err" role="alert"></div></div>
            <div class="form-group"><label for="rc_p">@lang('blood.brought_for_q')</label><select name="for_contact_id" id="rc_p" class="form-control" style="width:100%"><option value=""></option>@if ($patient)<option value="{{ $patient->id }}" selected>{{ $patient->name }}</option>@endif</select><p class="help-block">@lang('blood.brought_for_h')</p></div>
            <label style="font-weight:600"><input type="checkbox" name="paid_elsewhere" value="1" {{ $patient ? 'checked' : '' }} style="width:18px;height:18px;vertical-align:-4px"> @lang('blood.paid_by_family')</label>
        </div>
        <div class="th-card"><h3>@lang('blood.the_bags')</h3><p class="mc-mute">@lang('blood.as_label')</p>
            <div id="rc_rows">@for ($i = 0; $i < 4; $i++)
                <div class="th-q rc-row" data-f="bags_{{ $i }}" @if ($i) style="display:none" @endif><div class="row">
                    <div class="col-sm-3 col-xs-6"><label>@lang('blood.bag_number')</label><input type="text" class="form-control" name="bags[{{ $i }}][number]" maxlength="40"></div>
                    <div class="col-sm-2 col-xs-6"><label>@lang('blood.group')</label><select class="form-control" name="bags[{{ $i }}][group]"><option value=""></option>@foreach ($B::GROUPS as $g)<option>{{ $g }}</option>@endforeach</select></div>
                    <div class="col-sm-2 col-xs-6"><label>@lang('blood.which')</label><select class="form-control" name="bags[{{ $i }}][product]">@foreach (array_keys($B::PRODUCTS) as $p)<option value="{{ $p }}">{{ __('blood.p_' . $p) }}</option>@endforeach</select></div>
                    <div class="col-sm-3 col-xs-6"><label>@lang('blood.good_until')</label><input type="date" class="form-control" name="bags[{{ $i }}][expires_on]"></div>
                    <div class="col-sm-2 col-xs-6"><label>ml</label><input type="text" inputmode="numeric" class="form-control" name="bags[{{ $i }}][volume]" maxlength="4"></div>
                </div><div class="err" role="alert"></div></div>@endfor</div>
            <button type="button" class="btn btn-default" id="rc_more" style="min-height:42px"><i class="fas fa-plus" aria-hidden="true"></i> @lang('blood.another_bag')</button>
        </div>
        <div class="th-card">@include('blood.partials.yesno', ['name' => 'tested', 'f' => 'tested', 'q' => __('blood.q_tested'), 'help' => __('blood.q_tested_h'), 'good' => 'yes'])</div>
        @include('theatre.partials.ask')
        <div class="th-bar"><button type="submit" class="btn btn-success btn-lg th-save">@lang('messages.save')</button><a href="{{ url('blood-bank') }}" class="btn btn-default btn-lg">@lang('messages.cancel')</a></div>
    </form>
</section>
@include('blood.partials.js')
@endsection

@section('javascript')
<script>
$(document).ready(function () {
    $('#rc_p').select2({ ajax: { url: @json(url('blood-bank/find-patient')), dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } }, minimumInputLength: 1, allowClear: true, placeholder: @json(__('blood.for_the_stock')), width: '100%' });
    $('#rc_more').on('click', function () {
        var rows = $('#rc_rows .rc-row'), h = rows.filter(':hidden').first();
        if (! h.length) { var n = rows.length; h = rows.last().clone(); h.attr('data-f', 'bags_' + n).removeClass('miss').find('.err').text('').end().find('input').val('').end().find('[name]').each(function () { this.name = this.name.replace(/\[\d+\]/, '[' + n + ']'); }); $('#rc_rows').append(h); }
        h.show().find('input').first().focus();
    });
});
</script>
@endsection
