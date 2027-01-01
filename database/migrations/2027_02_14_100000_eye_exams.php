<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/** PosInnova hospital: eye exams and prescriptions of glasses (App\Utils\EyeCare). One row per exam, with its glasses when some are prescribed. */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('eye_exams')) {
            Schema::create('eye_exams', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->date('seen_on');
                $t->unsignedInteger('seen_by')->nullable();
                foreach (['r', 'l'] as $e) {
                    foreach (['va', 'own', 'pin', 'best', 'near'] as $k) { // without glasses, with the old ones, pinhole, with the new ones, reading
                        $t->string($k.'_'.$e, 5)->nullable();
                    }
                    $t->decimal('iop_'.$e, 4, 1)->nullable();
                    $t->decimal('sph_'.$e, 5, 2)->nullable();
                    $t->decimal('cyl_'.$e, 5, 2)->nullable();
                    $t->unsignedTinyInteger('axis_'.$e)->nullable();
                    $t->decimal('add_'.$e, 4, 2)->nullable();
                    $t->decimal('prism_'.$e, 4, 2)->nullable();
                    $t->string('base_'.$e, 4)->nullable();
                }
                $t->boolean('glasses')->default(false);
                $t->decimal('pd', 4, 1)->nullable();
                $t->string('for_what', 8)->nullable();          // EyeCare::USES
                $t->string('lens', 40)->nullable();             // EyeCare::LENSES
                $t->date('until_on')->nullable();
                $t->string('note', 1000)->nullable();
                $t->string('advice', 500)->nullable();          // printed for the patient
                $t->string('why', 190)->nullable();
                $t->date('next_on')->nullable();
                $t->string('making', 8)->nullable();            // ordered | ready | given | dropped
                $t->string('frame', 150)->nullable();
                $t->string('maker', 120)->nullable();
                $t->date('due_on')->nullable();
                $t->date('ordered_on')->nullable();
                $t->date('ready_on')->nullable();
                $t->date('given_on')->nullable();
                $t->unsignedInteger('given_by')->nullable();
                $t->string('making_note', 190)->nullable();
                $t->string('token', 40)->nullable()->unique('eye_exams_token_unique');
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_why', 190)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'making']);
                $t->index(['business_id', 'next_on']);
            });
        }
        if (! Permission::where('name', 'eyes.work')->where('guard_name', 'web')->exists()) {
            $pid = Permission::firstOrCreate(['name' => 'eyes.work', 'guard_name' => 'web'])->id;
            foreach (DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('p.name', 'consultation.create')->distinct()->pluck('rp.role_id') as $rid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
            }
            app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
        }
    }

    public function down()
    {
        Schema::dropIfExists('eye_exams');
    }
};
