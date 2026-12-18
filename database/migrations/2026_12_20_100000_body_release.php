<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: releasing a body with the family's whole bill (App\Utils\BodyRelease).
 * Who took the body, who answers for what is still owed and by when, and which invoices were owed that day.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('morgue_records', function (Blueprint $t) {
            if (! Schema::hasColumn('morgue_records', 'released_to_link')) {
                $t->string('released_to_link', 100)->nullable()->after('released_to');      // relationship to the deceased
                $t->string('released_to_phone', 60)->nullable()->after('released_to_link');
                $t->string('released_to_id_no', 60)->nullable()->after('released_to_phone'); // national ID card (CNI) / passport
                $t->string('burial_place', 191)->nullable()->after('released_to_id_no');
                $t->string('debtor_name', 191)->nullable()->after('release_balance_reason');  // who answers for what is owed
                $t->string('debtor_link', 100)->nullable()->after('debtor_name');
                $t->string('debtor_phone', 60)->nullable()->after('debtor_link');
                $t->string('debtor_id_no', 60)->nullable()->after('debtor_phone');
                $t->string('debtor_place', 191)->nullable()->after('debtor_id_no');
                $t->date('pay_by')->nullable()->after('debtor_place');
                $t->unsignedBigInteger('release_owing_by')->nullable()->after('pay_by');      // who allowed it (or the help file)
                $t->unsignedBigInteger('social_case_id')->nullable()->after('release_owing_by');
                $t->text('release_invoices')->nullable()->after('social_case_id');           // [invoice id, ...] owed that day
                $t->dateTime('debt_settled_at')->nullable()->after('release_invoices');
            }
        });
    }

    public function down()
    {
        Schema::table('morgue_records', function (Blueprint $t) {
            foreach (['released_to_link', 'released_to_phone', 'released_to_id_no', 'burial_place', 'debtor_name', 'debtor_link', 'debtor_phone', 'debtor_id_no',
                'debtor_place', 'pay_by', 'release_owing_by', 'social_case_id', 'release_invoices', 'debt_settled_at'] as $c) {
                if (Schema::hasColumn('morgue_records', $c)) {
                    $t->dropColumn($c);
                }
            }
        });
    }
};
