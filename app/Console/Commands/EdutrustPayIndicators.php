<?php

namespace App\Console\Commands;

use App\EdutrustPay\Indicators\Catalogue;
use App\EdutrustPay\Indicators\Fetcher;
use App\EdutrustPay\Indicators\Month;
use App\EdutrustPay\Settings;
use Illuminate\Console\Command;

/**
 * The list of health indicators each hospital reports to its diocesan coordinator.
 *   (no option)       fetch the list for every connected hospital (nightly)
 *   --load=file.json  load a list from a file for one business (demonstration, tests)
 *   --show=YYYY-MM    print what the month would report, for one business
 */
class EdutrustPayIndicators extends Command
{
    protected $signature = 'edutrustpay:indicators {--business= : Only this business id} {--load= : Load the list from this JSON file} {--show= : Print the figures of this month}';

    protected $description = 'Get each hospital\'s health indicator list from its diocesan console (or load one from a file).';

    public function handle(Fetcher $fetcher): int
    {
        $bid = $this->option('business') ? (int) $this->option('business') : null;

        if ($file = $this->option('load')) {
            if (! $bid) {
                $this->error('--load needs --business.');

                return self::FAILURE;
            }
            $cat = Catalogue::loadFile($bid, $file);
            $this->info("Business $bid: list loaded (".count($cat['datasets']).' datasets, version '.$cat['catalogue_version'].').');

            return self::SUCCESS;
        }

        if ($period = $this->option('show')) {
            if (! $bid || ! ($cat = Catalogue::forBusiness($bid))) {
                $this->error('--show needs --business with a list loaded.');

                return self::FAILURE;
            }
            foreach ($cat['datasets'] as $d) {
                $m = Month::build($bid, $period, $d);
                $this->line('== '.$d['code'].' '.$period.' ('.(count($m['rows']) - $m['missing']).'/'.count($m['rows']).' filled)');
                foreach ($m['rows'] as $r) {
                    $res = $r['result'];
                    $this->line(sprintf('  %-16s %-8s %s%s', $r['indicator']['code'], $res['mode'], $res['value'] ?? '—', $res['mode'] === 'manual' ? '  ('.$res['hint'].')' : ''));
                }
            }

            return self::SUCCESS;
        }

        $businesses = $bid ? [$bid] : Settings::reportingBusinesses();
        foreach ($businesses as $b) {
            $r = $fetcher->fetch($b);
            $this->line("Business $b: ".($r['ok'] ? ('list up to date'.(! empty($r['changed']) ? ' (new version)' : '')) : 'not updated — '.$r['message']));
        }

        return self::SUCCESS;
    }
}
