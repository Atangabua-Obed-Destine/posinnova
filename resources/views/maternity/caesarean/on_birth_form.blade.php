{{-- PosInnova: on the form of a birth: the caesarean it is written from ($cs), or one found without its birth ($cs_found) --}}
@if (! empty($cs))
    @php $cs_had = \App\Utils\CaesareanCare::births($cs); @endphp
    <input type="hidden" name="theatre_booking_id" value="{{ $cs->id }}">
    <div class="alert alert-info" id="del_cs"><b><i class="fa fa-procedures"></i> {{ __('caesar.form_of', ['ref' => $cs->ref_no, 'time' => $cs->started_at ? $cs->started_at->format('d/m/Y H:i') . ($cs->ended_at ? ' – ' . $cs->ended_at->format('H:i') : '') : $cs->scheduled_at->format('d/m/Y H:i')]) }}</b>
        <div>@lang('caesar.form_bill')</div>
        @if ($cs_had->isNotEmpty())
            <div style="margin-top:8px"><b>{{ __('caesar.form_already', ['list' => \App\Utils\CaesareanCare::babies($cs_had)]) }}</b>
                <label style="display:block;margin-top:6px"><input type="checkbox" name="another_baby" value="1" id="del_another" {{ old('another_baby') || request('another') ? 'checked' : '' }}> @lang('caesar.form_another')</label></div>
        @endif
    </div>
@elseif (! empty($cs_found))
    <div class="alert alert-warning" id="del_cs_found"><i class="fa fa-procedures"></i> {{ __('caesar.form_found', ['time' => $cs_found->started_at->format('d/m H:i')]) }}
        <a class="btn btn-default btn-sm" style="color:#1f2937;text-decoration:none;margin-left:8px" href="{{ url('deliveries/create') . '?' . http_build_query(['theatre_booking_id' => $cs_found->id]) }}">@lang('caesar.form_use')</a></div>
@endif
