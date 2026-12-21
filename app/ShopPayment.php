<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** One Mobile Money attempt for a shop order, through the business's Fapshi account. */
class ShopPayment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['raw' => 'array', 'paid_at' => 'datetime', 'last_checked_at' => 'datetime'];
}
