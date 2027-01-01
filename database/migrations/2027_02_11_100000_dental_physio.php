<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova hospital: the dentist (App\Utils\DentalCare: tooth chart, treatment plan, what was done at each visit) and
 * physiotherapy (App\Utils\PhysioCare: courses and their sessions). What is billed stays a procedure (ClinicProcedures).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('patient_procedures') && ! Schema::hasColumn('patient_procedures', 'detail')) {
            Schema::table('patient_procedures', function (Blueprint $t) {
                $t->string('detail', 60)->nullable();                // the tooth, or how many sessions: read the same in any language
            });
        }
        if (! Schema::hasTable('dental_files')) {
            Schema::create('dental_files', function (Blueprint $t) { // one for each patient seen by a dentist
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->json('health')->nullable();                      // App\Utils\DentalCare::HEALTH, asked before care
                $t->string('health_note', 300)->nullable();
                $t->dateTime('health_at')->nullable();
                $t->unsignedInteger('health_by')->nullable();
                $t->date('next_on')->nullable();
                $t->string('next_why', 150)->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'contact_id']);
                $t->index(['business_id', 'next_on']);
            });
        }
        if (! Schema::hasTable('dental_marks')) {
            Schema::create('dental_marks', function (Blueprint $t) { // what is seen on a tooth
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedTinyInteger('tooth');                    // 11-48, milk teeth 51-85 (FDI)
                $t->string('state', 12);                             // App\Utils\DentalCare::NEED, FIXED, GONE
                $t->string('surfaces', 5)->nullable();               // M O D V L
                $t->string('note', 190)->nullable();
                $t->unsignedBigInteger('item_id')->nullable()->index(); // the treatment that made it so
                $t->unsignedInteger('created_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->unsignedInteger('ended_by')->nullable();
                $t->string('ended_why', 10)->nullable();             // treated | over | mistake
                $t->unsignedBigInteger('ended_item_id')->nullable()->index();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('dental_items')) {
            Schema::create('dental_items', function (Blueprint $t) { // one line of the treatment plan
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedInteger('clinic_procedure_id');
                $t->string('teeth', 120)->nullable();
                $t->unsignedTinyInteger('step')->default(2);         // 1 first, 2 then, 3 can wait
                $t->decimal('price', 22, 4)->default(0);
                $t->string('price_why', 190)->nullable();            // another price than the clinic's
                $t->string('note', 190)->nullable();
                $t->unsignedBigInteger('patient_procedure_id')->nullable()->index();
                $t->dateTime('done_at')->nullable();
                $t->unsignedInteger('done_by')->nullable();
                $t->dateTime('dropped_at')->nullable();
                $t->unsignedInteger('dropped_by')->nullable();
                $t->string('dropped_why', 190)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'done_at']);
            });
        }
        if (! Schema::hasTable('dental_works')) {
            Schema::create('dental_works', function (Blueprint $t) { // what was done on one day
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedBigInteger('item_id')->nullable()->index();
                $t->dateTime('worked_at');
                $t->unsignedInteger('worked_by')->nullable();
                $t->text('did')->nullable();
                $t->string('numb', 10)->nullable();                  // App\Utils\DentalCare::NUMB
                $t->decimal('numb_n', 5, 1)->nullable();             // cartridges
                $t->boolean('finished')->default(0);
                $t->string('after', 12)->nullable();                 // what the tooth is afterwards
                $t->string('why_anyway', 190)->nullable();
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_why', 190)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'worked_at']);
            });
        }
        if (! Schema::hasTable('physio_courses')) {
            Schema::create('physio_courses', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->string('status', 8)->default('asked');           // asked | open | ended
                $t->string('parts', 120);                            // App\Utils\PhysioCare::PARTS
                $t->string('side', 6)->nullable();
                $t->string('cause', 12)->nullable();
                $t->string('problem', 500);
                $t->string('careful', 500)->nullable();
                $t->unsignedInteger('asked_by')->nullable();         // a doctor of this hospital
                $t->string('asked_name', 150)->nullable();           // or of elsewhere
                $t->dateTime('asked_at')->nullable();
                $t->unsignedInteger('therapist_id')->nullable();
                $t->date('started_on')->nullable();
                $t->string('goal', 500)->nullable();
                $t->unsignedSmallInteger('planned')->nullable();
                $t->unsignedTinyInteger('per_week')->nullable();
                $t->json('measures')->nullable();                    // what is measured each time: [[n, u, up]]
                $t->text('home')->nullable();                        // exercises at home
                $t->date('next_on')->nullable();
                $t->date('ended_on')->nullable();
                $t->unsignedInteger('ended_by')->nullable();
                $t->string('outcome', 10)->nullable();               // App\Utils\PhysioCare::OUTCOMES
                $t->string('end_words', 1000)->nullable();
                $t->dateTime('end_seen_at')->nullable();             // by who asked
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'status', 'next_on']);
            });
        }
        if (! Schema::hasTable('physio_lots')) {
            Schema::create('physio_lots', function (Blueprint $t) { // sessions put on the bill ahead
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('course_id')->index();
                $t->unsignedSmallInteger('sessions');
                $t->unsignedBigInteger('patient_procedure_id')->index();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('physio_sessions')) {
            Schema::create('physio_sessions', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('course_id')->index();
                $t->date('done_on');
                $t->unsignedInteger('done_by')->nullable();
                $t->unsignedTinyInteger('pain_before')->nullable();
                $t->unsignedTinyInteger('pain_after')->nullable();
                $t->string('feels', 6)->nullable();                  // better | same | worse
                $t->json('measures')->nullable();
                $t->string('did', 190)->nullable();                  // App\Utils\PhysioCare::DID
                $t->string('note', 1000)->nullable();
                $t->string('worry', 300)->nullable();                // the doctor must look at it
                $t->dateTime('worry_seen_at')->nullable();
                $t->unsignedBigInteger('lot_id')->nullable()->index();
                $t->unsignedBigInteger('patient_procedure_id')->nullable()->index();
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_why', 190)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'done_on']);
            });
        }
        if (Schema::hasTable('shared_procedures')) {
            \App\Utils\ClinicProcedures::sync();
        }
        foreach (['dental.work', 'physio.work'] as $new) {
            $pid = Permission::firstOrCreate(['name' => $new, 'guard_name' => 'web'])->id;
            foreach (DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('p.name', 'consultation.create')->distinct()->pluck('rp.role_id') as $rid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        foreach (['physio_sessions', 'physio_lots', 'physio_courses', 'dental_works', 'dental_items', 'dental_marks', 'dental_files'] as $t) {
            Schema::dropIfExists($t);
        }
        if (Schema::hasColumn('patient_procedures', 'detail')) {
            Schema::table('patient_procedures', fn (Blueprint $t) => $t->dropColumn('detail'));
        }
    }
};
