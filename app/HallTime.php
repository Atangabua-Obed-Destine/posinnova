<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova halls: one day of a hire, with the time to get the hall ready and to clean it. */
class HallTime extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'busy_from' => 'datetime', 'busy_to' => 'datetime'];
}
