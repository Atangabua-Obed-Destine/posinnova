<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Portal PINs are made by the system (never typed by reception). A PIN made by the system is
 * temporary: at the next sign-in the patient chooses his own before anything else. PINs that
 * exist already stay as they are (not temporary), so nobody is surprised.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('patient_details', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_details', 'portal_pin_temporary')) {
                $table->boolean('portal_pin_temporary')->default(0)->after('portal_pin_set_at');
            }
        });
    }

    public function down()
    {
        Schema::table('patient_details', function (Blueprint $table) {
            if (Schema::hasColumn('patient_details', 'portal_pin_temporary')) {
                $table->dropColumn('portal_pin_temporary');
            }
        });
    }
};
