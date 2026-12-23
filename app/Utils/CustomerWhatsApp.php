<?php

namespace App\Utils;

use App\Business;
use App\ClinicWhatsappMessage;
use App\Contact;
use App\Transaction;
use App\TransactionPayment;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * PosInnova: the customer gets the receipt of a sale on WhatsApp (with what they still owe), and a
 * message each time a payment is received (with the balance left).
 *
 * How it goes:
 * - the business connected its own WhatsApp number (ClinicWhatsappAccount, Meta's Cloud API) and the
 *   two messages are approved by Meta → PosInnova sends them by itself, after the answer has gone to
 *   the till (app()->terminating), and logs them with the sale / the payment;
 * - otherwise → the screen shows "Send on WhatsApp": a wa.me link with the message ready, sent from
 *   the counter's own WhatsApp with one tap.
 *
 * The sale screens call afterSale(); every payment comes through the TransactionPaymentAdded event
 * (App\Listeners\NotifyCustomerPayment). What a request collected is decided after the controller
 * answered (App\Http\Middleware\AttachCustomerWhatsApp adds the "Send on WhatsApp" links to the
 * answer). Never throws: WhatsApp must not stop a sale.
 */
class CustomerWhatsApp
{
    const KINDS = ['receipt', 'payment'];

    const DEFAULTS = [
        'receipt' => 0,        // the receipt after each sale
        'payment' => 0,        // a message for each payment received
        'delivery' => 0,       // the customer told when the delivery is planned, on its way, delivered (Deliveries)
        'scope' => 'till',     // till: sales of the till only | all: patients, hotel, pressing, gym bills too
        'lang' => 'fr',
        'items' => 1,          // list the items in the message sent from the counter
        'tpl' => [],           // template names, when not the default ones
        'stopped' => [],       // numbers that wrote STOP
    ];

    const TPL_DEFAULTS = ['receipt' => 'posinnova_receipt', 'payment' => 'posinnova_payment'];

    /** Sale types whose payments are the customer's (as getContactDue counts them). */
    const SALE_TYPES = ['sell', 'hms_booking', 'gym_subscription', 'opening_balance'];

    private static $cache = [];

    /** What this request collected: [['receipt', transaction_id] | ['payment', payment_id]]. */
    private static $pending = [];

    /** The collected messages, once decided: [key => item]. */
    private static $decided = null;

    private static $hooked = false;

    /* ------------------------------------------------------------------ settings */

    public static function settings($business_id)
    {
        if (! isset(self::$cache[$business_id])) {
            try {
                $raw = DB::table('customer_wa_settings')->where('business_id', $business_id)->value('settings');
            } catch (\Illuminate\Database\QueryException $e) {
                $raw = null;   // not migrated yet (an install updated before `migrate`): everything stays off, no page breaks
            }
            $s = array_merge(self::DEFAULTS, (array) json_decode((string) $raw, true));
            $s['tpl'] = (array) $s['tpl'];
            $s['stopped'] = array_values((array) $s['stopped']);
            $s['lang'] = in_array($s['lang'], ['fr', 'en'], true) ? $s['lang'] : 'fr';
            $s['scope'] = $s['scope'] === 'all' ? 'all' : 'till';
            self::$cache[$business_id] = $s;
        }

        return self::$cache[$business_id];
    }

    public static function save($business_id, array $values)
    {
        $s = array_merge(self::settings($business_id), array_intersect_key($values, self::DEFAULTS));
        foreach (['receipt', 'payment', 'delivery', 'items'] as $k) {
            $s[$k] = empty($s[$k]) ? 0 : 1;
        }
        DB::table('customer_wa_settings')->updateOrInsert(['business_id' => $business_id], ['settings' => json_encode($s), 'updated_at' => now()]);
        DB::table('customer_wa_settings')->where('business_id', $business_id)->whereNull('created_at')->update(['created_at' => now()]);
        unset(self::$cache[$business_id]);

        return self::settings($business_id);
    }

    public static function forget()
    {
        self::$cache = [];
        self::$pending = [];
        self::$decided = null;
    }

    /** Is any message switched on? */
    public static function on($business_id)
    {
        $s = self::settings($business_id);

        return ! empty($s['receipt']) || ! empty($s['payment']) || ! empty($s['delivery']);
    }

    public static function templateName($business_id, $kind)
    {
        $t = self::settings($business_id)['tpl'][$kind] ?? null;

        return is_string($t) && preg_match('/^[a-z0-9_]{1,100}$/', $t) ? $t : self::TPL_DEFAULTS[$kind];
    }

    /** The template names to look for at Meta (ClinicWhatsApp::checkTemplates). */
    public static function templateNames($business_id)
    {
        return array_map(fn ($k) => self::templateName($business_id, $k), self::KINDS);
    }

    /** The business's WhatsApp account when it can send (connected and switched on). */
    public static function account($business_id)
    {
        $acc = ClinicWhatsApp::account($business_id);

        return $acc && $acc->ready() ? $acc : null;
    }

    /** Will a message of this kind go by itself (account ready, Meta approved the message)? */
    public static function automatic($business_id, $kind, $to = null)
    {
        $acc = self::account($business_id);
        if (! $acc) {
            return false;
        }
        if ($to && ClinicWhatsApp::canReply($business_id, $to)) {
            return true;
        }

        return strtoupper((string) $acc->templateStatus(self::templateName($business_id, $kind), self::settings($business_id)['lang'])) === 'APPROVED';
    }

    /* ------------------------------------------------------------------ the customer */

    /** The customer's WhatsApp number (none for the walk-in customer, a supplier, or no mobile). */
    public static function number(?Contact $c)
    {
        if (! $c || ! empty($c->is_default) || $c->type === 'supplier') {
            return null;
        }

        return ClinicWhatsApp::waNumber($c->business_id, $c->mobile);
    }

    public static function stopped($business_id, $number)
    {
        return $number && in_array((string) $number, self::settings($business_id)['stopped'], true);
    }

    /** STOP on the business's WhatsApp: no more receipts or payment messages to that number. */
    public static function stop($business_id, $number)
    {
        try {
            if (! $number || ! DB::table('customer_wa_settings')->where('business_id', $business_id)->exists()) {
                return false;
            }
            $stopped = self::settings($business_id)['stopped'];
            if (! in_array((string) $number, $stopped, true)) {
                $stopped[] = (string) $number;
                self::save($business_id, ['stopped' => array_slice($stopped, -2000)]);
            }

            return true;
        } catch (\Throwable $e) {
            Log::warning('Customer WhatsApp stop failed', ['business_id' => $business_id, 'error' => $e->getMessage()]);

            return false;
        }
    }

    /** What the customer owes the business in all (sales, opening balance… less payments and returns). */
    public static function balance(Contact $c)
    {
        return max(0, round((float) (new Util())->getContactDue($c->id, $c->business_id, 'customer'), 2));
    }

    /* ------------------------------------------------------------------ words */

    public static function money($business_id, $v)
    {
        $v = round((float) $v, 2);
        $sym = trim((string) optional(optional(Business::find($business_id))->currency)->symbol) ?: 'FCFA';

        return number_format($v, abs($v - round($v)) < 0.005 ? 0 : 2, '.', ' ').' '.$sym;
    }

    /** Meta refuses empty values, line breaks and long runs of spaces in a variable. */
    public static function clean($text)
    {
        $text = trim(preg_replace('/\s+/u', ' ', (string) $text));

        return $text === '' ? '-' : mb_substr($text, 0, 200);
    }

    public static function name(Contact $c)
    {
        return trim((string) ($c->name ?: $c->supplier_business_name)) ?: trim($c->first_name.' '.$c->last_name);
    }

    private static function date($d)
    {
        return $d ? Carbon::parse($d)->format('d/m/Y H:i') : '';
    }

    private static function businessName($business_id)
    {
        return (string) Business::where('id', $business_id)->value('name');
    }

    /** The template text with its {{n}} filled in (what the customer reads). */
    public static function renderTemplate($kind, $lang, array $params)
    {
        $text = __('custwa.tpl_'.$kind, [], $lang);
        foreach (array_values($params) as $i => $p) {
            $text = str_replace('{{'.($i + 1).'}}', (string) $p, $text);
        }

        return $text;
    }

    /* ------------------------------------------------------------------ a sale */

    /** Can this sale have a receipt on WhatsApp at all (whatever the settings)? */
    public static function saleFits(Transaction $t)
    {
        return $t->type === 'sell' && $t->status === 'final' && empty($t->is_suspend) && empty($t->is_quotation);
    }

    public static function saleValues(Transaction $t)
    {
        $paid = (float) TransactionPayment::where('transaction_id', $t->id)->selectRaw('COALESCE(SUM(IF(is_return = 1, -amount, amount)), 0) s')->value('s');

        return ['total' => (float) $t->final_total, 'paid' => $paid, 'due' => max(0, round((float) $t->final_total - $paid, 2))];
    }

    public static function invoiceUrl(Transaction $t)
    {
        try {
            return (new Util())->getInvoiceUrl($t->id, $t->business_id);
        } catch (\Throwable $e) {
            return '';
        }
    }

    /** The template's values: name, business, invoice, date, total, paid, left on it, balance, link. */
    public static function saleParams(Transaction $t, $lang)
    {
        $bid = $t->business_id;
        $v = self::saleValues($t);

        return array_map([self::class, 'clean'], [
            self::name($t->contact), self::businessName($bid), $t->invoice_no, self::date($t->transaction_date),
            self::money($bid, $v['total']), self::money($bid, $v['paid']), self::money($bid, $v['due']),
            self::money($bid, self::balance($t->contact)), self::invoiceUrl($t),
        ]);
    }

    /** The full receipt (sent from the counter, or inside 24 hours of the customer's last message). */
    public static function saleText(Transaction $t, $lang)
    {
        $bid = $t->business_id;
        $v = self::saleValues($t);
        $L = fn ($k, $r = []) => __('custwa.'.$k, $r, $lang);
        $out = ['*'.self::businessName($bid).'*', $L('r_hello', ['name' => self::name($t->contact)]),
            $L('r_invoice', ['no' => $t->invoice_no, 'date' => self::date($t->transaction_date)])];
        if (! empty(self::settings($bid)['items'])) {
            $lines = $t->sell_lines()->with(['product', 'variations', 'sub_unit'])->whereNull('parent_sell_line_id')->get();
            foreach ($lines->take(25) as $l) {
                $name = optional($l->product)->name;
                $var = optional($l->variations)->name;
                if ($var && $var !== 'DUMMY') {
                    $name .= ' '.$var;
                }
                $mult = (float) (optional($l->sub_unit)->base_unit_multiplier ?: 1);
                $qty = round((float) $l->quantity / ($mult ?: 1), 2);
                $unit = optional($l->sub_unit)->short_name;
                $out[] = '• '.rtrim(rtrim(number_format($qty, 2, '.', ''), '0'), '.').($unit ? ' '.$unit : '').' × '.trim($name)
                    .' — '.self::money($bid, (float) $l->unit_price_inc_tax * (float) $l->quantity);
            }
            if ($lines->count() > 25) {
                $out[] = $L('r_more_items', ['n' => $lines->count() - 25]);
            }
        }
        $out[] = $L('r_total', ['v' => self::money($bid, $v['total'])]);
        $out[] = $L('r_paid', ['v' => self::money($bid, $v['paid'])]);
        if ($v['due'] > 0) {
            $out[] = $L('r_left', ['v' => self::money($bid, $v['due'])]);
        }
        $bal = self::balance($t->contact);
        $out[] = $bal > 0 ? $L('r_balance', ['v' => self::money($bid, $bal)]) : $L('r_owe_nothing');
        $url = self::invoiceUrl($t);
        if ($url) {
            $out[] = $L('r_link', ['url' => $url]);
        }
        $out[] = $L('r_thanks');

        return implode("\n", $out);
    }

    /* ------------------------------------------------------------------ a payment */

    /** The sale a payment is for (null: a payment against the customer's account, split over invoices). */
    private static function paymentTransaction(TransactionPayment $p)
    {
        return $p->transaction_id ? Transaction::find($p->transaction_id) : null;
    }

    public static function paymentContact(TransactionPayment $p)
    {
        $t = self::paymentTransaction($p);
        $id = $t ? $t->contact_id : $p->payment_for;

        return $id ? Contact::find($id) : null;
    }

    /** Can this payment have a message at all: money in from a customer, not the change given back. */
    public static function paymentFits(TransactionPayment $p, $scope = 'all')
    {
        if (! empty($p->is_return) || (float) $p->amount <= 0 || ! empty($p->parent_id) || $p->method === 'advance') {
            return false;
        }
        $t = self::paymentTransaction($p);
        if (! $t) {
            // paid against the account: its children carry the invoices (all of them the customer's sales)
            $c = $p->payment_for ? Contact::find($p->payment_for) : null;
            if (! $c || $c->type === 'supplier') {
                return false;
            }
            $kids = Transaction::whereIn('id', TransactionPayment::where('parent_id', $p->id)->pluck('transaction_id'))->get(['type', 'origin']);
            if ($kids->isEmpty()) {
                return $c->type === 'customer';
            }
            foreach ($kids as $k) {
                if (! in_array($k->type, self::SALE_TYPES, true) || ($scope === 'till' && (! in_array($k->type, ['sell', 'opening_balance'], true) || ! empty($k->origin)))) {
                    return false;
                }
            }

            return true;
        }
        if (! in_array($t->type, self::SALE_TYPES, true)) {
            return false;
        }
        if ($t->type === 'sell' && $t->status !== 'final') {
            return false;
        }
        if ($scope === 'till') {
            return in_array($t->type, ['sell', 'opening_balance'], true) && empty($t->origin);
        }

        return true;
    }

    /** The invoices a payment went to. */
    public static function paymentInvoices(TransactionPayment $p)
    {
        if ($p->transaction_id) {
            return array_filter([(string) Transaction::where('id', $p->transaction_id)->where('type', 'sell')->value('invoice_no')]);
        }

        return Transaction::whereIn('id', TransactionPayment::where('parent_id', $p->id)->pluck('transaction_id'))
            ->where('type', 'sell')->orderBy('id')->pluck('invoice_no')->filter()->values()->all();
    }

    /** The template's values: name, business, amount, date, reference, balance left. */
    public static function paymentParams(TransactionPayment $p, $lang)
    {
        $c = self::paymentContact($p);
        $bid = $c->business_id;

        return array_map([self::class, 'clean'], [
            self::name($c), self::businessName($bid), self::money($bid, $p->amount), self::date($p->paid_on),
            $p->payment_ref_no ?: '-', self::money($bid, self::balance($c)),
        ]);
    }

    public static function paymentText(TransactionPayment $p, $lang)
    {
        $c = self::paymentContact($p);
        $bid = $c->business_id;
        $L = fn ($k, $r = []) => __('custwa.'.$k, $r, $lang);
        $methods = (new Util())->payment_types(null, true, $bid);
        $out = ['*'.self::businessName($bid).'*', $L('p_hello', ['name' => self::name($c)]),
            $L('p_received', ['v' => self::money($bid, $p->amount), 'date' => self::date($p->paid_on)])];
        $how = $methods[$p->method] ?? null;
        if ($how) {
            $out[] = $L('p_method', ['m' => $how]);
        }
        if ($p->payment_ref_no) {
            $out[] = $L('p_ref', ['ref' => $p->payment_ref_no]);
        }
        $inv = self::paymentInvoices($p);
        if ($inv) {
            $out[] = $L('p_for', ['list' => implode(', ', array_slice($inv, 0, 20))]);
        }
        // a deposit on a sales order says where the order stands, not "you owe nothing" (App\Utils\OrderDeposits)
        $order = $p->sales_order_id ? Transaction::where('type', 'sales_order')->find($p->sales_order_id) : null;
        if ($order) {
            $given = OrderDeposits::sum($order->id)['given'];
            $out[] = __('shopkit.wa_order', ['no' => $order->invoice_no, 'total' => self::money($bid, $order->final_total), 'given' => self::money($bid, $given)], $lang);
            $out[] = __('shopkit.wa_left', ['left' => self::money($bid, max(0, (float) $order->final_total - $given))], $lang);
        } else {
            $bal = self::balance($c);
            $out[] = $bal > 0 ? $L('p_balance', ['v' => self::money($bid, $bal)]) : $L('p_owe_nothing');
        }
        $out[] = $L('p_thanks');

        return implode("\n", $out);
    }

    /* ------------------------------------------------------------------ collecting */

    /** A sale was recorded (after its commit): the receipt is to go. */
    public static function afterSale(Transaction $t)
    {
        try {
            if (! self::settings($t->business_id)['receipt'] || ! self::saleFits($t)) {
                return;
            }
            self::collect('receipt', $t->id);
        } catch (\Throwable $e) {
            Log::warning('Customer WhatsApp receipt: '.$e->getMessage());
        }
    }

    /**
     * A sale's delivery changed (status or day): the customer is told (App\Utils\Deliveries). Free text only:
     * it goes by itself when the customer wrote to the business within 24 hours, else from the counter.
     */
    public static function deliveryChanged(Transaction $t, $before_status, $before_date)
    {
        try {
            if (! self::settings($t->business_id)['delivery'] || ! self::saleFits($t) || ! Deliveries::worthTelling($t, $before_status, $before_date)) {
                return;
            }
            self::collect('delivery', $t->id);
        } catch (\Throwable $e) {
            Log::warning('Customer WhatsApp delivery: '.$e->getMessage());
        }
    }

    /** A payment was added (TransactionPaymentAdded, maybe still inside its database transaction). */
    public static function paymentAdded(TransactionPayment $p)
    {
        try {
            $bid = $p->business_id ?: optional(Transaction::find($p->transaction_id))->business_id;
            if (! $bid || ! self::settings($bid)['payment']) {
                return;
            }
            self::collect('payment', $p->id);
        } catch (\Throwable $e) {
            Log::warning('Customer WhatsApp payment: '.$e->getMessage());
        }
    }

    private static function collect($kind, $id)
    {
        self::$pending[] = [$kind, (int) $id];
        self::$decided = null;
        if (! self::$hooked) {
            self::$hooked = true;
            app()->terminating(function () {
                self::flush();
            });
        }
    }

    public static function hasPending()
    {
        return ! empty(self::$pending);
    }

    /**
     * What this request's messages become, once its records are saved: each one goes by itself
     * ('auto') or waits for a tap on "Send on WhatsApp" ('link'). The receipt of a sale says what was
     * paid at the till, so that sale's own payments get no second message.
     */
    public static function decide()
    {
        if (self::$decided !== null) {
            return self::$decided;
        }
        $out = [];
        $receipts = array_column(array_filter(self::$pending, fn ($x) => $x[0] === 'receipt'), 1);
        foreach (self::$pending as [$kind, $id]) {
            $key = $kind.':'.$id;
            if (isset($out[$key])) {
                continue;
            }
            try {
                $item = $kind === 'receipt' ? self::decideSale($id) : ($kind === 'delivery' ? self::decideDelivery($id) : self::decidePayment($id, $receipts));
            } catch (\Throwable $e) {
                Log::warning('Customer WhatsApp: '.$e->getMessage());
                $item = null;
            }
            if ($item) {
                $out[$key] = $item;
            }
        }

        return self::$decided = $out;
    }

    private static function decideSale($id)
    {
        $t = Transaction::with('contact')->find($id);
        if (! $t || ! self::saleFits($t) || ! $t->contact) {
            return null;
        }
        $bid = $t->business_id;
        $s = self::settings($bid);
        if (! $s['receipt'] || ($s['scope'] === 'till' && ! empty($t->origin))) {
            return null;
        }
        $to = self::number($t->contact);
        if (! $to || self::stopped($bid, $to)) {
            return null;
        }

        return ['kind' => 'receipt', 'id' => $t->id, 'business_id' => $bid, 'to' => $to, 'name' => self::name($t->contact),
            'mode' => self::automatic($bid, 'receipt', $to) ? 'auto' : 'link'];
    }

    private static function decideDelivery($id)
    {
        $t = Transaction::with('contact')->find($id);
        if (! $t || ! $t->contact) {
            return null;
        }
        $bid = $t->business_id;
        $to = self::number($t->contact);
        if (! $to || self::stopped($bid, $to)) {
            return null;
        }
        // no Meta template for it: by itself only inside the 24 hours after the customer's last message
        $auto = self::account($bid) && ClinicWhatsApp::canReply($bid, $to);

        return ['kind' => 'delivery', 'id' => $t->id, 'business_id' => $bid, 'to' => $to, 'name' => self::name($t->contact), 'mode' => $auto ? 'auto' : 'link'];
    }

    private static function decidePayment($id, array $receipts)
    {
        $p = TransactionPayment::find($id);
        if (! $p || ($p->transaction_id && in_array((int) $p->transaction_id, $receipts, true))) {
            return null;
        }
        $c = self::paymentContact($p);
        if (! $c) {
            return null;
        }
        $bid = $c->business_id;
        $s = self::settings($bid);
        if (! $s['payment'] || ! self::paymentFits($p, $s['scope'])) {
            return null;
        }
        $to = self::number($c);
        if (! $to || self::stopped($bid, $to)) {
            return null;
        }

        return ['kind' => 'payment', 'id' => $p->id, 'business_id' => $bid, 'to' => $to, 'name' => self::name($c),
            'mode' => self::automatic($bid, 'payment', $to) ? 'auto' : 'link'];
    }

    /** What the screen shows: the messages that went by themselves, and the links for the others. */
    public static function forScreen()
    {
        $out = [];
        foreach (self::decide() as $it) {
            $lang = self::settings($it['business_id'])['lang'];
            $row = ['kind' => $it['kind'], 'mode' => $it['mode'], 'to' => '+'.$it['to'], 'name' => $it['name']];
            $row['text'] = __('custwa.screen_'.$it['kind'].'_'.$it['mode'], ['name' => $it['name']]);
            if ($it['mode'] === 'link') {
                $row['link'] = self::link($it['kind'], $it['id']);
                $row['button'] = __('custwa.send_on_wa');
            }
            $out[] = $row;
        }

        return $out;
    }

    /** Sends the messages that go by themselves (after the answer has gone). */
    public static function flush()
    {
        $items = self::decide();
        self::$pending = [];
        self::$decided = null;
        $sent = [];
        foreach ($items as $it) {
            if ($it['mode'] === 'auto') {
                $sent[] = self::sendNow($it['kind'], $it['id']);
            }
        }

        return array_filter($sent);
    }

    /* ------------------------------------------------------------------ sending */

    /** The wa.me link with the message ready (no number: WhatsApp asks whom to send it to). */
    public static function link($kind, $id)
    {
        if ($kind === 'receipt' || $kind === 'delivery') {
            $t = Transaction::with('contact')->find($id);
            if (! $t || ! $t->contact) {
                return null;
            }
            $lang = self::settings($t->business_id)['lang'];
            $text = $kind === 'delivery' ? Deliveries::text($t, $lang) : self::saleText($t, $lang);
            $to = self::number($t->contact);
        } else {
            $p = TransactionPayment::find($id);
            $c = $p ? self::paymentContact($p) : null;
            if (! $c) {
                return null;
            }
            $text = self::paymentText($p, self::settings($c->business_id)['lang']);
            $to = self::number($c);
        }

        return 'https://wa.me/'.($to ?: '').'?text='.rawurlencode($text);
    }

    /**
     * Sends one message through the business's WhatsApp account: the full text inside 24 hours of the
     * customer's last message, else the approved template. Returns the logged message, or null.
     */
    public static function sendNow($kind, $id, $user_id = null)
    {
        try {
            if ($kind === 'receipt' || $kind === 'delivery') {
                $t = Transaction::with('contact')->find($id);
                $c = $t ? $t->contact : null;
                $p = null;
            } else {
                $p = TransactionPayment::find($id);
                $c = $p ? self::paymentContact($p) : null;
                $t = null;
            }
            if (! $c) {
                return null;
            }
            $bid = $c->business_id;
            $acc = self::account($bid);
            $to = self::number($c);
            if (! $acc || ! $to || self::stopped($bid, $to)) {
                return null;
            }
            $lang = self::settings($bid)['lang'];
            $meta = ['kind' => 'cust_'.$kind, 'contact_id' => $c->id, 'created_by' => $user_id ?: auth()->id()];
            if ($kind === 'delivery') {
                if (! ClinicWhatsApp::canReply($bid, $to)) {
                    return null;
                }
                $msg = ClinicWhatsApp::sendText($acc, $to, Deliveries::text($t, $lang), $meta);
            } elseif (ClinicWhatsApp::canReply($bid, $to)) {
                $text = $kind === 'receipt' ? self::saleText($t, $lang) : self::paymentText($p, $lang);
                $msg = ClinicWhatsApp::sendText($acc, $to, $text, $meta);
            } else {
                $params = $kind === 'receipt' ? self::saleParams($t, $lang) : self::paymentParams($p, $lang);
                $tpl = self::templateName($bid, $kind);
                if (strtoupper((string) $acc->templateStatus($tpl, $lang)) !== 'APPROVED') {
                    return null;
                }
                $msg = ClinicWhatsApp::sendTemplate($acc, $to, $tpl, $lang, $params, $meta + ['body' => self::renderTemplate($kind, $lang, $params)]);
            }
            $msg->transaction_id = $t ? $t->id : $p->transaction_id;
            $msg->transaction_payment_id = $p ? $p->id : null;
            $msg->save();

            return $msg;
        } catch (\Throwable $e) {
            Log::warning('Customer WhatsApp send failed', ['kind' => $kind, 'id' => $id, 'error' => $e->getMessage()]);

            return null;
        }
    }

    /** The messages sent for a sale (its receipt and its payments), newest first. */
    public static function sentFor(Transaction $t)
    {
        $pids = TransactionPayment::where('transaction_id', $t->id)->pluck('id');

        return ClinicWhatsappMessage::where('business_id', $t->business_id)
            ->where(fn ($q) => $q->where('transaction_id', $t->id)->orWhereIn('transaction_payment_id', $pids->all() ?: [0]))
            ->whereIn('kind', ['cust_receipt', 'cust_payment', 'cust_delivery'])->orderByDesc('id')->get();
    }

    /** Example values of a message, for Meta's template form. */
    public static function sampleParams($business_id, $kind, $lang)
    {
        $biz = self::businessName($business_id) ?: 'Boutique';
        $now = Carbon::now()->format('d/m/Y H:i');

        return $kind === 'receipt'
            ? ['Jean Mbarga', $biz, '0042', $now, self::money($business_id, 15000), self::money($business_id, 10000), self::money($business_id, 5000),
                self::money($business_id, 12500), url('invoice/abc123')]
            : ['Jean Mbarga', $biz, self::money($business_id, 5000), $now, 'SP2026/0042', self::money($business_id, 7500)];
    }
}
