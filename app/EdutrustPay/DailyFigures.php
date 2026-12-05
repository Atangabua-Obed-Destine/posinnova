<?php

namespace App\EdutrustPay;

use Carbon\Carbon;
use EdutrustPay\Contract\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contract 1.10: the month day by day, for the console's "Day by day" page.
 * Every count is the monthly one (HealthFigures) cut at midnight, on the day
 * each thing happened, so a finished month's days add up to its month exactly:
 *
 *   money     received and paid out that day, all tills and accounts together:
 *             each posted journal entry's net effect on the treasury accounts
 *             (class 5), so moving cash from a till to the bank is neither;
 *             opening balances (money there before the books began) are left out
 *   patients  outpatients (finished consultations), admissions, deliveries,
 *             deaths (each person once, on the first record of the death),
 *             maternal deaths, emergencies, referrals out, and the notifiable
 *             diseases on the day each 28-day episode began
 *   stock     the essential drugs (a minimum is kept) with none left at the
 *             day's close: today's stock less every movement after that day
 *
 * Only days that have ended in the business's own time are given: a day still
 * running would read as a quiet day. Counts only; nobody is named.
 */
class DailyFigures
{
    private string $d1;

    private string $d2;

    /** The last day given: the month's end, or yesterday (business time) if earlier; '' = none yet. */
    private string $last;

    public function __construct(private int $b, string $period, ?Carbon $now = null)
    {
        $m = Carbon::createFromFormat('!Y-m', $period);
        $this->d1 = $m->toDateString();
        $this->d2 = $m->copy()->endOfMonth()->toDateString();
        $yesterday = ($now ?? now(self::timezone($b)))->copy()->subDay()->toDateString();
        $this->last = min($this->d2, $yesterday);
        if ($this->last < $this->d1) {
            $this->last = '';
        }
    }

    /** The parts a business sends: a clinic or hospital all three, a pharmacy money and stock, others none. */
    public static function parts(int $b): array
    {
        return match (HealthFigures::type($b)) {
            'clinic' => ['money', 'patients', 'stock'],
            'pharmacy' => ['money', 'stock'],
            default => [],
        };
    }

    public static function timezone(int $b): string
    {
        $tz = (string) DB::table('business')->where('id', $b)->value('time_zone');

        return $tz !== '' && in_array($tz, timezone_identifiers_list(), true) ? $tz : (string) config('app.timezone');
    }

    /** @return list<string> the ended days of the month, in order */
    public function dates(): array
    {
        if ($this->last === '') {
            return [];
        }
        $out = [];
        for ($d = Carbon::parse($this->d1); $d->toDateString() <= $this->last; $d->addDay()) {
            $out[] = $d->toDateString();
        }

        return $out;
    }

    /** @return list<array<string, mixed>> one row per ended day, with the parts asked for */
    public function days(array $parts): array
    {
        $dates = $this->dates();
        if (! $dates) {
            return [];
        }
        $money = in_array('money', $parts, true) ? $this->money() : null;
        $patients = in_array('patients', $parts, true) ? $this->patients() : null;
        $stock = in_array('stock', $parts, true) ? $this->outOfStock($dates) : null;

        $rows = [];
        foreach ($dates as $date) {
            $row = ['date' => $date];
            if ($money !== null) {
                $row['money_in'] = Money::fromNumeric(LedgerSummary::dec($money[$date]['in'] ?? 0));
                $row['money_out'] = Money::fromNumeric(LedgerSummary::dec($money[$date]['out'] ?? 0));
            }
            if ($patients !== null) {
                foreach (['outpatients', 'admissions', 'deliveries', 'deaths', 'maternal_deaths', 'emergencies', 'referrals_out'] as $k) {
                    $row[$k] = (int) ($patients[$k][$date] ?? 0);
                }
                $row['notifiable'] = array_map(fn ($d, $c) => ['disease' => $d, 'cases' => $c], array_keys($patients['notifiable'][$date] ?? []), array_values($patients['notifiable'][$date] ?? []));
            }
            if ($stock !== null) {
                $row['out_of_stock'] = $stock[$date] ?? [];
            }
            $rows[] = $row;
        }

        return $rows;
    }

    /** The essential drugs with none left at the close of one day (a closed month's pharmacy.out_of_stock). */
    public function outOfStockAt(string $date): array
    {
        return $this->outOfStock([$date])[$date] ?? [];
    }

    private function from(): string
    {
        return $this->d1.' 00:00:00';
    }

    private function to(): string
    {
        return $this->last.' 23:59:59';
    }

    // ------------------------------------------------------------------ money

