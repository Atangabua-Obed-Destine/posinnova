<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two facts the Ministry's monthly report (RMA) asks for and the hospital did not record:
 * - how the baby was born: alive, stillborn fresh or stillborn macerated (until now every delivery
 *   counted as a live birth);
 * - whether a woman seen in consultation is pregnant (malaria and other lines are split for pregnant women).
 *   NULL = not asked; the antenatal register still tells it for women followed here.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('delivery_records') && ! Schema::hasColumn('delivery_records', 'baby_outcome')) {
            Schema::table('delivery_records', function (Blueprint $table) {
                $table->string('baby_outcome', 24)->default('alive')->after('baby_sex');
            });
        }
        if (Schema::hasTable('consultations') && ! Schema::hasColumn('consultations', 'pregnant')) {
            Schema::table('consultations', function (Blueprint $table) {
                $table->boolean('pregnant')->nullable()->after('vitals_spo2');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('delivery_records', 'baby_outcome')) {
            Schema::table('delivery_records', fn (Blueprint $t) => $t->dropColumn('baby_outcome'));
        }
        if (Schema::hasColumn('consultations', 'pregnant')) {
            Schema::table('consultations', fn (Blueprint $t) => $t->dropColumn('pregnant'));
        }
    }
};
