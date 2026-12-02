<?php

namespace App\EdutrustPay;

use Carbon\Carbon;

/**
 * Proof that the scheduler (cron) runs on this server. Without it nothing is
 * ever sent to the console, silently; the settings page shows the state.
 */
class SchedulerPulse
{
    public const STALE_AFTER_MINUTES = 10;

    public static function path(): string
    {
        return storage_path('app/edutrustpay-scheduler-pulse');
    }

    public static function beat(): void
    {
        @file_put_contents(self::path(), (string) time());
    }

    public static function lastSeen(): ?Carbon
    {
        $t = is_file(self::path()) ? (int) trim((string) @file_get_contents(self::path())) : 0;

        return $t > 0 ? Carbon::createFromTimestamp($t) : null;
    }

    /** running | stopped | never */
    public static function state(): string
    {
        $seen = self::lastSeen();
        if ($seen === null) {
            return 'never';
        }

        return $seen->gt(now()->subMinutes(self::STALE_AFTER_MINUTES)) ? 'running' : 'stopped';
    }
}
