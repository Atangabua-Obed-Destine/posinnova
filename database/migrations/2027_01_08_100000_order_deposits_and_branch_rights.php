<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova:
 *  1. deposits on sales orders (App\Utils\OrderDeposits): the money received, used on an invoice or given back for
 *     an order carries that order's id.
 *  2. "all branches" moves from the default Cashier role to the people who hold it. The role gave it, so whatever
 *     branches were ticked on a cashier (Users) changed nothing. Nobody loses or gains a branch today: each person
 *     keeps "all branches" on their own account, where it can now be unticked.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('transaction_payments', 'sales_order_id')) {
            Schema::table('transaction_payments', function (Blueprint $t) {
                $t->unsignedInteger('sales_order_id')->nullable()->index();
            });
        }

        $all = DB::table('permissions')->where('name', 'access_all_locations')->value('id');
        if ($all) {
            $roles = DB::table('role_has_permissions as rp')->join('roles as r', 'r.id', '=', 'rp.role_id')
                ->where('rp.permission_id', $all)->where('r.name', 'like', 'Cashier#%')->pluck('r.id');
            foreach ($roles as $role) {
                $people = DB::table('model_has_roles')->where('role_id', $role)->get(['model_id', 'model_type']);
                foreach ($people as $p) {
                    DB::table('model_has_permissions')->insertOrIgnore(['permission_id' => $all, 'model_type' => $p->model_type, 'model_id' => $p->model_id]);
                }
                DB::table('role_has_permissions')->where('role_id', $role)->where('permission_id', $all)->delete();
            }
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down()
    {
        if (Schema::hasColumn('transaction_payments', 'sales_order_id')) {
            Schema::table('transaction_payments', function (Blueprint $t) {
                $t->dropColumn('sales_order_id');
            });
        }
    }
};
