<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: oxygen (App\Utils\OxygenCare): the bottles and the machines, who is on oxygen, at what flow and from
 * what, what is left, and what goes on the bill.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('oxygen_sources')) {
            Schema::create('oxygen_sources', function (Blueprint $t) { // one row for each full bottle received; a machine; a wall outlet
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('kind', 8);                               // App\Utils\OxygenCare::KINDS
                $t->string('name', 60);                              // a bottle: its number, written on it
                $t->decimal('size_l', 6, 1)->nullable();             // litres of water the bottle would hold
                $t->unsignedSmallInteger('full_bar')->nullable();
                $t->decimal('bar', 6, 1)->nullable();                // the last gauge reading
                $t->dateTime('bar_at')->nullable();
                $t->decimal('max_lpm', 5, 1)->nullable();            // a machine: the most it gives
                $t->unsignedBigInteger('ward_id')->nullable()->index(); // null: in the store
                $t->date('received_on')->nullable();
                $t->string('delivery', 14)->nullable();              // the bottles received together
                $t->string('supplier', 120)->nullable();
                $t->decimal('cost', 22, 4)->nullable();
                $t->dateTime('opened_at')->nullable();
                $t->dateTime('empty_at')->nullable();
                $t->dateTime('broken_at')->nullable();
                $t->dateTime('gone_at')->nullable();                 // given back, lost, faulty, entered by mistake
                $t->string('gone_why', 10)->nullable();              // App\Utils\OxygenCare::GONE
                $t->string('gone_note', 250)->nullable();
                $t->unsignedBigInteger('gone_by')->nullable();
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'kind', 'gone_at']);
            });
        }
        if (! Schema::hasTable('oxygen_readings')) {
            Schema::create('oxygen_readings', function (Blueprint $t) { // each time the gauge of a bottle was read
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('source_id')->index();
                $t->decimal('bar', 6, 1);
                $t->decimal('lost_l', 9, 1)->default(0);             // litres gone that no patient explains (+), or more left than thought (-)
                $t->dateTime('read_at');
                $t->unsignedBigInteger('read_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'read_at']);
            });
        }
        if (! Schema::hasTable('oxygen_courses')) {
            Schema::create('oxygen_courses', function (Blueprint $t) { // a patient on oxygen, from the start to the stop
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedBigInteger('admission_id')->nullable()->index();
                $t->unsignedBigInteger('visit_id')->nullable()->index();
                $t->string('goal', 10)->default('usual');            // App\Utils\OxygenCare::GOALS
                $t->unsignedTinyInteger('target_min');
                $t->unsignedTinyInteger('target_max');
                $t->unsignedTinyInteger('every_h')->default(4);      // oxygen in the blood checked again after so many hours
                $t->unsignedBigInteger('ordered_by')->nullable();    // the doctor who said so
                $t->dateTime('ordered_at')->nullable();
                $t->string('order_note', 300)->nullable();
                $t->dateTime('started_at');
                $t->unsignedBigInteger('started_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->unsignedBigInteger('ended_by')->nullable();
                $t->string('end_why', 10)->nullable();               // App\Utils\OxygenCare::END
                $t->string('end_note', 250)->nullable();
                $t->string('bill', 5)->default('none');              // App\Utils\OxygenCare::BILL, as it was on the day it began
                $t->decimal('price', 22, 4)->default(0);
                $t->timestamps();
                $t->index(['business_id', 'ended_at']);
            });
        }
        if (! Schema::hasTable('oxygen_flows')) {
            Schema::create('oxygen_flows', function (Blueprint $t) { // each change of flow, of bottle or of mask begins another line
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('course_id')->index();
                $t->unsignedBigInteger('source_id')->index();
                $t->unsignedBigInteger('ward_id')->nullable();
                $t->string('device', 10);                            // App\Utils\OxygenCare::DEVICES
                $t->decimal('lpm', 5, 2);
                $t->dateTime('from_at');
                $t->dateTime('to_at')->nullable();
                $t->unsignedBigInteger('set_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'from_at']);
            });
        }
        if (! Schema::hasTable('oxygen_charges')) {
            Schema::create('oxygen_charges', function (Blueprint $t) { // what was put on the bill
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('course_id')->index();
                $t->decimal('units', 10, 2);
                $t->decimal('price', 22, 4);
                $t->unsignedInteger('transaction_id')->nullable()->index();
                $t->dateTime('upto_at');
                $t->timestamps();
                $t->index(['business_id', 'upto_at']);
            });
        }
        $col = DB::selectOne("SHOW COLUMNS FROM visit_charges WHERE Field = 'charge_type'");
        if ($col && stripos($col->Type, 'enum') === 0 && ! str_contains($col->Type, "'oxygen'")) {
            DB::statement('ALTER TABLE visit_charges MODIFY COLUMN charge_type '.preg_replace('/\)$/', ",'oxygen')", $col->Type)." NOT NULL DEFAULT 'other'");
        }
    }

    public function down()
    {
        foreach (['oxygen_charges', 'oxygen_flows', 'oxygen_courses', 'oxygen_readings', 'oxygen_sources'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
