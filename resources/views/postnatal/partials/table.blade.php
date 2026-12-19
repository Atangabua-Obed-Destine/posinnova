{{--
    PosInnova after birth: the checks of one person, newest first; crossed-out ones struck through with the reason.
    $checks (all, oldest first), $born, $bw (birth weight, baby), $strike, $main
--}}
@php
    $P = \App\Utils\Postnatal::class;
    $live = $P::live($checks);
    $prev = [];
    foreach ($live as $i => $c) {
        $prev[$c->id] = $i > 0 ? $live[$i - 1] : null;
    }
    $deg = fn ($v) => rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    $o = fn ($f, $v) => __('postnatal.o_' . $f . '_' . $v);
@endphp
<div class="table-responsive"><table class="table table-bordered table-condensed lb-tbl">
    <thead><tr><th style="width:84px">@lang('postnatal.col_time')</th><th>@lang('postnatal.col_found')</th><th style="width:130px">@lang('postnatal.col_by')</th></tr></thead>
    <tbody>
    @forelse ($checks->sortByDesc(fn ($c) => $c->observed_at->format('YmdHis') . sprintf('%012d', $c->id)) as $c)
        @php
            $sig = $c->struck_at ? [] : $P::signs($c, $born, $bw ?? null);
            $wor = $c->struck_at ? [] : $P::worries($c, $prev[$c->id] ?? null, $born, $bw ?? null);
            $b = fn ($k, $t) => isset($sig[$k]) ? '<span class="lb-bad">' . e($t) . '</span>' : e($t);
            $parts = array_filter([
                $c->bp_systolic ? $b('bp', __('postnatal.f_bp') . ' ' . $c->bp_systolic . '/' . $c->bp_diastolic) : null,
                $c->pulse ? $b('pulse', ($c->who === 'baby' ? __('postnatal.f_b_pulse') : __('postnatal.f_pulse')) . ' ' . $c->pulse) : null,
                $c->temperature !== null ? $b('temp', $deg($c->temperature) . ' °C') : null,
                $c->weight ? $b('weight', $P::kg($c->weight) . ' kg') : null,
                $c->resp_rate ? $b('rr', __('postnatal.f_resp_rate') . ' ' . $c->resp_rate) : null,
                $c->bleeding ? $b('bleeding', __('postnatal.f_bleeding') . ': ' . $o('bleeding', $c->bleeding)) : null,
                $c->uterus ? $b('uterus', __('postnatal.f_uterus') . ': ' . $o('uterus', $c->uterus)) : null,
                $c->lochia ? $b('lochia', __('postnatal.f_lochia') . ': ' . $o('lochia', $c->lochia)) : null,
                $c->wound ? $b('wound', __('postnatal.f_wound') . ': ' . $o('wound', $c->wound)) : null,
                $c->breasts ? $b('breasts', __('postnatal.f_breasts') . ': ' . $o('breasts', $c->breasts)) : null,
                $c->urine ? $b('urine', __('postnatal.f_urine') . ': ' . $o('urine', $c->urine)) : null,
                $c->headache !== null ? $b('headache', __('postnatal.f_headache') . ': ' . __($c->headache ? 'postnatal.yes' : 'postnatal.no')) : null,
                $c->mood ? $b('mood', __('postnatal.f_mood') . ': ' . $o('mood', $c->mood)) : null,
                $c->calf ? $b('calf', __('postnatal.f_calf')) : null,
                $c->fp_method ? e(__('postnatal.fp_shown', ['m' => $o('fp_method', $c->fp_method)])) : null,
                $c->iron ? e(__('postnatal.f_iron')) : null,
                $c->feeding ? $b('feeding', __('postnatal.f_feeding') . ': ' . $o('feeding', $c->feeding)) : null,
                $c->activity ? $b('activity', __('postnatal.f_activity') . ': ' . $o('activity', $c->activity)) : null,
                $c->convulsions !== null ? $b('convulsions', __('postnatal.f_convulsions') . ': ' . __($c->convulsions ? 'postnatal.yes' : 'postnatal.no')) : null,
                $c->indrawing !== null ? $b('indrawing', __('postnatal.f_indrawing') . ': ' . __($c->indrawing ? 'postnatal.yes' : 'postnatal.no')) : null,
                $c->cord ? $b('cord', __('postnatal.f_cord') . ': ' . $o('cord', $c->cord)) : null,
                $c->jaundice ? $b('jaundice', __('postnatal.f_jaundice') . ': ' . $o('jaundice', $c->jaundice)) : null,
                $c->eyes ? $b('eyes', __('postnatal.f_eyes') . ': ' . $o('eyes', $c->eyes)) : null,
                $c->skin ? $b('skin', __('postnatal.f_skin') . ': ' . $o('skin', $c->skin)) : null,
                ($g = collect($P::B_GIVEN)->filter(fn ($k) => $c->$k)->map(fn ($k) => __('postnatal.f_' . $k))->implode(', ')) ? e($g) : null,
                $c->note ? '<i>' . e($c->note) . '</i>' : null,
            ]);
        @endphp
        <tr class="{{ $c->struck_at ? 'lb-struck' : '' }}" data-check="{{ $c->id }}">
            <td><b>{{ $c->observed_at->format('d/m H:i') }}</b><br><small class="text-muted">@lang('postnatal.v_' . $c->stage)</small></td>
            <td class="{{ $c->struck_at ? 'why' : '' }}">@if ($c->struck_at)<s>{!! implode(' · ', $parts) !!}</s>@else{!! implode(' · ', $parts) !!}@endif
                @if ($wor)<div class="lb-bad"><i class="fa fa-exclamation-triangle"></i> {{ implode(' · ', array_column($wor, 'text')) }}</div>@endif
                @if ($c->struck_at)<div>{{ __('postnatal.struck', ['name' => trim(optional($c->struckBy)->user_full_name), 'time' => $c->struck_at->format('d/m H:i'), 'reason' => $c->struck_reason]) }}</div>@endif
            </td>
            <td class="why">{{ trim(optional($c->recordedBy)->user_full_name) }}
                @if (! empty($strike) && ! $c->struck_at && ((int) $c->recorded_by === (int) auth()->id() || auth()->user()->hasRole('Admin#' . $c->business_id)))
                    <details class="lb-strike"><summary class="text-danger" style="cursor:pointer">@lang('postnatal.strike')</summary>
                        <form method="POST" action="{{ url('postnatal/' . $main->id . '/checks/' . $c->id . '/strike') }}">
                            @csrf
                            <input type="text" class="form-control input-sm" name="strike_reason" maxlength="191" placeholder="@lang('postnatal.strike_reason')" required minlength="3" style="margin:4px 0">
                            <button type="submit" class="btn btn-danger btn-xs">@lang('postnatal.strike_go')</button>
                        </form>
                    </details>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="3" class="text-muted">@lang('postnatal.no_checks')</td></tr>
    @endforelse
    </tbody>
</table></div>
