<?php

namespace App\Http\Controllers;

use App\Business;
use App\BusinessLocation;
use App\Utils\BusinessInsights;
use App\Utils\BusinessReview;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * PosInnova: the periodic reviews I-NNOVA delivers to its clients.
 * - Reports > Financial summary: the Financial Assessment Summary of any period (screen, print, PDF).
 * - Reports > Quarterly stock control: the quarter's Stock Reconciliation Report (screen, print, PDF).
 * - Reports > Business insights: where the money is made and where to put more (screen, print, PDF).
 */
class BusinessReviewController extends Controller
{
    protected $tu;

    protected $review;

    public function __construct(TransactionUtil $tu)
    {
        $this->tu = $tu;
        $this->review = new BusinessReview($tu);
    }

    // ------------------------------------------------------------------ financial summary

    public function financial(Request $request)
    {
        $this->authorizeFinancial();

        return view('business_review.financial', $this->financialData($request));
    }

    public function financialPdf(Request $request)
    {
        $this->authorizeFinancial();
        $data = $this->financialData($request) + ['pdf' => true, 'notes' => mb_substr((string) $request->input('notes'), 0, 5000)];
        $data['logo'] = $this->logo($data['biz'], true);
        $name = 'financial-summary-' . $data['d']['start']->format('Y-m-d') . '_' . $data['d']['end']->format('Y-m-d') . '.pdf';

        return \PDF::loadView('business_review.financial_pdf', $data)->setPaper('a4', 'portrait')->download($name);
    }

    protected function authorizeFinancial()
    {
        abort_unless(auth()->user()->can('profit_loss_report.view'), 403, 'Unauthorized action.');
    }

    protected function financialData(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $presets = BusinessReview::presets();
        $period = (string) $request->input('period', 'this_month');
        if ($period === 'custom') {
            try {
                $start = Carbon::parse((string) $request->input('start'))->startOfDay();
                $end = Carbon::parse((string) $request->input('end'))->startOfDay();
            } catch (\Throwable $e) {
                [$start, $end] = $presets['this_month'];
                $period = 'this_month';
            }
            if ($end->lt($start)) {
                [$start, $end] = [$end, $start];
            }
            // at most 3 years at a time
            if ($start->diffInDays($end) > 1100) {
                $start = $end->copy()->subDays(1100);
            }
        } else {
            $period = isset($presets[$period]) ? $period : 'this_month';
            [$start, $end] = $presets[$period];
        }
        [$location_id, $locations, $permitted] = $this->location($request, $business_id);

        $d = $this->review->financial($business_id, $location_id, $start->format('Y-m-d'), $end->format('Y-m-d'), $permitted, true, $period === 'custom' ? null : $period);
        $biz = Business::find($business_id);

        return [
            'd' => $d, 'tu' => $this->tu, 'biz' => $biz, 'logo' => $this->logo($biz, false),
            'presets' => $presets, 'period' => $period, 'locations' => $locations, 'location_id' => $location_id,
            'location_name' => $location_id ? ($locations[$location_id] ?? '') : (count($locations) > 1 ? __('review.all_locations') : ''),
            'prepared_by' => trim(auth()->user()->first_name . ' ' . auth()->user()->last_name),
        ];
    }

    // ------------------------------------------------------------------ business insights

    public function insights(Request $request)
    {
        $this->authorizeFinancial();

        return view('business_review.insights', $this->insightsData($request));
    }

    public function insightsPdf(Request $request)
    {
        $this->authorizeFinancial();
        $data = $this->insightsData($request) + ['pdf' => true];
        $data['logo'] = $this->logo($data['biz'], true);
        $name = 'business-insights-' . $data['d']['start']->format('Y-m-d') . '_' . $data['d']['end']->format('Y-m-d') . '.pdf';

        return \PDF::loadView('business_review.insights_pdf', $data)->setPaper('a4', 'portrait')->download($name);
    }

