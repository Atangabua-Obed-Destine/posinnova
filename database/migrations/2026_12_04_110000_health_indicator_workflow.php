<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The month-end of the health indicators, as the Ministry's timetable has it: each service fills its own section
 * (by the 2nd) and says it is done, the head of the facility confirms (by the 4th), the report goes (by the 5th).
 * - assignments: which roles fill which section of which report (set by the hospital's administrator);
 * - section_done: a section a service has finished for a month (cleared when one of its lines changes).
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasTable('health_indicator_assignments')) {
            Schema::create('health_indicator_assignments', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->string('dataset', 60);
                $t->string('section', 191);
                $t->unsignedInteger('role_id');
                $t->timestamps();
                $t->unique(['business_id', 'dataset', 'section', 'role_id'], 'hi_assign_unique');
                $t->index(['business_id', 'role_id']);
            });
        }
        if (! Schema::hasTable('health_indicator_section_done')) {
            Schema::create('health_indicator_section_done', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id');
                $t->char('period', 7);
                $t->string('dataset', 60);
                $t->string('section', 191);
                $t->unsignedInteger('done_by')->nullable();
                $t->timestamp('done_at')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'period', 'dataset', 'section'], 'hi_done_unique');
            });
        }
    }

    public function down()
    {
        Schema::dropIfExists('health_indicator_section_done');
        Schema::dropIfExists('health_indicator_assignments');
    }
};
