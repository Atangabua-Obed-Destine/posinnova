<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: an operation a doctor asked for, waiting for a day (App\Utils\SurgeryPlan). */
class SurgeryAsk extends Model
{
    protected $table = 'surgery_asks';

    protected $guarded = ['id'];

    protected $casts = ['asked_at' => 'datetime', 'closed_at' => 'datetime', 'call_on' => 'date'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('surgery_asks.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function anaesthesiaVisits()
    {
        return $this->hasMany(AnaesthesiaVisit::class, 'surgery_ask_id')->orderByDesc('id');
    }
}