    protected function insightsData(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $presets = BusinessInsights::presets();
        $period = (string) $request->input('period', 'last_90');
        if ($period === 'custom') {
            try {
                $start = Carbon::parse((string) $request->input('start'))->startOfDay();
                $end = Carbon::parse((string) $request->input('end'))->startOfDay();
            } catch (\Throwable $e) {
                [$start, $end] = $presets['last_90'];
                $period = 'last_90';
            }
            if ($end->lt($start)) {
                [$start, $end] = [$end, $start];
            }
            if ($start->diffInDays($end) > 1100) {
                $start = $end->copy()->subDays(1100);
            }
        } else {
            $period = isset($presets[$period]) ? $period : 'last_90';
            [$start, $end] = $presets[$period];
        }
        [$location_id, $locations, $permitted] = $this->location($request, $business_id);

        $d = (new BusinessInsights($this->tu))->build($business_id, $location_id, $start, $end, $permitted, $period === 'custom' ? null : $period);
        $biz = Business::find($business_id);

        return [
            'd' => $d, 'tu' => $this->tu, 'biz' => $biz, 'logo' => $this->logo($biz, false),
            'presets' => $presets, 'period' => $period, 'locations' => $locations, 'location_id' => $location_id,
            'location_name' => $location_id ? ($locations[$location_id] ?? '') : (count($locations) > 1 ? __('review.all_locations') : ''),
            'prepared_by' => trim(auth()->user()->first_name . ' ' . auth()->user()->last_name),
            'can_edit_product' => auth()->user()->can('product.update'),
        ];
    }

    // ------------------------------------------------------------------ stock to act on

    /** Reports > Stock to act on: what to reorder (from how it sells), what will expire before it sells, what has expired. */
    public function stockActions(Request $request)
    {
        $u = auth()->user();
        abort_unless($u->can('stock_report.view') || $u->can('purchase.create') || $u->can('product.view'), 403, 'Unauthorized action.');
        $business_id = $request->session()->get('user.business_id');
        [$location_id, $locations, $permitted] = $this->location($request, $business_id);
        $within = in_array((int) $request->input('within'), [7, 14, 30], true) ? (int) $request->input('within') : 14;
        $cover = in_array((int) $request->input('cover'), [14, 30, 60], true) ? (int) $request->input('cover') : 30;

        $rem = new \App\Utils\BusinessReminders($this->tu);
        $reorder = $rem->reorder($business_id, $location_id, $permitted, $within, $cover);
        // below the minimum the business set, whatever the sales (a new shop, a medicine kept for emergencies)
        $below = $rem->belowMinimum($business_id, $location_id, $permitted, array_column($reorder, 'vid'));
        $last = $rem->lastPurchases($business_id, array_merge(array_column($reorder, 'vid'), array_column($below, 'vid')));
        $expiry = $rem->expiry($business_id, $location_id, $permitted);

        return view('business_review.stock_actions', [
            'reorder' => $reorder, 'below' => $below, 'last' => $last, 'expiry' => $expiry, 'within' => $within, 'cover' => $cover,
            'locations' => $locations, 'location_id' => $location_id, 'tu' => $this->tu,
            'can_purchase' => $u->can('purchase.create'), 'can_adjust' => $u->can('stock_adjustment.create'),
        ]);
    }

    // ------------------------------------------------------------------ quarterly stock control

    public function stockControl(Request $request)
    {
        $this->authorizeStock();

        return view('business_review.stock_control', $this->stockData($request));
    }

    public function stockControlPdf(Request $request)
    {
        $this->authorizeStock();
        $data = $this->stockData($request) + ['pdf' => true, 'notes' => mb_substr((string) $request->input('notes'), 0, 5000)];
        $data['logo'] = $this->logo($data['biz'], true);
        $name = 'stock-control-' . $data['s']['year'] . '-Q' . $data['s']['q'] . '.pdf';

        return \PDF::loadView('business_review.stock_pdf', $data)->setPaper('a4', 'portrait')->download($name);
    }

    protected function authorizeStock()
    {
        $u = auth()->user();
        abort_unless($u->can('inventory_count.view') || $u->can('inventory_count.create') || $u->can('stock_report.view'), 403, 'Unauthorized action.');
    }

    protected function stockData(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        [$cy, $cq] = BusinessReview::quarterOf(Carbon::today());
        // this quarter and the 11 before it
        $quarters = [];
        for ($i = 0, $y = $cy, $q = $cq; $i < 12; $i++) {
            $quarters[$y . '-' . $q] = __('review.quarter_long', ['q' => $q, 'year' => $y]) . ($i === 0 ? ' · ' . __('review.current') : '');
            if (--$q === 0) {
                $q = 4;
                $y--;
            }
        }
        $key = (string) $request->input('quarter', $cy . '-' . $cq);
        if (! isset($quarters[$key])) {
            $key = $cy . '-' . $cq;
        }
        [$year, $q] = array_map('intval', explode('-', $key));
        [$location_id, $locations, $permitted] = $this->location($request, $business_id);

        $s = $this->review->stockControl($business_id, $location_id, $year, $q, $permitted);
        $biz = Business::find($business_id);

        return [
            's' => $s, 'tu' => $this->tu, 'biz' => $biz, 'logo' => $this->logo($biz, false),
            'quarters' => $quarters, 'quarter_key' => $key, 'locations' => $locations, 'location_id' => $location_id,
            'location_name' => $location_id ? ($locations[$location_id] ?? '') : (count($locations) > 1 ? __('review.all_locations') : ''),
            'prepared_by' => trim(auth()->user()->first_name . ' ' . auth()->user()->last_name),
        ];
    }

