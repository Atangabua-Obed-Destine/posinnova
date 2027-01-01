<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a medicine on a syringe pump (App\Utils\IntensiveCare). */
class IcuPump extends Model
{
    protected $guarded = ['id'];

    protected $casts = [];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }


    public function stay()
    {
        return $this->belongsTo(IcuStay::class, 'stay_id');
    }

    public function drip()
    {
        return $this->belongsTo(FluidDrip::class, 'fluid_drip_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
