<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: an item a ward keeps in its cupboard, how many, and whether the patient pays for it (App\Utils\WardStock). */
class WardStockItem extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['bill' => 'boolean', 'active' => 'boolean'];

    public function product()
    {
        return $this->belongsTo(Product::class);
    }

    public function variation()
    {
        return $this->belongsTo(Variation::class);
    }

    public function ward()
    {
        return $this->belongsTo(Ward::class);
    }
}
