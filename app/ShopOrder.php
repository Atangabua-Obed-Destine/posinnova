<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** An order placed on a business's online shop (App\Utils\Shop). */
class ShopOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'paid_at' => 'datetime', 'accepted_at' => 'datetime', 'seen_at' => 'datetime', 'ready_at' => 'datetime',
        'collected_at' => 'datetime', 'declined_at' => 'datetime', 'cancelled_at' => 'datetime', 'refunded_at' => 'datetime',
        'cancelled_by_customer' => 'boolean',
    ];

    const OPEN = ['new', 'accepted', 'ready'];

    public function lines()
    {
        return $this->hasMany(ShopOrderLine::class, 'order_id')->orderBy('id');
    }

    public function shop()
    {
        return $this->belongsTo(OnlineShop::class, 'shop_id');
    }

    public function payments()
    {
        return $this->hasMany(ShopPayment::class, 'order_id')->orderByDesc('id');
    }

    public function isOpen()
    {
        return in_array($this->status, self::OPEN, true);
    }

    public function isPaid()
    {
        return $this->pay_status === 'paid';
    }

    public function link()
    {
        return url('shop/'.optional($this->shop)->slug.'/o/'.$this->token);
    }

    /** How the shop calls it out at the counter. */
    public function label()
    {
        return '#'.$this->number;
    }
}
