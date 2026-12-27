<?php

namespace App\Utils\Ai;

use App\Business;
use App\Utils\BusinessGrowth;
use App\Utils\BusinessInsights;
use App\Utils\BusinessReminders;
use App\Utils\MonthEndControl;
use App\Utils\ReportGuide;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the AI assistant ("Ask about your business") — in the activity bubble and behind "Explain with AI" on the
 * report pages. It answers from the business's own figures only: a compact brief built from Growth & planning,
 * Business insights, Month-end & control and the reminders (totals, months, categories, brands, products — never a
 * customer's, patient's, supplier's or staff member's name). Gemini first, Grok if Gemini cannot answer (the order,
 * keys and limits are the superadmin's, one key per business: AiSettings); each business can switch it off.
 */
class BusinessAssistant
{
    const BRIEF_MINUTES = 15;

    /** @var TransactionUtil */
    protected $tu;

    public function __construct(TransactionUtil $tu = null)
    {
        $this->tu = $tu ?: new TransactionUtil();
    }

    /** Switched off by this business (Business settings)? */
    public static function businessOff($business_id)
    {
        $s = \App\Utils\CashCount::settings($business_id);

        return ! empty($s['pi_ai_off']);
    }

    /** May this person use the assistant now? (on for the platform, a key set, not off for the business, may see profit) */
    public static function available($user, $business_id)
    {
        try {
            return $user && $business_id && $user->can('profit_loss_report.view') && AiSettings::ready($business_id) && ! self::businessOff($business_id);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** Questions left today for this person (the smaller of their limit and the business's). */
    public static function left($user, $business_id)
    {
        $s = AiSettings::forBusiness($business_id);
        $today = Carbon::today();
        $mine = DB::table('ai_questions')->where('user_id', $user->id)->where('created_at', '>=', $today)->count();
        $biz = DB::table('ai_questions')->where('business_id', $business_id)->where('created_at', '>=', $today)->count();

        return max(0, min($s['per_user_daily'] - $mine, $s['per_business_daily'] - $biz));
    }

    // ------------------------------------------------------------------ the brief

    protected static function r($n)
    {
        return $n === null ? null : (int) round((float) $n);
    }

    protected static function p($n)
    {
        return $n === null ? null : round((float) $n, 1);
    }

    /** The business's figures for the model, cached. $month: a month the question is about (1-12) for its planning detail. */
    public function brief($user, $business_id, $month = null)
    {
        $permitted = $user->permitted_locations();
        $key = 'pi_ai_brief:' . $business_id . ':' . md5(json_encode($permitted)) . ':' . (int) $month . ':' . app()->getLocale() . ':' . Carbon::today()->format('Y-m-d');

        return Cache::remember($key, now()->addMinutes(self::BRIEF_MINUTES), fn () => $this->buildBrief($business_id, $permitted, $month));
    }

    protected function buildBrief($business_id, $permitted, $month)
    {
        $biz = Business::find($business_id);
        $today = Carbon::today();
        $monthName = fn ($n) => Carbon::create(2026, (int) $n, 1)->locale('en')->isoFormat('MMMM');
        $dayName = fn ($w) => Carbon::create(2026, 11, 29)->addDays($w)->locale('en')->isoFormat('dddd');
        $b = ['business' => [
            'name' => $biz->name, 'kind' => \App\Utils\BusinessTypes::of($biz), 'currency' => optional($biz->currency)->code ?: 'XAF',
            'today' => $today->format('Y-m-d'), 'locations' => $permitted === 'all' ? 'all' : count((array) $permitted),
            'modules' => array_values(array_intersect((array) $biz->enabled_modules, ['hospital', 'hotel', 'accounting', 'payroll', 'pressing', 'gym', 'halls', 'expenses'])),
        ]];
        // who the business is, and the last days
        try {
            $ctx = new AskContext($business_id, $permitted, $this->tu);
            $b['business']['profile'] = $ctx->profile();
            $b['recent_days'] = $ctx->recent();
            if (in_array('hospital', (array) $biz->enabled_modules, true)) {
                $b['clinic'] = $ctx->clinic();
            }
            if (in_array('hotel', (array) $biz->enabled_modules, true)) {
                $b['hotel'] = $ctx->hotel();
            }
            $b['spending'] = $ctx->spending();
        } catch (\Throwable $e) {
            \Log::warning('AI brief: profile failed', ['error' => $e->getMessage()]);
        }

        // growth & planning
        try {
            $g = (new BusinessGrowth($this->tu))->build($business_id, null, $permitted, $month);
            if ($g['has_data']) {
                $dir = $g['direction'];
                $so = $g['month_so_far'];
                $b['growth'] = [
                    'verdict' => $dir['state'], 'judged_on' => ($dir['metric'] ?? 'profit') === 'sales' ? 'sales (profit not comparable: purchase costs missing)' : 'gross profit', 'compared_with' => $dir['basis'] === 'ly' ? 'same 3 months last year' : 'previous 3 months',
                    'last_3_complete_months' => ['from' => $dir['last3'] ? $dir['last3'][0]->format('Y-m') : null, 'to' => $dir['last3'] ? $dir['last3'][1]->format('Y-m') : null,
                        'sales' => self::r($dir['sales']), 'gross_profit' => self::r($dir['profit']), 'after_expenses' => self::r($dir['net']),
                        'sales_change_vs_prev3_pct' => self::p($dir['sales_vs_prev3']), 'profit_change_vs_prev3_pct' => self::p($dir['profit_vs_prev3']),
                        'sales_change_vs_last_year_pct' => self::p($dir['sales_vs_ly']), 'profit_change_vs_last_year_pct' => self::p($dir['profit_vs_ly']),
                        'margin_pct' => self::p($dir['margin']), 'margin_before_pct' => self::p($dir['margin_before'])],
                    'average_change_per_month_pct' => ['sales' => self::p($dir['rate_sales']), 'gross_profit' => self::p($dir['rate_profit']), 'over_months' => $dir['rate_months']],
                    'this_month_so_far' => ['days' => $so['days'], 'days_in_month' => $so['days_in_month'], 'sales' => self::r($so['now']['sales'] ?? 0), 'gross_profit' => self::r($so['now']['profit'] ?? 0),
                        'sales_vs_same_days_last_month_pct' => self::p($so['sales_change']), 'profit_vs_same_days_last_month_pct' => self::p($so['profit_change']),
                        'month_end_at_this_pace' => ['sales' => self::r($so['pace_sales']), 'gross_profit' => self::r($so['pace_profit'])]],
                    'history_since' => $g['first']->format('Y-m'),
                    'months' => array_values(array_map(fn ($m) => ['month' => $m['key'], 'sales' => self::r($m['sales']), 'gross_profit' => self::r($m['profit']),
                        'expenses' => self::r($m['expenses']), 'after_expenses' => self::r($m['net']), 'number_of_sales' => $m['invoices']], $g['trend'])),
                    'calendar_month_averages' => array_values(array_filter(array_map(fn ($r) => $r['years'] ? ['month' => $monthName($r['n']), 'years_seen' => $r['years'],
                        'avg_sales' => self::r($r['sales']), 'avg_gross_profit' => self::r($r['profit']), 'vs_average_month_pct' => $r['index'] === null ? null : self::p($r['index'] - 100)] : null, $g['seasons']['rows']))),
                    'best_months' => array_map($monthName, $g['seasons']['best']), 'quietest_months' => $g['seasons']['full_year'] ? array_map($monthName, $g['seasons']['weakest']) : [],
                    'weekday_avg_sales_last_12_months' => array_combine(array_map($dayName, array_keys($g['days']['weekdays'])), array_map(fn ($w) => self::r($w['avg']), $g['days']['weekdays'])),
                    'share_of_month_sales_pct' => ['days_1_10' => self::p($g['days']['parts']['start']['share']), 'days_11_20' => self::p($g['days']['parts']['middle']['share']), 'day_21_to_end' => self::p($g['days']['parts']['end']['share'])],
                ];
                $mv = $g['movers'];
                $row = fn ($r) => ['name' => $r['name'] ?: 'not set', 'sales_3m' => self::r($r['revenue']), 'gross_profit_3m' => self::r($r['profit']), 'share_pct' => self::p($r['share']),
                    'change_vs_prev_3m_pct' => self::p($r['change']), 'change_vs_last_year_pct' => self::p($r['vs_ly'])];
                $b['growth']['rising_and_falling'] = ['period' => $mv['from']->format('Y-m') . ' to ' . $mv['to']->format('Y-m'), 'compared_with' => $mv['prev_from']->format('Y-m') . ' to ' . $mv['prev_to']->format('Y-m')];
                foreach (['category' => 'categories', 'brand' => 'brands', 'product' => 'products'] as $k => $label) {
                    if ($k === 'brand' && $mv['brand']['count'] <= 1) {
                        continue;
                    }
                    $b['growth']['rising_and_falling'][$label] = ['top' => array_map($row, array_slice($mv[$k]['top'], 0, 8)),
                        'rising' => array_map($row, array_slice($mv[$k]['up'], 0, 5)), 'falling' => array_map($row, array_slice($mv[$k]['down'], 0, 5))];
                }
                $pl = $g['plan'];
                $b['growth']['plan_month'] = ['month' => $monthName($pl['n']), 'times_in_history' => $pl['years'] ?? 0,
                    'past' => array_map(fn ($m) => ['month' => $m['key'], 'sales' => self::r($m['sales']), 'gross_profit' => self::r($m['profit']), 'change_vs_month_before_pct' => self::p($m['vs_before'])], $pl['past']),
                    'vs_average_month_pct' => isset($pl['index']) && $pl['index'] !== null ? self::p($pl['index'] - 100) : null,
                    'busiest_weekdays' => array_map($dayName, array_keys($pl['weekdays'] ?? [])),
                    'top_categories' => array_map(fn ($c) => ['name' => $c['name'] ?: 'not set', 'share_pct' => self::p($c['share'])], array_slice($pl['categories'], 0, 6)),
                    'top_products' => array_map(fn ($p) => ['name' => $p['name'], 'avg_qty_sold_that_month' => round($p['qty'], 1), 'stock_now' => $p['stock'] === null ? null : round($p['stock'], 1),
                        'missing_to_sell_the_same' => $p['to_get'] === null ? null : round($p['to_get'], 1)], array_slice($pl['products'], 0, 12))];
            }
        } catch (\Throwable $e) {
            \Log::warning('AI brief: growth failed', ['error' => $e->getMessage()]);
        }

        // business insights, last 90 days
        try {
            $s = $today->copy()->subDays(89);
            $in = (new BusinessInsights($this->tu))->build($business_id, null, $s, $today, $permitted, 'last_90');
            $t = $in['totals'];
            $rows = fn ($x) => isset($x['rows']) ? $x['rows'] : $x;
            $b['insights_last_90_days'] = [
                'sales' => self::r($t['revenue']), 'gross_profit' => self::r($t['profit']), 'margin_pct' => self::p($t['margin']), 'stock_value_at_cost' => self::r($t['stock_value']),
                'stock_earns_a_year_pct' => self::p($t['return']), 'profit_change_vs_previous_90_days_pct' => self::p($t['profit_change']),
                'categories' => array_values(array_map(fn ($c) => ['name' => $c['name'] ?: 'no category', 'sales' => self::r($c['revenue']), 'gross_profit' => self::r($c['profit']),
                    'profit_share_pct' => self::p($c['profit_share'] ?? null), 'stock_value' => self::r($c['stock_value']), 'stock_earns_a_year_pct' => self::p($c['return'] ?? null),
                    'profit_change_pct' => self::p($c['change'] ?? null), 'advice' => $c['verdict'] ?? null], array_slice($in['categories'], 0, 15))),
                'best_earning_products' => array_map(fn ($p) => ['name' => $p['name'], 'gross_profit' => self::r($p['profit']), 'margin_pct' => self::p($p['margin'])], array_slice($in['stars'], 0, 8)),
                'earners_running_out' => array_map(fn ($p) => ['name' => $p['name'], 'days_of_stock_left' => isset($p['cover_days']) ? self::p($p['cover_days']) : null], array_slice($rows($in['running_out']), 0, 8)),
                'low_margin_best_sellers' => array_map(fn ($p) => ['name' => $p['name'], 'margin_pct' => self::p($p['margin'] ?? null)], array_slice($rows($in['low_margin']), 0, 8)),
                'money_asleep_in_stock' => ['no_sale_90_days_value' => self::r($in['asleep']['dead_value']), 'more_than_needed_value' => self::r($in['asleep']['over_value'])],
                'cost_checks' => ['sales_from_stock_with_zero_cost' => self::r($in['checks']['zero_cost_value']), 'sales_with_no_purchase_recorded' => self::r($in['checks']['uncosted_value'] ?? 0),
                    'mistyped_purchase_prices' => $in['checks']['suspect_products']],
                'system_advice' => array_map(fn ($r) => strip_tags($r[1]), array_slice($in['recommendations'], 0, 8)),
            ];
            if (! empty($in['timing']['peak'])) {
                $b['insights_last_90_days']['busiest_two_hours'] = $in['timing']['peak'];
            }
        } catch (\Throwable $e) {
            \Log::warning('AI brief: insights failed', ['error' => $e->getMessage()]);
        }

        // month-end & control (the month to close)
        try {
            $mp = \App\Utils\MonthEndControl::presets();
            [$ms, $me] = $mp[\App\Utils\MonthEndControl::defaultPreset()];
            $mc = (new MonthEndControl($this->tu))->build($business_id, null, $ms, $me, $permitted);
            $b['month_end_control'] = ['period' => $ms->format('Y-m-d') . ' to ' . $me->format('Y-m-d'),
                'checklist' => array_map(fn ($c) => ['state' => $c['state'], 'item' => $c['text']], array_slice($mc['checklist'], 0, 14)),
                'deleted' => $mc['deleted']['n'], 'changed_after_completion' => $mc['edited']['n'], 'large_discounts' => $mc['discounts']['n'], 'discounts_total' => self::r($mc['discounts']['total']),
                'sales_below_cost' => $mc['below_cost']['n'], 'cash_short_total' => self::r($mc['cash']['short']), 'registers_open' => $mc['cash']['open_n'],
                'refunds_total' => self::r($mc['returns']['total']), 'stock_written_off' => self::r($mc['adjustments']['lost']),
                'tax_collected' => self::r($mc['tax']['collected']), 'tax_paid' => self::r($mc['tax']['paid'])];
        } catch (\Throwable $e) {
            \Log::warning('AI brief: month-end failed', ['error' => $e->getMessage()]);
        }

        // customers: the best of the last 90 days with their favourite items, regulars who stopped coming
        try {
            $cb = new \App\Utils\CustomerBuying($business_id, $permitted);
            $b['customers'] = [
                'best_last_90_days' => array_map(fn ($c) => ['name' => $c['name'], 'visits' => $c['visits'], 'spent' => self::r($c['spent']),
                    'change_vs_previous_90_days_pct' => self::p($c['change']), 'favourites' => $c['favourites'], 'last_visit' => $c['last'] ? $c['last']->format('Y-m-d') : null],
                    $cb->topCustomers($today->copy()->subDays(89), $today, 12)),
                'regulars_who_stopped_coming' => array_map(fn ($c) => ['name' => $c['name'], 'usually_every_days' => $c['every'], 'days_since_last_visit' => $c['since'],
                    'spent_last_12_months' => self::r($c['spent'])], array_slice($cb->lapsed($today), 0, 10)),
            ];
        } catch (\Throwable $e) {
            \Log::warning('AI brief: customers failed', ['error' => $e->getMessage()]);
        }

        // reminders: debts, stock (totals)
        try {
            $rm = (new BusinessReminders($this->tu))->summary($business_id, $permitted);
            $b['now'] = ['customers_owe' => self::r($rm['customers']['total']), 'customers_owing' => $rm['customers']['n'], 'owed_more_than_30_days' => self::r($rm['customers']['old']),
                'owed_to_suppliers' => self::r($rm['suppliers']['total']), 'products_running_out_within_7_days' => $rm['reorder']['n'],
                'stock_at_risk_of_expiring_value' => self::r($rm['expiry']['risk_value']), 'expired_stock_value' => self::r($rm['expiry']['expired_value'])];
        } catch (\Throwable $e) {
            \Log::warning('AI brief: reminders failed', ['error' => $e->getMessage()]);
        }

        return $b;
    }

    // ------------------------------------------------------------------ asking

    /** A month named in the question (English or French), for its planning detail. */
    public static function monthIn($question)
    {
        $q = mb_strtolower($question);
        $names = [1 => ['january', 'janvier'], 2 => ['february', 'février', 'fevrier'], 3 => ['march', 'mars'], 4 => ['april', 'avril'], 5 => ['may', 'mai'], 6 => ['june', 'juin'],
            7 => ['july', 'juillet'], 8 => ['august', 'août', 'aout'], 9 => ['september', 'septembre'], 10 => ['october', 'octobre'], 11 => ['november', 'novembre'], 12 => ['december', 'décembre', 'decembre']];
        foreach ($names as $n => $words) {
            foreach ($words as $w) {
                if (preg_match('/\b' . preg_quote($w, '/') . '\b/u', $q)) {
                    return $n;
                }
            }
        }

        return null;
    }

    protected function system($biz, $lang)
    {
        return 'You are the business adviser built into I-NNOVA POS, a point-of-sale and management system used in Cameroon. You help the owner or manager of "'
            . $biz->name . '" understand how the business is doing, what to do next, and how to use the system.' . "\n\n"
            . "THE SYSTEM (what it does and where things are):\n" . SystemKnowledge::text((array) $biz->enabled_modules) . "\n\n"
            . "Rules:\n"
            . "0. Know the business: read business.profile (its kind, modules, locations, size) and adapt the advice to it (a pharmacy, a clinic, a hotel, a shop are run differently). For \"how do I…\" questions, answer from THE SYSTEM with the menu path.\n"
            . "1. Use ONLY the facts in BUSINESS DATA, PAGE, PRODUCTS NAMED and THE SYSTEM. Never invent a figure, a product, a menu or a trend. If they do not hold the answer, say so in one sentence and name the report or screen to open.\n"
            . "1a. CUSTOMERS NAMED is the customer(s) the question is about (found by name or phone): use their buys_most, every_days, next_expected, stopped_buying, owes_now. owes_now is only what the customer still owes the business for its sales (and opening balance); sales_by_year splits it by the year the invoice is dated: for a question about one year (\"2026 invoices\", \"this year\") answer with that year's still_owed and say how much was invoiced and paid that year (0 if the year is missing). If also_a_supplier, business_owes_them_for_purchases is what the business owes this contact: say it apart, never add it to or subtract it from what they owe unless asked for the net. If several customers match, say which ones and ask which is meant. customers in BUSINESS DATA has the best customers and the regulars who stopped coming.\n"
            . "1c. DOCUMENTS is the sale, return, purchase or expense the question names by its number: you DO see it (date, customer or supplier, items, total, paid, due, payments, status). Answer from it directly and give the useful details; a button to open it is added under your answer, so never say you cannot open or access it, say it is just below. If DOCUMENTS.searched has a number that is not in DOCUMENTS.found, say no document with that number was found for this business (or that it is not one this person may see), and suggest checking the number or searching it in the list. If DOCUMENTS.not_allowed, say this account cannot look at documents.\n"
            . "1b. PAGE is what the person is looking at now: \"this\", \"here\", \"these figures\", \"this period\" mean that page and its period_shown. CONVERSATION is what was said before: answer follow-ups in that light.\n"
            . "2. Answer first, in plain words, then give at most 3 concrete actions. Mention the numbers that matter (amounts with the currency, percentages, months).\n"
            . "3. Be short: under 150 words unless the person asks for detail. No jargon. Write in " . ($lang === 'fr' ? 'French' : 'English') . ".\n"
            . "4. Gross profit = sales minus what the goods sold cost to buy; 'after_expenses' = gross profit minus expenses. Sales include tax.\n"
            . "5. If cost_checks show sales with zero cost or no purchase recorded, say the profit figures are not fully reliable and why.\n"
            . "6. When planning a month, use plan_month (past performance of that month, what sold, what is missing in stock) and calendar_month_averages.\n"
            . (in_array('hotel', (array) $biz->enabled_modules, true) ? "6a. A HOTEL: use the hotel part of BUSINESS DATA. occupancy_pct = nights sold out of nights that could be sold; average_price_of_a_night = what a sold night brings in; earned_per_room_per_night counts the empty rooms too. Tonight is not in the occupancy until it is over. Say these in plain words, never ADR or RevPAR. Compare parts of the house (rooms, restaurant, bar, gym, pressing) when asked what earns or what to improve; use next_14_nights for what is coming and which nights to fill. The tourist tax is not the hotel's income. MONEY ACCOUNTS NOW is the money in the cash desk, Mobile Money and the bank; if it is absent, this person may not see it.\n" : '')
            . "7. Never give legal, tax-filing or medical advice; for the accountant's work, point to the reports.\n"
            . "Reply with JSON only: {\"answer\": \"text (you may use **bold** and lines starting with '- ' for lists)\", \"reports\": [up to 3 keys from REPORTS], \"follow_up\": [up to 3 short questions the person may ask next, in the same language]}";
    }

    /**
     * Ask a question. Returns ['ok' => bool, 'html' => answer, 'links' => [[label, url]], 'follow_up' => [], 'left' => n, 'error' => code].
     * $prev: the previous question and answer, for follow-ups.
     */
    public function ask($user, $business_id, $question, $page = null, array $prev = [], $url = null, array $history = [])
    {
        $question = trim(mb_substr(strip_tags((string) $question), 0, 600));
        if ($question === '') {
            return ['ok' => false, 'error' => 'empty'];
        }
        if (! self::available($user, $business_id)) {
            return ['ok' => false, 'error' => 'off'];
        }
        if (self::left($user, $business_id) <= 0) {
            return ['ok' => false, 'error' => 'limit', 'left' => 0];
        }
        $biz = Business::find($business_id);
        $lang = app()->getLocale() === 'fr' ? 'fr' : 'en';
        $brief = $this->brief($user, $business_id, self::monthIn($question));
        $avail = ReportGuide::available($user);
        $catalog = [];
        foreach ($avail as $k => $r) {
            $catalog[] = $k . ': ' . trans('rguide.r.' . $k . '.name');
        }
        $msg = "BUSINESS DATA (JSON):\n" . json_encode($brief, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
            . "\n\nREPORTS (key: name):\n" . implode("\n", $catalog);
        // the situation the question is asked in: who, which page and period, which products
        $ctx = new AskContext($business_id, $user->permitted_locations(), $this->tu);
        $doc_links = [];
        $msg .= "\n\nPERSON (JSON): " . json_encode(AskContext::person($user, $business_id), JSON_UNESCAPED_UNICODE);
        try {
            if ($boxes = $ctx->accounts($user)) {
                $msg .= "\n\nMONEY ACCOUNTS NOW (JSON): " . json_encode($boxes, JSON_UNESCAPED_UNICODE);
            }
            $pg = $url ? $ctx->page($url, $user) : null;
            if ($pg) {
                $msg .= "\n\nPAGE (JSON): " . json_encode($pg, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
            $named = $ctx->products($question . ' ' . implode(' ', array_column($history, 'q')));
            if ($named) {
                $msg .= "\n\nPRODUCTS NAMED (JSON): " . json_encode($named, JSON_UNESCAPED_UNICODE);
            }
            $shops = \App\EdutrustPay\Trade\SisterStock::facts((int) $business_id);
            if ($shops) {
                $msg .= "\n\nOTHER SHOPS OF THE SAME OWNER (JSON): " . json_encode($shops, JSON_UNESCAPED_UNICODE);
            }
            // the customers the question is about (this question first, else the last one asked)
            $people = $ctx->customers($question);
            if (! $people && $history) {
                $people = $ctx->customers((string) end($history)['q']);
            }
            $docs = $ctx->documents($question, $user);
            if (! $docs && $history && preg_match('/\b(it|its|that|this|le|la|cette|ce|celle)\b/u', mb_strtolower($question))) {
                $docs = $ctx->documents((string) end($history)['q'], $user);
            }
            if ($docs) {
                $doc_links = $docs['links'];
                unset($docs['links']);
                $msg .= "\n\nDOCUMENTS (JSON): " . json_encode($docs, JSON_UNESCAPED_UNICODE);
            }
            if ($people) {
                $msg .= "\n\nCUSTOMERS NAMED (JSON): " . json_encode($people, JSON_UNESCAPED_UNICODE);
            }
        } catch (\Throwable $e) {
            \Log::warning('AI context failed', ['error' => $e->getMessage()]);
        }
        // the conversation so far (the last three exchanges)
        if (! $history && ! empty($prev['q']) && ! empty($prev['a'])) {
            $history = [['q' => $prev['q'], 'a' => $prev['a']]];
        }
        $history = array_slice(array_values(array_filter($history, fn ($h) => ! empty($h['q']) && ! empty($h['a']))), -3);
        if ($history) {
            $msg .= "\n\nCONVERSATION SO FAR:";
            foreach ($history as $h) {
                $msg .= "\nQ: " . mb_substr(strip_tags((string) $h['q']), 0, 300) . "\nA: " . mb_substr(strip_tags((string) $h['a']), 0, 700);
            }
        }
        if ($page) {
            $msg .= "\n\nTHE PERSON IS ON THE PAGE: " . $page;
        }
        $msg .= "\n\nQUESTION: " . $question;

        $settings = AiSettings::forBusiness($business_id);
        $row = ['business_id' => $business_id, 'user_id' => $user->id, 'page' => $page ? mb_substr($page, 0, 40) : null, 'question' => $question,
            'created_at' => now(), 'updated_at' => now()];
        $errors = [];
        foreach ($settings['providers'] as $p) {
            if (! $p['enabled'] || $p['key'] === '' || Cache::has($p['rest'])) {
                continue;
            }
            $t = microtime(true);
            try {
                $text = AiSettings::client($p['name'])->complete($this->system($biz, $lang), $msg, $p['key'], $p['model']);
                $out = self::parse($text);
                $row += ['answer' => $out['answer'], 'provider' => $p['name'], 'model' => $p['model'], 'ms' => (int) ((microtime(true) - $t) * 1000), 'ok' => true];
                DB::table('ai_questions')->insert($row);
                $links = array_slice($doc_links, 0, 3);
                foreach (array_slice($out['reports'], 0, $doc_links ? 2 : 3) as $k) {
                    if (isset($avail[$k])) {
                        $links[] = [trans('rguide.r.' . $k . '.name'), $avail[$k]['url']];
                    }
                }

                return ['ok' => true, 'html' => self::html($out['answer']), 'text' => $out['answer'], 'links' => $links,
                    'follow_up' => array_slice($out['follow_up'], 0, 3), 'left' => self::left($user, $business_id), 'provider' => $p['name']];
            } catch (ProviderUnavailable $e) {
                $errors[] = $e->getMessage();
                Cache::put($p['rest'], true, min(600, max(30, $e->retryAfter)));
            } catch (\Throwable $e) {
                $errors[] = $p['label'] . ': ' . $e->getMessage();
            }
        }
        DB::table('ai_questions')->insert($row + ['ok' => false, 'error' => mb_substr(implode(' | ', $errors) ?: 'no service available', 0, 255)]);

        return ['ok' => false, 'error' => 'busy', 'left' => self::left($user, $business_id)];
    }

    /** The model's JSON (or plain text) as answer, reports, follow-up. */
    public static function parse($text)
    {
        $t = trim((string) $text);
        $t = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $t);
        $j = json_decode($t, true);
        if (! is_array($j) && preg_match('/\{.*\}/s', $t, $m)) {
            $j = json_decode($m[0], true);
        }
        if (! is_array($j) || ! isset($j['answer'])) {
            return ['answer' => $t, 'reports' => [], 'follow_up' => []];
        }

        return ['answer' => (string) $j['answer'], 'reports' => array_values(array_filter((array) ($j['reports'] ?? []), 'is_string')),
            'follow_up' => array_values(array_filter(array_map(fn ($x) => is_string($x) ? mb_substr(trim($x), 0, 120) : null, (array) ($j['follow_up'] ?? []))))];
    }

    /** The answer as safe HTML: **bold**, "- " lists, line breaks. */
    public static function html($answer)
    {
        $lines = preg_split('/\r?\n/', e((string) $answer));
        $out = '';
        $in_list = false;
        foreach ($lines as $l) {
            $l = preg_replace('/\*\*(.+?)\*\*/u', '<strong>$1</strong>', $l);
            if (preg_match('/^\s*(?:[-*•]|\d+[.)])\s+(.*)$/u', $l, $m)) {
                if (! $in_list) {
                    $out .= '<ul>';
                    $in_list = true;
                }
                $out .= '<li>' . $m[1] . '</li>';

                continue;
            }
            if ($in_list) {
                $out .= '</ul>';
                $in_list = false;
            }
            if (trim($l) !== '') {
                $out .= '<p>' . $l . '</p>';
            }
        }

        return $out . ($in_list ? '</ul>' : '');
    }
}
