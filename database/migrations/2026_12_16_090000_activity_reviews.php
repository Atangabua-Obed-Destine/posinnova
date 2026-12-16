<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reports > Activity log: what the owner or the auditor has looked at (checked, to follow up, opened again), with a
 * note. Nothing is overwritten: every mark stays, the last one of a line counts (is_last).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('activity_reviews')) {
            return;
        }
        Schema::create('activity_reviews', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedBigInteger('activity_id');
            $t->unsignedInteger('user_id');
            $t->string('state', 10);               // ok, follow, open
            $t->string('note', 1000)->nullable();
            $t->boolean('is_last')->default(true);
            $t->timestamp('created_at')->nullable();
            $t->index(['activity_id', 'is_last']);
            $t->index(['business_id', 'is_last', 'state']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('activity_reviews');
    }
};
