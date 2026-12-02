<?php

namespace App\EdutrustPay;

use App\EdutrustPay\Models\Outbox;
use EdutrustPay\Contract\BudgetSheet;
use EdutrustPay\Contract\ContractVersion;
use EdutrustPay\Contract\Daybook;
use EdutrustPay\Contract\Fingerprint;
use EdutrustPay\Contract\Validator;

/**
 * Files one business's month: the report, the daybook and the budget sheet.
 *
 * A month already delivered and unchanged is skipped; one whose figures have
 * changed is queued again under the next sequence (the console refuses the
 * same sequence with different figures). Nothing is sent here: the outbox is
 * flushed separately, so an offline hospital loses nothing.
 */
class Filer
{
    public const KINDS = ['report', 'daybook', 'budget_sheet'];

    public function __construct(private OutboxService $outbox)
    {
    }

    /**
     * @return array<string, array{status: string, sequence?: int, note?: string}> keyed by kind
     */
    public function file(int $businessId, string $period, array $kinds = self::KINDS, bool $dryRun = false): array
    {
        $out = [];
        // Everything is read from the accounts: without them there is nothing true to send.
        if (! \Illuminate\Support\Facades\DB::table('chart_of_accounts')->where('business_id', $businessId)->exists()) {
            foreach ($kinds as $kind) {
                $out[$kind] = ['status' => 'error', 'note' => __('edutrustpay.no_ledger')];
            }

            return $out;
        }
        // A month before this business existed (and before its first entry) has nothing true to say:
        // sending it would show the diocese a month of zeros.
        if ($period < $this->firstMonth($businessId)) {
            foreach ($kinds as $kind) {
                $out[$kind] = ['status' => 'nothing', 'note' => __('edutrustpay.before_start')];
            }

            return $out;
        }
        foreach ($kinds as $kind) {
            try {
                $out[$kind] = $this->fileOne($businessId, $period, $kind, $dryRun);
            } catch (\Throwable $e) {
                $out[$kind] = ['status' => 'error', 'note' => mb_substr($e->getMessage(), 0, 300)];
            }
        }

        return $out;
    }

    /** "YYYY-MM" of the business's start: its creation, or its first accounting entry if earlier (imported history). */
    public function firstMonth(int $bid): string
    {
        $db = \Illuminate\Support\Facades\DB::class;
        $created = (string) $db::table('business')->where('id', $bid)->value('created_at');
        $firstEntry = (string) $db::table('journal_entries')->where('business_id', $bid)->whereNull('deleted_at')->min('entry_date');
        $dates = array_filter([$created ? substr($created, 0, 7) : null, $firstEntry ? substr($firstEntry, 0, 7) : null]);

        return $dates ? min($dates) : '0000-00';
    }

    private function fileOne(int $bid, string $period, string $kind, bool $dryRun): array
    {
        $latest = $this->outbox->latest($bid, $kind, $period);
        $sequence = $latest ? $latest->sequence : 1;
        $doc = $this->build($bid, $period, $kind, $sequence);
        if ($doc === null) {
            return ['status' => 'nothing', 'note' => $kind === 'budget_sheet' ? 'No budget covers this month.' : 'Nothing to send.'];
        }

        if ($latest) {
            if (! $this->changed($kind, $latest->payload, $doc)) {
                return ['status' => $latest->status === Outbox::DELIVERED ? 'unchanged' : $latest->status, 'sequence' => $latest->sequence];
            }
            // Changed: a delivered (or refused) version stands at the console, so this is the next one.
            // A pending one that never left is simply replaced at its own sequence.
            if ($latest->status !== Outbox::PENDING) {
                $doc = $this->build($bid, $period, $kind, $latest->sequence + 1);
            }
        }

        $errors = $this->errors($kind, $doc);
        if ($errors) {
            return ['status' => 'invalid', 'note' => implode(' · ', array_slice($errors, 0, 5))];
        }
        if ($dryRun) {
            return ['status' => 'dry-run', 'sequence' => (int) $doc['sequence']];
        }
        $item = $this->outbox->enqueue($bid, $doc, $kind);

        return ['status' => 'queued', 'sequence' => $item->sequence];
    }

    public function build(int $bid, string $period, string $kind, int $sequence): ?array
    {
        if ($kind === 'daybook') {
            return app(DaybookExporter::class)->document($bid, $period, $sequence);
        }
        if ($kind === 'budget_sheet') {
            return app(BudgetSheetExporter::class)->document($bid, $period, $sequence);
        }

        return app(PeriodReportBuilder::class)->build($bid, $period, $sequence);
    }

    private function changed(string $kind, string $filed, array $doc): bool
    {
        if ($kind === 'daybook') {
            return Daybook::changed($filed, $doc);
        }
        if ($kind === 'budget_sheet') {
            return BudgetSheet::changed($filed, $doc);
        }

        return Fingerprint::needsRefiling($filed, $doc);
    }

    private function errors(string $kind, array $doc): array
    {
        if ($kind === 'daybook') {
            return Daybook::errors($doc);
        }
        if ($kind === 'budget_sheet') {
            return BudgetSheet::errors($doc);
        }
        $result = (new Validator())->validate($doc);

        return $result['valid'] ? [] : (array) $result['errors'];
    }

    /** "Still here", with how many items are waiting or stuck. */
    public function heartbeat(int $bid): Outbox
    {
        $pending = Outbox::where('business_id', $bid)->where('status', Outbox::PENDING)->where('kind', '!=', 'heartbeat')->count();
        $failed = Outbox::where('business_id', $bid)->where('status', Outbox::FAILED)->where('kind', '!=', 'heartbeat')->count();
        // One heartbeat row per business, rewritten each time (period null, sequence 1).
        Outbox::where('business_id', $bid)->where('kind', 'heartbeat')->delete();

        return $this->outbox->enqueue($bid, [
            'note' => $failed > 0 ? 'Alive, but reports are failing to deliver from this end.' : 'Alive.',
            'pending_reports' => $pending,
            'failed_reports' => $failed,
            'client_version' => ContractVersion::CURRENT,
            'period' => null,
            'sequence' => 1,
        ], 'heartbeat');
    }

    /** The last N complete months, oldest first. @return string[] */
    public static function lastMonths(int $n): array
    {
        $months = [];
        for ($i = max(1, $n); $i >= 1; $i--) {
            $months[] = now()->startOfMonth()->subMonthsNoOverflow($i)->format('Y-m');
        }

        return $months;
    }
}
