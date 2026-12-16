<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what a help file took off one invoice of the patient (App\Utils\SocialHelp). */
class SocialCaseShare extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['undone_at' => 'datetime'];

    public function case()
    {
        return $this->belongsTo(SocialCase::class, 'case_id');
    }

    /** Still off the patient's invoice. */
    public function left(): float
    {
        return round((float) $this->amount - (float) $this->undone, 4);
    }
}
