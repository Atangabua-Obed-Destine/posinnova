<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: every patient agrees to the appointment messages on WhatsApp (the clinics' rule, 2026-12-05).
 * New files start agreed (the column's default; the model does the same), and every file that never
 * agreed now does. A patient who stopped them (replied STOP, unticked in the portal, or was switched off
 * after agreeing: whatsapp_opt_out_at is set) stays off.
 */
return new class extends Migration
{
    public function up()
    {
        DB::statement('ALTER TABLE patient_details MODIFY whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 1');
        DB::table('patient_details')->where('whatsapp_opt_in', 0)->whereNull('whatsapp_opt_out_at')
            ->update(['whatsapp_opt_in' => 1, 'whatsapp_opt_in_at' => now()]);
    }

    public function down()
    {
        // the default only; the consents given stay
        DB::statement('ALTER TABLE patient_details MODIFY whatsapp_opt_in TINYINT(1) NOT NULL DEFAULT 0');
    }
};
