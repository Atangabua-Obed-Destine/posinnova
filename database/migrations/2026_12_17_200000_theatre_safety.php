<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: an operation step by step (App\Utils\TheatreSafety): consent, ready on the ward, the three checks
 * of the World Health Organization, recovery, the operating report, the team, the readings, notes added after.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('theatre_bookings', 'urgency')) {
            Schema::table('theatre_bookings', function (Blueprint $t) {
                $t->string('urgency', 12)->default('planned'); // planned | urgent | emergency
                $t->string('room', 60)->nullable();
                $t->string('side', 10)->nullable();            // left | right | both | none
                $t->string('diagnosis', 255)->nullable();      // why the operation
                $t->unsignedSmallInteger('est_minutes')->nullable();
                $t->string('anaesthesia', 20)->nullable();     // general | spinal | epidural | block | sedation | local
                $t->unsignedTinyInteger('blood_units')->default(0); // to keep ready
                $t->string('consent_by', 20)->nullable();      // patient | parent | spouse | relative | guardian | doctors | refused
                $t->string('consent_name', 150)->nullable();
                $t->string('consent_note', 255)->nullable();
                $t->dateTime('consent_at')->nullable();
                $t->unsignedBigInteger('consent_recorded_by')->nullable();
                $t->string('outcome', 12)->nullable();         // done | stopped | died
                $t->decimal('charged_amount', 22, 4)->nullable(); // what was billed, when the operation was stopped early
                $t->text('complications')->nullable();
                $t->unsignedInteger('blood_loss')->nullable(); // ml
                $t->string('specimens', 255)->nullable();
                $t->string('done_name', 191)->nullable();      // the operation really done, when it differs
                $t->dateTime('reported_at')->nullable();
                $t->unsignedBigInteger('reported_by')->nullable();
                $t->string('cancel_reason', 20)->nullable();
                $t->string('cancel_note', 255)->nullable();
                $t->dateTime('cancelled_at')->nullable();
                $t->unsignedBigInteger('cancelled_by')->nullable();
            });
            // what was finished before has its notes as they are: no report is asked for it
            DB::table('theatre_bookings')->where('status', 'completed')->update(['outcome' => 'done', 'reported_at' => DB::raw('COALESCE(ended_at, updated_at, scheduled_at)')]);
        }
        if (! Schema::hasTable('theatre_checks')) {
            Schema::create('theatre_checks', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('theatre_booking_id');
                $t->string('step', 12);                        // ready | sign_in | time_out | sign_out | recovery
                $t->text('answers')->nullable();               // {item: answer}
                $t->text('notes')->nullable();                 // {item: what was said}
                $t->string('why_anyway', 191)->nullable();     // gone on although something was not right
                $t->boolean('skipped')->default(0);            // a life in danger: started without this check
                $t->dateTime('done_at');
                $t->unsignedBigInteger('done_by')->nullable();
                $t->timestamps();
                $t->unique(['theatre_booking_id', 'step']);    // once, even when two people press together
                $t->index('business_id');
            });
        }
        if (! Schema::hasTable('theatre_team')) {
            Schema::create('theatre_team', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->string('role', 15);                        // assistant | scrub | circulating
                $t->unsignedBigInteger('user_id')->nullable();
                $t->string('name', 150)->nullable();           // somebody without an account
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('theatre_readings')) {
            Schema::create('theatre_readings', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->dateTime('taken_at');
                $t->unsignedSmallInteger('bp_systolic')->nullable();
                $t->unsignedSmallInteger('bp_diastolic')->nullable();
                $t->unsignedSmallInteger('pulse')->nullable();
                $t->unsignedSmallInteger('spo2')->nullable();
                $t->unsignedSmallInteger('respiratory_rate')->nullable();
                $t->decimal('temperature', 4, 1)->nullable();
                $t->string('given', 255)->nullable();          // medicine, fluid, blood given then
                $t->unsignedBigInteger('recorded_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('theatre_notes')) {
            Schema::create('theatre_notes', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->string('kind', 10)->default('note');       // note | moved
                $t->string('reason', 20)->nullable();          // moved: why
                $t->text('body')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down()
    {
        foreach (['theatre_notes', 'theatre_readings', 'theatre_team', 'theatre_checks'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('theatre_bookings', fn (Blueprint $t) => $t->dropColumn(['urgency', 'room', 'side', 'diagnosis', 'est_minutes', 'anaesthesia', 'blood_units', 'consent_by', 'consent_name', 'consent_note', 'consent_at',
            'consent_recorded_by', 'outcome', 'charged_amount', 'complications', 'blood_loss', 'specimens', 'done_name', 'reported_at', 'reported_by', 'cancel_reason', 'cancel_note', 'cancelled_at', 'cancelled_by']));
    }
};
