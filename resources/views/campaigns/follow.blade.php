@extends('layouts.app')
@section('title', __('campaign.tab_follow'))

@section('content')
@include('theatre.partials.style')
@include('campaigns.style')
@php $K = \App\Utils\Campaigns::class; $q = fn ($s) => url('campaigns/follow') . '?' . http_build_query(array_filter(['show' => $s, 'campaign' => optional($only)->id])); @endphp
<section class="content-header"><h1 class="tw-text-xl md:tw-text-3xl tw-font-bold tw-text-black">@lang('campaign.tab_follow') @if ($only)<small>{{ $only->name }}</small>@endif</h1></section>
<section class="content th-page" id="cam_follow">
    @include('campaigns.tabs', ['on' => 'follow'])
    <div class="th-bar no-print">@foreach (array_merge(['wait', 'soon', 'came', 'ended'], $keeper ? ['confirm'] : []) as $s)<a class="btn {{ $show === $s ? 'btn-primary' : 'btn-default' }}" href="{{ $q($s) }}">{{ __('campaign.sh_' . $s) }}</a>@endforeach
        @if ($show !== 'confirm')<form method="GET" style="display:contents"><input type="hidden" name="show" value="{{ $show }}"><select name="campaign" class="form-control push" style="width:auto;max-width:100%;min-height:42px" onchange="this.form.submit()" aria-label="@lang('campaign.menu')"><option value="">@lang('campaign.every')</option>@foreach ($camps as $id => $nm)<option value="{{ $id }}" {{ optional($only)->id === $id ? 'selected' : '' }}>{{ $nm }}</option>@endforeach</select></form>@endif</div>
    <p class="mc-mute">{{ __('campaign.sh_' . $show . '_h') }}</p>
    <div class="th-card">@forelse ($list as $p)
        @php $why = $K::reasons($p, $keeper); $wa = $p->contact_id || $p->outcome ? null : $K::message($p, $business); $last = collect($p->calls)->last(); $pu = url('campaigns/' . $p->campaign_id . '/people/' . $p->id); @endphp
        <div class="bl-line" id="cp{{ $p->id }}"><div class="m"><b>{{ $K::slip($p->campaign, $p->form_no) }}</b> {{ $p->name ?: ($p->patient && $p->contact_id ? '' : __('campaign.no_name')) }} @if ($p->urgent && ! $p->contact_id && ! $p->outcome)<span class="th-tag r">@lang('campaign.soon')</span>@endif <span class="mc-mute">{{ collect([$p->sex ? __('reg.sex_' . $p->sex) : null, $K::age($p->age_months)])->filter()->implode(' · ') }}</span>
            <div>@foreach ($why as [$t, $r])<span class="mc-red" style="margin-right:12px">{{ $t }}{{ $r !== '' ? ': ' : '' }}<b>{{ $r }}</b></span>@endforeach</div>
            <div class="mc-mute">{{ $p->campaign->name }} · {{ $p->seen_on->format('d/m/Y') }}{{ $p->phone ? ' · ' . $p->phone : '' }}{{ $p->phone && $p->may_call === false ? ' (' . __('campaign.no_calls') . ')' : '' }}</div>
            @if ($last)<div>{{ \Carbon\Carbon::parse($last['at'])->format('d/m H:i') }}, {{ $who[$last['by']] ?? '' }}: {{ collect([isset($last['how']) ? __('campaign.c_' . $last['how']) : null, isset($last['end']) ? __('campaign.o_' . $last['end']) : null, $last['note'] ?? null])->filter()->implode(' · ') }}</div>@endif
            @if ($p->contact_id)<div class="mc-green">{{ __('campaign.came_on', ['date' => optional($p->arrived_at)->format('d/m/Y'), 'name' => optional($p->patient)->name]) }}</div>@endif</div>
            <div class="go">@if ($p->contact_id)@if ($show === 'confirm')<a class="btn btn-primary" href="{{ url('registers/hiv/tests') }}#w_test">@lang('campaign.write_test')</a>@endif @can('patient.view')<a class="btn btn-default" href="{{ url('patients/' . $p->contact_id) }}">@lang('campaign.the_file')</a>@endcan
                @elseif ($p->outcome)<button type="button" class="btn btn-default" data-th-post="{{ $pu }}/reopen">@lang('campaign.back_list')</button>
                @else @if ($p->phone && $p->may_call)<a class="btn btn-default" href="tel:{{ preg_replace('/[^+\d]/', '', $p->phone) }}"><i class="fas fa-phone" aria-hidden="true"></i> @lang('campaign.call')</a>@endif @if ($wa)<a class="btn btn-default" href="{{ $wa }}" target="_blank" rel="noopener"><i class="fab fa-whatsapp" aria-hidden="true"></i> WhatsApp</a>@endif<button type="button" class="btn btn-primary" data-th-open="w_c{{ $p->id }}">@lang('campaign.write_call')</button>@endif</div></div>
        @if (! $p->contact_id && ! $p->outcome)@component('blood.partials.win', ['id' => 'w_c' . $p->id, 'title' => $K::slip($p->campaign, $p->form_no) . ($p->name ? ' · ' . $p->name : ''), 'url' => $pu . '/call', 'save' => __('messages.save')])
            @include('registers.partials.chips', ['k' => 'how', 'q' => __('campaign.q_how'), 'opts' => collect($K::CALLS)->mapWithKeys(fn ($k) => [$k => __('campaign.c_' . $k)])->all(), 'v' => null, 'plain' => 1])
            @include('registers.partials.chips', ['k' => 'outcome', 'q' => __('campaign.q_end'), 'opts' => collect($K::OUTCOMES)->mapWithKeys(fn ($k) => [$k => __('campaign.o_' . $k)])->all(), 'v' => null, 'plain' => 1, 'help' => __('campaign.q_end_h')])
            @include('registers.partials.f', ['k' => 'note', 'label' => __('reg.f_note'), 'max' => 200, 'pre' => 'cc' . $p->id])@endcomponent @endif
    @empty<p class="text-center" style="padding:24px;margin:0"><b>@lang('reg.nothing')</b></p>@endforelse</div>@if ($show !== 'confirm'){{ $list->links() }}@endif
</section>
@include('registers.partials.js')
@endsection
