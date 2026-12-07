<?php

use App\Utils\ClinicIcd10;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: the whole WHO ICD-10 (2019, English and French) for every clinic, not only the common list.
 *  - icd10_codes.common: 1 = the common list (database/data/icd10_cameroon.php, local words, first in every search);
 *    the other codable codes come from database/data/icd10_who_2019.tsv with their report line worked out by
 *    ClinicIcd10::RULES / MAPE_RULES.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('icd10_codes', 'common')) {
            Schema::table('icd10_codes', function (Blueprint $table) {
                $table->boolean('common')->default(false)->after('mape');
                $table->index(['is_active', 'common'], 'icd10_codes_active_common');
            });
        }
        ClinicIcd10::syncBuiltIn();
    }

    public function down()
    {
        if (Schema::hasColumn('icd10_codes', 'common')) {
            // back to the common list only (codes picked on consultations are kept in consultation_diagnoses)
            \DB::table('icd10_codes')->where('business_id', 0)->where('common', 0)->delete();
            Schema::table('icd10_codes', function (Blueprint $table) {
                $table->dropIndex('icd10_codes_active_common');
                $table->dropColumn('common');
            });
        }
    }
};
