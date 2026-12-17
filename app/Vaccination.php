<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a vaccine given (App\Utils\Vaccines). */
class Vaccination extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['given_on' => 'date', 'voided_at' => 'datetime', 'here' => 'boolean', 'pregnant' => 'boolean', 'after_serious' => 'boolean'];

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** Written by mistake: it stays, and counts nowhere. */
    public function scopeValid($q)
    {
        return $q->whereNull($this->getTable().'.voided_at');
    }

    public function batch()
    {
        return $this->belongsTo(VaccineBatch::class, 'batch_id');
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
