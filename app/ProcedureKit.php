<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one thing the kit of an operation holds (App\Utils\TheatreCosts). */
class ProcedureKit extends Model
{
    protected $table = 'procedure_kits';

    protected $guarded = ['id'];

    protected $casts = ['qty' => 'float', 'price' => 'float'];

    public function variation()
    {
        return $this->belongsTo(Variation::class);
    }
}
