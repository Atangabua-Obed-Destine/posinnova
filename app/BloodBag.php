<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one bag of blood (App\Utils\BloodBank). */
class BloodBag extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['collected_on' => 'date', 'expires_on' => 'date', 'tested_at' => 'datetime', 'thrown_at' => 'datetime', 'paid_elsewhere' => 'boolean', 'tested_elsewhere' => 'boolean'];

    public function donation()
    {
        return $this->belongsTo(BloodDonation::class, 'donation_id');
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function parts()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('id');
    }

    /** For whom it is kept, or who received it. */
    public function issue()
    {
        return $this->hasOne(BloodIssue::class, 'bag_id')->whereIn('status', ['held', 'out', 'running', 'done', 'stopped'])->latest('id');
    }

    public function issues()
    {
        return $this->hasMany(BloodIssue::class, 'bag_id')->orderByDesc('id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'for_contact_id');
    }

    public function tester()
    {
        return $this->belongsTo(User::class, 'tested_by');
    }

    public function thrower()
    {
        return $this->belongsTo(User::class, 'thrown_by');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('blood_bags.business_id', $business_id);
    }

    /** Its date has passed (it may be used until the end of that day). */
    public function getPastAttribute()
    {
        return $this->expires_on->lt(today());
    }
}
