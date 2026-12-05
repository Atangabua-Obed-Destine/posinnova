<?php

namespace App\Console\Commands;

use App\EdutrustPay\Filer;
use App\EdutrustPay\Settings;
use Illuminate\Console\Command;

/**
 * Files the diocesan console reports (report, daybook, budget sheet) for every
 * business that is switched on, or one. Unchanged months are skipped and
 * changed ones refiled, so running it daily costs nothing.
 */
class EdutrustPayReport extends Command
{
    protected $signature = 'edutrustpay:report
        {period? : Calendar month YYYY-MM. Defaults to the last complete months}
        {--business= : Only this business id}
        {--months=3 : How many of the last complete months}
        {--with-current : Also the month under way (its ended days, contract 1.10), from its 2nd day}
        {--kind=* : report, daybook, budget_sheet (default: all three)}
        {--backfill-days : One-off: send CLOSED months filed before contract 1.10 again, only to add their days (never one whose figures changed)}
        {--from= : With --backfill-days: the first month YYYY-MM (default: the business\'s first month)}
        {--dry-run : Build and check without queueing}
        {--send : Deliver right away instead of waiting for edutrustpay:flush}';

    protected $description = 'Build and queue the monthly reports for the diocesan console (EdutrustPay).';

    public function handle(Filer $filer): int
    {
        $businesses = $this->option('business') ? [(int) $this->option('business')] : Settings::reportingBusinesses();
        if (! $businesses) {
            $this->comment('No business is connected to a diocesan console; nothing to do.');

            return self::SUCCESS;
        }
        if ($this->option('backfill-days')) {
            return $this->backfillDays($filer, $businesses);
        }
        $kinds = array_values(array_intersect($this->option('kind') ?: Filer::KINDS, Filer::KINDS)) ?: Filer::KINDS;
        $periods = $this->argument('period') ? [$this->argument('period')] : Filer::lastMonths((int) $this->option('months'));
        // The month under way, so the console has yesterday each morning. On the 1st it has no ended day
        // yet (yesterday belongs to last month, which is among the complete months).
        if (! $this->argument('period') && $this->option('with-current') && now()->day > 1) {
            $periods[] = now()->format('Y-m');
        }

        $rows = [];
        $bad = 0;
        foreach ($businesses as $bid) {
            if (! $this->option('dry-run') && ! Settings::isReporting($bid)) {
                $rows[] = [$bid, '—', '—', 'switched off or not configured', ''];

                continue;
            }
            foreach ($periods as $period) {
                foreach ($filer->file($bid, $period, $kinds, (bool) $this->option('dry-run')) as $kind => $r) {
                    if (in_array($r['status'], ['error', 'invalid'], true)) {
                        $bad++;
                    }
                    $rows[] = [$bid, $period, $kind, $r['status'].(isset($r['sequence']) ? ' #'.$r['sequence'] : ''), $r['note'] ?? ''];
                }
            }
            if ($this->option('send') && ! $this->option('dry-run')) {
                $res = app(\App\EdutrustPay\OutboxService::class)->flush($bid);
                $rows[] = [$bid, '', 'sent', "{$res['delivered']} delivered, {$res['deferred']} deferred, {$res['failed']} failed", ''];
            }
        }
        $this->table(['Business', 'Month', 'Kind', 'Result', 'Note'], $rows);

        return $bad > 0 ? self::FAILURE : self::SUCCESS;
    }

    /**
     * One-off (contract 1.10): each closed month, from --from to the last complete month, sent again only to add
     * its days (Filer::backfillDays). A month whose figures differ from what was filed is listed, never sent.
     */
    private function backfillDays(Filer $filer, array $businesses): int
    {
        $to = now()->startOfMonth()->subMonth()->format('Y-m');
        $rows = [];
        $bad = 0;
        foreach ($businesses as $bid) {
            if (! Settings::isReporting($bid)) {
                $rows[] = [$bid, '—', 'switched off or not configured', ''];

                continue;
            }
            $from = (string) ($this->option('from') ?: $filer->firstMonth($bid));
            if (! preg_match('/^\d{4}-\d{2}$/', $from)) {
                $this->error('--from is a month: YYYY-MM.');

                return self::FAILURE;
            }
            for ($m = \Carbon\Carbon::createFromFormat('!Y-m', max($from, $filer->firstMonth($bid))); $m->format('Y-m') <= $to; $m->addMonth()) {
                $r = $filer->backfillDays($bid, $m->format('Y-m'), (bool) $this->option('dry-run'));
                if (in_array($r['status'], ['restated', 'invalid', 'not_sent'], true)) {
                    $bad++;
                }
                $rows[] = [$bid, $m->format('Y-m'), $r['status'].(isset($r['sequence']) ? ' #'.$r['sequence'] : ''), $r['note'] ?? ''];
            }
            if ($this->option('send') && ! $this->option('dry-run')) {
                $res = app(\App\EdutrustPay\OutboxService::class)->flush($bid);
                $rows[] = [$bid, '', "sent: {$res['delivered']} delivered, {$res['deferred']} deferred, {$res['failed']} failed", ''];
            }
        }
        $this->table(['Business', 'Month', 'Result', 'Note'], $rows);
        if ($bad) {
            $this->warn("$bad month(s) were NOT sent (listed above): their figures differ from what was filed, or the report would not pass.");
        }

        return $bad > 0 ? self::FAILURE : self::SUCCESS;
    }
}
