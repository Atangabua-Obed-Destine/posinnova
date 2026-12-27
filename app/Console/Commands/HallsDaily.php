<?php

namespace App\Console\Commands;

use App\Utils\Halls;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** PosInnova halls, every hour: options that ended give the date back, events that are over get their bill, the rest to pay is asked. */
class HallsDaily extends Command
{
    protected $signature = 'halls:daily {--business= : only this business}';

    protected $description = 'Halls: end the options, bill the events that are over, remind of the rest to pay';

    public function handle()
    {
        $ids = $this->option('business') ? [(int) $this->option('business')] : DB::table('business')->where('enabled_modules', 'like', '%"halls"%')->pluck('id')->all();
        foreach ($ids as $id) {
            try {
                $r = Halls::daily($id);
                if (array_sum($r)) {
                    $this->line("business $id: ".json_encode($r));
                }
            } catch (\Throwable $e) {
                \Log::error('halls:daily business '.$id.': '.$e->getMessage());
            }
        }

        return 0;
    }
}
