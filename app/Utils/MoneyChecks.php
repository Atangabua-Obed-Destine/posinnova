<?php

namespace App\Utils;

use App\Payroll\Payroll;
use App\Payroll\PayrollCalculator;
use App\Payroll\PayrollStaff;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova (safety checks, step 3): money entries that look unusual. Each area works out its warnings
 * (Unusual::warning) from what is about to be saved; the action refuses until they are acknowledged
 * (Unusual::cleared) and keeps a record of what went ahead (Unusual::record).
 *
 * The same functions answer the page's check before sending (POST /unusual-check/{area}, see
 * UnusualCheckController and PosConfirm.check in public/js/record-confirm.js), so a form with lines is
 * never sent back empty: the page asks first, then sends the form with the acknowledgement.
 *
 *   sale       a price ten times the list price or more (serious), sold below cost after the price was
 *              lowered, a quantity far above what this item usually sells
 *   purchase   a cost far from the last cost of the item (ten times: serious), a lot already expired
 *              (serious) or expiring within 90 days
 *   payroll    a net pay far from last month's (double or more, or nothing at all: serious)
 *   register   the counted cash differs from what should be there (serious: say what happened)
 *   hotel_res  a room at no charge
 *   hotel_pay  more than the bill (the rest stays on the bill as credit)
 *   gym_renew  renewing while the membership still runs for weeks
 */
class MoneyChecks
{
    /** Who may ask for the warnings of an area: the people who may do the action. */
    const AREAS = [
        'sale' => ['sell.create', 'direct_sell.access', 'sell.update', 'direct_sell.update'],
        'purchase' => ['purchase.create', 'purchase.update'],
        'payroll' => ['payroll-action'],
        'register' => ['close_cash_register'],
        'hotel_res' => ['hotel.reservations', 'hotel.front_desk'],
        'hotel_pay' => ['hotel.front_desk', 'hotel.reservations'],
        'gym_renew' => ['gym.members', 'gym.door'],
    ];

    const PRICE_FACTOR = 10;      // a price this many times the list price looks mistyped

    const COST_FACTOR = 3;        // a cost this far from the last one is worth a look; COST_SERIOUS: serious

    const COST_SERIOUS = 10;

    const QTY_FACTOR = 10;        // a quantity this many times the largest usual one ...

    const QTY_MIN = 50;           // ... and at least this many

    const EXPIRY_DAYS = 90;

    const PAY_CHANGE = 0.3;       // net pay 30 % away from last month

    const GYM_EARLY_DAYS = 14;

    public static function allowed(string $area): bool
    {
        if (! isset(self::AREAS[$area]) || ! auth()->check()) {
            return false;
        }
        foreach (self::AREAS[$area] as $p) {
            if (auth()->user()->can($p)) {
                return true;
            }
        }

        return false;
    }

    /** The warnings of an area for this request (the form as it would be sent). */
    public static function for(string $area, Request $request, int $bid, array $context = []): array
    {
        switch ($area) {
            case 'sale': return self::sale($bid, (array) $request->input('products', []), $request->input('status', 'final'), $context['transaction_id'] ?? $request->input('transaction_id'));
            case 'purchase': return self::purchase($bid, (array) $request->input('purchases', []), $request->input('transaction_date'), $context['transaction_id'] ?? $request->input('purchase_id'));
            case 'payroll': return self::payroll($bid, $request);
            case 'register': return self::register($bid, $request);
            case 'hotel_res': return self::hotelReservation($bid, $request);
            case 'hotel_pay': return self::hotelPayment($bid, $request, (int) ($context['reservation_id'] ?? $request->input('reservation_id')));
            case 'gym_renew': return self::gymRenew($bid, (int) ($context['member_id'] ?? $request->input('member_id')));
        }

        return [];
    }

    private static function util(): Util
    {
        return new Util();
    }

    private static function num($v): float
    {
        return (float) self::util()->num_uf((string) ($v ?? 0));
    }

    private static function money(float $v): string
    {
        return self::util()->num_f($v, true);
    }

    /** At most a few warnings of one kind, then "and N more" (a whole cart of mistakes reads as one). */
    private static function capped(array $warnings, int $max = 5): array
    {
        if (count($warnings) <= $max) {
            return $warnings;
        }
        $more = count($warnings) - $max;
        $warnings = array_slice($warnings, 0, $max);
        $warnings[] = Unusual::warning('more', trans_choice('checks.w_more', $more, ['n' => $more]), false);

        return $warnings;
    }

    // ------------------------------------------------------------------ sales

