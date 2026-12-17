<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: an accident or an act of violence (App\Utils\InjuryCases). */
class InjuryCase extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['happened_on' => 'date', 'requisition_on' => 'date', 'voided_at' => 'datetime', 'care' => 'array'];

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** Written by mistake: it stays, and counts nowhere. */
    public function scopeValid($q)
    {
        return $q->whereNull($this->getTable().'.voided_at');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function papers()
    {
        return $this->hasMany(ClinicDocument::class, 'case_id')->orderByDesc('id');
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
