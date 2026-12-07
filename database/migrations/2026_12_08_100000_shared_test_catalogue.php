<?php

use App\Utils\SharedTests;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: one list of laboratory tests and imaging exams shared by every hospital (database/data/shared_tests.php).
 * Each hospital ticks what it does and sets its price (its own lab_tests / imaging_catalogue rows, linked by
 * shared_id). A test a doctor asks for that is "done here but not set up yet" waits with price_pending until the
 * hospital sets its price; requests for it are billed then.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('shared_lab_tests')) {
            Schema::create('shared_lab_tests', function (Blueprint $table) {
                $table->increments('id');
                $table->string('code', 30)->unique();
                $table->string('name_en', 191);
                $table->string('name_fr', 191);
                $table->string('category', 30)->index();
                $table->string('unit', 50)->nullable();
                $table->string('normal_range', 191)->nullable();
                $table->string('result_options', 500)->nullable();
                $table->string('tags', 191)->nullable();       // health-statistics tags, comma separated
                $table->string('kw', 500)->nullable();         // search words
                $table->unsignedSmallInteger('sort')->default(0);
                $table->boolean('is_active')->default(1);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('shared_imaging_exams')) {
            Schema::create('shared_imaging_exams', function (Blueprint $table) {
                $table->increments('id');
                $table->string('code', 30)->unique();
                $table->string('name_en', 191);
                $table->string('name_fr', 191);
                $table->string('modality', 30)->index();
                $table->string('kw', 500)->nullable();
                $table->unsignedSmallInteger('sort')->default(0);
                $table->boolean('is_active')->default(1);
                $table->timestamps();
            });
        }

        foreach (['lab_tests', 'imaging_catalogue'] as $t) {
            Schema::table($t, function (Blueprint $table) use ($t) {
                if (! Schema::hasColumn($t, 'shared_id')) {
                    $table->unsignedInteger('shared_id')->nullable()->after('business_id');
                    $table->index(['business_id', 'shared_id']);
                }
                if (! Schema::hasColumn($t, 'price_pending')) {
                    // a doctor said "we do it here" before the hospital had set it up: waiting for its price
                    $table->boolean('price_pending')->default(0)->after('is_active');
                    $table->unsignedInteger('asked_by')->nullable()->after('price_pending');
                    $table->dateTime('asked_at')->nullable()->after('asked_by');
                }
            });
        }
        foreach (['lab_requests', 'imaging_requests'] as $t) {
            Schema::table($t, function (Blueprint $table) use ($t) {
                if (! Schema::hasColumn($t, 'price_pending')) {
                    $table->boolean('price_pending')->default(0)->after('status');
                }
            });
        }
        if (Schema::hasTable('clinic_outside_tests') && ! Schema::hasColumn('clinic_outside_tests', 'from_request')) {
            Schema::table('clinic_outside_tests', function (Blueprint $table) {
                // asked of this hospital's lab / imaging first, then sent elsewhere ("we don't do it here"), e.g. LAB-0012
                $table->string('from_request', 60)->nullable()->after('consultation_id');
            });
        }

        SharedTests::sync();
        SharedTests::linkExisting();
    }

    public function down()
    {
        if (Schema::hasTable('clinic_outside_tests') && Schema::hasColumn('clinic_outside_tests', 'from_request')) {
            Schema::table('clinic_outside_tests', fn (Blueprint $t) => $t->dropColumn('from_request'));
        }
        foreach (['lab_requests', 'imaging_requests'] as $t) {
            if (Schema::hasColumn($t, 'price_pending')) {
                Schema::table($t, fn (Blueprint $x) => $x->dropColumn('price_pending'));
            }
        }
        foreach (['lab_tests', 'imaging_catalogue'] as $t) {
            if (Schema::hasColumn($t, 'shared_id')) {
                Schema::table($t, function (Blueprint $x) {
                    $x->dropIndex(['business_id', 'shared_id']);
                    $x->dropColumn(['shared_id', 'price_pending', 'asked_by', 'asked_at']);
                });
            }
        }
        Schema::dropIfExists('shared_imaging_exams');
        Schema::dropIfExists('shared_lab_tests');
    }
};
