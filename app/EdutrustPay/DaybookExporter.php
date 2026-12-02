<?php

namespace App\EdutrustPay;

use App\Ledger\Ledger;
use App\Ledger\Services\DaybookService;
use Carbon\Carbon;
use EdutrustPay\Contract\Daybook;
use EdutrustPay\Contract\Money;
use Illuminate\Support\Facades\DB;

/**
 * The month's cash book (every movement of money, from the ledger's daybook)
 * for the console's daybook page.
 *
 * PATIENTS ARE NEVER NAMED. A school's daybook names who paid fees (an
 * approved exception); a hospital's would name patients, and a payment line
 * beside a name can reveal care. So only supplier-side lines (purchases,
 * their returns, expenses) keep the other party's name; every other line
 * (sales, returns, advances, deposits) travels as "Sale INV-..." with no party.
 */
class DaybookExporter
{
    public function document(int $businessId, string $period, int $sequence = 1): array
    {
        $settings = Settings::require($businessId);

        return Ledger::forBusiness($businessId, function () use ($businessId, $period, $sequence, $settings) {
            $month = Carbon::createFromFormat('!Y-m', $period);
            $rows = app(DaybookService::class)->rows($month->toDateString(), $month->copy()->endOfMonth()->toDateString());

            $headings = DB::table('chart_of_accounts')->where('business_id', $businessId)
                ->whereIn('id', array_filter(array_column($rows, 'line_id')))
                ->get(['id', 'account_code', 'account_name'])
                ->mapWithKeys(fn ($a) => [$a->id => trim($a->account_code.' '.$a->account_name)]);
            $methods = $this->methods($businessId, $rows);

            $lines = [];
            foreach ($rows as $row) {
                $source = (string) $row['source'];
                // Names travel only for suppliers and spending; anything a customer paid
                // (sales, returns, advances, deposits) could be a patient, so it goes unnamed.
                $patient = ! in_array($source, ['purchase', 'purchase_return', 'expense'], true);
                $description = (string) $row['description'];
                $party = null;
                if (str_contains($description, ' — ')) {
                    [$who, $what] = explode(' — ', $description, 2);
                    if ($patient) {
                        $description = $what;           // drop the patient's name
                    } else {
                        $party = $who;
                    }
                }
                $lines[] = [
                    'date' => substr((string) $row['date'], 0, 10),
                    'ref' => mb_substr((string) ($row['ref'] ?: $row['entry_number']), 0, 120),
                    'description' => mb_substr($description !== '' ? $description : (string) $row['entry_number'], 0, 250),
                    'party' => $party ? mb_substr($party, 0, 120) : null,
                    'heading' => mb_substr((string) ($headings[$row['line_id']] ?? __('Not analysed')), 0, 120),
                    'kind' => $this->kind($source, $row),
                    'direction' => $row['direction'],
                    'amount' => Money::fromNumeric(LedgerSummary::dec(abs((float) $row['amount']))),
                    'method' => $methods[$row['source_id'] ?? 0] ?? null,
                    'source_id' => $source.':'.($row['source_id'] ?? $row['entry_id']).':'.$row['entry_id'],
                ];
            }

            return Daybook::build($settings['institution_ref'], $period, $sequence, gmdate('Y-m-d\TH:i:s\Z'), 'XAF', $lines);
        });
    }

    private function kind(string $source, array $row): string
    {
        if (! empty($row['is_transfer'])) {
            return 'other';
        }
        if (in_array($source, ['sell_return', 'purchase_return'], true)) {
            return 'refund';
        }
        if (in_array($source, ['sell', 'income', 'opening_balance'], true)) {
            return 'income';
        }
        if (in_array($source, ['purchase', 'expense'], true)) {
            return 'expense';
        }
        if (str_contains($source, 'payroll')) {
            return 'payroll';
        }

        return 'other';
    }

    /** Payment method of each payment line, in the contract's words. */
    private function methods(int $businessId, array $rows): array
    {
        $ids = [];
        foreach ($rows as $r) {
            if (! empty($r['link']['type']) && $r['link']['type'] === 'payment') {
                $ids[] = $r['source_id'];
            }
        }
        $ids = array_values(array_filter(array_unique(array_merge($ids, array_column($rows, 'source_id')))));
        if (! $ids) {
            return [];
        }

        return DB::table('transaction_payments')->where('business_id', $businessId)->whereIn('id', $ids)
            ->pluck('method', 'id')
            ->map(function ($m) {
                $m = strtolower((string) $m);
                if ($m === 'cash') {
                    return 'cash';
                }
                if ($m === 'card') {
                    return 'card';
                }
                if ($m === 'cheque') {
                    return 'cheque';
                }
                if ($m === 'bank_transfer') {
                    return 'bank';
                }
                if (str_contains($m, 'momo') || str_contains($m, 'mobile') || str_starts_with($m, 'custom_pay')) {
                    return 'mobile_money';
                }

                return $m === '' ? null : 'other';
            })->filter()->all();
    }
}
