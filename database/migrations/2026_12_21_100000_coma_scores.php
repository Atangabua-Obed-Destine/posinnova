<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the coma score (App\Utils\ComaScore). Glasgow for adults and older children, Blantyre for young
 * children (cerebral malaria). Every reading is kept, wherever it was taken (the emergency door, the visit's vitals, the
 * doctor's consultation, the ward), so the trend and a fall can be seen; the pupils and a weak side go with it.
 * The breathing rate joins the vital signs taken at the door.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('coma_scores')) {
            Schema::create('coma_scores', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id');
                $t->unsignedBigInteger('visit_id')->nullable()->index();
                $t->unsignedBigInteger('admission_id')->nullable()->index();
                $t->unsignedBigInteger('consultation_id')->nullable()->index();
                $t->unsignedBigInteger('nursing_vital_id')->nullable()->index();
                $t->string('scale', 10)->default('glasgow');   // glasgow | blantyre
                $t->unsignedTinyInteger('eyes')->nullable();     // Glasgow 1-4 (0 = could not be tested), Blantyre 0-1
                $t->unsignedTinyInteger('words')->nullable();    // Glasgow 1-5 (0 = could not be tested), Blantyre 0-2
                $t->unsignedTinyInteger('moves')->nullable();    // Glasgow 1-6, Blantyre 0-2
                $t->unsignedTinyInteger('total')->nullable();    // null when a part could not be tested
                $t->string('pupil_r', 8)->nullable();            // reacts | slow | fixed
                $t->string('pupil_l', 8)->nullable();
                $t->string('pupil_size', 12)->nullable();        // equal | right_big | left_big
                $t->string('limbs', 12)->nullable();             // normal | weak_left | weak_right | weak_legs
                $t->dateTime('observed_at');
                $t->unsignedInteger('recorded_by')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'contact_id', 'observed_at']);
            });
        }
        if (! Schema::hasColumn('visits', 'vitals_resp_rate')) {
            Schema::table('visits', function (Blueprint $t) {
                $t->unsignedSmallInteger('vitals_resp_rate')->nullable()->after('vitals_pulse');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('coma_scores');
        if (Schema::hasColumn('visits', 'vitals_resp_rate')) {
            Schema::table('visits', fn (Blueprint $t) => $t->dropColumn('vitals_resp_rate'));
        }
    }
};
