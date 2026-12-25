<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a procedure done for a patient - billed on its own invoice, findings by the doctor (App\Utils\ClinicProcedures). */
class PatientProcedure extends Model
{
    protected $guarded = ['id'];

    /** Its payment state (ClinicProcedures::payState), worked out for the page: not a column, never saved. */
    public $pay = null;

    /** Paid at an earlier visit and done (or asked) now: not billed again. Not a column. */
    public $paid_before = false;

    protected $casts = ['fee' => 'float', 'done_at' => 'datetime', 'struck_at' => 'datetime', 'booked_at' => 'datetime'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('business_id', $business_id);
    }

    /** Asked at the front desk and billed, not done yet. */
    public function scopeBooked($q)
    {
        return $q->whereNull('done_at')->whereNull('struck_at');
    }

    public function visit()
    {
        return $this->belongsTo(Visit::class, 'visit_id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function doneBy()
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function transaction()
    {
        return $this->belongsTo(Transaction::class, 'transaction_id');
    }

    public function consultation()
    {
        return $this->belongsTo(Consultation::class, 'consultation_id');
    }
}
