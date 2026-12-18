{{-- consent, start at once, cancel, a line of the anaesthesia chart --}}
@php $S = \App\Utils\TheatreSafety::class; @endphp
@if ($prep && $open)
<div class="modal fade th-win mc-win" id="th_consent" tabindex="-1" role="dialog" aria-labelledby="th_consent_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/consent') }}" data-name="@lang('theatre.consent_name')" data-doctors="@lang('theatre.consent_doctors')">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="th_consent_t">@lang('theatre.consent')</h4></div>
        <div class="modal-body">@include('theatre.partials.who')
            <p class="mc-mute">@lang('theatre.consent_help')</p>
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <b>@lang('theatre.consent_who')</b>
            <div class="mc-ch" style="margin:6px 0 12px">@foreach ($S::CONSENT as $k)<label class="{{ $k === 'refused' ? 'b' : '' }}"><input type="radio" name="by" value="{{ $k }}" {{ $b->consent_by === $k ? 'checked' : '' }}>{{ __('theatre.c_' . $k) }}</label>@endforeach</div>
            <div class="form-group th-cname" style="display:none"><label for="co_n">@lang('theatre.consent_name')</label><input type="text" name="name" id="co_n" class="form-control" maxlength="145" value="{{ $b->consent_name }}"></div>
            <div class="form-group"><label for="co_w">@lang('theatre.consent_note')</label><input type="text" name="note" id="co_w" class="form-control" maxlength="240" value="{{ $b->consent_note }}" placeholder="@lang('theatre.consent_note_h')"></div>
            @include('theatre.partials.when', ['keep' => null])
        </div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
    </form></div></div>
@endif
@if ($run && $b->status === 'scheduled')
<div class="modal fade th-win mc-win" id="th_now" tabindex="-1" role="dialog" aria-labelledby="th_now_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/start-now') }}">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="th_now_t">@lang('theatre.start_now')</h4></div>
        <div class="modal-body">@include('theatre.partials.who')
            <p>@lang('theatre.start_now_h')</p><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>
            <div class="form-group" style="margin:0"><label for="sn_w">@lang('theatre.start_now_why')</label><input type="text" name="why" id="sn_w" class="form-control" maxlength="180" placeholder="@lang('theatre.start_now_ph')"></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-danger th-save">@lang('theatre.start')</button></div>
    </form></div></div>
@endif
@if ($b->status === 'scheduled' && ($book || $run))
<div class="modal fade th-win mc-win" id="th_cancel" tabindex="-1" role="dialog" aria-labelledby="th_cancel_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/cancel') }}">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="th_cancel_t">@lang('theatre.cancel')</h4></div>
        <div class="modal-body">@include('theatre.partials.who')
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div><b>@lang('theatre.cancel_why')</b>
            <div class="mc-ch" style="margin:6px 0 12px">@foreach ($S::REASONS as $k)<label><input type="radio" name="reason" value="{{ $k }}" {{ $b->consent_by === 'refused' && $k === 'refused' ? 'checked' : '' }}>{{ __('theatre.x_' . $k) }}</label>@endforeach</div>
            <div class="form-group" style="margin:0"><label for="ca_n">@lang('theatre.move_note')</label><input type="text" name="note" id="ca_n" class="form-control" maxlength="240"></div></div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-danger th-save">@lang('theatre.cancel')</button></div>
    </form></div></div>
@endif
@if ($run && $S::takesReadings($b))
<div class="modal fade th-win mc-win" id="th_reading" tabindex="-1" role="dialog" aria-labelledby="th_reading_t"><div class="modal-dialog" role="document">
    <form class="modal-content" autocomplete="off" data-url="{{ url('theatre/' . $b->id . '/reading') }}">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')"><span aria-hidden="true">&times;</span></button><h4 class="modal-title" id="th_reading_t">@lang('theatre.reading_add')</h4></div>
        <div class="modal-body">@include('theatre.partials.who')
            <div class="alert alert-danger th-msg" role="alert" style="display:none"></div>@include('theatre.partials.vitals', ['pre' => 'rd'])
            <div class="form-group"><label for="rd_g">@lang('theatre.given')</label><input type="text" name="given" id="rd_g" class="form-control" maxlength="240" placeholder="@lang('theatre.given_ph')"></div>
            @if ($S::comaInReadings($b))
                {{-- in the recovery room: the coma score with the signs --}}
                <div data-f="gcs">@include('clinic.partials.coma_picker', ['id' => 'rd_coma', 'fresh' => true, 'dob' => optional(optional($b->patient)->patientDetails)->date_of_birth])<div class="err" role="alert"></div></div>
            @endif
            @include('theatre.partials.when', ['keep' => null])@include('theatre.partials.ask')</div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button> <button type="submit" class="btn btn-success th-save">@lang('messages.save')</button></div>
    </form></div></div>
@endif
