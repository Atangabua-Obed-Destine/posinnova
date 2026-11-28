<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A patient who is reached through someone else: a child, an elderly parent, a
 * disabled or very sick adult. The patient's mobile stays "the number we reach";
 * the contact person says WHO answers it (empty = the patient's own number).
 * An online request made for someone else keeps who made it and the patient's
 * birth date, so reception registers the right person.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('patient_details', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_details', 'contact_person_name')) {
                $table->string('contact_person_name', 150)->nullable()->after('next_of_kin_relationship');
            }
            if (! Schema::hasColumn('patient_details', 'contact_person_relationship')) {
                $table->string('contact_person_relationship', 50)->nullable()->after('contact_person_name');
            }
        });
        Schema::table('clinic_appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_appointments', 'booked_by_name')) {
                $table->string('booked_by_name', 150)->nullable()->after('guest_phone');
            }
            if (! Schema::hasColumn('clinic_appointments', 'booked_by_relationship')) {
                $table->string('booked_by_relationship', 50)->nullable()->after('booked_by_name');
            }
            if (! Schema::hasColumn('clinic_appointments', 'guest_dob')) {
                $table->date('guest_dob')->nullable()->after('booked_by_relationship');
            }
        });
    }

    public function down()
    {
        Schema::table('clinic_appointments', function (Blueprint $table) {
            foreach (['guest_dob', 'booked_by_relationship', 'booked_by_name'] as $c) {
                if (Schema::hasColumn('clinic_appointments', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
        Schema::table('patient_details', function (Blueprint $table) {
            foreach (['contact_person_relationship', 'contact_person_name'] as $c) {
                if (Schema::hasColumn('patient_details', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
