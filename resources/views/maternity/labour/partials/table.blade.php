{{--
    PosInnova labour ward: every check as a line (crossed-out ones struck through with the reason). $w, $checks (all,
    oldest first), $newest (screen: newest first), $strike (the cross-out form), $paper.
--}}
@php
    $P = \App\Utils\Partograph::class;
    $paper = ! empty($paper);
    $live = $P::live($checks);
    $start = $P::activeStart($live);
    $rows = ! empty($newest) ? $checks->sortByDesc(fn ($c) => $c->observed_at->format('YmdHis') . sprintf('%012d', $c->id))->values() : $checks;
    $prevOf = [];
    foreach ($live as $i => $c) {
        $prevOf[$c->id] = $i > 0 ? $live[$i - 1] : null;
    }
    $oneDay = $checks->every(fn ($c) => $c->observed_at->isSameDay($w->started_at));
    $b = fn ($sig, $k, $v) => isset($sig[$k]) ? '<span class="lb-bad">' . e($v) . ($paper ? ' !' : '') . '</span>' : e($v);
@endphp
<div class="table-responsive"><table class="table table-bordered table-condensed lb-tbl" id="lbr_table">
    <thead><tr>
        <th style="width:64px">@lang('labour.col_time')</th><th>@lang('labour.col_baby')</th><th>@lang('labour.col_cervix')</th>
        <th>@lang('labour.col_ctx')</th><th>@lang('labour.col_mother')</th><th>@lang('labour.col_other')</th><th>@lang('labour.col_by')</th>
    </tr></thead>
    <tbody>
    @forelse ($rows as $c)
        @php
            $sig = $c->struck_at ? [] : $P::signs($c, $start);
            $wor = $c->struck_at ? [] : $P::worries($c, $start, $prevOf[$c->id] ?? null);
            $baby = collect([$c->fhr ? $b($sig, 'fhr', $c->fhr . '/min') : null, $c->liquor ? $b($sig, 'liquor', __('labour.liquor_short_' . $c->liquor)) : null,
                $c->moulding !== null ? $b($sig, 'moulding', e(__('labour.f_moulding')) . ' ' . ['0', '+', '++', '+++'][(int) $c->moulding]) : null])->filter()->implode('<br>');
            $cer = collect([$c->dilatation !== null ? $b($sig, 'line', __('labour.cervix_v', ['cm' => $P::cm($c->dilatation)])) : null,
                $c->descent !== null ? e(__('labour.descent_v', ['n' => $c->descent])) : null])->filter()->implode('<br>');
            $ctx = $c->contractions !== null ? $b($sig, 'ctx', __('labour.ctx_v', ['n' => $c->contractions])) . ($c->contraction_sec ? '<br><small>' . e(__('labour.sec_' . $c->contraction_sec)) . '</small>' : '') : '';
            $mom = collect([$c->bp_systolic ? $b($sig, 'bp', $c->bp_systolic . '/' . $c->bp_diastolic) : null, $c->pulse ? $b($sig, 'pulse', __('labour.pulse_v', ['v' => $c->pulse])) : null,
                $c->temperature !== null ? $b($sig, 'temp', __('labour.temp_v', ['v' => $P::cm($c->temperature)])) : null])->filter()->implode('<br>');
            $oth = collect([$c->urine_protein !== null ? $b($sig, 'protein', __('labour.protein_v', ['v' => $c->urine_protein])) : null,
                $c->urine_acetone !== null ? $b($sig, 'acetone', __('labour.acetone_v', ['v' => $c->urine_acetone])) : null,
                $c->urine_ml !== null ? e(__('labour.urine_v', ['v' => $c->urine_ml])) : null,
                $c->oxytocin ? e(__('labour.ax_oxy') . ': ' . $c->oxytocin) : null, $c->drugs ? e($c->drugs) : null, $c->note ? '<i>' . e($c->note) . '</i>' : null])->filter()->implode('<br>');
        @endphp
        <tr class="{{ $c->struck_at ? 'lb-struck' : '' }}" data-check="{{ $c->id }}">
            <td><b>{{ $oneDay ? $c->observed_at->format('H:i') : $c->observed_at->format('d/m H:i') }}</b></td>
            <td>{!! $baby !!}</td><td>{!! $cer !!}</td><td>{!! $ctx !!}</td><td>{!! $mom !!}</td>
            <td class="{{ $c->struck_at ? 'why' : '' }}">@if ($c->struck_at)<s>{!! $oth !!}</s>@else{!! $oth !!}@endif
                @if ($wor)<div class="lb-bad">{{ __('labour.paper_signs', ['what' => implode(' · ', array_column($wor, 'text'))]) }}</div>@endif
                @if ($c->struck_at)<div>{{ __('labour.struck', ['name' => trim(optional($c->struckBy)->user_full_name), 'time' => $c->struck_at->format('d/m H:i'), 'reason' => $c->struck_reason]) }}</div>@endif
            </td>
            <td class="{{ $c->struck_at ? 'why' : '' }}">{{ trim(optional($c->recordedBy)->user_full_name) }}
                @if (! empty($strike) && ! $c->struck_at && ((int) $c->recorded_by === (int) auth()->id() || auth()->user()->hasRole('Admin#' . $c->business_id)))
                    <details class="lb-strike"><summary class="text-danger" style="cursor:pointer">@lang('labour.strike')</summary>
                        <form method="POST" action="{{ url('labour/' . $w->id . '/checks/' . $c->id . '/strike') }}">
                            @csrf
                            <input type="text" class="form-control input-sm" name="strike_reason" maxlength="191" placeholder="@lang('labour.strike_reason')" required minlength="3" style="margin:4px 0">
                            <button type="submit" class="btn btn-danger btn-xs">@lang('labour.strike_go')</button>
                        </form>
                    </details>
                @endif
            </td>
        </tr>
    @empty
        <tr><td colspan="7" class="text-muted">@lang('labour.no_checks')</td></tr>
    @endforelse
    </tbody>
</table></div>
