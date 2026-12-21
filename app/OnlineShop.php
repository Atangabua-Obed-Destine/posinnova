<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** PosInnova online shop: one branch's products at /shop/{slug} (App\Utils\Shop). */
class OnlineShop extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['fapshi'];

    protected $casts = [
        'fapshi' => 'encrypted:array',
        'is_active' => 'boolean', 'paused' => 'boolean', 'show_low' => 'boolean', 'pay_online' => 'boolean',
        'fapshi_ok_at' => 'datetime',
    ];

    public function location()
    {
        return $this->belongsTo(BusinessLocation::class, 'location_id');
    }

    public function business()
    {
        return $this->belongsTo(Business::class, 'business_id');
    }

    public function link()
    {
        return url('shop/'.$this->slug);
    }

    /** Fapshi keys entered and tested. */
    public function fapshiReady()
    {
        $f = (array) ($this->fapshi ?: []);

        return ! empty($f['api_user']) && ! empty($f['api_key']) && $this->fapshi_ok_at !== null;
    }

    /** Customers are offered Mobile Money once the shop accepts. */
    public function paysOnline()
    {
        return $this->pay_online && $this->fapshiReady();
    }
}
