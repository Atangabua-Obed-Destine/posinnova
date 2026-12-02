<?php

namespace App\EdutrustPay;

use App\Ledger\Ledger;
use App\Ledger\Models\Budget;
use App\Ledger\Services\BudgetActualsService;
use Carbon\Carbon;
use EdutrustPay\Contract\BudgetSheet;
use EdutrustPay\Contract\Money;

/**
 * The Income & Expenditure sheet against the year's budget for one month:
 * budget, this month, and to date, line by line (the Daybook Monthly Summary's
 * budget columns). Null when no budget covers the month; nothing is invented.
 */
class BudgetSheetExporter
{
    public function document(int $businessId, string $period, int $sequence = 1): ?array
    {
        $settings = Settings::require($businessId);

        return Ledger::forBusiness($businessId, function () use ($period, $sequence, $settings) {
            $month = Carbon::createFromFormat('!Y-m', $period);
            $start = $month->toDateString();
            $end = $month->copy()->endOfMonth()->toDateString();

            // The newest institutional budget covering the month wins, as on the summary screen.
            $budget = Budget::where('is_institutional', true)
                ->whereDate('start_date', '<=', $end)->whereDate('end_date', '>=', $start)
                ->orderByDesc('id')->first();
            if (! $budget) {
                return null;
            }
            $sheet = app(BudgetActualsService::class)->monthAgainstBudget($budget, $start, $end);
            if (! $sheet) {
                return null;
            }

            $money = fn ($v) => Money::fromNumeric(LedgerSummary::dec($v ?? 0));
            $lines = [];
            foreach ($sheet['rows'] as $row) {
                if ($row['kind'] === 'subtotal') {
                    continue;
                }
                $lines[] = [
                    'code' => $row['code'] !== '' ? mb_substr($row['code'], 0, 30) : null,
                    'name' => mb_substr(trim((string) $row['name']) ?: '—', 0, 120),
                    'section' => $row['section'],
                    'heading' => $row['kind'] === 'header',
                    'budget' => $money($row['budget']),
                    'month' => $money($row['monthly']),
                    'to_date' => $money($row['cumulative']),
                ];
            }
            if (! $lines) {
                return null;
            }

            return BudgetSheet::build($settings['institution_ref'], $period, $sequence, gmdate('Y-m-d\TH:i:s\Z'), 'XAF', [
                'title' => mb_substr((string) ($budget->title ?: $budget->budget_code ?: __('Budget')), 0, 120),
                'starts' => Carbon::parse($budget->start_date)->toDateString(),
                'ends' => Carbon::parse($budget->end_date)->toDateString(),
            ], $lines);
        });
    }
}
