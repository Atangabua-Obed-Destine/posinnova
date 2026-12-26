<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one thing needed for the operation of a patient (App\Utils\TheatreCosts). */
class TheatreKitLine extends Model
{
    protected $table = 'theatre_kit_lines';

    protected $guarded = ['id'];

    protected $casts = ['qty' => 'float', 'price' => 'float', 'got_at' => 'datetime'];

    public function variation()
    {
        return $this->belongsTo(Variation::class);
    }

    public function gotBy()
    {
        return $this->belongsTo(User::class, 'got_by');
    }
}
