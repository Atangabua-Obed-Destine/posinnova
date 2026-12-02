<?php

namespace App\EdutrustPay;

use Carbon\Carbon;
use EdutrustPay\Contract\Money;
use Illuminate\Support\Facades\DB;

/**
 * One business's general ledger for one calendar month, as flat totals per
 * SYSCOHADA group: what a body needs to add institutions up. Ported from
 * paxhitestbed's LedgerSummaryService (same ledger tables), with every query
 * carrying the business, since one PosInnova install holds many.
 *
 * The calendar month is the unit, not the accounting period: periods differ
 * between institutions, months add up. Every figure is recomputed from the
 * posted journal lines, never from chart_of_accounts.current_balance.
 */
class LedgerSummary
{
    public const CLASS_TREASURY = 5;

    public const CLASS_EXPENSE = 6;

    public const CLASS_REVENUE = 7;

    private string $start;

    private string $end;

    public function __construct(private int $businessId, string $period)
    {
        $month = Carbon::createFromFormat('!Y-m', $period);
        $this->start = $month->toDateString();
        $this->end = $month->copy()->endOfMonth()->toDateString();
    }

    /** @return array<string, Money> */
    public function incomeByGroup(): array
    {
        return $this->groupTotals(self::CLASS_REVENUE, 'credit');
    }

    /** @return array<string, Money> */
    public function expenditureByGroup(): array
    {
        return $this->groupTotals(self::CLASS_EXPENSE, 'debit');
    }

    /** @return array{opening: Money, movement: Money, closing: Money} */
    public function cash(): array
    {
        $opening = Money::fromNumeric($this->treasuryNet(null, Carbon::parse($this->start)->subDay()->toDateString()));
        $movement = Money::fromNumeric($this->treasuryNet($this->start, $this->end));

        return ['opening' => $opening, 'movement' => $movement, 'closing' => $opening->add($movement)];
    }

    /** @return array{total_debits: Money, total_credits: Money, journal_entry_count: int, unposted_count: int} */
    public function control(): array
    {
        $totals = $this->lineQuery(true)->selectRaw('SUM(l.debit) as dr, SUM(l.credit) as cr')->first();

        return [
            'total_debits' => Money::fromNumeric(self::dec($totals->dr ?? 0)),
            'total_credits' => Money::fromNumeric(self::dec($totals->cr ?? 0)),
            'journal_entry_count' => $this->entryCount(true),
            'unposted_count' => $this->entryCount(false),
        ];
    }

    /** A hash over the month's posted lines: a reclassification shows even when totals do not move. */
    public function ledgerHash(): string
    {
        $rows = $this->lineQuery(true)
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->orderBy('e.entry_date')->orderBy('e.id')->orderBy('l.line_number')->orderBy('l.id')
            ->get(['e.entry_date', 'e.entry_number', 'a.account_code', 'l.debit', 'l.credit']);
        $material = $rows->map(fn ($r) => implode('|', [
            $r->entry_date, $r->entry_number, $r->account_code,
            number_format((float) $r->debit, 2, '.', ''), number_format((float) $r->credit, 2, '.', ''),
        ]))->implode("\n");

        return 'sha256:'.hash('sha256', $material);
    }

    public function reversals(): int
    {
        return (int) $this->entries()
            ->where(fn ($q) => $q->whereNotNull('reversed_entry_id')->orWhere('is_reversed', 1))
            ->count();
    }

    /**
     * Entries added to this month after the month had ended (not "entry date
     * before created_at", which flags every normal late posting). Reversals
     * and the automatic postings of PosInnova's sales/purchases sync are left
     * out: the sync posts each transaction on its own date, often minutes later.
     */
    public function lateEntries(): int
    {
        return (int) $this->entries()
            ->where('created_at', '>', Carbon::parse($this->end)->endOfDay()->addDays(1))
            ->whereNull('reversed_entry_id')->where('is_reversed', 0)
            ->where('is_system_generated', 0)
            ->count();
    }

