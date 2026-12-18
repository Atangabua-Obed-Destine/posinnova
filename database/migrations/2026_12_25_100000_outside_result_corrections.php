<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: a result brought from another facility (clinic_outside_tests) can be corrected after it was recorded, or
 * taken back when it was recorded on the wrong test (App\Utils\OutsideTests::amend / undo). Each change is kept here:
 * what it was, what it became, why, who and when. amended_at: the last change (the doctor is told).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('clinic_outside_tests')) {
            return;
        }
        if (! Schema::hasColumn('clinic_outside_tests', 'amended_at')) {
            Schema::table('clinic_outside_tests', function (Blueprint $t) {
                $t->dateTime('amended_at')->nullable()->after('received_at');
            });
        }
        if (! Schema::hasTable('clinic_outside_amendments')) {
            Schema::create('clinic_outside_amendments', function (Blueprint $t) {
                $t->increments('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('outside_test_id')->index();
                $t->enum('kind', ['correct', 'undo'])->default('correct');
                $t->text('old_text')->nullable();
                $t->text('new_text')->nullable();
                $t->string('old_flag', 20)->nullable();
                $t->string('new_flag', 20)->nullable();
                $t->string('old_where', 150)->nullable();
                $t->string('new_where', 150)->nullable();
                $t->date('old_date')->nullable();
                $t->date('new_date')->nullable();
                $t->string('reason', 255);
                $t->unsignedInteger('amended_by')->nullable();
                $t->timestamp('created_at')->nullable();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('clinic_outside_amendments');
        if (Schema::hasTable('clinic_outside_tests') && Schema::hasColumn('clinic_outside_tests', 'amended_at')) {
            Schema::table('clinic_outside_tests', fn (Blueprint $t) => $t->dropColumn('amended_at'));
        }
    }
};
