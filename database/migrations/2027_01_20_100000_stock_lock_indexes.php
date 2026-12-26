<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: several people selling at the same moment.
 *  - variation_location_details (variation_id, location_id): the stock of one product at one place is found, and locked,
 *    alone. With an index on each column only, the database locked the other products of that place too.
 *  - transaction_sell_lines.so_line_id, purchase_lines.purchase_order_line_id and purchase_requisition_line_id: deleting a
 *    sale or a purchase looks for the lines made from it; without an index every line of the program was read and locked.
 */
return new class extends Migration
{
    private const INDEXES = [
        ['variation_location_details', 'vld_variation_location_idx', ['variation_id', 'location_id']],
        ['transaction_sell_lines', 'tsl_so_line_idx', ['so_line_id']],
        ['purchase_lines', 'pl_order_line_idx', ['purchase_order_line_id']],
        ['purchase_lines', 'pl_requisition_line_idx', ['purchase_requisition_line_id']],
    ];

    public function up()
    {
        foreach (self::INDEXES as [$table, $name, $columns]) {
            if (Schema::hasColumns($table, $columns) && ! $this->has($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->index($columns, $name));
            }
        }
    }

    public function down()
    {
        foreach (self::INDEXES as [$table, $name]) {
            if ($this->has($table, $name)) {
                Schema::table($table, fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }

    private function has(string $table, string $name): bool
    {
        return DB::table('information_schema.STATISTICS')->whereRaw('TABLE_SCHEMA = DATABASE()')->where('TABLE_NAME', $table)->where('INDEX_NAME', $name)->exists();
    }
};
