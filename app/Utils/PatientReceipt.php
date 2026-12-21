<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Contact;
use App\Visit;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: one paper for all of a patient's bills (ClinicReceiptController, view clinic.receipts.print).
 *
 * A clinic visit makes several invoices: the consultation, each lab request, each scan, each procedure, the
 * medicines. The patient wants one receipt, not five. This gathers the bills of one visit (or the bills the
 * cashier ticked) and lays them out as one receipt: every item, what was paid and how, what is still owed.
 * Nothing is changed: it only reads.
 */
class PatientReceipt
{
    /** at most this many bills on one paper */
    const MAX = 60;

    /** who may print it: whoever may see the visit, the patient's bills or the sales */
    public static function canPrint($user = null): bool
    {
        $user = $user ?: auth()->user();
        if (! $user) {
            return false;
        }
        static $memo = [];
        if (isset($memo[$user->id])) {
            return $memo[$user->id];
        }
        foreach (['visit.view', 'patient.view_bill', 'sell.view', 'direct_sell.view'] as $p) {
            if ($user->can($p)) {
                return $memo[$user->id] = true;
            }
        }

        return $memo[$user->id] = false;
    }

    /** the patient's finished bills of one visit: stamped with the visit, its check-in fee, medicines of its consultations */
    public static function visitBillIds($business_id, Visit $visit): array
    {
        return DB::table('transactions')
            ->where('business_id', $business_id)
            ->where('contact_id', $visit->contact_id)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->where(function ($q) use ($visit) {
                $q->where('visit_id', $visit->id)
                    ->orWhereIn('consultation_id', function ($s) use ($visit) {
                        $s->select('id')->from('consultations')->where('visit_id', $visit->id);
                    });
                if (! empty($visit->fee_transaction_id)) {
                    $q->orWhere('id', $visit->fee_transaction_id);
                }
            })
            ->orderBy('transaction_date')->orderBy('id')
            ->limit(self::MAX)
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /** among the ids asked, only this patient's own finished bills */
    public static function patientBillIds($business_id, $contact_id, $ids): array
    {
        $ids = is_array($ids) ? $ids : explode(',', (string) $ids);
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn ($i) => $i > 0)));
        if (empty($ids)) {
            return [];
        }

        return DB::table('transactions')
            ->where('business_id', $business_id)
            ->where('contact_id', $contact_id)
            ->where('type', 'sell')
            ->where('status', 'final')
            ->whereIn('id', array_slice($ids, 0, self::MAX))
            ->orderBy('transaction_date')->orderBy('id')
            ->pluck('id')->map(fn ($i) => (int) $i)->all();
    }

    /**
     * Everything the paper shows.
     */
    public static function build($business_id, Contact $patient, array $ids, ?Visit $visit = null): array
    {
        $util = new Util();
        $bd = (new BusinessUtil())->getDetails($business_id);
        $money = fn ($v) => $util->num_f((float) $v, true, $bd);
        $num = fn ($v) => $util->num_f((float) $v, false, $bd);
        $qty = fn ($v) => $util->num_f((float) $v, false, $bd, true);

        $txs = empty($ids) ? collect() : DB::table('transactions as t')
            ->where('t.business_id', $business_id)
            ->whereIn('t.id', $ids)
            ->orderBy('t.transaction_date')->orderBy('t.id')
            ->get(['t.id', 't.invoice_no', 't.transaction_date', 't.final_total', 't.location_id']);
        $ids = $txs->pluck('id')->map(fn ($i) => (int) $i)->all();

        $paid_by_tx = empty($ids) ? collect() : DB::table('transaction_payments')
            ->whereIn('transaction_id', $ids)
            ->groupBy('transaction_id')
            ->select('transaction_id', DB::raw('SUM(IF(is_return = 1, -1 * amount, amount)) as paid'))
            ->pluck('paid', 'transaction_id');

        $lines = empty($ids) ? collect() : DB::table('transaction_sell_lines as l')
            ->join('products as p', 'p.id', '=', 'l.product_id')
            ->leftJoin('variations as v', 'v.id', '=', 'l.variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->whereIn('l.transaction_id', $ids)
            ->whereNull('l.parent_sell_line_id')
            ->orderBy('l.id')
            ->get(['l.transaction_id', 'p.name', 'p.type', 'p.sku', 'v.name as variation', 'l.sell_line_note', 'l.quantity',
                'l.quantity_returned', 'u.short_name as unit', 'l.unit_price_inc_tax'])
            ->groupBy('transaction_id');

        $shares = empty($ids) ? collect() : \App\ClinicInsuranceShare::whereIn('patient_transaction_id', $ids)->with('insurer')->get()
            ->groupBy('patient_transaction_id');

        $generic = array_values(ClinicServices::GENERIC_SKU);
        $bills = [];
        $tot = ['total' => 0.0, 'paid' => 0.0, 'due' => 0.0, 'insurer' => 0.0];
        $insurers = [];
        foreach ($txs as $t) {
            $items = [];
            $sum = 0.0;
            foreach ($lines[$t->id] ?? [] as $l) {
                $note = trim((string) $l->sell_line_note);
                $name = in_array($l->sku, $generic, true) && $note !== ''
                    ? $note
                    : $l->name.($l->type === 'variable' && $l->variation && $l->variation !== 'DUMMY' ? ' - '.$l->variation : '');
                $line_total = round((float) $l->unit_price_inc_tax * (float) $l->quantity, 4);
                $sum += $line_total;
                $items[] = [
                    'name' => $name,
                    'qty' => $qty($l->quantity).($l->unit && (float) $l->quantity != 1 ? ' '.$l->unit : ''),
                    'many' => abs((float) $l->quantity - 1) > 0.0001,
                    'price' => $num($l->unit_price_inc_tax),
                    'total' => $num($line_total),
                    'returned' => (float) $l->quantity_returned > 0 ? $qty($l->quantity_returned) : '',
                ];
            }
            $total = (float) $t->final_total;
            $paid = (float) ($paid_by_tx[$t->id] ?? 0);
            $due = max(0, round($total - $paid, 4));
            $reduction = round($sum - $total, 4); // a reduction on the whole bill (or a return)
            $insurer = 0.0;
            foreach ($shares[$t->id] ?? [] as $s) {
                $insurer += (float) $s->amount;
                $insurers[optional($s->insurer)->name ?: '-'] = true;
            }
            $bills[] = [
                'id' => (int) $t->id,
                'invoice_no' => (string) $t->invoice_no,
                'date' => $util->format_date(Carbon::parse($t->transaction_date)->toDateTimeString(), true, $bd),
                'day' => Carbon::parse($t->transaction_date)->toDateString(),
                'items' => $items,
                'reduction' => $reduction > 0.004 ? $num($reduction) : '',
                'total' => $num($total),
                'paid' => $num($paid),
                'due' => $due,
                'due_text' => $num($due),
                'insurer' => $insurer > 0.004 ? $num($insurer) : '',
            ];
            $tot['total'] += $total;
            $tot['paid'] += $paid;
            $tot['due'] += $due;
            $tot['insurer'] += $insurer;
        }

        // the money received for these bills, one row per payment (a payment over several bills is one row)
        $methods = app(TransactionUtil::class)->payment_types(null, false, $business_id);
        $payments = [];
        if (! empty($ids)) {
            $rows = DB::table('transaction_payments as tp')
                ->leftJoin('transaction_payments as par', 'par.id', '=', 'tp.parent_id')
                ->whereIn('tp.transaction_id', $ids)
                ->orderBy('tp.paid_on')->orderBy('tp.id')
                ->get(['tp.id', 'tp.parent_id', 'tp.amount', 'tp.is_return', 'tp.method', 'tp.paid_on', 'tp.payment_ref_no', 'par.payment_ref_no as parent_ref']);
            foreach ($rows as $r) {
                $key = $r->parent_id ?: 'p'.$r->id;
                if (! isset($payments[$key])) {
                    $payments[$key] = ['date' => $util->format_date(Carbon::parse($r->paid_on)->toDateTimeString(), true, $bd),
                        'method' => $methods[$r->method] ?? $r->method, 'ref' => (string) ($r->parent_ref ?: $r->payment_ref_no), 'amount' => 0.0];
                }
                $payments[$key]['amount'] += $r->is_return ? -1 * (float) $r->amount : (float) $r->amount;
            }
            $payments = array_values(array_map(function ($p) use ($num) {
                $p['amount'] = $num($p['amount']);

                return $p;
            }, array_filter($payments, fn ($p) => abs($p['amount']) > 0.004)));
        }

        // the clinic as it heads its papers: logo, the place of the bills, its phone
        $business = \App\Business::find($business_id);
        $loc_id = $visit->location_id ?? ($txs->first()->location_id ?? null);
        $loc = $loc_id ? BusinessLocation::where('business_id', $business_id)->find($loc_id) : BusinessLocation::where('business_id', $business_id)->orderBy('id')->first();
        $logo = null;
        if ($business->logo && is_file(public_path('uploads/business_logos/'.$business->logo))) {
            $logo = asset('uploads/business_logos/'.$business->logo);
        } elseif (($il = \App\InvoiceLayout::where('business_id', $business_id)->where('is_default', 1)->first()) && $il->logo && is_file(public_path('uploads/invoice_logos/'.$il->logo))) {
            $logo = asset('uploads/invoice_logos/'.$il->logo);
        }
        // a small receipt printer when the place prints its till receipts on one
        $layout = $loc && $loc->invoice_layout_id ? \App\InvoiceLayout::find($loc->invoice_layout_id) : null;
        $small = $layout && in_array($layout->design, ['slim', 'slim2'], true);

        $pd = $patient->patientDetails;
        $doctor = $visit && $visit->doctor ? $visit->doctor->user_full_name : '';

        $round = fn ($v) => round($v, 4);

        return [
            'business' => [
                'name' => $business->name,
                'logo' => $logo,
                'place' => $loc ? $loc->name : '',
                'address' => $loc ? implode(', ', array_filter([$loc->landmark, $loc->city])) : '',
                'phone' => $loc ? trim(implode(' / ', array_filter([$loc->mobile, $loc->alternate_number]))) : '',
                'tax' => $business->tax_number_1 ? trim(($business->tax_label_1 ?: 'NIU').': '.$business->tax_number_1) : '',
            ],
            'patient' => [
                'name' => $patient->name,
                'file' => optional($pd)->file_number ?: '',
                'mobile' => (string) $patient->mobile,
            ],
            'visit' => $visit ? [
                'ref' => (string) $visit->ref_no,
                'date' => $util->format_date(Carbon::parse($visit->visit_date)->toDateString(), false, $bd),
                'doctor' => $doctor,
            ] : null,
            'bills' => $bills,
            'payments' => $payments,
            'count' => count($bills),
            'totals' => [
                'total' => $money($round($tot['total'])),
                'paid' => $money($round($tot['paid'])),
                'due' => $round($tot['due']),
                'due_text' => $money($round($tot['due'])),
                'insurer' => $tot['insurer'] > 0.004 ? $money($round($tot['insurer'])) : '',
                'insurers' => implode(', ', array_keys($insurers)),
            ],
            'paid_in_full' => count($bills) > 0 && $tot['due'] <= 0.004,
            'small_default' => $small,
            'printed_by' => optional(auth()->user())->user_full_name,
            'printed_at' => $util->format_date(Carbon::now()->toDateTimeString(), true, $bd),
            'ids' => $ids,
        ];
    }

    /**
     * Each bill as the till prints it (the clinic's own invoice layout), one after the other, for a clinic that
     * wants every invoice on its own paper but in one go.
     */
    public static function eachAsPrinted($business_id, array $ids): array
    {
        $bu = new BusinessUtil();
        $tu = app(TransactionUtil::class);
        $bd = $bu->getDetails($business_id);
        $currency = ['symbol' => $bd->currency_symbol, 'thousand_separator' => $bd->thousand_separator, 'decimal_separator' => $bd->decimal_separator];
        $out = [];
        $layouts = [];
        $txs = \App\Transaction::where('business_id', $business_id)->whereIn('id', $ids)->with('location')->get()->keyBy('id');
        foreach ($ids as $id) {
            $t = $txs[$id] ?? null;
            if (! $t || ! $t->location) {
                continue;
            }
            try {
                // as SellPosController::printInvoice: a direct sale uses the place's sale layout
                $layout_id = $t->is_direct_sale ? $t->location->sale_invoice_layout_id : null;
                $layout_id = ! empty($layout_id) ? $layout_id : $t->location->invoice_layout_id;
                $layouts[$layout_id] = $layouts[$layout_id] ?? $bu->invoiceLayout($business_id, $layout_id);
                $rd = $tu->getReceiptDetails($t->id, $t->location_id, $layouts[$layout_id], $bd, $t->location, 'browser');
                $rd->currency = $currency;
                $view = ! empty($rd->design) ? 'sale_pos.receipts.'.$rd->design : 'sale_pos.receipts.classic';
                $out[] = ['invoice_no' => $t->invoice_no, 'html' => view($view, ['receipt_details' => $rd])->render()];
            } catch (\Throwable $e) {
                \Log::warning('patient receipt: invoice '.$t->id.' could not be drawn: '.$e->getMessage());
                $out[] = ['invoice_no' => $t->invoice_no, 'html' => null];
            }
        }

        return $out;
    }
}
