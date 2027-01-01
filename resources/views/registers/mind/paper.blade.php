{{-- the person's own plan for hard days: nothing on it says what it is about, nor which service wrote it --}}
@php $M = \App\Utils\MindCare::class; $phone = optional(\App\BusinessLocation::where('business_id', $business->id)->first())->mobile ?: str_repeat('.', 30); @endphp
@include('medicine_chart.print_head', ['title' => __('mind.pp_title'), 'sub' => today()->format('d/m/Y'), 'back' => url('registers/mind/' . $f->id), 'land' => false])
<div class="bar no-print"><a href="{{ url('registers/mind/' . $f->id . '/paper?lang=' . __('theatre.p_other_lang')) }}">@lang('theatre.p_lang')</a></div>
<style>.pb { font-size: 16px; line-height: 1.55; } .pb h2 { font-size: 17px; margin: 18px 0 4px; } .pb p { white-space: pre-line; margin: 0; }</style>
<div class="pb"><p><b>{{ $p->name }}</b></p>
    @foreach ($M::PLAN as $i => $k)@if (! empty($f->plan[$k]))<h2>{{ __('mind.pl_' . $k) }}</h2><p>{{ $f->plan[$k] }}</p>@endif @endforeach
    <h2>@lang('mind.pp_danger')</h2><p>{{ __('mind.pp_danger_h', ['clinic' => $business->name, 'phone' => $phone]) }}</p>@if ($f->next_on)<h2>@lang('mind.f_next')</h2><p>{{ $f->next_on->format('d/m/Y') }}</p>@endif
</div>
</body></html>
