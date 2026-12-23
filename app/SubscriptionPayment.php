<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** One Mobile Money attempt to pay a business's subscription (App\Utils\SubscriptionPay). */
class SubscriptionPayment extends Model
{
    const OPEN = ['created', 'pending'];

    protected $guarded = ['id'];

    protected $casts = ['raw' => 'array', 'paid_at' => 'datetime', 'last_checked_at' => 'datetime', 'handled_at' => 'datetime', 'price' => 'float', 'original_price' => 'float'];

    public function business()
    {
        return $this->belongsTo(Business::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function package()
    {
        return $this->belongsTo(\Modules\Superadmin\Entities\Package::class)->withTrashed();
    }

    /** Set when it pays a quotation of Business Plus: no business and no package then. */
    public function quote()
    {
        return $this->belongsTo(PlanQuote::class);
    }

    public function subscription()
    {
        return $this->belongsTo(\Modules\Superadmin\Entities\Subscription::class);
    }

    public function isOpen()
    {
        return in_array($this->status, self::OPEN, true);
    }
}
