{{-- elsewhere (the consultation, the stay in bed): this patient was operated, how is the wound. $contact_id, $bid, $sheet --}}
@if (\App\Utils\WoundCare::on($bid) && \App\Utils\WoundCare::maySee())
    @foreach (\App\Utils\WoundCare::live($bid, $contact_id, true) as $wx)
        @php $wx_red = $wx['s']['st'] === 'treat' || $wx['s']['st'] === 'judge'; @endphp
        <div class="wd-strip" style="margin:10px 0;padding:10px 14px;border-radius:10px;border:1px solid {{ $wx_red ? '#fecdca' : '#c7d2fe' }};background:{{ $wx_red ? '#fef3f2' : '#eef2ff' }};display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center">
            <i class="fas fa-band-aid" aria-hidden="true"></i> <b>{{ __('wound.strip', ['op' => $wx['b']->done_name ?: $wx['b']->procedure_name, 'n' => \App\Utils\WoundCare::days($wx['b'])]) }}</b> <span>{{ \App\Utils\WoundCare::line($wx['b'], $wx['s']) }}</span>
            <span style="margin-left:auto;display:inline-flex;gap:6px;flex-wrap:wrap">@if (! empty($sheet))<a href="{{ url('theatre/' . $wx['b']->id . '/wound/paper') }}" target="_blank" class="btn btn-sm btn-default"><i class="fas fa-print" aria-hidden="true"></i> @lang('wound.paper')</a>@endif <a href="{{ url('theatre/' . $wx['b']->id) }}#th_wound" target="_blank" class="btn btn-sm btn-primary">{{ __(\App\Utils\WoundCare::mayWrite() ? 'wound.do_look' : 'theatre.adm_open') }}</a></span>
        </div>
    @endforeach
@endif
