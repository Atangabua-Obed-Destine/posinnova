<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A business's own domain name (e.g. pharmacieespoir.com), set by the platform's superadmin:
 * the business opens there instead of its sub-address (App\Utils\BusinessHost).
 */
return new class extends Migration
{
    public function up()
    {
        if (Schema::hasTable('business') && ! Schema::hasColumn('business', 'custom_domain')) {
            Schema::table('business', function (Blueprint $table) {
                $table->string('custom_domain', 190)->nullable()->unique();
            });
        }
    }

    public function down()
    {
        if (Schema::hasTable('business') && Schema::hasColumn('business', 'custom_domain')) {
            Schema::table('business', function (Blueprint $table) {
                $table->dropUnique(['custom_domain']);
                $table->dropColumn('custom_domain');
            });
        }
    }
};
