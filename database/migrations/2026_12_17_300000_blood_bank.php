<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/** PosInnova hospital: the blood bank (App\Utils\BloodBank, App\Utils\BloodCare). */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('blood_donors')) {
            Schema::create('blood_donors', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->string('name', 150);
                $table->string('sex', 1)->nullable();
                $table->date('date_of_birth')->nullable();
                $table->string('phone', 40)->nullable();
                $table->string('id_number', 60)->nullable();
                $table->string('address', 190)->nullable();
                $table->string('blood_group', 5)->nullable();
                $table->string('fit', 10)->default('ok'); // ok | later | never
                $table->date('fit_from')->nullable();
                $table->string('fit_why', 500)->nullable();
                $table->text('notes')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->index(['business_id', 'name']);
                $table->index(['business_id', 'blood_group']);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('blood_donations')) {
            Schema::create('blood_donations', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('donor_id')->index();
                $table->string('kind', 12); // family (for a patient) | free
                $table->unsignedInteger('for_contact_id')->nullable()->index();
                $table->dateTime('came_at');
                $table->decimal('weight', 5, 1)->nullable();
                $table->decimal('hb', 4, 1)->nullable();
                $table->unsignedSmallInteger('bp_systolic')->nullable();
                $table->unsignedSmallInteger('bp_diastolic')->nullable();
                $table->unsignedSmallInteger('pulse')->nullable();
                $table->decimal('temperature', 4, 1)->nullable();
                $table->text('answers')->nullable();
                $table->string('outcome', 10); // given | refused
                $table->string('refused_why', 500)->nullable();
                $table->date('back_from')->nullable();
                $table->string('why_anyway', 190)->nullable();
                $table->unsignedSmallInteger('volume')->nullable();
                $table->string('donor_unwell', 250)->nullable();
                $table->boolean('call_back')->default(0); // a test to talk about, face to face
                $table->dateTime('told_at')->nullable();
                $table->unsignedInteger('told_by')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->index(['business_id', 'came_at']);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('blood_bags')) {
            Schema::create('blood_bags', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->string('number', 40);
                $table->string('product', 10); // whole | red | plasma | platelets
                $table->string('blood_group', 5)->nullable();
                $table->unsignedSmallInteger('volume')->nullable();
                $table->string('source', 10); // own | other
                $table->string('facility', 150)->nullable();
                $table->unsignedBigInteger('donation_id')->nullable()->index();
                $table->unsignedBigInteger('parent_id')->nullable()->index();
                $table->unsignedInteger('for_contact_id')->nullable(); // brought for this patient
                $table->boolean('paid_elsewhere')->default(0);
                $table->date('collected_on')->nullable();
                $table->date('expires_on');
                $table->string('status', 12)->default('to_test'); // to_test | free | held | out | used | thrown | sent | split
                $table->string('t_hiv', 3)->nullable();
                $table->string('t_hbv', 3)->nullable();
                $table->string('t_hcv', 3)->nullable();
                $table->string('t_syphilis', 3)->nullable(); // neg | pos
                $table->boolean('tested_elsewhere')->default(0);
                $table->dateTime('tested_at')->nullable();
                $table->unsignedInteger('tested_by')->nullable();
                $table->string('thrown_why', 12)->nullable();
                $table->string('thrown_note', 250)->nullable();
                $table->dateTime('thrown_at')->nullable();
                $table->unsignedInteger('thrown_by')->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->unique(['business_id', 'number']);
                $table->index(['business_id', 'status', 'expires_on']);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('blood_requests')) {
            Schema::create('blood_requests', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->string('ref_no', 40);
                $table->unsignedInteger('contact_id')->index();
                $table->unsignedBigInteger('admission_id')->nullable()->index();
                $table->unsignedBigInteger('visit_id')->nullable();
                $table->unsignedBigInteger('theatre_booking_id')->nullable()->index();
                $table->string('product', 10);
                $table->unsignedTinyInteger('units');
                $table->unsignedSmallInteger('ml')->nullable(); // a child: how much to give
                $table->string('urgency', 10); // now | urgent | planned
                $table->dateTime('needed_at');
                $table->string('reason', 12);
                $table->string('reason_note', 250)->nullable();
                $table->decimal('hb', 4, 1)->nullable();
                $table->string('before', 10)->nullable(); // blood before: no | yes | reacted | unknown
                $table->string('patient_group', 5)->nullable(); // found on the tube of this request
                $table->dateTime('group_at')->nullable();
                $table->unsignedInteger('group_by')->nullable();
                $table->string('group_why', 190)->nullable();
                $table->string('status', 10)->default('open'); // open | done | cancelled
                $table->string('cancel_reason', 12)->nullable();
                $table->string('cancel_note', 250)->nullable();
                $table->dateTime('closed_at')->nullable();
                $table->unsignedInteger('closed_by')->nullable();
                $table->unsignedInteger('requested_by')->nullable();
                $table->index(['business_id', 'status']);
                $table->index(['business_id', 'created_at']);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('blood_issues')) {
            Schema::create('blood_issues', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('request_id')->index();
                $table->unsignedBigInteger('bag_id')->index();
                $table->unsignedInteger('contact_id')->index();
                $table->string('status', 10); // bad | held | let_go | out | back | running | done | stopped
                $table->string('crossmatch', 5); // ok | bad | none (no time) | na (plasma, platelets)
                $table->string('why_anyway', 190)->nullable();
                $table->dateTime('matched_at');
                $table->unsignedInteger('matched_by')->nullable();
                $table->dateTime('out_at')->nullable();
                $table->unsignedInteger('out_by')->nullable();
                $table->string('taken_by', 150)->nullable();
                $table->decimal('fee', 22, 4)->default(0);
                $table->boolean('reduced')->default(0); // the family gave blood
                $table->unsignedInteger('transaction_id')->nullable();
                $table->dateTime('back_at')->nullable();
                $table->unsignedInteger('back_by')->nullable();
                $table->string('back_why', 190)->nullable();
                $table->dateTime('started_at')->nullable();
                $table->unsignedInteger('started_by')->nullable();
                $table->unsignedInteger('second_id')->nullable();
                $table->string('second_name', 150)->nullable();
                $table->text('checks')->nullable();
                $table->string('start_why', 190)->nullable();
                $table->dateTime('ended_at')->nullable();
                $table->unsignedInteger('ended_by')->nullable();
                $table->unsignedSmallInteger('ml')->nullable();
                $table->string('stop_why', 190)->nullable();
                $table->text('signs')->nullable(); // a reaction
                $table->string('severity', 8)->nullable();
                $table->dateTime('reaction_at')->nullable();
                $table->unsignedInteger('reaction_by')->nullable();
                $table->string('reaction_done', 1000)->nullable();
                $table->string('finding', 1000)->nullable();
                $table->unsignedInteger('finding_by')->nullable();
                $table->dateTime('finding_at')->nullable();
                $table->index(['business_id', 'status']);
                $table->index(['business_id', 'out_at']);
                $table->timestamps();
            });
        }
        if (! Schema::hasTable('blood_readings')) {
            Schema::create('blood_readings', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('request_id')->index();
                $table->unsignedBigInteger('issue_id')->index();
                $table->dateTime('taken_at');
                $table->unsignedSmallInteger('bp_systolic')->nullable();
                $table->unsignedSmallInteger('bp_diastolic')->nullable();
                $table->unsignedSmallInteger('pulse')->nullable();
                $table->unsignedSmallInteger('spo2')->nullable();
                $table->unsignedSmallInteger('respiratory_rate')->nullable();
                $table->decimal('temperature', 4, 1)->nullable();
                $table->unsignedInteger('recorded_by')->nullable();
                $table->timestamps();
            });
        }

        // the money of the blood has a line of its own on the bill and in the reports
        $col = DB::selectOne("SHOW COLUMNS FROM visit_charges WHERE Field = 'charge_type'");
        if ($col && str_starts_with($col->Type, 'enum(') && ! str_contains($col->Type, "'blood'")) {
            DB::statement('ALTER TABLE visit_charges MODIFY COLUMN charge_type '.preg_replace('/\)$/', ",'blood')", $col->Type)." NOT NULL DEFAULT 'other'");
        }

        foreach (['blood.ask', 'blood.work', 'blood.follow'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        // those who already do this work: the doctors ask, the laboratory keeps the blood
        foreach (['blood.ask' => ['consultation.create', 'theatre.book'], 'blood.work' => ['lab_result.enter'], 'blood.follow' => ['lab_result.validate']] as $new => $has) {
            $pid = DB::table('permissions')->where('name', $new)->value('id');
            $roles = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->whereIn('p.name', $has)->distinct()->pluck('rp.role_id');
            foreach ($roles as $rid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        foreach (['blood_readings', 'blood_issues', 'blood_requests', 'blood_bags', 'blood_donations', 'blood_donors'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
