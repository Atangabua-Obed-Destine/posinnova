<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody in the operating room beside the surgeon and the anaesthetist (App\Utils\TheatreSafety). */
class TheatreTeamMember extends Model
{
    protected $table = 'theatre_team';

    protected $guarded = ['id'];

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
