<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: who the morgue fees are billed to. A hospital patient's own account; a body brought
 * from outside gets a customer account for the family (App\Utils\MorgueBill), kept apart from contact_id
 * (which means "this was our patient").
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('morgue_records', function (Blueprint $table) {
            if (! Schema::hasColumn('morgue_records', 'bill_contact_id')) {
                $table->unsignedInteger('bill_contact_id')->nullable()->after('contact_id');
            }
        });
    }

    public function down()
    {
        Schema::table('morgue_records', function (Blueprint $table) {
            $table->dropColumn('bill_contact_id');
        });
    }
};
