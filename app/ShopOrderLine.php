<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

class ShopOrderLine extends Model
{
    protected $guarded = ['id'];

    /** What the line comes to: the quantity given once accepted, else the quantity asked. */
    public function qtyFinal()
    {
        return $this->qty_given !== null ? (float) $this->qty_given : (float) $this->qty;
    }

    public function total()
    {
        return round($this->qtyFinal() * (float) $this->price);
    }
}
