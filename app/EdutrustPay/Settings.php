<?php

namespace App\EdutrustPay;

use App\EdutrustPay\Models\Setting;

/**
 * A business's console credentials, or null. Credentials live only in the
 * database, per business (entered on the settings page), never in .env: one
 * install serves many institutions and each signs with its own key.
 */
class Settings
{
    /** @return array{enabled: bool, endpoint: string, institution_ref: string, key_id: string, secret: string}|null */
    public static function resolve(int $businessId): ?array
    {
        $row = Setting::where('business_id', $businessId)->first();
        if (! $row || ! $row->isConfigured()) {
            return null;
        }

        return [
            'enabled' => (bool) $row->enabled,
            'endpoint' => rtrim((string) $row->endpoint, '/'),
            'institution_ref' => (string) $row->institution_ref,
            'key_id' => (string) $row->key_id,
            'secret' => (string) $row->secret(),
        ];
    }

    public static function isReporting(int $businessId): bool
    {
        $s = self::resolve($businessId);

        return $s !== null && $s['enabled'];
    }

    /** Businesses that are switched on and fully configured. @return int[] */
    public static function reportingBusinesses(): array
    {
        return Setting::where('enabled', 1)->pluck('business_id')
            ->filter(fn ($id) => self::isReporting((int) $id))
            ->map(fn ($id) => (int) $id)->values()->all();
    }

    /** Throws when the business has no usable credentials. */
    public static function require(int $businessId): array
    {
        $s = self::resolve($businessId);
        if ($s === null) {
            throw new \RuntimeException('This business has no diocesan console connection. Enter it under Settings, Diocesan console.');
        }

        return $s;
    }
}
