<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * PosInnova hospital: a medicine on the chart of a stay (App\Utils\MedicineChart). One row is one way of giving it: when
 * the dose or the times change, the row is stopped and another takes over, so that the past stays as it was.
 */
class WardMedicine extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'times' => 'array', 'starts_at' => 'datetime', 'ends_at' => 'datetime', 'stopped_at' => 'datetime', 'confirmed_at' => 'datetime',
        'gap_hours' => 'float', 'every_days' => 'integer', 'by_word' => 'boolean',
    ];

    public function admission()
    {
        return $this->belongsTo(Admission::class);
    }

    public function prescription()
    {
        return $this->belongsTo(ConsultationPrescription::class, 'consultation_prescription_id');
    }

    public function orderedBy()
    {
        return $this->belongsTo(User::class, 'ordered_by');
    }

    public function stoppedBy()
    {
        return $this->belongsTo(User::class, 'stopped_by');
    }

    public function createdBy()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function given()
    {
        return $this->hasMany(MedicationAdministration::class, 'ward_medicine_id');
    }
}
