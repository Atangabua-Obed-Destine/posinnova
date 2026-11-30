<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: every question asked to the AI assistant (App\Utils\Ai\BusinessAssistant) — for the daily limits, the
 * superadmin's usage figures and errors, and so a business can see what was asked.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('ai_questions')) {
            return;
        }
        Schema::create('ai_questions', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->unsignedInteger('user_id')->index();
            $t->string('page', 40)->nullable();
            $t->text('question');
            $t->mediumText('answer')->nullable();
            $t->string('provider', 20)->nullable();
            $t->string('model', 60)->nullable();
            $t->unsignedInteger('ms')->nullable();
            $t->boolean('ok')->default(false);
            $t->string('error', 255)->nullable();
            $t->timestamps();
            $t->index(['business_id', 'created_at']);
        });
    }

    public function down()
    {
        Schema::dropIfExists('ai_questions');
    }
};
