<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: what an operation costs and needs (App\Utils\TheatreCosts): the kit of each operation of the list,
 * the kit of one patient, the estimate given to the family, the deposit received, what was used from the theatre's cupboard.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('procedure_kits')) {
            Schema::create('procedure_kits', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('procedure_id')->index();
                $t->unsignedInteger('variation_id')->nullable(); // null: something the pharmacy does not sell
                $t->string('name', 150);
                $t->decimal('qty', 10, 2)->default(1);
                $t->decimal('price', 22, 4)->nullable();         // only when the pharmacy does not sell it
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('theatre_kit_lines')) {
            Schema::create('theatre_kit_lines', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->unsignedInteger('variation_id')->nullable();
                $t->string('name', 150);
                $t->decimal('qty', 10, 2)->default(1);
                $t->decimal('price', 22, 4)->nullable();
                $t->dateTime('got_at')->nullable();              // seen, here, ready for the operation
                $t->unsignedBigInteger('got_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('theatre_estimates')) {
            Schema::create('theatre_estimates', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->unsignedBigInteger('procedure_id');          // an estimate for another operation is said to be old
                $t->string('ref_no', 60);
                $t->text('lines');                               // as told to the family: [{kind, label, amount, ...}]
                $t->decimal('total', 22, 4);                     // at the hospital
                $t->decimal('insurer_total', 22, 4)->default(0);
                $t->string('insurer', 191)->nullable();
                $t->decimal('kit_total', 22, 4)->default(0);     // bought by the family, besides
                $t->decimal('deposit', 22, 4)->default(0);
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('theatre_money')) {
            Schema::create('theatre_money', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->string('kind', 10);                          // deposit | refund | used (on its bill) | moved (to the stay)
                $t->decimal('amount', 22, 4);
                $t->string('method', 60)->nullable();
                $t->unsignedBigInteger('admission_id')->nullable(); // deposit: received on the bill of this stay; moved: to it
                $t->unsignedInteger('transaction_payment_id')->nullable();
                $t->string('ref', 191)->nullable();
                $t->string('note', 255)->nullable();
                $t->string('token', 40)->nullable();             // of the window: pressed twice = once
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasColumn('theatre_bookings', 'kit_mode')) {
            Schema::table('theatre_bookings', function (Blueprint $t) {
                $t->string('kit_mode', 10)->nullable();          // family | hospital | included ; null = the hospital's habit
                $t->decimal('deposit_asked', 22, 4)->nullable();
                $t->unsignedInteger('fee_transaction_id')->nullable()->index();
            });
        }
        if (Schema::hasTable('ward_stock_moves') && ! Schema::hasColumn('ward_stock_moves', 'theatre_booking_id')) {
            Schema::table('ward_stock_moves', fn (Blueprint $t) => $t->unsignedBigInteger('theatre_booking_id')->nullable()->index());
        }
    }

    public function down()
    {
        foreach (['theatre_money', 'theatre_estimates', 'theatre_kit_lines', 'procedure_kits'] as $t) {
            Schema::dropIfExists($t);
        }
        Schema::table('theatre_bookings', fn (Blueprint $t) => $t->dropColumn(['kit_mode', 'deposit_asked', 'fee_transaction_id']));
        if (Schema::hasTable('ward_stock_moves') && Schema::hasColumn('ward_stock_moves', 'theatre_booking_id')) {
            Schema::table('ward_stock_moves', fn (Blueprint $t) => $t->dropColumn('theatre_booking_id'));
        }
    }
};
