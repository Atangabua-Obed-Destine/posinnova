<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: caesareans (App\Utils\CaesareanCare): the decision and its reasons, tied to the labour, the
 * operation and the births, so that nothing is written twice.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('caesareans')) {
            Schema::create('caesareans', function (Blueprint $t) {
                $t->bigIncrements('id');
                $t->unsignedInteger('business_id');
                $t->unsignedInteger('contact_id')->index();
                $t->unsignedBigInteger('labour_watch_id')->nullable()->index();
                $t->unsignedBigInteger('antenatal_record_id')->nullable()->index();
                $t->unsignedBigInteger('surgery_ask_id')->nullable()->index();     // asked, no day yet
                $t->unsignedBigInteger('theatre_booking_id')->nullable()->index(); // on the programme
                $t->string('urgency', 12)->default('emergency');                   // planned | urgent | emergency
                $t->text('reasons');                                               // list of App\Utils\CaesareanCare::REASONS
                $t->string('words', 500)->nullable();
                $t->dateTime('decided_at');
                $t->unsignedBigInteger('decided_by')->nullable();
                $t->dateTime('cancelled_at')->nullable();
                $t->unsignedBigInteger('cancelled_by')->nullable();
                $t->string('cancel_note', 250)->nullable();
                $t->timestamps();
                $t->index(['business_id', 'decided_at']);
            });
        }
        if (Schema::hasTable('delivery_records') && ! Schema::hasColumn('delivery_records', 'theatre_booking_id')) {
            Schema::table('delivery_records', fn (Blueprint $t) => $t->unsignedBigInteger('theatre_booking_id')->nullable()->index());
        }
        if (Schema::hasTable('procedures') && ! Schema::hasColumn('procedures', 'is_caesarean')) {
            Schema::table('procedures', fn (Blueprint $t) => $t->boolean('is_caesarean')->default(0));
            foreach (DB::table('procedures')->get(['id', 'name']) as $p) {
                if (\App\Utils\CaesareanCare::looksLike($p->name)) {
                    DB::table('procedures')->where('id', $p->id)->update(['is_caesarean' => 1]);
                }
            }
            $this->link();
        }
    }

    /** Births by caesarean already written: to the operation of the same mother, done within the day. */
    private function link(): void
    {
        if (! Schema::hasTable('theatre_bookings')) {
            return;
        }
        $births = DB::table('delivery_records')->where('delivery_type', 'cs')->whereNull('theatre_booking_id')->whereNull('deleted_at')->get(['id', 'business_id', 'mother_contact_id', 'delivery_date']);
        foreach ($births as $d) {
            $at = \Carbon\Carbon::parse($d->delivery_date);
            $b = DB::table('theatre_bookings as b')->join('procedures as p', 'p.id', '=', 'b.procedure_id')->where('p.is_caesarean', 1)->where('b.business_id', $d->business_id)
                ->where('b.contact_id', $d->mother_contact_id)->where('b.status', 'completed')
                ->whereBetween(DB::raw('COALESCE(b.started_at, b.scheduled_at)'), [$at->copy()->subDay(), $at->copy()->addDay()])->pluck('b.id');
            if ($b->count() === 1) {
                DB::table('delivery_records')->where('id', $d->id)->update(['theatre_booking_id' => $b->first()]);
            }
        }
    }

    public function down()
    {
        Schema::dropIfExists('caesareans');
        if (Schema::hasColumn('delivery_records', 'theatre_booking_id')) {
            Schema::table('delivery_records', fn (Blueprint $t) => $t->dropColumn('theatre_booking_id'));
        }
        if (Schema::hasColumn('procedures', 'is_caesarean')) {
            Schema::table('procedures', fn (Blueprint $t) => $t->dropColumn('is_caesarean'));
        }
    }
};
