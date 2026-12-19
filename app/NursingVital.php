<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * A bedside vital-sign observation (hospital module, nursing).
 */
class NursingVital extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'observed_at' => 'datetime',
        'temperature' => 'decimal:2',
        'weight' => 'decimal:2',
    ];

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    /** The patient's age in years, when the chart knows it (NursingController::nursingData); null = an adult's ranges. */
    public $ageYears = null;

    /**
     * MEWS-style flag: is any vital outside the usual range for the age (App\Utils\VisitChecks::attention)? Used to
     * highlight rows that need attention. For an adult: temperature from 38 or below 35, pulse 50-110, breaths 10-24,
     * SpO2 below 92, top blood pressure 90-160.
     */
    public function getIsAbnormalAttribute()
    {
        return \App\Utils\VisitChecks::attention($this, $this->ageYears);
    }
}
