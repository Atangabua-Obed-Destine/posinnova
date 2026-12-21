<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova: a supplier asked in a price request, with their private link (token) and their answer. */
class PriceRequestSupplier extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['sent_at' => 'datetime', 'opened_at' => 'datetime', 'answered_at' => 'datetime', 'seen_at' => 'datetime',
        'reminded_at' => 'datetime', 'valid_until' => 'date'];

    protected $hidden = ['token'];

    public function request()
    {
        return $this->belongsTo(PriceRequest::class, 'price_request_id');
    }

    public function answers()
    {
        return $this->hasMany(PriceRequestAnswer::class)->orderBy('id');
    }

    public function contact()
    {
        return $this->belongsTo(Contact::class);
    }

    public function link()
    {
        return url('q/'.$this->token);
    }
}
