<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova theatre: a piece taken in an operation, followed until the patient knows the result (App\Utils\TissueCare). */
class TissueSample extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['taken_at' => 'datetime', 'sent_at' => 'datetime', 'expected_on' => 'date', 'given_at' => 'datetime', 'read_at' => 'datetime', 'told_at' => 'datetime', 'closed_at' => 'datetime', 'worry' => 'boolean'];

    public function scopeForBusiness($q, $business_id)
    {
        return $q->where('tissue_samples.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function booking()
    {
        return $this->belongsTo(TheatreBooking::class, 'theatre_booking_id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }

    public function writer()
    {
        return $this->belongsTo(User::class, 'written_by');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function reader()
    {
        return $this->belongsTo(User::class, 'read_by');
    }

    public function teller()
    {
        return $this->belongsTo(User::class, 'told_by');
    }

    public function closer()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function labRequest()
    {
        return $this->belongsTo(LabRequest::class, 'lab_request_id');
    }

    public function outside()
    {
        return $this->belongsTo(ClinicOutsideTest::class, 'outside_test_id');
    }
}
