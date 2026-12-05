<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a patient booking online says whether the clinic may answer on WhatsApp (and in which language);
 * when reception approves the request, the file gets that consent, so the confirmation is sent automatically.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('clinic_appointments', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_appointments', 'guest_whatsapp')) {
                $table->boolean('guest_whatsapp')->nullable()->after('guest_dob_estimated');
                $table->string('guest_language', 5)->nullable()->after('guest_whatsapp');
            }
        });
    }

    public function down()
    {
        Schema::table('clinic_appointments', function (Blueprint $table) {
            if (Schema::hasColumn('clinic_appointments', 'guest_whatsapp')) {
                $table->dropColumn(['guest_whatsapp', 'guest_language']);
            }
        });
    }
};
