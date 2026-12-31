<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PosInnova hospital: a patient sent to another hospital, and what became of them (App\Utils\HospitalReferrals). */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('hospital_referrals')) {
            return;
        }
        Schema::create('hospital_referrals', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('business_id');                 // who sends
            $table->unsignedInteger('contact_id');                  // the patient, in the hospital that sends
            $table->unsignedBigInteger('document_id');              // the referral letter (clinic_documents)
            $table->unsignedInteger('sent_by');
            $table->string('patient_phone', 40)->nullable();
            $table->unsignedInteger('guide_id')->nullable();
            $table->unsignedInteger('place_id')->nullable();
            $table->unsignedInteger('to_business_id')->nullable();  // when that hospital is on this system
            $table->string('to_name', 150);
            $table->string('to_phone', 40)->nullable();
            $table->string('service', 30)->nullable();
            $table->string('own_name', 100)->nullable();
            $table->string('urgency', 10);                          // routine | urgent | emergency
            $table->unsignedInteger('doctor_id')->nullable();       // of the hospital that receives
            $table->unsignedBigInteger('appointment_id')->nullable();
            $table->unsignedInteger('to_contact_id')->nullable();   // the file there
            $table->dateTime('given_at')->nullable();               // the time given on the page of the link
            $table->string('given_note', 300)->nullable();
            $table->timestamp('received_at')->nullable();
            $table->unsignedInteger('received_by')->nullable();
            $table->timestamp('came_at')->nullable();
            $table->timestamp('declined_at')->nullable();
            $table->string('declined_reason', 300)->nullable();
            $table->timestamp('cancelled_at')->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->unsignedBigInteger('answer_document_id')->nullable(); // the counter-referral of the other hospital
            $table->text('answer')->nullable();                     // or what was written on the page of the link
            $table->string('answer_by', 150)->nullable();
            $table->timestamp('answered_at')->nullable();
            $table->string('noted', 12)->nullable();                // the last state the person who sent it has seen
            $table->string('token', 48)->nullable()->unique();
            $table->string('code', 8)->nullable();                  // printed on the letter: opens it on the page of the link
            $table->unsignedSmallInteger('tries')->default(0);
            $table->timestamps();
            $table->index(['business_id', 'created_at'], 'href_business_index');
            $table->index(['to_business_id', 'created_at'], 'href_to_index');
            $table->index('contact_id', 'href_contact_index');
            $table->index('document_id', 'href_document_index');
            $table->index('appointment_id', 'href_appointment_index');
        });
    }

    public function down()
    {
        Schema::dropIfExists('hospital_referrals');
    }
};
