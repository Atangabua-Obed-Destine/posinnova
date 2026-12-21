<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hotel on WhatsApp (App\Utils\HotelWhatsApp, HotelWhatsAppBot):
 * - hotel_reservations: the guest's WhatsApp number and consent, the language of the messages,
 *   when each automatic message went, the deposit proof the guest sent, the rating after the stay;
 * - hotel_guest_requests: what a guest asks for over WhatsApp (towels, cleaning, laundry, food,
 *   late check-out, one more night, a message), routed to the right staff until done.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('hotel_reservations', 'wa_number')) {
            Schema::table('hotel_reservations', function (Blueprint $t) {
                $t->string('wa_number', 20)->nullable()->after('notes')->index();
                $t->boolean('wa_opt_in')->default(0)->after('wa_number');
                $t->string('wa_lang', 2)->nullable()->after('wa_opt_in');
                $t->dateTime('wa_confirmed_msg_at')->nullable();
                $t->dateTime('wa_reminded_at')->nullable();
                $t->dateTime('wa_welcomed_at')->nullable();
                $t->dateTime('wa_checkout_msg_at')->nullable();
                $t->dateTime('wa_thanked_at')->nullable();
                $t->dateTime('wa_cancel_msg_at')->nullable();
                $t->string('wa_pay_ref', 191)->nullable();      // the Mobile Money reference the guest typed
                $t->string('wa_pay_media', 191)->nullable();    // the screenshot the guest sent (storage path)
                $t->dateTime('wa_pay_at')->nullable();
                $t->unsignedTinyInteger('wa_rating')->nullable(); // 1-5, after the stay
                $t->string('wa_comment', 500)->nullable();
                $t->dateTime('wa_rated_at')->nullable();
                $t->dateTime('wa_rating_seen_at')->nullable();
            });
        }

        // the WhatsApp log knows the stay a hotel message was about (the stay page lists them)
        if (! Schema::hasColumn('clinic_whatsapp_messages', 'reservation_id')) {
            Schema::table('clinic_whatsapp_messages', function (Blueprint $t) {
                $t->unsignedInteger('reservation_id')->nullable()->index();
            });
        }

        if (! Schema::hasTable('hotel_guest_requests')) {
            Schema::create('hotel_guest_requests', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('reservation_id')->nullable()->index();
                $t->unsignedInteger('contact_id')->nullable();
                $t->unsignedInteger('room_id')->nullable();
                $t->string('wa_number', 20)->nullable();
                $t->string('kind', 20);              // towels | cleaning | supplies | laundry | food | late_checkout | extend | other | message | cancel
                $t->string('details', 500)->nullable();
                $t->text('data')->nullable();        // JSON: until (late check-out), nights + departure_was (extension), price
                $t->string('status', 12)->default('open'); // open | done | refused
                $t->string('answer', 500)->nullable();     // what the guest was told
                $t->boolean('answer_sent')->default(0);
                $t->unsignedInteger('done_by')->nullable();
                $t->dateTime('done_at')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'status']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('hotel_guest_requests');
        if (Schema::hasColumn('clinic_whatsapp_messages', 'reservation_id')) {
            Schema::table('clinic_whatsapp_messages', function (Blueprint $t) {
                $t->dropIndex(['reservation_id']);
                $t->dropColumn('reservation_id');
            });
        }
        if (Schema::hasColumn('hotel_reservations', 'wa_number')) {
            Schema::table('hotel_reservations', function (Blueprint $t) {
                $t->dropIndex(['wa_number']);
                $t->dropColumn(['wa_number', 'wa_opt_in', 'wa_lang', 'wa_confirmed_msg_at', 'wa_reminded_at', 'wa_welcomed_at', 'wa_checkout_msg_at',
                    'wa_thanked_at', 'wa_cancel_msg_at', 'wa_pay_ref', 'wa_pay_media', 'wa_pay_at', 'wa_rating', 'wa_comment', 'wa_rated_at', 'wa_rating_seen_at']);
            });
        }
    }
};
