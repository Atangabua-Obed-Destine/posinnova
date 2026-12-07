<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a counted line the approval did not apply, and why — the product was corrected again (another count,
 * a quick stock check) after the line was counted, so applying it would correct the same difference twice; or the
 * product no longer exists.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('inventory_count_session_lines', 'not_applied')) {
            Schema::table('inventory_count_session_lines', function (Blueprint $table) {
                $table->string('not_applied', 191)->nullable()->after('expected_at_count');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('inventory_count_session_lines', 'not_applied')) {
            Schema::table('inventory_count_session_lines', function (Blueprint $table) {
                $table->dropColumn('not_applied');
            });
        }
    }
};
