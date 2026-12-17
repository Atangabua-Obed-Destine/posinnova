<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a donor who came: what was asked and measured, and whether blood was taken. */
class BloodDonation extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['came_at' => 'datetime', 'told_at' => 'datetime', 'back_from' => 'date', 'answers' => 'array', 'call_back' => 'boolean'];

    public function donor()
    {
        return $this->belongsTo(BloodDonor::class, 'donor_id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'for_contact_id');
    }

    public function bags()
    {
        return $this->hasMany(BloodBag::class, 'donation_id')->orderBy('id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function teller()
    {
        return $this->belongsTo(User::class, 'told_by');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('blood_donations.business_id', $business_id);
    }
}
