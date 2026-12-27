<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: the gauge of a bottle of oxygen, read (App\Utils\OxygenCare). */
class OxygenReading extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['bar' => 'float', 'lost_l' => 'float', 'read_at' => 'datetime'];

    public function source()
    {
        return $this->belongsTo(OxygenSource::class, 'source_id');
    }
}
