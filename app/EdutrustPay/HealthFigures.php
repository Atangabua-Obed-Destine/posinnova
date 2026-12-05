<?php

namespace App\EdutrustPay;

use Carbon\Carbon;
use EdutrustPay\Contract\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Contract 1.5: the hospital's month for the diocesan health director, in four
 * parts declared separately (a part a business does not keep is not sent).
 * Monthly totals only: no patient is named; diagnoses seen fewer than 5 times
 * travel as "fewer than 5" (the contract package does that).
 *
 *   activity  patients seen, admitted, discharged, died, beds and nights,
 *             deliveries, referrals, emergencies, lab and imaging, top ICD-10
 *             codes and notifiable diseases (the MINSANTE / MAPE sources)
 *   pharmacy  stock value now, expired written off in the month, expiring
 *             within 90 days, stock count shortages, items with a minimum at zero
 *   insurance per insurer: billed, claimed, paid, refused in the month, owed now (aged)
 *   controls  cash counts short, sales deleted, discounts, unpaid emergency
 *             bills, patient files opened outside working hours
 */
class HealthFigures
{
    private string $from;

    private string $to;

    private string $d1;

    private string $d2;

    public function __construct(private int $b, string $period)
    {
        $m = Carbon::createFromFormat('!Y-m', $period);
        $this->d1 = $m->toDateString();
        $this->d2 = $m->copy()->endOfMonth()->toDateString();
        $this->from = $this->d1.' 00:00:00';
        $this->to = $this->d2.' 23:59:59';
    }

    // ------------------------------------------------------------------ which parts apply

    public static function isHealth(int $b): bool
    {
        return self::type($b) !== null;
    }

    /** clinic (consultations, wards...), pharmacy, or null for any other business. */
    public static function type(int $b): ?string
    {
        $biz = DB::table('business')->where('id', $b)->first(['business_type', 'enabled_modules']);
        if (! $biz) {
            return null;
        }
        $modules = (array) json_decode((string) $biz->enabled_modules, true);
        if (in_array($biz->business_type, ['clinic', 'hospital'], true) || in_array('hospital', $modules, true)) {
            return 'clinic';
        }

        return $biz->business_type === 'pharmacy' ? 'pharmacy' : null;
    }

    // ------------------------------------------------------------------ 1. activity

