<?php

namespace App\Utils;

use App\BusinessLocation;
use App\ExpenseCategory;
use App\Events\ExpenseCreatedOrModified;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Record an expense" in the activity bubble: money spent to run the business (transport, electricity,
 * rent, a salary advance…), in two steps and a check: what it was for (the business's own categories, the ones
 * used most first, plus ready-made ones made on save), how much and how it was paid (or not paid yet), check
 * and save. For anyone allowed to add expenses, on a phone as well as a computer.
 *
 * The save is the Expenses screen's own (TransactionUtil::createExpense, its payment, the activity log and
 * ExpenseCreatedOrModified for the books), and, as when an expense is added at the till, a paid expense comes
 * out of the person's open cash register (CashRegisterUtil::addSellPayments), so the drawer count is right.
 *
 * Draft: category_id | category_new (a name), sub_category_id, amount, what (what exactly, kept as the note),
 * pay (paid|unpaid), method, location_id, date (Y-m-d), ref (receipt / bill number).
 */
class ExpenseAssistant
{
    public const SUGGEST = ['transport', 'electricity', 'water', 'rent', 'salaries', 'airtime', 'fuel', 'repairs', 'cleaning', 'meals', 'taxes', 'charges', 'other'];

    protected $util;

    public function __construct(Util $util = null)
    {
        $this->util = $util ?: new Util();
    }

