<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/**
 * PosInnova: a lab test or scan the doctor asked to be done in another facility (App\Utils\OutsideTests).
 * awaited -> received (the result brought back) or cancelled (with a reason).
 */
class ClinicOutsideTest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['requested_at' => 'datetime', 'received_at' => 'datetime', 'amended_at' => 'datetime', 'cancelled_at' => 'datetime', 'result_date' => 'date'];

    public function scopeForBusiness($query, $business_id)
    {
        return $query->where('clinic_outside_tests.business_id', $business_id);
    }

    /** The paper brought back (a photo or PDF): App\ClinicAttachment type outside_test. */
    public function attachments()
    {
        return $this->hasMany(ClinicAttachment::class, 'attachable_id')->where('attachable_type', 'outside_test')->orderBy('id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function partner()
    {
        return $this->belongsTo(ClinicPartnerFacility::class, 'partner_facility_id');
    }

    public function requestedBy()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }

    /** Where the patient was sent: the partner's name, or the one typed. */
    public function sentTo(): ?string
    {
        return optional($this->partner)->name ?: $this->facility_name;
    }

    /** Days since it was asked, while it is awaited. */
    public function waitingDays(): int
    {
        return (int) $this->requested_at->copy()->startOfDay()->diffInDays(now()->startOfDay());
    }
}
