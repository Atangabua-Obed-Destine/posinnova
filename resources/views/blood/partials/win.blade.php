{{-- a window with a form: $id, $title, $url, $save, $cls, $slot --}}
<div class="modal fade th-win mc-win" id="{{ $id }}" tabindex="-1" role="dialog" aria-label="{{ $title }}"><div class="modal-dialog" role="document"><div class="modal-content">
    <form data-url="{{ $url }}" autocomplete="off">
        <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="@lang('messages.close')">&times;</button><h4 class="modal-title">{{ $title }}</h4></div>
        <div class="modal-body"><div class="alert alert-danger th-msg" role="alert" style="display:none"></div>{{ $slot }}@include('theatre.partials.ask')</div>
        <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.close')</button><button type="submit" class="btn {{ $cls ?? 'btn-primary' }} th-save">{{ $save }}</button></div>
    </form>
</div></div></div>
