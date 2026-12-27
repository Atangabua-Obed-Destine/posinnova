<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova theatre: an autoclave, an oven, a bath, or another hospital that sterilises for us (App\Utils\SterileCare). */
class Steriliser extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('sterilisers.business_id', $business_id);
    }
}
