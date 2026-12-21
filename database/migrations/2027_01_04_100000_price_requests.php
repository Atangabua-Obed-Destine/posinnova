<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova: price requests (requests for quotation). The business lists what it wants to buy, sends each
 * supplier a private link, the suppliers answer with what they have and their prices (and may propose
 * substitutes or other products), the business compares and turns the chosen answers into purchase orders.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::create('price_requests', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('business_id')->index();
            $t->unsignedInteger('location_id')->nullable();
            $t->string('ref_no', 40);
            $t->string('title', 191)->nullable();
            $t->text('notes')->nullable();                     // what the suppliers read above the list
            $t->dateTime('deadline')->nullable();
            $t->string('status', 20)->default('draft');        // draft | open | ordered | cancelled (closed = open and past the deadline, or closed_at)
            $t->boolean('allow_offers')->default(1);           // suppliers may propose substitutes and other products
            $t->string('lang', 5)->default('fr');              // the suppliers' page opens in this language
            $t->unsignedInteger('requisition_id')->nullable();  // the purchase requisition it came from
            $t->unsignedInteger('approved_by')->nullable();
            $t->dateTime('approved_at')->nullable();
            $t->dateTime('opened_at')->nullable();             // when it was opened for answers
            $t->dateTime('closed_at')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->index(['business_id', 'status']);
        });

        Schema::create('price_request_lines', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('price_request_id')->index();
            $t->unsignedInteger('product_id')->nullable();     // null: an item not in the system yet (typed name)
            $t->unsignedInteger('variation_id')->nullable();
            $t->unsignedInteger('sub_unit_id')->nullable();    // the unit asked for (box, bottle...)
            $t->string('name', 191);
            $t->string('unit_name', 60)->nullable();
            $t->decimal('quantity', 22, 4)->default(1);
            $t->string('description', 500)->nullable();
            $t->unsignedInteger('requisition_line_id')->nullable();
            $t->unsignedSmallInteger('sort')->default(0);
            $t->timestamps();
        });

        Schema::create('price_request_suppliers', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('price_request_id')->index();
            $t->unsignedInteger('contact_id')->nullable();     // null: a supplier not in Contacts yet (made one when an order goes to them)
            $t->string('name', 191);
            $t->string('phone', 40)->nullable();
            $t->string('email', 191)->nullable();
            $t->string('token', 64)->unique();
            $t->string('status', 20)->default('invited');      // invited | opened | answered | declined
            $t->dateTime('sent_at')->nullable();
            $t->dateTime('opened_at')->nullable();
            $t->dateTime('answered_at')->nullable();
            $t->dateTime('seen_at')->nullable();               // the business looked at the answer
            $t->dateTime('reminded_at')->nullable();
            $t->unsignedSmallInteger('delivery_days')->nullable();
            $t->date('valid_until')->nullable();
            $t->boolean('prices_include_tax')->nullable();
            $t->string('note', 1000)->nullable();
            $t->string('attachment', 191)->nullable();
            $t->unsignedInteger('purchase_order_id')->nullable();
            $t->timestamps();
        });

        Schema::create('price_request_answers', function (Blueprint $t) {
            $t->increments('id');
            $t->unsignedInteger('price_request_supplier_id')->index();
            $t->unsignedInteger('price_request_line_id')->nullable();   // null: another product the supplier proposes
            $t->boolean('available')->default(1);
            $t->decimal('quantity', 22, 4)->nullable();        // how many they can supply
            $t->decimal('unit_price', 22, 4)->nullable();
            $t->string('brand', 120)->nullable();
            $t->date('expiry')->nullable();
            $t->boolean('is_substitute')->default(0);
            $t->string('offered_name', 191)->nullable();       // the substitute's or the other product's name
            $t->string('offered_unit', 60)->nullable();
            $t->string('note', 500)->nullable();
            $t->boolean('awarded')->default(0);
            $t->decimal('award_qty', 22, 4)->nullable();
            $t->unsignedInteger('product_id')->nullable();     // the product it becomes (a substitute, another product, a typed item)
            $t->unsignedInteger('variation_id')->nullable();
            $t->unsignedInteger('sub_unit_id')->nullable();
            $t->timestamps();
        });

        Permission::firstOrCreate(['name' => 'price_request.approve', 'guard_name' => 'web']);
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        Schema::dropIfExists('price_request_answers');
        Schema::dropIfExists('price_request_suppliers');
        Schema::dropIfExists('price_request_lines');
        Schema::dropIfExists('price_requests');
        Permission::where('name', 'price_request.approve')->delete();
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
