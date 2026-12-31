<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a hospital of a guide of specialists; business_id once it has joined with its code. */
class SpecialistGuidePlace extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['checked_on' => 'date', 'joined_at' => 'datetime', 'business_id' => 'integer'];

    public function guide()
    {
        return $this->belongsTo(SpecialistGuide::class, 'guide_id');
    }

    public function lines()
    {
        return $this->hasMany(SpecialistGuideLine::class, 'place_id');
    }

    public function business()
    {
        return $this->belongsTo(Business::class);
    }
}
