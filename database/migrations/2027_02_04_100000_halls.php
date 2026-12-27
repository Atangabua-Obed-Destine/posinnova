<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Spatie\Permission\Models\Permission;

/**
 * PosInnova halls: hiring a hall for a wedding, a meeting, a funeral gathering (App\Utils\Halls, HallMoney).
 * Nothing kept in stock and no money of its own: the bill is an ordinary sale, the advance and the refundable
 * deposit are ordinary customer advances that carry the booking they were given for.
 */
return new class extends Migration
{
    private $permissions = ['halls.view', 'halls.book', 'halls.manage', 'halls.setup'];

    public function up(): void
    {
        Schema::create('hall_settings', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->unique();
            $t->longText('settings')->nullable();
            $t->timestamps();
        });
        Schema::create('halls', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->string('name', 120);
            $t->unsignedInteger('capacity')->default(0);
            $t->text('about')->nullable();
            $t->longText('prices')->nullable();                 // {"evening": {"p": 150000, "w": 200000}, "hours": {"p": 25000}}
            $t->decimal('caution', 22, 4)->default(0);          // the refundable deposit asked for this hall
            $t->unsignedSmallInteger('before_minutes')->default(0);  // to get it ready
            $t->unsignedSmallInteger('after_minutes')->default(0);   // to clean it
            $t->boolean('is_active')->default(1);
            $t->boolean('on_site')->default(1);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('hall_extras', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id')->index();
            $t->string('name', 120);
            $t->string('per', 8)->default('event');             // event | day | guest
            $t->decimal('price', 22, 4)->default(0);
            $t->unsignedInteger('quantity')->nullable();        // how many the house has (null: no limit)
            $t->boolean('is_active')->default(1);
            $t->unsignedInteger('sort_order')->default(0);
            $t->timestamps();
        });
        Schema::create('hall_bookings', function (Blueprint $t) {
            $t->id();
            $t->unsignedInteger('business_id');
            $t->unsignedInteger('seq');
            $t->string('ref_no', 30);
            $t->unsignedBigInteger('hall_id');
            $t->unsignedInteger('contact_id')->nullable();      // none: the hall is closed (works, the owner's own use)
            $t->string('phone', 40)->nullable();
            $t->string('who', 150)->nullable();                 // the name typed on the website when the file of that number has another
            $t->string('event', 20)->default('other');
            $t->string('title', 150)->nullable();
            $t->unsignedInteger('guests')->default(0);
            $t->string('slot', 12);
            $t->unsignedSmallInteger('days')->default(1);
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->string('status', 12)->default('quote');         // request | quote | held | confirmed | done | cancelled | closed
            $t->dateTime('hold_until')->nullable();
            $t->decimal('hall_price', 22, 4)->default(0);       // for all the days
            $t->decimal('discount', 22, 4)->default(0);
            $t->string('discount_why', 190)->nullable();
            $t->decimal('caution', 22, 4)->default(0);
            $t->text('note')->nullable();                       // written on the customer's paper
            $t->text('team_note')->nullable();                  // for the house only
            $t->string('source', 12)->default('desk');
            $t->string('lang', 5)->default('fr');
            $t->string('token', 40)->unique();
            $t->dateTime('accepted_at')->nullable();
            $t->unsignedInteger('transaction_id')->nullable()->index();
            $t->string('cancel_why', 190)->nullable();
            $t->dateTime('confirmed_at')->nullable();
            $t->dateTime('done_at')->nullable();
            $t->dateTime('cancelled_at')->nullable();
            $t->dateTime('reminded_at')->nullable();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
            $t->unique(['business_id', 'seq']);
            $t->index(['business_id', 'status', 'starts_at']);
            $t->index('contact_id');
        });
        Schema::create('hall_times', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id')->index();
            $t->unsignedBigInteger('hall_id');
            $t->dateTime('starts_at');
            $t->dateTime('ends_at');
            $t->dateTime('busy_from');                          // with the time to get the hall ready
            $t->dateTime('busy_to');                            // and to clean it
            $t->index(['hall_id', 'busy_from']);
        });
        Schema::create('hall_lines', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id')->index();
            $t->unsignedBigInteger('extra_id')->nullable()->index();
            $t->string('kind', 8)->default('extra');            // extra | charge (after the bill: hours more, something broken)
            $t->string('name', 150);
            $t->string('per', 8)->default('event');
            $t->decimal('quantity', 22, 4)->default(1);
            $t->decimal('price', 22, 4)->default(0);
            $t->unsignedInteger('transaction_id')->nullable()->index();
            $t->unsignedInteger('created_by')->nullable();
            $t->timestamps();
        });
        Schema::create('hall_events', function (Blueprint $t) {
            $t->id();
            $t->unsignedBigInteger('booking_id')->index();
            $t->string('what', 20);
            $t->longText('data')->nullable();
            $t->unsignedInteger('user_id')->nullable();
            $t->dateTime('created_at');
        });
        if (! Schema::hasColumn('transaction_payments', 'hall_booking_id')) {
            Schema::table('transaction_payments', function (Blueprint $t) {
                $t->unsignedBigInteger('hall_booking_id')->nullable()->index();
                $t->string('hall_part', 8)->nullable();         // advance | caution
            });
        }
        if (! Schema::hasColumn('hotel_site_photos', 'hall_id')) {
            Schema::table('hotel_site_photos', fn (Blueprint $t) => $t->unsignedBigInteger('hall_id')->nullable()->index()); // photos of a hall
        }

        $now = now();
        foreach ($this->permissions as $perm) {
            if (! Permission::where('name', $perm)->where('guard_name', 'web')->exists()) {
                Permission::insert(['name' => $perm, 'guard_name' => 'web', 'created_at' => $now, 'updated_at' => $now]);
            }
        }
        app()['cache']->forget('spatie.permission.cache');
    }

    public function down(): void
    {
        if (Schema::hasColumn('hotel_site_photos', 'hall_id')) {
            Schema::table('hotel_site_photos', fn (Blueprint $t) => $t->dropColumn('hall_id'));
        }
        if (Schema::hasColumn('transaction_payments', 'hall_booking_id')) {
            Schema::table('transaction_payments', function (Blueprint $t) {
                $t->dropColumn(['hall_booking_id', 'hall_part']);
            });
        }
        foreach (['hall_events', 'hall_lines', 'hall_times', 'hall_bookings', 'hall_extras', 'halls', 'hall_settings'] as $t) {
            Schema::dropIfExists($t);
        }
        Permission::whereIn('name', $this->permissions)->delete();
    }
};
