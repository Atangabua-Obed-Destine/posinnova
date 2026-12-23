<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PosInnova: Mobile Money (Fapshi) payments of the businesses' own subscriptions. */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('subscription_payments')) {
            return;
        }
        Schema::create('subscription_payments', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedInteger('package_id');
            $t->unsignedInteger('user_id')->nullable();
            $t->unsignedInteger('subscription_id')->nullable()->index();   // the plan this payment gave
            $t->string('environment', 10);                                 // sandbox | live
            $t->string('external_id', 100)->unique();
            $t->string('trans_id', 100)->nullable()->index();
            $t->decimal('original_price', 22, 4)->default(0);
            $t->decimal('price', 22, 4)->default(0);                       // the plan, after the coupon
            $t->string('coupon_code', 191)->nullable();
            $t->unsignedInteger('fee')->default(0);                        // Mobile Money fee added on top
            $t->unsignedInteger('amount');                                 // what the payer is asked: price + fee
            $t->unsignedInteger('received')->nullable();
            // created | pending | successful | failed | expired | problem (money arrived but could not be used)
            $t->string('status', 12)->default('created')->index();
            $t->string('reason', 250)->nullable();
            $t->string('medium', 30)->nullable();
            $t->string('link', 500)->nullable();
            $t->json('raw')->nullable();
            $t->timestamp('paid_at')->nullable();
            $t->timestamp('last_checked_at')->nullable();
            $t->timestamp('handled_at')->nullable();                       // the administrator settled a problem
            $t->unsignedInteger('handled_by')->nullable();
            $t->string('handled_note', 250)->nullable();
            $t->timestamps();
        });
    }

    public function down()
    {
        Schema::dropIfExists('subscription_payments');
    }
};
