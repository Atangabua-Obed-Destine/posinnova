<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: sessions of physiotherapy put on the bill ahead (App\Utils\PhysioCare). */
class PhysioLot extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['sessions' => 'integer'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function course()
    {
        return $this->belongsTo(PhysioCourse::class, 'course_id');
    }

    public function procedure()
    {
        return $this->belongsTo(PatientProcedure::class, 'patient_procedure_id');
    }
}
