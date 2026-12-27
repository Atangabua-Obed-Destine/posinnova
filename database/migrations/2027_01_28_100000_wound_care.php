<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova theatre: the wound after an operation (App\Utils\WoundCare): asked about on a few days, seen by a doctor when
 * something is wrong, and the infections counted.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('procedures', 'no_wound')) {
            Schema::table('procedures', function (Blueprint $t) {
                $t->boolean('no_wound')->default(0); // an operation that leaves no wound to follow (endoscopy...)
            });
        }
        if (! Schema::hasTable('wound_follows')) {
            Schema::create('wound_follows', function (Blueprint $t) { // one for each operation, once there is something to keep
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedBigInteger('theatre_booking_id')->unique();
                $t->string('wound_class', 10)->nullable();           // App\Utils\WoundCare::CLASSES
                $t->boolean('left_in')->default(0);                  // a plate, a net, a prosthesis: followed 90 days
                $t->boolean('no_wound')->default(0);
                $t->date('stitches_on')->nullable();
                $t->dateTime('stitches_out_at')->nullable();
                $t->unsignedBigInteger('stitches_by')->nullable();

                $t->date('infected_on')->nullable();                 // said by a doctor
                $t->string('depth', 10)->nullable();                 // App\Utils\WoundCare::DEPTHS
                $t->string('germ', 150)->nullable();
                $t->date('healed_on')->nullable();
                $t->unsignedBigInteger('healed_by')->nullable();

                $t->string('close_reason', 12)->nullable();          // App\Utils\WoundCare::CLOSE
                $t->string('close_note', 250)->nullable();
                $t->dateTime('closed_at')->nullable();
                $t->unsignedBigInteger('closed_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'infected_on']);
            });
        }
        if (! Schema::hasTable('wound_checks')) {
            Schema::create('wound_checks', function (Blueprint $t) { // the patient seen, or asked by phone; or nobody answered
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedBigInteger('theatre_booking_id')->index();
                $t->dateTime('checked_at');
                $t->unsignedBigInteger('checked_by')->nullable();
                $t->string('how', 10);                               // App\Utils\WoundCare::HOW
                $t->boolean('answered')->default(1);
                $t->text('signs')->nullable();                       // every question with its answer
                $t->unsignedTinyInteger('level')->default(0);        // 0 good, 1 to look at, 2 danger
                $t->string('note', 500)->nullable();
                $t->unsignedBigInteger('postnatal_check_id')->nullable()->index();

                $t->string('judged', 10)->nullable();                // App\Utils\WoundCare::JUDGED
                $t->string('judged_words', 500)->nullable();
                $t->date('again_on')->nullable();
                $t->dateTime('judged_at')->nullable();
                $t->unsignedBigInteger('judged_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'checked_at']);
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('wound_checks');
        Schema::dropIfExists('wound_follows');
        if (Schema::hasColumn('procedures', 'no_wound')) {
            Schema::table('procedures', fn (Blueprint $t) => $t->dropColumn('no_wound'));
        }
    }
};
