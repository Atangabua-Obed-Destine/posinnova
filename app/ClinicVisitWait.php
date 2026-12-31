<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody waiting for a specialist's next visit (App\Utils\VisitingDays). */
class ClinicVisitWait extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['told_for' => 'date', 'told_at' => 'datetime'];

    public function scopeForBusiness($query, $business_id)
    {
        return $query->where('clinic_visit_waits.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }
}
