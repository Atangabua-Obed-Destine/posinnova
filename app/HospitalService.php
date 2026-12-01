<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * PosInnova hospital: a priced service charged on a stay (an injection, a dressing...), backed by a
 * non-stock service product (App\Utils\ClinicServices::forHospitalService) so it is a real invoice line.
 */
class HospitalService extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['price' => 'float', 'is_active' => 'boolean'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('business_id', $business_id);
    }
}
