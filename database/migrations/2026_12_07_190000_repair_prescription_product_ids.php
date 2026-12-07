<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: prescriptions were saved with their variation id as product_id (ConsultationController::savePrescriptions
 * plucked two columns both named "id"). Where a business's product and variation ids differ, the dispensary, the
 * prescription reports and anything reading the product showed another medicine's name. The variation id was always
 * right: each line's product is set back from its variation.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('consultation_prescriptions')) {
            return;
        }
        $n = DB::update('UPDATE consultation_prescriptions p JOIN variations v ON v.id = p.variation_id
            SET p.product_id = v.product_id WHERE p.variation_id IS NOT NULL AND (p.product_id IS NULL OR p.product_id <> v.product_id)');
        if ($n) {
            \Log::info("Prescriptions: product set back from the variation on $n line(s).");
        }
    }

    public function down()
    {
        // nothing to undo: the old values were wrong
    }
};
