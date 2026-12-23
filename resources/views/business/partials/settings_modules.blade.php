<div class="pos-tab-content">
	<div class="row">
	@if(!empty($modules))
		{{-- PosInnova: on Business Lite, the features of Business Plus are shown with a lock --}}
		@php
			$pl_locked = \App\Utils\PlanLevel::lite(session('user.business_id')) ? array_intersect_key($modules, array_flip(\App\Utils\PlanLevel::PLUS_MODULES)) : [];
			$modules = array_diff_key($modules, $pl_locked);
		@endphp
		<h4>@lang('lang_v1.enable_disable_modules')</h4>
		@foreach($modules as $k => $v)
            <div class="col-sm-4">
                <div class="form-group">
                    <div class="checkbox">
                    <br>
                      <label>
                        {!! Form::checkbox('enabled_modules[]', $k,  in_array($k, $enabled_modules) , 
                        ['class' => 'input-icheck']); !!} {{$v['name']}}
                      </label>
                      @if(!empty($v['tooltip'])) @show_tooltip($v['tooltip']) @endif
                    </div>
                </div>
            </div>
        @endforeach
		@if ($pl_locked)
			<div class="col-sm-12" id="pl_locked" style="margin-top:22px;">
				<div style="border:1px solid #e4e7ec;border-radius:14px;padding:16px;background:#f9fafb;max-width:900px;">
					<b style="font-size:16px;">@lang('plans.locked_t')</b>
					<p style="color:#475467;margin:4px 0 10px;">@lang('plans.locked_s')</p>
					<div style="display:flex;flex-wrap:wrap;gap:8px;">
						@foreach ($pl_locked as $v)<span style="background:#fff;border:1px solid #d0d5dd;border-radius:999px;padding:5px 12px;color:#344054;"><i class="fas fa-lock" aria-hidden="true" style="color:#667085;font-size:12px;"></i> {{ $v['name'] }}</span>@endforeach
					</div>
					<a href="{{ url('business-plus') }}" class="tw-dw-btn tw-dw-btn-primary tw-text-white" style="margin-top:14px;">@lang('plans.ask_quote')</a>
				</div>
			</div>
		@endif
	@endif
	</div>
</div>