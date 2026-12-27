<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PosInnova: each hotel's own website (App\Utils\HotelSite): its photos, what is said of each room, bookings made there. */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('hotel_site_photos')) {
            Schema::create('hotel_site_photos', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('section', 20);                       // day | night | room | food | bar | gym | pressing | place
                $t->unsignedInteger('room_type_id')->nullable(); // section room: whose room
                $t->string('file', 60);                          // {file}-{width}.webp in uploads/hotel_site/{business}
                $t->string('widths', 60);                        // the widths made: 480,960,1920
                $t->unsignedSmallInteger('w');
                $t->unsignedSmallInteger('h');
                $t->string('says_en', 160)->nullable();
                $t->string('says_fr', 160)->nullable();
                $t->unsignedInteger('sort')->default(0);
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'section', 'sort']);
            });
        }
        if (! Schema::hasColumn('hotel_room_types', 'site')) {
            Schema::table('hotel_room_types', fn (Blueprint $t) => $t->text('site')->nullable());
        }
        if (! Schema::hasColumn('hotel_reservations', 'web_token')) {
            Schema::table('hotel_reservations', fn (Blueprint $t) => $t->string('web_token', 40)->nullable()->unique());
        }
    }

    public function down()
    {
        Schema::dropIfExists('hotel_site_photos');
        Schema::table('hotel_room_types', fn (Blueprint $t) => $t->dropColumn('site'));
        Schema::table('hotel_reservations', fn (Blueprint $t) => $t->dropColumn('web_token'));
    }
};
