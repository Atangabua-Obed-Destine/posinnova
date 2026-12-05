<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * PosInnova: a lab or imaging centre a hospital sends its patients to for what it does not do itself
 * (App\Utils\OutsideTests). Each hospital keeps its own short list.
 */
class ClinicPartnerFacility extends Model
{
    protected $guarded = ['id'];

    public function scopeForBusiness($query, $business_id)
    {
        return $query->where('clinic_partner_facilities.business_id', $business_id);
    }

    /** Does it do this kind (lab / imaging)? */
    public function does(string $kind): bool
    {
        return $this->does === 'both' || $this->does === $kind;
    }
}
