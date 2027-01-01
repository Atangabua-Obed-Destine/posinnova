<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what the doctor asks of the breathing machine (App\Utils\IntensiveCare). */
class IcuOrder extends Model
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

    public function by()
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }
}
