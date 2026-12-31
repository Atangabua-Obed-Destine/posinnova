<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a health campaign (App\Utils\Campaigns). */
class Campaign extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'closed_at' => 'datetime', 'tests' => 'array', 'questions' => 'array', 'unused' => 'array', 'costs' => 'array', 'printed_to' => 'integer', 'target' => 'integer'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('campaigns.business_id', $business_id);
    }

    public function people()
    {
        return $this->hasMany(CampaignPerson::class);
    }

    public function kits()
    {
        return $this->hasMany(CampaignKit::class)->orderBy('id');
    }

    public function lead()
    {
        return $this->belongsTo(User::class, 'lead_id');
    }

    /** Is there a test of this kind? ("hiv") */
    public function has(string $k): bool
    {
        return in_array($k, array_column((array) $this->tests, 'k'), true);
    }

    public function test(string $k): ?array
    {
        foreach ((array) $this->tests as $t) {
            if ($t['k'] === $k) {
                return $t;
            }
        }

        return null;
    }
}
