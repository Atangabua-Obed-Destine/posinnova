<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova theatre: a wound seen, or asked about by phone, and what the doctor said of it (App\Utils\WoundCare). */
class WoundCheck extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['checked_at' => 'datetime', 'answered' => 'boolean', 'signs' => 'array', 'level' => 'integer', 'again_on' => 'date', 'judged_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('wound_checks.business_id', $business_id);
    }

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function judge()
    {
        return $this->belongsTo(User::class, 'judged_by');
    }
}
