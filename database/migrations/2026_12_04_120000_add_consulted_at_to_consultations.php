<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * When the patient was seen, apart from when the consultation was typed in (created_at): a doctor who saw patients
 * without the system records them later, dated the day they were seen, so every report and the Ministry's monthly
 * report count them on that day. Existing consultations were typed as they happened: seen = created.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('consultations', 'consulted_at')) {
            Schema::table('consultations', function (Blueprint $table) {
                $table->dateTime('consulted_at')->nullable()->after('status');
                $table->index(['business_id', 'consulted_at'], 'consultations_business_consulted_at');
            });
        }
        DB::table('consultations')->whereNull('consulted_at')->update(['consulted_at' => DB::raw('created_at')]);
    }

    public function down()
    {
        if (Schema::hasColumn('consultations', 'consulted_at')) {
            Schema::table('consultations', function (Blueprint $table) {
                $table->dropIndex('consultations_business_consulted_at');
                $table->dropColumn('consulted_at');
            });
        }
    }
};
