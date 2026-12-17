<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the medicine chart of a stay with due times (App\Utils\MedicineChart).
 * ward_medicines = what the patient must receive, from the doctor's prescription; medication_administrations (already
 * there) = what was given or not, now tied to the medicine and to the time it was due.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('ward_medicines')) {
            Schema::create('ward_medicines', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('admission_id');
                $t->unsignedInteger('contact_id');
                $t->unsignedBigInteger('consultation_prescription_id')->nullable()->index();
                $t->unsignedInteger('product_id')->nullable();
                $t->unsignedInteger('variation_id')->nullable();
                $t->string('drug_name', 191);
                $t->string('dose', 170)->nullable();
                $t->string('route', 60)->nullable();
                $t->string('frequency', 100)->nullable(); // as the doctor wrote it
                $t->text('instructions')->nullable();
                $t->string('kind', 10)->default('unset'); // times | once | prn | unset
                $t->string('times', 255)->nullable();     // JSON list of HH:MM
                $t->unsignedSmallInteger('every_days')->default(1);
                $t->decimal('gap_hours', 4, 1)->nullable(); // prn: hours to leave between two doses
                $t->dateTime('starts_at');                // the first dose
                $t->dateTime('ends_at')->nullable();      // the last dose, when the doctor gave a duration
                $t->string('status', 10)->default('active'); // active | stopped
                $t->dateTime('stopped_at')->nullable();
                $t->unsignedBigInteger('stopped_by')->nullable();
                $t->string('stop_reason', 30)->nullable();
                $t->string('stop_note', 255)->nullable();
                $t->unsignedBigInteger('replaced_by_id')->nullable();
                $t->unsignedBigInteger('ordered_by')->nullable(); // the doctor
                $t->boolean('by_word')->default(0);       // told to the nurse, not written: the doctor confirms after
                $t->dateTime('confirmed_at')->nullable();
                $t->unsignedBigInteger('confirmed_by')->nullable();
                $t->string('allergy_reason', 191)->nullable();
                $t->string('rx_sig', 32)->nullable();     // the prescription line as it was when put on the chart
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'status']);
                $t->index(['admission_id', 'status']);
            });
        }
        Schema::table('medication_administrations', function (Blueprint $t) {
            if (! Schema::hasColumn('medication_administrations', 'ward_medicine_id')) {
                $t->unsignedBigInteger('ward_medicine_id')->nullable()->index();
                $t->dateTime('due_at')->nullable();
                $t->string('slot_key', 60)->nullable()->unique(); // one record for one dose, even when two people press at once
                $t->string('reason', 30)->nullable();     // why it was not given
                $t->unsignedBigInteger('checked_by')->nullable(); // the colleague who checked a dangerous medicine
                $t->dateTime('voided_at')->nullable();
                $t->unsignedBigInteger('voided_by')->nullable();
                $t->string('void_reason', 255)->nullable();
            }
        });
        Schema::table('users', function (Blueprint $t) {
            if (! Schema::hasColumn('users', 'clinic_ward_id')) {
                $t->unsignedBigInteger('clinic_ward_id')->nullable(); // the ward this nurse works in (chosen on the medicine round)
            }
        });
    }

    public function down()
    {
        Schema::dropIfExists('ward_medicines');
        Schema::table('medication_administrations', function (Blueprint $t) {
            $t->dropColumn(['ward_medicine_id', 'due_at', 'slot_key', 'reason', 'checked_by', 'voided_at', 'voided_by', 'void_reason']);
        });
        Schema::table('users', fn (Blueprint $t) => $t->dropColumn('clinic_ward_id'));
    }
};
