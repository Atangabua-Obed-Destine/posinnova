{{-- One income, read back (paxhitestbed admin.account.partials.record_modal): the amount first, then a
     label/value list. Rendered inside the list's loop, so it has $row and $methods. --}}
<div class="modal fade text-left" id="showIncome-{{ $row->id }}" tabindex="-1" role="dialog" aria-labelledby="showIncomeLabel-{{ $row->id }}" style="white-space:normal;">
    <div class="modal-dialog" role="document">
        <div class="modal-content">
            <div class="modal-header">
                <button type="button" class="close" data-dismiss="modal" aria-label="@lang('ledger.close')"><span aria-hidden="true">&times;</span></button>
                <div class="in-label">@lang('ledger_income.income')</div>
                <h4 class="modal-title" id="showIncomeLabel-{{ $row->id }}">{{ $row->date->format('d/m/Y') }} @if($row->invoice_id)<small class="ap-muted">{{ $row->invoice_id }}</small>@endif</h4>
            </div>
            <div class="modal-body">
                <div class="in-record-head">
                    <div class="in-label">@lang('ledger_income.amount')</div>
                    <div class="v">{{ \App\Ledger\Ledger::money($row->amount) }}</div>
                    <div style="font-weight:600;">{{ $row->title }}</div>
                </div>
                <dl class="in-rows" style="margin-top:10px;">
                    <div class="r"><dt>@lang('ledger_income.category')</dt><dd><span class="in-tag">{{ $row->category->title ?? '—' }}</span></dd></div>
                    <div class="r"><dt>@lang('ledger_income.date')</dt><dd>{{ $row->date->translatedFormat('j F Y') }}</dd></div>
                    <div class="r"><dt>@lang('ledger_income.payment_method')</dt><dd>{{ $methods[$row->payment_method] ?? __('ledger_income.not_recorded') }}</dd></div>
                    @if($row->paymentAccount)<div class="r"><dt>@lang('ledger_income.payment_account')</dt><dd>{{ $row->paymentAccount->name }}</dd></div>@endif
                    @if($row->location)<div class="r"><dt>@lang('ledger_income.location')</dt><dd>{{ $row->location->name }}</dd></div>@endif
                    @if($row->invoice_id)<div class="r"><dt>@lang('ledger_income.invoice_id')</dt><dd>{{ $row->invoice_id }}</dd></div>@endif
                    @if($row->reference)<div class="r"><dt>@lang('ledger_income.reference')</dt><dd>{{ $row->reference }}</dd></div>@endif
                    <div class="r"><dt>@lang('ledger_income.recorded_by')</dt><dd>{{ optional($row->recordedBy)->user_full_name ?? '—' }}</dd></div>
                    <div class="r"><dt>@lang('ledger_income.attach')</dt><dd>
                        @if($row->attach)<a href="{{ asset('uploads/ledger_income/'.$row->attach) }}" target="_blank" rel="noopener"><i class="fa fa-paperclip"></i> {{ $row->attach }}</a>
                        @else<span class="ap-muted">@lang('ledger_income.no_attachment')</span>@endif
                    </dd></div>
                </dl>
                @if($row->note)
                    <div class="ap-note" style="margin-top:10px;"><div class="in-label">@lang('ledger_income.note')</div>{{ $row->note }}</div>
                @endif
            </div>
            <div class="modal-footer">
                @can('income-edit')
                    <a href="{{ route('ledger.income.edit', $row->id) }}" class="btn btn-default"><i class="fa fa-edit"></i> @lang('ledger_income.edit')</a>
                @endcan
                <button type="button" class="btn btn-primary" data-dismiss="modal">@lang('ledger.close')</button>
            </div>
        </div>
    </div>
</div>
