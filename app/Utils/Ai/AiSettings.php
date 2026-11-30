<?php

namespace App\Utils\Ai;

use App\System;
use Illuminate\Support\Facades\Crypt;

/**
 * The AI assistant's settings for the whole platform (Superadmin > AI assistant): on / off, the services in the order
 * they are tried (Gemini, Grok), their models and keys (stored encrypted), and the daily limits. Each business can
 * still switch the assistant off (Business settings, common_settings.pi_ai_off).
 */
class AiSettings
{
    const PROVIDERS = [
        'gemini' => ['label' => 'Google Gemini', 'model' => 'gemini-flash-latest'],
        'grok' => ['label' => 'xAI Grok', 'model' => 'grok-3-mini'],
    ];

    const PER_USER_DAILY = 30;

    const PER_BUSINESS_DAILY = 300;

    protected static function get($key, $default = null)
    {
        $v = System::getProperty('pi_ai_' . $key);

        return ($v === null || $v === '') ? $default : $v;
    }

    public static function all(): array
    {
        $order = array_values(array_filter(explode(',', (string) self::get('order', 'gemini,grok')), fn ($p) => isset(self::PROVIDERS[$p])));
        foreach (array_keys(self::PROVIDERS) as $name) {
            if (! in_array($name, $order, true)) {
                $order[] = $name;
            }
        }
        $providers = [];
        foreach ($order as $name) {
            $key = self::decrypt((string) self::get($name . '_key', ''));
            $providers[] = [
                'name' => $name,
                'label' => self::PROVIDERS[$name]['label'],
                'enabled' => (bool) (int) self::get($name . '_enabled', 1),
                'model' => trim((string) self::get($name . '_model', '')) ?: self::PROVIDERS[$name]['model'],
                'key' => $key,
                'key_hint' => $key === '' ? '' : '••••' . mb_substr($key, -4),
            ];
        }

        return [
            'enabled' => (bool) (int) self::get('enabled', 1),
            'per_user_daily' => min(500, max(1, (int) self::get('per_user_daily', self::PER_USER_DAILY))),
            'per_business_daily' => min(10000, max(5, (int) self::get('per_business_daily', self::PER_BUSINESS_DAILY))),
            'providers' => $providers,
        ];
    }

    /** On, and at least one service has a key. */
    public static function ready(): bool
    {
        $s = self::all();
        if (! $s['enabled']) {
            return false;
        }
        foreach ($s['providers'] as $p) {
            if ($p['enabled'] && $p['key'] !== '') {
                return true;
            }
        }

        return false;
    }

    public static function set($key, $value)
    {
        System::addProperty('pi_ai_' . $key, (string) $value);   // created the first time
    }

    public static function setKey($provider, $key)
    {
        self::set($provider . '_key', $key === '' ? '' : Crypt::encryptString($key));
    }

    protected static function decrypt(string $value): string
    {
        if ($value === '') {
            return '';
        }
        try {
            return Crypt::decryptString($value);
        } catch (\Throwable $e) {
            return '';
        }
    }

    public static function client($name): ChatProvider
    {
        return $name === 'grok' ? new GrokClient() : new GeminiClient();
    }
}
