<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital, three pieces:
 *  - child growth (App\Utils\ChildGrowth): each weighing / measuring of a child under five, the WHO z-scores worked out
 *    then, the nutrition status, vitamin A and deworming given; and, kept up to date from them, where each child stands
 *    (next weighing, treatment for malnutrition);
 *  - the resuscitation of a newborn who did not breathe at birth (App\Utils\NewbornResus, "Helping Babies Breathe");
 *  - oxytocin and the other medicines of the labour ward taken from the ward cupboard: on a labour check and at the
 *    birth (the third stage), so the stock goes down and the bill goes up (App\Utils\WardStock).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('growth_visits')) {
            Schema::create('growth_visits', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->dateTime('measured_at');
                $t->unsignedSmallInteger('age_days');
                $t->char('sex', 1);
                $t->decimal('weight_kg', 5, 2)->nullable();
                $t->decimal('height_cm', 5, 1)->nullable();
                $t->boolean('lying')->nullable();           // measured lying (length) or standing (height)
                $t->unsignedSmallInteger('muac_mm')->nullable();
                $t->decimal('head_cm', 4, 1)->nullable();
                $t->string('oedema', 3)->nullable();         // 0 | + | ++ | +++
                $t->decimal('waz', 5, 2)->nullable();        // weight-for-age
                $t->decimal('haz', 5, 2)->nullable();        // length/height-for-age
                $t->decimal('whz', 5, 2)->nullable();        // weight-for-length/height
                $t->decimal('hcz', 5, 2)->nullable();        // head circumference-for-age
                $t->string('status', 8)->nullable();         // sam_c | sam | mam | ok (acute malnutrition)
                $t->string('trend', 6)->nullable();          // up | flat | down (weight since the weighing before)
                $t->string('feeding', 12)->nullable();       // exclusive | mixed | no_breast | breast_food | food
                $t->string('appetite', 5)->nullable();       // pass | fail (the RUTF appetite test)
                $t->text('danger')->nullable();              // json: general danger signs
                $t->boolean('vit_a')->default(0);
                $t->boolean('deworm')->default(0);
                $t->unsignedSmallInteger('rutf')->nullable(); // sachets of therapeutic food given
                $t->string('plan', 8)->nullable();           // counsel | tsfp | otp | admit
                $t->string('exit', 8)->nullable();           // cured: the treatment ended with this weighing
                $t->date('next_due')->nullable();
                $t->text('warnings')->nullable();            // json: the warnings confirmed
                $t->string('note', 255)->nullable();
                $t->unsignedInteger('recorded_by')->nullable();
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_reason', 255)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'contact_id', 'measured_at']);
                $t->index(['business_id', 'measured_at']);
            });
        }
        if (! Schema::hasTable('growth_children')) {
            Schema::create('growth_children', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->dateTime('last_at')->nullable();
                $t->date('next_due')->nullable();
                $t->string('status', 8)->nullable();
                $t->string('trend', 6)->nullable();
                $t->string('plan', 8)->nullable();            // the treatment going on: tsfp | otp | admit
                $t->date('plan_since')->nullable();
                $t->decimal('plan_weight', 5, 2)->nullable(); // the weight when the treatment began
                $t->string('end_reason', 12)->nullable();     // moved | elsewhere | died | other: no more reminders
                $t->string('end_note', 255)->nullable();
                $t->unsignedInteger('ended_by')->nullable();
                $t->dateTime('ended_at')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'contact_id']);
                $t->index(['business_id', 'next_due']);
            });
        }
        if (! Schema::hasTable('newborn_resus')) {
            Schema::create('newborn_resus', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedBigInteger('delivery_record_id')->nullable();
                $t->unsignedInteger('mother_contact_id');
                $t->unsignedInteger('baby_contact_id')->nullable();
                $t->dateTime('born_at');
                $t->boolean('meconium')->default(0);
                $t->boolean('cried')->default(0);              // cried at birth (then no help was needed)
                // seconds after the birth
                $t->unsignedSmallInteger('dried_s')->nullable();
                $t->unsignedSmallInteger('suction_s')->nullable();
                $t->unsignedSmallInteger('vent_s')->nullable(); // bag and mask begun
                $t->unsignedSmallInteger('vent_min')->nullable(); // minutes of ventilation in all
                $t->unsignedSmallInteger('breath_s')->nullable(); // breathing on its own
                $t->text('hr')->nullable();                    // json [[seconds, beats a minute], ...]
                $t->boolean('hr_ever')->nullable();            // a heart beat at any time (a live birth)
                $t->unsignedSmallInteger('compress_s')->nullable();
                $t->unsignedSmallInteger('adrenaline_s')->nullable();
                $t->string('adrenaline_dose', 40)->nullable();
                $t->boolean('oxygen')->default(0);
                $t->unsignedTinyInteger('apgar_1')->nullable();
                $t->unsignedTinyInteger('apgar_5')->nullable();
                $t->unsignedTinyInteger('apgar_10')->nullable();
                $t->string('outcome', 10);                     // breathing | special | referred | died
                $t->unsignedSmallInteger('outcome_s')->nullable();
                $t->unsignedInteger('done_by')->nullable();     // who helped the baby breathe
                $t->string('helpers', 190)->nullable();
                $t->text('warnings')->nullable();
                $t->string('note', 500)->nullable();
                $t->unsignedInteger('recorded_by')->nullable();
                $t->dateTime('struck_at')->nullable();
                $t->unsignedInteger('struck_by')->nullable();
                $t->string('struck_reason', 255)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'born_at']);
                $t->index('delivery_record_id');
            });
        }
        if (Schema::hasTable('labour_checks') && ! Schema::hasColumn('labour_checks', 'stock_token')) {
            Schema::table('labour_checks', function (Blueprint $t) {
                $t->string('stock_token', 60)->nullable();
                $t->unsignedInteger('transaction_id')->nullable();
            });
        }
        if (! Schema::hasColumn('delivery_records', 'uterotonic')) {
            Schema::table('delivery_records', function (Blueprint $t) {
                $t->string('uterotonic', 12)->nullable();          // oxytocin | misoprostol | ergometrine | carbetocin | none
                $t->unsignedTinyInteger('uterotonic_min')->nullable(); // minutes after the birth
                $t->string('stock_token', 60)->nullable();
                $t->boolean('needed_help')->default(0);             // the baby needed help to breathe
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('newborn_resus');
        Schema::dropIfExists('growth_children');
        Schema::dropIfExists('growth_visits');
        if (Schema::hasColumn('labour_checks', 'stock_token')) {
            Schema::table('labour_checks', fn (Blueprint $t) => $t->dropColumn(['stock_token', 'transaction_id']));
        }
        if (Schema::hasColumn('delivery_records', 'uterotonic')) {
            Schema::table('delivery_records', fn (Blueprint $t) => $t->dropColumn(['uterotonic', 'uterotonic_min', 'stock_token', 'needed_help']));
        }
    }
};
