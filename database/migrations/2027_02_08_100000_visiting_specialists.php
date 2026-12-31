<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: specialists who do not come every week (App\Utils\VisitingDays).
 *
 *  - clinic_doctor_hours.repeats: week (as before), month (chosen weeks of the month, in all or in
 *    chosen months) or date (one day);
 *  - clinic_visit_waits: people who asked for a specialist and must be told when the day is known;
 *  - clinic_appointments.early_told_at: a booking made long before, reminded a week ahead.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('clinic_doctor_hours', 'repeats')) {
            Schema::table('clinic_doctor_hours', function (Blueprint $table) {
                $table->string('repeats', 8)->default('week');
                $table->string('weeks', 20)->nullable();          // "2,4", "L" = the last one of the month
                $table->string('months', 40)->nullable();         // "2,5,8,11"; null = every month
                $table->unsignedTinyInteger('anchor')->nullable(); // the day the weeks are counted on: "3rd Friday and the Saturday after"
                $table->date('on_date')->nullable();
                $table->index(['business_id', 'repeats'], 'cdh_business_repeats_index');
            });
        }
        if (! Schema::hasColumn('clinic_appointments', 'early_told_at')) {
            Schema::table('clinic_appointments', function (Blueprint $table) {
                $table->timestamp('early_told_at')->nullable();
            });
        }
        if (! Schema::hasTable('clinic_visit_waits')) {
            Schema::create('clinic_visit_waits', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('doctor_id');
                $table->unsignedInteger('contact_id')->nullable();
                $table->string('name', 150);
                $table->string('phone', 40)->nullable();
                $table->string('note', 300)->nullable();
                $table->string('status', 10)->default('waiting');  // waiting | booked | closed
                $table->date('told_for')->nullable();              // the visiting day this person was told about
                $table->timestamp('told_at')->nullable();
                $table->unsignedInteger('told_by')->nullable();
                $table->unsignedBigInteger('appointment_id')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['business_id', 'status', 'doctor_id'], 'cvw_business_status_doctor_index');
                $table->index('contact_id', 'cvw_contact_index');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('clinic_visit_waits');
        if (Schema::hasColumn('clinic_appointments', 'early_told_at')) {
            Schema::table('clinic_appointments', fn (Blueprint $table) => $table->dropColumn('early_told_at'));
        }
        if (Schema::hasColumn('clinic_doctor_hours', 'repeats')) {
            // a block that is not weekly would become a weekly one
            \Illuminate\Support\Facades\DB::table('clinic_doctor_hours')->where('repeats', '!=', 'week')->delete();
            Schema::table('clinic_doctor_hours', function (Blueprint $table) {
                $table->dropIndex('cdh_business_repeats_index');
                $table->dropColumn(['repeats', 'weeks', 'months', 'anchor', 'on_date']);
            });
        }
    }
};
