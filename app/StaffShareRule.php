<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: how a hospital shares the price of an operation with its staff (App\Utils\StaffShares). */
class StaffShareRule extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float'];

    public function procedure()
    {
        return $this->belongsTo(Procedure::class)->withTrashed();
    }

    public function person()
    {
        return $this->belongsTo(User::class, 'user_id')->withTrashed();
    }
}
