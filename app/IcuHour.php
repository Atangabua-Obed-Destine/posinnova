<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what was seen and done at one hour (App\Utils\IntensiveCare). */
class IcuHour extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['at' => 'datetime', 'struck_at' => 'datetime', 'map_read' => 'boolean', 'was' => 'array'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }


    public function stay()
    {
        return $this->belongsTo(IcuStay::class, 'stay_id');
    }

    public function vital()
    {
        return $this->belongsTo(NursingVital::class, 'nursing_vital_id');
    }

    public function coma()
    {
        return $this->belongsTo(ComaScore::class, 'coma_score_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'written_by');
    }
}
