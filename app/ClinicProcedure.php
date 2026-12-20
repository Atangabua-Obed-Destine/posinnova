<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/** PosInnova: a procedure this clinic does, at its price (App\Utils\ClinicProcedures). */
class ClinicProcedure extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = ['fee' => 'float', 'is_active' => 'boolean'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('business_id', $business_id);
    }
}
