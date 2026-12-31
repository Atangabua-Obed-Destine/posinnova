<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PosInnova: the public guide of specialists of a group of hospitals (App\Utils\SpecialistGuides). */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('specialist_guides')) {
            Schema::create('specialist_guides', function (Blueprint $table) {
                $table->increments('id');
                $table->string('name', 150);
                $table->string('subtitle', 200)->nullable();
                $table->string('slug', 80)->unique();
                $table->text('about')->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('colour', 7)->default('#0e7490');
                $table->string('logo', 190)->nullable();
                $table->boolean('is_public')->default(false);
                $table->text('managers')->nullable();              // ids of the users who keep it
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('specialist_guide_places')) {
            Schema::create('specialist_guide_places', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('guide_id');
                $table->string('name', 150);
                $table->string('town', 100)->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('whatsapp', 40)->nullable();
                $table->string('map_url', 500)->nullable();
                $table->string('code', 12)->nullable()->unique();   // typed by the hospital to join; gone once used
                $table->unsignedInteger('business_id')->nullable(); // the hospital, once it has joined
                $table->unsignedInteger('joined_by')->nullable();
                $table->timestamp('joined_at')->nullable();
                $table->date('checked_on')->nullable();             // somebody made sure that the lines are still right
                $table->timestamps();
                $table->index('guide_id', 'sgp_guide_index');
                $table->index('business_id', 'sgp_business_index');
            });
        }
        if (! Schema::hasTable('specialist_guide_lines')) {
            Schema::create('specialist_guide_lines', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('guide_id');
                $table->unsignedInteger('place_id');
                $table->string('service', 30);                      // a key of SpecialistGuides::SERVICES, or "own"
                $table->string('own_name', 100)->nullable();
                $table->string('kind', 8);                          // week | month | months | date | always | call | ask
                $table->string('days', 20)->nullable();             // "1,2,3"
                $table->string('weeks', 20)->nullable();            // "2,4", "L"
                $table->string('months', 40)->nullable();
                $table->text('dates')->nullable();                  // "2027-02-05,2027-05-07"
                $table->string('from_time', 5)->nullable();
                $table->string('to_time', 5)->nullable();
                $table->string('phone', 40)->nullable();            // when it is not the number of the hospital
                $table->string('note', 200)->nullable();
                $table->timestamps();
                $table->index('guide_id', 'sgl_guide_index');
                $table->index('place_id', 'sgl_place_index');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('specialist_guide_lines');
        Schema::dropIfExists('specialist_guide_places');
        Schema::dropIfExists('specialist_guides');
    }
};
