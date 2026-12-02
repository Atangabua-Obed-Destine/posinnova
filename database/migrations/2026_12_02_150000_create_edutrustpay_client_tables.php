<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova as an EdutrustPay reporting client (the diocesan console).
 *
 * One install holds many businesses, and each hospital or pharmacy is its own
 * institution on the console with its own key: so the connection settings and
 * the outbox are kept per business. The console never reaches in here; each
 * business PUSHES a signed monthly summary of its own ledger.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('edutrustpay_settings')) {
            Schema::create('edutrustpay_settings', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->unique();
                $t->boolean('enabled')->default(false);
                $t->string('endpoint')->nullable();
                $t->string('institution_ref', 64)->nullable();
                $t->string('key_id', 120)->nullable();
                $t->text('secret_ciphertext')->nullable();        // encrypted with APP_KEY
                $t->timestamp('last_tested_at')->nullable();
                $t->boolean('last_test_ok')->nullable();
                $t->string('last_test_message', 500)->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
            });
        }

        if (! Schema::hasTable('edutrustpay_outbox')) {
            Schema::create('edutrustpay_outbox', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('kind', 20)->default('report');         // report | daybook | budget_sheet | heartbeat
                $t->string('period', 7)->nullable();
                $t->unsignedInteger('sequence')->default(1);
                $t->longText('payload');                           // the exact bytes that are signed and sent
                $t->string('payload_hash', 64);
                $t->string('status', 20)->default('pending');      // pending | delivered | failed
                $t->unsignedInteger('attempts')->default(0);
                $t->timestamp('next_attempt_at')->nullable();
                $t->timestamp('delivered_at')->nullable();
                $t->unsignedSmallInteger('last_status_code')->nullable();
                $t->text('last_response')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'kind', 'period', 'sequence'], 'etp_outbox_unique');
                $t->index(['status', 'next_attempt_at'], 'etp_outbox_due_index');
            });
        }

        if (! Permission::where('name', 'edutrustpay.manage')->where('guard_name', 'web')->exists()) {
            Permission::create(['name' => 'edutrustpay.manage', 'guard_name' => 'web']);
        }
        app()['cache']->forget('spatie.permission.cache');
    }

    public function down()
    {
        Schema::dropIfExists('edutrustpay_outbox');
        Schema::dropIfExists('edutrustpay_settings');
        DB::table('permissions')->where('name', 'edutrustpay.manage')->delete();
    }
};
