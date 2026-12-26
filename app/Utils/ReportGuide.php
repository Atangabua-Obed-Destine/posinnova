<?php

namespace App\Utils;

use Illuminate\Support\Facades\Route;

/**
 * PosInnova: the reports guide (Reports > How to use the reports, and the "How to use this report" button on
 * every report). One list says where each report is, who may open it and which business question it answers;
 * the words are in lang/{en,fr}/rguide.php under r.{key}.
 *
 * A person sees only the reports their menu shows them (same permissions, same modules), so the guide never
 * sends anyone to a page they cannot open.
 */
class ReportGuide
{
    /** The goals the reports are grouped by, in the order a business should think about them. */
    const GROUPS = ['overview', 'profit', 'control', 'stock', 'money', 'books', 'clinic'];

    /**
     * key => [group, path or ledger route name, who may open it (any of these permissions | closure), extra condition].
     */
    protected static function registry()
    {
        $mods = function () {
            $m = session('business.enabled_modules');

            return is_array($m) ? $m : [];
        };
        $ledger = fn () => in_array('accounting', $mods(), true);
        $bid = fn () => (int) session('user.business_id');

        return [
            // the overview pages
            'month_end' => ['overview', 'reports/month-end', ['profit_loss_report.view']],
            'insights' => ['overview', 'reports/business-insights', ['profit_loss_report.view']],
            'growth' => ['overview', 'reports/growth', ['profit_loss_report.view']],
            'financial' => ['overview', 'reports/financial-summary', ['profit_loss_report.view']],
            'hospital' => ['clinic', 'reports/hospital/dashboard', ['hospital_report.dashboard'], fn () => in_array('hospital', $mods(), true)],
            'clinic_reports' => ['clinic', 'clinic/reports', function ($u) {
                try {
                    return ! empty(ClinicReports::available($u));
                } catch (\Throwable $e) {
                    return false;
                }
            }, fn () => in_array('hospital', $mods(), true)],

            // am I making money?
            'profit_loss' => ['profit', 'reports/profit-loss', ['profit_loss_report.view']],
            'purchase_sell' => ['profit', 'reports/purchase-sell', ['purchase_n_sell_report.view']],
            'product_sell' => ['profit', 'reports/product-sell-report', ['purchase_n_sell_report.view']],
            'items' => ['profit', 'reports/items-report', ['purchase_n_sell_report.view']],
            'trending' => ['profit', 'reports/trending-products', ['trending_product_report.view']],
            'customer_group' => ['profit', 'reports/customer-group', ['contacts_report.view']],
            'customer_products' => ['profit', 'reports/customer-products', ['contacts_report.view']],
            'sales_rep' => ['profit', 'reports/sales-representative-report', ['sales_representative.view']],
            'table' => ['profit', 'reports/table-report', ['purchase_n_sell_report.view'], fn () => in_array('tables', $mods(), true)],
            'service_staff' => ['profit', 'reports/service-staff-report', ['sales_representative.view'], fn () => in_array('service_staff', $mods(), true)],

            // is money going missing?
            'register' => ['control', 'reports/register-report', ['register_report.view']],
            'shift' => ['control', 'reports/shift-summary', ['shift_report.view'], fn () => (bool) session('business.enable_shift')],
            'activity' => ['control', 'reports/activity-log', fn ($u) => $u->hasRole('Admin#' . $bid())],
            'stock_adjustment' => ['control', 'reports/stock-adjustment-report', ['stock_report.view'], fn () => in_array('stock_adjustment', $mods(), true)],

            // stock
            'stock_actions' => ['stock', 'reports/stock-to-act-on', ['stock_report.view', 'purchase.create', 'product.view']],
            'stock_report' => ['stock', 'reports/stock-report', ['stock_report.view']],
            'stock_health' => ['stock', 'reports/check-stock', ['report.stock_details']],
            'stock_control' => ['stock', 'reports/stock-control', ['inventory_count.view', 'inventory_count.create', 'stock_report.view']],
            'stock_expiry' => ['stock', 'reports/stock-expiry', ['stock_report.view'], fn () => session('business.enable_product_expiry') == 1],
            'lot' => ['stock', 'reports/lot-report', ['stock_report.view'], fn () => session('business.enable_lot_number') == 1],
            'price_list' => ['stock', 'reports/products-price-list', ['stock_report.view']],
            'product_purchase' => ['stock', 'reports/product-purchase-report', ['purchase_n_sell_report.view']],
            'department_issue' => ['stock', 'reports/department-issue', ['department_issue.view_report'], function () use ($bid) {
                try {
                    return ClinicSettings::sectionOn($bid(), 'departments');
                } catch (\Throwable $e) {
                    return false;
                }
            }],

            // money in and out
            'contacts' => ['money', 'reports/customer-supplier', ['contacts_report.view']],
            'sell_payment' => ['money', 'reports/sell-payment-report', ['purchase_n_sell_report.view']],
            'purchase_payment' => ['money', 'reports/purchase-payment-report', ['purchase_n_sell_report.view']],
            'expense' => ['money', 'reports/expense-report', ['expense_report.view'], fn () => in_array('expenses', $mods(), true)],
            'receivables' => ['money', 'ledger.accounting-reports.receivables-aging', ['accounting-report-view'], $ledger],
            'payables' => ['money', 'ledger.accounting-reports.payables-aging', ['accounting-report-view'], $ledger],

            // tax and the books
            'tax' => ['books', 'reports/tax-report', ['tax_report.view']],
            'report_606' => ['books', 'reports/purchase-report', ['purchase.view', 'purchase.create', 'view_own_purchase'], fn () => config('constants.show_report_606') == true],
            'report_607' => ['books', 'reports/sale-report', ['sell.view', 'sell.create', 'direct_sell.access', 'view_own_sell_only'], fn () => config('constants.show_report_607') == true],
            'income_statement' => ['books', 'ledger.general-ledger.income-statement', ['income-statement-view'], $ledger],
            'balance_sheet' => ['books', 'ledger.general-ledger.balance-sheet', ['balance-sheet-view'], $ledger],
            'trial_balance' => ['books', 'ledger.general-ledger.trial-balance', ['trial-balance-view'], $ledger],
            'general_ledger' => ['books', 'ledger.general-ledger.index', ['general-ledger-view'], $ledger],
            'cash_flow' => ['books', 'ledger.accounting-reports.cash-flow-statement', ['accounting-report-view', 'cash-flow-view'], $ledger],
            'financial_health' => ['books', 'ledger.accounting-reports.financial-health', ['accounting-report-view'], $ledger],
            'budget_actual' => ['books', 'ledger.accounting-reports.budget-vs-actual', ['budget-view'], $ledger],
            'daybook' => ['books', 'ledger.daybook.index', ['daybook-view'], $ledger],
        ];
    }

