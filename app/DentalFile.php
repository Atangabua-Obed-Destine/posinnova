<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what the dentist knows of a patient: the questions before care, the day to come back (App\Utils\DentalCare). */
class DentalFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['health' => 'array', 'health_at' => 'datetime', 'next_on' => 'date'];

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
        return $this->belongsTo(User::class, 'health_by');
    }
}
