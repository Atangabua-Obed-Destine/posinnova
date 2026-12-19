<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: one visit to the family planning clinic (App\Utils\FamilyPlanning). */
class FpVisit extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'visit_at' => 'datetime',
        'next_due' => 'date',
        'removal_due' => 'date',
        'struck_at' => 'datetime',
        'qty' => 'float',
        'weight' => 'float',
        'postpartum48' => 'boolean',
        'breastfeeding' => 'boolean',
        'old_removed' => 'boolean',
        'consent' => 'boolean',
        'conditions' => 'array',
        'side_effects' => 'array',
        'warnings' => 'array',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function recordedBy()
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }

    public function struckBy()
    {
        return $this->belongsTo(User::class, 'struck_by');
    }
}
