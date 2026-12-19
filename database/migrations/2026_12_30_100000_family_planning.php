<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: the family planning clinic (App\Utils\FamilyPlanning). Each visit of a client (a method started,
 * a re-supply or re-injection, a check, a removal, a stop, advice only) and, kept up to date from the visits, where each
 * client stands (her method, the next appointment, when an implant or IUD must come out).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('fp_visits')) {
            Schema::create('fp_visits', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->dateTime('visit_at');
                $t->string('action', 12);            // start|resupply|check|remove|stop|counsel
                $t->string('method', 12)->nullable(); // FamilyPlanning::METHODS
                $t->string('client_kind', 12)->nullable(); // first (never used a modern method) | new_here | continuing
                $t->decimal('qty', 8, 2)->nullable(); // cycles, doses, pieces
                $t->date('next_due')->nullable();
                $t->date('removal_due')->nullable();
                $t->boolean('postpartum48')->default(0); // started within 48 h of a birth here
                $t->unsignedInteger('delivery_record_id')->nullable();
                // screening
                $t->unsignedSmallInteger('bp_systolic')->nullable();
                $t->unsignedSmallInteger('bp_diastolic')->nullable();
                $t->decimal('weight', 5, 1)->nullable();
                $t->string('pregnancy', 12)->nullable(); // checklist|test_neg|not_sure|pregnant
                $t->boolean('breastfeeding')->nullable();
                $t->unsignedSmallInteger('weeks_pp')->nullable();
                $t->text('conditions')->nullable();      // json list
                $t->text('side_effects')->nullable();    // json list
                $t->string('reason', 20)->nullable();    // why removed / stopped
                $t->boolean('old_removed')->default(0);  // the implant/IUD in place taken out at this visit
                $t->boolean('consent')->default(0);      // written consent (permanent methods)
                $t->text('warnings')->nullable();        // the warnings confirmed, json
                $t->string('stock_token', 60)->nullable();
                $t->unsignedInteger('transaction_id')->nullable();
                $t->string('note', 255)->nullable();
                $t->unsignedInteger('recorded_by')->nullable();
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_reason', 255)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'contact_id', 'visit_at']);
                $t->index(['business_id', 'visit_at']);
            });
        }
        if (! Schema::hasTable('fp_clients')) {
            Schema::create('fp_clients', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->string('method', 12)->nullable();
                $t->date('method_since')->nullable();
                $t->date('next_due')->nullable();
                $t->date('removal_due')->nullable();
                $t->string('status', 10)->default('active'); // active|stopped|ended
                $t->dateTime('last_visit_at')->nullable();
                $t->string('end_reason', 20)->nullable(); // moved|elsewhere|died|other: no more reminders
                $t->string('end_note', 255)->nullable();
                $t->unsignedInteger('ended_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'contact_id']);
                $t->index(['business_id', 'status', 'next_due']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('fp_clients');
        Schema::dropIfExists('fp_visits');
    }
};
