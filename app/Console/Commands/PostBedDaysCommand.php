<?php

namespace App\Console\Commands;

use App\Utils\AdmissionBill;
use Illuminate\Console\Command;

/**
 * PosInnova hospital: bills the bed days of every stay in progress up to now (App\Utils\AdmissionBill).
 * Each day is posted once (unique admission + day), so running it often is harmless; the admission page
 * and the discharge catch up too, so a missed run loses nothing.
 */
class PostBedDaysCommand extends Command
{
    protected $signature = 'hospital:post-bed-days {--business= : one business only}';

    protected $description = 'Bill the bed days of the patients in hospital, up to now';

    public function handle()
    {
        $n = AdmissionBill::postAllOpen($this->option('business') ?: null);
        $this->info(__('inpatient.cmd_posted', ['n' => $n]));

        return 0;
    }
}
