<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A warehouse beside the shops of one owner (App\Utils\Warehouse): what each shop sells, so that the warehouse knows what to
 * send where; who ordered a movement (the owner, from the console); goods entered from the paper before the message came.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('sister_stock', function (Blueprint $t) {
            if (! Schema::hasColumn('sister_stock', 'sold_30')) {
                $t->decimal('sold_30', 22, 4)->nullable();      // told to a warehouse only; null: not told
                $t->decimal('sold_90', 22, 4)->nullable();
                $t->decimal('on_order', 22, 4)->nullable();
            }
        });
        Schema::table('sister_moves', function (Blueprint $t) {
            if (! Schema::hasColumn('sister_moves', 'origin')) {
                $t->string('origin', 10)->nullable();           // owner: ordered from the console, not by one of the two shops
                $t->string('code', 12)->nullable();             // of the delivery note typed by hand (state "early")
                $t->text('early')->nullable();                  // {sku: quantity} put in stock from the paper, before the message
            }
        });
    }

    public function down()
    {
        DB::table('sister_moves')->where('state', 'early')->delete();
        Schema::table('sister_stock', fn (Blueprint $t) => $t->dropColumn(['sold_30', 'sold_90', 'on_order']));
        Schema::table('sister_moves', fn (Blueprint $t) => $t->dropColumn(['origin', 'code', 'early']));
    }
};
