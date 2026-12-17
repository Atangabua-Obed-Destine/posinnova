{{-- somebody who has no file yet --}}
@component('blood.partials.win', ['id' => 'w_newp', 'title' => __('reg.person_new'), 'url' => url('registers/vaccines/new'), 'save' => __('messages.save'), 'cls' => 'btn-success'])
    <p class="mc-mute" style="margin-top:0">@lang('reg.person_new_h')</p>
    @include('registers.partials.f', ['k' => 'name', 'label' => __('reg.f_name'), 'need' => 1, 'max' => 150, 'pre' => 'np'])
    <div class="row"><div class="col-sm-6">@include('registers.partials.chips', ['k' => 'sex', 'q' => __('reg.pp_sex'), 'opts' => ['M' => __('reg.sex_M'), 'F' => __('reg.sex_F')], 'v' => null, 'plain' => 1, 'need' => 1])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'born', 'type' => 'date', 'label' => __('reg.f_born'), 'need' => 1, 'upto' => today()->toDateString(), 'pre' => 'np'])</div></div>
    <div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'guardian', 'label' => __('reg.f_guardian'), 'max' => 150, 'pre' => 'np'])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('reg.f_phone'), 'max' => 40, 'pre' => 'np'])</div></div>
    <div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'address', 'label' => __('reg.f_address'), 'max' => 150, 'pre' => 'np'])</div><div class="col-sm-6">@include('registers.partials.f', ['k' => 'card_no', 'label' => __('reg.f_card_no'), 'max' => 40, 'pre' => 'np'])</div></div>
@endcomponent
