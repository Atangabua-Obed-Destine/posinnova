<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: one weighing / measuring of a child under five (App\Utils\ChildGrowth). */
class GrowthVisit extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'measured_at' => 'datetime',
        'next_due' => 'date',
        'struck_at' => 'datetime',
        'weight_kg' => 'float',
        'height_cm' => 'float',
        'head_cm' => 'float',
        'waz' => 'float',
        'haz' => 'float',
        'whz' => 'float',
        'hcz' => 'float',
        'lying' => 'boolean',
        'vit_a' => 'boolean',
        'deworm' => 'boolean',
        'danger' => 'array',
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
