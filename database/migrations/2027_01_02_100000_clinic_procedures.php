<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: procedures done in the room (App\Utils\ClinicProcedures) - an endoscopy, a hearing test, stitches - which
 * are not lab tests: the shared list, what each clinic does at its price, and what was done for a patient (billed on
 * the visit, findings written by the doctor). The shared list of tests and scans gains its missing entries too.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('shared_procedures')) {
            Schema::create('shared_procedures', function (Blueprint $t) {
                $t->increments('id');
                $t->string('code', 30)->unique();
                $t->string('name_en', 191);
                $t->string('name_fr', 191);
                $t->string('specialty', 30)->index();
                $t->string('kw', 500)->nullable();
                $t->unsignedInteger('sort')->default(0);
                $t->boolean('is_active')->default(1);
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('clinic_procedures')) {
            Schema::create('clinic_procedures', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('shared_id')->nullable();
                $t->string('name', 191);
                $t->string('code', 50)->nullable();
                $t->string('specialty', 30)->nullable();
                $t->decimal('fee', 22, 4)->default(0);
                $t->boolean('is_active')->default(1);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index(['business_id', 'is_active']);
                $t->index(['business_id', 'shared_id']);
            });
        }
        if (! Schema::hasTable('patient_procedures')) {
            Schema::create('patient_procedures', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('consultation_id')->nullable();
                $t->unsignedBigInteger('visit_id')->nullable();
                $t->unsignedInteger('contact_id');
                $t->unsignedInteger('clinic_procedure_id')->nullable();
                $t->string('name', 191);
                $t->decimal('fee', 22, 4)->default(0);
                $t->unsignedInteger('transaction_id')->nullable();
                $t->text('findings')->nullable();
                $t->unsignedInteger('done_by')->nullable();
                $t->dateTime('done_at');
                // moved from a lab request where it had been entered as a lab test
                $t->unsignedBigInteger('from_lab_request_id')->nullable();
                $t->string('from_lab_ref', 50)->nullable();
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_reason', 500)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'done_at']);
                $t->index('consultation_id');
                $t->index('contact_id');
                $t->index('transaction_id');
            });
        }

        \App\Utils\ClinicProcedures::sync();
        if (Schema::hasTable('shared_lab_tests')) {
            \App\Utils\SharedTests::sync();   // the tests and scans added to the shared list
        }
    }

    public function down()
    {
        Schema::dropIfExists('patient_procedures');
        Schema::dropIfExists('clinic_procedures');
        Schema::dropIfExists('shared_procedures');
    }
};
