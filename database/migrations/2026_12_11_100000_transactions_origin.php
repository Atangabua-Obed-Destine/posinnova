<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: where a sale was made (App\Utils\SaleOrigin): NULL = the till, or patient / hotel / pressing /
 * gym. Only a label: amounts, balances and the books do not change. Older bills are marked from the records
 * that point to them.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('transactions', 'origin')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->string('origin', 16)->nullable()->after('source');
                $table->index(['business_id', 'origin'], 'transactions_business_origin');
            });
        }
        \App\Utils\SaleOrigin::backfill();
    }

    public function down()
    {
        if (Schema::hasColumn('transactions', 'origin')) {
            Schema::table('transactions', function (Blueprint $table) {
                $table->dropIndex('transactions_business_origin');
                $table->dropColumn('origin');
            });
        }
    }
};
