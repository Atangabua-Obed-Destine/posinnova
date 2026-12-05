<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a new patient booking online gives the sex and the date of birth (or an age, then an estimate),
 * which go into the file when reception registers them.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('clinic_appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_appointments', 'guest_sex')) {
                $table->string('guest_sex', 10)->nullable()->after('guest_dob');
                $table->boolean('guest_dob_estimated')->default(0)->after('guest_sex');
            }
        });
    }

    public function down()
    {
        Schema::table('clinic_appointments', function (Blueprint $table) {
            if (Schema::hasColumn('clinic_appointments', 'guest_sex')) {
                $table->dropColumn(['guest_sex', 'guest_dob_estimated']);
            }
        });
    }
};
