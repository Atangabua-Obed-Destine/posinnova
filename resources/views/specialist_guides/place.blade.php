{{-- the fields of a hospital: $p (or null) --}}
@php $x = 'pl' . (optional($p)->id ?: 'n'); @endphp
@include('registers.partials.f', ['k' => 'name', 'label' => __('sguide.f_place'), 'v' => optional($p)->name, 'need' => 1, 'max' => 150, 'pre' => $x])
@include('registers.partials.f', ['k' => 'town', 'label' => __('sguide.f_town'), 'v' => optional($p)->town, 'max' => 100, 'pre' => $x, 'help' => __('sguide.f_town_h')])
<div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('sguide.f_phone'), 'v' => optional($p)->phone, 'max' => 40, 'pre' => $x])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'whatsapp', 'type' => 'tel', 'label' => __('sguide.f_whatsapp'), 'v' => optional($p)->whatsapp, 'max' => 40, 'pre' => $x])</div></div>
@include('registers.partials.f', ['k' => 'map_url', 'label' => __('sguide.f_map'), 'v' => optional($p)->map_url, 'max' => 500, 'pre' => $x, 'help' => __('sguide.f_map_h')])
