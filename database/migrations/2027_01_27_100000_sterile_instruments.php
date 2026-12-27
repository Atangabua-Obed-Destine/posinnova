<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova theatre: the sets of instruments and their sterilisation (App\Utils\SterileCare): the machines, the sets,
 * each load of a machine with its proof, and for each set of a load the operation it was opened for.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('sterilisers')) {
            Schema::create('sterilisers', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->string('name', 100);
                $t->string('kind', 10);                              // App\Utils\SterileCare::KINDS
                $t->unsignedSmallInteger('temp')->nullable();        // what the machine usually does
                $t->unsignedSmallInteger('minutes')->nullable();
                $t->boolean('is_active')->default(1);
                $t->string('off_note', 190)->nullable();             // out of order: why
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('instrument_sets')) {
            Schema::create('instrument_sets', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id')->index();
                $t->string('name', 120);
                $t->unsignedSmallInteger('pieces')->nullable();      // how many there must be
                $t->text('content')->nullable();                     // one line for each kind of piece
                $t->json('procedure_ids')->nullable();               // the operations it is for
                $t->boolean('is_active')->default(1);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('sterile_loads')) {
            Schema::create('sterile_loads', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('steriliser_id')->index();
                $t->string('ref_no', 40)->nullable();                // on the label of each set
                $t->unsignedSmallInteger('temp')->nullable();
                $t->unsignedSmallInteger('minutes')->nullable();
                $t->dateTime('started_at');
                $t->unsignedBigInteger('started_by')->nullable();
                $t->string('note', 250)->nullable();
                $t->dateTime('done_at')->nullable();
                $t->unsignedBigInteger('done_by')->nullable();
                $t->string('strip', 5)->nullable();                  // yes | no | none (no strip in the hospital)
                $t->boolean('dry')->nullable();
                $t->string('why_anyway', 190)->nullable();
                $t->dateTime('failed_at')->nullable();               // at the end, or found out later
                $t->unsignedBigInteger('failed_by')->nullable();
                $t->string('fail_reason', 10)->nullable();           // App\Utils\SterileCare::FAIL
                $t->string('fail_note', 250)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'done_at']);
                $t->index(['business_id', 'failed_at']);
            });
        }
        if (! Schema::hasTable('sterile_packs')) {
            Schema::create('sterile_packs', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('sterile_load_id')->index();
                $t->unsignedBigInteger('instrument_set_id')->index();
                $t->unsignedSmallInteger('found')->nullable();       // pieces counted before it went in
                $t->string('found_note', 190)->nullable();
                $t->date('expires_on')->nullable();
                $t->dateTime('used_at')->nullable();
                $t->unsignedBigInteger('used_by')->nullable();
                $t->unsignedBigInteger('theatre_booking_id')->nullable()->index();
                $t->unsignedInteger('contact_id')->nullable()->index();
                $t->string('used_for', 190)->nullable();             // opened outside the theatre: for what, for whom
                $t->string('why_anyway', 190)->nullable();
                $t->string('spoiled', 10)->nullable();               // App\Utils\SterileCare::SPOILED
                $t->dateTime('spoiled_at')->nullable();
                $t->unsignedBigInteger('spoiled_by')->nullable();
                $t->dateTime('checked_at')->nullable();              // the load had failed: the patient was seen
                $t->unsignedBigInteger('checked_by')->nullable();
                $t->string('checked_words', 250)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'used_at']);
            });
        }
    }

    public function down()
    {
        foreach (['sterile_packs', 'sterile_loads', 'instrument_sets', 'sterilisers'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
