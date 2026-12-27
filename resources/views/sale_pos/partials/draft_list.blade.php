{{-- PosInnova: the drafts, at the till: found by a name, a table, a number or an item --}}
@php
    $u = new \App\Utils\Util(); $me = auth()->user();
    $may_edit = $me->can('sell.update') || $me->can('draft.update');
    $may_delete = $me->can('sell.delete') || $me->can('direct_sell.delete');
    $sub = ! empty($transaction_sub_type) ? '?sub_type=' . $transaction_sub_type : '';
@endphp
<style>
    .pi-dr { display: flex; gap: 6px 14px; align-items: center; justify-content: space-between; flex-wrap: wrap; padding: 10px 2px; border-bottom: 1px solid #e6ebee; }
    .pi-dr-t { flex: 1 1 260px; min-width: 0; }
    .pi-dr-t b { font-size: 16px; }
    .pi-dr-t small { display: block; color: #4b5c67; font-size: 13.5px; }
    .pi-dr-m { font-weight: 800; font-size: 16px; white-space: nowrap; }
    .pi-dr-b { display: flex; gap: 6px; }
    .pi-dr-b .btn { min-height: 42px; min-width: 42px; display: inline-flex; align-items: center; justify-content: center; gap: 6px; border-radius: 8px; }
    #pi_dr_q { height: 44px; font-size: 16px; border-radius: 8px; }
</style>
@if ($drafts->isEmpty())
    <p>@lang('openbills.d_none')</p>
@else
    @if ($drafts->count() > 5)
        <input type="search" id="pi_dr_q" class="form-control" autocomplete="off" placeholder="@lang('openbills.d_search')" aria-label="@lang('openbills.d_search')"
            oninput="var q=this.value.trim().toLowerCase();document.querySelectorAll('#tab_draft .pi-dr').forEach(function(r){r.style.display=r.getAttribute('data-s').indexOf(q)>=0?'':'none'})">
    @endif
    @foreach ($drafts as $d)
        @php
            $c = $d->contact; $walk = ! $c || $c->is_default;
            $name = $walk ? (trim((string) $d->walk_in_customer_name) ?: optional($d->table)->name) : $c->name;
            $items = $d->sell_lines->map(fn ($l) => (float) $l->quantity . ' ' . optional($l->product)->name)->take(5)->implode(', ') . ($d->sell_lines->count() > 5 ? '…' : '');
            $at = $d->updated_at ?: $d->created_at;
            $under = array_filter([$d->invoice_no, $name !== optional($d->table)->name ? optional($d->table)->name : null, $at->isToday() ? $at->format('H:i') : $at->format('d/m H:i'), (int) $d->created_by !== (int) $me->id ? __('openbills.d_by', ['who' => trim((string) optional($d->sales_person)->first_name)]) : null]);
        @endphp
        <div class="pi-dr" data-s="{{ mb_strtolower($name . ' ' . implode(' ', $under) . ' ' . $items) }}">
            <div class="pi-dr-t"><b>{{ $name ?: ($c->name ?? $d->invoice_no) }}</b><small>{{ implode(' · ', $under) }}</small><small>{{ $items }}</small></div>
            <div class="pi-dr-m">{{ $u->num_f($d->final_total, true) }}</div>
            <div class="pi-dr-b">
                @if ($may_edit)<a class="btn btn-primary" href="{{ action([\App\Http\Controllers\SellPosController::class, 'edit'], [$d->id]) . $sub }}"><i class="fas fa-pen" aria-hidden="true"></i> @lang('messages.edit')</a>@endif
                <a class="btn btn-default print-invoice-link" href="{{ action([\App\Http\Controllers\SellPosController::class, 'printInvoice'], [$d->id]) }}" title="@lang('messages.print')" aria-label="@lang('messages.print')"><i class="fa fa-print" aria-hidden="true"></i></a>
                @if ($may_delete)<a class="btn btn-default delete-sale" href="{{ action([\App\Http\Controllers\SellPosController::class, 'destroy'], [$d->id]) }}" title="@lang('messages.delete')" aria-label="@lang('messages.delete')"><i class="fa fa-trash text-danger" aria-hidden="true"></i></a>@endif
            </div>
        </div>
    @endforeach
@endif
<p style="margin:10px 0 0;color:#4b5c67;font-size:13.5px">@lang('openbills.d_note') @if (\App\Utils\OpenBills::on() && \App\Utils\OpenBills::mayUse()) @lang('openbills.d_note_bill') @endif
    <a href="{{ url('sells/drafts') }}" target="_blank" rel="noopener">@lang('lang_v1.view_all_drafts') @if (! empty($total_count))({{ $total_count }})@endif</a></p>
