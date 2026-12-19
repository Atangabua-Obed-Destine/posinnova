<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova maternity: one check of a labour (App\Utils\Partograph); crossed out, never deleted. */
class LabourCheck extends Model
{
    protected $table = 'labour_checks';

    protected $guarded = ['id'];

    protected $casts = ['observed_at' => 'datetime', 'struck_at' => 'datetime'];

    public function watch()
    {
        return $this->belongsTo(LabourWatch::class, 'labour_watch_id');
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function struckBy()
    {
        return $this->belongsTo(User::class, 'struck_by');
    }
}
