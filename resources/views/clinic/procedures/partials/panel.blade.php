{{--
    PosInnova: on a consultation's page, the procedures done (App\Utils\ClinicProcedures): what, its price and whether
    it is paid, what was found, who did it; crossing out one recorded by mistake; adding one (a finished consultation
    too). $pp_consultation: the consultation.
--}}
@php
    $pp_on = \App\Utils\ClinicProcedures::available();
    $pp_rows = $pp_on ? \App\Utils\ClinicProcedures::forConsultation($pp_consultation->id) : collect();
    $pp_add = $pp_on && \App\Utils\ClinicProcedures::canRecord()
        && ((int) $pp_consultation->consulted_by === (int) auth()->id() || auth()->user()->can('consultation.view_all'))
        && (\App\Utils\ClinicProcedures::offered((int) $pp_consultation->business_id)->isNotEmpty() || \App\Utils\ClinicProcedures::canManage());
    $pp_tone = ['paid' => 'success', 'partial' => 'warning', 'due' => 'danger', 'free' => 'default', 'void' => 'default'];
@endphp
@if ($pp_rows->isNotEmpty() || $pp_add)
    @component('components.widget', ['class' => 'box-solid', 'title' => __('procedures.panel_title')])
        <div id="pp_panel">
        @if ($pp_rows->isEmpty())
            <p class="text-muted" id="pp_none">@lang('procedures.panel_none')</p>
        @else
            <div class="table-responsive">
            <table class="table table-condensed" id="pp_table">
                <thead><tr><th>@lang('procedures.procedure')</th><th>@lang('procedures.price')</th><th>@lang('procedures.findings')</th><th>@lang('procedures.done_by')</th><th></th></tr></thead>
                <tbody>
                @foreach ($pp_rows as $p)
                    <tr class="pp-row {{ $p->struck_at ? 'text-muted' : '' }}" data-id="{{ $p->id }}">
                        <td>
                            <strong @if ($p->struck_at) style="text-decoration:line-through" @endif>{{ \App\Utils\ClinicProcedures::displayName($p) }}</strong>
                            @if ($p->from_lab_ref)
                                <br><small class="text-muted" title="{{ __('procedures.from_lab_help') }}"><i class="fas fa-exchange-alt"></i> @lang('procedures.from_lab', ['ref' => $p->from_lab_ref])</small>
                            @endif
                            @if ($p->struck_at)
                                <br><small>{{ __('procedures.struck_line', ['why' => $p->struck_reason, 'date' => $p->struck_at->format('d/m/Y H:i')]) }}</small>
                            @endif
                        </td>
                        <td style="white-space:nowrap">@format_currency($p->fee)<br>
                            <span class="label label-{{ $pp_tone[$p->pay] ?? 'default' }}">@lang('procedures.pay_'.$p->pay)</span>
                            @if ($p->transaction && ! $p->struck_at)
                                <br><small class="text-muted">@lang('procedures.invoice', ['no' => $p->transaction->invoice_no])</small>
                            @endif
                        </td>
                        <td style="white-space:pre-line;min-width:200px">{{ $p->findings ?: '—' }}</td>
                        <td><small>{{ optional($p->doneBy)->user_full_name ?? '—' }}<br>{{ optional($p->done_at)->format('d/m/Y H:i') }}</small></td>
                        <td>
                            @if (\App\Utils\ClinicProcedures::mayStrike($p) && ! in_array($p->pay, ['paid', 'partial'], true))
                                <form method="POST" action="{{ url('clinic/procedures/done/'.$p->id.'/strike') }}" class="pp-strike-form js-asks" data-name="{{ \App\Utils\ClinicProcedures::displayName($p) }}">
                                    @csrf
                                    <input type="hidden" name="reason" value="">
                                    <button type="submit" class="btn btn-xs btn-default"><i class="fas fa-times text-danger" style="font-size:12px"></i> @lang('procedures.strike')</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
            </div>
        @endif
        @if ($pp_add)
            <a href="{{ url('consultations/'.$pp_consultation->id.'/procedures') }}" class="btn btn-sm btn-primary" id="pp_add"><i class="fas fa-plus"></i> @lang('procedures.add_btn')</a>
            <span class="text-muted small" style="margin-left:6px">@lang('procedures.add_btn_help')</span>
        @endif
        </div>
    @endcomponent
    <script>
    document.querySelectorAll('.pp-strike-form').forEach(function (f) {
        f.addEventListener('submit', function (e) {
            var why = window.prompt({!! json_encode(__('procedures.strike_ask')) !!}.replace(':name', f.getAttribute('data-name')));
            if (! why || why.trim().length < 3) {
                e.preventDefault();
                if (why !== null && window.toastr) { toastr.error({!! json_encode(__('procedures.err_strike_reason')) !!}); }
                return;
            }
            f.querySelector('input[name=reason]').value = why.trim();
        });
    });
    </script>
@endif
