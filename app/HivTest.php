<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a test for HIV (App\Utils\HivTesting). */
class HivTest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['tested_on' => 'date', 'told_on' => 'date', 'again_on' => 'date', 'voided_at' => 'datetime'];

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** Written by mistake: it stays, and counts nowhere. */
    public function scopeValid($q)
    {
        return $q->whereNull($this->getTable().'.voided_at');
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
