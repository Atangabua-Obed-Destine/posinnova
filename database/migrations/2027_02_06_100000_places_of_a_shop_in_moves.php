<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Goods between shops go to one place (business location) of the other shop; and the contract the owner's console speaks. */
return new class extends Migration
{
    public function up()
    {
        Schema::table('sister_moves', function (Blueprint $t) {
            if (! Schema::hasColumn('sister_moves', 'to_place')) {
                $t->text('from_place')->nullable();   // {id, name} as the shop that sends calls it
                $t->text('to_place')->nullable();     // {id, name} as the shop that receives calls it
            }
        });
        Schema::table('edutrustpay_settings', function (Blueprint $t) {
            if (! Schema::hasColumn('edutrustpay_settings', 'console_version')) {
                $t->string('console_version', 10)->nullable();
            }
        });
    }

    public function down()
    {
        Schema::table('sister_moves', fn (Blueprint $t) => $t->dropColumn(['from_place', 'to_place']));
        Schema::table('edutrustpay_settings', fn (Blueprint $t) => $t->dropColumn('console_version'));
    }
};
