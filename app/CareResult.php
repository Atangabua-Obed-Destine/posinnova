<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a laboratory result of somebody followed (App\Utils\CareFollow). */
class CareResult extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['done_on' => 'date'];

    public function care()
    {
        return $this->belongsTo(CareCase::class, 'case_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }
}
