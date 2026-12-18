<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the ward cupboard (App\Utils\WardStock).
 *  - ward_stock_items: what a ward keeps, how many, when to ask the pharmacy for more, billed to the patient or not
 *  - ward_stock_batches: what is in the cupboard now, by expiry date
 *  - ward_stock_requests (+ _lines): the ward asks the pharmacy, the pharmacy gives, the ward confirms what arrived;
 *    and the other way: what the ward sends back to the pharmacy
 *  - ward_stock_moves: every movement (in, used for a patient, lent to a family, brought back, counted, lost...)
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('ward_stock_items')) {
            Schema::create('ward_stock_items', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ward_id');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('keep_qty', 12, 2)->default(0);     // how many the ward should have
                $t->decimal('ask_at', 12, 2)->nullable();       // ask for more when down to this (empty: half of keep_qty)
                $t->boolean('bill')->default(1);               // used for a patient: on his bill
                $t->boolean('active')->default(1);
                $t->unsignedBigInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['ward_id', 'variation_id']);
                $t->index(['business_id', 'ward_id']);
            });
        }
        if (! Schema::hasTable('ward_stock_batches')) {
            Schema::create('ward_stock_batches', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ward_id');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                $t->date('expiry')->nullable();
                $t->decimal('qty', 14, 4)->default(0);
                $t->decimal('unit_cost', 22, 4)->default(0);
                $t->timestamps();
                $t->index(['ward_id', 'variation_id']);
            });
        }
        if (! Schema::hasTable('ward_stock_requests')) {
            Schema::create('ward_stock_requests', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ward_id');
                $t->enum('kind', ['ask', 'back'])->default('ask'); // ask the pharmacy / send back to the pharmacy
                $t->string('ref_no', 30);
                $t->unsignedInteger('location_id')->nullable();   // the pharmacy (branch) it comes from / goes to
                $t->enum('status', ['sent', 'issued', 'received', 'cancelled'])->default('sent');
                $t->boolean('urgent')->default(0);
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('asked_by')->nullable();
                $t->dateTime('asked_at')->nullable();
                $t->unsignedBigInteger('issued_by')->nullable();
                $t->dateTime('issued_at')->nullable();
                $t->string('issue_note', 500)->nullable();
                $t->unsignedInteger('transaction_id')->nullable(); // the department issue that took it out of the pharmacy
                $t->unsignedBigInteger('received_by')->nullable();
                $t->dateTime('received_at')->nullable();
                $t->string('receive_note', 500)->nullable();
                $t->unsignedBigInteger('cancelled_by')->nullable();
                $t->dateTime('cancelled_at')->nullable();
                $t->string('cancel_why', 300)->nullable();
                $t->string('token', 60)->nullable()->unique();
                $t->timestamps();
                $t->unique(['business_id', 'ref_no']);
                $t->index(['business_id', 'status']);
            });
        }
        if (! Schema::hasTable('ward_stock_request_lines')) {
            Schema::create('ward_stock_request_lines', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedBigInteger('request_id')->index();
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                $t->decimal('asked_qty', 12, 2)->default(0);
                $t->decimal('issued_qty', 12, 2)->nullable();
                $t->decimal('received_qty', 12, 2)->nullable();
                $t->decimal('unit_cost', 22, 4)->default(0);
                $t->text('batches')->nullable();   // [[expiry|null, qty], ...] given by the pharmacy / sent back by the ward
                $t->string('back_to', 10)->nullable(); // sent back: shelf (sold again) or destroy (expired, damaged)
                $t->string('note', 300)->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('ward_stock_moves')) {
            Schema::create('ward_stock_moves', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('ward_id');
                $t->unsignedInteger('product_id');
                $t->unsignedInteger('variation_id');
                // in: from the pharmacy · use: for a patient · lend: the family brings it back · back: brought back ·
                // bill: a loan put on the bill · out: sent back to the pharmacy · send/get: to/from another ward ·
                // count: a count found more or less · loss: expired, broken, lost
                $t->enum('kind', ['in', 'use', 'lend', 'back', 'bill', 'out', 'send', 'get', 'count', 'loss']);
                $t->decimal('units', 12, 2);          // how many this line is about
                $t->decimal('qty', 12, 2);            // what it did to the cupboard (+ in, - out)
                $t->decimal('owed', 12, 2)->nullable(); // lend: still to bring back or to bill
                $t->decimal('unit_cost', 22, 4)->default(0);
                $t->decimal('unit_price', 22, 4)->nullable(); // billed to the patient
                $t->date('expiry')->nullable();
                $t->text('taken')->nullable();        // [[batch id, qty], ...]: what to put back when crossed out
                $t->unsignedInteger('contact_id')->nullable();
                $t->unsignedBigInteger('admission_id')->nullable();
                $t->unsignedBigInteger('visit_id')->nullable();
                $t->unsignedInteger('transaction_id')->nullable(); // the patient's invoice
                $t->unsignedBigInteger('request_id')->nullable();
                $t->unsignedBigInteger('other_ward_id')->nullable();
                $t->unsignedBigInteger('loan_id')->nullable();    // back / bill: the loan it settles
                $t->string('reason', 30)->nullable();
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('done_by')->nullable();
                $t->unsignedBigInteger('checked_by')->nullable(); // counted with / handed over to
                $t->dateTime('done_at');
                $t->dateTime('voided_at')->nullable();
                $t->unsignedBigInteger('voided_by')->nullable();
                $t->string('void_why', 300)->nullable();
                $t->string('token', 60)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'ward_id', 'done_at']);
                $t->index(['contact_id']);
                $t->index(['admission_id']);
                $t->index(['kind', 'owed']);
                $t->unique(['token', 'variation_id', 'kind']);
            });
        }
    }

    public function down()
    {
        foreach (['ward_stock_moves', 'ward_stock_request_lines', 'ward_stock_requests', 'ward_stock_batches', 'ward_stock_items'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
