<?php

use App\Utils\ClinicAllergies;
use App\Utils\ClinicIcd10;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * Hospital step 3: ICD-10 coded diagnoses, the ministry's monthly figures and weekly notifiable diseases (MAPE),
 * allergies asked and checked when prescribing, and how an inpatient stay ended (for the monthly report).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('icd10_codes')) {
            Schema::create('icd10_codes', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id')->default(0); // 0 = the built-in list, for every clinic
                $table->string('code', 10);
                $table->string('title_en', 255);
                $table->string('title_fr', 255);
                $table->string('keywords', 500)->nullable();
                $table->string('report_group', 30)->default('other');
                $table->string('mape', 30)->nullable();
                $table->boolean('is_active')->default(true);
                $table->timestamps();
                $table->unique(['business_id', 'code']);
                $table->index('code');
            });
        }

        if (! Schema::hasTable('consultation_diagnoses')) {
            Schema::create('consultation_diagnoses', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('business_id');
                $table->unsignedBigInteger('consultation_id');
                $table->unsignedBigInteger('visit_id')->nullable();
                $table->unsignedInteger('contact_id');
                $table->string('code', 10);
                $table->string('title', 255);
                $table->string('report_group', 30)->default('other');
                $table->string('mape', 30)->nullable();
                $table->boolean('is_primary')->default(false);
                $table->enum('certainty', ['confirmed', 'suspected'])->default('confirmed');
                $table->boolean('is_new_case')->default(true);
                $table->dateTime('diagnosed_at');
                $table->unsignedBigInteger('diagnosed_by')->nullable();
                $table->dateTime('notified_at')->nullable();
                $table->unsignedBigInteger('notified_by')->nullable();
                $table->timestamps();
                $table->index('consultation_id');
                $table->index(['business_id', 'diagnosed_at']);
                $table->index(['business_id', 'contact_id', 'code']);
                $table->index(['business_id', 'mape', 'diagnosed_at']);
            });
        }

        Schema::table('patient_details', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_details', 'allergy_status')) {
                $table->enum('allergy_status', ['unknown', 'none', 'known'])->default('unknown')->after('known_allergies');
                $table->dateTime('allergies_checked_at')->nullable()->after('allergy_status');
                $table->unsignedBigInteger('allergies_checked_by')->nullable()->after('allergies_checked_at');
            }
        });
        // what is already written: a list → known; "none", "RAS", "aucune" → none (and the word cleared)
        DB::table('patient_details')->whereNotNull('known_allergies')->where('known_allergies', '!=', '')->orderBy('id')
            ->select('id', 'known_allergies')->chunk(500, function ($rows) {
                foreach ($rows as $r) {
                    $st = ClinicAllergies::statusFromText($r->known_allergies);
                    DB::table('patient_details')->where('id', $r->id)->update($st === 'none'
                        ? ['allergy_status' => 'none', 'known_allergies' => null] : ['allergy_status' => $st]);
                }
            });

        Schema::table('consultation_prescriptions', function (Blueprint $table) {
            if (! Schema::hasColumn('consultation_prescriptions', 'allergy_reason')) {
                $table->string('allergy_reason', 191)->nullable()->after('notes');
                $table->unsignedBigInteger('allergy_reason_by')->nullable()->after('allergy_reason');
            }
        });

        Schema::table('admissions', function (Blueprint $table) {
            if (! Schema::hasColumn('admissions', 'discharge_outcome')) {
                $table->enum('discharge_outcome', ['recovered', 'improved', 'referred', 'against_advice', 'absconded', 'died'])->nullable()->after('discharge_notes');
            }
        });

        Permission::firstOrCreate(['name' => 'clinic_report.public_health', 'guard_name' => 'web']);
        // whoever sees every doctor's reports sees the ministry's
        $pid = DB::table('permissions')->where('name', 'clinic_report.public_health')->value('id');
        $roles = DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')
            ->where('p.name', 'clinic_report.all_doctors')->pluck('rp.role_id')->unique();
        foreach ($roles as $rid) {
            DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
        }

        ClinicIcd10::syncBuiltIn();
    }

    public function down()
    {
        Schema::dropIfExists('consultation_diagnoses');
        Schema::dropIfExists('icd10_codes');
    }
};
