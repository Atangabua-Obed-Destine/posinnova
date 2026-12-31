<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * A block of a doctor's consulting hours (weekday 1 = Monday ... 7 = Sunday),
 * cut into slots of slot_minutes for appointments. Every week, or for a
 * specialist who comes rarely: some weeks of the month (in all or some
 * months), or one date. Which days that is: App\Utils\VisitingDays::fits().
 */
class ClinicDoctorHour extends Model
{
    protected $guarded = ['id'];

    /** Not every week. */
    public function isVisit(): bool
    {
        return in_array($this->repeats, ['month', 'date'], true);
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function scopeForBusiness($query, $business_id)
    {
        return $query->where('clinic_doctor_hours.business_id', $business_id);
    }
}
