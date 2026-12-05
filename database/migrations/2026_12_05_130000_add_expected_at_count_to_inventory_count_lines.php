<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova (safety step 4): what the system held for a count line at the moment it was counted. A sale made
 * while the count goes on has already taken the stock out of the system; measuring the count against the
 * snapshot taken at the start counted that sale a second time as a shortage. Null = not known (lines counted
 * before this column): the start snapshot is used, as before.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('inventory_count_session_lines', 'expected_at_count')) {
            Schema::table('inventory_count_session_lines', function (Blueprint $table) {
                $table->decimal('expected_at_count', 22, 4)->nullable()->after('theoretical_at_start');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('inventory_count_session_lines', 'expected_at_count')) {
            Schema::table('inventory_count_session_lines', function (Blueprint $table) {
                $table->dropColumn('expected_at_count');
            });
        }
    }
};
