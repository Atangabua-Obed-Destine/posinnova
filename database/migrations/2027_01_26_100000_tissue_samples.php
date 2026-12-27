<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova theatre: the pieces taken in an operation (App\Utils\TissueCare): written, sent to a laboratory here or
 * elsewhere, and followed until the surgeon has read the result and the patient has been told.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('tissue_samples')) {
            return;
        }
        Schema::create('tissue_samples', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('contact_id')->index();
            $t->unsignedBigInteger('theatre_booking_id')->index();
            $t->unsignedBigInteger('doctor_id')->nullable()->index();      // who must read the result
            $t->string('ref_no', 40)->nullable();                          // on the label of the pot
            $t->string('piece', 150);
            $t->unsignedTinyInteger('pots')->default(1);
            $t->string('plan', 10)->default('lab');                        // lab | family | destroy
            $t->string('exam', 10)->nullable();                            // App\Utils\TissueCare::EXAMS
            $t->string('kept_in', 10)->nullable();                         // App\Utils\TissueCare::KEPT
            $t->string('looking', 500)->nullable();
            $t->boolean('worry')->default(0);                              // it may be a cancer
            $t->dateTime('taken_at');
            $t->unsignedBigInteger('written_by')->nullable();

            $t->dateTime('sent_at')->nullable();
            $t->unsignedBigInteger('sent_by')->nullable();
            $t->string('carrier', 120)->nullable();
            $t->string('carrier_phone', 30)->nullable();
            $t->date('expected_on')->nullable();
            $t->unsignedBigInteger('lab_request_id')->nullable()->index(); // done here
            $t->unsignedInteger('outside_test_id')->nullable()->index();   // done elsewhere

            $t->string('given_to', 150)->nullable();                       // given to the family
            $t->dateTime('given_at')->nullable();
            $t->unsignedBigInteger('given_by')->nullable();

            $t->string('finding', 12)->nullable();                         // App\Utils\TissueCare::FINDINGS
            $t->string('next_words', 500)->nullable();
            $t->dateTime('read_at')->nullable();
            $t->unsignedBigInteger('read_by')->nullable();
            $t->string('told_who', 10)->nullable();                        // patient | family
            $t->string('told_name', 150)->nullable();
            $t->dateTime('told_at')->nullable();
            $t->unsignedBigInteger('told_by')->nullable();

            $t->string('close_reason', 12)->nullable();                    // App\Utils\TissueCare::CLOSE
            $t->string('close_note', 250)->nullable();
            $t->dateTime('closed_at')->nullable();
            $t->unsignedBigInteger('closed_by')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'closed_at', 'told_at']);
            $t->index(['business_id', 'taken_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('tissue_samples');
    }
};
