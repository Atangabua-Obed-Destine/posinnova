<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the fluid balance chart of a stay (App\Utils\FluidBalance).
 *  - fluid_orders: what the doctor asks (measure the urine, how often, the most to take in a day, the least urine an hour)
 *  - fluid_drips: a bag of fluid on a drip; what has run in is counted from its speed (fluid_drips.rates)
 *  - fluid_entries: everything else that goes in (by mouth, by tube...) or comes out (urine, vomit, drain...)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('fluid_orders')) {
            Schema::create('fluid_orders', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('admission_id')->index();
                $t->unsignedInteger('contact_id');
                $t->boolean('measure_urine')->default(1);
                $t->boolean('catheter')->default(0);           // a urine bag: every drop is measured
                $t->unsignedTinyInteger('every_hours')->nullable(); // write at least every ... hours
                $t->unsignedSmallInteger('max_in_ml')->nullable(); // the most to take in, in a day
                $t->decimal('min_urine_ml_h', 6, 1)->nullable();   // the least urine in an hour (empty: from the weight and the age)
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('ordered_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->unsignedBigInteger('ended_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('fluid_drips')) {
            Schema::create('fluid_drips', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('admission_id');
                $t->unsignedInteger('contact_id');
                $t->unsignedBigInteger('ward_medicine_id')->nullable(); // the fluid as written on the medicine chart
                $t->string('fluid', 191);
                $t->string('added', 191)->nullable();          // what was put into the bag
                $t->unsignedSmallInteger('volume_ml');
                $t->unsignedTinyInteger('drop_factor')->default(20); // drops in one ml with this giving set
                $t->text('rates');                            // JSON [[Y-m-d H:i:s, ml an hour]...]; 0 = paused
                $t->dateTime('started_at');
                $t->unsignedBigInteger('started_by')->nullable();
                $t->dateTime('due_end_at')->nullable();        // when it should be finished at the speed it has now
                $t->dateTime('stopped_at')->nullable();
                $t->unsignedBigInteger('stopped_by')->nullable();
                $t->string('stop_reason', 20)->nullable();
                $t->unsignedSmallInteger('in_ml')->nullable(); // what ran in, said when it was taken down
                $t->string('note', 255)->nullable();
                $t->dateTime('voided_at')->nullable();
                $t->unsignedBigInteger('voided_by')->nullable();
                $t->string('void_reason', 255)->nullable();
                $t->string('token', 40)->nullable()->unique(); // pressed twice: started once
                $t->timestamps();
                $t->index(['admission_id', 'stopped_at']);
                $t->index(['business_id', 'stopped_at']);
            });
        }
        if (! Schema::hasTable('fluid_entries')) {
            Schema::create('fluid_entries', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('admission_id');
                $t->unsignedInteger('contact_id');
                $t->string('dir', 3);                          // in | out
                $t->string('way', 12);                         // mouth, tube, iv, blood | urine, vomit, tube_out, drain, stool, bleeding, other
                $t->unsignedSmallInteger('amount_ml')->nullable();
                $t->string('how', 12)->default('measured');    // measured | estimated | not_measured
                $t->dateTime('at');
                $t->string('note', 255)->nullable();
                $t->unsignedBigInteger('recorded_by')->nullable();
                $t->dateTime('voided_at')->nullable();
                $t->unsignedBigInteger('voided_by')->nullable();
                $t->string('void_reason', 255)->nullable();
                $t->string('token', 40)->nullable()->unique();
                $t->timestamps();
                $t->index(['admission_id', 'at']);
                $t->index(['business_id', 'at']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('fluid_entries');
        Schema::dropIfExists('fluid_drips');
        Schema::dropIfExists('fluid_orders');
    }
};
