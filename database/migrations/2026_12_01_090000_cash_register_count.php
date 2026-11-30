<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: what the drawer should have held when the register was closed, and whether the cash was
 * really counted (App\Utils\CashCount). Before this, the close form came filled with the expected amount,
 * so a shortage never showed.
 *  - expected_cash: opening cash + cash sales - cash refunds - cash expenses, worked out at the close;
 *  - cash_difference: counted - expected (negative = short), null when nothing was counted;
 *  - count_mode: 'blind' (the cashier did not see the expected amount), 'shown', or null = not counted
 *    (shift handover, a closer without the right to count).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('cash_registers', function (Blueprint $t) {
            if (! Schema::hasColumn('cash_registers', 'expected_cash')) {
                $t->decimal('expected_cash', 22, 4)->nullable()->after('closing_amount');
                $t->decimal('cash_difference', 22, 4)->nullable()->after('expected_cash');
                $t->string('count_mode', 10)->nullable()->after('cash_difference');
            }
        });
    }

    public function down()
    {
        Schema::table('cash_registers', function (Blueprint $t) {
            $t->dropColumn(['expected_cash', 'cash_difference', 'count_mode']);
        });
    }
};
