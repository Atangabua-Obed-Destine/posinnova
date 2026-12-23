<?php

namespace App\Http\Controllers;

use App\Transaction;
use App\Utils\ClinicCashier;
use App\Utils\OrderDepositException;
use App\Utils\OrderDeposits;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;

/** PosInnova: the deposit on a sales order (window from the orders list) and the paper the customer leaves with. */
class OrderDepositController extends Controller
{
    protected $tu;

    protected $deposits;

    public function __construct(TransactionUtil $tu, OrderDeposits $deposits)
    {
        $this->tu = $tu;
        $this->deposits = $deposits;
    }

    /** An order this person may open: their business, their branches, and only their own orders when limited to them. */
    protected function order($id): Transaction
    {
        $user = auth()->user();
        if (! $user->can('so.view_all') && ! $user->can('so.view_own') && ! $user->can('so.create')) {
            abort(403, 'Unauthorized action.');
        }
        $q = Transaction::where('business_id', request()->session()->get('user.business_id'))->where('type', 'sales_order')->with(['contact', 'location']);
        $places = $user->permitted_locations();
        if ($places != 'all') {
            $q->whereIn('location_id', $places);
        }
        if (! $user->can('so.view_all')) {
            $q->where('created_by', $user->id);
        }

        return $q->findOrFail($id);
    }

    public function show($id)
    {
        $order = $this->order($id);
        $user = auth()->user();
        $sum = OrderDeposits::sum($order->id);

        return view('sales_order.deposit')->with([
            'order' => $order, 'sum' => $sum, 'left' => OrderDeposits::left($order, $sum), 'lines' => $this->deposits->lines($order),
            'methods' => $this->tu->payment_types($order->location, false, $order->business_id),
            'has_register' => (bool) ClinicCashier::openRegister($user->id),
            'can_take' => $user->can('sell.payments') && $order->status !== 'completed' && ! optional($order->contact)->is_default,
            'can_back' => $user->can('edit_sell_payment'),
            'back_max' => max(0, min($sum['held'], (float) optional($order->contact)->balance)),
            'can_invoice' => $user->can('direct_sell.access') && $order->status !== 'completed',
        ]);
    }

    public function take(Request $request, $id)
    {
        return $this->act('sell.payments', $id, function ($order) use ($request) {
            $p = $this->deposits->take($order, $this->tu->num_uf($request->input('amount')), $request->input('method'), $request->input('note'), auth()->id());

            return __('shopkit.dep_ok', ['amount' => $this->tu->num_f($p->amount, true), 'no' => $order->invoice_no]);
        });
    }

    public function giveBack(Request $request, $id)
    {
        return $this->act('edit_sell_payment', $id, function ($order) use ($request) {
            $p = $this->deposits->refund($order, $this->tu->num_uf($request->input('amount')), $request->input('method'), $request->input('note'), auth()->id());

            return __('shopkit.dep_give_back_ok', ['amount' => $this->tu->num_f($p->amount, true), 'no' => $order->invoice_no]);
        });
    }

    public function keep($id)
    {
        return $this->act('edit_sell_payment', $id, function ($order) {
            $held = $this->deposits->keep($order, auth()->id());

            return __('shopkit.dep_keep_ok', ['amount' => $this->tu->num_f($held, true), 'name' => optional($order->contact)->name]);
        });
    }

    protected function act($permission, $id, callable $do)
    {
        if (! auth()->user()->can($permission)) {
            abort(403, 'Unauthorized action.');
        }
        $order = $this->order($id);
        try {
            return response()->json(['success' => true, 'msg' => $do($order)]);
        } catch (OrderDepositException $e) {
            return response()->json(['success' => false, 'msg' => $e->getMessage()]);
        } catch (\Throwable $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /** The order on paper: what was ordered, what was paid, what is left. Small receipt printer or A4, English or French. */
    public function paper(Request $request, $id)
    {
        $order = $this->order($id);
        $order->load(['sell_lines.product', 'sell_lines.variations.product_variation', 'sell_lines.sub_unit', 'sell_lines.product.unit', 'sales_person', 'business']);
        $lang = in_array($request->input('lang'), ['en', 'fr'], true) ? $request->input('lang') : (app()->getLocale() === 'fr' ? 'fr' : 'en');
        app()->setLocale($lang);
        $sum = OrderDeposits::sum($order->id);
        $rows = [];
        $goods = 0.0;
        foreach ($order->sell_lines as $l) {
            if ($l->parent_sell_line_id) {
                continue;
            }
            $name = optional($l->product)->name;
            if (optional($l->product)->type === 'variable' && $l->variations) {
                $name .= ' · '.optional($l->variations->product_variation)->name.' '.$l->variations->name;
            }
            $total = round((float) $l->quantity * (float) $l->unit_price_inc_tax, 4);
            $goods += $total;
            $rows[] = ['name' => $name, 'note' => $l->sell_line_note, 'qty' => floor($l->quantity) == $l->quantity ? (int) $l->quantity : $this->tu->num_f($l->quantity, false, null, true),
                'price' => $this->tu->num_f($l->unit_price_inc_tax), 'total' => $this->tu->num_f($total)];
        }
        $logo = $order->business->logo && is_file(public_path('uploads/business_logos/'.$order->business->logo)) ? asset('uploads/business_logos/'.$order->business->logo) : null;
        // tax or discount on the whole order, if any: what makes the lines and the total differ
        $other = round((float) $order->final_total - $goods - (float) $order->shipping_charges, 4);

        return response()->view('sales_order.paper', [
            'order' => $order, 'rows' => $rows, 'sum' => $sum, 'left' => OrderDeposits::left($order, $sum), 'other' => $other, 'logo' => $logo,
            'lines' => array_values(array_filter($this->deposits->lines($order), fn ($l) => $l['kind'] !== 'used')),
            'lang' => $lang, 'small' => $request->input('paper') === 'small', 'tu' => $this->tu,
        ]);
    }
}
