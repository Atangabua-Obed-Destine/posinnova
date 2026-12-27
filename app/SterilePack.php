<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova theatre: a set in a load: until when it is sterile, for whom it was opened (App\Utils\SterileCare). */
class SterilePack extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expires_on' => 'date', 'used_at' => 'datetime', 'spoiled_at' => 'datetime', 'checked_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('sterile_packs.business_id', $business_id);
    }

    public function batch()
    {
        return $this->belongsTo(SterileLoad::class, 'sterile_load_id');
    }

    public function set()
    {
        return $this->belongsTo(InstrumentSet::class, 'instrument_set_id');
    }

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class, 'used_by');
    }

    public function checker()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }
}
