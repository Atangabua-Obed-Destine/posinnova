<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: watching a labour (the WHO partograph, App\Utils\Partograph). One watch per labour, its checks one
 * by one (only what was measured), crossed out when entered by mistake, never deleted.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('labour_watches')) {
            Schema::create('labour_watches', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('contact_id')->index();            // the mother
                $t->unsignedInteger('antenatal_record_id')->nullable();
                $t->unsignedInteger('admission_id')->nullable();
                $t->unsignedInteger('delivery_record_id')->nullable(); // the birth, once recorded
                $t->unsignedInteger('doctor_id')->nullable();          // the doctor called when something is wrong (none: every doctor)
                $t->string('ref_no', 30)->nullable();
                $t->dateTime('started_at');                            // admitted in labour
                $t->unsignedTinyInteger('gravida')->nullable();
                $t->unsignedTinyInteger('para')->nullable();
                $t->unsignedTinyInteger('gest_weeks')->nullable();
                $t->dateTime('membranes_at')->nullable();              // waters broke
                $t->string('risks', 255)->nullable();                  // previous caesarean, twins, pre-eclampsia ...
                $t->enum('status', ['open', 'delivered', 'referred', 'closed'])->default('open');
                $t->string('end_reason', 255)->nullable();
                $t->unsignedInteger('ended_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->unsignedInteger('created_by');
                $t->timestamps();
                $t->index(['business_id', 'status']);
            });
        }
        if (! Schema::hasTable('labour_checks')) {
            Schema::create('labour_checks', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('labour_watch_id')->index();
                $t->dateTime('observed_at');
                $t->unsignedSmallInteger('fhr')->nullable();                       // the baby's heart, a minute
                $t->string('liquor', 2)->nullable();                               // I intact, C clear, M meconium, B blood, A absent
                $t->unsignedTinyInteger('moulding')->nullable();                   // 0, 1 (+), 2 (++), 3 (+++)
                $t->decimal('dilatation', 3, 1)->nullable();                       // cm, 0-10
                $t->unsignedTinyInteger('descent')->nullable();                    // fifths of the head above the brim, 5-0
                $t->unsignedTinyInteger('contractions')->nullable();               // in 10 minutes
                $t->unsignedTinyInteger('contraction_sec')->nullable();            // 1 under 20 s, 2 20-40 s, 3 over 40 s
                $t->string('oxytocin', 40)->nullable();                            // units / drops a minute
                $t->string('drugs', 191)->nullable();                              // drugs and drips given
                $t->unsignedSmallInteger('pulse')->nullable();
                $t->unsignedSmallInteger('bp_systolic')->nullable();
                $t->unsignedSmallInteger('bp_diastolic')->nullable();
                $t->decimal('temperature', 4, 1)->nullable();
                $t->string('urine_protein', 4)->nullable();                        // 0 + ++ +++
                $t->string('urine_acetone', 4)->nullable();
                $t->unsignedSmallInteger('urine_ml')->nullable();
                $t->string('note', 255)->nullable();
                $t->unsignedInteger('recorded_by');
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_reason', 191)->nullable();
                $t->timestamps();
                $t->index(['labour_watch_id', 'observed_at']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('labour_checks');
        Schema::dropIfExists('labour_watches');
    }
};
