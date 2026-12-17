<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a bag of fluid on a drip; what runs in is counted from its speed (App\Utils\FluidBalance). */
class FluidDrip extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['rates' => 'array', 'started_at' => 'datetime', 'due_end_at' => 'datetime', 'stopped_at' => 'datetime', 'voided_at' => 'datetime'];

    public function scopeValid($q)
    {
        return $q->whereNull('voided_at');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class);
    }

    public function startedBy()
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function stoppedBy()
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public function medicine()
    {
        return $this->belongsTo(WardMedicine::class, 'ward_medicine_id');
    }
}
