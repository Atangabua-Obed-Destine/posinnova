<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one item of a ward's request to the pharmacy (App\Utils\WardStock). */
class WardStockRequestLine extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['batches' => 'array'];

    public function request()
    {
        return $this->belongsTo(WardStockRequest::class, 'request_id');
    }

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variation()
    {
        return $this->belongsTo(Variation::class);
    }
}