    // ------------------------------------------------------------------ growth & planning

    /** Reports > Growth & planning: is the business going well and at what rate, best months and days, what is rising, plan a month. */
    public function growth(Request $request)
    {
        $this->authorizeFinancial();
        $business_id = $request->session()->get('user.business_id');
        [$location_id, $locations, $permitted] = $this->location($request, $business_id);
        $plan = (int) $request->input('plan', 0) ?: null;
        $key = 'pi_growth:' . $business_id . ':' . (int) $location_id . ':' . md5(json_encode($permitted)) . ':' . (int) $plan . ':' . app()->getLocale() . ':' . Carbon::today()->format('Y-m-d');
        $d = \Illuminate\Support\Facades\Cache::remember($key, now()->addMinutes(15), fn () => (new \App\Utils\BusinessGrowth($this->tu))->build($business_id, $location_id, $permitted, $plan));
        $biz = Business::find($business_id);

        return view('business_review.growth', [
            'd' => $d, 'tu' => $this->tu, 'biz' => $biz, 'locations' => $locations, 'location_id' => $location_id,
            'location_name' => $location_id ? ($locations[$location_id] ?? '') : (count($locations) > 1 ? __('review.all_locations') : ''),
            'can_edit_product' => auth()->user()->can('product.update'), 'can_purchase' => auth()->user()->can('purchase.create'),
        ]);
    }

    // ------------------------------------------------------------------ month-end & control

    /** Reports > Month-end & control: the checklist, the exceptions, cash counts, per staff, for the accountant. */
    public function monthEnd(Request $request)
    {
        $this->authorizeFinancial();

        return view('business_review.month_end', $this->monthEndData($request));
    }

    public function monthEndPdf(Request $request)
    {
        $this->authorizeFinancial();
        $data = $this->monthEndData($request) + ['pdf' => true];
        $data['logo'] = $this->logo($data['biz'], true);
        $name = 'month-end-control-' . $data['d']['start']->format('Y-m-d') . '_' . $data['d']['end']->format('Y-m-d') . '.pdf';

        return \PDF::loadView('business_review.month_end_pdf', $data)->setPaper('a4', 'landscape')->download($name);
    }

    /** The month pack for the accountant: one workbook, a sheet per journal and list. */
    public function monthEndExcel(Request $request)
    {
        $this->authorizeFinancial();
        $data = $this->monthEndData($request);
        $name = 'month-pack-' . $data['d']['start']->format('Y-m-d') . '_' . $data['d']['end']->format('Y-m-d') . '.xlsx';

        return \Maatwebsite\Excel\Facades\Excel::download(new \App\Exports\MonthEndPack($data, $this->tu), $name);
    }

    protected function monthEndData(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $presets = \App\Utils\MonthEndControl::presets();
        $default = \App\Utils\MonthEndControl::defaultPreset();
        $period = (string) $request->input('period', $default);
        if ($period === 'custom') {
            try {
                $start = Carbon::parse((string) $request->input('start'))->startOfDay();
                $end = Carbon::parse((string) $request->input('end'))->startOfDay();
            } catch (\Throwable $e) {
                [$start, $end] = $presets[$default];
                $period = $default;
            }
            if ($end->lt($start)) {
                [$start, $end] = [$end, $start];
            }
            if ($start->diffInDays($end) > 400) {
                $start = $end->copy()->subDays(400);
            }
        } else {
            $period = isset($presets[$period]) ? $period : $default;
            [$start, $end] = $presets[$period];
        }
        [$location_id, $locations, $permitted] = $this->location($request, $business_id);

        $d = (new \App\Utils\MonthEndControl($this->tu))->build($business_id, $location_id, $start, $end, $permitted);
        $biz = Business::find($business_id);
        $u = auth()->user();

        return [
            'd' => $d, 'tu' => $this->tu, 'biz' => $biz, 'logo' => $this->logo($biz, false),
            'presets' => $presets, 'period' => $period, 'locations' => $locations, 'location_id' => $location_id,
            'location_name' => $location_id ? ($locations[$location_id] ?? '') : (count($locations) > 1 ? __('review.all_locations') : ''),
            'prepared_by' => trim($u->first_name . ' ' . $u->last_name),
            'can' => [
                'sell' => $u->can('sell.view') || $u->can('direct_sell.view') || $u->can('view_own_sell_only'),
                'purchase' => $u->can('purchase.view'),
                'product' => $u->can('product.update'),
                'register' => $u->can('register_report.view'),
                'activity' => $u->can('profit_loss_report.view'),
                'tax' => $u->can('tax_report.view'),
                'adjustment' => $u->can('stock_adjustment.view') || $u->can('stock_report.view'),
                'customer' => $u->can('customer.view'),
                'supplier' => $u->can('supplier.view'),
            ],
            'links' => $this->monthEndLinks($start, $end, $location_id),
        ];
    }

