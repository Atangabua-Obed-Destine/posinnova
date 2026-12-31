<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova hospital: health campaigns (App\Utils\Campaigns): free tests outside the hospital, on numbered printed forms
 * typed in afterwards, the people asked to come and whether they came, the kits, the report.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('campaigns')) {
            Schema::create('campaigns', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->string('number', 30);
                $t->string('code', 4);                               // A1: begins every number written on the forms and slips
                $t->string('name', 150);
                $t->string('place', 190)->nullable();
                $t->date('starts_on');
                $t->date('ends_on');
                $t->string('partner', 190)->nullable();              // who pays, or with whom
                $t->unsignedInteger('target')->nullable();
                $t->unsignedInteger('lead_id')->nullable();
                $t->string('team', 1000)->nullable();
                $t->string('names', 8)->default('optional');         // App\Utils\Campaigns::NAMES
                $t->json('tests');                                   // App\Utils\Campaigns::TESTS and the campaign's own
                $t->json('questions')->nullable();
                $t->string('ages', 60)->default('0,15,25,50');       // where each age group of the report begins
                $t->string('words', 600)->nullable();                // printed on the form
                $t->string('slip_words', 300)->nullable();           // printed on the slip each person keeps
                $t->unsignedInteger('printed_to')->default(0);
                $t->json('unused')->nullable();                      // numbers printed and never used
                $t->json('costs')->nullable();
                $t->text('remarks')->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->unsignedInteger('closed_by')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'number'], 'campaigns_number_unique');
                $t->unique(['business_id', 'code'], 'campaigns_code_number_unique');
                $t->index(['business_id', 'starts_on']);
            });
        }
        if (! Schema::hasTable('campaign_people')) {
            Schema::create('campaign_people', function (Blueprint $t) { // one form: a person
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('campaign_id');
                $t->unsignedInteger('form_no');
                $t->date('seen_on');
                $t->string('sex', 1)->nullable();
                $t->unsignedSmallInteger('age_months')->nullable();
                $t->string('name', 150)->nullable();
                $t->string('phone', 40)->nullable();
                $t->boolean('may_call')->nullable();
                $t->json('answers')->nullable();
                $t->json('results')->nullable();                     // never the HIV test: that one is in hiv_tests
                $t->json('flags')->nullable();                       // the tests that need care
                $t->boolean('urgent')->default(false);
                $t->boolean('refer')->nullable();                    // written on the form: asked to come
                $t->string('note', 300)->nullable();
                $t->dateTime('typed_at')->nullable();                // null: only the HIV part was typed so far
                $t->unsignedInteger('typed_by')->nullable();
                $t->json('calls')->nullable();
                $t->string('outcome', 12)->nullable();               // App\Utils\Campaigns::OUTCOMES, when they do not come here
                $t->date('outcome_on')->nullable();
                $t->unsignedInteger('contact_id')->nullable()->index();
                $t->dateTime('arrived_at')->nullable();
                $t->unsignedInteger('arrived_by')->nullable();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
                $t->unique(['campaign_id', 'form_no'], 'campaign_people_number_unique');
                $t->index(['business_id', 'seen_on']);
            });
        }
        if (! Schema::hasTable('campaign_kits')) {
            Schema::create('campaign_kits', function (Blueprint $t) { // test kits and other goods taken along
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('campaign_id')->index();
                $t->string('test', 10)->nullable();                  // the test they serve; null: anything else
                $t->string('name', 190);
                $t->string('batch', 60)->nullable();
                $t->date('expires_on')->nullable();
                $t->decimal('taken', 12, 2);
                $t->decimal('back', 12, 2)->default(0);
                $t->decimal('lost', 12, 2)->default(0);
                $t->decimal('unit_cost', 22, 4)->nullable();
                $t->unsignedInteger('variation_id')->nullable();     // taken out of the hospital's stock
                $t->unsignedInteger('location_id')->nullable();
                $t->unsignedInteger('transaction_id')->nullable()->index();
                $t->unsignedInteger('created_by')->nullable();
                $t->timestamps();
            });
        }
        if (Schema::hasTable('hiv_tests') && ! Schema::hasColumn('hiv_tests', 'campaign_person_id')) {
            Schema::table('hiv_tests', function (Blueprint $t) {
                $t->unsignedBigInteger('campaign_person_id')->nullable()->unique();
                $t->boolean('counselled')->nullable();
            });
        }

        foreach (['campaign.manage' => ['clinic_settings.manage', 'registers.figures'], 'campaign.enter' => ['clinic_settings.manage', 'nursing.chart_vitals', 'visit.record_vitals', 'consultation.create']] as $new => $has) {
            $pid = Permission::firstOrCreate(['name' => $new, 'guard_name' => 'web'])->id;
            foreach (DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->whereIn('p.name', $has)->distinct()->pluck('rp.role_id') as $rid) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $pid, 'role_id' => $rid]);
            }
        }
        app(\Spatie\Permission\PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down()
    {
        if (Schema::hasColumn('hiv_tests', 'campaign_person_id')) {
            Schema::table('hiv_tests', function (Blueprint $t) {
                $t->dropColumn(['campaign_person_id', 'counselled']);
            });
        }
        foreach (['campaign_kits', 'campaign_people', 'campaigns'] as $t) {
            Schema::dropIfExists($t);
        }
    }
};
