<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody followed by the mental health team; only the people named in Clinic settings read it (App\Utils\MindCare). */
class MindFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['entered_on' => 'date', 'next_on' => 'date', 'ended_on' => 'date', 'asked_at' => 'datetime', 'asked_hot' => 'boolean', 'plan' => 'array', 'risk_on' => 'date'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function asker()
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function keeper()
    {
        return $this->belongsTo(User::class, 'keeper_id');
    }

    public function talks()
    {
        return $this->hasMany(MindTalk::class, 'file_id')->orderByDesc('held_on')->orderByDesc('id');
    }
}
