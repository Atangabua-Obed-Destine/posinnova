<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Income that is not a sale (paxhitestbed Account › Income List / Income Category): rent received, a
 * commission, interest, a grant or donation. Sales post themselves; these are recorded by the accountant.
 *
 *  - ledger_income_categories: a business's income categories; each posts to the income account mapped
 *    to it (mapping_type income_category, category_key = its id; '' = the default, 758 Produits divers).
 *  - ledger_incomes: one record each; posted by LedgerSync (transaction_type 'income'): Dr where the
 *    money came in (its payment account, else its method's cash/bank account), Cr the category's account.
 *    Money received into a Payment Account also gets a credit movement there (sub_type 'income', which
 *    the ledger does not post a second time), so the account's balance shows it.
 *  - permissions income-* and income-category-* (paxhitestbed's names).
 */
return new class extends Migration
{
    private const PERMS = ['income-view', 'income-create', 'income-edit', 'income-delete',
        'income-category-view', 'income-category-create', 'income-category-edit', 'income-category-delete'];

    public function up()
    {
        if (! Schema::hasTable('ledger_income_categories')) {
            Schema::create('ledger_income_categories', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->string('title', 191);
                $t->text('description')->nullable();
                $t->boolean('status')->default(1);
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
            });
        }
        if (! Schema::hasTable('ledger_incomes')) {
            Schema::create('ledger_incomes', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('location_id')->nullable();
                $t->unsignedBigInteger('category_id');
                $t->string('title', 191);
                $t->string('invoice_id', 100)->nullable();
                $t->decimal('amount', 22, 4);
                $t->date('date');
                $t->string('reference', 191)->nullable();
                $t->string('payment_method', 50)->nullable();
                $t->unsignedInteger('account_id')->nullable();               // Payment Account the money came into
                $t->unsignedInteger('account_transaction_id')->nullable();   // its credit movement there
                $t->text('note')->nullable();
                $t->string('attach', 191)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->unsignedInteger('updated_by')->nullable();
                $t->timestamps();
                $t->softDeletes();
                $t->index(['business_id', 'date']);
                $t->index('category_id');
            });
        }
        // a Payment Account movement made by an income (posted by the income itself)
        DB::statement("ALTER TABLE account_transactions MODIFY sub_type ENUM('opening_balance','fund_transfer','deposit','payroll','staff_loan','tax_remittance','income') NULL");

        // the default income account (758 Produits divers) for every business that keeps books
        $now = now();
        foreach (DB::table('chart_of_accounts')->where('account_code', '758')->whereNull('deleted_at')->get(['id', 'business_id']) as $a) {
            $exists = DB::table('default_account_mappings')->where('business_id', $a->business_id)
                ->where('mapping_type', 'income_category')->where('category_key', '')->exists();
            if (! $exists) {
                DB::table('default_account_mappings')->insert([
                    'business_id' => $a->business_id, 'mapping_type' => 'income_category', 'category_key' => '',
                    'debit_account_id' => $a->id, 'credit_account_id' => $a->id, 'status' => 1,
                    'created_at' => $now, 'updated_at' => $now,
                ]);
            }
        }

        foreach (self::PERMS as $perm) {
            if (! Permission::where('name', $perm)->where('guard_name', 'web')->exists()) {
                Permission::insert(['name' => $perm, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Schema::dropIfExists('ledger_incomes');
        Schema::dropIfExists('ledger_income_categories');
        DB::table('default_account_mappings')->where('mapping_type', 'income_category')->delete();
        DB::table('account_transactions')->where('sub_type', 'income')->update(['sub_type' => 'deposit']);
        DB::statement("ALTER TABLE account_transactions MODIFY sub_type ENUM('opening_balance','fund_transfer','deposit','payroll','staff_loan','tax_remittance') NULL");
        Permission::whereIn('name', self::PERMS)->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
