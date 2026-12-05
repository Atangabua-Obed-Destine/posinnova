<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova (safety checks, step 2): what someone went ahead with although the system warned it looked unusual
 * (App\Utils\Unusual): the warnings shown, who ticked "I have checked", and the reason given for serious ones.
 * Also antenatal_records.prior_visits: antenatal visits the woman had elsewhere before her first visit here,
 * so the visits here are numbered on from them (a woman with two visits elsewhere starts at ANC3, not ANC1).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('unusual_confirmations')) {
            Schema::create('unusual_confirmations', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('user_id')->nullable();
                $t->string('area', 40);           // health_indicators, console_send, matching, ...
                $t->string('subject', 120);       // what it was about (e.g. "2026-11 RMA2-2026")
                $t->text('warnings');             // JSON: [{code, text, serious}]
                $t->boolean('serious')->default(false);
                $t->text('reason')->nullable();
                $t->timestamp('created_at')->nullable();
                $t->index(['business_id', 'area', 'subject'], 'unusual_conf_lookup');
            });
        }
        if (Schema::hasTable('antenatal_records') && ! Schema::hasColumn('antenatal_records', 'prior_visits')) {
            Schema::table('antenatal_records', function (Blueprint $t) {
                $t->unsignedTinyInteger('prior_visits')->nullable()->after('para');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('unusual_confirmations');
        if (Schema::hasColumn('antenatal_records', 'prior_visits')) {
            Schema::table('antenatal_records', function (Blueprint $t) {
                $t->dropColumn('prior_visits');
            });
        }
    }
};
