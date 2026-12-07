<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: pausing sales of the products being counted (App\Utils\InventoryCountPause).
 *  - inventory_count_sessions.pause_sales: chosen when the count starts (or later on the count); while the count is a
 *    draft, stock of its products that are not counted yet cannot leave the branch (sale, transfer, adjustment...).
 *  - inventory_count_pause_allowances: a manager's "allow it" for one product at one branch for a short while, and
 *    what was sold under it — listed on the count so the counter checks that shelf again.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('inventory_count_sessions', 'pause_sales')) {
            Schema::table('inventory_count_sessions', function (Blueprint $table) {
                $table->boolean('pause_sales')->default(0)->after('status');
            });
        }
        if (! Schema::hasTable('inventory_count_pause_allowances')) {
            Schema::create('inventory_count_pause_allowances', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('location_id');
                $table->unsignedBigInteger('session_id');
                $table->unsignedBigInteger('variation_id');
                $table->unsignedInteger('product_id');
                $table->unsignedInteger('allowed_by');
                $table->unsignedInteger('requested_by')->nullable();
                $table->dateTime('expires_at');
                $table->decimal('used_qty', 22, 4)->default(0);
                $table->unsignedInteger('used_by')->nullable();
                $table->dateTime('last_used_at')->nullable();
                $table->timestamps();
                $table->index(['location_id', 'variation_id', 'expires_at'], 'icpa_loc_var_exp');
                $table->index('session_id');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('inventory_count_pause_allowances');
        if (Schema::hasColumn('inventory_count_sessions', 'pause_sales')) {
            Schema::table('inventory_count_sessions', function (Blueprint $table) {
                $table->dropColumn('pause_sales');
            });
        }
    }
};
