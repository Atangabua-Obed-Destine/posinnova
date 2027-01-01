<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one session of physiotherapy (App\Utils\PhysioCare). */
class PhysioSession extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['done_on' => 'date', 'worry_seen_at' => 'datetime', 'struck_at' => 'datetime', 'measures' => 'array'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function course()
    {
        return $this->belongsTo(PhysioCourse::class, 'course_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function procedure()
    {
        return $this->belongsTo(PatientProcedure::class, 'patient_procedure_id');
    }

    public function lot()
    {
        return $this->belongsTo(PhysioLot::class, 'lot_id');
    }
}
