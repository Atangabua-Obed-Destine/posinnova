<?php

namespace App\EdutrustPay;

use App\Ledger\Ledger;
use App\Ledger\Services\AgingReportService;
use Carbon\Carbon;
use EdutrustPay\Contract\Capability;
use EdutrustPay\Contract\Money;
use EdutrustPay\Contract\PayloadBuilder;
use Illuminate\Support\Facades\DB;

/**
 * One business's contract payload for one calendar month. Generated, never
 * typed: every figure is read from the ledger and the modules that already
 * exist, so nobody can edit a report before it leaves.
 *
 * What is declared is what can be computed. A part this business does not keep
 * (no payroll run, no bank reconciliation that month) is left out, and the
 * console shows "does not send this" rather than a zero.
 */
class PeriodReportBuilder
{
    public function build(int $businessId, string $period, int $sequence = 1, ?string $status = null): array
    {
        $settings = Settings::require($businessId);

        return Ledger::forBusiness($businessId, function () use ($businessId, $period, $sequence, $status, $settings) {
            $ledger = new LedgerSummary($businessId, $period);
            if (! $ledger->hasLedger()) {
                throw new \RuntimeException('This business has no accounts yet (Accounting is not set up), so there is nothing to report.');
            }
            $capabilities = (array) config('edutrustpay.capabilities', []);
            $builder = PayloadBuilder::for($settings['institution_ref'], $period)
                ->status($status ?? $this->statusFor($businessId, $period))
                ->sequence($sequence)
                ->generatedAt(gmdate('Y-m-d\TH:i:s\Z'))
                ->currency('XAF');

            $income = $ledger->incomeByGroup();
            $expenditure = $ledger->expenditureByGroup();
            $builder->ledger($income, $expenditure,
                Money::sum(array_values($income))->subtract(Money::sum(array_values($expenditure))),
                $ledger->cash(), $ledger->control());
            if ($names = $ledger->groupNames()) {
                $builder->groupNames($names);
            }

            if (in_array(Capability::RECEIVABLES, $capabilities, true)) {
                $this->addAgeing($builder, 'receivables', $ledger->endDate());
            }
            if (in_array(Capability::PAYABLES, $capabilities, true)) {
                $this->addAgeing($builder, 'payables', $ledger->endDate());
            }
            if (in_array(Capability::PAYROLL, $capabilities, true)) {
                $this->addPayroll($builder, $businessId, $ledger);
            }
            if (in_array(Capability::BANK_RECON, $capabilities, true)) {
                $this->addBankRecon($builder, $businessId, $ledger);
            }
            if (in_array(Capability::INTEGRITY, $capabilities, true)) {
                $builder->integrity($ledger->ledgerHash(), $ledger->auditEvents(), $ledger->reversals(), $ledger->lateEntries());
            }
            if (in_array(Capability::STAFF, $capabilities, true) && ($staff = Staff::list($businessId, $ledger->endDate()))) {
                $builder->staff($staff);
            }
            $this->addHealth($builder, $businessId, $period, $capabilities);
            if (in_array(Capability::DAILY, $capabilities, true)) {
                $this->addDaily($builder, $businessId, $period);
            }
            if (in_array(Capability::INDICATORS, $capabilities, true)) {
                $this->addIndicators($builder, $businessId, $period);
            }

            return $builder->build();
        });
    }

    /**
     * Contract 1.5, hospitals and pharmacies only: a clinic or hospital sends all
     * four health parts, a pharmacy its stock and its controls. A part that cannot
     * be computed is left out (logged), so it reads "not sent", never zero, and
     * the rest of the month still goes.
     */
    private function addHealth(PayloadBuilder $builder, int $businessId, string $period, array $capabilities): void
    {
        $type = HealthFigures::type($businessId);
        if ($type === null) {
            return;
        }
        $h = new HealthFigures($businessId, $period);
        $parts = $type === 'clinic'
            ? [Capability::HEALTH_ACTIVITY, Capability::PHARMACY, Capability::INSURANCE, Capability::HEALTH_CONTROLS]
            : [Capability::PHARMACY, Capability::HEALTH_CONTROLS];
        foreach (array_intersect($parts, $capabilities) as $part) {
            try {
                if ($part === Capability::HEALTH_ACTIVITY) {
                    [$counts, $dx, $notifiable] = $h->activity();
                    $builder->healthActivity($counts, $dx, $notifiable);
                } elseif ($part === Capability::PHARMACY) {
                    $p = $h->pharmacy();
                    $builder->pharmacy($p['stock'], $p['expired'], $p['expiring'], $p['losses'], $p['out']);
                } elseif ($part === Capability::INSURANCE) {
                    $builder->insurance($h->insurance());
                } else {
                    $builder->healthControls($h->controls());
                }
            } catch (\Throwable $e) {
                \Log::warning('EdutrustPay: a health part could not be computed and was left out.', [
                    'business_id' => $businessId, 'period' => $period, 'part' => $part, 'error' => $e->getMessage(),
                ]);
            }
        }
    }

