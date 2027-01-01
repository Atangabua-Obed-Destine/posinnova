<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a tube, a catheter, a drain (App\Utils\IntensiveCare). */
class IcuLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['put_at' => 'datetime', 'out_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }


    public function stay()
    {
        return $this->belongsTo(IcuStay::class, 'stay_id');
    }
}