    /** Changes to journal entries, accounts and periods made during the month. */
    public function auditEvents(): int
    {
        try {
            return (int) DB::table('activity_log')
                ->where('business_id', $this->businessId)
                ->whereBetween('created_at', [$this->start.' 00:00:00', $this->end.' 23:59:59'])
                ->where(fn ($q) => $q->where('subject_type', 'like', '%JournalEntry%')
                    ->orWhere('subject_type', 'like', '%ChartOfAccount%')
                    ->orWhere('subject_type', 'like', '%AccountingPeriod%'))
                ->count();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /** The business's own names for its two-digit income and spending headings. */
    public function groupNames(): array
    {
        return DB::table('chart_of_accounts')
            ->where('business_id', $this->businessId)->whereNull('deleted_at')
            ->whereIn('class_number', [self::CLASS_EXPENSE, self::CLASS_REVENUE])
            ->whereRaw('CHAR_LENGTH(account_code) = 2')
            ->orderBy('account_code')
            ->pluck('account_name', 'account_code')
            ->map(fn ($name) => trim((string) preg_replace('/\s+/u', ' ', (string) $name)))
            ->filter(fn ($name) => $name !== '')
            ->mapWithKeys(fn ($name, $code) => [(string) $code => mb_substr($name, 0, 120)])
            ->all();
    }

    public function startDate(): string
    {
        return $this->start;
    }

    public function endDate(): string
    {
        return $this->end;
    }

    /** Whether the business has a ledger at all (installed and posting). */
    public function hasLedger(): bool
    {
        return DB::table('chart_of_accounts')->where('business_id', $this->businessId)->exists();
    }

    // ------------------------------------------------------------------ internals

    private function groupTotals(int $class, string $normal): array
    {
        $rows = $this->lineQuery(true)
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('a.class_number', $class)
            ->selectRaw('LEFT(a.account_code, 2) as grp, SUM(l.debit) as dr, SUM(l.credit) as cr')
            ->groupBy('grp')->orderBy('grp')->get();

        $totals = [];
        foreach ($rows as $row) {
            // Each class nets in its own direction: a refund reduces income rather than becoming spending.
            $net = $normal === 'credit' ? bcsub(self::dec($row->cr), self::dec($row->dr), 2) : bcsub(self::dec($row->dr), self::dec($row->cr), 2);
            $money = Money::fromNumeric($net);
            if (! $money->isZero()) {
                $totals[(string) $row->grp] = $money;
            }
        }

        return $totals;
    }

    private function treasuryNet(?string $start, string $end): string
    {
        $row = DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->join('chart_of_accounts as a', 'a.id', '=', 'l.account_id')
            ->where('e.business_id', $this->businessId)->where('l.business_id', $this->businessId)
            ->where('e.is_posted', 1)->whereNull('e.deleted_at')
            ->where('a.class_number', self::CLASS_TREASURY)
            ->where('e.entry_date', '<=', $end)
            ->when($start, fn ($q) => $q->where('e.entry_date', '>=', $start))
            ->selectRaw('SUM(l.debit) as dr, SUM(l.credit) as cr')->first();

        return bcsub(self::dec($row->dr ?? 0), self::dec($row->cr ?? 0), 2);
    }

    private function lineQuery(bool $posted)
    {
        return DB::table('journal_entry_lines as l')
            ->join('journal_entries as e', 'e.id', '=', 'l.journal_entry_id')
            ->where('e.business_id', $this->businessId)->where('l.business_id', $this->businessId)
            ->where('e.is_posted', $posted ? 1 : 0)->whereNull('e.deleted_at')
            ->whereBetween('e.entry_date', [$this->start, $this->end]);
    }

    private function entries()
    {
        return DB::table('journal_entries')->where('business_id', $this->businessId)->whereNull('deleted_at')
            ->whereBetween('entry_date', [$this->start, $this->end]);
    }

    private function entryCount(bool $posted): int
    {
        return (int) $this->entries()->where('is_posted', $posted ? 1 : 0)->count();
    }

    /** A decimal string with two places from a DB value (MySQL returns DECIMAL(22,4) strings). */
    public static function dec($value): string
    {
        return number_format(round((float) ($value ?? 0), 2), 2, '.', '');
    }
}
