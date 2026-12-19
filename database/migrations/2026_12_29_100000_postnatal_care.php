<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: care after the birth (App\Utils\Postnatal). The checks of the mother and of each baby (the first
 * hours, then the visits of day 3, day 7-14 and week 6), and the end of the follow-up on the birth record.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('postnatal_checks')) {
            Schema::create('postnatal_checks', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('delivery_record_id'); // the mother: the first record of the birth; a baby: its own record
                $t->enum('who', ['mother', 'baby']);
                $t->unsignedInteger('contact_id')->nullable();
                $t->string('stage', 10); // day1 | day3 | day7 | week6 | other
                $t->dateTime('observed_at');
                // both
                $t->decimal('temperature', 4, 1)->nullable();
                $t->unsignedSmallInteger('pulse')->nullable(); // the baby's heart rate
                // the mother
                $t->unsignedSmallInteger('bp_systolic')->nullable();
                $t->unsignedSmallInteger('bp_diastolic')->nullable();
                $t->string('uterus', 10)->nullable();
                $t->string('bleeding', 10)->nullable();
                $t->string('lochia', 10)->nullable();
                $t->string('wound', 10)->nullable();
                $t->string('breasts', 12)->nullable();
                $t->string('urine', 4)->nullable();
                $t->boolean('headache')->nullable();
                $t->boolean('calf')->nullable();
                $t->string('mood', 10)->nullable();
                $t->string('fp_method', 12)->nullable();
                $t->boolean('iron')->nullable();
                // the baby
                $t->decimal('weight', 5, 3)->nullable(); // kg
                $t->unsignedSmallInteger('resp_rate')->nullable();
                $t->string('feeding', 10)->nullable();
                $t->string('activity', 10)->nullable();
                $t->boolean('convulsions')->nullable();
                $t->boolean('indrawing')->nullable();
                $t->string('cord', 14)->nullable();
                $t->string('jaundice', 10)->nullable();
                $t->string('eyes', 10)->nullable();
                $t->string('skin', 10)->nullable();
                $t->boolean('vit_k')->nullable();
                $t->boolean('eye_care')->nullable();
                $t->boolean('cord_care')->nullable();
                $t->boolean('bf_first_hour')->nullable();
                $t->boolean('skin_to_skin')->nullable();
                $t->string('note', 255)->nullable();
                $t->unsignedInteger('recorded_by')->nullable();
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_reason', 191)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'observed_at']);
                $t->index(['delivery_record_id', 'who']);
            });
        }
        Schema::table('delivery_records', function (Blueprint $t) {
            if (! Schema::hasColumn('delivery_records', 'pnc_ended_at')) {
                $t->dateTime('pnc_ended_at')->nullable();
                $t->string('pnc_end_reason', 20)->nullable();
                $t->string('pnc_end_note', 255)->nullable();
                $t->unsignedInteger('pnc_ended_by')->nullable();
            }
        });
    }

    public function down()
    {
        Schema::dropIfExists('postnatal_checks');
        Schema::table('delivery_records', function (Blueprint $t) {
            foreach (['pnc_ended_at', 'pnc_end_reason', 'pnc_end_note', 'pnc_ended_by'] as $c) {
                if (Schema::hasColumn('delivery_records', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
