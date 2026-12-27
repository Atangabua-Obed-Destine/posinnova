<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: before an operation (App\Utils\SurgeryPlan): the operations asked by the doctors and waiting for a
 * day, and the visits of the anaesthetist.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('surgery_asks')) {
            Schema::create('surgery_asks', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedBigInteger('visit_id')->nullable();
                $t->unsignedBigInteger('admission_id')->nullable();
                $t->unsignedBigInteger('consultation_id')->nullable()->index();
                $t->unsignedBigInteger('procedure_id')->nullable();   // null: not on the list of operations yet
                $t->string('procedure_name', 191);
                $t->string('side', 10)->nullable();
                $t->string('urgency', 12)->default('planned');
                $t->string('diagnosis', 250)->nullable();
                $t->string('note', 1000)->nullable();
                $t->string('status', 10)->default('open');            // open | booked | dropped
                $t->string('waiting', 20)->nullable();                // what we wait for: money, tests, the patient...
                $t->string('waiting_note', 250)->nullable();
                $t->date('call_on')->nullable();                      // ask the patient again on
                $t->unsignedBigInteger('theatre_booking_id')->nullable()->index();
                $t->string('drop_reason', 20)->nullable();
                $t->string('drop_note', 250)->nullable();
                $t->unsignedBigInteger('asked_by')->nullable();
                $t->dateTime('asked_at');
                $t->dateTime('closed_at')->nullable();
                $t->unsignedBigInteger('closed_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'status']);
            });
        }
        if (! Schema::hasTable('anaesthesia_visits')) {
            Schema::create('anaesthesia_visits', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedBigInteger('theatre_booking_id')->nullable()->index();
                $t->unsignedBigInteger('surgery_ask_id')->nullable()->index(); // seen before the day was chosen
                $t->unsignedBigInteger('procedure_id')->nullable();   // another operation since: the visit is to do again
                $t->text('answers');                                  // what was asked and found (App\Utils\SurgeryPlan::readVisit)
                $t->unsignedTinyInteger('asa');
                $t->boolean('difficult')->default(0);                 // a difficult airway is expected
                $t->string('anaesthesia', 20);
                $t->unsignedTinyInteger('blood_units')->default(0);
                $t->unsignedTinyInteger('no_food')->nullable();       // hours before the operation
                $t->unsignedTinyInteger('no_water')->nullable();
                $t->string('medicines_note', 1000)->nullable();       // his medicines: which to take, which to stop
                $t->string('orders', 1000)->nullable();               // for the ward, before he goes to the theatre
                $t->string('decision', 10);                           // fit | fit_if | later | no
                $t->string('decision_note', 500)->nullable();
                $t->date('again_on')->nullable();
                $t->dateTime('cond_done_at')->nullable();             // "yes, when..." : it is done
                $t->unsignedBigInteger('cond_done_by')->nullable();
                $t->string('why_anyway', 190)->nullable();
                $t->unsignedInteger('fee_transaction_id')->nullable();
                $t->dateTime('done_at');
                $t->unsignedBigInteger('done_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('anaesthesia_visits');
        Schema::dropIfExists('surgery_asks');
    }
};
