<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Health indicators for the diocesan health coordinator (EdutrustPay contract 1.6).
 *
 * The coordinator defines datasets of indicators on the console; each hospital keeps the
 * list it was given (catalogue), counts what it can from its own records, fills the rest
 * by hand (entries), maps its own lab tests and staff roles to the shared tags (mappings),
 * and confirms each month before it is reported (confirmations).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('health_indicator_catalogues', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->unique();
            $t->string('version', 80);
            $t->string('source', 20)->default('console'); // console | file
            $t->longText('payload');
            $t->timestamp('fetched_at')->nullable();
            $t->string('last_fetch_error', 500)->nullable();
            $t->timestamps();
        });

        Schema::create('health_indicator_mappings', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->string('kind', 30);      // lab_test | staff_role
            $t->unsignedBigInteger('ref_id'); // lab_tests.id | roles.id
            $t->string('tag', 60);       // malaria, hiv, ... | doctor, nurse, ...
            $t->timestamps();
            $t->unique(['business_id', 'kind', 'ref_id']);
        });

        Schema::create('health_indicator_entries', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->char('period', 7);
            $t->string('dataset', 60);
            $t->string('indicator', 80);
            $t->string('value', 40)->nullable(); // integer or decimal string, never a float
            $t->text('by_json')->nullable();
            $t->string('reason', 30)->nullable(); // not_recorded | not_applicable
            $t->unsignedInteger('updated_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'period', 'dataset', 'indicator'], 'hi_entries_unique');
        });

        Schema::create('health_indicator_confirmations', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->char('period', 7);
            $t->string('dataset', 60);
            $t->string('catalogue_version', 80);
            $t->longText('values_json');
            $t->char('values_hash', 64);
            $t->string('status', 10); // complete | partial
            $t->unsignedInteger('confirmed_by')->nullable();
            $t->timestamp('confirmed_at')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'period', 'dataset'], 'hi_confirm_unique');
        });

        if (! Permission::where('name', 'health_indicators.manage')->where('guard_name', 'web')->exists()) {
            Permission::create(['name' => 'health_indicators.manage', 'guard_name' => 'web']);
        }
    }

    public function down()
    {
        Schema::dropIfExists('health_indicator_confirmations');
        Schema::dropIfExists('health_indicator_entries');
        Schema::dropIfExists('health_indicator_mappings');
        Schema::dropIfExists('health_indicator_catalogues');
        DB::table('permissions')->where('name', 'health_indicators.manage')->delete();
    }
};
