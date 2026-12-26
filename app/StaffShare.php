<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what one person earned on one operation (App\Utils\StaffShares). */
class StaffShare extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float', 'rate' => 'float', 'base_amount' => 'float', 'by_hand' => 'boolean', 'done_at' => 'datetime'];

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id')->withTrashed();
    }

    public function person()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }

    public function pays()
    {
        return $this->hasMany(StaffSharePay::class);
    }
}
