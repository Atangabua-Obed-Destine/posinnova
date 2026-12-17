<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one safety check of an operation, with its answers (App\Utils\TheatreSafety). */
class TheatreCheck extends Model
{
    protected $table = 'theatre_checks';

    protected $guarded = ['id'];

    protected $casts = ['answers' => 'array', 'notes' => 'array', 'skipped' => 'boolean', 'done_at' => 'datetime'];

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'done_by');
    }
}
