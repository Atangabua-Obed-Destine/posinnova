{{-- the blood of a patient, on the stay or the operation ($contact_id, $booking_id) --}}
@if (\App\Utils\BloodBank::on(session('user.business_id')) && \App\Utils\BloodCare::maySee())
    @foreach (\App\Utils\BloodCare::ofPatient(session('user.business_id'), $contact_id) as $br)
        @php
            $bc = \App\Utils\BloodCare::count($br);
            $run = $br->issues->where('status', 'running');
            $due = $run->contains(fn ($i) => \App\Utils\BloodCare::nextReading($i)->lte(now()));
            $hot = $due || ($br->status === 'open' && $bc['kept']) || $br->issues->where('status', 'out')->isNotEmpty();
        @endphp
        @continue($br->status === 'cancelled' && ! $br->issues->whereNotNull('started_at')->count())
        <div class="adm-blood" style="margin-top:10px;padding:10px 14px;border-radius:10px;border:1px solid {{ $hot ? '#f0b429' : '#fecdca' }};background:{{ $hot ? '#fff8e6' : '#fff6f5' }};display:flex;flex-wrap:wrap;gap:6px 12px;align-items:center">
            <i class="fas fa-tint" style="color:#b42318" aria-hidden="true"></i> <b>{{ trans_choice('blood.bags', $br->units, ['n' => $br->units]) }} · {{ __('blood.p_' . $br->product) }}</b>
            @if ($run->isNotEmpty())<span class="label label-info">{{ __('blood.runs_since', ['time' => $run->first()->started_at->format('H:i')]) }}</span>@if ($due)<b style="color:#b42318">@lang('blood.signs_due')</b>@endif
            @elseif ($br->status === 'done')<span class="label label-success">@lang('blood.rs_done')</span>
            @elseif ($bc['kept'])<span class="label label-success">{{ trans_choice('blood.n_kept', $bc['kept'], ['n' => $bc['kept']]) }}</span>@if ($bc['left'])<span>{{ trans_choice('blood.n_left', $bc['left'], ['n' => $bc['left']]) }}</span>@endif
            @else<span class="label label-default">@lang('blood.asked_waiting')</span>@endif
            @if ($br->issues->whereNotNull('reaction_at')->isNotEmpty())<b style="color:#b42318">@lang('blood.reaction')</b>@endif
            <a href="{{ url('blood-bank/requests/' . $br->id) }}" class="btn btn-sm {{ $hot ? 'btn-primary' : 'btn-default' }}" style="margin-left:auto">@lang('theatre.adm_open')</a>
        </div>
    @endforeach
@endif