    public static function available($user, $business_id)
    {
        try {
            if (! $user || ! $business_id || ! $user->can('expense.add')) {
                return false;
            }
            $mods = session('business.enabled_modules');

            return ! is_array($mods) || in_array('expenses', $mods, true);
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
        $cats = $this->categories($business_id);
        $have = collect($cats)->pluck('name')->map(fn ($n) => mb_strtolower(trim($n)))->all();
        $suggest = collect(self::SUGGEST)->map(fn ($k) => __('pexp.cat_' . $k))
            ->reject(fn ($n) => in_array(mb_strtolower($n), $have, true))->values()->all();
        $recent = DB::table('transactions as t')->leftJoin('expense_categories as c', 'c.id', '=', 't.expense_category_id')
            ->where('t.business_id', $business_id)->where('t.type', 'expense')->where('t.created_by', $user->id)
            ->orderByDesc('t.id')->limit(5)
            ->get(['t.expense_category_id', 't.expense_sub_category_id', 't.final_total', 't.additional_notes', 'c.name']);

        return [
            'locations' => collect($locs)->map(fn ($n, $id) => ['id' => $id, 'name' => $n])->values()->all(),
            'methods' => $methods,
            'categories' => $cats,
            'suggest' => $suggest,
            'recent' => $recent->filter(fn ($r) => $r->expense_category_id)->map(fn ($r) => [
                'category_id' => (int) $r->expense_category_id, 'sub_category_id' => $r->expense_sub_category_id ? (int) $r->expense_sub_category_id : null,
                'name' => (string) $r->name, 'amount' => (float) $r->final_total, 'amount_f' => $this->util->num_f((float) $r->final_total),
                'what' => mb_substr((string) $r->additional_notes, 0, 60),
            ])->unique(fn ($r) => $r['category_id'] . '|' . $r['amount'] . '|' . $r['what'])->values()->all(),
            'today' => now()->toDateString(),
            'currency' => session('currency.symbol') ?: 'FCFA',
            'register' => (bool) ClinicCashier::openRegister($user->id),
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

    /** The business's categories (with their sub-categories), the ones used most first. */
    public function categories($business_id)
    {
        $all = ExpenseCategory::where('business_id', $business_id)->get(['id', 'name', 'parent_id']);
        $used = DB::table('transactions')->where('business_id', $business_id)->where('type', 'expense')
            ->whereNotNull('expense_category_id')->groupBy('expense_category_id')->selectRaw('expense_category_id id, COUNT(*) n')->pluck('n', 'id');

        return $all->whereNull('parent_id')->map(fn ($c) => [
            'id' => $c->id, 'name' => $c->name, 'n' => (int) ($used[$c->id] ?? 0),
            'subs' => $all->where('parent_id', $c->id)->map(fn ($s) => ['id' => $s->id, 'name' => $s->name])->values()->all(),
        ])->sortBy([['n', 'desc'], ['name', 'asc']])->values()->all();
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

    protected static function date($v)
    {
        try {
            $d = Carbon::createFromFormat('Y-m-d', substr((string) $v, 0, 10));

            return $d ? $d->startOfDay() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** A number in the form's own format (createExpense and the register read amounts back with num_uf). */
    protected function fmtIn($n)
    {
        $dec = session('currency.decimal_separator') ?: '.';
        $s = rtrim(rtrim(number_format((float) $n, 4, '.', ''), '0'), '.');

        return str_replace('.', $dec, $s === '' ? '0' : $s);
    }

    public function check($user, $business_id, array $d)
    {
        $errors = [];
        $warnings = [];
        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';

        // 1. what for
        $cat = null;
        $sub = null;
        $new = null;
        if (! empty($d['category_id'])) {
            $cat = ExpenseCategory::where('business_id', $business_id)->whereNull('parent_id')->find((int) $d['category_id']);
            if (! $cat) {
                $errors[] = ['step' => 1, 'msg' => __('pexp.e_category')];
            } elseif (! empty($d['sub_category_id'])) {
                $sub = ExpenseCategory::where('business_id', $business_id)->where('parent_id', $cat->id)->find((int) $d['sub_category_id']);
            }
        } else {
            $new = trim(mb_substr(strip_tags((string) ($d['category_new'] ?? '')), 0, 60));
            if (mb_strlen($new) < 2) {
                $errors[] = ['step' => 1, 'msg' => __('pexp.e_category')];
                $new = null;
            } elseif ($same = ExpenseCategory::where('business_id', $business_id)->whereNull('parent_id')->whereRaw('LOWER(name) = ?', [mb_strtolower($new)])->first()) {
                $cat = $same;   // already there (typed again): that one
                $new = null;
            }
        }
        $what = trim(mb_substr(strip_tags((string) ($d['what'] ?? '')), 0, 300));

        // 2. how much, how paid, when, where
        $amount = self::num($d['amount'] ?? null);
        if ($amount === null || $amount <= 0) {
            $errors[] = ['step' => 2, 'msg' => __('pexp.e_amount')];
            $amount = 0;
        }
        $pay = ($d['pay'] ?? 'paid') === 'unpaid' ? 'unpaid' : 'paid';
        $locs = $this->locations($user, $business_id);
        $loc = (int) ($d['location_id'] ?? 0);
        if (! $loc && count($locs) === 1) {
            $loc = (int) array_key_first($locs);
        }
        if (! isset($locs[$loc])) {
            $errors[] = ['step' => 2, 'msg' => __('pexp.e_location')];
        }
        $methods = isset($locs[$loc]) ? $this->methods($loc, $business_id) : [];
        $method = (string) ($d['method'] ?? '');
        if ($pay === 'paid') {
            if ($method === '' && isset($methods['cash'])) {
                $method = 'cash';
            }
            if (! isset($methods[$method])) {
                $errors[] = ['step' => 2, 'msg' => __('pexp.e_method')];
            }
        } else {
            $method = '';
        }
        $date = ! empty($d['date']) ? self::date($d['date']) : now()->startOfDay();
        if (! $date || $date->gt(now()->endOfDay())) {
            $errors[] = ['step' => 2, 'msg' => __('pexp.e_date')];
            $date = $date ?: now()->startOfDay();
        } elseif ($date->lt(now()->subDays(30)->startOfDay())) {
            $warnings[] = ['step' => 2, 'msg' => __('pexp.w_old_date', ['date' => $this->util->format_date($date->toDateString())])];
        }
        $ref = trim(mb_substr(strip_tags((string) ($d['ref'] ?? '')), 0, 60));

        // looks unusual: far more than this kind of expense usually costs; the same one twice the same day
        if ($cat && $amount > 0) {
            $last = DB::table('transactions')->where('business_id', $business_id)->where('type', 'expense')->where('expense_category_id', $cat->id)
                ->orderByDesc('id')->limit(10)->pluck('final_total')->map(fn ($x) => (float) $x)->sort()->values();
            if ($last->count() >= 3) {
                $median = $last[intdiv($last->count(), 2)];
                if ($median > 0 && $amount > 3 * $median) {
                    $warnings[] = ['step' => 2, 'msg' => __('pexp.w_big', ['amount' => $f($amount) . ' ' . $cur, 'usual' => $f($median) . ' ' . $cur, 'what' => $cat->name])];
                }
            }
            if (DB::table('transactions')->where('business_id', $business_id)->where('type', 'expense')->where('expense_category_id', $cat->id)
                ->whereDate('transaction_date', $date->toDateString())->whereRaw('ABS(final_total - ?) < 0.01', [$amount])->exists()) {
                $warnings[] = ['step' => 3, 'msg' => __('pexp.w_same_day', ['what' => $cat->name, 'amount' => $f($amount) . ' ' . $cur])];
            }
        }

        $plan = ['cat' => $cat, 'sub' => $sub, 'new' => $new, 'what' => $what, 'amount' => $amount, 'pay' => $pay, 'method' => $method,
            'method_name' => $methods[$method] ?? '', 'loc' => $loc, 'location' => $locs[$loc] ?? '', 'date' => $date, 'ref' => $ref,
            'register' => $pay === 'paid' && (bool) ClinicCashier::openRegister($user->id), 'branches' => count($locs)];

        return ['ok' => ! $errors, 'errors' => $errors, 'warnings' => $warnings, 'summary' => $errors ? [] : $this->summary($plan), 'plan' => $plan];
    }

    protected function summary(array $p)
    {
        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';
        $for = $p['cat'] ? $p['cat']->name . ($p['sub'] ? ' › ' . $p['sub']->name : '') : $p['new'] . ' (' . __('pexp.new') . ')';
        $rows = [[__('pexp.s_for'), $for]];
        if ($p['what'] !== '') {
            $rows[] = [__('pexp.s_what'), $p['what']];
        }
        $rows[] = [__('pexp.s_amount'), $f($p['amount']) . ' ' . $cur];
        $rows[] = [__('pexp.s_paid'), $p['pay'] === 'paid' ? $p['method_name'] : __('pexp.s_unpaid')];
        $rows[] = [__('pexp.s_date'), $this->util->format_date($p['date']->toDateString())];
        if ($p['branches'] > 1) {
            $rows[] = [__('pexp.s_branch'), $p['location']];
        }
        if ($p['ref'] !== '') {
            $rows[] = [__('pexp.s_ref'), $p['ref']];
        }

        return [
            'sections' => [['title' => __('pexp.sec'), 'step' => 2, 'rows' => $rows]],
            'line' => $p['pay'] === 'paid' ? ($p['register'] ? __('pexp.s_register') : '') : __('pexp.s_unpaid_line'),
        ];
    }

    public function create($user, $business_id, array $d)
    {
        $c = $this->check($user, $business_id, $d);
        if (! $c['ok']) {
            unset($c['plan']);

            return $c;
        }
        $p = $c['plan'];
        if (! (new ModuleUtil())->isSubscribed($business_id)) {
            return ['ok' => false, 'errors' => [['step' => 3, 'msg' => __('pexp.e_subscription')]], 'warnings' => []];
        }
        $dt = $p['date']->isToday() ? now() : $p['date']->copy()->setTime(12, 0);

        try {
            $expense = DB::transaction(function () use ($user, $business_id, $p, $dt) {
                $cat = $p['cat'];
                if (! $cat) {
                    $cat = ExpenseCategory::create(['business_id' => $business_id, 'name' => $p['new']]);
                }
                $payments = [];
                if ($p['pay'] === 'paid') {
                    $row = ['amount' => $this->fmtIn($p['amount']), 'method' => $p['method'], 'paid_on' => $this->util->format_date($dt->toDateTimeString(), true), 'note' => ''];
                    $acc = json_decode((string) BusinessLocation::where('business_id', $business_id)->where('id', $p['loc'])->value('default_payment_accounts'), true);
                    if (! empty($acc[$p['method']]['account'])) {
                        $row['account_id'] = $acc[$p['method']]['account'];
                    }
                    // the number of the Mobile Money / transfer / cheque, where that way of paying keeps it
                    if ($p['ref'] !== '') {
                        if (preg_match('/^custom_pay_(\d)$/', $p['method'], $m)) {
                            $row['transaction_no_' . $m[1]] = $p['ref'];
                        } elseif ($p['method'] === 'cheque') {
                            $row['cheque_number'] = $p['ref'];
                        } elseif ($p['method'] === 'card') {
                            $row['card_transaction_number'] = $p['ref'];
                        } elseif ($p['method'] === 'bank_transfer') {
                            $row['bank_account_number'] = $p['ref'];
                        }
                    }
                    $payments[] = $row;
                }
                $note = trim($p['what'] . ($p['ref'] !== '' ? ($p['what'] !== '' ? ' · ' : '') . __('pexp.s_ref') . ' ' . $p['ref'] : ''));
                $fields = [
                    'location_id' => $p['loc'], 'final_total' => $p['amount'], 'transaction_date' => $dt->toDateTimeString(),
                    'expense_category_id' => $cat->id, 'additional_notes' => $note !== '' ? $note : null, 'payment' => $payments,
                ];
                if ($p['sub']) {
                    $fields['expense_sub_category_id'] = $p['sub']->id;
                }
                $req = Request::create(url('expenses'), 'POST', $fields);
                $req->setUserResolver(fn () => $user);
                $tu = new TransactionUtil();
                $expense = $tu->createExpense($req, $business_id, $user->id, false);
                // out of the open cash register, as an expense added at the till
                if ($payments && ClinicCashier::openRegister($user->id)) {
                    (new CashRegisterUtil())->addSellPayments($expense, $payments);
                }
                $tu->activityLog($expense, 'added');
                event(new ExpenseCreatedOrModified($expense));

                return $expense;
            });
        } catch (\Throwable $e) {
            \Log::emergency('Expense assistant: ' . $e->getFile() . ':' . $e->getLine() . ' ' . $e->getMessage());

            return ['ok' => false, 'errors' => [['step' => 3, 'msg' => __('messages.something_went_wrong')]], 'warnings' => []];
        }

        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';

        return [
            'ok' => true, 'id' => $expense->id, 'ref' => $expense->ref_no, 'amount' => $f($p['amount']) . ' ' . $cur,
            'what' => $p['cat'] ? $p['cat']->name : $p['new'], 'paid' => $p['pay'] === 'paid', 'register' => $p['register'],
            'list' => $user->can('all_expense.access') || $user->can('view_own_expense') ? url('expenses') : null,
        ];
    }
}
