<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Meta refuses a PIN inside a Utility template (INCORRECT_CATEGORY): a code goes in its own
 * Authentication template ("{{1}} is your verification code", with a Copy code button). The patient's
 * first PIN is temporary (he replaces it at his first sign-in), so it is sent as that code, right after
 * the Utility message (portal address and file number). tpl_portal_code names that template.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('clinic_whatsapp_accounts', function (Blueprint $table) {
            if (! Schema::hasColumn('clinic_whatsapp_accounts', 'tpl_portal_code')) {
                $table->string('tpl_portal_code', 100)->default('posinnova_portal_code')->after('tpl_portal_access');
            }
        });
    }

    public function down()
    {
        Schema::table('clinic_whatsapp_accounts', function (Blueprint $table) {
            if (Schema::hasColumn('clinic_whatsapp_accounts', 'tpl_portal_code')) {
                $table->dropColumn('tpl_portal_code');
            }
        });
    }
};
