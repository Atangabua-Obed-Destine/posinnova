<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova hospital: a ward asks the pharmacy for items, or sends items back to it (App\Utils\WardStock). */
class WardStockRequest extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['urgent' => 'boolean', 'asked_at' => 'datetime', 'issued_at' => 'datetime', 'received_at' => 'datetime', 'cancelled_at' => 'datetime'];

    public function lines()
    {
        return $this->hasMany(WardStockRequestLine::class, 'request_id');
    }

    public function ward()
    {
        return $this->belongsTo(Ward::class);
    }

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }

    public function askedBy()
    {
        return $this->belongsTo(User::class, 'asked_by');
    }

    public function issuedBy()
    {
        return $this->belongsTo(User::class, 'issued_by');
    }

    public function receivedBy()
    {
        return $this->belongsTo(User::class, 'received_by');
    }
}
