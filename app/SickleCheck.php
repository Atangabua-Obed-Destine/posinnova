<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a vaccine or a yearly exam of somebody with sickle cell disease. */
class SickleCheck extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['done_on' => 'date', 'struck_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function file()
    {
        return $this->belongsTo(SickleFile::class, 'file_id');
    }
}
