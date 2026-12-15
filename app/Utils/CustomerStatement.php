<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: what the customer statement PDF shows (SellController::customerStatement, view sell.statement_pdf).
 *
 * The invoices come from the Sales list's own query and filters. On each: total, paid, returned and what is still
 * due, the way the customer's account counts it (a return not yet refunded lowers what is due; one refunded does
 * not). Totals of the listed invoices, and what the customer owes today on all their invoices (the till's figure).
 */
class CustomerStatement
{
    public static function build($business_id, $contact, $sells, array $o): array
    {
        $util = new Util();
        $business = Business::find($business_id);
        $bd = (new BusinessUtil())->getDetails($business_id); // with its currency: separators, symbol, precision
        $money = fn ($v) => $util->num_f((float) $v, true, $bd);
        $num = fn ($v) => $util->num_f((float) $v, false, $bd);
        $date = fn ($d) => $d ? $util->format_date(Carbon::parse($d)->toDateString(), false, $bd) : '';

        $rows = [];
        $tot = ['invoiced' => 0.0, 'paid' => 0.0, 'returned' => 0.0, 'due' => 0.0];
        foreach ($sells as $s) {
            $paid = (float) $s->total_paid;
            $returned = (float) $s->amount_return;
            $return_paid = (float) $s->return_paid;
            $due = round((float) $s->final_total - $paid - ($returned - $return_paid), 4);
            $due_date = null;
            if ($s->pay_term_number && $s->pay_term_type) {
                $d = Carbon::parse($s->transaction_date);
                $due_date = $s->pay_term_type === 'months' ? $d->copy()->addMonths((int) $s->pay_term_number) : $d->copy()->addDays((int) $s->pay_term_number);
            }
            $state = $due <= 0.004 ? 'paid' : ($paid > 0.004 || $returned > 0.004 ? 'partial' : 'due');
            if ($state !== 'paid' && $due_date && $due_date->lt(Carbon::today())) {
                $state = 'overdue';
            }
            $rows[] = [
                'id' => (int) $s->id,
                'date' => $date($s->transaction_date),
                'invoice_no' => (string) $s->invoice_no,
                'location' => (string) $s->business_location,
                'total' => (float) $s->final_total,
                'paid' => $paid,
                'returned' => $returned,
                'due' => $due,
                'due_date' => $due_date ? $date($due_date) : '',
                'state' => $state,
            ];
            $tot['invoiced'] += (float) $s->final_total;
            $tot['paid'] += $paid;
            $tot['returned'] += $returned - $return_paid;
            $tot['due'] += $due;
        }

        $items = [];
        if (! empty($o['items']) && $rows) {
            $lines = DB::table('transaction_sell_lines as l')
                ->join('products as p', 'p.id', '=', 'l.product_id')
                ->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
                ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
                ->whereIn('l.transaction_id', array_column($rows, 'id'))
                ->whereNull('l.parent_sell_line_id')
                ->orderBy('l.id')
                ->get(['l.transaction_id', 'p.name', 'p.type', 'v.name as variation', 'v.sub_sku', 'l.quantity', 'l.quantity_returned', 'u.short_name as unit',
                    'l.unit_price_inc_tax', 'l.line_discount_type', 'l.line_discount_amount']);
            foreach ($lines as $l) {
                $items[$l->transaction_id][] = [
                    'name' => $l->name . ($l->type === 'variable' && $l->variation && $l->variation !== 'DUMMY' ? ' - ' . $l->variation : ''),
                    'sku' => (string) $l->sub_sku,
                    'qty' => $util->num_f((float) $l->quantity, false, $bd, true) . ($l->unit ? ' ' . $l->unit : ''),
                    'returned' => (float) $l->quantity_returned > 0 ? $util->num_f((float) $l->quantity_returned, false, $bd, true) : '',
                    'price' => $num($l->unit_price_inc_tax),
                    'total' => $num((float) $l->unit_price_inc_tax * (float) $l->quantity),
                ];
            }
        }

        // the business as it heads its documents: logo, the place of the invoices (when they share one), contacts
        $loc_ids = $rows ? DB::table('transactions')->whereIn('id', array_column($rows, 'id'))->distinct()->pluck('location_id')->all() : [];
        $loc = count($loc_ids) === 1 ? BusinessLocation::find(reset($loc_ids)) : BusinessLocation::where('business_id', $business_id)->orderBy('id')->first();
        $logo = null;
        foreach ([$business->logo ? public_path('uploads/business_logos/' . $business->logo) : null,
            ($il = \App\InvoiceLayout::where('business_id', $business_id)->where('is_default', 1)->first()) && $il->logo ? public_path('uploads/invoice_logos/' . $il->logo) : null] as $f) {
            if ($f && is_file($f)) {
                $logo = $f;
                break;
            }
        }
        $address = $loc ? implode(', ', array_filter([$loc->landmark, $loc->city, $loc->state, $loc->country])) : '';

        $status_text = [
            'paid' => __('statement.f_paid'), 'due' => __('statement.f_due'), 'partial' => __('statement.f_partial'), 'overdue' => __('statement.f_overdue'),
        ][$o['payment_status'] ?? ''] ?? __('statement.f_all');
        $period = ! empty($o['start']) && ! empty($o['end'])
            ? __('statement.period_from_to', ['from' => $date($o['start']), 'to' => $date($o['end'])])
            : __('statement.period_all');

        $owes_today = (float) $util->getContactDue($contact->id, $business_id, 'customer');
        $customer_name = trim((string) $contact->supplier_business_name) !== '' ? $contact->supplier_business_name : $contact->name;

        return [
            'business' => [
                'name' => $business->name,
                'logo' => $logo,
                'address' => $address,
                'phone' => $loc ? trim(implode(' / ', array_filter([$loc->mobile, $loc->alternate_number]))) : '',
                'email' => $loc->email ?? '',
                'tax' => $business->tax_number_1 ? trim(($business->tax_label_1 ?: __('statement.tax_no')) . ': ' . $business->tax_number_1) : '',
            ],
            'customer' => [
                'name' => $customer_name,
                'person' => trim((string) $contact->supplier_business_name) !== '' && mb_strtolower(trim($contact->name)) !== mb_strtolower(trim($contact->supplier_business_name)) ? $contact->name : '',
                'code' => (string) $contact->contact_id,
                'address' => implode(', ', array_filter(array_map('trim', [(string) $contact->address_line_1, (string) $contact->address_line_2,
                    (string) $contact->city, (string) $contact->state, (string) $contact->zip_code, (string) $contact->country]))),
                'mobile' => (string) $contact->mobile,
                'email' => (string) $contact->email,
                'tax' => (string) $contact->tax_number,
            ],
            'customer_name' => $customer_name,
            'rows' => $rows,
            'items' => $items,
            'with_items' => ! empty($o['items']),
            'show_balance' => $o['balance'] ?? true,
            'any_returns' => (bool) array_filter($rows, fn ($r) => $r['returned'] > 0.004),
            'totals' => $tot,
            'count' => count($rows),
            'unpaid_count' => count(array_filter($rows, fn ($r) => $r['state'] !== 'paid')),
            'owes_today' => $owes_today,
            'period' => $period,
            'status_text' => $status_text,
            'only_subscriptions' => ! empty($o['only_subscriptions']),
            'filtered' => ! empty($o['payment_status']) || ! empty($o['start']) || ! empty($o['only_subscriptions']),
            'printed_on' => $util->format_date(Carbon::now()->toDateTimeString(), true, $bd),
            'printed_by' => (string) optional(auth()->user())->user_full_name,
            'money' => $money,
            'num' => $num,
            'currency' => (string) ($bd->currency_symbol ?? ''),
            'file_period' => ! empty($o['start']) && ! empty($o['end']) ? $o['start'] . '_' . $o['end'] : Carbon::today()->toDateString(),
        ];
    }
}
