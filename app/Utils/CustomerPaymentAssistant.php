<?php

namespace App\Utils;

use App\BusinessLocation;
use App\Contact;
use App\TransactionPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Receive a payment" in the activity bubble: money a customer brings for what they owe (sales on
 * credit, part-paid sales, their opening balance). Who is paying (the customers who owe, biggest first), how
 * much (everything, part of it applied to the oldest invoices first, or the invoices chosen) and how, check
 * and save. For anyone allowed to take payments on sales, on a phone as well as a computer; also opened from
 * the phone till's "More" with the till's customer.
 *
 * The save is the system's own customer payment (TransactionUtil::payContactByInvoices, the "Pay" of a
 * customer, per invoice): one payment for the customer split over the invoices, the invoices' payment status,
 * the books (the payment's ledger posting) and the payment accounts all as there. The split is worked out
 * here and shown on the check screen, then saved exactly so. A payment taken while the person's cash
 * register is open goes into that register (ClinicCashier::postToRegister), so the drawer counts it.
 * Never more than the customer owes: there is nothing to apply extra money to.
 *
 * Only what the customer owes the business counts: finished sales and the opening balance not yet paid
 * (what the business owes a contact who is also a supplier is left out).
 *
 * Draft: contact_id, mode (all|part|pick), amount (part), picks [transaction ids] (pick), method,
 * location_id, date (Y-m-d), ref (Mobile Money / transfer / cheque number), note.
 *
 * The other side, paying what the business owes a supplier, is SupplierPaymentAssistant: the same flow with
 * the constants below changed.
 */
class CustomerPaymentAssistant
{
    public const LIST_MAX = 100;   // invoices shown (all of them count)

    public const LANG = 'prcv';                 // its texts

    public const PAY_PERM = 'sell.payments';    // who may use it

    public const VIEW_PERM = 'customer.view';   // sees all the contacts (else the ones they added)

    public const TYPES = ['customer', 'both'];  // the contacts

    public const DOC = 'sell';                  // what is paid (with the opening balance); the payment's due_payment_type

    public const TO_REGISTER = true;            // goes into the open cash register

    protected $util;

    public function __construct(Util $util = null)
    {
        $this->util = $util ?: new Util();
    }

    public static function available($user, $business_id)
    {
        try {
            return $user && $business_id && $user->can(static::PAY_PERM);
        } catch (\Throwable $e) {
            return false;
        }
    }

    // ------------------------------------------------------------------ what the flow needs

    public function setup($user, $business_id)
    {
        $locs = $this->locations($user, $business_id);
        $methods = [];
        foreach (array_keys($locs) as $lid) {
            $methods[$lid] = collect($this->methods($lid, $business_id))->map(fn ($n, $k) => ['id' => $k, 'name' => $n])->values()->all();
        }
        $all = $this->owedQuery($user, $business_id);
        $sum = DB::query()->fromSub($all, 'x')->selectRaw('COUNT(*) n, COALESCE(SUM(due), 0) total')->first();

        return [
            'locations' => collect($locs)->map(fn ($n, $id) => ['id' => $id, 'name' => $n])->values()->all(),
            'methods' => $methods,
            'today' => now()->toDateString(),
            'currency' => session('currency.symbol') ?: 'FCFA',
            'owed_total' => (float) ($sum->total ?? 0), 'owed_count' => (int) ($sum->n ?? 0),
            'owed_total_f' => $this->util->num_f((float) ($sum->total ?? 0)),
            'debtors' => $this->customers($user, $business_id, ''),
            'register' => static::TO_REGISTER && (bool) ClinicCashier::openRegister($user->id),
        ];
    }

    protected function locations($user, $business_id)
    {
        $all = BusinessLocation::forDropdown($business_id)->toArray();
        $permitted = $user->permitted_locations($business_id);
        if ($permitted !== 'all') {
            $all = array_intersect_key($all, array_flip((array) $permitted));
        }

        return $all;
    }

    protected function methods($location_id, $business_id)
    {
        try {
            $m = $this->util->payment_types($location_id, false, $business_id);
            unset($m['advance']);

            return $m;
        } catch (\Throwable $e) {
            return ['cash' => __('lang_v1.cash')];
        }
    }

    /** The customers this person may see: all of them, or (customer.view_own / no view right) the ones they added; never the walk-in customer. */
    protected function customerQuery($user, $business_id)
    {
        $q = Contact::where('contacts.business_id', $business_id)->whereIn('contacts.type', static::TYPES)->where('contacts.is_default', 0);
        if (! $user->can(static::VIEW_PERM)) {
            $q->where('contacts.created_by', $user->id);
        }

        return $q;
    }

    /** The invoices a customer can pay: finished sales and the opening balance, not marked paid. */
    protected function dueTransactions($business_id)
    {
        return DB::table('transactions as t')->where('t.business_id', $business_id)
            ->where(function ($w) {
                // a sale once final; a purchase as soon as it is recorded (as the supplier's Pay does)
                $w->where(fn ($x) => static::DOC === 'sell' ? $x->where('t.type', 'sell')->where('t.status', 'final') : $x->where('t.type', static::DOC))
                    ->orWhere('t.type', 'opening_balance');
            })
            ->where('t.payment_status', '!=', 'paid');
    }

    protected static function paidSql()
    {
        // as TransactionUtil::getTotalPaid (change given back is not paid)
        return '(SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments tp WHERE tp.transaction_id = t.id)';
    }

    /** One row per customer who owes: contact_id, due, oldest (the oldest unpaid invoice's date). */
    protected function owedQuery($user, $business_id, array $ids = null)
    {
        $q = $this->dueTransactions($business_id)
            ->join('contacts as c', 'c.id', '=', 't.contact_id')
            ->whereIn('c.type', static::TYPES)->where('c.is_default', 0)
            ->selectRaw('t.contact_id, SUM(GREATEST(t.final_total - ' . self::paidSql() . ', 0)) due, MIN(t.transaction_date) oldest')
            ->groupBy('t.contact_id')
            ->havingRaw('due > 0.004');
        if (! $user->can(static::VIEW_PERM)) {
            $q->where('c.created_by', $user->id);
        }
        if ($ids !== null) {
            $q->whereIn('t.contact_id', $ids ?: [0]);
        }

        return $q;
    }

    /** Every customer who owes: contact_id => due, oldest (App\Utils\PhoneShop). */
    public function owing($user, $business_id)
    {
        return $this->owedQuery($user, $business_id)->get()->keyBy('contact_id');
    }

    /** With nothing typed: the customers who owe the most. Else customers by name, company, phone or number, with what they owe. */
    public function customers($user, $business_id, $q)
    {
        $q = trim(mb_substr((string) $q, 0, 80));
        if ($q === '') {
            $rows = $this->owedQuery($user, $business_id)->orderByDesc('due')->limit(8)->get()->keyBy('contact_id');
            $cs = $rows->isEmpty() ? collect() : Contact::whereIn('id', $rows->keys())->get(['id', 'name', 'supplier_business_name', 'mobile', 'contact_id']);

            return $cs->map(fn ($c) => $this->row($c, $rows[$c->id] ?? null))->sortByDesc('due')->values()->all();
        }
        $like = '%' . addcslashes($q, '%_\\') . '%';
        $cs = $this->customerQuery($user, $business_id)->where(function ($w) use ($like) {
            $w->where('contacts.name', 'like', $like)->orWhere('contacts.supplier_business_name', 'like', $like)
                ->orWhere('contacts.mobile', 'like', $like)->orWhere('contacts.contact_id', 'like', $like);
        })->orderBy('contacts.name')->limit(8)->get(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.mobile', 'contacts.contact_id']);
        $owed = $cs->isEmpty() ? collect() : $this->owedQuery($user, $business_id, $cs->pluck('id')->all())->get()->keyBy('contact_id');

        return $cs->map(fn ($c) => $this->row($c, $owed[$c->id] ?? null))->sortByDesc('due')->values()->all();
    }

    protected function row($c, $o)
    {
        $due = $o ? round((float) $o->due, 4) : 0.0;

        return [
            'id' => $c->id, 'name' => $this->name($c), 'mobile' => (string) $c->mobile,
            'due' => $due, 'due_f' => $due > 0.004 ? $this->util->num_f($due) : null,
            'since' => $o && $o->oldest ? $this->util->format_date(substr($o->oldest, 0, 10)) : null,
        ];
    }

    protected function name($c)
    {
        $n = trim((string) $c->name);
        $b = trim((string) $c->supplier_business_name);

        return $b !== '' && $n !== '' && mb_strtolower($b) !== mb_strtolower($n) ? $b . ' (' . $n . ')' : ($b !== '' ? $b : $n);
    }

    /** What one customer owes, invoice by invoice, oldest first (the order "part of it" pays them off in). */
    public function invoices($business_id, $contact_id)
    {
        return $this->dueTransactions($business_id)->where('t.contact_id', $contact_id)
            ->select('t.id', 't.type', 't.invoice_no', 't.ref_no', 't.transaction_date', 't.final_total', DB::raw(self::paidSql() . ' as paid'),
                DB::raw(static::DOC === 'sell'
                    ? "(SELECT GROUP_CONCAT(p.name ORDER BY tsl.id SEPARATOR ', ') FROM transaction_sell_lines tsl JOIN products p ON p.id = tsl.product_id WHERE tsl.transaction_id = t.id AND tsl.parent_sell_line_id IS NULL) as items"
                    : "(SELECT GROUP_CONCAT(p.name ORDER BY pl.id SEPARATOR ', ') FROM purchase_lines pl JOIN products p ON p.id = pl.product_id WHERE pl.transaction_id = t.id) as items"))
            ->orderBy('t.transaction_date')->orderBy('t.id')
            ->get()
            ->map(function ($r) {
                $due = round((float) $r->final_total - (float) $r->paid, 4);
                $what = $r->type === 'opening_balance' ? __(static::LANG . '.opening_balance') : (string) $r->items;

                return [
                    'id' => (int) $r->id, 'no' => $r->type === 'opening_balance' ? __(static::LANG . '.opening_balance') : (static::DOC === 'sell' ? ($r->invoice_no ?: $r->ref_no) : ($r->ref_no ?: $r->invoice_no)),
                    'date' => $this->util->format_date(substr($r->transaction_date, 0, 10)),
                    'total' => (float) $r->final_total, 'paid' => (float) $r->paid, 'due' => $due,
                    'what' => mb_strlen($what) > 70 ? mb_substr($what, 0, 67) . '...' : $what,
                ];
            })
            ->filter(fn ($r) => $r['due'] > 0.004)
            ->values()
            ->all();
    }

    /** The customer chosen, what they owe and their invoices (the first LIST_MAX). */
    public function customer($user, $business_id, $contact_id)
    {
        $c = $this->customerQuery($user, $business_id)->where('contacts.id', (int) $contact_id)->first(['contacts.id', 'contacts.name', 'contacts.supplier_business_name', 'contacts.mobile', 'contacts.contact_id']);
        if (! $c) {
            return null;
        }
        $inv = $this->invoices($business_id, $c->id);
        $due = round(array_sum(array_column($inv, 'due')), 4);

        return [
            'id' => $c->id, 'name' => $this->name($c), 'mobile' => (string) $c->mobile, 'due' => $due, 'due_f' => $this->util->num_f($due),
            'invoices' => array_slice($inv, 0, self::LIST_MAX), 'more' => max(0, count($inv) - self::LIST_MAX),
        ];
    }

    // ------------------------------------------------------------------ check and save

    protected static function num($v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.,\-]/', '', (string) $v);
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $s)) {
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    /**
     * The draft turned into what will be saved: problems (each with its step), warnings, the split over the
     * invoices and the summary to tick.
     */
    public function check($user, $business_id, array $d)
    {
        $errors = [];
        $warnings = [];
        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';

        // 1. who
        $c = ! empty($d['contact_id']) ? $this->customer($user, $business_id, $d['contact_id']) : null;
        if (! $c) {
            return ['ok' => false, 'errors' => [['step' => 1, 'msg' => __(static::LANG . '.e_customer')]], 'warnings' => []];
        }
        $all = $this->invoices($business_id, $c['id']);
        if (! $all) {
            return ['ok' => false, 'errors' => [['step' => 1, 'msg' => __(static::LANG . '.e_owes_nothing', ['name' => $c['name']])]], 'warnings' => []];
        }
        $owed = $c['due'];

        // 2. how much, applied to which invoices
        $mode = in_array($d['mode'] ?? 'all', ['all', 'part', 'pick'], true) ? ($d['mode'] ?? 'all') : 'all';
        $split = [];
        if ($mode === 'pick') {
            $picks = array_map('intval', (array) ($d['picks'] ?? []));
            foreach ($all as $inv) {
                if (in_array($inv['id'], $picks, true)) {
                    $split[] = $inv + ['pay' => $inv['due']];
                }
            }
            if (! $split) {
                $errors[] = ['step' => 2, 'msg' => __(static::LANG . '.e_pick')];
            }
            $amount = round(array_sum(array_column($split, 'pay')), 4);
        } else {
            $amount = $mode === 'all' ? $owed : self::num($d['amount'] ?? null);
            if ($amount === null || $amount <= 0) {
                $errors[] = ['step' => 2, 'msg' => __(static::LANG . '.e_amount')];
                $amount = 0;
            } elseif ($amount > $owed + 0.004) {
                $errors[] = ['step' => 2, 'msg' => __(static::LANG . '.e_too_much', ['name' => $c['name'], 'owed' => $f($owed) . ' ' . $cur])];
            } else {
                $left = round($amount, 4);
                foreach ($all as $inv) {
                    if ($left <= 0.004) {
                        break;
                    }
                    $pay = min($inv['due'], $left);
                    $split[] = $inv + ['pay' => round($pay, 4)];
                    $left = round($left - $pay, 4);
                }
            }
        }

        // how and where
        $locs = $this->locations($user, $business_id);
        $loc = (int) ($d['location_id'] ?? 0);
        if (! $loc && count($locs) === 1) {
            $loc = (int) array_key_first($locs);
        }
        if (! isset($locs[$loc])) {
            $errors[] = ['step' => 2, 'msg' => __(static::LANG . '.e_location')];
        }
        $methods = $loc && isset($locs[$loc]) ? $this->methods($loc, $business_id) : [];
        $method = (string) ($d['method'] ?? '');
        if ($method === '' && isset($methods['cash'])) {
            $method = 'cash';
        }
        if (! isset($methods[$method])) {
            $errors[] = ['step' => 2, 'msg' => __(static::LANG . '.e_method')];
        }
        $date = ! empty($d['date']) ? self::date($d['date']) : now()->startOfDay();
        if (! $date || $date->gt(now()->endOfDay())) {
            $errors[] = ['step' => 2, 'msg' => __(static::LANG . '.e_date')];
            $date = $date ?: now()->startOfDay();
        } elseif ($date->lt(now()->subDays(30)->startOfDay())) {
            $warnings[] = ['step' => 2, 'msg' => __(static::LANG . '.w_old_date', ['date' => $this->util->format_date($date->toDateString())])];
        }
        $ref = trim(mb_substr(strip_tags((string) ($d['ref'] ?? '')), 0, 60));
        $note = trim(mb_substr(strip_tags((string) ($d['note'] ?? '')), 0, 500));

        // the same customer, the same amount, the same day: perhaps received already
        if (! $errors && TransactionPayment::where('business_id', $business_id)->where('payment_for', $c['id'])->whereNull('parent_id')
            ->whereDate('paid_on', $date->toDateString())->whereRaw('ABS(amount - ?) < 0.01', [$amount])->exists()) {
            $warnings[] = ['step' => 3, 'msg' => __(static::LANG . '.w_same_day', ['name' => $c['name'], 'amount' => $f($amount) . ' ' . $cur])];
        }

        $plan = ['customer' => $c, 'amount' => $amount, 'owed' => $owed, 'split' => $split, 'loc' => $loc, 'location' => $locs[$loc] ?? '',
            'method' => $method, 'method_name' => $methods[$method] ?? $method, 'date' => $date, 'ref' => $ref, 'note' => $note,
            'register' => static::TO_REGISTER && (bool) ClinicCashier::openRegister($user->id)];

        return [
            'ok' => ! $errors, 'errors' => $errors, 'warnings' => $warnings,
            'summary' => $errors ? [] : $this->summary($plan), 'plan' => $plan,
        ];
    }

    protected static function date($v)
    {
        try {
            $d = Carbon::createFromFormat('Y-m-d', substr((string) $v, 0, 10));

            return $d ? $d->startOfDay() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    protected function summary(array $p)
    {
        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';
        $left = max(0, round($p['owed'] - $p['amount'], 4));

        $pay = [[__(static::LANG . '.s_customer'), $p['customer']['name']], [__(static::LANG . '.s_owed_before'), $f($p['owed']) . ' ' . $cur],
            [__(static::LANG . '.s_received'), $f($p['amount']) . ' ' . $cur], [__(static::LANG . '.s_method'), $p['method_name'] . ($p['ref'] !== '' ? ' · ' . $p['ref'] : '')],
            [__(static::LANG . '.s_date'), $this->util->format_date($p['date']->toDateString())]];
        if (count($this->locations(auth()->user(), session('user.business_id'))) > 1) {
            $pay[] = [__(static::LANG . '.s_branch'), $p['location']];
        }
        if ($p['note'] !== '') {
            $pay[] = [__(static::LANG . '.s_note'), $p['note']];
        }
        $applied = [];
        foreach ($p['split'] as $s) {
            $rest = round($s['due'] - $s['pay'], 4);
            $applied[] = [$s['no'] . ' · ' . $s['date'], $f($s['pay']) . ' ' . $cur,
                $rest > 0.004 ? __(static::LANG . '.s_part', ['left' => $f($rest)]) : __(static::LANG . '.s_cleared')];
        }

        return [
            'sections' => [
                ['title' => __(static::LANG . '.sec_payment'), 'step' => 2, 'rows' => $pay],
                ['title' => __(static::LANG . '.sec_applied'), 'step' => 2, 'rows' => $applied, 'items' => true],
            ],
            'line' => $left > 0.004 ? __(static::LANG . '.s_left', ['name' => $p['customer']['name'], 'amount' => $f($left) . ' ' . $cur])
                : __(static::LANG . '.s_all_paid', ['name' => $p['customer']['name']]),
            'register' => $p['register'] && $p['method'] !== '' ? __(static::LANG . '.s_register') : '',
        ];
    }

    /** Saves the payment checked (the check is run again first). */
    public function create($user, $business_id, array $d)
    {
        $c = $this->check($user, $business_id, $d);
        if (! $c['ok']) {
            unset($c['plan']);

            return $c;
        }
        $p = $c['plan'];
        $paid_on = $p['date']->isToday() ? now() : $p['date']->copy()->setTime(12, 0);

        try {
            $parent = DB::transaction(function () use ($user, $business_id, $p, $paid_on) {
                $fields = ['contact_id' => $p['customer']['id'], 'due_payment_type' => static::DOC, 'method' => $p['method'],
                    'note' => $p['note'] !== '' ? $p['note'] : null, 'paid_on' => $paid_on->toDateTimeString()];
                // the number of the Mobile Money / transfer / cheque / card payment, where that way of paying keeps it
                if ($p['ref'] !== '') {
                    if (preg_match('/^custom_pay_(\d)$/', $p['method'], $m)) {
                        $fields['transaction_no_' . $m[1]] = $p['ref'];
                    } elseif ($p['method'] === 'cheque') {
                        $fields['cheque_number'] = $p['ref'];
                    } elseif ($p['method'] === 'card') {
                        $fields['card_transaction_number'] = $p['ref'];
                    } elseif ($p['method'] === 'bank_transfer') {
                        $fields['bank_account_number'] = $p['ref'];
                    } else {
                        $fields['note'] = trim($p['ref'] . ($p['note'] !== '' ? ' · ' . $p['note'] : ''));
                    }
                }
                $acc = json_decode((string) BusinessLocation::where('business_id', $business_id)->where('id', $p['loc'])->value('default_payment_accounts'), true);
                if (! empty($acc[$p['method']]['account'])) {
                    $fields['account_id'] = $acc[$p['method']]['account'];
                }
                $req = Request::create(url('payments/pay-contact-due'), 'POST', $fields);
                $req->setUserResolver(fn () => $user);
                $split = [];
                foreach ($p['split'] as $s) {
                    $split[$s['id']] = $s['pay'];
                }
                $parent = (new TransactionUtil())->payContactByInvoices($req, $split, false);

                // into the open cash register, as a payment taken at the till; each invoice's share to the books
                // now (they are inserted without Eloquent: the scheduled ledger:sync would post them only later)
                foreach (TransactionPayment::where('parent_id', $parent->id)->get(['id', 'transaction_id', 'amount']) as $ch) {
                    if (static::TO_REGISTER) {
                        ClinicCashier::postToRegister($user->id, $ch->transaction_id, $parent->method, $ch->amount);
                    }
                    try {
                        \App\Ledger\Services\LedgerSync::queue('payment', (int) $ch->id, (int) $business_id);
                    } catch (\Throwable $e) {
                        // the books catch up at the next ledger:sync
                    }
                }

                return $parent;
            });
        } catch (\Throwable $e) {
            \Log::emergency('Receive payment: ' . $e->getFile() . ':' . $e->getLine() . ' ' . $e->getMessage());

            return ['ok' => false, 'errors' => [['step' => 3, 'msg' => __('messages.something_went_wrong')]], 'warnings' => []];
        }

        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';
        $left = max(0, round($p['owed'] - $p['amount'], 4));
        $biz = \App\Business::where('id', $business_id)->value('name');
        $text = __(static::LANG . ($left > 0.004 ? '.wa_text_left' : '.wa_text_paid'), [
            'name' => $p['customer']['name'], 'amount' => $f($p['amount']) . ' ' . $cur, 'method' => $p['method_name'],
            'date' => $this->util->format_date($p['date']->toDateString()), 'left' => $f($left) . ' ' . $cur, 'business' => $biz,
        ]);
        $wa = null;
        if ($p['customer']['mobile'] !== '') {
            try {
                $wa = ClinicAppointments::whatsappLink($business_id, $p['customer']['mobile'], $text);
            } catch (\Throwable $e) {
                $wa = null;
            }
        }

        return [
            'ok' => true, 'id' => $parent->id, 'ref' => $parent->payment_ref_no, 'amount' => $f($p['amount']) . ' ' . $cur,
            'name' => $p['customer']['name'], 'contact_id' => $p['customer']['id'], 'left' => $left > 0.004 ? $f($left) . ' ' . $cur : null,
            'n' => count($p['split']), 'register' => $p['register'],
            'receipt' => url('payments/view-payment/' . $parent->id), 'whatsapp' => $wa,
            'contact' => $user->can(static::VIEW_PERM) || $user->can(static::VIEW_PERM . '_own') ? url('contacts/' . $p['customer']['id']) : null,
        ];
    }
}
