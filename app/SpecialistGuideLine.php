<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a service of a hospital in a guide of specialists, typed by who keeps the guide. */
class SpecialistGuideLine extends Model
{
    protected $guarded = ['id'];

    public function place()
    {
        return $this->belongsTo(SpecialistGuidePlace::class, 'place_id');
    }
}
