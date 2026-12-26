<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/** PosInnova hospital: what each person earns on an operation, and when it was paid (App\Utils\StaffShares). */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('staff_share_rules')) {
            Schema::create('staff_share_rules', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->string('role', 15);                              // surgeon | anaesthetist | assistant | scrub | circulating
                $t->unsignedBigInteger('procedure_id')->nullable();  // null = every operation
                $t->unsignedInteger('user_id')->nullable();          // null = everybody in that role
                $t->string('kind', 8);                               // pct | fixed | none (salary only)
                $t->decimal('amount', 22, 4)->default(0);
                $t->string('base', 12)->default('total');            // of what: operation | anaesthesia | total
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('staff_shares')) {
            Schema::create('staff_shares', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->string('role', 15);
                $t->unsignedInteger('user_id')->nullable();
                $t->string('name', 150)->nullable();                 // somebody without an account
                $t->string('kind', 8);
                $t->decimal('rate', 22, 4)->default(0);
                $t->string('base', 12)->nullable();
                $t->decimal('base_amount', 22, 4)->default(0);
                $t->decimal('amount', 22, 4)->default(0);
                $t->boolean('by_hand')->default(false);              // changed or added by the person in charge: never worked out again
                $t->string('why', 255)->nullable();
                $t->dateTime('done_at');
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'done_at'], 'staff_shares_biz_done');
            });
        }
        if (! Schema::hasTable('staff_share_pays')) {
            Schema::create('staff_share_pays', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('staff_share_id')->index();
                $t->decimal('amount', 22, 4);
                $t->unsignedInteger('expense_id')->nullable()->index(); // paid now: this expense (deleted = owed again)
                $t->date('salary_month')->nullable();                // or put on the salary of this month
                $t->string('token', 40)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('payroll_details') && ! Schema::hasColumn('payroll_details', 'is_share')) {
            Schema::table('payroll_details', fn (Blueprint $t) => $t->boolean('is_share')->default(false));
        }
        if (Schema::hasTable('payroll_line_types') && ! Schema::hasColumn('payroll_line_types', 'code')) {
            Schema::table('payroll_line_types', fn (Blueprint $t) => $t->string('code', 20)->nullable());
        }
        if (! Permission::where('name', 'theatre.shares')->where('guard_name', 'web')->exists()) {
            Permission::create(['name' => 'theatre.shares', 'guard_name' => 'web']);
        }
    }

    public function down()
    {
        foreach (['staff_share_pays', 'staff_shares', 'staff_share_rules'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('payroll_details', 'is_share')) {
            Schema::table('payroll_details', fn (Blueprint $t) => $t->dropColumn('is_share'));
        }
        if (Schema::hasColumn('payroll_line_types', 'code')) {
            Schema::table('payroll_line_types', fn (Blueprint $t) => $t->dropColumn('code'));
        }
        Permission::where('name', 'theatre.shares')->delete();
    }
};
