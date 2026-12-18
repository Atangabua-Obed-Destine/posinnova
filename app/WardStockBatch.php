<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: what is in a ward cupboard now, by expiry date (App\Utils\WardStock). */
class WardStockBatch extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expiry' => 'date'];
}
