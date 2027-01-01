<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: the list of the day (App\Utils\IntensiveCare). */
class IcuDay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['day' => 'date', 'items' => 'array'];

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
        return $this->belongsTo(User::class, 'written_by');
    }
}
