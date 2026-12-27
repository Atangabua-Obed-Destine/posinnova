<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a flow of oxygen from one bottle or machine; a change begins another line (App\Utils\OxygenCare). */
class OxygenFlow extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['lpm' => 'float', 'from_at' => 'datetime', 'to_at' => 'datetime'];

    public function course()
    {
        return $this->belongsTo(OxygenCourse::class, 'course_id');
    }

    public function source()
    {
        return $this->belongsTo(OxygenSource::class, 'source_id');
    }

    public function setter()
    {
        return $this->belongsTo(User::class, 'set_by');
    }
}
