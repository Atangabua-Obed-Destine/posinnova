<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** One check of the vital signs of a visit (App\Utils\VisitChecks). Crossed out, never deleted. */
class VisitCheck extends Model
{
    protected $table = 'visit_vital_checks';

    protected $guarded = ['id'];

    protected $casts = ['observed_at' => 'datetime', 'struck_at' => 'datetime'];

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function struckBy()
    {
        return $this->belongsTo(User::class, 'struck_by');
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class, 'visit_id');
    }

    public function coma()
    {
        return $this->belongsTo(ComaScore::class, 'coma_score_id');
    }
}
