<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: the estimate given to the family (App\Utils\TheatreCosts). */
class TheatreEstimate extends Model
{
    protected $table = 'theatre_estimates';

    protected $guarded = ['id'];

    protected $casts = ['lines' => 'array', 'total' => 'float', 'insurer_total' => 'float', 'kit_total' => 'float', 'deposit' => 'float'];

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
