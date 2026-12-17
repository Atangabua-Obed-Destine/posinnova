<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a visit of somebody followed, or a try to reach them (App\Utils\CareFollow). */
class CareVisit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['seen_on' => 'date', 'next_on' => 'date', 'data' => 'array'];

    public function care()
    {
        return $this->belongsTo(CareCase::class, 'case_id');
    }

    public function d($k, $else = null)
    {
        return ($this->data ?? [])[$k] ?? $else;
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
