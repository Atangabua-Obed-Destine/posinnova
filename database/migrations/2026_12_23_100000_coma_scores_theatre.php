<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PosInnova: a coma score taken in the theatre's recovery room belongs to its operation (App\Utils\TheatreSafety). */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('coma_scores') && ! Schema::hasColumn('coma_scores', 'theatre_booking_id')) {
            Schema::table('coma_scores', fn (Blueprint $t) => $t->unsignedBigInteger('theatre_booking_id')->nullable()->after('nursing_vital_id')->index());
        }
    }

    public function down()
    {
        if (Schema::hasColumn('coma_scores', 'theatre_booking_id')) {
            Schema::table('coma_scores', fn (Blueprint $t) => $t->dropColumn('theatre_booking_id'));
        }
    }
};
