<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a crisis of sickle cell disease. */
class SickleCrisis extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['came_at' => 'datetime', 'over_at' => 'datetime', 'seen_at' => 'datetime', 'struck_at' => 'datetime'];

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
        return $this->belongsTo(User::class, 'written_by');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'seen_by');
    }
}
