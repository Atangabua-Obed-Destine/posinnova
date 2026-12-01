<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova hospital, step 2.
 *
 * Emergency (App\Utils\ClinicEmergency): a visit of type 'emergency' with a triage level
 * (1 red immediate, 2 orange very urgent, 3 yellow urgent, 4 green standard), the complaint and how the
 * patient arrived; treated first and paid after. An unidentified patient gets a file at once and is
 * identified later (patient_details.is_unidentified).
 *
 * Documents (App\Utils\ClinicDocuments): medical certificate, sick leave, referral letter and the reply
 * received (counter-referral), birth declaration, medical death certificate. Numbered per type and year,
 * printed, never deleted (voided with a reason).
 */
return new class extends Migration
{
    public function up()
    {
        DB::statement("ALTER TABLE visits MODIFY COLUMN type ENUM('opd','inpatient','emergency') NOT NULL DEFAULT 'opd'");
        Schema::table('visits', function (Blueprint $table) {
            if (! Schema::hasColumn('visits', 'triage_level')) {
                $table->unsignedTinyInteger('triage_level')->nullable()->after('type');
                $table->timestamp('triage_at')->nullable()->after('triage_level');
                $table->unsignedInteger('triage_by')->nullable()->after('triage_at');
                $table->string('chief_complaint', 255)->nullable()->after('triage_by');
                $table->string('arrival_mode', 30)->nullable()->after('chief_complaint');
                $table->index(['business_id', 'type', 'visit_date']);
            }
        });
        Schema::table('patient_details', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_details', 'is_unidentified')) {
                $table->boolean('is_unidentified')->default(0)->after('file_number');
                $table->string('unidentified_note', 255)->nullable()->after('is_unidentified');
                $table->timestamp('identified_at')->nullable()->after('unidentified_note');
            }
        });

        if (! Schema::hasTable('clinic_documents')) {
            Schema::create('clinic_documents', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id');
                $table->string('type', 30);
                $table->string('number', 40);
                $table->unsignedInteger('contact_id');
                $table->unsignedBigInteger('visit_id')->nullable();
                $table->unsignedBigInteger('consultation_id')->nullable();
                $table->unsignedBigInteger('admission_id')->nullable();
                $table->unsignedBigInteger('delivery_id')->nullable();
                $table->unsignedBigInteger('morgue_record_id')->nullable();
                $table->longText('data')->nullable();
                $table->unsignedInteger('issued_by');
                $table->timestamp('issued_at')->nullable();
                $table->unsignedSmallInteger('prints')->default(0);
                $table->timestamp('voided_at')->nullable();
                $table->unsignedInteger('voided_by')->nullable();
                $table->string('void_reason', 255)->nullable();
                $table->timestamps();
                $table->unique(['business_id', 'number']);
                $table->index(['business_id', 'contact_id']);
                $table->index(['business_id', 'type', 'issued_at']);
            });
        }

        foreach (['emergency.register', 'clinic_document.issue', 'clinic_document.void'] as $p) {
            Permission::firstOrCreate(['name' => $p, 'guard_name' => 'web']);
        }
        // whoever checks patients in registers emergencies; whoever consults or delivers issues documents;
        // whoever sets the clinic up may void one
        $this->grantTo('emergency.register', ['visit.create']);
        $this->grantTo('clinic_document.issue', ['consultation.create', 'delivery.record']);
        $this->grantTo('clinic_document.void', ['clinic_settings.manage']);
    }

    private function grantTo($new, array $holders_of)
    {
        $pid = DB::table('permissions')->where('name', $new)->value('id');
        $roles = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->whereIn('p.name', $holders_of)->pluck('rp.role_id')->unique();
        foreach ($roles as $rid) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
        }
    }

    public function down()
    {
        Schema::dropIfExists('clinic_documents');
    }
};
