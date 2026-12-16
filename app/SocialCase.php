<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a request for help with a bill that cannot be paid (App\Utils\SocialHelp). */
class SocialCase extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['reasons' => 'array', 'plan_first' => 'date', 'plan_ended_at' => 'datetime', 'decided_at' => 'datetime',
        'reminded_at' => 'datetime', 'answer_seen_at' => 'datetime', 'may_leave' => 'boolean'];

    public function scopeForBusiness($query, $business_id)
    {
        return $query->where('social_cases.business_id', $business_id);
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function admission()
    {
        return $this->belongsTo(Admission::class, 'admission_id');
    }

    public function shares()
    {
        return $this->hasMany(SocialCaseShare::class, 'case_id')->orderBy('id');
    }

    public function instalments()
    {
        return $this->hasMany(SocialInstalment::class, 'case_id')->orderBy('due_date')->orderBy('no');
    }

    public function askedBy()
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function decidedBy()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    /** The signed agreement, the identity card... */
    public function attachments()
    {
        return $this->hasMany(ClinicAttachment::class, 'attachable_id')->where('attachable_type', 'social_case')->orderBy('id');
    }

    /** Only a payment plan: nothing is given away, so nobody has to approve it. */
    public function planOnly(): bool
    {
        return (float) $this->ask_reduction <= 0 && (float) $this->ask_sponsor <= 0;
    }
}
