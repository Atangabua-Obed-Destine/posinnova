<?php

namespace App\Demo;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The daily life of one demonstration furniture shop (innova:demo-furniture), written into its records as the screens
 * would leave them: sales by three people (cash, Mobile Money, bank, credit), deposits on made-to-order pieces, deliveries,
 * old debts collected, tills opened and counted, deliveries from suppliers half on credit, expenses, damaged goods, the
 * week's cash taken to the bank. Real lots: every piece sold is taken from the delivery it came in, so cost and profit are
 * what the reports show.
 *
 * It carries on from where it stopped: the shelves, the lots and the numbering are read from the database each time.
 * Invented people and figures only.
 */
class FurnitureSim
{
    /** Pieces that go together: main piece => [[other, chance, how many]]. */
    private const WITH = [
        'LIT-160' => [['MAT-160', 45, 1], ['CHEVET', 30, 2]], 'LIT-180' => [['MAT-180', 50, 1], ['CHEVET', 35, 2]], 'LIT-ENF' => [['MAT-090', 60, 2]],
        'TAB-6' => [['CHAISE', 80, 6]], 'TAB-8' => [['CHAISE', 80, 8]], 'SOFA-GR' => [['TAB-BASSE', 22, 1], ['TAPIS', 14, 1]], 'SOFA-BG' => [['TAB-BASSE', 22, 1]],
        'SOFA-ANGLE' => [['TAB-BASSE', 25, 1], ['MEUBLE-TV', 15, 1]], 'BUREAU' => [['FAUT-BUR', 42, 1]], 'BUR-DIR' => [['FAUT-BUR', 55, 1]],
    ];

    private const FIRST = ['Aline', 'Brice', 'Carine', 'Didier', 'Edith', 'Francis', 'Gisèle', 'Hervé', 'Irène', 'Jules', 'Karine', 'Léon', 'Mireille', 'Nadège', 'Olivier', 'Pauline', 'Quentin', 'Rosine', 'Serge', 'Thérèse',
        'Ulrich', 'Viviane', 'Willy', 'Yolande', 'Zacharie', 'Boris', 'Clémence', 'Estelle', 'Fabrice', 'Honorine'];

    private const LAST = ['Abena', 'Bella', 'Djomo', 'Ebongue', 'Fotso', 'Kamga', 'Kouam', 'Mballa', 'Mbida', 'Ndongo', 'Ngassa', 'Nguema', 'Njoya', 'Nkoulou', 'Onana', 'Owona', 'Simo', 'Talla', 'Tchoua', 'Wandji', 'Youmbi', 'Zang'];

    private const FIRMS = ['Résidence Les Palmiers (demo)', 'Hôtel La Falaise Bleue (demo)', 'Cabinet Horizon Conseil (demo)', 'École Les Petits Pas (demo)'];

    public array $n = ['sales' => 0, 'lost' => 0, 'purchases' => 0, 'orders' => 0, 'expenses' => 0];

    private array $p = [];        // code => product: id, vid, price, cost, weight, alert, lots [[line, left, cost]]

    private array $people = [];

    private array $acc = [];      // cash, bank, momo, card => account id

    private array $contacts = [];

    private array $exp = [];

    private int $walkin;

    private int $loc;

    private int $owner;

    private int $inv;

    private array $scheme;

    private array $refs = [];

    private ?array $tills = [];

    private array $q = [];        // what the areas of the town are

    private array $had = [];      // code => pieces on the shelves before this month was written

