<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova hospital: patients who cannot pay (App\Utils\SocialHelp): the file with the family's situation, what was
 * asked and decided (a reduction, a part taken by someone else, a payment plan), and what it did to which invoice.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('social_cases')) {
            Schema::create('social_cases', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('contact_id');
                $table->unsignedBigInteger('admission_id')->nullable();
                $table->unsignedInteger('location_id')->nullable();
                $table->string('ref_no', 60);
                $table->string('status', 12)->default('asked');       // asked | approved | refused | cancelled
                // the family
                $table->text('reasons')->nullable();                   // codes (App\Utils\SocialHelp::REASONS)
                $table->unsignedSmallInteger('household')->nullable();
                $table->text('situation')->nullable();
                $table->string('family_name', 191)->nullable();       // who answers for the debt
                $table->string('family_phone', 60)->nullable();
                $table->string('family_link', 100)->nullable();
                $table->string('family_place', 191)->nullable();
                // what is asked
                $table->decimal('debt', 22, 4)->default(0);            // owed when it was asked
                $table->decimal('ask_reduction', 22, 4)->default(0);
                $table->decimal('ask_sponsor', 22, 4)->default(0);
                $table->string('sponsor_name', 191)->nullable();
                $table->string('sponsor_phone', 60)->nullable();
                $table->unsignedInteger('sponsor_contact_id')->nullable();
                // what was decided
                $table->decimal('reduction', 22, 4)->default(0);
                $table->decimal('sponsor_amount', 22, 4)->default(0);
                $table->boolean('may_leave')->default(0);              // may go home owing the rest
                $table->text('decision_note')->nullable();
                // the payment plan: asked with the request, set when it is agreed (plan_total > 0)
                $table->decimal('plan_down', 22, 4)->default(0);
                $table->unsignedSmallInteger('plan_count')->default(0);
                $table->string('plan_every', 12)->nullable();          // week | two_weeks | month
                $table->date('plan_first')->nullable();
                $table->decimal('plan_total', 22, 4)->default(0);
                $table->dateTime('plan_ended_at')->nullable();
                $table->string('plan_ended_why', 191)->nullable();
                $table->dateTime('reminded_at')->nullable();
                $table->unsignedBigInteger('asked_by')->nullable();
                $table->unsignedBigInteger('decided_by')->nullable();
                $table->dateTime('decided_at')->nullable();
                $table->dateTime('answer_seen_at')->nullable();        // the person who asked has seen the answer
                $table->timestamps();
                $table->index(['business_id', 'status']);
                $table->index(['business_id', 'contact_id']);
            });
        }
        if (! Schema::hasTable('social_case_shares')) {
            Schema::create('social_case_shares', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('case_id')->index();
                $table->unsignedInteger('contact_id');
                $table->unsignedInteger('transaction_id')->index();    // the patient's invoice it was taken off
                $table->string('kind', 10);                            // reduction | sponsor
                $table->decimal('amount', 22, 4);
                $table->decimal('undone', 22, 4)->default(0);          // put back on the patient since
                $table->unsignedInteger('sponsor_transaction_id')->nullable()->index();
                $table->string('undone_why', 250)->nullable();
                $table->unsignedBigInteger('undone_by')->nullable();
                $table->dateTime('undone_at')->nullable();
                $table->unsignedBigInteger('created_by')->nullable();
                $table->timestamps();
                $table->index(['business_id', 'created_at']);
            });
        }
        if (! Schema::hasTable('social_instalments')) {
            Schema::create('social_instalments', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('case_id')->index();
                $table->unsignedInteger('contact_id');
                $table->unsignedSmallInteger('no');
                $table->date('due_date');
                $table->decimal('amount', 22, 4);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('social_plan_invoices')) {
            Schema::create('social_plan_invoices', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedBigInteger('case_id');
                $table->unsignedInteger('transaction_id')->index();
                $table->decimal('due', 22, 4);                         // what it still owed when the plan was agreed
                $table->decimal('extra', 22, 4)->default(0);           // put back on it since: owed besides the plan
                $table->unique(['case_id', 'transaction_id']);
            });
        }

        foreach (['social_help.ask', 'social_help.approve'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        // who already handles patients' bills may open a file; approving stays with the Admins until a role is given it
        $roles = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.name', 'patient.view_bill')->pluck('rp.role_id');
        $pid = DB::table('permissions')->where('name', 'social_help.ask')->value('id');
        foreach ($roles as $rid) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        foreach (['social_plan_invoices', 'social_instalments', 'social_case_shares', 'social_cases'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
