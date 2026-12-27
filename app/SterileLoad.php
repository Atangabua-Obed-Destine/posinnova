<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova theatre: one load of a steriliser, and its proof (App\Utils\SterileCare). */
class SterileLoad extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['started_at' => 'datetime', 'done_at' => 'datetime', 'failed_at' => 'datetime', 'dry' => 'boolean'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('sterile_loads.business_id', $business_id);
    }

    public function machine()
    {
        return $this->belongsTo(Steriliser::class, 'steriliser_id');
    }

    public function packs()
    {
        return $this->hasMany(SterilePack::class, 'sterile_load_id');
    }

    public function starter()
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function finisher()
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function failer()
    {
        return $this->belongsTo(User::class, 'failed_by');
    }
}