    /**
     * Contract 1.10: the month day by day (money, patients, stock out), for each day of the month that
     * has ended. A hospital sends the same three parts every day, a pharmacy money and stock; nothing
     * for other businesses. Left out (logged) if it cannot be computed, never sent as zeros.
     */
    private function addDaily(PayloadBuilder $builder, int $businessId, string $period): void
    {
        $parts = DailyFigures::parts($businessId);
        if (! $parts) {
            return;
        }
        try {
            $builder->daily($parts, (new DailyFigures($businessId, $period))->days($parts));
        } catch (\Throwable $e) {
            \Log::warning('EdutrustPay: the days of the month could not be computed and were left out.', [
                'business_id' => $businessId, 'period' => $period, 'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Contract 1.6: the health indicators the hospital confirmed for the month, exactly as confirmed,
     * against the list the console served (a demonstration list loaded from a file is never sent).
     * Nothing confirmed: the part is left out, so the console shows "not reported", never zeros.
     */
    private function addIndicators(PayloadBuilder $builder, int $businessId, string $period): void
    {
        try {
            $block = Indicators\Month::payloadBlock($businessId, $period);
            if ($block) {
                $builder->indicators($block['catalogue_version'], array_map(fn ($d) => $d['values'], $block['datasets']));
            }
        } catch (\Throwable $e) {
            \Log::warning('EdutrustPay: the health indicators could not be added and were left out.', [
                'business_id' => $businessId, 'period' => $period, 'error' => $e->getMessage(),
            ]);
        }
    }

    /** Customers and insurers owing, or suppliers owed, in the contract's four brackets. */
    private function addAgeing(PayloadBuilder $builder, string $kind, string $asOf): void
    {
        $service = app(AgingReportService::class)->setAgeBrackets([
            ['min' => 0, 'max' => 30, 'label' => '0-30 Days'],
            ['min' => 31, 'max' => 60, 'label' => '31-60 Days'],
            ['min' => 61, 'max' => 90, 'label' => '61-90 Days'],
            ['min' => 91, 'max' => null, 'label' => 'Over 90 Days'],
        ]);
        $data = $kind === 'receivables' ? $service->getReceivablesAging($asOf) : $service->getPayablesAging($asOf);
        $bucket = fn (string $key) => Money::fromNumeric(LedgerSummary::dec($data['totals'][$key] ?? 0));
        $buckets = ['0_30' => $bucket('bracket_0'), '31_60' => $bucket('bracket_1'), '61_90' => $bucket('bracket_2'), '90_plus' => $bucket('bracket_3')];
        // The total is the sum of the buckets, so they always reconcile on the console.
        $total = Money::sum(array_values($buckets));
        $kind === 'receivables' ? $builder->receivables($total, $buckets) : $builder->payables($total, $buckets);
    }

    /**
     * Staff cost and the CNPS / tax withheld on it, kept apart: salaries paid
     * while withholdings are not remitted is the failure a body must see.
     * Only for a business that runs payroll here; otherwise not declared.
     */
    private function addPayroll(PayloadBuilder $builder, int $businessId, LedgerSummary $ledger): void
    {
        if (! \Schema::hasTable('payrolls') || ! DB::table('payroll_staff')->where('business_id', $businessId)->exists()) {
            return;
        }
        $range = [$ledger->startDate(), $ledger->endDate()];
        $cost = DB::table('payrolls')->where('business_id', $businessId)->whereBetween('salary_month', $range)->sum('total_cost');
        $statutory = DB::table('payroll_tax_lines')->where('business_id', $businessId)->whereBetween('salary_month', $range)
            ->selectRaw('SUM(employee_amount + employer_amount) as total')->value('total');
        $builder->payroll(Money::fromNumeric(LedgerSummary::dec($cost)), Money::fromNumeric(LedgerSummary::dec($statutory)));
    }

    /**
     * The month's completed bank reconciliations (statement dated in the month),
     * one per bank account, latest each, added together. None that month: not declared.
     */
    private function addBankRecon(PayloadBuilder $builder, int $businessId, LedgerSummary $ledger): void
    {
        if (! \Schema::hasTable('bank_reconciliations')) {
            return;
        }
        $recs = DB::table('bank_reconciliations')->where('business_id', $businessId)->whereNull('deleted_at')
            ->whereIn('status', ['completed', 'approved'])
            ->whereBetween('statement_date', [$ledger->startDate(), $ledger->endDate()])
            ->orderBy('statement_date')->orderBy('id')->get()
            ->groupBy('chart_of_account_id')->map(fn ($g) => $g->last());
        if ($recs->isEmpty()) {
            return;
        }
        $statement = Money::sum($recs->map(fn ($r) => Money::fromNumeric(LedgerSummary::dec($r->statement_closing_balance)))->values()->all());
        $book = Money::sum($recs->map(fn ($r) => Money::fromNumeric(LedgerSummary::dec($r->book_balance)))->values()->all());
        $ref = $recs->map(fn ($r) => $r->statement_reference ?: ('statement '.$r->statement_date))->implode('; ');
        $builder->bankRecon($statement, $book, mb_substr($ref, 0, 120));
    }

    /**
     * final once the month's accounting period is closed; provisional before. Never final before the month's
     * last day has ended in the business's time: a final month carries all its days (contract 1.10), and the
     * console never files a final month again for its days alone.
     */
    private function statusFor(int $businessId, string $period): string
    {
        $end = Carbon::createFromFormat('!Y-m', $period)->endOfMonth();
        if ($end->toDateString() >= now(DailyFigures::timezone($businessId))->toDateString()) {
            return 'provisional';
        }
        $p = DB::table('accounting_periods')->where('business_id', $businessId)
            ->where('start_date', '<=', $end->toDateString())->where('end_date', '>=', $end->toDateString())->first();
        if ($p) {
            return $p->is_closed ? 'final' : 'provisional';
        }

        return $end->copy()->addDays((int) config('edutrustpay.assume_final_after_days', 10))->isPast() ? 'final' : 'provisional';
    }
}
