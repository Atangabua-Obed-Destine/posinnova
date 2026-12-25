<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a patient who comes for a procedure only (App\Utils\VisitFee, App\Utils\ClinicProcedures).
 *  - visits.purpose: null = to see the doctor (a consultation), 'procedure' = a procedure only, no consultation fee
 *  - visits.fee_waived_*: the consultation fee made free for this patient: who, when, why, how much it was
 *  - patient_procedures.booked_*: asked at the front desk (billed), not done yet: done_at stays empty until it is done
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('visits', function (Blueprint $t) {
            if (! Schema::hasColumn('visits', 'purpose')) {
                $t->string('purpose', 20)->nullable()->after('type');
            }
            if (! Schema::hasColumn('visits', 'fee_waived_at')) {
                $t->timestamp('fee_waived_at')->nullable();
                $t->unsignedInteger('fee_waived_by')->nullable();
                $t->string('fee_waived_reason', 255)->nullable();
                $t->decimal('fee_waived_amount', 22, 4)->nullable();
            }
        });
        if (Schema::hasTable('patient_procedures') && ! Schema::hasColumn('patient_procedures', 'booked_at')) {
            Schema::table('patient_procedures', function (Blueprint $t) {
                $t->unsignedInteger('booked_by')->nullable();
                $t->timestamp('booked_at')->nullable();
                $t->index('visit_id', 'patient_procedures_visit_idx');
            });
            $type = DB::selectOne("SELECT COLUMN_TYPE t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'patient_procedures' AND COLUMN_NAME = 'done_at'")->t ?? 'datetime';
            DB::statement('ALTER TABLE patient_procedures MODIFY done_at '.$type.' NULL DEFAULT NULL');
        }
    }

    public function down()
    {
        Schema::table('visits', function (Blueprint $t) {
            $t->dropColumn(['purpose', 'fee_waived_at', 'fee_waived_by', 'fee_waived_reason', 'fee_waived_amount']);
        });
        Schema::table('patient_procedures', function (Blueprint $t) {
            $t->dropIndex('patient_procedures_visit_idx');
            $t->dropColumn(['booked_by', 'booked_at']);
        });
    }
};
