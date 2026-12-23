<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: each business has its own AI service key, set by the superadmin (App\Utils\Ai\AiSettings). The businesses
 * of today keep using the common key, so that nobody loses the assistant; the new ones wait for their own.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('ai_business_keys')) {
            return;
        }
        Schema::create('ai_business_keys', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->unique();
            $t->string('mode', 10)->default('own');      // own | common | off
            $t->text('gemini_key')->nullable();          // encrypted
            $t->string('gemini_model', 60)->nullable();  // empty: the model of the common settings
            $t->text('grok_key')->nullable();            // encrypted
            $t->string('grok_model', 60)->nullable();
            $t->unsignedInteger('per_user_daily')->nullable();
            $t->unsignedInteger('per_business_daily')->nullable();
            $t->timestamp('checked_at')->nullable();     // the last time the key was tried
            $t->boolean('check_ok')->nullable();
            $t->string('check_error', 255)->nullable();
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
        });
        $old = DB::table('business')->select('id');
        if (Schema::hasColumn('business', 'plan_level')) {
            $old->where(fn ($q) => $q->whereNull('plan_level')->orWhere('plan_level', '!=', 'lite'));
        }
        $old->orderBy('id')->chunk(200, fn ($rows) => DB::table('ai_business_keys')->insert($rows->map(fn ($b) => ['business_id' => $b->id, 'mode' => 'common', 'created_at' => now(), 'updated_at' => now()])->all()));
    }

    public function down()
    {
        Schema::dropIfExists('ai_business_keys');
    }
};
