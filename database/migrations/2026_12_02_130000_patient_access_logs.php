<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/** Who opened which patient's file (App\Utils\PatientAccessLog). */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('patient_access_logs')) {
            Schema::create('patient_access_logs', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->unsignedInteger('contact_id');
                $table->unsignedBigInteger('user_id');
                $table->string('area', 20);
                $table->unsignedBigInteger('subject_id')->nullable();
                $table->string('ip', 45)->nullable();
                $table->dateTime('created_at');
                $table->index(['business_id', 'contact_id', 'created_at']);
                $table->index(['business_id', 'user_id', 'created_at']);
                $table->index(['business_id', 'created_at']);
            });
        }
        Permission::firstOrCreate(['name' => 'patient_access.view', 'guard_name' => 'web']);
        // whoever sets the clinic up reads the log
        $pid = DB::table('permissions')->where('name', 'patient_access.view')->value('id');
        $roles = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.name', 'clinic_settings.manage')->pluck('rp.role_id')->unique();
        foreach ($roles as $rid) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('patient_access_logs');
    }
};
