<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one line of the treatment plan of a patient at the dentist (App\Utils\DentalCare). */
class DentalItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['price' => 'float', 'done_at' => 'datetime', 'dropped_at' => 'datetime', 'step' => 'integer'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where($this->getTable().'.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function procedure()
    {
        return $this->belongsTo(PatientProcedure::class, 'patient_procedure_id');
    }

    public function act()
    {
        return $this->belongsTo(ClinicProcedure::class, 'clinic_procedure_id')->withTrashed();
    }

    public function works()
    {
        return $this->hasMany(DentalWork::class, 'item_id')->whereNull('struck_at')->orderBy('worked_at');
    }
}
