<?php

namespace App;

use Illuminate\Database\Eloquent\Model;

/** A quotation for Business Plus: what is bought once, what is paid every period, and the client's answer (App\Utils\PlanQuotes). */
class PlanQuote extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['lines' => 'array', 'modules' => 'array', 'valid_until' => 'date', 'sent_at' => 'datetime', 'opened_at' => 'datetime', 'answered_at' => 'datetime',
        'discount' => 'float', 'total' => 'float', 'renewal' => 'float', 'first_payment' => 'float'];

    public function request()
    {
        return $this->belongsTo(PlanRequest::class, 'request_id');
    }

    public function payments()
    {
        return $this->hasMany(SubscriptionPayment::class, 'quote_id')->orderBy('id');
    }

    public function subscription()
    {
        return $this->belongsTo(\Modules\Superadmin\Entities\Subscription::class);
    }

    public function expired(): bool
    {
        return $this->status === 'sent' && $this->valid_until->lt(\Carbon::today());
    }

    /** What the client has paid, without the Mobile Money fee. */
    public function paid(): float
    {
        return (float) $this->payments->where('status', 'successful')->sum('price');
    }

    public function left(): float
    {
        return max(0, round($this->total - $this->paid(), 2));
    }

    /** What is asked now: the first payment, then the rest. */
    public function toPay(): float
    {
        $paid = $this->paid();
        $first = $this->first_payment !== null ? min($this->total, $this->first_payment) : $this->total;

        return $paid < $first ? round($first - $paid, 2) : $this->left();
    }

    public function url(): string
    {
        return url('offer/'.$this->token);
    }
}
