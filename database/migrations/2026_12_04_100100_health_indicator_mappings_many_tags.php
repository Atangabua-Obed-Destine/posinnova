<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Contract 1.7 matching: one item can count under several tags (a malaria drug is both an "ACT given" product and a
 * tracer medicine of the stock table). Kinds now also cover products, accounts, lab disciplines and theatre procedures.
 */
return new class extends Migration
{
    public function up()
    {
        Schema::table('health_indicator_mappings', function (Blueprint $t) {
            $t->unique(['business_id', 'kind', 'ref_id', 'tag'], 'hi_map_item_tag_unique');
        });
        Schema::table('health_indicator_mappings', function (Blueprint $t) {
            $t->dropUnique(['business_id', 'kind', 'ref_id']);
            $t->index(['business_id', 'kind', 'tag'], 'hi_map_kind_tag');
        });
    }

    public function down()
    {
        Schema::table('health_indicator_mappings', function (Blueprint $t) {
            $t->dropIndex('hi_map_kind_tag');
            $t->unique(['business_id', 'kind', 'ref_id']);
            $t->dropUnique('hi_map_item_tag_unique');
        });
    }
};
