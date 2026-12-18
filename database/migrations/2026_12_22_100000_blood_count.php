<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova laboratory: the full blood count entered value by value (App\Utils\BloodCount).
 * lab_tests.panel: null = recognised by its name or code, 'fbc' = always, 'text' = never; panel_options: the
 * differential (5-part, 3-part, none), the extra values and the hospital's own normal ranges.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('lab_tests', 'panel')) {
            Schema::table('lab_tests', function (Blueprint $t) {
                $t->string('panel', 10)->nullable()->after('result_options');
                $t->text('panel_options')->nullable()->after('panel');
            });
        }
        if (! Schema::hasTable('lab_result_values')) {
            Schema::create('lab_result_values', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('lab_request_id');
                $t->unsignedBigInteger('lab_request_line_id');
                $t->unsignedInteger('contact_id');
                $t->string('key', 10);                       // hb, wbc, plt, ... (BloodCount::PARAMS)
                $t->decimal('value', 12, 3);
                $t->string('unit', 20)->nullable();
                $t->decimal('low', 12, 3)->nullable();       // the normal range used that day
                $t->decimal('high', 12, 3)->nullable();
                $t->string('flag', 14)->default('normal');   // normal | low | high | critical_low | critical_high
                $t->string('range_group', 10)->nullable();   // newborn | infant | child | man | woman
                $t->timestamps();
                $t->unique(['lab_request_line_id', 'key']);
                $t->index(['contact_id', 'key']);
                $t->index('lab_request_id');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('lab_result_values');
        if (Schema::hasColumn('lab_tests', 'panel')) {
            Schema::table('lab_tests', fn (Blueprint $t) => $t->dropColumn(['panel', 'panel_options']));
        }
    }
};
