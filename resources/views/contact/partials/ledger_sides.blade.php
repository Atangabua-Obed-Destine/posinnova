{{-- A contact who is both customer and supplier: the two sides apart, never added (TransactionUtil::getLedgerDetails customer_due / supplier_due). --}}
<tr>
	<td><strong>@lang('lang_v1.ledger_they_owe')</strong></td>
	<td class="align-right"><strong>@format_currency($ledger_details['customer_due'])</strong></td>
</tr>
<tr>
	<td><strong>@lang('lang_v1.ledger_you_owe')</strong></td>
	<td class="align-right"><strong>@format_currency($ledger_details['supplier_due'])</strong></td>
</tr>
<tr>
	<td colspan="2"><small class="text-muted">@lang('lang_v1.ledger_sides_note')</small></td>
</tr>
