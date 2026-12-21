<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova price requests: one open link per request (/q/o/{open_token}) that any supplier can answer, in
 * the system or not: they type their name and phone, then get their own answer page like an invited supplier.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('price_requests', function (Blueprint $t) {
            if (! Schema::hasColumn('price_requests', 'open_link')) {
                $t->boolean('open_link')->default(1)->after('allow_offers');   // anyone with the link may answer
            }
            if (! Schema::hasColumn('price_requests', 'open_token')) {
                $t->string('open_token', 64)->nullable()->unique()->after('open_link');
            }
        });
        Schema::table('price_request_suppliers', function (Blueprint $t) {
            if (! Schema::hasColumn('price_request_suppliers', 'source')) {
                $t->string('source', 10)->default('invite')->after('status');   // invite | link (joined through the open link)
            }
        });
    }

    public function down()
    {
        Schema::table('price_request_suppliers', function (Blueprint $t) {
            if (Schema::hasColumn('price_request_suppliers', 'source')) {
                $t->dropColumn('source');
            }
        });
        Schema::table('price_requests', function (Blueprint $t) {
            if (Schema::hasColumn('price_requests', 'open_token')) {
                $t->dropUnique(['open_token']);
                $t->dropColumn('open_token');
            }
            if (Schema::hasColumn('price_requests', 'open_link')) {
                $t->dropColumn('open_link');
            }
        });
    }
};
