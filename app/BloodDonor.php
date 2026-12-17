<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody who gives blood (App\Utils\BloodBank). */
class BloodDonor extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['date_of_birth' => 'date', 'fit_from' => 'date'];

    public function donations()
    {
        return $this->hasMany(BloodDonation::class, 'donor_id')->orderByDesc('came_at')->orderByDesc('id');
    }

    public function given()
    {
        return $this->hasMany(BloodDonation::class, 'donor_id')->where('outcome', 'given')->orderByDesc('came_at');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('blood_donors.business_id', $business_id);
    }

    public function getAgeAttribute()
    {
        return $this->date_of_birth ? $this->date_of_birth->age : null;
    }
}
