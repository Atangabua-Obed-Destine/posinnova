<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: the signs of a patient while blood runs. */
class BloodReading extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['taken_at' => 'datetime', 'temperature' => 'float'];

    public function issue()
    {
        return $this->belongsTo(BloodIssue::class, 'issue_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
