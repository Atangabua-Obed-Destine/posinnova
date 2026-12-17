<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * A Medication Administration Record (MAR) entry (hospital module, nursing).
 */
class MedicationAdministration extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'administered_at' => 'datetime', 'due_at' => 'datetime', 'voided_at' => 'datetime',
    ];

    /** Recorded by mistake, then taken back: kept for the record, never counted. */
    public function scopeValid($q)
    {
        return $q->whereNull('medication_administrations.voided_at');
    }

    public function medicine()
    {
        return $this->belongsTo(WardMedicine::class, 'ward_medicine_id');
    }

    public function checkedBy()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function voidedBy()
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function prescription()
    {
        return $this->belongsTo(ConsultationPrescription::class, 'consultation_prescription_id');
    }

    public function administeredBy()
    {
        return $this->belongsTo(User::class, 'administered_by');
    }
}