    /** @return array{0: array<string,int>, 1: array, 2: array} counts, diagnoses, notifiable */
    public function activity(): array
    {
        $b = $this->b;
        $cons = DB::table('consultations as co')->where('co.business_id', $b)->whereNull('co.deleted_at')->where('co.status', 'final')
            ->whereBetween(DB::raw('COALESCE(co.consulted_at, co.created_at)'), [$this->from, $this->to])
            ->select('co.id', DB::raw('(SELECT MIN(x.id) FROM consultations x WHERE x.contact_id = co.contact_id AND x.business_id = co.business_id AND x.deleted_at IS NULL) as first_id'))
            ->get();
        $new = $cons->filter(fn ($c) => (int) $c->first_id === (int) $c->id)->count();

        $adm = DB::table('admissions')->where('business_id', $b)->whereNull('deleted_at');
        $admissions = (clone $adm)->whereBetween('admission_date', [$this->from, $this->to])->count();
        $discharges = (clone $adm)->whereIn('status', ['discharged', 'transferred', 'absconded'])->whereBetween('discharge_date', [$this->from, $this->to])->count();

        // Deaths: died in a bed, or a hospital death in the morgue register, each person once.
        $diedAdm = (clone $adm)->where('discharge_outcome', 'died')->whereBetween('discharge_date', [$this->from, $this->to])->pluck('contact_id')->all();
        $morgue = Schema::hasTable('morgue_records')
            ? DB::table('morgue_records')->where('business_id', $b)->whereNull('deleted_at')->where('source', 'hospital')->whereBetween('date_of_death', [$this->d1, $this->d2])->get(['contact_id'])
            : collect();
        $dead = array_unique(array_merge($diedAdm, $morgue->pluck('contact_id')->filter()->all()));
        $deaths = count($dead) + $morgue->whereNull('contact_id')->count();

        // Maternal deaths: a mother who died within 42 days of giving birth here.
        $maternal = 0;
        if ($dead && Schema::hasTable('delivery_records')) {
            $deliveries = DB::table('delivery_records')->where('business_id', $b)->whereNull('deleted_at')
                ->whereIn('mother_contact_id', $dead)->where('delivery_date', '>=', Carbon::parse($this->d1)->subDays(42)->toDateString())
                ->pluck('mother_contact_id')->unique();
            $maternal = min($deaths, $deliveries->count());
        }

        $beds = Schema::hasTable('beds') ? DB::table('beds as bd')->join('wards as w', 'w.id', '=', 'bd.ward_id')->where('bd.business_id', $b)
            ->whereNull('w.deleted_at')->where('w.is_active', 1)->where('bd.status', '!=', 'maintenance')->count() : 0;
        $bedDays = Schema::hasTable('admission_bed_days')
            ? DB::table('admission_bed_days')->where('business_id', $b)->whereBetween('day_key', [$this->d1, $this->d2])->count()
            : $this->bedNightsFromStays();

        $deliv = Schema::hasTable('delivery_records') ? DB::table('delivery_records')->where('business_id', $b)->whereNull('deleted_at')
            ->whereBetween('delivery_date', [$this->from, $this->to])->select('delivery_type', DB::raw('COUNT(*) as n'))->groupBy('delivery_type')->pluck('n', 'delivery_type') : collect();
        $cs = (int) ($deliv['cs'] ?? 0);

        $counts = [
            'outpatients_new' => $new,
            'outpatients_returning' => $cons->count() - $new,
            'consultations' => $cons->count(),
            'admissions' => $admissions,
            'discharges' => $discharges,
            'deaths' => $deaths,
            'maternal_deaths' => $maternal,
            'beds' => $beds,
            'bed_days' => $bedDays,
            'deliveries_normal' => (int) array_sum($deliv->all()) - $cs,
            'deliveries_caesarean' => $cs,
            'referrals_out' => Schema::hasTable('clinic_documents') ? DB::table('clinic_documents')->where('business_id', $b)->where('type', 'referral')
                ->whereNull('voided_at')->whereBetween('issued_at', [$this->from, $this->to])->count() : 0,
            'emergencies' => DB::table('visits')->where('business_id', $b)->where('type', 'emergency')->whereBetween('checked_in_at', [$this->from, $this->to])->count(),
            'lab_tests' => DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->where('r.business_id', $b)
                ->whereBetween('l.resulted_at', [$this->from, $this->to])->count(),
            'imaging' => Schema::hasTable('imaging_requests') ? DB::table('imaging_requests')->where('business_id', $b)->whereNull('deleted_at')
                ->where('status', 'done')->whereBetween('reported_at', [$this->from, $this->to])->count() : 0,
        ];

        return [array_map('intval', $counts), $this->topDiagnoses(), $this->notifiable()];
    }

    /** The ten ICD-10 codes seen most in the month (new cases and follow-ups). */
    private function topDiagnoses(): array
    {
        if (! Schema::hasTable('consultation_diagnoses')) {
            return [];
        }
        $rows = DB::table('consultation_diagnoses as d')->join('consultations as co', 'co.id', '=', 'd.consultation_id')
            ->where('d.business_id', $this->b)->whereNull('co.deleted_at')->where('co.status', 'final')
            ->whereBetween('d.diagnosed_at', [$this->from, $this->to])
            ->select('d.code', DB::raw('MAX(d.title) as title'), DB::raw('COUNT(*) as n'))
            ->groupBy('d.code')->orderByDesc('n')->orderBy('d.code')->get();
        $out = [];
        foreach ($rows as $r) {
            $code = strtoupper(trim((string) $r->code));
            if (! preg_match('/^[A-Z][0-9]{2}(\.[0-9A-Z]{1,4})?$/', $code) || isset($out[$code])) {
                continue;
            }
            $out[$code] = ['code' => $code, 'name' => mb_substr(trim((string) $r->title) ?: $code, 0, 120), 'cases' => (int) $r->n];
            if (count($out) === 10) {
                break;
            }
        }

        return array_values($out);
    }

