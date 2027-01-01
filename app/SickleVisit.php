<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a follow-up visit of somebody with sickle cell disease. */
class SickleVisit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seen_on' => 'date', 'struck_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function file()
    {
        return $this->belongsTo(SickleFile::class, 'file_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'seen_by');
    }
}
