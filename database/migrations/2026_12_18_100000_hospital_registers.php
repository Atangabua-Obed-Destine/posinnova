<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova hospital: the registers (App\Utils\Registers): accidents and violence with their certificates, HIV, tuberculosis,
 * children of mothers living with HIV, vaccination.
 */
return new class extends Migration
{
    public function up()
    {
        $make = function ($name, $do) {
            if (! Schema::hasTable($name)) {
                Schema::create($name, function (Blueprint $t) use ($do) {
                    $t->bigIncrements('id');
                    $t->unsignedInteger('business_id');
                    $do($t);
                    $t->unsignedInteger('created_by')->nullable();
                    $t->timestamps();
                });
            }
        };
        $void = function (Blueprint $t) {
            $t->dateTime('voided_at')->nullable();
            $t->unsignedInteger('voided_by')->nullable();
            $t->string('void_reason', 190)->nullable();
        };

        // ---- accidents and violence
        $make('injury_cases', function (Blueprint $t) use ($void) {
            $t->string('number', 40);
            $t->unsignedInteger('contact_id')->index();
            $t->unsignedBigInteger('visit_id')->nullable()->index();
            $t->unsignedBigInteger('admission_id')->nullable()->index();
            $t->string('cause', 12); // road | assault | partner | sexual | work | home | sport | bite | self | other
            $t->date('happened_on')->nullable();
            $t->string('happened_time', 5)->nullable();
            $t->string('happened_where', 190)->nullable();
            $t->text('how')->nullable();
            $t->string('road_role', 12)->nullable(); // foot | bike_driver | bike_rider | car_driver | car_rider | cycle | other
            $t->string('road_with', 190)->nullable();
            $t->string('protected', 8)->nullable(); // helmet or belt: yes | no | unknown
            $t->string('police', 8)->nullable(); // told: yes | no | unknown
            $t->string('police_unit', 150)->nullable();
            $t->string('requisition_no', 80)->nullable(); // the written request of an authority
            $t->date('requisition_on')->nullable();
            $t->text('care')->nullable(); // what must not be forgotten: {tetanus: {v: done, at: .., by: ..}}
            $t->index(['business_id', 'happened_on']);
            $t->unique(['business_id', 'number']);
            $void($t);
        });

        // ---- HIV tests
        $make('hiv_tests', function (Blueprint $t) use ($void) {
            $t->unsignedInteger('contact_id')->nullable()->index();
            $t->string('code', 40)->nullable(); // somebody who does not give a name
            $t->string('sex', 1)->nullable();
            $t->unsignedTinyInteger('age')->nullable();
            $t->date('tested_on');
            $t->string('point', 12); // where: opd | ward | emergency | anc | labour | after_birth | tb | sti | asked | partner | exposure | child
            $t->string('t1', 3)->nullable();
            $t->string('t2', 3)->nullable();
            $t->string('t3', 3)->nullable(); // neg | pos
            $t->string('result', 8); // neg | pos | unclear
            $t->date('told_on')->nullable();
            $t->unsignedInteger('told_by')->nullable();
            $t->date('again_on')->nullable();
            $t->unsignedBigInteger('lab_line_id')->nullable()->unique();
            $t->string('note', 250)->nullable();
            $t->index(['business_id', 'tested_on']);
            $void($t);
        });

        // ---- people followed: HIV, tuberculosis, the child of a mother living with HIV
        $make('care_cases', function (Blueprint $t) use ($void) {
            $t->string('program', 6); // hiv | tb | baby
            $t->string('number', 40);
            $t->unsignedInteger('contact_id')->index();
            $t->unsignedInteger('mother_contact_id')->nullable()->index();
            $t->date('entered_on');
            $t->string('came', 10); // new | transfer | before (already treated here, on paper)
            $t->string('from_facility', 150)->nullable();
            $t->date('treatment_on')->nullable();
            $t->string('regimen', 60)->nullable();
            $t->date('next_on')->nullable();
            $t->string('status', 12)->default('open'); // open | cured | completed | failed | lost | died | transferred | stopped | clear | infected | wrong
            $t->date('ended_on')->nullable();
            $t->string('end_note', 250)->nullable();
            $t->string('to_facility', 150)->nullable();
            $t->text('data')->nullable();
            $t->unique(['business_id', 'program', 'number']);
            $t->index(['business_id', 'program', 'status', 'next_on']);
            $void($t);
        });
        $make('care_visits', function (Blueprint $t) {
            $t->unsignedBigInteger('case_id')->index();
            $t->string('kind', 6)->default('visit'); // visit | call (somebody who did not come was looked for)
            $t->date('seen_on');
            $t->decimal('weight', 5, 1)->nullable();
            $t->string('regimen', 60)->nullable();
            $t->unsignedSmallInteger('days')->nullable(); // medicines given for so many days
            $t->date('next_on')->nullable();
            $t->text('data')->nullable();
            $t->string('note', 500)->nullable();
            $t->index(['business_id', 'seen_on']);
        });
        $make('care_results', function (Blueprint $t) {
            $t->unsignedBigInteger('case_id')->index();
            $t->string('kind', 10); // vl | cd4 | sputum | xpert | hiv | pcr | final
            $t->date('done_on');
            $t->string('result', 10)->nullable();
            $t->unsignedInteger('value')->nullable();
            $t->string('note', 190)->nullable();
            $t->unsignedBigInteger('lab_line_id')->nullable()->unique(); // written by itself from the laboratory
            $t->index(['business_id', 'kind', 'done_on']);
        });
        $make('care_people', function (Blueprint $t) {
            $t->unsignedBigInteger('case_id')->index();
            $t->string('name', 150);
            $t->string('relation', 10); // partner | child | mother | house | other
            $t->string('sex', 1)->nullable();
            $t->unsignedTinyInteger('age')->nullable();
            $t->string('phone', 40)->nullable();
            $t->date('checked_on')->nullable();
            $t->string('result', 10)->nullable(); // hiv: neg | pos | refused ; tb: well | signs | preventive | finished
            $t->string('note', 190)->nullable();
        });

        $make('care_passed', function (Blueprint $t) { // should be in a register, is not: why (followed elsewhere, refuses)
            $t->string('program', 6);
            $t->unsignedInteger('contact_id')->index();
            $t->string('why', 190);
        });

        // ---- vaccination
        $make('vaccine_files', function (Blueprint $t) {
            $t->unsignedInteger('contact_id');
            $t->string('card_no', 40)->nullable();
            $t->string('guardian', 150)->nullable();
            $t->string('series', 190)->nullable(); // courses begun that are not in the calendar: rabies,hepb
            $t->date('closed_on')->nullable();
            $t->string('closed_why', 10)->nullable(); // moved | died | other
            $t->date('next_on')->nullable(); // the next day something is due
            $t->index(['business_id', 'next_on']);
            $t->unique(['business_id', 'contact_id']);
        });
        $make('vaccine_batches', function (Blueprint $t) {
            $t->string('vaccine', 12);
            $t->string('number', 60);
            $t->date('expires_on');
            $t->date('received_on');
            $t->unsignedInteger('doses');
            $t->unsignedInteger('thrown')->default(0);
            $t->string('thrown_why', 190)->nullable();
            $t->date('finished_on')->nullable();
            $t->index(['business_id', 'vaccine', 'finished_on']);
        });
        $make('vaccinations', function (Blueprint $t) use ($void) {
            $t->unsignedInteger('contact_id')->index();
            $t->string('vaccine', 12);
            $t->unsignedTinyInteger('dose');
            $t->date('given_on');
            $t->boolean('here')->default(1); // 0: written from the card of another health centre
            $t->unsignedBigInteger('batch_id')->nullable()->index();
            $t->string('batch_no', 60)->nullable();
            $t->decimal('weight', 5, 2)->nullable();
            $t->boolean('pregnant')->default(0);
            $t->string('why', 190)->nullable(); // given earlier than the calendar: why
            $t->string('after', 250)->nullable(); // what happened after the vaccine
            $t->boolean('after_serious')->default(0);
            $t->unsignedInteger('transaction_id')->nullable();
            $t->index(['business_id', 'given_on']);
            $void($t);
        });

        // ---- the certificates: which accident, and to whom the paper was given
        Schema::table('clinic_documents', function (Blueprint $t) {
            if (! Schema::hasColumn('clinic_documents', 'case_id')) {
                $t->unsignedBigInteger('case_id')->nullable()->index();
                $t->dateTime('handed_at')->nullable();
                $t->string('handed_as', 12)->nullable(); // patient | guardian | police | court | other
                $t->string('handed_to', 150)->nullable();
                $t->string('handed_id', 60)->nullable();
                $t->string('handed_why', 190)->nullable();
                $t->unsignedInteger('handed_by')->nullable();
            }
        });

        $col = DB::selectOne("SHOW COLUMNS FROM visit_charges WHERE Field = 'charge_type'");
        foreach (['vaccine', 'certificate'] as $type) {
            if ($col && str_starts_with($col->Type, 'enum(') && ! str_contains($col->Type, "'$type'")) {
                DB::statement('ALTER TABLE visit_charges MODIFY COLUMN charge_type '.preg_replace('/\)$/', ",'$type')", $col->Type)." NOT NULL DEFAULT 'other'");
                $col = DB::selectOne("SHOW COLUMNS FROM visit_charges WHERE Field = 'charge_type'");
            }
        }

        // the HIV register has no permission: the people who keep it are named, one by one, in Clinic settings
        foreach (['registers.injury' => ['clinic_document.issue', 'emergency.register'], 'registers.tb' => ['consultation.create', 'nursing.chart_vitals'], 'registers.vaccine' => ['consultation.create', 'nursing.chart_vitals', 'antenatal.view'], 'registers.figures' => ['clinic_report.public_health']] as $new => $has) {
            $pid = Permission::firstOrCreate(['name' => $new, 'guard_name' => 'web'])->id;
            $roles = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->whereIn('p.name', $has)->distinct()->pluck('rp.role_id');
            foreach ($roles as $rid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        foreach (['vaccinations', 'vaccine_batches', 'vaccine_files', 'care_passed', 'care_people', 'care_results', 'care_visits', 'care_cases', 'hiv_tests', 'injury_cases'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
