{{-- the wound, on the page of the operation ($b) --}}
@php
    $W = \App\Utils\WoundCare::class;
    $b->loadMissing($W::WITH);
    $wd_s = $W::state($b);
    $wd_bed = $W::inBed($b->business_id, [$b->contact_id])[$b->contact_id] ?? null;
@endphp
<div class="th-card {{ in_array($wd_s['st'], ['judge', 'treat'], true) ? 'warn' : '' }}" id="th_wound">
    <h3><i class="fas fa-band-aid" aria-hidden="true"></i> @lang('wound.title')
        <span class="go">@if ($W::follows($b))<a href="{{ url('theatre/' . $b->id . '/wound/paper') }}" target="_blank" class="btn btn-default btn-sm" id="wd_paper"><i class="fas fa-print" aria-hidden="true"></i> @lang('wound.paper')</a>@endif</span></h3>
    @include('theatre.wounds.row', ['where' => 'op', 's' => $wd_s, 'bed' => $wd_bed])
</div>
