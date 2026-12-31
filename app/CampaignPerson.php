<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a person seen at a health campaign, one numbered form (App\Utils\Campaigns). */
class CampaignPerson extends Model
{
    protected $table = 'campaign_people';

    protected $guarded = ['id'];

    protected $casts = ['seen_on' => 'date', 'outcome_on' => 'date', 'typed_at' => 'datetime', 'arrived_at' => 'datetime', 'answers' => 'array', 'results' => 'array', 'flags' => 'array', 'calls' => 'array', 'urgent' => 'boolean', 'refer' => 'boolean', 'may_call' => 'boolean', 'form_no' => 'integer', 'age_months' => 'integer'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('campaign_people.business_id', $business_id);
    }

    public function campaign()
    {
        return $this->belongsTo(Campaign::class);
    }

    /** Only for the people who keep the HIV register. */
    public function hiv()
    {
        return $this->hasOne(HivTest::class, 'campaign_person_id')->whereNull('voided_at');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }
}