    public static function sale(int $bid, array $lines, $status, $transaction_id = null): array
    {
        if ($status !== null && $status !== '' && $status !== 'final') {
            return []; // drafts, quotations and orders move no money
        }
        $vids = array_values(array_unique(array_filter(array_map(fn ($l) => (int) ($l['variation_id'] ?? 0), $lines))));
        if (! $vids) {
            return [];
        }
        $vars = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $bid)->whereIn('v.id', $vids)
            ->get(['v.id', 'p.name', 'p.type', 'v.name as vname', 'v.sell_price_inc_tax', 'v.dpp_inc_tax'])->keyBy('id');
        $stored = [];
        $old = array_values(array_filter(array_map(fn ($l) => (int) ($l['transaction_sell_lines_id'] ?? 0), $lines)));
        if ($old && $transaction_id) {
            $stored = DB::table('transaction_sell_lines')->where('transaction_id', (int) $transaction_id)->whereIn('id', $old)->get(['id', 'unit_price_inc_tax', 'quantity'])->keyBy('id');
        }
        $canCost = auth()->check() && auth()->user()->can('view_purchase_price');
        $usual = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $bid)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('l.variation_id', $vids)
            ->where('t.transaction_date', '>=', now()->subDays(180)->toDateTimeString())
            ->groupBy('l.variation_id')->selectRaw('l.variation_id, MAX(l.quantity) as q')->pluck('q', 'variation_id');

        $high = $below = $qty = [];
        foreach ($lines as $l) {
            $v = $vars[(int) ($l['variation_id'] ?? 0)] ?? null;
            if (! $v) {
                continue;
            }
            $mult = ! empty($l['sub_unit_id']) && ! empty($l['base_unit_multiplier']) && (float) $l['base_unit_multiplier'] > 0 ? (float) $l['base_unit_multiplier'] : 1.0;
            $price = self::num($l['unit_price_inc_tax'] ?? 0) / $mult;   // per base unit, tax in, after the line discount
            $q = self::num($l['quantity'] ?? 0) * $mult;
            $id = (int) ($l['transaction_sell_lines_id'] ?? 0);
            if ($id && isset($stored[$id]) && abs((float) $stored[$id]->unit_price_inc_tax - $price * $mult) < 0.01 && abs((float) $stored[$id]->quantity - self::num($l['quantity'] ?? 0)) < 0.0001) {
                continue; // a line of the sale being edited that did not change
            }
            $name = trim($v->name.($v->type === 'variable' && $v->vname && $v->vname !== 'DUMMY' ? ' '.$v->vname : ''));
            $list = (float) $v->sell_price_inc_tax;
            $cost = (float) $v->dpp_inc_tax;
            if ($list > 0 && $price >= self::PRICE_FACTOR * $list) {
                $high[] = Unusual::warning('price_high', __('checks.w_price_high', ['item' => $name, 'price' => self::money($price), 'list' => self::money($list)]), true);
            } elseif ($cost > 0 && $price < $cost - 0.005 && $price < $list - 0.005) {
                $below[] = Unusual::warning('below_cost', $canCost
                    ? __('checks.w_below_cost', ['item' => $name, 'price' => self::money($price), 'cost' => self::money($cost)])
                    : __('checks.w_below_cost_nc', ['item' => $name, 'price' => self::money($price)]));
            }
            $most = (float) ($usual[$v->id] ?? 0);
            if ($most > 0 && $q >= self::QTY_MIN && $q >= self::QTY_FACTOR * $most) {
                $qty[] = Unusual::warning('qty_high', __('checks.w_qty_high', ['item' => $name, 'qty' => self::util()->num_f($q), 'usual' => self::util()->num_f($most)]));
            }
        }

        return array_merge(self::capped($high), self::capped($below), self::capped($qty));
    }

    // ------------------------------------------------------------------ purchases

    public static function purchase(int $bid, array $lines, $date, $purchase_id = null): array
    {
        $vids = array_values(array_unique(array_filter(array_map(fn ($l) => (int) ($l['variation_id'] ?? 0), $lines))));
        if (! $vids) {
            return [];
        }
        $names = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $bid)->whereIn('v.id', $vids)
            ->get(['v.id', 'p.name', 'p.type', 'v.name as vname'])->keyBy('id')
            ->map(fn ($v) => trim($v->name.($v->type === 'variable' && $v->vname && $v->vname !== 'DUMMY' ? ' '.$v->vname : '')));
        // the last cost of each item, per base unit with tax, from another purchase
        $last = [];
        foreach ($vids as $vid) {
            $row = DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
                ->where('t.business_id', $bid)->where('t.type', 'purchase')->where('pl.variation_id', $vid)->where('pl.purchase_price_inc_tax', '>', 0)
                ->when($purchase_id, fn ($q) => $q->where('t.id', '!=', (int) $purchase_id))
                ->orderByDesc('t.transaction_date')->orderByDesc('pl.id')
                ->first(['pl.purchase_price_inc_tax']);
            if ($row) {
                // a purchase line keeps its cost per single unit already (a line bought in packs is divided by
                // the pack size when it is saved: ProductUtil::createOrUpdatePurchaseLines)
                $last[$vid] = (float) $row->purchase_price_inc_tax;
            }
        }
        $stored = [];
        $old = array_values(array_filter(array_map(fn ($l) => (int) ($l['purchase_line_id'] ?? 0), $lines)));
        if ($old && $purchase_id) {
            $stored = DB::table('purchase_lines')->where('transaction_id', (int) $purchase_id)->whereIn('id', $old)->get(['id', 'purchase_price_inc_tax', 'exp_date', 'quantity'])->keyBy('id');
        }
        try {
            $on = $date ? Carbon::parse(self::util()->uf_date($date, true) ?: $date)->startOfDay() : today();
        } catch (\Throwable $e) {
            $on = today();
        }

        $cost = $expired = $soon = [];
        foreach ($lines as $l) {
            $vid = (int) ($l['variation_id'] ?? 0);
            if (! isset($names[$vid])) {
                continue;
            }
            $name = $names[$vid];
            $mult = 1.0;
            if (! empty($l['sub_unit_id']) && (string) $l['sub_unit_id'] !== (string) ($l['product_unit_id'] ?? '')) {
                $mult = (float) (DB::table('units')->where('id', (int) $l['sub_unit_id'])->value('base_unit_multiplier') ?: 1);
            }
            $price = self::num($l['purchase_price_inc_tax'] ?? 0) / max($mult, 0.0001);
            $exp = null;
            if (! empty($l['exp_date'])) {
                try {
                    $exp = Carbon::parse(self::util()->uf_date($l['exp_date']) ?: $l['exp_date'])->startOfDay();
                } catch (\Throwable $e) {
                    $exp = null;
                }
            }
            $id = (int) ($l['purchase_line_id'] ?? 0);
            $same = $id && isset($stored[$id]);
            if (! ($same && abs((float) $stored[$id]->purchase_price_inc_tax - $price * $mult) < 0.01)) {
                $was = $last[$vid] ?? 0;
                if ($was > 0 && $price > 0) {
                    $ratio = $price / $was;
                    if ($ratio >= self::COST_FACTOR || $ratio <= 1 / self::COST_FACTOR) {
                        $cost[] = Unusual::warning('cost_far', __('checks.w_cost_far', ['item' => $name, 'price' => self::money($price), 'last' => self::money($was)]),
                            $ratio >= self::COST_SERIOUS || $ratio <= 1 / self::COST_SERIOUS);
                    }
                }
            }
            if ($exp && ! ($same && $stored[$id]->exp_date && substr((string) $stored[$id]->exp_date, 0, 10) === $exp->toDateString())) {
                if ($exp->lt($on)) {
                    $expired[] = Unusual::warning('expired', __('checks.w_expired', ['item' => $name, 'date' => self::util()->format_date($exp->toDateString())]), true);
                } elseif ($exp->lte($on->copy()->addDays(self::EXPIRY_DAYS))) {
                    $soon[] = Unusual::warning('expiring', __('checks.w_expiring', ['item' => $name, 'date' => self::util()->format_date($exp->toDateString()), 'days' => $on->diffInDays($exp)]));
                }
            }
        }

        return array_merge(self::capped($expired), self::capped($cost), self::capped($soon));
    }

    // ------------------------------------------------------------------ payroll

    /** One staff member's month as it would be saved, against last month's net pay. */
    public static function payroll(int $bid, Request $request): array
    {
        $uid = (int) $request->input('user_id');
        $m = Carbon::create(max(2000, min(2100, (int) $request->input('year', now()->year))), max(1, min(12, (int) $request->input('month', now()->month))), 1)->startOfDay();
        $staff = PayrollStaff::where('business_id', $bid)->where('user_id', $uid)->with('user')->first();
        if (! $staff) {
            return [];
        }
        $p = Payroll::where('business_id', $bid)->where('user_id', $uid)->where('salary_month', $m->toDateString())->first();
        try {
            $calc = PayrollCalculator::calculate($bid, $staff, $m, (array) $request->input('allowances', []), (array) $request->input('deductions', []), $p, $request->input('hours_worked'));
        } catch (\Throwable $e) {
            return []; // what cannot be worked out is refused by the save itself
        }
        if (! empty($calc['problems'])) {
            return []; // lines the save refuses anyway (an unknown allowance...): that message comes first
        }
        $net = round((float) ($calc['net'] ?? 0), 2);
        $before = Payroll::where('business_id', $bid)->where('user_id', $uid)->where('salary_month', '<', $m->toDateString())->orderByDesc('salary_month')->first();
        if (! $before || (float) $before->net_salary <= 0) {
            return [];
        }
        $was = round((float) $before->net_salary, 2);
        $who = $staff->user ? trim($staff->user->first_name.' '.$staff->user->last_name) : '#'.$uid;
        $month = Carbon::parse($before->salary_month)->translatedFormat('F Y');
        if ($net <= 0) {
            return [Unusual::warning('net_zero', __('checks.w_net_zero', ['name' => $who, 'net' => self::money($net), 'was' => self::money($was), 'month' => $month]), true)];
        }
        if (abs($net - $was) / $was >= self::PAY_CHANGE) {
            return [Unusual::warning('net_far', __('checks.w_net_far', ['name' => $who, 'net' => self::money($net), 'was' => self::money($was), 'month' => $month]), $net >= 2 * $was)];
        }

        return [];
    }

    // ------------------------------------------------------------------ cash register

    /**
     * The count of a register being closed, when the closer sees what should be there. With the blind count the
     * difference is never told at the till (that is the point of it): the month-end alerts show it.
     */
    public static function register(int $bid, Request $request): array
    {
        if (CashCount::blindOn($bid)) {
            return [];
        }
        $raw = trim((string) $request->input('closing_amount', ''));
        if ($raw === '') {
            return [];
        }
        $uid = (int) $request->input('user_id') ?: (int) auth()->id();
        if ($uid !== (int) auth()->id() && ! auth()->user()->can('register_report.view')) {
            $uid = (int) auth()->id();
        }
        $reg = DB::table('cash_registers')->where('business_id', $bid)->where('user_id', $uid)->where('status', 'open')->orderByDesc('id')->first();
        if (! $reg) {
            return [];
        }
        $diff = round(self::num($raw) - CashCount::expected($reg->id), 2);
        if (abs($diff) < CashCount::TOLERANCE) {
            return [];
        }

        return [Unusual::warning($diff < 0 ? 'cash_short' : 'cash_over', __($diff < 0 ? 'checks.w_cash_short' : 'checks.w_cash_over', ['amount' => self::money(abs($diff))]), true)];
    }

    // ------------------------------------------------------------------ hotel

    public static function hotelReservation(int $bid, Request $request): array
    {
        $rate = null;
        if ($request->filled('rate') && auth()->user()->can('hotel.manager')) {
            $rate = self::num($request->input('rate'));
        } elseif ($request->filled('room_type_id')) {
            $type = \App\HotelRoomType::where('business_id', $bid)->find((int) $request->input('room_type_id'));
            $rate = $type ? (float) $type->rateFor($request->input('rate_plan')) : null;
        }

        return $rate !== null && $rate <= 0 ? [Unusual::warning('rate_zero', __('checks.w_rate_zero'))] : [];
    }

    public static function hotelPayment(int $bid, Request $request, int $reservation_id): array
    {
        $res = \App\HotelReservation::where('business_id', $bid)->find($reservation_id);
        if (! $res) {
            return [];
        }
        $amount = self::num($request->input('amount'));
        $folio = new HotelFolio();
        $balance = $folio->balance($res);
        if (in_array($res->status, ['tentative', 'confirmed', 'checked_in'], true)) {
            // a deposit, or a guest paying ahead: ordinary up to what the whole stay costs
            $on_bill = \App\HotelFolioLine::where('reservation_id', $res->id)->whereNotNull('night_key')->pluck('night_key')->map(fn ($d) => \Carbon\Carbon::parse($d)->toDateString())->all();
            $ahead = count(array_diff(Hotel::nights($res->arrival, $res->departure), $on_bill)) * $folio->nightCost($res);
            if ($ahead > 0) {
                $stay = max(0, round($balance + $ahead, 2));

                return $amount > $stay + 0.5 ? [Unusual::warning('over_bill', __('hotel.w_over_stay', ['amount' => self::money($amount), 'balance' => self::money($stay), 'rest' => self::money($amount - $stay)]))] : [];
            }
        }
        if ($amount > 0 && $amount > max(0, $balance) + 0.5) {
            return [Unusual::warning('over_bill', __('checks.w_over_bill', ['amount' => self::money($amount), 'balance' => self::money(max(0, $balance)), 'rest' => self::money($amount - max(0, $balance))]))];
        }

        return [];
    }

    // ------------------------------------------------------------------ gym

    public static function gymRenew(int $bid, int $member_id): array
    {
        $member = \App\GymMember::where('business_id', $bid)->find($member_id);
        $latest = $member ? $member->latest() : null;
        if (! $latest || $latest->visits_left !== null || ! $latest->end_date || $latest->end_date->lt(today()->addDays(self::GYM_EARLY_DAYS))) {
            return [];
        }

        return [Unusual::warning('gym_early', __('checks.w_gym_early', ['until' => $latest->end_date->format('d/m/Y'), 'from' => $latest->end_date->copy()->addDay()->format('d/m/Y')]))];
    }
}
