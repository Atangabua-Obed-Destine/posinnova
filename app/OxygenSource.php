<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a bottle of oxygen (one row for each time it came full), a machine, a wall outlet (App\Utils\OxygenCare). */
class OxygenSource extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['size_l' => 'float', 'full_bar' => 'integer', 'bar' => 'float', 'bar_at' => 'datetime', 'max_lpm' => 'float', 'cost' => 'float',
        'received_on' => 'date', 'opened_at' => 'datetime', 'empty_at' => 'datetime', 'broken_at' => 'datetime', 'gone_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('oxygen_sources.business_id', $business_id);
    }

    public function ward()
    {
        return $this->belongsTo(Ward::class, 'ward_id')->withTrashed();
    }

    public function flows()
    {
        return $this->hasMany(OxygenFlow::class, 'source_id')->orderBy('from_at')->orderBy('id');
    }

    public function readings()
    {
        return $this->hasMany(OxygenReading::class, 'source_id')->orderBy('read_at')->orderBy('id');
    }
}
