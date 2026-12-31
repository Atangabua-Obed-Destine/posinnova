<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: test kits taken to a health campaign (App\Utils\CampaignKits). */
class CampaignKit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expires_on' => 'date', 'taken' => 'float', 'back' => 'float', 'lost' => 'float', 'unit_cost' => 'float'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('campaign_kits.business_id', $business_id);
    }
}
