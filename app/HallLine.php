<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova halls: something added to a hire. Quantity is what was typed; what is billed (times the days) is Halls::billed(). */
class HallLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['quantity' => 'float', 'price' => 'float'];
}
