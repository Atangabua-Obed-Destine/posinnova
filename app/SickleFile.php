<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody followed for sickle cell disease (App\Utils\SickleCare). */
class SickleFile extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['entered_on' => 'date', 'next_on' => 'date', 'ended_on' => 'date', 'sure_on' => 'date', 'hu_since' => 'date', 'hu_changed' => 'date'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function visits()
    {
        return $this->hasMany(SickleVisit::class, 'file_id')->orderByDesc('seen_on')->orderByDesc('id');
    }

    public function crises()
    {
        return $this->hasMany(SickleCrisis::class, 'file_id')->orderByDesc('came_at')->orderByDesc('id');
    }

    public function checks()
    {
        return $this->hasMany(SickleCheck::class, 'file_id')->orderByDesc('done_on')->orderByDesc('id');
    }
}
