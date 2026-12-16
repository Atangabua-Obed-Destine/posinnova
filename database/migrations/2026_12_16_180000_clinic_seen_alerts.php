<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** PosInnova: which urgent alerts (critical result, danger signs on the ward...) a person has opened (App\Utils\WardCare). */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('clinic_seen_alerts')) {
            return;
        }
        Schema::create('clinic_seen_alerts', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('user_id');
            $t->string('alert', 60);
            $t->timestamp('seen_at')->nullable();
            $t->unique(['user_id', 'alert'], 'clinic_seen_alerts_unique');
            $t->index(['business_id', 'seen_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('clinic_seen_alerts');
    }
};