    /**
     * Notifiable diseases (MAPE) in the month: a patient counts once per disease
     * per 28-day episode, as on the weekly district report. Named in English so
     * the console compares the same names month to month.
     */
    private function notifiable(): array
    {
        if (! Schema::hasTable('consultation_diagnoses') || ! Schema::hasColumn('consultation_diagnoses', 'mape')) {
            return [];
        }
        $lookFrom = Carbon::parse($this->d1)->subDays(28)->startOfDay()->toDateTimeString();
        $rows = DB::table('consultation_diagnoses as d')->join('consultations as co', 'co.id', '=', 'd.consultation_id')->whereNull('co.deleted_at')
            ->where('d.business_id', $this->b)->whereNotNull('d.mape')->whereBetween('d.diagnosed_at', [$lookFrom, $this->to])
            ->orderBy('d.diagnosed_at')->get(['d.contact_id', 'd.mape', 'd.diagnosed_at']);
        $first = [];
        foreach ($rows as $r) {
            $first[$r->contact_id.'|'.$r->mape] ??= $r;
        }
        $n = [];
        foreach ($first as $r) {
            if ($r->diagnosed_at >= $this->from && $r->diagnosed_at <= $this->to) {
                $name = trans('phealth.mape_'.$r->mape, [], 'en');
                $n[$name] = ($n[$name] ?? 0) + 1;
            }
        }
        ksort($n);

        return array_map(fn ($d, $c) => ['disease' => mb_substr($d, 0, 120), 'cases' => $c], array_keys($n), array_values($n));
    }

    private function bedNightsFromStays(): int
    {
        $nights = 0;
        $stays = DB::table('admissions')->where('business_id', $this->b)->whereNull('deleted_at')->where('admission_date', '<=', $this->to)
            ->where(fn ($q) => $q->whereNull('discharge_date')->orWhere('discharge_date', '>=', $this->from))->get(['admission_date', 'discharge_date']);
        foreach ($stays as $s) {
            $in = max(Carbon::parse($s->admission_date)->startOfDay(), Carbon::parse($this->d1));
            $out = min(Carbon::parse($s->discharge_date ?: $this->d2)->startOfDay(), Carbon::parse($this->d2)->addDay());
            $nights += max(0, $in->diffInDays($out, false));
        }

        return $nights;
    }

    // ------------------------------------------------------------------ 2. pharmacy

    /** @return array{stock: Money, expired: Money, expiring: Money, losses: Money, out: string[]} */
    public function pharmacy(): array
    {
        $b = $this->b;
        $rem = '(pl.quantity - pl.quantity_sold - pl.quantity_adjusted - pl.quantity_returned - COALESCE(pl.mfg_quantity_used, 0))';
        $lots = fn () => DB::table('purchase_lines as pl')->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->join('products as p', 'p.id', '=', 'pl.product_id')->join('variations as v', 'v.id', '=', 'pl.variation_id')
            ->where('t.business_id', $b)->whereIn('t.type', ['purchase', 'opening_stock', 'purchase_transfer', 'production_purchase'])
            ->where('t.status', 'received')->where('p.enable_stock', 1)->whereNull('v.deleted_at')->whereRaw("$rem > 0");

        $stock = (float) $lots()->sum(DB::raw("$rem * pl.purchase_price_inc_tax"));
        $today = now()->toDateString();
        $expiring = (float) $lots()->whereNotNull('pl.exp_date')->whereBetween('pl.exp_date', [$today, now()->addDays(90)->toDateString()])
            ->sum(DB::raw("$rem * pl.purchase_price_inc_tax"));

        // Expired stock removed in the month: the "remove expired stock" adjustments name the lot they empty.
        $expired = 0.0;
        if (Schema::hasColumn('stock_adjustment_lines', 'removed_purchase_line')) {
            $expired = (float) DB::table('transactions as t')->where('t.business_id', $b)->where('t.type', 'stock_adjustment')
                ->whereBetween('t.transaction_date', [$this->from, $this->to])
                ->whereExists(fn ($q) => $q->select(DB::raw(1))->from('stock_adjustment_lines as sl')->whereColumn('sl.transaction_id', 't.id')->whereNotNull('sl.removed_purchase_line'))
                ->sum('t.final_total');
        }

        // Stock counts approved in the month that found less than the records.
        $losses = Schema::hasTable('inventory_count_sessions') ? (float) DB::table('inventory_count_sessions')->where('business_id', $b)
            ->where('status', 'posted')->where('count_purpose', '!=', 'migration')->whereBetween('approved_at', [$this->from, $this->to])->sum('shortage_value') : 0.0;

        // Items the pharmacy keeps a minimum for, at zero now (a month over: at its close, below).
        $out = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('variation_location_details as vld', 'vld.variation_id', '=', 'v.id')
            ->where('p.business_id', $b)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')->where('p.alert_quantity', '>', 0)
            ->groupBy('v.id', 'p.name', 'v.name', 'p.type')
            ->havingRaw('COALESCE(SUM(vld.qty_available), 0) <= 0')
            ->orderBy('p.name')->limit(200)
            ->get(['p.name', 'v.name as vname', 'p.type'])
            ->map(fn ($r) => mb_substr(trim($r->name.($r->type === 'variable' && $r->vname && $r->vname !== 'DUMMY' ? ' '.$r->vname : '')), 0, 120))
            ->filter()->unique()->values()->all();
        // A month that is over: the list at the close of its last day (contract 1.5 "at month end"), the same as
        // that day's daily out_of_stock; the month under way keeps the list as it stands now.
        if ($this->d2 < now(DailyFigures::timezone($b))->toDateString()) {
            $out = (new DailyFigures($b, substr($this->d1, 0, 7)))->outOfStockAt($this->d2);
        }

        $m = fn ($v) => Money::fromNumeric(LedgerSummary::dec(max(0, $v)));

        return ['stock' => $m($stock), 'expired' => $m($expired), 'expiring' => $m($expiring), 'losses' => $m($losses), 'out' => $out];
    }

