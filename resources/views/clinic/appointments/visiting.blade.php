@extends('layouts.app')
@section('title', __('visiting.title'))

@php $A = \App\Http\Controllers\ClinicAppointmentController::class; $V = \App\Utils\VisitingDays::class; $rem = fn ($a) => \App\Utils\ClinicAppointments::whatsappFor($a); @endphp

@section('content')
<style>
    .vs-card { background: #fff; border: 1px solid #e5e7eb; border-radius: 14px; padding: 16px 18px; margin-bottom: 14px; scroll-margin-top: 80px; } .vs-card h3 { margin: 0; font-size: 18px; font-weight: 700; } .vs-card h4 { margin: 16px 0 6px; font-size: 15px; font-weight: 700; }
    .vs-sub { color: #475569; margin: 2px 0 10px; } .vs-days { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 8px; } .vs-days a { border: 1px solid #d1d5db; border-radius: 10px; padding: 10px 12px; color: #111827; display: block; } .vs-days a:hover { border-color: #0e7490; text-decoration: none; } .vs-days a:first-child { background: #ecfeff; border-color: #67e8f9; } .vs-days b { display: block; } .vs-days b::first-letter { text-transform: uppercase; } .vs-days span { color: #475569; font-size: 13px; }
    .vs-row { display: flex; flex-wrap: wrap; gap: 8px 12px; align-items: center; padding: 10px 0; border-top: 1px solid #f1f5f9; } .vs-row > div:first-child { flex: 1 1 220px; min-width: 0; } .vs-row small { color: #475569; display: block; } .vs-act { display: flex; flex-wrap: wrap; gap: 6px; } .vs-act form { margin: 0; } .vs-act .btn { min-height: 38px; } .vs-ok { color: #15803d; font-weight: 600; }
    .vs-form { display: grid; grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); gap: 10px; align-items: end; } .vs-form label { font-weight: 600; } .vs-form .form-control { min-height: 42px; } .vs-form .select2-container .select2-selection--single { height: 42px; padding-top: 6px; }
    .vs-card details summary { cursor: pointer; color: #0e7490; font-weight: 600; margin-top: 12px; min-height: 32px; }
</style>
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('visiting.title') <small class="tw-text-gray-600">@lang('visiting.sub')</small></h1></section>
<section class="content">
    @include('clinic.appointments.partials.nav', ['active' => 'visiting'])
    @include('clinic.appointments.partials.wa_callout')

    @if (! $rows)
        <div class="vs-card"><p>@lang('visiting.none')</p>@if ($access['schedule_all'] || $access['schedule_own'] !== null)<a class="btn btn-primary" href="{{ action([$A, 'hours']) }}">@lang('visiting.set_days')</a>@endif</div>
    @endif

    @foreach ($rows as $id => $r)
        <div class="vs-card" id="d{{ $id }}">
            <h3>{{ $r['name'] }}</h3>
            <p class="vs-sub">{{ collect([$r['specialty']])->merge($r['words'])->filter()->implode(' · ') }}</p>
            @if ($r['days'])
                <div class="vs-days">@foreach ($r['days'] as $d)<a href="{{ action([$A, 'index'], ['date' => $d['date']->toDateString(), 'doctor_id' => $id]) }}"><b>{{ $V::dayWords($d['date']) }}</b><span>{{ trans_choice('visiting.booked_n', $d['booked'], ['n' => $d['booked']]) }} · {{ $d['free'] ? trans_choice('visiting.free_n', $d['free'], ['n' => $d['free']]) : __('visiting.full') }}</span></a>@endforeach</div>
            @else
                <p>@lang('visiting.no_day')</p>
            @endif

            @if ($r['may'] && $r['early']->isNotEmpty())
                <h4>{{ __('visiting.early', ['date' => $V::dayWords($r['day'])]) }}</h4>
                <p class="vs-sub">@lang('visiting.early_h')</p>
                @foreach ($r['early'] as $a)
                    <div class="vs-row"><div><b>{{ $a->display_name }}</b><small>{{ $a->start }}{{ $a->display_mobile ? ' · ' . $a->display_mobile : '' }}</small></div>
                        <div class="vs-act">@if ($a->early_told_at)<span class="vs-ok"><i class="fas fa-check"></i> @lang('visiting.told')</span>@endif
                            @if ($link = $rem($a))<a class="btn btn-default" target="_blank" rel="noopener" href="{{ $link }}" data-told="{{ url('clinic/appointments/' . $a->id . '/early-told') }}"><i class="fab fa-whatsapp" style="color:#16a34a"></i> @lang('visiting.remind')</a>@endif
                            @if (! $a->early_told_at)<form method="POST" action="{{ url('clinic/appointments/' . $a->id . '/early-told') }}">@csrf<button class="btn btn-default">@lang('visiting.by_phone')</button></form>@endif</div></div>
                @endforeach
            @endif

            <h4>@lang('visiting.waiting')@if ($r['waits']->isNotEmpty()) ({{ $r['waits']->count() }})@endif</h4>
            @forelse ($r['waits'] as $w)
                @php $told = $r['day'] && $w->told_for && $w->told_for->isSameDay($r['day']); @endphp
                <div class="vs-row"><div><b>{{ $w->name }}</b><small>{{ collect([$w->phone, $w->note, __('visiting.since', ['date' => $w->created_at->copy()->locale(app()->getLocale())->isoFormat('D MMM')])])->filter()->implode(' · ') }}</small></div>
                    @if ($r['may'])<div class="vs-act">
                        @if ($told)<span class="vs-ok" style="align-self:center"><i class="fas fa-check"></i> @lang('visiting.told')</span>@endif
                        @if ($r['day'])
                            <button type="button" class="btn btn-primary vs-book" data-url="{{ url('clinic/appointments/waits/' . $w->id . '/book') }}" data-doctor="{{ $id }}" data-name="{{ $w->name }}" data-contact="{{ $w->contact_id }}" data-days="{{ json_encode(array_map(fn ($d) => ['d' => $d['date']->toDateString(), 'w' => $V::dayWords($d['date'])], $r['days'])) }}">@lang('visiting.book')</button>
                            @if ($link = $V::waitLink($w, $r['day'], $r['name'], $r['specialty']))<a class="btn btn-default" target="_blank" rel="noopener" href="{{ $link }}" data-told="{{ url('clinic/appointments/waits/' . $w->id . '/told') }}"><i class="fab fa-whatsapp" style="color:#16a34a"></i> @lang('visiting.tell')</a>@endif
                            @if (! $told)<form method="POST" action="{{ url('clinic/appointments/waits/' . $w->id . '/told') }}">@csrf<button class="btn btn-default">@lang('visiting.by_phone')</button></form>@endif
                        @endif
                        <form method="POST" action="{{ url('clinic/appointments/waits/' . $w->id . '/close') }}">@csrf<button class="btn btn-default">@lang('visiting.no_more')</button></form>
                    </div>@endif</div>
            @empty
                <p class="vs-sub">@lang('visiting.nobody')</p>
            @endforelse
        </div>
    @endforeach

    @if ($all)
        <div class="vs-card"><h3>@lang('visiting.add')</h3><p class="vs-sub">@lang('visiting.add_h')</p>
            <form method="POST" action="{{ url('clinic/appointments/waits') }}" id="vs_add">@csrf
                <div class="vs-form">
                    <div><label for="vs_doc">@lang('visiting.doctor') *</label><select name="doctor_id" id="vs_doc" class="form-control" required><option value="">@lang('visiting.choose')</option>@foreach ($all as $id => $nm)<option value="{{ $id }}" {{ old('doctor_id') == $id ? 'selected' : '' }}>{{ $nm }}</option>@endforeach</select></div>
                    <div><label for="vs_pat">@lang('visiting.patient')</label><select name="contact_id" id="vs_pat" class="form-control" style="width:100%"></select></div>
                    <div><label for="vs_name">@lang('visiting.or_name')</label><input name="name" id="vs_name" class="form-control" maxlength="150" value="{{ old('name') }}"></div>
                    <div><label for="vs_phone">@lang('visiting.phone')</label><input name="phone" id="vs_phone" type="tel" class="form-control" maxlength="40" value="{{ old('phone') }}"></div>
                    <div><label for="vs_note">@lang('visiting.note')</label><input name="note" id="vs_note" class="form-control" maxlength="300" value="{{ old('note') }}"></div>
                    <div><button class="btn btn-primary" style="min-height:42px">@lang('visiting.add_b')</button></div>
                </div>
            </form></div>
    @endif
</section>

<div class="modal fade" id="vs_modal" tabindex="-1" role="dialog" aria-labelledby="vs_t"><div class="modal-dialog" role="document"><form method="POST" class="modal-content" id="vs_form">@csrf
    <div class="modal-header"><button type="button" class="close" data-dismiss="modal" aria-label="{{ __('messages.close') }}">&times;</button><h4 class="modal-title" id="vs_t"></h4></div>
    <div class="modal-body">
        <div class="form-group" id="vs_who"><label for="vs_file">@lang('visiting.file') *</label><select name="contact_id" id="vs_file" class="form-control" style="width:100%"></select><p class="help-block">@lang('visiting.file_h') <a href="{{ action([\App\Http\Controllers\PatientController::class, 'create']) }}" target="_blank">@lang('visiting.file_new')</a></p></div>
        <div class="form-group"><label for="vs_day">@lang('visiting.day') *</label><select name="date" id="vs_day" class="form-control" required></select></div>
        <div class="form-group"><label for="vs_time">@lang('visiting.time') *</label><select name="start" id="vs_time" class="form-control" required></select></div>
    </div>
    <div class="modal-footer"><button type="button" class="btn btn-default" data-dismiss="modal">@lang('messages.cancel')</button><button class="btn btn-primary" id="vs_go">@lang('visiting.book')</button></div>
</form></div></div>
@endsection

@section('javascript')
<script>
    $(function () {
        var T = {!! json_encode(['wait' => __('clinic.appt_slots_loading'), 'none' => __('clinic.appt_no_free_slots'), 'for' => __('visiting.book_for')]) !!}, doc = null, seq = 0;
        function look(parent) { return { dropdownParent: parent, allowClear: true, ajax: { url: '{{ route('patients.search') }}', dataType: 'json', delay: 250, data: function (p) { return { q: p.term }; }, processResults: function (d) { return { results: d.results }; } }, minimumInputLength: 1, placeholder: @json(__('lang_v1.search_patient')), width: '100%' }; }
        $('#vs_pat').select2(look($(document.body))); $('#vs_file').select2(look($('#vs_modal')));
        // the WhatsApp message is opened: the person counts as told
        $(document).on('click', '[data-told]', function () { var a = $(this); $.post(a.data('told'), { _token: '{{ csrf_token() }}' }).done(function () { if (! a.siblings('.vs-ok').length) { a.before($('<span class="vs-ok" style="align-self:center">').text(@json(__('visiting.told')))); a.siblings('form').filter(function () { return /told$/.test(this.action); }).remove(); } }); });
        function times() {
            var mine = ++seq, s = $('#vs_time').empty().append($('<option value="">').text(T.wait)); $('#vs_go').prop('disabled', true);
            $.get('{{ action([$A, 'freeSlots']) }}', { doctor_id: doc, date: $('#vs_day').val() }).done(function (d) {
                if (mine !== seq) { return; }
                s.empty(); if (! d.slots.length) { s.append($('<option value="">').text(T.none)); return; }
                d.slots.forEach(function (x) { s.append($('<option>').val(x.start).text(x.start + ' – ' + x.end)); }); $('#vs_go').prop('disabled', false);
            }).fail(function () { if (mine === seq) { s.empty().append($('<option value="">').text(T.none)); } });
        }
        $('#vs_day').on('change', times);
        $(document).on('click', '.vs-book', function () {
            var b = $(this); doc = b.data('doctor'); $('#vs_form').attr('action', b.data('url')); $('#vs_t').text(T['for'].replace(':name', b.data('name')));
            $('#vs_who').toggle(! b.data('contact')); $('#vs_file').prop('disabled', !! b.data('contact')).prop('required', ! b.data('contact')).val(null).trigger('change');
            var s = $('#vs_day').empty(); b.data('days').forEach(function (d) { s.append($('<option>').val(d.d).text(d.w)); }); times(); $('#vs_modal').modal('show');
        });
    });
</script>
@endsection
