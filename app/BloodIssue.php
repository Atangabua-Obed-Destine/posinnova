<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one bag for one patient: matched, given out, started at the bedside, ended. */
class BloodIssue extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['matched_at' => 'datetime', 'out_at' => 'datetime', 'back_at' => 'datetime', 'started_at' => 'datetime', 'ended_at' => 'datetime', 'reaction_at' => 'datetime', 'finding_at' => 'datetime',
        'reduced' => 'boolean', 'checks' => 'array', 'signs' => 'array'];

    public function request()
    {
        return $this->belongsTo(BloodRequest::class, 'request_id');
    }

    public function bag()
    {
        return $this->belongsTo(BloodBag::class, 'bag_id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function readings()
    {
        return $this->hasMany(BloodReading::class, 'issue_id')->orderBy('taken_at')->orderBy('id');
    }

    public function matcher()
    {
        return $this->belongsTo(User::class, 'matched_by');
    }

    public function giver()
    {
        return $this->belongsTo(User::class, 'out_by');
    }

    public function starter()
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function second()
    {
        return $this->belongsTo(User::class, 'second_id');
    }

    public function ender()
    {
        return $this->belongsTo(User::class, 'ended_by');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reaction_by');
    }

    public function finder()
    {
        return $this->belongsTo(User::class, 'finding_by');
    }

    public function returner()
    {
        return $this->belongsTo(User::class, 'back_by');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('blood_issues.business_id', $business_id);
    }
}
