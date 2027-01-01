<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PosInnova hospital: the hourly sheet of intensive care (App\Utils\IntensiveCare). Vital signs, coma score, urine and drips stay where they were. */
return new class extends Migration
{
    public function up()
    {
        $base = function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id')->index();
        };
        if (! Schema::hasTable('icu_stays')) {
            Schema::create('icu_stays', function (Blueprint $t) use ($base) {
                $base($t);
                $t->unsignedBigInteger('admission_id')->index();
                $t->unsignedInteger('contact_id')->index();
                $t->string('reason', 300)->nullable();
                $t->unsignedSmallInteger('every_min')->default(60);
                $t->unsignedSmallInteger('height_cm')->nullable();
                $t->decimal('kg', 5, 1)->nullable();                 // the weight the doses are counted with
                $t->unsignedTinyInteger('map_min')->nullable();
                $t->unsignedTinyInteger('spo2_min')->nullable();
                $t->unsignedTinyInteger('spo2_max')->nullable();
                $t->tinyInteger('rass_min')->nullable();
                $t->tinyInteger('rass_max')->nullable();
                $t->string('goals', 500)->nullable();
                $t->dateTime('started_at');
                $t->unsignedInteger('started_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->unsignedInteger('ended_by')->nullable();
                $t->string('end_why', 8)->nullable();                // IntensiveCare::ENDS, or died | left with the stay
                $t->string('end_note', 300)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('icu_orders')) {
            Schema::create('icu_orders', function (Blueprint $t) use ($base) { // what the doctor asks of the breathing machine; the last one counts
                $base($t);
                $t->unsignedBigInteger('stay_id')->index();
                $t->string('mode', 6);                               // IntensiveCare::MODES, or none: breathes alone
                $t->unsignedSmallInteger('vt')->nullable();
                $t->unsignedTinyInteger('rate')->nullable();
                $t->unsignedTinyInteger('peep')->nullable();
                $t->unsignedTinyInteger('ps')->nullable();
                $t->unsignedTinyInteger('pinsp')->nullable();
                $t->unsignedTinyInteger('fio2')->nullable();
                $t->string('note', 300)->nullable();
                $t->string('why', 190)->nullable();
                $t->unsignedInteger('ordered_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('icu_hours')) {
            Schema::create('icu_hours', function (Blueprint $t) use ($base) {
                $base($t);
                $t->unsignedBigInteger('stay_id');
                $t->dateTime('at');
                $t->unsignedBigInteger('nursing_vital_id')->nullable()->index();
                $t->unsignedBigInteger('coma_score_id')->nullable();
                $t->unsignedBigInteger('fluid_entry_id')->nullable();
                $t->unsignedSmallInteger('map')->nullable();
                $t->boolean('map_read')->default(false);             // read on the monitor, not counted from the pressure
                $t->tinyInteger('rass')->nullable();
                $t->unsignedSmallInteger('urine_ml')->nullable();
                $t->string('mode', 6)->nullable();
                $t->unsignedSmallInteger('vt')->nullable();
                $t->unsignedTinyInteger('rate')->nullable();
                $t->unsignedTinyInteger('peep')->nullable();
                $t->unsignedTinyInteger('ps')->nullable();
                $t->unsignedTinyInteger('pinsp')->nullable();
                $t->unsignedTinyInteger('fio2')->nullable();
                $t->unsignedTinyInteger('plateau')->nullable();
                $t->unsignedTinyInteger('peak')->nullable();
                $t->unsignedTinyInteger('etco2')->nullable();
                $t->unsignedTinyInteger('cuff')->nullable();
                $t->string('care', 80)->nullable();                  // IntensiveCare::CARE
                $t->string('note', 500)->nullable();
                $t->unsignedInteger('written_by')->nullable();
                $t->string('token', 40)->nullable()->unique('icu_hours_token_unique');
                $t->text('was')->nullable();                         // crossed out: the vital signs that went with it
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_why', 190)->nullable();
                $t->timestamps();
                $t->index(['stay_id', 'at']);
            });
        }
        if (! Schema::hasTable('icu_lines')) {
            Schema::create('icu_lines', function (Blueprint $t) use ($base) { // tube, catheters, drains: how long each has been in
                $base($t);
                $t->unsignedBigInteger('stay_id')->index();
                $t->string('kind', 8);                               // IntensiveCare::LINES
                $t->string('detail', 120)->nullable();
                $t->dateTime('put_at');
                $t->unsignedInteger('put_by')->nullable();
                $t->dateTime('out_at')->nullable();
                $t->unsignedInteger('out_by')->nullable();
                $t->string('out_why', 8)->nullable();                // IntensiveCare::OUTS
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('icu_pumps')) {
            Schema::create('icu_pumps', function (Blueprint $t) use ($base) { // a medicine on a syringe pump: its speed is the one of the drip
                $base($t);
                $t->unsignedBigInteger('stay_id')->index();
                $t->unsignedBigInteger('fluid_drip_id')->index();
                $t->string('drug', 100);
                $t->decimal('amount', 9, 2);                         // in the syringe, mg (units for insulin and heparin)
                $t->string('unit', 8);                               // IntensiveCare::UNITS
                $t->decimal('kg', 5, 1)->nullable();
                $t->string('why', 190)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('icu_days')) {
            Schema::create('icu_days', function (Blueprint $t) use ($base) { // the list of the day
                $base($t);
                $t->unsignedBigInteger('stay_id');
                $t->date('day');
                $t->text('items');
                $t->string('plan', 1000)->nullable();
                $t->unsignedInteger('written_by')->nullable();
                $t->timestamps();
                $t->unique(['stay_id', 'day'], 'icu_days_number_unique');
            });
        }
    }

    public function down()
    {
        foreach (['icu_days', 'icu_pumps', 'icu_lines', 'icu_hours', 'icu_orders', 'icu_stays'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
