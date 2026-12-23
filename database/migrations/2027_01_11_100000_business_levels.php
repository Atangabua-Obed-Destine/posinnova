<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: two levels of subscription, Business Lite and Business Plus (App\Utils\PlanLevel), and the quotations
 * for Business Plus (App\Utils\PlanQuotes). What exists today is Plus: nobody loses anything.
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('packages') && ! Schema::hasColumn('packages', 'level')) {
            Schema::table('packages', fn (Blueprint $t) => $t->string('level', 8)->default('plus')->after('name'));
        }
        Schema::table('business', function (Blueprint $t) {
            if (! Schema::hasColumn('business', 'plan_level')) {
                $t->string('plan_level', 8)->nullable();   // the level its features were last set for; null: never limited
            }
            if (! Schema::hasColumn('business', 'plan_held')) {
                $t->text('plan_held')->nullable();         // features put aside while on Lite, given back with Plus
            }
        });
        if (Schema::hasTable('subscription_payments') && ! Schema::hasColumn('subscription_payments', 'quote_id')) {
            Schema::table('subscription_payments', function (Blueprint $t) {
                $t->unsignedBigInteger('quote_id')->nullable()->index()->after('package_id');   // paid for a quotation, not for a plan
                $t->string('payer', 120)->nullable()->after('user_id');
            });
            DB::statement('ALTER TABLE subscription_payments MODIFY business_id INT UNSIGNED NULL, MODIFY package_id INT UNSIGNED NULL');
        }
        if (! Schema::hasTable('plan_requests')) {
            Schema::create('plan_requests', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->nullable()->index();   // already with us (asks to move up), or once it is set up
                $t->string('name', 191);                                   // the business
                $t->string('person', 120);
                $t->string('phone', 40);
                $t->string('phone_key', 20)->index();                      // last 9 digits, to recognise the same person
                $t->string('email', 191)->nullable();
                $t->string('city', 120)->nullable();
                $t->string('business_type', 20)->default('other');
                $t->unsignedInteger('branches')->nullable();
                $t->unsignedInteger('users')->nullable();
                $t->json('needs')->nullable();
                $t->text('message')->nullable();
                $t->string('lang', 2)->default('fr');
                $t->string('source', 10)->default('page');                 // page | app | admin
                $t->string('status', 10)->default('new')->index();         // new | talking | quoted | won | live | lost
                $t->text('notes')->nullable();
                $t->timestamp('seen_at')->nullable();
                $t->timestamps();
            });
        }
        if (! Schema::hasTable('plan_quotes')) {
            Schema::create('plan_quotes', function (Blueprint $t) {
                $t->id();
                $t->unsignedBigInteger('request_id')->index();
                $t->string('number', 20)->unique();
                $t->string('token', 40)->unique();
                $t->json('lines');                                         // [{what, qty, price, every: once|period}]
                $t->string('interval', 8)->default('years');               // of the lines paid every period: months | years
                $t->decimal('discount', 22, 4)->default(0);                // on the first bill
                $t->decimal('total', 22, 4)->default(0);                   // first bill: once + first period - discount
                $t->decimal('renewal', 22, 4)->default(0);                 // every period after
                $t->decimal('first_payment', 22, 4)->nullable();           // asked before the work starts; null: everything
                $t->unsignedInteger('branches')->default(0);               // 0 = no limit
                $t->unsignedInteger('users')->default(0);
                $t->json('modules')->nullable();
                $t->text('note')->nullable();
                $t->string('lang', 2)->default('fr');
                $t->date('valid_until');
                $t->string('status', 10)->default('draft')->index();       // draft | sent | accepted | declined | replaced
                $t->timestamp('sent_at')->nullable();
                $t->timestamp('opened_at')->nullable();
                $t->timestamp('answered_at')->nullable();
                $t->string('answered_by', 120)->nullable();
                $t->string('answer_note', 500)->nullable();
                $t->unsignedInteger('package_id')->nullable();             // the private plan it became
                $t->unsignedInteger('subscription_id')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('plan_quotes');
        Schema::dropIfExists('plan_requests');
    }
};