    // ------------------------------------------------------------------ 3. insurance

    /** Each insurer: billed / claimed / paid / refused in the month; owed now, aged. */
    public function insurance(): array
    {
        if (! Schema::hasTable('clinic_insurers')) {
            return [];
        }
        $out = [];
        $insurers = DB::table('clinic_insurers')->where('business_id', $this->b)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'contact_id']);
        foreach ($insurers as $i) {
            $shares = DB::table('clinic_insurance_shares')->where('business_id', $this->b)->where('insurer_id', $i->id);
            $billed = (float) (clone $shares)->whereBetween('created_at', [$this->from, $this->to])->sum('amount');
            $submitted = (float) DB::table('clinic_insurance_shares as s')->join('clinic_claims as c', 'c.id', '=', 's.claim_id')
                ->where('s.business_id', $this->b)->where('s.insurer_id', $i->id)->where('c.status', 'submitted')
                ->whereBetween('c.submitted_at', [$this->from, $this->to])->sum('s.amount');
            $refused = (float) (clone $shares)->whereBetween('rebilled_at', [$this->from, $this->to])->sum('rebilled_amount');
            $paid = (float) DB::table('transaction_payments as tp')->join('transactions as t', 't.id', '=', 'tp.transaction_id')
                ->where('t.business_id', $this->b)->where('t.contact_id', $i->contact_id)->where('t.type', 'sell')
                ->whereBetween('tp.paid_on', [$this->from, $this->to])->sum(DB::raw('IF(tp.is_return = 1, -tp.amount, tp.amount)'));

            // Owed now, by the age of each unpaid invoice.
            $inv = DB::table('transactions as t')->where('t.business_id', $this->b)->where('t.contact_id', $i->contact_id)
                ->where('t.type', 'sell')->where('t.status', 'final')
                ->select('t.transaction_date', DB::raw('t.final_total - COALESCE((SELECT SUM(IF(p.is_return = 1, -p.amount, p.amount)) FROM transaction_payments p WHERE p.transaction_id = t.id), 0) as due'))
                ->get();
            $age = ['0_30' => 0.0, '31_60' => 0.0, '61_90' => 0.0, '90_plus' => 0.0];
            foreach ($inv as $t) {
                $due = round((float) $t->due, 2);
                if ($due <= 0.004) {
                    continue;
                }
                $days = Carbon::parse($t->transaction_date)->startOfDay()->diffInDays(now()->startOfDay());
                $k = $days <= 30 ? '0_30' : ($days <= 60 ? '31_60' : ($days <= 90 ? '61_90' : '90_plus'));
                $age[$k] += $due;
            }
            $ageing = array_map(fn ($v) => Money::fromNumeric(LedgerSummary::dec($v)), $age);
            $m = fn ($v) => Money::fromNumeric(LedgerSummary::dec(max(0, $v)));
            $out[] = [
                'name' => mb_substr(trim((string) $i->name) ?: 'Insurer '.$i->id, 0, 120),
                'billed' => $m($billed), 'submitted' => $m($submitted), 'paid' => $m($paid), 'refused' => $m($refused),
                'outstanding' => Money::sum(array_values($ageing)), // the ages add up to it by construction
                'ageing' => $ageing,
            ];
        }
        // Two insurers with the same name would be refused: add them together.
        $merged = [];
        foreach ($out as $row) {
            $k = mb_strtolower($row['name']);
            if (! isset($merged[$k])) {
                $merged[$k] = $row;

                continue;
            }
            foreach (['billed', 'submitted', 'paid', 'refused', 'outstanding'] as $f) {
                $merged[$k][$f] = $merged[$k][$f]->add($row[$f]);
            }
            foreach ($row['ageing'] as $a => $v) {
                $merged[$k]['ageing'][$a] = $merged[$k]['ageing'][$a]->add($v);
            }
        }

        return array_values($merged);
    }

    // ------------------------------------------------------------------ 4. controls

    public function controls(): array
    {
        $b = $this->b;
        $pair = fn (int $n, float $v) => ['count' => $n, 'value' => Money::fromNumeric(LedgerSummary::dec($n > 0 ? max(0, $v) : 0))];

        $short = Schema::hasColumn('cash_registers', 'cash_difference') ? DB::table('cash_registers')->where('business_id', $b)->where('status', 'close')
            ->whereBetween('closed_at', [$this->from, $this->to])->where('cash_difference', '<', 0)
            ->selectRaw('COUNT(*) as n, -SUM(cash_difference) as v')->first() : null;

        $deleted = DB::table('activity_log')->where('business_id', $b)->where('description', 'sell_deleted')
            ->whereBetween('created_at', [$this->from, $this->to])->get(['properties']);
        $deletedValue = $deleted->sum(function ($r) {
            $p = json_decode((string) $r->properties, true);

            return (float) ($p['final_total'] ?? $p['attributes']['final_total'] ?? 0);
        });

        // Discounts on final sales in the month: the invoice discount plus line discounts.
        $sales = DB::table('transactions')->where('business_id', $b)->where('type', 'sell')->where('status', 'final')
            ->whereBetween('transaction_date', [$this->from, $this->to]);
        $orderDisc = (clone $sales)->where('discount_amount', '>', 0)
            ->selectRaw("COUNT(*) as n, SUM(IF(discount_type = 'percentage', total_before_tax * discount_amount / 100, discount_amount)) as v")->first();
        $lineDisc = DB::table('transaction_sell_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')
            ->where('t.business_id', $b)->where('t.type', 'sell')->where('t.status', 'final')->whereNull('l.parent_sell_line_id')
            ->whereBetween('t.transaction_date', [$this->from, $this->to])->whereRaw('l.unit_price_before_discount > l.unit_price')
            ->selectRaw('COUNT(DISTINCT t.id) as n, SUM((l.unit_price_before_discount - l.unit_price) * (l.quantity - l.quantity_returned)) as v')->first();

        // Emergency visits of the month whose bills are still not fully paid.
        $unpaid = DB::table('visits as v')->join('transactions as t', 't.visit_id', '=', 'v.id')
            ->where('v.business_id', $b)->where('v.type', 'emergency')->whereBetween('v.checked_in_at', [$this->from, $this->to])
            ->where('t.type', 'sell')->where('t.status', 'final')->whereIn('t.payment_status', ['due', 'partial'])
            ->selectRaw('COUNT(DISTINCT v.id) as n, SUM(t.final_total - COALESCE((SELECT SUM(IF(p.is_return = 1, -p.amount, p.amount)) FROM transaction_payments p WHERE p.transaction_id = t.id), 0)) as v')
            ->first();

        $afterHours = Schema::hasTable('patient_access_logs') ? DB::table('patient_access_logs')->where('business_id', $b)
            ->whereBetween('created_at', [$this->from, $this->to])
            ->where(fn ($q) => $q->whereRaw('HOUR(created_at) < 7')->orWhereRaw('HOUR(created_at) >= 20'))->count() : 0;

        return [
            'cash_shortfalls' => $pair((int) ($short->n ?? 0), (float) ($short->v ?? 0)),
            'voided_receipts' => $pair($deleted->count(), (float) $deletedValue),
            'discounts' => $pair((int) ($orderDisc->n ?? 0) + (int) ($lineDisc->n ?? 0), (float) ($orderDisc->v ?? 0) + (float) ($lineDisc->v ?? 0)),
            'unpaid_emergencies' => $pair((int) ($unpaid->n ?? 0), (float) ($unpaid->v ?? 0)),
            'after_hours_files' => (int) $afterHours,
        ];
    }
}
