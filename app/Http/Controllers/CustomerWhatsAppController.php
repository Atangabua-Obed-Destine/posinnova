<?php

namespace App\Http\Controllers;

use App\ClinicWhatsappMessage;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\ClinicWhatsApp;
use App\Utils\CustomerWhatsApp;
use Illuminate\Http\Request;

/**
 * PosInnova: Settings › Receipts on WhatsApp (App\Utils\CustomerWhatsApp), and the "on WhatsApp"
 * links of a sale and of a payment (open WhatsApp with the message ready, from this computer/phone).
 */
class CustomerWhatsAppController extends Controller
{
    private function bid()
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function authorizeSettings()
    {
        if (! auth()->user()->can('business_settings.access')) {
            abort(403, 'Unauthorized action.');
        }

        return $this->bid();
    }

    public function index()
    {
        $business_id = $this->authorizeSettings();
        $s = CustomerWhatsApp::settings($business_id);
        $acc = ClinicWhatsApp::account($business_id);
        $ready = CustomerWhatsApp::account($business_id);

        // the receipt of the last sale to a customer with a number, as they would read it
        $preview = null;
        $last = Transaction::where('transactions.business_id', $business_id)->where('transactions.type', 'sell')->where('transactions.status', 'final')
            ->where('transactions.is_suspend', 0)->join('contacts as c', 'c.id', '=', 'transactions.contact_id')
            ->where('c.is_default', 0)->whereNotNull('c.mobile')->where('c.mobile', '!=', '')
            ->orderByDesc('transactions.id')->select('transactions.*')->first();
        if ($last) {
            try {
                $preview = CustomerWhatsApp::saleText($last->load('contact'), $s['lang']);
            } catch (\Throwable $e) {
                $preview = null;
            }
        }
        $log = ClinicWhatsappMessage::where('business_id', $business_id)->whereIn('kind', ['cust_receipt', 'cust_payment'])
            ->with('patient')->orderByDesc('id')->limit(30)->get();

        return view('customer_wa.settings', compact('s', 'acc', 'ready', 'preview', 'log', 'business_id'));
    }

    public function save(Request $request)
    {
        $business_id = $this->authorizeSettings();
        $request->validate([
            'scope' => 'required|in:till,all',
            'lang' => 'required|in:fr,en',
        ]);
        CustomerWhatsApp::save($business_id, [
            'receipt' => $request->boolean('receipt'),
            'payment' => $request->boolean('payment'),
            'delivery' => $request->boolean('delivery'),
            'items' => $request->boolean('items'),
            'scope' => $request->input('scope'),
            'lang' => $request->input('lang'),
        ]);

        return redirect('whatsapp-receipts')->with('status', ['success' => 1, 'msg' => __('custwa.s_saved')]);
    }

    public function checkTemplates()
    {
        $business_id = $this->authorizeSettings();
        $acc = ClinicWhatsApp::account($business_id);
        if (! $acc || ! $acc->hasCredentials() || ! $acc->waba_id) {
            return redirect('whatsapp-receipts');
        }
        [$ok, $res] = ClinicWhatsApp::checkTemplates($acc);

        return redirect('whatsapp-receipts#cw_tpls')->with('status', $ok
            ? ['success' => 1, 'msg' => __('custwa.s_checked')]
            : ['success' => 0, 'msg' => ClinicWhatsApp::explain(null, $res)]);
    }

    /** May this user see this sale? (as the sales list lets them) */
    private function canSee(Transaction $t)
    {
        $u = auth()->user();
        if (! $u->can('sell.view') && ! $u->can('direct_sell.view') && ! $u->can('direct_sell.access') && ! $u->can('sell.create')
            && ! $u->can('sell.payments')) {
            if (! $u->can('view_own_sell_only') || (int) $t->created_by !== (int) $u->id) {
                return false;
            }
        }
        $locs = $u->permitted_locations();

        return $locs === 'all' || in_array((int) $t->location_id, array_map('intval', (array) $locs), true);
    }

    /** "Receipt on WhatsApp": WhatsApp opens with the receipt ready to send. */
    public function sale($id)
    {
        $t = Transaction::where('business_id', $this->bid())->where('type', 'sell')->findOrFail($id);
        abort_unless($this->canSee($t), 403, 'Unauthorized action.');
        $link = CustomerWhatsApp::saleFits($t) ? CustomerWhatsApp::link('receipt', $t->id) : null;
        if (! $link) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => __('custwa.no_message')]);
        }

        return redirect()->away($link);
    }

    /** "Delivery message on WhatsApp": the customer told when it comes, what is left to pay (App\Utils\Deliveries). */
    public function delivery($id)
    {
        $t = Transaction::where('business_id', $this->bid())->where('type', 'sell')->findOrFail($id);
        abort_unless($this->canSee($t), 403, 'Unauthorized action.');
        $link = CustomerWhatsApp::saleFits($t) ? CustomerWhatsApp::link('delivery', $t->id) : null;
        if (! $link) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => __('custwa.no_message')]);
        }

        return redirect()->away($link);
    }

    /** A payment "On WhatsApp": WhatsApp opens with the payment message ready to send. */
    public function payment($id)
    {
        $p = TransactionPayment::where('business_id', $this->bid())->findOrFail($id);
        $t = $p->transaction_id ? Transaction::where('business_id', $this->bid())->findOrFail($p->transaction_id) : null;
        abort_unless($t ? $this->canSee($t) : auth()->user()->can('sell.payments'), 403, 'Unauthorized action.');
        $link = CustomerWhatsApp::paymentFits($p) ? CustomerWhatsApp::link('payment', $p->id) : null;
        if (! $link) {
            return redirect()->back()->with('status', ['success' => 0, 'msg' => __('custwa.no_message')]);
        }

        return redirect()->away($link);
    }
}
