<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: somebody followed for months: HIV, tuberculosis, the child of a mother living with HIV (App\Utils\CareFollow). */
class CareCase extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['entered_on' => 'date', 'treatment_on' => 'date', 'next_on' => 'date', 'ended_on' => 'date', 'voided_at' => 'datetime', 'data' => 'array'];

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    /** Written by mistake: it stays, and counts nowhere. */
    public function scopeValid($q)
    {
        return $q->whereNull($this->getTable().'.voided_at');
    }

    public function mother()
    {
        return $this->belongsTo(Contact::class, 'mother_contact_id');
    }

    public function visits()
    {
        return $this->hasMany(CareVisit::class, 'case_id')->orderByDesc('seen_on')->orderByDesc('id');
    }

    public function results()
    {
        return $this->hasMany(CareResult::class, 'case_id')->orderByDesc('done_on')->orderByDesc('id');
    }

    public function people()
    {
        return $this->hasMany(CarePerson::class, 'case_id')->orderBy('id');
    }

    /** One thing of the file (data). */
    public function d($k, $else = null)
    {
        return ($this->data ?? [])[$k] ?? $else;
    }

    /** HIV, and the child of a mother living with HIV: nothing of it is said outside the register. */
    public function secret(): bool
    {
        return $this->program !== 'tb';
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
