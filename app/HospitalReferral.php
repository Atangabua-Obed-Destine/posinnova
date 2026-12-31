<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a patient sent to another hospital (App\Utils\HospitalReferrals). */
class HospitalReferral extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token', 'code'];

    protected $casts = ['given_at' => 'datetime', 'received_at' => 'datetime', 'came_at' => 'datetime', 'declined_at' => 'datetime', 'cancelled_at' => 'datetime', 'answered_at' => 'datetime'];

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function document()
    {
        return $this->belongsTo(ClinicDocument::class, 'document_id');
    }

    public function answerDocument()
    {
        return $this->belongsTo(ClinicDocument::class, 'answer_document_id');
    }

    public function sender()
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function from()
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function appointment()
    {
        return $this->belongsTo(ClinicAppointment::class, 'appointment_id');
    }

    public function doctor()
    {
        return $this->belongsTo(User::class, 'doctor_id');
    }
}
