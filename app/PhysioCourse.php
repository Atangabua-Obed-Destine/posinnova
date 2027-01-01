<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a course of physiotherapy (App\Utils\PhysioCare). */
class PhysioCourse extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['asked_at' => 'datetime', 'started_on' => 'date', 'next_on' => 'date', 'ended_on' => 'date', 'end_seen_at' => 'datetime', 'measures' => 'array', 'planned' => 'integer', 'per_week' => 'integer'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function asker()
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function therapist()
    {
        return $this->belongsTo(User::class, 'therapist_id');
    }

    public function sessions()
    {
        return $this->hasMany(PhysioSession::class, 'course_id')->orderBy('done_on')->orderBy('id');
    }

    public function lots()
    {
        return $this->hasMany(PhysioLot::class, 'course_id');
    }
}
