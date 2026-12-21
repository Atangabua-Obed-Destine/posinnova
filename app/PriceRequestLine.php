<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: one item asked for in a price request (a product, or a typed name not in the system yet). */
class PriceRequestLine extends Model
{
    protected $guarded = ['id'];

    public function request()
    {
        return $this->belongsTo(PriceRequest::class, 'price_request_id');
    }

    public function isNew()
    {
        return empty($this->variation_id);
    }
}
