<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: one movement of a ward cupboard (App\Utils\WardStock). */
class WardStockMove extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['taken' => 'array', 'done_at' => 'datetime', 'voided_at' => 'datetime', 'expiry' => 'date'];

    public function scopeValid($q)
    {
        return $q->whereNull('ward_stock_moves.voided_at');
    }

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

    public function otherWard()
    {
        return $this->belongsTo(Ward::class, 'other_ward_id');
    }

    public function request()
    {
        return $this->belongsTo(WardStockRequest::class, 'request_id');
    }

    public function patient()
    {
        return $this->belongsTo(Contact::class, 'contact_id');
    }

    public function doneBy()
    {
        return $this->belongsTo(User::class, 'done_by');
    }

    public function checkedBy()
    {
        return $this->belongsTo(User::class, 'checked_by');
    }

    public function loan()
    {
        return $this->belongsTo(self::class, 'loan_id');
    }
}
