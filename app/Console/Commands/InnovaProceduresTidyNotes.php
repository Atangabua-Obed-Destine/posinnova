<?php

namespace App\Console\Commands;

use App\Utils\ClinicProcedures;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: procedures moved from the lab kept the lab request's number on their bill lines ("Nasal Endoscopy ·
 * LAB-2026/0001"). This makes them read as any procedure's line ("Nasal Endoscopy · CONS-2026/0005") and takes the
 * lab number off the invoice note (App\Utils\ClinicProcedures::tidyMovedNotes). Words only: no amount, no payment.
 * --dry-run shows what would change and writes nothing. Safe to run again (nothing left the second time).
 */
class InnovaProceduresTidyNotes extends Command
{
    protected $signature = 'innova:procedures-tidy-notes {--business=* : only these businesses} {--dry-run : show, change nothing}';

    protected $description = 'Bill lines of procedures moved from the lab: show the consultation number, not the old lab request';

    public function handle()
    {
        if (! ClinicProcedures::available()) {
            $this->error('Procedures are not installed (run the migrations).');

            return 1;
        }
        $dry = (bool) $this->option('dry-run');
        $only = array_map('intval', (array) $this->option('business'));
        $bids = DB::table('patient_procedures')->whereNotNull('from_lab_ref')->when($only, fn ($q) => $q->whereIn('business_id', $only))
            ->distinct()->orderBy('business_id')->pluck('business_id');
        $n = 0;
        foreach ($bids as $bid) {
            DB::beginTransaction();
            try {
                $changes = ClinicProcedures::tidyMovedNotes((int) $bid, $dry);
                $dry ? DB::rollBack() : DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->error("business $bid: ".$e->getMessage());

                return 1;
            }
            foreach ($changes as $c) {
                $n++;
                $this->line(($dry ? '[dry run] ' : '')."business $bid · invoice {$c['invoice']} · {$c['what']}: \"{$c['from']}\" → \"{$c['to']}\"");
            }
        }
        $this->info($n ? ($dry ? "$n text(s) would change." : "$n text(s) changed.") : 'Nothing to tidy.');

        return 0;
    }
}
