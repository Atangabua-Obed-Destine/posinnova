<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a blood count, kidney or liver result brought from another facility (clinic_outside_tests) is typed value by
 * value too (App\Utils\BloodCount). Its values go in lab_result_values with outside_test_id instead of a request line.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('lab_result_values') || Schema::hasColumn('lab_result_values', 'outside_test_id')) {
            return;
        }
        DB::statement('ALTER TABLE lab_result_values MODIFY lab_request_id BIGINT UNSIGNED NULL, MODIFY lab_request_line_id BIGINT UNSIGNED NULL,
            ADD outside_test_id INT UNSIGNED NULL AFTER lab_request_line_id, ADD UNIQUE KEY lab_result_values_outside_key_unique (outside_test_id, `key`)');
    }

    public function down()
    {
        if (! Schema::hasColumn('lab_result_values', 'outside_test_id')) {
            return;
        }
        DB::table('lab_result_values')->whereNull('lab_request_line_id')->delete();
        DB::statement('ALTER TABLE lab_result_values DROP INDEX lab_result_values_outside_key_unique, DROP COLUMN outside_test_id,
            MODIFY lab_request_id BIGINT UNSIGNED NOT NULL, MODIFY lab_request_line_id BIGINT UNSIGNED NOT NULL');
    }
};