    /** @return array<string, array{in: float, out: float}> by day */
    private function money(): array
    {
        $rows = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.business_id', $this->b)->where('l.business_id', $this->b)
            ->where('e.is_posted', 1)->whereNull('e.deleted_at')
            ->where('a.class_number', LedgerSummary::CLASS_TREASURY)
            ->whereBetween('e.entry_date', [$this->d1, $this->last])
            // an opening balance records money already there when the books began, not money received that day
            ->where(fn ($q) => $q->whereNull('e.journal_type')->orWhere('e.journal_type', '!=', 'opening'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('account_transactions as at')
                ->where('e.reference_type', 'account_transaction')->whereColumn('at.id', 'e.reference_id')->where('at.sub_type', 'opening_balance'))
            ->groupBy('e.id', 'e.entry_date')
            ->selectRaw('DATE(e.entry_date) as d, SUM(l.debit) - SUM(l.credit) as net')
            ->get();
        $out = [];
        foreach ($rows as $r) {
            $net = round((float) $r->net, 2);
            $out[$r->d] ??= ['in' => 0.0, 'out' => 0.0];
            if ($net > 0) {
                $out[$r->d]['in'] += $net;
            } elseif ($net < 0) {
                $out[$r->d]['out'] -= $net;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ patients

    /** @return array<string, array> count name => [day => n]; 'notifiable' => [day => [disease => n]] */
    private function patients(): array
    {
        $b = $this->b;
        $byDay = fn ($q, string $col) => $q->selectRaw("DATE($col) as d, COUNT(*) as n")->groupBy('d')->pluck('n', 'd')->map(fn ($n) => (int) $n)->all();

        $out = [];
        $out['outpatients'] = $byDay(DB::table('consultations')->where('business_id', $b)->whereNull('deleted_at')->where('status', 'final')
            ->whereBetween(DB::raw('COALESCE(consulted_at, created_at)'), [$this->from(), $this->to()]), 'COALESCE(consulted_at, created_at)');

        $adm = DB::table('admissions')->where('business_id', $b)->whereNull('deleted_at');
        $out['admissions'] = $byDay((clone $adm)->whereBetween('admission_date', [$this->from(), $this->to()]), 'admission_date');

        $out['deliveries'] = Schema::hasTable('delivery_records') ? $byDay(DB::table('delivery_records')->where('business_id', $b)->whereNull('deleted_at')
            ->whereBetween('delivery_date', [$this->from(), $this->to()]), 'delivery_date') : [];

        $out['emergencies'] = $byDay(DB::table('visits')->where('business_id', $b)->where('type', 'emergency')
            ->whereBetween('checked_in_at', [$this->from(), $this->to()]), 'checked_in_at');

        $out['referrals_out'] = Schema::hasTable('clinic_documents') ? $byDay(DB::table('clinic_documents')->where('business_id', $b)->where('type', 'referral')
            ->whereNull('voided_at')->whereBetween('issued_at', [$this->from(), $this->to()]), 'issued_at') : [];

        // Deaths, as the month counts them: died in a bed, or a hospital death in the morgue register,
        // each person once; here on the first day either record gives.
        $firstDeath = [];
        foreach ((clone $adm)->where('discharge_outcome', 'died')->whereBetween('discharge_date', [$this->from(), $this->to()])->get(['contact_id', 'discharge_date']) as $r) {
            $d = substr((string) $r->discharge_date, 0, 10);
            $firstDeath[$r->contact_id] = min($firstDeath[$r->contact_id] ?? $d, $d);
        }
        $out['deaths'] = [];
        if (Schema::hasTable('morgue_records')) {
            foreach (DB::table('morgue_records')->where('business_id', $b)->whereNull('deleted_at')->where('source', 'hospital')
                ->whereBetween('date_of_death', [$this->d1, $this->last])->get(['contact_id', 'date_of_death']) as $r) {
                $d = substr((string) $r->date_of_death, 0, 10);
                if ($r->contact_id === null) {
                    $out['deaths'][$d] = ($out['deaths'][$d] ?? 0) + 1;
                } else {
                    $firstDeath[$r->contact_id] = min($firstDeath[$r->contact_id] ?? $d, $d);
                }
            }
        }
        foreach ($firstDeath as $d) {
            $out['deaths'][$d] = ($out['deaths'][$d] ?? 0) + 1;
        }

        // Maternal deaths, as the month counts them: a mother who died, with a delivery here from 42 days before the month on.
        $out['maternal_deaths'] = [];
        if ($firstDeath && Schema::hasTable('delivery_records')) {
            $mothers = DB::table('delivery_records')->where('business_id', $b)->whereNull('deleted_at')
                ->whereIn('mother_contact_id', array_keys($firstDeath))->where('delivery_date', '>=', Carbon::parse($this->d1)->subDays(42)->toDateString())
                ->pluck('mother_contact_id')->unique();
            foreach ($mothers as $id) {
                $d = $firstDeath[$id];
                $out['maternal_deaths'][$d] = ($out['maternal_deaths'][$d] ?? 0) + 1;
            }
        }

        $out['notifiable'] = $this->notifiable();

        return $out;
    }

    /**
     * Notifiable diseases as the month counts them (a patient once per disease per 28-day episode),
     * each on the day its episode began. English names, as health_activity.notifiable.
     */
    private function notifiable(): array
    {
        if (! Schema::hasTable('consultation_diagnoses') || ! Schema::hasColumn('consultation_diagnoses', 'mape')) {
            return [];
        }
        $lookFrom = Carbon::parse($this->d1)->subDays(28)->startOfDay()->toDateTimeString();
        $rows = DB::table('consultation_diagnoses as d')->join('consultations as co', 'co.id', '=', 'd.consultation_id')->whereNull('co.deleted_at')
            ->where('d.business_id', $this->b)->whereNotNull('d.mape')->whereBetween('d.diagnosed_at', [$lookFrom, $this->to()])
            ->orderBy('d.diagnosed_at')->get(['d.contact_id', 'd.mape', 'd.diagnosed_at']);
        $first = [];
        foreach ($rows as $r) {
            $first[$r->contact_id.'|'.$r->mape] ??= $r;
        }
        $n = [];
        foreach ($first as $r) {
            if ($r->diagnosed_at >= $this->from()) {
                $day = substr((string) $r->diagnosed_at, 0, 10);
                $name = mb_substr(trans('phealth.mape_'.$r->mape, [], 'en'), 0, 120);
                $n[$day][$name] = ($n[$day][$name] ?? 0) + 1;
            }
        }
        foreach ($n as &$list) {
            ksort($list);
        }

        return $n;
    }

    // ------------------------------------------------------------------ stock

    /**
     * The essential drugs (those the pharmacy keeps a minimum for, as pharmacy.out_of_stock) with none
     * left at each day's close, all locations together. The stock at a day's close is today's stock less
     * every movement after that day; a product is not listed for days before it was created.
     *
     * @return array<string, list<string>> by day
     */
    /**
     * The essential drugs (a minimum kept) at the close of one day: [name, qty, minimum], walked back from today's
     * stock as for out_of_stock; a product not yet created that day is left out. For the statistics pages.
     *
     * @return list<array{name: string, qty: float, min: float}>
     */
    public function stockAt(string $date): array
    {
        $items = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as vld', 'vld.variation_id', '=', 'v.id')
            ->where('p.business_id', $this->b)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')->where('p.alert_quantity', '>', 0)
            ->groupBy('v.id', 'p.name', 'v.name', 'p.type', 'p.created_at', 'p.alert_quantity')
            ->get(['v.id', 'p.name', 'v.name as vname', 'p.type', 'p.created_at', 'p.alert_quantity', DB::raw('COALESCE(SUM(vld.qty_available), 0) as qty')]);
        if ($items->isEmpty()) {
            return [];
        }
        $after = $this->movementsAfter($items->pluck('id')->all(), $date);
        $out = [];
        foreach ($items as $it) {
            $name = mb_substr(trim($it->name.($it->type === 'variable' && $it->vname && $it->vname !== 'DUMMY' ? ' '.$it->vname : '')), 0, 120);
            if ($name === '' || substr((string) $it->created_at, 0, 10) > $date) {
                continue;
            }
            $later = array_sum(array_filter($after[$it->id] ?? [], fn ($d) => $d > $date, ARRAY_FILTER_USE_KEY));
            $out[] = ['name' => $name, 'qty' => round((float) $it->qty - $later, 4), 'min' => (float) $it->alert_quantity];
        }
        usort($out, fn ($a, $b) => [$a['qty'] > 0, $a['qty'] > $a['min'], $a['name']] <=> [$b['qty'] > 0, $b['qty'] > $b['min'], $b['name']]);

        return $out;
    }

    /**
     * Days of any run of dates (not only one month), through a day that may still be running (today, "so far"):
     * the same counts as the monthly days. For the statistics pages.
     *
     * @return list<array<string, mixed>>
     */
    public static function daysBetween(int $b, array $parts, string $d1, string $d2): array
    {
        $rows = [];
        $last = min($d2, now(self::timezone($b))->toDateString());
        for ($m = Carbon::parse($d1)->startOfMonth(); $m->toDateString() <= $last; $m->addMonth()) {
            $f = new self($b, $m->format('Y-m'), Carbon::parse($last)->addDay()->setTime(12, 0));
            foreach ($f->days($parts) as $row) {
                if ($row['date'] >= $d1 && $row['date'] <= $last) {
                    $rows[] = $row;
                }
            }
        }

        return $rows;
    }

    private function outOfStock(array $dates): array
    {
        $items = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as vld', 'vld.variation_id', '=', 'v.id')
            ->where('p.business_id', $this->b)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')->where('p.alert_quantity', '>', 0)
            ->groupBy('v.id', 'p.name', 'v.name', 'p.type', 'p.created_at')
            ->get(['v.id', 'p.name', 'v.name as vname', 'p.type', 'p.created_at', DB::raw('COALESCE(SUM(vld.qty_available), 0) as qty')]);
        if ($items->isEmpty()) {
            return [];
        }
        $ids = $items->pluck('id')->all();
        $after = $this->movementsAfter($ids, $dates[0]); // [variation][day] => net quantity in (+) / out (-)

        $out = [];
        foreach ($items as $it) {
            $name = mb_substr(trim($it->name.($it->type === 'variable' && $it->vname && $it->vname !== 'DUMMY' ? ' '.$it->vname : '')), 0, 120);
            if ($name === '') {
                continue;
            }
            $born = substr((string) $it->created_at, 0, 10);
            $moves = $after[$it->id] ?? [];
            krsort($moves);
            // walk back from today: the balance at a day's close = now less what moved on later days
            $balance = (float) $it->qty;
            $later = array_keys($moves);
            $i = 0;
            foreach (array_reverse($dates) as $date) {
                while ($i < count($later) && $later[$i] > $date) {
                    $balance -= $moves[$later[$i]];
                    $i++;
                }
                if ($date >= $born && round($balance, 4) <= 0) {
                    $out[$date][$name] = true;
                }
            }
        }
        foreach ($out as $date => $names) {
            $names = array_keys($names);
            sort($names, SORT_STRING);
            $out[$date] = $names;
        }

        return $out;
    }

    /** Net stock movement per variation per day, from the day after $first to today. Transfers cancel out. */
    private function movementsAfter(array $variations, string $first): array
    {
        $since = Carbon::parse($first)->addDay()->toDateString().' 00:00:00';
        $out = [];
        $add = function ($q, int $sign) use (&$out) {
            foreach ($q->get() as $r) {
                $out[$r->v][$r->d] = ($out[$r->v][$r->d] ?? 0) + $sign * (float) $r->q;
            }
        };
        $grouped = fn ($q, string $var, string $qty, string $date) => $q->selectRaw("$var as v, DATE($date) as d, SUM($qty) as q")->groupBy('v', 'd');

        $add($grouped(DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $this->b)->whereIn('pl.variation_id', $variations)->where('t.transaction_date', '>=', $since)
            ->whereIn('t.type', ['purchase', 'opening_stock'])->where('t.status', 'received'), 'pl.variation_id', 'pl.quantity', 't.transaction_date'), 1);
        $add($grouped(DB::table('transaction_sell_lines as tsl')->join('transactions as t', 't.id', '=', 'tsl.transaction_id')
            ->where('t.business_id', $this->b)->where('t.type', 'sell')->where('t.status', 'final')->whereIn('tsl.variation_id', $variations)
            ->where('t.transaction_date', '>=', $since), 'tsl.variation_id', 'tsl.quantity', 't.transaction_date'), -1);
        $add($grouped(DB::table('transactions as rt')->join('transaction_sell_lines as tsl', 'tsl.transaction_id', '=', 'rt.return_parent_id')
            ->where('rt.business_id', $this->b)->where('rt.type', 'sell_return')->whereIn('tsl.variation_id', $variations)->where('tsl.quantity_returned', '>', 0)
            ->where('rt.transaction_date', '>=', $since), 'tsl.variation_id', 'tsl.quantity_returned', 'rt.transaction_date'), 1);
        if (Schema::hasTable('stock_adjustment_lines')) {
            $add($grouped(DB::table('stock_adjustment_lines as sal')->join('transactions as t', 't.id', '=', 'sal.transaction_id')
                ->where('t.business_id', $this->b)->where('t.type', 'stock_adjustment')->whereIn('sal.variation_id', $variations)
                ->where('t.transaction_date', '>=', $since), 'sal.variation_id', 'sal.quantity', 't.transaction_date'), -1);
        }
        $add($grouped(DB::table('transactions as rt')->join('purchase_lines as pl', 'pl.transaction_id', '=', 'rt.return_parent_id')
            ->where('rt.business_id', $this->b)->where('rt.type', 'purchase_return')->whereIn('pl.variation_id', $variations)->where('pl.quantity_returned', '>', 0)
            ->where('rt.transaction_date', '>=', $since), 'pl.variation_id', 'pl.quantity_returned', 'rt.transaction_date'), -1);

        return $out;
    }
}
