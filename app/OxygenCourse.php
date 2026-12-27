<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a patient on oxygen, from the start to the stop (App\Utils\OxygenCare). */
class OxygenCourse extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['target_min' => 'integer', 'target_max' => 'integer', 'every_h' => 'integer', 'ordered_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'price' => 'float'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('oxygen_courses.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class, 'visit_id');
    }

    public function flows()
    {
        return $this->hasMany(OxygenFlow::class, 'course_id')->orderBy('from_at')->orderBy('id');
    }

    public function charges()
    {
        return $this->hasMany(OxygenCharge::class, 'course_id')->orderBy('id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function starter()
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function ender()
    {
        return $this->belongsTo(User::class, 'ended_by');
    }
}
