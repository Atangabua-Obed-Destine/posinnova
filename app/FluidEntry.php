<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: something that went in (by mouth, by tube...) or came out (urine, vomit...) (App\Utils\FluidBalance). */
class FluidEntry extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['at' => 'datetime', 'voided_at' => 'datetime'];

    public function scopeValid($q)
    {
        return $q->whereNull('voided_at');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class);
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
