{{-- on the page of a stay, a visit, a discharge: the oxygen of this patient. $bid, $contact_id, $adm | $visit, $only (the one running only) --}}
@php $O = \App\Utils\OxygenCare::class; @endphp
@if ($O::on($bid) && $O::maySee() && $O::used($bid))
    @php
        $ox_l = $O::ofPatient($bid, $contact_id, optional($adm)->id, optional($visit)->id);
        $ox_now = $ox_l->whereNull('ended_at'); $ox_old = empty($only) ? $ox_l->whereNotNull('ended_at') : collect();
        $ox_can = empty($only) && $ox_now->isEmpty() && $O::mayGive() && ($adm ? $adm->status === 'active' : ($visit && $visit->status === 'open' && $visit->type === 'emergency'));
    @endphp
    @if ($ox_now->isNotEmpty() || $ox_old->isNotEmpty() || $ox_can)
        @include('oxygen.style')
        <div id="oxygen" style="margin-top:10px">
            @foreach ($ox_now as $c)@include('oxygen.row', ['c' => $c, 's' => $O::state($c), 'board' => 0])@endforeach
            @if ($ox_can || $ox_old->isNotEmpty())
                <div style="padding:10px 14px;border-radius:10px;border:1px solid #e5e7eb;background:#fff;margin-bottom:10px">
                    <div style="display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center"><i class="fas fa-lungs" style="color:#0e7490" aria-hidden="true"></i> <b>@lang('oxygen.title')</b>
                        <span class="mc-mute">@if ($ox_now->isNotEmpty())@lang('oxygen.earlier')@elseif ($ox_old->isEmpty())@lang('oxygen.not_on')@else{{ __('oxygen.was_on', ['time' => $O::clock($ox_old->first()->ended_at), 'why' => __('oxygen.end_' . $ox_old->first()->end_why)]) }}@endif</span>
                        @if ($ox_can)<button type="button" class="btn btn-sm btn-default ox-w" style="margin-left:auto;min-height:40px" id="ox_give" data-th-open="ox_start" data-url="{{ url('oxygen/start') }}" data-v="{{ json_encode(['key' => $adm ? 'a' . $adm->id : 'v' . $visit->id, 'ward' => (int) optional($adm)->ward_id, 'who' => '', 'goal' => $O::goalFor($bid, $contact_id)]) }}"><i class="fas fa-plus" aria-hidden="true"></i> @lang('oxygen.do_start')</button>@endif</div>
                    @foreach ($ox_old as $c)<details style="margin-top:6px"><summary style="cursor:pointer;color:#0e7490;font-weight:600">{{ $c->started_at->format('d/m H:i') }} → {{ $c->ended_at->format('d/m H:i') }} · {{ __('oxygen.end_' . $c->end_why) }}{{ $c->end_note ? ': ' . $c->end_note : '' }}</summary>@include('oxygen.history') <a href="{{ url('oxygen/courses/' . $c->id . '/sheet') }}" target="_blank"><i class="fas fa-print" aria-hidden="true"></i> @lang('oxygen.sheet')</a></details>@endforeach
                </div>
            @endif
        </div>
        @if ($O::mayGive() && ($ox_now->isNotEmpty() || $ox_can))@include('oxygen.windows', ['care' => null]) @include('theatre.partials.js')@endif
    @endif
@endif
