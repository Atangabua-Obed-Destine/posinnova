<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** PosInnova: the activity log is read by business and date, and by document (its history). It had no index for either. */
return new class extends Migration
{
    const INDEXES = ['activity_log_business_date' => ['business_id', 'created_at'], 'activity_log_subject' => ['subject_type', 'subject_id']];

    protected function has($name): bool
    {
        return (bool) DB::select('SHOW INDEX FROM activity_log WHERE Key_name = ?', [$name]);
    }

    public function up()
    {
        foreach (self::INDEXES as $name => $cols) {
            if (! $this->has($name)) {
                Schema::table('activity_log', fn (Blueprint $t) => $t->index($cols, $name));
            }
        }
    }

    public function down()
    {
        foreach (self::INDEXES as $name => $cols) {
            if ($this->has($name)) {
                Schema::table('activity_log', fn (Blueprint $t) => $t->dropIndex($name));
            }
        }
    }
};
