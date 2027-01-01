<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what is seen on a tooth (App\Utils\DentalCare). */
class DentalMark extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['tooth' => 'integer', 'ended_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
