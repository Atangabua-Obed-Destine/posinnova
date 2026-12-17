<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a note added to an operation, or why it was moved to another time (App\Utils\TheatreSafety). */
class TheatreNote extends Model
{
    protected $table = 'theatre_notes';

    protected $guarded = ['id'];

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
