<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova online shop: a branch's products at a link (and a QR code in the shop), for businesses not on
 * E-Ride yet. The customer orders without an account and collects in the shop; the shop accepts first,
 * then the customer pays (Mobile Money through the business's own Fapshi account, or at the counter) and
 * the order is rung up on the POS like an E-Ride order.
 */
return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('online_shops')) {
            Schema::create('online_shops', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('location_id');
                $t->string('slug', 60)->unique();                   // /shop/{slug}
                $t->boolean('is_active')->default(false);           // the link works
                $t->boolean('paused')->default(false);              // the page shows, no new orders
                $t->string('catalogue', 10)->default('all');        // all | chosen (the "online" ticks)
                $t->string('welcome', 300)->nullable();
                $t->string('pickup_note', 300)->nullable();         // where to collect
                $t->string('phone', 30)->nullable();                // the shop's WhatsApp
                $t->boolean('show_low')->default(true);             // "only a few left"
                $t->unsignedSmallInteger('max_open')->default(3);   // open orders per phone
                $t->text('fapshi')->nullable();                     // encrypted {api_user, api_key}
                $t->timestamp('fapshi_ok_at')->nullable();
                $t->string('fapshi_code', 24)->nullable()->unique(); // in the webhook address
                $t->boolean('pay_online')->default(false);          // offer Mobile Money once accepted
                $t->string('pay_method', 40)->nullable();           // POS method for money paid online
                $t->unsignedInteger('next_number')->default(1);
                $t->timestamps();
                $t->unique(['business_id', 'location_id']);
            });
        }

        if (! Schema::hasTable('shop_orders')) {
            Schema::create('shop_orders', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('shop_id');
                $t->unsignedInteger('location_id');
                $t->unsignedInteger('number');
                $t->string('token', 48)->unique();                  // the customer's follow page
                $t->string('customer_name', 120);
                $t->string('phone', 30);
                $t->string('wa', 20)->nullable();                   // phone with the country code, digits only
                $t->unsignedInteger('contact_id')->nullable();
                $t->string('note', 500)->nullable();
                $t->string('lang', 2)->default('fr');
                $t->string('status', 12)->default('new');           // new | accepted | ready | collected | declined | cancelled
                $t->decimal('items_total', 22, 4)->default(0);      // what was asked
                $t->decimal('total', 22, 4)->default(0);            // what was accepted
                $t->string('pay_status', 12)->default('unpaid');    // unpaid | paid | refund_due | refunded
                $t->decimal('paid_amount', 22, 4)->default(0);
                $t->timestamp('paid_at')->nullable();
                $t->string('paid_medium', 30)->nullable();
                $t->unsignedInteger('transaction_id')->nullable()->index();
                $t->unsignedInteger('accepted_by')->nullable();
                $t->timestamp('accepted_at')->nullable();
                $t->string('staff_note', 300)->nullable();          // the shop's word to the customer
                $t->timestamp('seen_at')->nullable();
                $t->timestamp('ready_at')->nullable();
                $t->timestamp('collected_at')->nullable();
                $t->timestamp('declined_at')->nullable();
                $t->string('decline_reason', 300)->nullable();
                $t->timestamp('cancelled_at')->nullable();
                $t->boolean('cancelled_by_customer')->default(false);
                $t->timestamp('refunded_at')->nullable();
                $t->string('refund_ref', 80)->nullable();
                $t->string('ip', 45)->nullable();
                $t->timestamps();
                $t->index(['shop_id', 'status']);
                $t->index(['business_id', 'status']);
                $t->index(['shop_id', 'wa']);
                $t->unique(['shop_id', 'number']);
            });
        }

        if (! Schema::hasTable('shop_order_lines')) {
            Schema::create('shop_order_lines', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('order_id')->index();
                $t->unsignedInteger('variation_id');
                $t->unsignedInteger('product_id');
                $t->string('name', 255);
                $t->unsignedInteger('unit_id')->nullable();
                $t->string('unit', 60)->nullable();
                $t->unsignedInteger('sub_unit_id')->nullable();     // the published unit when it is a sub-unit
                $t->decimal('qty', 22, 4);
                $t->decimal('price', 22, 4);                        // tax included, per unit
                $t->decimal('qty_given', 22, 4)->nullable();        // set when the shop accepts
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('shop_payments')) {
            Schema::create('shop_payments', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('order_id')->index();
                $t->unsignedBigInteger('shop_id');
                $t->string('environment', 10);
                $t->string('external_id', 80)->unique();
                $t->string('trans_id', 80)->nullable()->index();
                $t->unsignedInteger('amount');
                $t->string('status', 16)->default('created');       // created | pending | successful | failed | expired | mismatched
                $t->string('medium', 30)->nullable();
                $t->text('link')->nullable();
                $t->json('raw')->nullable();
                $t->timestamp('paid_at')->nullable();
                $t->timestamp('last_checked_at')->nullable();
                $t->timestamps();
            });
        }

        if (Schema::hasTable('permissions') && ! DB::table('permissions')->where('name', 'shop.orders')->exists()) {
            DB::table('permissions')->insert(['name' => 'shop.orders', 'guard_name' => 'web', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('shop_payments');
        Schema::dropIfExists('shop_order_lines');
        Schema::dropIfExists('shop_orders');
        Schema::dropIfExists('online_shops');
        DB::table('permissions')->where('name', 'shop.orders')->delete();
    }
};
