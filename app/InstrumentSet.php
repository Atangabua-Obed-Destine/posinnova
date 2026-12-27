<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova theatre: a box of instruments (App\Utils\SterileCare). Where it stands is that of its last sterilisation. */
class InstrumentSet extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['is_active' => 'boolean', 'procedure_ids' => 'array'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('instrument_sets.business_id', $business_id);
    }

    public function last()
    {
        return $this->hasOne(SterilePack::class, 'instrument_set_id')->latestOfMany('id');
    }
}
