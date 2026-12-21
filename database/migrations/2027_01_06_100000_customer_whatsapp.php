<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: the receipt of a sale and each payment received, sent to the customer on WhatsApp
 * (App\Utils\CustomerWhatsApp). One settings row per business; the messages sent through the
 * business's WhatsApp account are logged with the sale and the payment they speak of.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('customer_wa_settings')) {
            Schema::create('customer_wa_settings', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('business_id')->unique();
                $t->text('settings')->nullable();
                $t->timestamps();
            });
        }
        Schema::table('clinic_whatsapp_messages', function (Blueprint $t) {
            if (! Schema::hasColumn('clinic_whatsapp_messages', 'transaction_id')) {
                $t->unsignedInteger('transaction_id')->nullable()->index();
            }
            if (! Schema::hasColumn('clinic_whatsapp_messages', 'transaction_payment_id')) {
                $t->unsignedInteger('transaction_payment_id')->nullable()->index();
            }
        });
    }

    public function down()
    {
        Schema::table('clinic_whatsapp_messages', function (Blueprint $t) {
            foreach (['transaction_id', 'transaction_payment_id'] as $c) {
                if (Schema::hasColumn('clinic_whatsapp_messages', $c)) {
                    $t->dropIndex([$c]);
                    $t->dropColumn($c);
                }
            }
        });
        Schema::dropIfExists('customer_wa_settings');
    }
};
