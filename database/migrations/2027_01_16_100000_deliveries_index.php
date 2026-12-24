<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** The home page asks for the deliveries still open (App\Utils\Deliveries): found at once, whatever the number of sales. */
return new class extends Migration
{
    private const NAME = 'transactions_business_shipping';

    private function exists(): bool
    {
        return (bool) DB::select('SHOW INDEX FROM transactions WHERE Key_name = ?', [self::NAME]);
    }

    public function up()
    {
        if (! $this->exists()) {
            Schema::table('transactions', fn (Blueprint $t) => $t->index(['business_id', 'shipping_status'], self::NAME));
        }
    }

    public function down()
    {
        if ($this->exists()) {
            Schema::table('transactions', fn (Blueprint $t) => $t->dropIndex(self::NAME));
        }
    }
};
