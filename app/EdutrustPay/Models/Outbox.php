<?php

namespace App\EdutrustPay\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** What a business has to send, sent, or failed to send to its console. */
class Outbox extends Model
{
    protected $table = 'edutrustpay_outbox';

    public const PENDING = 'pending';

    public const DELIVERED = 'delivered';

    public const FAILED = 'failed';

    protected $fillable = [
        'business_id', 'kind', 'period', 'sequence', 'payload', 'payload_hash',
        'status', 'attempts', 'next_attempt_at', 'delivered_at', 'last_status_code', 'last_response',
    ];

    protected $casts = [
        'next_attempt_at' => 'datetime',
        'delivered_at' => 'datetime',
        'attempts' => 'integer',
        'sequence' => 'integer',
        'business_id' => 'integer',
    ];

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('status', self::PENDING)
            ->where(fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', now()))
            ->orderBy('id');
    }
}
