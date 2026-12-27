<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Open bills at the till (App\Utils\OpenBills): what happened to a bill from the first order to the payment.
 * The bill itself is an ordinary sale that waits (transactions.is_suspend = 1).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('open_bill_events')) {
            return;
        }
        Schema::create('open_bill_events', function (Blueprint $t) {
            $t->bigIncrements('id');
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('location_id')->nullable();
            $t->unsignedInteger('transaction_id')->index();
            $t->unsignedInteger('user_id')->nullable();
            $t->string('kind', 12); // open, add, off, in, out, name, print, paid, later, edit, cancel
            $t->text('items')->nullable(); // [{id, n, q, u, t}]
            $t->decimal('amount', 22, 4)->default(0);
            $t->string('reason', 20)->nullable();
            $t->string('note', 191)->nullable();
            $t->unsignedInteger('other_id')->nullable(); // the other bill, when items were moved
            $t->string('bill', 191)->nullable(); // its name and number that day: the bill may be gone later
            $t->string('invoice_no', 191)->nullable();
            $t->string('idempotency_key', 64)->nullable();
            $t->timestamps();
            $t->index(['business_id', 'kind', 'created_at']);
            $t->unique(['business_id', 'idempotency_key'], 'open_bill_events_key_unique');
        });
    }

    public function down()
    {
        Schema::dropIfExists('open_bill_events');
    }
};
