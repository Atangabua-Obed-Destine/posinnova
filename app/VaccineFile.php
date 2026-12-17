<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody in the vaccination register (App\Utils\Vaccines). */
class VaccineFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['closed_on' => 'date', 'next_on' => 'date'];

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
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
