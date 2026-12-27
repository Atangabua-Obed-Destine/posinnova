<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova maternity: a caesarean that was decided, and why (App\Utils\CaesareanCare). */
class Caesarean extends Model
{
    protected $table = 'caesareans';

    protected $guarded = ['id'];

    protected $casts = ['reasons' => 'array', 'decided_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('caesareans.business_id', $business_id);
    }

    public function mother()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function ask()
    {
        return $this->belongsTo(SurgeryAsk::class, 'surgery_ask_id');
    }

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function watch()
    {
        return $this->belongsTo(LabourWatch::class, 'labour_watch_id');
    }
}
