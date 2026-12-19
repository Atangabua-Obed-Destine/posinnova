<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a result from elsewhere taken back - where its paper (photos, PDF) went: kept in the history, or moved to
 * another awaited test of the same patient (App\Utils\OutsideTests::undo).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('clinic_outside_amendments') && ! Schema::hasColumn('clinic_outside_amendments', 'paper_n')) {
            Schema::table('clinic_outside_amendments', function (Blueprint $table) {
                $table->unsignedSmallInteger('paper_n')->nullable()->after('reason');
                $table->unsignedBigInteger('paper_to')->nullable()->after('paper_n');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('clinic_outside_amendments', 'paper_n')) {
            Schema::table('clinic_outside_amendments', function (Blueprint $table) {
                $table->dropColumn(['paper_n', 'paper_to']);
            });
        }
    }
};
