<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: the time a patient is watched hour by hour (App\Utils\IntensiveCare). */
class IcuStay extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['started_at' => 'datetime', 'ended_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function starter()
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function orders()
    {
        return $this->hasMany(IcuOrder::class, 'stay_id')->orderByDesc('id');
    }

    public function hours()
    {
        return $this->hasMany(IcuHour::class, 'stay_id')->orderByDesc('at')->orderByDesc('id');
    }

    public function lines()
    {
        return $this->hasMany(IcuLine::class, 'stay_id')->orderBy('put_at');
    }

    public function pumps()
    {
        return $this->hasMany(IcuPump::class, 'stay_id')->orderByDesc('id');
    }

    public function days()
    {
        return $this->hasMany(IcuDay::class, 'stay_id')->orderByDesc('day');
    }
}
