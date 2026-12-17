<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: blood pressure, pulse, oxygen and what was given, at one moment of an operation (App\Utils\TheatreSafety). */
class TheatreReading extends Model
{
    protected $table = 'theatre_readings';

    protected $guarded = ['id'];

    protected $casts = ['taken_at' => 'datetime'];

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
