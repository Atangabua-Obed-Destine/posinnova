<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what the anaesthetist found and decided before an operation (App\Utils\SurgeryPlan). The latest one counts. */
class AnaesthesiaVisit extends Model
{
    protected $table = 'anaesthesia_visits';

    protected $guarded = ['id'];

    protected $casts = ['answers' => 'array', 'difficult' => 'boolean', 'done_at' => 'datetime', 'cond_done_at' => 'datetime', 'again_on' => 'date'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('anaesthesia_visits.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function by()
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function condBy()
    {
        return $this->belongsTo(User::class, 'cond_done_by');
    }

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function ask()
    {
        return $this->belongsTo(SurgeryAsk::class, 'surgery_ask_id');
    }
}