    /** The URL of a report, or null when it does not exist here. */
    protected static function url($target)
    {
        if (str_starts_with($target, 'ledger.')) {
            return Route::has($target) ? route($target) : null;
        }

        return url($target);
    }

    /** May $user open report $key? */
    public static function allowed($user, $key)
    {
        $r = self::registry()[$key] ?? null;
        if (! $r || ! $user) {
            return false;
        }
        if (isset($r[3]) && ! ($r[3])()) {
            return false;
        }
        $who = $r[2];
        if ($who instanceof \Closure) {
            return (bool) $who($user);
        }
        foreach ($who as $perm) {
            if ($user->can($perm)) {
                return true;
            }
        }

        return false;
    }

    /** Every report this person may open: key => [group, url]. */
    public static function available($user)
    {
        $out = [];
        foreach (self::registry() as $key => $r) {
            if (self::allowed($user, $key) && ($url = self::url($r[1]))) {
                $out[$key] = ['group' => $r[0], 'url' => $url];
            }
        }

        return $out;
    }

    /** The available reports by goal, in the guide's order: group => [key => url]. */
    public static function byGroup($user)
    {
        $out = array_fill_keys(self::GROUPS, []);
        foreach (self::available($user) as $key => $r) {
            $out[$r['group']][$key] = $r['url'];
        }

        return array_filter($out);
    }

