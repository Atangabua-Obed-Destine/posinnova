<?php

namespace App\Console\Commands;

use App\Utils\ClinicProcedures;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: moves lab tests that are really procedures (an endoscopy, a hearing test) over to the procedures, with
 * everything asked of them (App\Utils\ClinicProcedures::moveLabTest). --dry-run shows what would be done and writes
 * nothing. The same thing a clinic does itself with "Move to procedures" on the Procedures we do page.
 */
class InnovaProceduresFromLab extends Command
{
    protected $signature = 'innova:procedures-from-lab {--business=* : only these businesses} {--dry-run : show, change nothing}';

    protected $description = 'Move lab tests that are procedures (endoscopies, hearing tests...) to the procedures, with their requests and bills';

    public function handle()
    {
        if (! ClinicProcedures::available()) {
            $this->error('Procedures are not installed (run the migrations).');

            return 1;
        }
        $dry = (bool) $this->option('dry-run');
        $only = array_map('intval', (array) $this->option('business'));
        $tests = DB::table('lab_tests')->whereNull('deleted_at')->whereNull('shared_id')
            ->when($only, fn ($q) => $q->whereIn('business_id', $only))->orderBy('business_id')->orderBy('id')->get(['id', 'business_id', 'name']);
        $n = 0;
        foreach ($tests as $t) {
            if (! ClinicProcedures::looksLikeProcedure((string) $t->name)) {
                continue;
            }
            $user = (int) (DB::table('business')->where('id', $t->business_id)->value('owner_id') ?: 0);
            DB::beginTransaction();
            try {
                $r = ClinicProcedures::moveLabTest((int) $t->business_id, (int) $t->id, $user, $dry);
                $dry ? DB::rollBack() : DB::commit();
            } catch (\Throwable $e) {
                DB::rollBack();
                $this->error("business {$t->business_id} test {$t->id} {$t->name}: ".$e->getMessage());

                return 1;
            }
            $n++;
            $this->line(($dry ? '[dry run] ' : '')."business {$t->business_id} · lab test #{$t->id} \"{$r['test']}\" → procedure {$r['procedure']}, ".number_format($r['fee'])
                .' · '.count($r['moved']).' request line(s), '.$r['deleted_requests'].' request(s) leave the lab');
            foreach ($r['moved'] as $m) {
                $this->line("    {$m['ref']} · patient {$m['patient']} · ".number_format($m['fee']).' · invoice '.($m['invoice'] ?: '-').($m['findings'] ? ' · result kept as findings' : ''));
            }
        }
        $this->info($n ? ($dry ? "$n lab test(s) would be moved." : "$n lab test(s) moved.") : 'Nothing to move.');

        return 0;
    }
}
