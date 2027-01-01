<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova hospital: two more registers (App\Utils\Registers): sickle cell disease (App\Utils\SickleCare) and mental
 * health (App\Utils\MindCare), which opens only for the people named in Clinic settings (mind_people).
 */
return new class extends Migration
{
    public function up()
    {
        $file = function (Blueprint $t, string $unique) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('contact_id')->index();
            $t->string('number', 20)->nullable();
            $t->string('status', 6)->default('open');            // asked | open | ended
            $t->date('entered_on')->nullable();
            $t->date('next_on')->nullable();
            $t->date('ended_on')->nullable();
            $t->unsignedInteger('ended_by')->nullable();
            $t->string('end_why', 12)->nullable();
            $t->string('end_words', 300)->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'number'], $unique);
            $t->index(['business_id', 'status', 'next_on']);
        };
        $struck = function (Blueprint $t) {
            $t->dateTime('struck_at')->nullable();
            $t->unsignedInteger('struck_by')->nullable();
            $t->string('struck_why', 190)->nullable();
            $t->timestamps();
        };
        if (! Schema::hasTable('sickle_files')) {
            Schema::create('sickle_files', function (Blueprint $t) use ($file) {
                $file($t, 'sickle_number_unique');
                $t->string('genotype', 8);                           // App\Utils\SickleCare::TYPES
                $t->string('sure', 8)->nullable();                   // how it is known: SickleCare::SURE
                $t->date('sure_on')->nullable();
                $t->decimal('usual_hb', 4, 1)->nullable();           // g/dl, when well
                $t->unsignedTinyInteger('usual_spleen')->nullable(); // cm under the ribs, when well
                $t->string('had', 120)->nullable();                  // SickleCare::HAD
                $t->string('takes', 60)->nullable();                 // SickleCare::TAKES
                $t->unsignedSmallInteger('hu_mg')->nullable();       // hydroxyurea, mg a day
                $t->date('hu_since')->nullable();
                $t->date('hu_changed')->nullable();
                $t->string('helps', 300)->nullable();                // what works against the pain
                $t->string('family', 300)->nullable();
            });
        }
        if (! Schema::hasTable('sickle_checks')) {
            Schema::create('sickle_checks', function (Blueprint $t) use ($struck) { // a vaccine, or an exam made once a year
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('file_id')->index();
                $t->string('kind', 8);                               // SickleCare::VACCINES, EXAMS
                $t->date('done_on');
                $t->string('result', 6)->nullable();                 // ok | watch | bad
                $t->string('note', 190)->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $struck($t);
            });
        }
        if (! Schema::hasTable('sickle_visits')) {
            Schema::create('sickle_visits', function (Blueprint $t) use ($struck) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('file_id')->index();
                $t->date('seen_on');
                $t->unsignedInteger('seen_by')->nullable();
                $t->decimal('weight', 5, 1)->nullable();
                $t->decimal('temp', 4, 1)->nullable();
                $t->unsignedTinyInteger('spo2')->nullable();
                $t->decimal('hb', 4, 1)->nullable();
                $t->decimal('neutro', 5, 2)->nullable();             // thousands per mm3
                $t->unsignedSmallInteger('platelets')->nullable();   // thousands per mm3
                $t->unsignedTinyInteger('spleen')->nullable();
                $t->unsignedSmallInteger('pain_days')->nullable();   // since the last visit
                $t->unsignedSmallInteger('missed_days')->nullable(); // of school or work
                $t->string('takes_it', 4)->nullable();               // yes | some | no
                $t->string('pregnant', 6)->nullable();               // yes | breast | no
                $t->unsignedSmallInteger('hu_mg')->nullable();
                $t->string('why_anyway', 190)->nullable();
                $t->string('note', 1000)->nullable();
                $struck($t);
                $t->index(['business_id', 'seen_on']);
            });
        }
        if (! Schema::hasTable('sickle_crises')) {
            Schema::create('sickle_crises', function (Blueprint $t) use ($struck) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('file_id')->index();
                $t->dateTime('came_at');
                $t->unsignedInteger('written_by')->nullable();
                $t->string('kinds', 80);                             // SickleCare::KINDS
                $t->unsignedTinyInteger('pain')->nullable();
                $t->decimal('temp', 4, 1)->nullable();
                $t->unsignedTinyInteger('spo2')->nullable();
                $t->decimal('hb', 4, 1)->nullable();
                $t->unsignedTinyInteger('spleen')->nullable();
                $t->string('cause', 80)->nullable();                 // SickleCare::CAUSES
                $t->string('given', 120)->nullable();                // SickleCare::GIVEN
                $t->string('danger', 120)->nullable();               // found by SickleCare::danger
                $t->string('outcome', 6)->default('here');           // here | home | kept | sent
                $t->dateTime('over_at')->nullable();
                $t->string('note', 1000)->nullable();
                $t->unsignedInteger('seen_by')->nullable();          // the doctor who took it up
                $t->dateTime('seen_at')->nullable();
                $struck($t);
                $t->index(['business_id', 'came_at']);
            });
        }
        if (! Schema::hasTable('mind_files')) {
            Schema::create('mind_files', function (Blueprint $t) use ($file) {
                $file($t, 'mind_number_unique');
                $t->unsignedInteger('asked_by')->nullable();
                $t->dateTime('asked_at')->nullable();
                $t->string('asked_why', 500)->nullable();
                $t->boolean('asked_hot')->default(0);                // today, do not leave the person alone
                $t->unsignedInteger('keeper_id')->nullable();
                $t->string('about', 100)->nullable();                // App\Utils\MindCare::ABOUT
                $t->string('came', 8)->nullable();
                $t->text('story')->nullable();
                $t->string('medicines', 500)->nullable();
                $t->string('reach', 8)->nullable();                  // how the person agrees to be called: MindCare::REACH
                $t->string('trusted_name', 120)->nullable();
                $t->string('trusted_phone', 30)->nullable();
                $t->string('word', 200)->nullable();                 // what the other carers may read, with the person's agreement
                $t->json('plan')->nullable();                        // MindCare::PLAN
                $t->string('risk', 5)->nullable();                   // none | some | now, at the last talk
                $t->date('risk_on')->nullable();
            });
        }
        if (! Schema::hasTable('mind_talks')) {
            Schema::create('mind_talks', function (Blueprint $t) use ($struck) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('file_id')->index();
                $t->date('held_on');
                $t->unsignedInteger('held_by')->nullable();
                $t->string('place', 6)->nullable();                  // here | phone | home | ward
                $t->string('feels', 6)->nullable();                  // better | same | worse
                $t->json('phq')->nullable();                         // the nine answers
                $t->unsignedTinyInteger('phq_sum')->nullable();
                $t->unsignedSmallInteger('fits')->nullable();        // since the last talk
                $t->string('takes_it', 4)->nullable();
                $t->string('medicines', 500)->nullable();
                $t->json('asked')->nullable();                       // MindCare::ASKS
                $t->string('risk', 5);
                $t->string('did', 80)->nullable();                   // MindCare::DID
                $t->string('watch_name', 120)->nullable();
                $t->string('why_anyway', 190)->nullable();
                $t->text('note')->nullable();
                $struck($t);
                $t->index(['business_id', 'held_on']);
            });
        }
        $pid = Permission::firstOrCreate(['name' => 'registers.sickle', 'guard_name' => 'web'])->id;
        foreach (DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->whereIn('p.name', ['consultation.create', 'registers.tb'])->distinct()->pluck('rp.role_id') as $rid) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        foreach (['mind_talks', 'mind_files', 'sickle_crises', 'sickle_visits', 'sickle_checks', 'sickle_files'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
