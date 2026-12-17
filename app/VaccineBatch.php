<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a batch of vaccine (App\Utils\Vaccines). */
class VaccineBatch extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expires_on' => 'date', 'received_on' => 'date', 'finished_on' => 'date'];

    public function given()
    {
        return $this->hasMany(Vaccination::class, 'batch_id')->whereNull('voided_at');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }
}
