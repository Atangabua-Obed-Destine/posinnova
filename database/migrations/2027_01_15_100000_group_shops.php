<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Several shops of one owner, each on its own install (contract 1.11): what each shop knows of its sister shops
 * (their stock, quantities only) and the goods moving between them. The console passes the messages on; every shop
 * changes only its own stock.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('edutrustpay_settings', function (Blueprint $t) {
            if (! Schema::hasColumn('edutrustpay_settings', 'group_state')) {
                $t->string('group_state', 20)->nullable();          // on | trade_only (stock not shared) | unsupported
                $t->timestamp('group_checked_at')->nullable();      // last time the console answered (or refused) the group questions
                $t->text('sisters')->nullable();                    // [{ref, name, as_of}]
                $t->string('trade_hash', 64)->nullable();
                $t->timestamp('trade_sent_at')->nullable();
                $t->date('trade_full_on')->nullable();              // the night the last 31 days were sent again
                $t->date('trade_backfilled_on')->nullable();        // the months before, looked at again each week
                $t->string('stock_hash', 64)->nullable();
                $t->timestamp('stock_sent_at')->nullable();
            }
        });

        if (! Schema::hasTable('sister_stock')) {
            Schema::create('sister_stock', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('ref', 64);
                $t->string('sku', 64);
                $t->string('name', 191)->nullable();
                $t->decimal('qty', 22, 4)->default(0);
                $t->unique(['business_id', 'ref', 'sku'], 'sister_stock_unique');
                $t->index(['business_id', 'sku'], 'sister_stock_sku');
            });
        }

        if (! Schema::hasTable('sister_moves')) {
            Schema::create('sister_moves', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->uuid('uuid');
                $t->string('kind', 10);                             // send | ask (who started it)
                $t->string('direction', 5);                         // out: goods leave this shop | in: they come here
                $t->string('state', 12);                            // asked | refused | sent | received | cancelled
                $t->string('sister_ref', 64);
                $t->string('sister_name', 191)->nullable();
                $t->unsignedInteger('location_id')->nullable();     // this shop's own place the goods leave or enter
                $t->unsignedInteger('transaction_id')->nullable();  // this shop's stock record (sell_transfer or purchase_transfer)
                $t->text('note')->nullable();                       // the last word said about it
                $t->longText('lines');                              // [{sku, name, unit, category, qty, cost, price, received_qty}]
                $t->string('by_staff', 120)->nullable();            // staff number of who acted last, on either side
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamp('asked_at')->nullable();
                $t->timestamp('sent_at')->nullable();
                $t->timestamp('received_at')->nullable();
                $t->timestamp('closed_at')->nullable();             // refused or cancelled
                $t->boolean('synced')->default(false);              // the console has this shop's last word
                $t->string('sync_error', 191)->nullable();
                $t->string('remote_updated_at', 32)->nullable();
                $t->timestamp('seen_at')->nullable();               // a refusal or a loss on the road, seen by someone here
                $t->timestamps();
                $t->unique(['business_id', 'uuid'], 'sister_moves_unique');
                $t->index(['business_id', 'state', 'direction'], 'sister_moves_open');
                $t->index('transaction_id', 'sister_moves_tx');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('sister_moves');
        Schema::dropIfExists('sister_stock');
        DB::table('edutrustpay_outbox')->whereIn('kind', ['trade', 'stock', 'move'])->delete();
        Schema::table('edutrustpay_settings', function (Blueprint $t) {
            $t->dropColumn(['group_state', 'group_checked_at', 'sisters', 'trade_hash', 'trade_sent_at', 'trade_full_on', 'trade_backfilled_on', 'stock_hash', 'stock_sent_at']);
        });
    }
};
