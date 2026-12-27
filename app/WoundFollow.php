<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova theatre: the wound of an operation: what kind, the stitches, the infection, why it is no longer followed (App\Utils\WoundCare). */
class WoundFollow extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['left_in' => 'boolean', 'no_wound' => 'boolean', 'stitches_on' => 'date', 'stitches_out_at' => 'datetime', 'infected_on' => 'date', 'healed_on' => 'date', 'closed_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('wound_follows.business_id', $business_id);
    }

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }
}
