<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The patient's portal access on WhatsApp: when a patient's file is opened (or reception gives
 * a new PIN), the portal address, file number and PIN go to the patient's WhatsApp. Its own
 * utility template (tpl_portal_access); on by default, it only sends once the clinic has it
 * approved in Meta and the patient agreed to WhatsApp messages.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('clinic_whatsapp_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_whatsapp_accounts', 'tpl_portal_access')) {
                $table->string('tpl_portal_access', 100)->default('posinnova_portal_access')->after('tpl_doctor_update');
            }
            if (! Schema::hasColumn('clinic_whatsapp_accounts', 'send_portal_access')) {
                $table->boolean('send_portal_access')->default(1)->after('send_doctor_update');
            }
        });
    }

    public function down()
    {
        Schema::table('clinic_whatsapp_accounts', function (Blueprint $table) {
            foreach (['tpl_portal_access', 'send_portal_access'] as $c) {
                if (Schema::hasColumn('clinic_whatsapp_accounts', $c)) {
                    $table->dropColumn($c);
                }
            }
        });
    }
};
