<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: lab tests and scans the doctor asks to be done in another facility (this one does not do them).
 * Not billed and not queued here; the patient takes a printed slip; the result is recorded when brought back
 * (who did it, when, the paper as a photo/PDF, the values). Partner facilities are each hospital's own short list.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('clinic_partner_facilities')) {
            Schema::create('clinic_partner_facilities', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('business_id')->index();
                $table->string('name', 150);
                $table->enum('does', ['lab', 'imaging', 'both'])->default('both');
                $table->string('town', 100)->nullable();
                $table->string('phone', 40)->nullable();
                $table->boolean('is_active')->default(1);
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('clinic_outside_tests')) {
            Schema::create('clinic_outside_tests', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('business_id')->index();
                $table->unsignedInteger('contact_id')->index();
                $table->unsignedInteger('visit_id')->nullable()->index();
                $table->unsignedInteger('consultation_id')->nullable()->index();
                $table->string('slip_no', 40)->index();
                $table->enum('kind', ['lab', 'imaging']);
                $table->unsignedInteger('lab_test_id')->nullable();
                $table->unsignedInteger('imaging_catalogue_id')->nullable();
                $table->string('name', 150);
                $table->text('clinical_notes')->nullable();
                $table->unsignedInteger('partner_facility_id')->nullable();
                $table->string('facility_name', 150)->nullable();       // where the doctor sends the patient
                $table->unsignedInteger('requested_by')->nullable();
                $table->dateTime('requested_at');
                $table->decimal('fee', 22, 4)->default(0);              // the slip fee, when the hospital charges one
                $table->unsignedInteger('fee_transaction_id')->nullable();
                $table->enum('status', ['awaited', 'received', 'cancelled'])->default('awaited');
                $table->string('done_at_facility', 150)->nullable();    // where it was actually done
                $table->date('result_date')->nullable();
                $table->text('result_text')->nullable();
                $table->string('result_flag', 20)->nullable();          // positive / negative / null
                $table->unsignedInteger('received_by')->nullable();
                $table->dateTime('received_at')->nullable();
                $table->string('cancel_reason', 255)->nullable();
                $table->unsignedInteger('cancelled_by')->nullable();
                $table->dateTime('cancelled_at')->nullable();
                $table->timestamps();
                $table->index(['business_id', 'status']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('clinic_outside_tests');
        Schema::dropIfExists('clinic_partner_facilities');
    }
};