    /** @param ?Carbon $after carrying on: everything up to that moment is written already, only what came since is added */
    public function __construct(private int $bid, private array $shape, private Carbon $now, private ?Carbon $after = null)
    {
        $this->loc = (int) DB::table('business_locations')->where('business_id', $bid)->orderBy('id')->value('id');
        $this->owner = (int) DB::table('business')->where('id', $bid)->value('owner_id');
        $this->walkin = (int) DB::table('contacts')->where('business_id', $bid)->where('is_default', 1)->value('id');
        $s = DB::table('invoice_schemes')->where('business_id', $bid)->where('is_default', 1)->first();
        $this->scheme = ['id' => $s->id, 'prefix' => ($s->scheme_type === 'year' ? date('Y').config('constants.invoice_scheme_separator', '-') : '').$s->prefix, 'digits' => (int) $s->total_digits, 'start' => (int) $s->start_number];
        $this->inv = (int) $s->invoice_count;
        foreach (DB::table('reference_counts')->where('business_id', $bid)->get() as $r) {
            $this->refs[$r->ref_type] = (int) $r->ref_count;
        }
        foreach ($shape['people'] as $k => $u) {
            $this->people[$k] = (int) DB::table('users')->where('username', $u)->where('business_id', $bid)->value('id');
        }
        $this->acc = $shape['accounts'];
        $this->exp = $shape['expense_categories'];
        $this->q = $shape['areas'];
        $lots = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $bid)->where('t.status', 'received')
            ->whereRaw('l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned > 0')->orderBy('t.transaction_date')->orderBy('l.id')
            ->get(['l.id', 'l.variation_id', 'l.purchase_price_inc_tax as cost', DB::raw('l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned as rest')])->groupBy('variation_id');
        foreach ($shape['products'] as $code => $x) {
            $v = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $bid)->where('v.sub_sku', $x['sku'])->first(['v.id', 'v.product_id', 'p.enable_stock']);
            if (! $v) {
                continue;
            }
            $this->p[$code] = ['id' => $v->product_id, 'vid' => $v->id, 'price' => $x['price'], 'cost' => $x['cost'], 'w' => $x['weight'], 'alert' => $x['alert'], 'stocked' => (bool) $v->enable_stock, 'supplier' => $x['supplier'],
                'lots' => collect($lots[$v->id] ?? [])->map(fn ($l) => [$l->id, (float) $l->rest, (float) $l->cost])->all()];
        }
        $this->contacts = DB::table('contacts')->where('business_id', $bid)->where('type', 'customer')->where('is_default', 0)->pluck('id')->all();
        foreach (array_keys($this->p) as $code) {
            $this->had[$code] = $this->left($code);
        }
    }

    /** The invoice and reference numbers are held while a month is written: somebody may be selling in the shop at this moment. */
    private function numbers(): void
    {
        $this->inv = (int) DB::table('invoice_schemes')->where('id', $this->scheme['id'])->lockForUpdate()->value('invoice_count');
        foreach (DB::table('reference_counts')->where('business_id', $this->bid)->lockForUpdate()->get(['ref_type', 'ref_count']) as $r) {
            $this->refs[$r->ref_type] = (int) $r->ref_count;
        }
    }

    // ------------------------------------------------------------------ the calendar

    public function run(Carbon $from, Carbon $to): void
    {
        $end = $to->copy()->startOfDay();
        // what is planned for a day the shop is closed happens the day before
        $working = function (int $ago) use ($end) {
            while ($this->shut($end->copy()->subDays($ago))) {
                $ago++;
            }

            return $ago;
        };
        foreach ($this->shape['plan'] as &$e) {
            $e['ago'] = $working($e['ago']);
        }
        foreach ($this->shape['shorts'] as &$s) {
            $s[1] = $working($s[1]);
        }
        unset($e, $s);
        if ($this->after) {
            DB::transaction(fn () => $this->since());
        }
        // month by month: nothing is held long in a database real shops are working in, and it carries on from where it stopped
        $d = $from->copy()->startOfDay();
        while ($d->lte($end)) {
            $stop = min($d->copy()->endOfMonth()->startOfDay(), $end);
            DB::transaction(function () use ($d, $stop, $end) {
                $this->numbers();
                for (; $d->lte($stop); $d->addDay()) {
                    mt_srand(crc32($this->shape['key'].$d->toDateString()));
                    $ago = (int) $d->diffInDays($end);
                    $this->month($d);
                    if ($this->shut($d)) {
                        continue;
                    }
                    $this->open($d);
                    $this->day($d, $ago);
                    $this->close($d, $ago);
                }
                $this->finish();
            });
        }
    }

    /** Sundays and Christmas; but a shop shown on Christmas day is open that day. */
    private function shut(Carbon $d): bool
    {
        return $d->isSunday() || ($d->format('m-d') === '12-25' && ! $d->isSameDay($this->now));
    }

    /** Has it happened by now, and not been written the last time? */
    private function due(Carbon $when): bool
    {
        return $when->lte($this->now) && (! $this->after || $when->gt($this->after));
    }

    /** Carrying on: what happened between the last time and today. */
    private function since(): void
    {
        $today = $this->now->copy()->startOfDay();
        $first = $this->after->copy()->startOfDay();
        // delivered as planned; a delivery that was late the last time stays late (it is part of the story), for ten days
        $open = fn () => DB::table('transactions')->where('business_id', $this->bid)->where('type', 'sell')->whereIn('shipping_status', ['ordered', 'packed', 'shipped']);
        $gone = $open()->where('delivery_date', '<', $today)->where(fn ($w) => $w->where('delivery_date', '>=', $first)->orWhere('delivery_date', '<', $today->copy()->subDays(10)))->pluck('id');
        DB::table('transactions')->whereIn('id', $gone)->update(['shipping_status' => 'delivered']);
        // a day begins with something to deliver, if anything is planned for the days after
        if ($first->lt($today) && ! $this->shut($today) && ! $open()->whereBetween('delivery_date', [$today, $today->copy()->endOfDay()])->exists()) {
            $next = $open()->whereBetween('delivery_date', [$today, $today->copy()->addDays(4)])->orderBy('delivery_date')->value('id');
            if ($next) {
                DB::table('transactions')->where('id', $next)->update(['delivery_date' => $today->copy()->setTime(16, 0)]);
            }
        }
        // tills left open an evening before: counted, nothing missing (those of the sellers on the day it goes on from are counted with that day)
        $sellers = $first->lt($today) ? array_values(array_intersect_key($this->people, ['sales1' => 1, 'sales2' => 1, 'manager' => 1])) : [];
        $left = DB::table('cash_registers')->where('business_id', $this->bid)->where('status', 'open')->where('created_at', '<', $today)->get(['id', 'user_id', 'created_at']);
        foreach ($left->reject(fn ($r) => in_array((int) $r->user_id, $sellers, true) && $r->created_at >= $first->toDateTimeString()) as $r) {
            $cash = max(0, (float) \App\Utils\CashCount::expected($r->id));
            $at = Carbon::parse($r->created_at)->setTime(18, 45)->addMinutes($r->id % 25);
            DB::table('cash_registers')->where('id', $r->id)->update(['status' => 'close', 'closed_at' => $at, 'closing_amount' => $cash, 'expected_cash' => $cash, 'cash_difference' => 0, 'count_mode' => 'blind', 'updated_at' => $at]);
        }
    }

    /** Carrying on: the rest of what was bought half paid, by the customers and by the shop, comes in its time. */
    private function settle(Carbon $d): void
    {
        $at = $d->copy()->setTime(9, 40);
        if (! $this->after || ! $this->due($at)) {
            return;
        }
        $rows = DB::table('transactions as t')->where('t.business_id', $this->bid)->whereIn('t.type', ['sell', 'purchase'])->whereIn('t.status', ['final', 'received'])->whereIn('t.payment_status', ['partial', 'due'])
            ->whereRaw("DATEDIFF(?, t.transaction_date) = IF(t.type = 'purchase', 24 + t.id % 8, IF(t.payment_status = 'due', 28 + t.id % 9, 7 + t.id % 27))", [$d->toDateString()])->whereRaw('t.id % 100 < 82')
            ->get(['t.id', 't.type', 't.contact_id', 't.created_by', 't.final_total', DB::raw('(SELECT COALESCE(SUM(IF(p.is_return = 1, -p.amount, p.amount)), 0) FROM transaction_payments p WHERE p.transaction_id = t.id) as paid')]);
        foreach ($rows as $r) {
            if (($left = round($r->final_total - $r->paid, 2)) > 0) {
                $sell = $r->type === 'sell';
                $this->money($r->id, $left, $sell ? $this->draw(['cash' => 60, 'custom_pay_1' => 40]) : 'bank_transfer', $at, $sell ? (int) $r->created_by : $this->people['manager'], (int) $r->contact_id, $sell ? 'credit' : 'debit');
                DB::table('transactions')->where('id', $r->id)->update(['payment_status' => 'paid']);
            }
        }
    }

    private function trend(Carbon $d, int $ago): float
    {
        $day = [1 => 0.8, 2 => 0.85, 3 => 0.95, 4 => 1.0, 5 => 1.15, 6 => 1.5][$d->dayOfWeekIso] ?? 0;
        $since = min(1.0, max(0, $d->diffInDays($this->now) / 200));
        $t = $day * (1 + $this->shape['growth'] * (1 - $since));
        if ($d->month === 12) {
            $t *= 1.15; // people furnish before the end of the year
        }
        if (! empty($this->shape['drop']) && $ago < 24) {
            $t *= $this->shape['drop'];
        }

        return $t;
    }

    /** What comes back every month whatever the day of the week: rent, bills, deliveries, breakages, the bank. */
    private function month(Carbon $d): void
    {
        $f = $this->shape['costs'];
        $at = fn ($h) => $d->copy()->setTime($h, mt_rand(0, 59));
        if ($d->day === 3) {
            $this->expense($at(10), 'rent', $f['rent'], 'bank_transfer');
        }
        if ($d->day === 12) {
            $this->expense($at(11), 'power', $f['power'] + mt_rand(-12, 15) * 1000, 'custom_pay_1');
        }
        if ($d->day === 15) {
            $this->expense($at(9), 'net', 35000, 'custom_pay_1');
        }
        if (in_array($d->day, [6, 20], true)) {
            $this->expense($at(15), 'ads', $f['ads'], 'custom_pay_1');
        }
        if ($d->isTuesday() || $d->isFriday()) {
            $this->expense($at(12), 'fuel', mt_rand(8, 18) * 1000, 'cash');
        }
        if (in_array($d->day, [5, 19], true) || $d->toDateString() === $this->shape['first_restock']) {
            $this->restock($d->copy()->setTime(9, 20));
        }
        if ($d->day === 27) {
            $this->breakage($at(17));
        }
        if ($d->isMonday()) {
            $this->toBank($d->copy()->setTime(10, 5));
        }
    }

    // ------------------------------------------------------------------ the day's sales

    private function day(Carbon $d, int $ago): void
    {
        $plan = $this->shape['plan'];
        $mean = $this->shape['rate'] * $this->trend($d, $ago);
        $n = $this->poisson($mean);
        $times = [];
        for ($i = 0; $i < $n; $i++) {
            $times[] = $d->copy()->setTime(8, 40)->addMinutes(mt_rand(0, 575));
        }
        if ($this->after) {
            $times = array_values(array_filter($times, fn ($t) => $this->due($t)));
            mt_srand(crc32($this->shape['key'].$this->after->toDateTimeString().$d->toDateString())); // the same hours each time, other customers
        }
        sort($times);
        $this->settle($d);
        $this->ripe($d);
        foreach ($times as $when) {
            if ($when->gt($this->now)) {
                break;
            }
            $this->sale($when, $ago);
        }
        // no morning goes by without a customer on the day it is shown
        for ($i = 0; $i < 6 && $this->after && $d->isSameDay($this->now) && $this->now->hour >= 10
            && ! DB::table('transactions')->where('business_id', $this->bid)->where('type', 'sell')->where('status', 'final')->where('transaction_date', '>=', $d)->exists(); $i++) {
            $this->sale(max($this->now->copy()->subMinutes(mt_rand(4, 25)), $this->after->copy()->addMinute()), $ago);
        }
        // made to order: a deposit now, the piece in two or three weeks
        if ($d->isWednesday() && mt_rand(1, 100) <= 75) {
            $this->order($d->copy()->setTime(11, mt_rand(0, 59)));
        }
        foreach ($plan as $e) {
            if ($e['ago'] === $ago && $this->due($d->copy()->setTime($e['h'] ?? 14, 10))) {
                $this->{$e['do']}($d->copy()->setTime($e['h'] ?? 14, 10), $e);
            }
        }
    }

    private function sale(Carbon $when, int $ago): void
    {
        $who = $this->draw(['sales1' => 55, 'sales2' => 35, 'manager' => 10]);
        $weights = [];
        foreach ($this->p as $code => $p) {
            $w = $p['w'];
            foreach ($this->shape['quiet'] as [$c, $from]) {
                if ($c === $code && $when->toDateString() >= $from) {
                    $w = 0; // this piece no longer pleases here
                }
            }
            if ($p['stocked'] && $w > 0) {
                $weights[$code] = $w;
            }
        }
        $main = $this->draw($weights);
        $want = [$main => in_array($main, ['CHAISE'], true) ? mt_rand(2, 6) : (in_array($main, ['CHEVET', 'RIDEAU', 'MAT-090'], true) ? mt_rand(1, 3) : 1)];
        foreach (self::WITH[$main] ?? [] as [$other, $chance, $many]) {
            if (mt_rand(1, 100) <= $chance) {
                $want[$other] = $many;
            }
        }
        if (mt_rand(1, 100) <= 14) {
            $want[$this->draw($weights)] = 1;
        }
        $heavy = ! empty($this->shape['heavy_discounts']) && $who === 'sales2' && $ago < 35 && mt_rand(1, 100) <= 45;
        $pct = $heavy ? mt_rand(18, 26) : (mt_rand(1, 100) <= 22 ? mt_rand(2, 6) : 0);
        $this->sell($when, $who, $want, ['pct' => $pct]);
    }

    /**
     * One invoice. $o: pct (discount on each line), contact, pay (null: drawn), deliver (null: drawn), unit [code => price], note, order.
     * A piece that is finished is left out; an invoice with nothing left is a sale lost.
     */
    private function sell(Carbon $when, string $who, array $want, array $o = []): ?int
    {
        $lines = [];
        $before = 0;
        foreach ($want as $code => $qty) {
            $p = $this->p[$code] ?? null;
            if (! $p) {
                continue;
            }
            if ($p['stocked'] && $this->left($code) < $qty) {
                $qty = $code === array_key_first($want) ? $this->left($code) : 0;
                if ($qty <= 0) {
                    if ($code === array_key_first($want)) {
                        $this->n['lost']++;

                        return null;
                    }

                    continue;
                }
            }
            $full = $o['unit'][$code] ?? $p['price'];
            $unit = round($full * (100 - ($o['pct'] ?? 0)) / 100);
            $lines[] = [$code, $qty, $full, $unit, $o['pct'] ?? 0];
            $before += $unit * $qty;
        }
        if (! $lines) {
            return null;
        }
        $deliver = $o['deliver'] ?? ($before >= 150000 && mt_rand(1, 100) <= 48);
        $ship = $deliver ? [5000, 10000, 15000][mt_rand(0, 2)] : 0;
        $contact = $o['contact'] ?? ($before >= 150000 || $deliver || mt_rand(1, 100) <= 18 ? $this->customer($when) : $this->walkin);
        $total = $before + $ship;
        $by = $this->people[$who] ?: $this->owner;
        $date = $deliver ? ($o['delivery'] ?? $this->workday($when->copy()->addDays(mt_rand(1, 3))->setTime(mt_rand(9, 16), 0))) : null;
        $row = ['business_id' => $this->bid, 'location_id' => $this->loc, 'type' => 'sell', 'status' => 'final', 'contact_id' => $contact, 'invoice_no' => $this->invoiceNo(), 'transaction_date' => $when,
            'total_before_tax' => $before, 'final_total' => $total, 'shipping_charges' => $ship, 'discount_type' => 'percentage', 'discount_amount' => 0, 'exchange_rate' => 1, 'is_direct_sale' => 1,
            'additional_notes' => $o['note'] ?? null, 'created_by' => $by, 'created_at' => $when, 'updated_at' => $when, 'payment_status' => 'due',
            'sales_order_ids' => isset($o['order']) ? json_encode([(string) $o['order']]) : null];
        if ($deliver) {
            $done = $date->lt($this->now) && empty($o['late']);
            $row += ['shipping_address' => $this->q[array_rand($this->q)], 'shipping_status' => $done ? 'delivered' : 'ordered', 'delivery_date' => $date, 'delivery_person' => $this->people['delivery'] ?: null,
                'delivered_to' => $done ? (string) DB::table('contacts')->where('id', $contact)->value('name') : null];
        }
        $t = DB::table('transactions')->insertGetId($row);
        foreach ($lines as $i => [$code, $qty, $full, $unit, $pct]) {
            $p = $this->p[$code];
            $l = DB::table('transaction_sell_lines')->insertGetId(['transaction_id' => $t, 'product_id' => $p['id'], 'variation_id' => $p['vid'], 'location_id' => $this->loc, 'quantity' => $qty,
                'unit_price_before_discount' => $full, 'unit_price' => $unit, 'line_discount_type' => 'percentage', 'line_discount_amount' => $pct, 'unit_price_inc_tax' => $unit, 'item_tax' => 0,
                'so_line_id' => $o['order_lines'][$i] ?? null, 'created_at' => $when, 'updated_at' => $when]);
            if ($p['stocked']) {
                $this->take($code, $qty, ['sell_line_id' => $l], $when);
            }
        }
        $this->n['sales']++;
        $this->pay($t, $when, $total, $contact, $by, $o);

        return $t;
    }

    /** How the customer pays: at once, half now and the rest in the weeks after, or a firm at the end of the month. */
    private function pay(int $t, Carbon $when, float $total, int $contact, int $by, array $o): void
    {
        $left = $total - ($o['deposit'] ?? 0);
        $plan = $o['pay'] ?? ($contact !== $this->walkin && $total >= 150000 && mt_rand(1, 100) <= 17 ? 'half' : 'all');
        $method = $total > 500000 ? $this->draw(['bank_transfer' => 35, 'cash' => 35, 'custom_pay_1' => 30]) : $this->draw(['cash' => 53, 'custom_pay_1' => 35, 'bank_transfer' => 7, 'card' => 5]);
        $paid = $o['deposit'] ?? 0;
        $give = function (float $amount, Carbon $on, string $m) use ($t, $contact, $by, &$paid) {
            if ($amount > 0 && $on->lte($this->now)) {
                $this->money($t, $amount, $m, $on, $by, $contact, 'credit');
                $paid += $amount;
            }
        };
        if ($plan === 'all') {
            $give($left, $when, $method);
        } elseif ($plan === 'firm') {
            $give($left, $this->workday($when->copy()->addDays(mt_rand(26, 38))->setTime(11, 15)), 'bank_transfer');
        } elseif ($plan === 'half') {
            $first = round($left * mt_rand(40, 65) / 100, -3);
            $give($first, $when, $method);
            if (mt_rand(1, 100) <= 82) {
                $give($left - $first, $this->workday($when->copy()->addDays(mt_rand(7, 34))->setTime(mt_rand(9, 17), 20)), $this->draw(['cash' => 60, 'custom_pay_1' => 40]));
            }
        }
        DB::table('transactions')->where('id', $t)->update(['payment_status' => $paid >= $total - 0.5 ? 'paid' : ($paid > 0 ? 'partial' : 'due')]);
    }

    /** A piece made to order: the order, its deposit, and (once it is ready) its invoice, which uses the deposit. */
    private function order(Carbon $when): void
    {
        if (! $this->due($when)) {
            return;
        }
        $code = ['SOFA-ANGLE', 'ARMOIRE-4', 'TAB-8', 'LIT-180', 'BUR-DIR'][mt_rand(0, 4)];
        $p = $this->p[$code] ?? null;
        if (! $p) {
            return;
        }
        $contact = $this->customer($when);
        $total = round($p['price'] * mt_rand(100, 112) / 100, -3);
        $by = $this->people['sales1'];
        $ready = $this->workday($when->copy()->addDays(mt_rand(12, 20))->setTime(15, 0));
        $o = DB::table('transactions')->insertGetId(['business_id' => $this->bid, 'location_id' => $this->loc, 'type' => 'sales_order', 'status' => 'ordered', 'contact_id' => $contact,
            'invoice_no' => $when->format('Y').'/'.str_pad((string) $this->ref('sales_order'), 4, '0', STR_PAD_LEFT), 'transaction_date' => $when, 'total_before_tax' => $total, 'final_total' => $total,
            'discount_type' => 'percentage', 'discount_amount' => 0, 'exchange_rate' => 1, 'is_direct_sale' => 1, 'delivery_date' => $ready, 'shipping_status' => 'ordered', 'shipping_address' => $this->q[array_rand($this->q)],
            'created_by' => $by, 'created_at' => $when, 'updated_at' => $when]);
        DB::table('transaction_sell_lines')->insert(['transaction_id' => $o, 'product_id' => $p['id'], 'variation_id' => $p['vid'], 'location_id' => $this->loc, 'quantity' => 1,
            'unit_price_before_discount' => $total, 'unit_price' => $total, 'unit_price_inc_tax' => $total, 'item_tax' => 0, 'created_at' => $when, 'updated_at' => $when]);
        $deposit = round($total * mt_rand(30, 50) / 100, -3);
        $this->money(null, $deposit, $this->draw(['cash' => 55, 'custom_pay_1' => 45]), $when, $by, $contact, 'credit', ['is_advance' => 1, 'payment_type' => 'credit', 'sales_order_id' => $o]);
        DB::table('contacts')->where('id', $contact)->increment('balance', $deposit);
        $this->n['orders']++;
    }

    /** The orders ready that day: each gets its invoice, which uses the deposit. */
    private function ripe(Carbon $d): void
    {
        $codes = array_column(array_map(fn ($c, $p) => [$p['vid'], $c], array_keys($this->p), $this->p), 1, 0);
        $orders = DB::table('transactions')->where('business_id', $this->bid)->where('type', 'sales_order')->where('status', 'ordered')->whereDate('delivery_date', $d->toDateString())->get(['id', 'contact_id', 'final_total', 'delivery_date']);
        foreach ($orders as $o) {
            $line = DB::table('transaction_sell_lines')->where('transaction_id', $o->id)->first(['id', 'variation_id']);
            $code = $codes[$line->variation_id] ?? null;
            $ready = Carbon::parse($o->delivery_date);
            if (! $code || $ready->gt($this->now)) {
                continue;
            }
            if ($this->left($code) < 1) {
                DB::table('transactions')->where('id', $o->id)->update(['delivery_date' => $this->workday($ready->copy()->addDays(6))]); // the workshop is late: the customer was given another day
                continue;
            }
            $deposit = (float) DB::table('transaction_payments')->where('sales_order_id', $o->id)->where('is_advance', 1)->sum('amount');
            $t = $this->sell($ready, 'sales1', [$code => 1], ['unit' => [$code => (float) $o->final_total], 'contact' => $o->contact_id, 'order' => $o->id, 'order_lines' => [$line->id], 'deposit' => $deposit, 'pay' => 'all',
                'deliver' => true, 'pct' => 0, 'delivery' => $ready->copy()->addHours(20)]);
            if ($t) {
                $this->money($t, $deposit, 'advance', $ready, $this->people['sales1'], $o->contact_id, null, ['card_type' => 'credit', 'sales_order_id' => $o->id]);
                DB::table('contacts')->where('id', $o->contact_id)->decrement('balance', $deposit);
                DB::table('transactions')->where('id', $o->id)->update(['status' => 'completed']);
                DB::table('transaction_sell_lines')->where('id', $line->id)->update(['so_quantity_invoiced' => 1]);
            }
        }
    }

    // ------------------------------------------------------------------ what was prepared for the demonstration

    /** A sale made on purpose: lines, price, who, how it is paid. */
    private function planSale(Carbon $when, array $e): void
    {
        $want = $e['lines'];
        foreach ($want as $code => $q) {
            if ($q === 'all but') {
                $want[$code] = max(0, (int) $this->left($code) - $e['keep']);
            }
        }
        $want = array_filter($want);
        if ($want) {
            $firm = ! empty($e['firm']) ? $this->firm($when) : null;
            $this->sell($when, $e['who'] ?? 'manager', $want, array_filter(['unit' => $e['unit'] ?? null, 'contact' => $firm, 'pay' => $e['pay'] ?? null, 'note' => $e['note'] ?? null], fn ($v) => $v !== null)
                + ['pct' => $e['pct'] ?? 0, 'deliver' => $e['deliver'] ?? false, 'late' => $e['late'] ?? false] + (isset($e['in']) ? ['delivery' => $this->workday($when->copy()->addDays($e['in'])->setTime(10, 0))] : []));
        }
    }

    /** An invoice deleted after the customer left: only its trace remains. */
    private function planVoid(Carbon $when, array $e): void
    {
        $p = $this->p[$e['code']];
        $by = $this->people[$e['who']];
        $no = $this->invoiceNo();
        $id = (int) DB::table('transactions')->max('id') + 1;
        DB::table('transactions')->insert(['id' => $id, 'business_id' => $this->bid, 'location_id' => $this->loc, 'type' => 'sell', 'status' => 'draft', 'transaction_date' => $when, 'created_by' => $by, 'created_at' => $when, 'updated_at' => $when]);
        DB::table('transactions')->where('id', $id)->delete();
        DB::table('activity_log')->insert(['log_name' => 'default', 'description' => 'sell_deleted', 'subject_id' => $id, 'subject_type' => \App\Transaction::class, 'business_id' => $this->bid, 'causer_id' => $by, 'causer_type' => \App\User::class,
            'properties' => json_encode(['id' => $id, 'invoice_no' => $no, 'attributes' => ['type' => 'sell', 'status' => 'final', 'payment_status' => 'paid', 'final_total' => number_format($p['price'], 4, '.', '')],
                'doc' => ['id' => $id, 'type' => 'sell', 'no' => $no, 'date' => $when->format('Y-m-d H:i'), 'status' => 'final', 'total' => $p['price'], 'by_id' => $by, 'recorded' => $when->format('Y-m-d H:i'), 'items_n' => 1,
                    'items' => [['v' => $p['vid'], 'name' => (string) DB::table('products')->where('id', $p['id'])->value('name'), 'sku' => (string) DB::table('variations')->where('id', $p['vid'])->value('sub_sku'), 'qty' => 1, 'price' => $p['price']]],
                    'payments' => [['amount' => $p['price'], 'method' => 'cash', 'on' => $when->format('Y-m-d H:i')]]], 'level' => 3], JSON_UNESCAPED_UNICODE),
            'created_at' => $when->copy()->addMinutes(26), 'updated_at' => $when->copy()->addMinutes(26)]);
    }

    // ------------------------------------------------------------------ the tills

    private function open(Carbon $d): void
    {
        $this->tills = [];
        $on = $this->after ? DB::table('cash_registers')->where('business_id', $this->bid)->whereBetween('created_at', [$d->copy()->startOfDay(), $d->copy()->endOfDay()])->orderBy('id')->get(['id', 'user_id', 'status', 'created_at'])->keyBy('user_id') : collect();
        foreach (['sales1', 'sales2', 'manager'] as $u) {
            if ($r = $on[$this->people[$u]] ?? null) {
                if ($r->status === 'open') { // opened that morning: it goes on
                    $this->tills[$u] = ['id' => $r->id, 'cash' => (float) \App\Utils\CashCount::expected($r->id), 'at' => Carbon::parse($r->created_at)];
                }

                continue;
            }
            $this->tills[$u] = ['id' => null, 'cash' => 50000.0, 'at' => $d->copy()->setTime(8, mt_rand(2, 30))];
        }
    }

    private function till(int $by, Carbon $when): ?string
    {
        $u = array_search($by, $this->people, true);
        if ($u === false || ! isset($this->tills[$u]) || $this->tills[$u]['at']->toDateString() !== $when->toDateString()) {
            return null;
        }
        $x = &$this->tills[$u];
        if ($x['id'] === null) {
            $x['id'] = DB::table('cash_registers')->insertGetId(['business_id' => $this->bid, 'location_id' => $this->loc, 'user_id' => $by, 'status' => 'open', 'created_at' => $x['at'], 'updated_at' => $x['at']]);
            DB::table('cash_register_transactions')->insert(['cash_register_id' => $x['id'], 'amount' => 50000, 'pay_method' => 'cash', 'type' => 'credit', 'transaction_type' => 'initial', 'created_at' => $x['at'], 'updated_at' => $x['at']]);
        }

        return $u;
    }

    private function close(Carbon $d, int $ago): void
    {
        $at = $d->copy()->setTime(18, 45);
        foreach ($this->tills as $u => $x) {
            if ($x['id'] === null || $at->gt($this->now)) {
                continue; // not used today, or the day is not over
            }
            $diff = 0;
            foreach ($this->shape['shorts'] as [$who, $when, $amount]) {
                if ($who === $u && $when === $ago) {
                    $diff = -$amount;
                }
            }
            if (! $diff && mt_rand(1, 100) <= 4) {
                $diff = [-500, 500, -200][mt_rand(0, 2)];
            }
            $when = $at->copy()->addMinutes(mt_rand(0, 25));
            DB::table('cash_registers')->where('id', $x['id'])->update(['status' => 'close', 'closed_at' => $when, 'closing_amount' => $x['cash'] + $diff, 'expected_cash' => $x['cash'], 'cash_difference' => $diff, 'count_mode' => 'blind',
                'updated_at' => $when]);
        }
    }

    // ------------------------------------------------------------------ money

    private function money(?int $t, float $amount, string $method, Carbon $when, int $by, ?int $contact, ?string $side, array $more = []): int
    {
        $sell = $side === 'credit' || $method === 'advance';
        $kind = $sell ? 'sell_payment' : ($more['kind'] ?? 'purchase_payment');
        unset($more['kind']);
        $prefix = ['sell_payment' => 'SP', 'purchase_payment' => 'PP', 'expense_payment' => 'PP'][$kind];
        $id = DB::table('transaction_payments')->insertGetId($more + ['transaction_id' => $t, 'business_id' => $this->bid, 'amount' => $amount, 'method' => $method, 'paid_on' => $when, 'created_by' => $by,
            'payment_for' => $contact, 'payment_ref_no' => $prefix.$when->format('Y').'/'.str_pad((string) $this->ref($kind === 'sell_payment' ? 'sell_payment' : 'purchase_payment'), 4, '0', STR_PAD_LEFT),
            'account_id' => $method === 'advance' ? null : $this->account($method), 'created_at' => $when, 'updated_at' => $when]);
        if ($method === 'advance') {
            return $id;
        }
        DB::table('account_transactions')->insert(['account_id' => $this->account($method), 'type' => $side, 'amount' => $amount, 'operation_date' => $when, 'created_by' => $by, 'transaction_id' => $t, 'transaction_payment_id' => $id,
            'created_at' => $when, 'updated_at' => $when]);
        if ($sell && ($u = $this->till($by, $when)) !== null) {
            DB::table('cash_register_transactions')->insert(['cash_register_id' => $this->tills[$u]['id'], 'amount' => $amount, 'pay_method' => $method, 'type' => 'credit', 'transaction_type' => 'sell', 'transaction_id' => $t,
                'created_at' => $when, 'updated_at' => $when]);
            if ($method === 'cash') {
                $this->tills[$u]['cash'] += $amount;
            }
        }

        return $id;
    }

    private function account(string $method): int
    {
        return $this->acc[['bank_transfer' => 'bank', 'cheque' => 'bank', 'custom_pay_1' => 'momo', 'card' => 'bank'][$method] ?? 'cash'];
    }

    private function expense(Carbon $when, string $what, float $amount, string $method): void
    {
        if (! $this->due($when)) {
            return;
        }
        $by = $this->people['manager'];
        $t = DB::table('transactions')->insertGetId(['business_id' => $this->bid, 'location_id' => $this->loc, 'type' => 'expense', 'status' => 'final', 'payment_status' => 'paid', 'expense_category_id' => $this->exp[$what],
            'ref_no' => 'EP'.$when->format('Y').'/'.str_pad((string) $this->ref('expense'), 4, '0', STR_PAD_LEFT), 'transaction_date' => $when, 'total_before_tax' => $amount, 'final_total' => $amount, 'created_by' => $by,
            'created_at' => $when, 'updated_at' => $when]);
        $this->money($t, $amount, $method, $when, $by, null, 'debit', ['kind' => 'expense_payment']);
        $this->n['expenses']++;
    }

    /** Monday: the week's cash goes to the bank, and what customers sent by phone too. */
    private function toBank(Carbon $when): void
    {
        if (! $this->due($when)) {
            return;
        }
        foreach (['cash' => 250000, 'momo' => 150000] as $from => $keep) {
            $has = (float) DB::table('account_transactions')->where('account_id', $this->acc[$from])->whereNull('deleted_at')->where('operation_date', '<=', $when)->selectRaw("SUM(IF(type = 'credit', amount, -amount)) s")->value('s');
            $amount = floor(($has - $keep) / 10000) * 10000;
            if ($amount < 50000) {
                continue;
            }
            $row = ['sub_type' => 'fund_transfer', 'amount' => $amount, 'operation_date' => $when, 'created_by' => $this->people['manager'], 'created_at' => $when, 'updated_at' => $when];
            $a = DB::table('account_transactions')->insertGetId($row + ['account_id' => $this->acc[$from], 'type' => 'debit']);
            $b = DB::table('account_transactions')->insertGetId($row + ['account_id' => $this->acc['bank'], 'type' => 'credit', 'transfer_transaction_id' => $a]);
            DB::table('account_transactions')->where('id', $a)->update(['transfer_transaction_id' => $b]);
        }
    }

    // ------------------------------------------------------------------ goods

    /** Twice a month: what is running low comes back, from each supplier; half paid at once, the rest within the month. */
    private function restock(Carbon $when): void
    {
        if (! $this->due($when)) {
            return;
        }
        $by = [];
        foreach ($this->p as $code => $p) {
            if (! $p['stocked']) {
                continue;
            }
            foreach ($this->shape['no_restock'] as [$c, $from]) {
                if ($c === $code && $when->toDateString() >= $from) {
                    continue 2;
                }
            }
            $monthly = $p['w'] * $this->shape['rate'] * 26 / max(1, array_sum(array_column($this->p, 'w'))) * ($code === 'CHAISE' ? 7 : 1.25);
            if ($this->left($code) <= max($p['alert'], $monthly * 0.7)) {
                $q = max(2, (int) ceil($monthly * 1.5 - $this->left($code) + $p['alert']));
                $by[$p['supplier']][] = [$code, $code === 'CHAISE' ? (int) (ceil($q / 6) * 6) : $q];
            }
        }
        $this->buy($by, $when);
    }

    /** A delivery decided for the story. */
    private function planBuy(Carbon $when, array $e): void
    {
        $by = [];
        foreach ($e['lines'] as $code => $q) {
            $by[$this->p[$code]['supplier']][] = [$code, $q];
        }
        $this->buy($by, $when);
    }

    /** @param array<int, list<array{0: string, 1: int}>> $by what each supplier delivers: half paid at once, the rest within the month */
    private function buy(array $by, Carbon $when): void
    {
        foreach ($by as $supplier => $items) {
            $total = array_sum(array_map(fn ($i) => $i[1] * $this->p[$i[0]]['cost'], $items));
            $t = DB::table('transactions')->insertGetId(['business_id' => $this->bid, 'location_id' => $this->loc, 'type' => 'purchase', 'status' => 'received', 'payment_status' => 'due', 'contact_id' => $supplier,
                'ref_no' => 'PO'.$when->format('Y').'/'.str_pad((string) $this->ref('purchase'), 4, '0', STR_PAD_LEFT), 'transaction_date' => $when, 'total_before_tax' => $total, 'final_total' => $total, 'exchange_rate' => 1,
                'pay_term_number' => 30, 'pay_term_type' => 'days', 'created_by' => $this->people['store'], 'created_at' => $when, 'updated_at' => $when]);
            foreach ($items as [$code, $q]) {
                $c = $this->p[$code]['cost'];
                $l = DB::table('purchase_lines')->insertGetId(['transaction_id' => $t, 'product_id' => $this->p[$code]['id'], 'variation_id' => $this->p[$code]['vid'], 'quantity' => $q, 'pp_without_discount' => $c, 'purchase_price' => $c,
                    'purchase_price_inc_tax' => $c, 'item_tax' => 0, 'created_at' => $when, 'updated_at' => $when]);
                $this->p[$code]['lots'][] = [$l, (float) $q, (float) $c];
            }
            $half = round($total / 2, -3);
            $this->money($t, $half, 'bank_transfer', $when->copy()->addHours(2), $this->people['manager'], $supplier, 'debit');
            $later = $this->workday($when->copy()->addDays(mt_rand(24, 33))->setTime(10, 40));
            $paid = $later->lte($this->now);
            if ($paid) {
                $this->money($t, $total - $half, 'bank_transfer', $later, $this->people['manager'], $supplier, 'debit');
            }
            DB::table('transactions')->where('id', $t)->update(['payment_status' => $paid ? 'paid' : 'partial']);
            $this->n['purchases']++;
        }
    }

    private function breakage(Carbon $when): void
    {
        $code = ['CHAISE', 'MIROIR', 'LAMPE', 'CHEVET', 'TAB-BASSE'][mt_rand(0, 4)];
        if (! $this->due($when) || $this->left($code) < 3 || $when->isSunday()) {
            return;
        }
        $p = $this->p[$code];
        $t = DB::table('transactions')->insertGetId(['business_id' => $this->bid, 'location_id' => $this->loc, 'type' => 'stock_adjustment', 'status' => 'received', 'adjustment_type' => 'normal',
            'ref_no' => 'SA'.$when->format('Y').'/'.str_pad((string) $this->ref('stock_adjustment'), 4, '0', STR_PAD_LEFT), 'transaction_date' => $when, 'final_total' => $p['cost'], 'total_amount_recovered' => 0,
            'additional_notes' => $this->shape['broken'], 'created_by' => $this->people['store'], 'created_at' => $when, 'updated_at' => $when]);
        $l = DB::table('stock_adjustment_lines')->insertGetId(['transaction_id' => $t, 'product_id' => $p['id'], 'variation_id' => $p['vid'], 'quantity' => 1, 'unit_price' => $p['cost'], 'created_at' => $when, 'updated_at' => $when]);
        $this->take($code, 1, ['stock_adjustment_line_id' => $l], $when);
    }

    private function left(string $code): float
    {
        return isset($this->p[$code]) ? array_sum(array_column($this->p[$code]['lots'], 1)) : 0.0;
    }

    /** The oldest pieces go first; each is tied to the delivery it came in. */
    private function take(string $code, float $qty, array $to, Carbon $when): void
    {
        $col = isset($to['sell_line_id']) ? 'quantity_sold' : 'quantity_adjusted';
        foreach ($this->p[$code]['lots'] as &$lot) {
            if ($qty <= 0) {
                break;
            }
            $q = min($qty, $lot[1]);
            if ($q <= 0) {
                continue;
            }
            $lot[1] -= $q;
            $qty -= $q;
            DB::table('transaction_sell_lines_purchase_lines')->insert($to + ['purchase_line_id' => $lot[0], 'quantity' => $q, 'created_at' => $when, 'updated_at' => $when]);
            DB::table('purchase_lines')->where('id', $lot[0])->increment($col, $q);
        }
        unset($lot);
        $this->p[$code]['lots'] = array_values(array_filter($this->p[$code]['lots'], fn ($l) => $l[1] > 0));
    }

    // ------------------------------------------------------------------ people and numbers

    private function customer(Carbon $when): int
    {
        if (count($this->contacts) > 12 && mt_rand(1, 100) <= min(75, count($this->contacts))) {
            return $this->contacts[array_rand($this->contacts)];
        }
        $first = self::FIRST[mt_rand(0, count(self::FIRST) - 1)];
        $last = self::LAST[mt_rand(0, count(self::LAST) - 1)];
        $id = $this->contact($last.' '.$first, $when, ['first_name' => $first, 'last_name' => $last]);
        $this->contacts[] = $id;

        return $id;
    }

    private function firm(Carbon $when): int
    {
        $name = self::FIRMS[$this->shape['firm']];

        return (int) (DB::table('contacts')->where('business_id', $this->bid)->where('name', $name)->value('id') ?: $this->contact($name, $when, ['supplier_business_name' => $name, 'pay_term_number' => 30, 'pay_term_type' => 'days']));
    }

    /** Invented customers carry a number no operator gives (600 00 ...). */
    private function contact(string $name, Carbon $when, array $more): int
    {
        $n = $this->ref('contacts');

        return DB::table('contacts')->insertGetId($more + ['business_id' => $this->bid, 'type' => 'customer', 'name' => $name, 'contact_id' => 'CO'.str_pad((string) $n, 4, '0', STR_PAD_LEFT), 'contact_status' => 'active',
            'mobile' => '6000'.str_pad((string) ($this->shape['phones'] + $n), 5, '0', STR_PAD_LEFT), 'city' => $this->shape['city'], 'created_by' => $this->people['sales1'], 'created_at' => $when, 'updated_at' => $when]);
    }

    private function invoiceNo(): string
    {
        $no = $this->scheme['prefix'].str_pad((string) ($this->scheme['start'] + $this->inv), $this->scheme['digits'], '0', STR_PAD_LEFT);
        $this->inv++;

        return $no;
    }

    private function ref(string $type): int
    {
        return $this->refs[$type] = ($this->refs[$type] ?? 0) + 1;
    }

    /** The shelves and the numbering, as the history leaves them. */
    private function finish(): void
    {
        DB::table('invoice_schemes')->where('id', $this->scheme['id'])->update(['invoice_count' => $this->inv]);
        foreach ($this->refs as $type => $n) {
            DB::table('reference_counts')->updateOrInsert(['business_id' => $this->bid, 'ref_type' => $type], ['ref_count' => $n, 'updated_at' => now()]);
        }
        foreach ($this->p as $code => $p) {
            if ($p['stocked']) {
                $x = DB::table('variation_location_details')->where('variation_id', $p['vid'])->where('location_id', $this->loc);
                $this->after ? $x->increment('qty_available', $this->left($code) - $this->had[$code]) : $x->update(['qty_available' => $this->left($code)]);
                $this->had[$code] = $this->left($code);
            }
        }
    }

    private function workday(Carbon $d): Carbon
    {
        return $this->shut($d) ? $d->addDay() : $d;
    }

    private function draw(array $weights)
    {
        $r = mt_rand(1, max(1, (int) array_sum($weights) * 100)) / 100;
        foreach ($weights as $k => $w) {
            $r -= $w;
            if ($r <= 0) {
                return $k;
            }
        }

        return array_key_last($weights);
    }

    private function poisson(float $l): int
    {
        $x = exp(-$l);
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= mt_rand(1, 1000000) / 1000000;
        } while ($p > $x);

        return $k - 1;
    }
}
