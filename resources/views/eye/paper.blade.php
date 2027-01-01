{{-- glasses: for any optician | sight: the result of the exam --}}
@php $E = \App\Utils\EyeCare::class; $R = \App\Utils\Registers::class; $phone = optional(\App\BusinessLocation::where('business_id', $business->id)->first())->mobile; $n = fn ($v) => $E::power($v); @endphp
@include('medicine_chart.print_head', ['title' => __('eye.pp_' . $what . '_t'), 'sub' => collect([$x->seen_on->format('d/m/Y'), $phone])->filter()->implode(' · '), 'back' => url('eyes/' . $p->id), 'land' => false])
<div class="bar no-print"><a href="{{ url('eyes/exams/' . $x->id . '/paper/' . $what . '?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pb { font-size: 15px; line-height: 1.5; } .pb table td, .pb table th { font-size: 15px; padding: 9px 10px; } .pb .rx td { font-size: 18px; font-weight: 700; text-align: center; } .pb .rx th { text-align: center; }</style>
<div class="pb">
    <p style="margin:12px 0"><b style="font-size:17px">{{ $p->name }}</b> {{ $R::line($p, false) }}</p>
    @if ($what === 'glasses')
        <table class="rx"><tr><th></th><th>@lang('eye.f_sph')</th><th>@lang('eye.f_cyl')</th><th>@lang('eye.f_axis')</th><th>@lang('eye.f_add')</th>@if ($x->prism_r || $x->prism_l)<th>@lang('eye.f_prism')</th>@endif</tr>
            @foreach (['r', 'l'] as $e)<tr><th>{{ __('eye.eye_' . $e) }}</th><td>{{ $n($x->{"sph_$e"}) }}</td><td>{{ $x->{"cyl_$e"} ? $n($x->{"cyl_$e"}) : '–' }}</td><td>{{ $x->{"cyl_$e"} ? $x->{"axis_$e"} . '°' : '–' }}</td><td>{{ $x->{"add_$e"} ? $n($x->{"add_$e"}) : '–' }}</td>@if ($x->prism_r || $x->prism_l)<td>{{ $x->{"prism_$e"} ? ($x->{"prism_$e"} + 0) . ' Δ ' . __('eye.b_' . $x->{"base_$e"}) : '–' }}</td>@endif</tr>@endforeach</table>
        <table style="margin-top:12px"><tr><th style="width:38%">@lang('eye.f_pd')</th><td>{{ $x->pd ? ($x->pd + 0) . ' mm' : __('eye.pd_measure') }}</td></tr><tr><th>@lang('eye.f_use')</th><td>{{ __('eye.u_' . $x->for_what) }}</td></tr>@if ($x->lens)<tr><th>@lang('eye.f_lens')</th><td>{{ collect(explode(',', $x->lens))->map(fn ($k) => __('eye.l_' . $k))->implode(', ') }}</td></tr>@endif<tr><th>@lang('eye.good_until')</th><td>{{ $x->until_on->format('d/m/Y') }}</td></tr></table>
    @else
        <table><tr><th></th><th>@lang('eye.eye_r')</th><th>@lang('eye.eye_l')</th></tr>@foreach (['va', 'own', 'pin', 'best'] as $k)@if ($x->{$k . '_r'} || $x->{$k . '_l'})<tr><th>{{ __('eye.f_' . $k) }}</th><td>{{ $E::sight($x->{$k . '_r'}) }}</td><td>{{ $E::sight($x->{$k . '_l'}) }}</td></tr>@endif @endforeach @if ($x->near_r || $x->near_l)<tr><th>@lang('eye.f_near')</th><td>{{ $E::near($x->near_r) }}</td><td>{{ $E::near($x->near_l) }}</td></tr>@endif @if ($x->iop_r !== null || $x->iop_l !== null)<tr><th>@lang('eye.f_iop')</th><td>{{ $x->iop_r !== null ? ($x->iop_r + 0) . ' mmHg' : '' }}</td><td>{{ $x->iop_l !== null ? ($x->iop_l + 0) . ' mmHg' : '' }}</td></tr>@endif @if ($x->glasses)<tr><th>@lang('eye.glasses')</th><td>{{ $E::lensWords($x, 'r') }}</td><td>{{ $E::lensWords($x, 'l') }}</td></tr>@endif</table>
    @endif
    @if ($x->advice)<p style="white-space:pre-line"><b>@lang('eye.f_advice')</b> {{ $x->advice }}</p>@endif @if ($what === 'sight' && $x->next_on)<p><b>@lang('eye.f_next'):</b> {{ $x->next_on->format('d/m/Y') }}</p>@endif
    <p style="margin-top:46px;text-align:right">{{ trim((string) optional($x->by)->user_full_name) }}<br><span class="mute">@lang('eye.sign_stamp')</span></p>
</div>
</body></html>
