{{-- what was found at a health campaign, on the pages of the patient: $who (Contact). Nothing about HIV: where the campaign had that test, its name is not said either --}}
@php $K = \App\Utils\Campaigns::class; $cb = session('user.business_id'); $cu = auth()->user(); @endphp
@if (! empty($who) && $K::on($cb) && ($cu->can('visit.record_vitals') || $cu->can('consultation.create') || $cu->can('nursing.chart_vitals')))
    @foreach (\App\CampaignPerson::forBusiness($cb)->with('campaign')->where('contact_id', $who->id)->whereNotNull('results')->where('seen_on', '>=', today()->subDays(365)->toDateString())->orderByDesc('seen_on')->limit(3)->get() as $cp)
        <div class="cam-of" style="margin-top:10px;padding:10px 14px;border-radius:10px;border:1px solid {{ $cp->flags ? '#f0b429' : '#bae6fd' }};background:{{ $cp->flags ? '#fff8e6' : '#f0f9ff' }}"><i class="fas fa-bullhorn" style="color:{{ $cp->flags ? '#b54708' : '#0369a1' }}" aria-hidden="true"></i>
            <b>{{ __('campaign.seen_outside', ['date' => $cp->seen_on->format('d/m/Y')]) }}{{ $cp->campaign->has('hiv') ? '' : ' (' . $cp->campaign->name . ')' }}</b>
            @foreach ($cp->results as $k => $r)@if ($t = $cp->campaign->test($k))<span style="margin-left:10px;{{ in_array($k, (array) $cp->flags, true) ? 'color:#b42318' : '' }}">{{ $K::testName($t) }}: <b>{{ $K::words($t, $r) }}</b></span>@endif @endforeach{{ $cp->note ? ' · ' . $cp->note : '' }}</div>
    @endforeach
@endif
