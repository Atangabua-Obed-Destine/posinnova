<?php

namespace App;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A theatre booking / operative record (hospital module).
 */
class TheatreBooking extends Model
{
    use SoftDeletes;

    protected $guarded = ['id'];

    protected $casts = [
        'scheduled_at' => 'datetime',
        'started_at' => 'datetime',
        'ended_at' => 'datetime',
        'fee' => 'decimal:4',
        'anaesthesia_fee' => 'decimal:4',
        'fee_charged' => 'boolean',
        'charged_amount' => 'decimal:4',
        'consent_at' => 'datetime',
        'reported_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function checks()
    {
        return $this->hasMany(TheatreCheck::class, 'theatre_booking_id');
    }

    public function team()
    {
        return $this->hasMany(TheatreTeamMember::class, 'theatre_booking_id')->orderBy('id');
    }

    public function readings()
    {
        return $this->hasMany(TheatreReading::class, 'theatre_booking_id')->orderBy('taken_at')->orderBy('id');
    }

    public function notesAdded()
    {
        return $this->hasMany(TheatreNote::class, 'theatre_booking_id')->orderBy('id');
    }

    /** Photos and scans (the signed consent): App\ClinicAttachment. */
    public function attachments()
    {
        return $this->hasMany(ClinicAttachment::class, 'attachable_id')->where('attachable_type', 'theatre_booking')->orderBy('id');
    }

    /** What the operation needs, what was told to the family, what was received (App\Utils\TheatreCosts). */
    public function kitLines()
    {
        return $this->hasMany(TheatreKitLine::class, 'theatre_booking_id')->orderBy('id');
    }

    public function money()
    {
        return $this->hasMany(TheatreMoney::class, 'theatre_booking_id')->orderBy('id');
    }

    public function estimates()
    {
        return $this->hasMany(TheatreEstimate::class, 'theatre_booking_id')->orderByDesc('id');
    }

    /** The anaesthetist's visits, the latest first (App\Utils\SurgeryPlan). */
    public function anaesthesiaVisits()
    {
        return $this->hasMany(AnaesthesiaVisit::class, 'theatre_booking_id')->orderByDesc('id');
    }

    /** The wound: what is known of it, and each time it was asked about (App\Utils\WoundCare). */
    public function woundFollow()
    {
        return $this->hasOne(WoundFollow::class, 'theatre_booking_id');
    }

    public function woundChecks()
    {
        return $this->hasMany(WoundCheck::class, 'theatre_booking_id')->orderBy('checked_at')->orderBy('id');
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function canceller()
    {
        return $this->belongsTo(User::class, 'cancelled_by');
    }

    public function consentRecorder()
    {
        return $this->belongsTo(User::class, 'consent_recorded_by');
    }

    public function business()
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function procedure()
    {
        return $this->belongsTo(Procedure::class, 'procedure_id');
    }

    public function surgeon()
    {
        return $this->belongsTo(User::class, 'surgeon_id');
    }

    public function anaesthetist()
    {
        return $this->belongsTo(User::class, 'anaesthetist_id');
    }

    public function scopeForBusiness($query, $business_id)
    {
        return $query->where('theatre_bookings.business_id', $business_id);
    }

    /**
     * Total billable amount = procedure fee + anaesthesia fee.
     */
    public function getTotalFeeAttribute()
    {
        return $this->fee + $this->anaesthesia_fee;
    }
}
