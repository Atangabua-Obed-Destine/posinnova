<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: where a child followed for growth stands, rebuilt from the weighings (App\Utils\ChildGrowth::refresh). */
class GrowthChild extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'last_at' => 'datetime',
        'next_due' => 'date',
        'plan_since' => 'date',
        'plan_weight' => 'float',
        'ended_at' => 'datetime',
    ];

    public function contact()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }
}
