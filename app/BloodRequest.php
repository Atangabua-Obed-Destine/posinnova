<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: blood asked for a patient (App\Utils\BloodCare). */
class BloodRequest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['needed_at' => 'datetime', 'group_at' => 'datetime', 'closed_at' => 'datetime'];

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function operation()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function issues()
    {
        return $this->hasMany(BloodIssue::class, 'request_id')->orderBy('id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function grouper()
    {
        return $this->belongsTo(User::class, 'group_by');
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('blood_requests.business_id', $business_id);
    }
}
