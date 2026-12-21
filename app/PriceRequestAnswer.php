<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a supplier's answer for one line (or another product they propose: no line). */
class PriceRequestAnswer extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['expiry' => 'date', 'available' => 'boolean', 'is_substitute' => 'boolean', 'awarded' => 'boolean'];

    public function supplier()
    {
        return $this->belongsTo(PriceRequestSupplier::class, 'price_request_supplier_id');
    }

    public function line()
    {
        return $this->belongsTo(PriceRequestLine::class, 'price_request_line_id');
    }

    /** Proposed by the supplier: a substitute or another product (it needs a product before it can be ordered). */
    public function isOffer()
    {
        return $this->is_substitute || ! $this->price_request_line_id;
    }
}
