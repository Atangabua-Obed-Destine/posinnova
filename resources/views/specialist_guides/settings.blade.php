{{-- the fields of a guide: $g (or null), $super, $names --}}
@include('registers.partials.f', ['k' => 'name', 'label' => __('sguide.f_name'), 'v' => optional($g)->name, 'need' => 1, 'max' => 150, 'pre' => 'sg', 'hint' => __('sguide.f_name_x')])
@include('registers.partials.f', ['k' => 'subtitle', 'label' => __('sguide.f_subtitle'), 'v' => optional($g)->subtitle, 'max' => 200, 'pre' => 'sg', 'hint' => __('sguide.f_subtitle_x')])
@include('registers.partials.f', ['k' => 'about', 'type' => 'area', 'label' => __('sguide.f_about'), 'v' => optional($g)->about, 'pre' => 'sg', 'rows' => 3])
<div class="row"><div class="col-sm-6">@include('registers.partials.f', ['k' => 'phone', 'type' => 'tel', 'label' => __('sguide.f_phone_guide'), 'v' => optional($g)->phone, 'max' => 40, 'pre' => 'sg'])</div>
    <div class="col-sm-6"><div class="form-group"><label for="sg_colour">@lang('sguide.f_colour')</label><input type="color" name="colour" id="sg_colour" value="{{ optional($g)->colour ?: '#0e7490' }}" class="form-control" style="max-width:90px;padding:4px"></div></div></div>
<div class="form-group" data-f="logo"><label for="sg_logo">@lang('sguide.f_logo')</label><input type="file" name="logo" id="sg_logo" accept="image/png,image/jpeg,image/webp"><div class="err" role="alert"></div></div>
@if ($super)
    @include('registers.partials.f', ['k' => 'slug', 'label' => __('sguide.f_slug'), 'v' => optional($g)->slug, 'max' => 80, 'pre' => 'sg', 'help' => __('sguide.f_slug_h', ['url' => url('guide')])])
    @include('registers.partials.f', ['k' => 'managers', 'label' => __('sguide.f_managers'), 'v' => $names ?? '', 'max' => 400, 'pre' => 'sg', 'help' => __('sguide.f_managers_h')])
@endif
<label style="font-weight:600"><input type="checkbox" name="is_public" value="1" {{ optional($g)->is_public ? 'checked' : '' }} style="width:20px;height:20px;vertical-align:-5px"> @lang('sguide.f_public')</label>