    /** The reports and statements the accountant goes on to, for the same dates (only those this person may open). */
    protected function monthEndLinks(Carbon $s, Carbon $e, $location_id)
    {
        $u = auth()->user();
        $q = 'start_date=' . $s->format('Y-m-d') . '&end_date=' . $e->format('Y-m-d') . ($location_id ? '&location_id=' . $location_id : '');
        $range = 'period=custom&start=' . $s->format('Y-m-d') . '&end=' . $e->format('Y-m-d') . ($location_id ? '&location_id=' . $location_id : '');
        $out = [];
        $add = function ($group, $label, $url, $ok) use (&$out) {
            if ($ok && $url) {
                $out[$group][] = ['label' => $label, 'url' => $url];
            }
        };
        $add('shop', __('review.fin_menu'), url('reports/financial-summary?' . $range), $u->can('profit_loss_report.view'));
        $add('shop', __('report.profit_loss'), url('reports/profit-loss?' . $q), $u->can('profit_loss_report.view'));
        $add('shop', __('report.tax_report'), url('reports/tax-report?' . $q), $u->can('tax_report.view'));
        $add('shop', __('report.register_report'), url('reports/register-report'), $u->can('register_report.view'));
        $add('shop', __('report.stock_adjustment_report'), url('reports/stock-adjustment-report'), $u->can('stock_report.view'));
        $add('shop', __('lang_v1.activity_log'), url('reports/activity-log'), $u->can('profit_loss_report.view'));
        $add('shop', __('insights.menu'), url('reports/business-insights?' . $range), $u->can('profit_loss_report.view'));

        $bid = (int) session('user.business_id');
        if (\App\Ledger\Ledger::enabledFor($bid) && \App\Ledger\Ledger::isSetUp($bid)) {
            $r = function ($name, $params = []) {
                try {
                    return \Illuminate\Support\Facades\Route::has($name) ? route($name, $params) : null;
                } catch (\Throwable $ex) {
                    return null;
                }
            };
            $dates = ['start_date' => $s->format('Y-m-d'), 'end_date' => $e->format('Y-m-d')];
            $add('books', __('account.trial_balance'), $r('ledger.general-ledger.trial-balance', $dates), $u->can('trial-balance-view'));
            $add('books', __('control.link_income_statement'), $r('ledger.general-ledger.income-statement', $dates), $u->can('income-statement-view'));
            $add('books', __('control.link_balance_sheet'), $r('ledger.general-ledger.balance-sheet', ['as_of_date' => $e->format('Y-m-d')]), $u->can('balance-sheet-view'));
            $add('books', __('control.link_general_ledger'), $r('ledger.general-ledger.index', $dates), $u->can('general-ledger-view'));
            $add('books', __('control.link_bank'), $r('ledger.bank-reconciliation.index'), $u->can('bank-reconciliation-list'));
            $add('books', __('control.link_health'), $r('ledger.ledger-health'), $u->can('transaction-mapping-view') || $u->can('general-ledger-view'));
            $add('books', __('control.link_close'), $r('ledger.fiscal-years.index'), $u->can('accounting-period-view'));
        }

        return $out;
    }

    // ------------------------------------------------------------------ shared

    /** [location_id or null, the locations this person may see, permitted] */
    protected function location(Request $request, $business_id)
    {
        $locations = BusinessLocation::forDropdown($business_id)->toArray();
        $permitted = auth()->user()->permitted_locations();
        $location_id = $request->input('location_id');
        $location_id = ($location_id !== null && $location_id !== '' && isset($locations[$location_id])) ? (int) $location_id : null;
        if (count($locations) === 1) {
            $location_id = (int) array_key_first($locations);
        }

        return [$location_id, $locations, $permitted];
    }

    protected function logo($biz, $for_pdf)
    {
        if (! $biz || empty($biz->logo)) {
            return null;
        }
        $file = public_path('uploads/business_logos/' . $biz->logo);
        if (! is_file($file)) {
            return null;
        }

        return $for_pdf ? $file : asset('uploads/business_logos/' . $biz->logo);
    }
}
