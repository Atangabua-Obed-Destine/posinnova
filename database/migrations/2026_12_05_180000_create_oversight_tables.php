<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: health-service people (the diocesan director, a coordinator) open a hospital's statistics pages,
 * linked from the diocesan console. Their accounts live in one "Health service oversight" business; a hospital
 * grants a named account access to its own pages (statistics always; activity, stock and money only if it says
 * so) and can take it back. Every opening is logged for the hospital to see.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('oversight_grants')) {
            Schema::create('oversight_grants', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('business_id')->index();     // the hospital
                $table->unsignedInteger('user_id')->index();         // the health-service account
                $table->boolean('see_activity')->default(0);
                $table->boolean('see_stock')->default(0);
                $table->boolean('see_money')->default(0);
                $table->unsignedInteger('granted_by')->nullable();
                $table->unsignedInteger('revoked_by')->nullable();
                $table->dateTime('revoked_at')->nullable();
                $table->timestamps();
                $table->unique(['business_id', 'user_id']);
            });
        }
        if (! Schema::hasTable('oversight_access_log')) {
            Schema::create('oversight_access_log', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id')->index();
                $table->unsignedInteger('user_id');
                $table->string('page', 40);
                $table->string('subject', 60)->nullable();
                $table->date('start_date')->nullable();
                $table->date('end_date')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamp('created_at')->nullable();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('oversight_access_log');
        Schema::dropIfExists('oversight_grants');
    }
};
