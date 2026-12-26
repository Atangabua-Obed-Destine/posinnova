<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: money received for an operation before its bill, and what became of it (App\Utils\TheatreCosts). */
class TheatreMoney extends Model
{
    protected $table = 'theatre_money';

    protected $guarded = ['id'];

    protected $casts = ['amount' => 'float'];

    public function by()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
