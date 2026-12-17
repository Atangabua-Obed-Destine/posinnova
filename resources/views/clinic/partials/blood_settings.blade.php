{{-- PosInnova: the blood bank (App\Utils\BloodBank): prices, low stock --}}
@if (! empty($s['sections']['blood']))
    @component('components.widget', ['class' => 'box-solid', 'title' => __('blood.set_title')])
        <p class="help-block" style="margin-top:0;">@lang('blood.set_help')</p>
        <div class="table-responsive"><table class="table" style="max-width:640px"><thead><tr><th></th><th>@lang('blood.set_full')</th><th>@lang('blood.set_less')</th></tr></thead><tbody>
            @foreach (array_keys(\App\Utils\BloodBank::PRODUCTS) as $bp)
                @php $bf = ((array) ($s['blood_fees'] ?? []))[$bp] ?? []; @endphp
                <tr><td><b>{{ __('blood.p_' . $bp) }}</b></td>
                    <td><input type="text" class="form-control input_number" name="blood_fees[{{ $bp }}][full]" value="{{ ! empty($bf['full']) ? $fmt($bf['full']) : '' }}" aria-label="{{ __('blood.p_' . $bp) }}, @lang('blood.set_full')"></td>
                    <td><input type="text" class="form-control input_number" name="blood_fees[{{ $bp }}][less]" value="{{ isset($bf['less']) ? $fmt($bf['less']) : '' }}" aria-label="{{ __('blood.p_' . $bp) }}, @lang('blood.set_less')"></td></tr>
            @endforeach
        </tbody></table></div>
        <div class="form-group"><label for="blood_min">@lang('blood.set_min')</label><input type="number" min="0" max="50" class="form-control" id="blood_min" name="blood_min" value="{{ $s['blood_min'] ?? 2 }}" style="max-width:120px"></div>
    @endcomponent
@endif
