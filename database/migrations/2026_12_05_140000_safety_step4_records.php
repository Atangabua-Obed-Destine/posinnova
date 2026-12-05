<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova (safety step 4):
 *  - a delivery recorded by mistake can be voided with a reason (kept), its fee invoice known;
 *  - a finished imaging report that is changed keeps its earlier version (who, when, why);
 *  - a patient who died is marked deceased (no new visit, admission or booking for them).
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('delivery_records', function (Blueprint $table) {
            if (! Schema::hasColumn('delivery_records', 'fee_transaction_id')) {
                $table->unsignedInteger('fee_transaction_id')->nullable()->after('fee');
            }
            if (! Schema::hasColumn('delivery_records', 'void_reason')) {
                $table->text('void_reason')->nullable();
                $table->unsignedInteger('voided_by')->nullable();
                $table->timestamp('voided_at')->nullable();
            }
        });

        if (! Schema::hasTable('imaging_report_amendments')) {
            Schema::create('imaging_report_amendments', function (Blueprint $table) {
                $table->bigIncrements('id');
                $table->unsignedInteger('business_id')->index();
                $table->unsignedInteger('imaging_request_id')->index();
                $table->longText('old_report')->nullable();
                $table->unsignedInteger('old_reported_by')->nullable();
                $table->timestamp('old_reported_at')->nullable();
                $table->text('reason');
                $table->unsignedInteger('amended_by')->nullable();
                $table->timestamps();
            });
        }

        Schema::table('patient_details', function (Blueprint $table) {
            if (! Schema::hasColumn('patient_details', 'deceased_at')) {
                $table->dateTime('deceased_at')->nullable();
                $table->string('deceased_source', 20)->nullable();
            }
        });
    }

    public function down()
    {
        Schema::table('patient_details', function (Blueprint $table) {
            if (Schema::hasColumn('patient_details', 'deceased_at')) {
                $table->dropColumn(['deceased_at', 'deceased_source']);
            }
        });
        Schema::dropIfExists('imaging_report_amendments');
        Schema::table('delivery_records', function (Blueprint $table) {
            if (Schema::hasColumn('delivery_records', 'void_reason')) {
                $table->dropColumn(['fee_transaction_id', 'void_reason', 'voided_by', 'voided_at']);
            }
        });
    }
};
