<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova halls: what can be added to a hire: chairs, sound, a generator, a meal for each guest. */
class HallExtra extends Model
{
    const PER = ['event', 'day', 'guest'];

    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];
}
