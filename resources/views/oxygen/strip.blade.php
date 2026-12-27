{{-- in the consultation: this patient is on oxygen. $bid, $contact_id --}}
@php $O = \App\Utils\OxygenCare::class; @endphp
@if ($O::on($bid) && $O::maySee())
    @foreach ($O::ofPatient($bid, $contact_id) as $ox)
        @continue($ox->ended_at)
        @php $oxs = $O::state($ox); $ox_red = collect($oxs['alerts'])->contains('red', true); @endphp
        <div class="ox-strip" style="margin:10px 0;padding:10px 14px;border-radius:10px;border:1px solid {{ $ox_red ? '#fecdca' : '#a5f3fc' }};background:{{ $ox_red ? '#fef3f2' : '#ecfeff' }};display:flex;flex-wrap:wrap;gap:8px 12px;align-items:center">
            <i class="fas fa-lungs" aria-hidden="true"></i> <b>{{ __('oxygen.on_oxygen') }}: {{ $O::line($ox, $oxs) }}</b> <span>@if ($oxs['spo2']){{ __('oxygen.blood') }} {{ $oxs['spo2']['v'] }} % ({{ $O::clock($oxs['spo2']['at']) }}), @endif{{ __('oxygen.target', ['min' => $ox->target_min, 'max' => $ox->target_max]) }}{{ $ox->ordered_by ? '' : ' · ' . __('oxygen.no_order') }}</span>
            <a href="{{ $O::url($ox) }}" target="_blank" class="btn btn-sm btn-primary" style="margin-left:auto">{{ __($ox->ordered_by || ! $O::mayOrder() ? 'theatre.adm_open' : 'oxygen.do_order') }}</a>
        </div>
    @endforeach
@endif
