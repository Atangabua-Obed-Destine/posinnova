<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: repeat checks of the vital signs of a visit (App\Utils\VisitChecks). Before, a second set of
 * vitals written over the first: the emergency room could not see a blood pressure falling. Now every save is kept,
 * and the nurse says when the next check is due (visits.check_every_min).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('visit_vital_checks')) {
            Schema::create('visit_vital_checks', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('visit_id');
                $table->unsignedInteger('contact_id');
                $table->dateTime('observed_at');
                $table->decimal('weight', 6, 2)->nullable();
                $table->decimal('height', 6, 2)->nullable();
                $table->unsignedSmallInteger('bp_systolic')->nullable();
                $table->unsignedSmallInteger('bp_diastolic')->nullable();
                $table->decimal('temperature', 4, 1)->nullable();
                $table->unsignedSmallInteger('pulse')->nullable();
                $table->unsignedSmallInteger('spo2')->nullable();
                $table->unsignedSmallInteger('resp_rate')->nullable();
                $table->string('note', 191)->nullable();
                $table->unsignedBigInteger('coma_score_id')->nullable();
                $table->unsignedInteger('recorded_by')->nullable();
                $table->dateTime('struck_at')->nullable();
                $table->unsignedInteger('struck_by')->nullable();
                $table->string('struck_reason', 191)->nullable();
                $table->timestamps();
                $table->index(['visit_id', 'observed_at']);
                $table->index(['business_id', 'observed_at']);
            });
        }
        if (! Schema::hasColumn('visits', 'check_every_min')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->unsignedSmallInteger('check_every_min')->nullable()->after('vitals_taken_at');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('visit_vital_checks');
        if (Schema::hasColumn('visits', 'check_every_min')) {
            Schema::table('visits', function (Blueprint $table) {
                $table->dropColumn('check_every_min');
            });
        }
    }
};
