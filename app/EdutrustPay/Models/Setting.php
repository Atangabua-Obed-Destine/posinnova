<?php

namespace App\EdutrustPay\Models;

use Illuminate\Database\Eloquent\Model;

/** One business's connection to its body's EdutrustPay console. */
class Setting extends Model
{
    protected $table = 'edutrustpay_settings';

    protected $fillable = [
        'business_id', 'enabled', 'endpoint', 'institution_ref', 'key_id', 'secret_ciphertext',
        'last_tested_at', 'last_test_ok', 'last_test_message', 'updated_by',
    ];

    protected $hidden = ['secret_ciphertext'];

    protected $casts = [
        'enabled' => 'boolean',
        'last_test_ok' => 'boolean',
        'last_tested_at' => 'datetime',
        'secret_ciphertext' => 'encrypted',
        // several shops of one owner (App\EdutrustPay\Trade)
        'group_checked_at' => 'datetime',
        'sisters' => 'array',
        'trade_sent_at' => 'datetime',
        'stock_sent_at' => 'datetime',
    ];

    public static function forBusiness(int $businessId): self
    {
        return static::firstOrNew(['business_id' => $businessId]);
    }

    public function secret(): ?string
    {
        try {
            return $this->secret_ciphertext ?: null;
        } catch (\Throwable $e) {
            return null; // APP_KEY changed since it was saved: treat as not configured
        }
    }

    public function hasSecret(): bool
    {
        return filled($this->secret());
    }

    /** Last four characters only, for the settings page. */
    public function secretHint(): ?string
    {
        $secret = $this->secret();

        return $secret ? str_repeat('•', 8).substr($secret, -4) : null;
    }

    public function isConfigured(): bool
    {
        return filled($this->endpoint) && filled($this->institution_ref) && filled($this->key_id) && $this->hasSecret();
    }
}