    /** The report at a page address (e.g. "reports/profit-loss"), or null — for the AI assistant's page context. */
    public static function keyForPath($path)
    {
        $path = trim((string) $path, '/');
        foreach (self::registry() as $key => $r) {
            if ($r[1] === $path || (str_starts_with($r[1], 'ledger.') && Route::has($r[1]) && trim(parse_url(route($r[1]), PHP_URL_PATH), '/') === $path)) {
                return $key;
            }
        }

        return null;
    }

    /** The report the current page is (for the "How to use this report" button), or null. */
    public static function current()
    {
        $req = request();
        $name = optional($req->route())->getName();
        $path = trim($req->path(), '/');
        foreach (self::registry() as $key => $r) {
            if ($r[1] === $name || $r[1] === $path) {
                return $key;
            }
        }

        return null;
    }

    /**
     * The routine: how often to look at what — each step names reports; only the steps with at least one
     * report this person may open are kept. step key => [report keys].
     */
    public static function routine($user)
    {
        $plan = [
            'daily' => [
                'daily_cash' => ['register', 'shift'],
                'daily_sales' => ['product_sell', 'sell_payment'],
                'daily_bubble' => ['month_end', 'stock_actions'],
            ],
            'weekly' => [
                'weekly_stock' => ['stock_actions', 'stock_expiry'],
                'weekly_debts' => ['contacts', 'receivables'],
                'weekly_margin' => ['insights', 'profit_loss'],
            ],
            'monthly' => [
                'monthly_close' => ['month_end'],
                'monthly_profit' => ['profit_loss', 'financial'],
                'monthly_invest' => ['insights', 'growth'],
                'monthly_tax' => ['tax', 'trial_balance', 'income_statement'],
            ],
            'quarterly' => [
                'quarterly_count' => ['stock_control'],
                'quarterly_review' => ['financial', 'insights'],
            ],
            'yearly' => [
                'yearly_close' => ['financial', 'balance_sheet', 'income_statement'],
                'yearly_plan' => ['growth', 'insights', 'budget_actual'],
            ],
        ];
        $have = self::available($user);
        $out = [];
        foreach ($plan as $when => $steps) {
            foreach ($steps as $step => $keys) {
                $keys = array_values(array_filter($keys, fn ($k) => isset($have[$k])));
                if ($keys) {
                    $out[$when][$step] = $keys;
                }
            }
        }

        return $out;
    }

    /** "I want to know…": question key => [report key, anchor on that report or null], kept when the report is open to this person. */
    public static function questions($user)
    {
        $q = [
            'q_profit' => ['profit_loss', null],
            'q_best_products' => ['insights', '#in_stars'],
            'q_where_invest' => ['insights', '#in_categories'],
            'q_improving' => ['growth', '#gr_trend'],
            'q_best_month' => ['growth', '#gr_seasons'],
            'q_plan_month' => ['growth', '#gr_plan'],
            'q_reorder' => ['stock_actions', '#sa_reorder'],
            'q_expiry' => ['stock_actions', '#sa_expiry'],
            'q_dead_stock' => ['insights', '#in_asleep'],
            'q_customer_buys' => ['customer_products', null],
            'q_lapsed_customers' => ['customer_products', '?tab=lapsed'],
            'q_who_owes' => ['contacts', null],
            'q_we_owe' => ['contacts', null],
            'q_cash_missing' => ['month_end', '#me_cash'],
            'q_deleted' => ['month_end', '#me_deleted'],
            'q_discounts' => ['month_end', '#me_discounts'],
            'q_staff' => ['month_end', '#me_staff'],
            'q_busy_hours' => ['insights', '#in_timing'],
            'q_costs' => ['expense', null],
            'q_tax' => ['tax', null],
            'q_stock_value' => ['stock_report', null],
            'q_stock_count' => ['stock_control', null],
            'q_doctors' => ['clinic_reports', null],
            'q_send_accountant' => ['month_end', null],
            'q_present' => ['financial', null],
        ];
        $have = self::available($user);
        $out = [];
        foreach ($q as $key => [$report, $anchor]) {
            if (isset($have[$report])) {
                $out[$key] = ['report' => $report, 'url' => $have[$report]['url'] . ($anchor ?: '')];
            }
        }

        return $out;
    }
}
