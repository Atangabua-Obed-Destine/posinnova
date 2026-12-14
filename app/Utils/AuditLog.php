<?php

namespace App\Utils;

/**
 * PosInnova: one line in Reports > Activity log for an action that had none (bills made outside the till,
 * cash registers, roles, business settings, account discounts, inventory counts, opening stock...).
 *
 * The note is the readable sentence shown in the log's Note column (update_note); $props are kept with it.
 * Writing the line never stops the action it records: a failure is only logged.
 */
class AuditLog
{
    public static function write($on, string $action, string $note = '', array $props = [], $business_id = null): void
    {
        try {
            if (! $on) {
                return;
            }
            if ($note !== '') {
                $props['update_note'] = $note; // plain text: the activity log escapes it
            }
            (new Util())->activityLog($on, $action, null, $props, false, $business_id ?: ($on->business_id ?? null));
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('AuditLog ' . $action . ': ' . $e->getMessage());
        }
    }

    /**
     * What a filled, not yet saved model is about to change, as "field: before → after; settings: key, key".
     * Fields in $secret (mail and SMS settings hold passwords) say only which keys changed, never a value;
     * JSON columns say which of their keys changed; lists (enabled modules) say what was added or removed.
     */
    public static function changes($model, array $secret = [], array $skip = ['updated_at']): string
    {
        $parts = [];
        foreach ($model->getDirty() as $field => $new) {
            if (in_array($field, $skip, true)) {
                continue;
            }
            $old = $model->getOriginal($field);
            $o = self::decode($old);
            $n = self::decode($new);
            if (is_array($o) || is_array($n)) {
                $o = (array) $o;
                $n = (array) $n;
                if (array_is_list($o) && array_is_list($n)) {
                    $add = array_diff(array_map('strval', $n), array_map('strval', $o));
                    $rem = array_diff(array_map('strval', $o), array_map('strval', $n));
                    if ($add || $rem) {
                        $parts[] = $field . ': ' . trim(($add ? '+' . implode(', +', $add) : '') . ' ' . ($rem ? '-' . implode(', -', $rem) : ''));
                    }
                    continue;
                }
                $keys = [];
                foreach (array_unique(array_merge(array_keys($o), array_keys($n))) as $k) {
                    if (! self::same($o[$k] ?? null, $n[$k] ?? null)) {
                        $keys[] = $k;
                    }
                }
                if ($keys) {
                    $parts[] = $field . ': ' . implode(', ', array_slice($keys, 0, 25)) . (count($keys) > 25 ? '...' : '');
                }
                continue;
            }
            if (self::same($old, $new)) {
                continue;
            }
            $parts[] = in_array($field, $secret, true) ? $field : $field . ': ' . self::short($old) . ' → ' . self::short($new);
        }

        return implode('; ', $parts);
    }

    /** Equal for a person: 5 and "5.00"; nothing, "" , 0 and an unticked box (forms drop or blank what is off). */
    protected static function same($a, $b): bool
    {
        $empty = fn ($v) => $v === null || $v === '' || $v === false || $v === [] || (is_numeric($v) && (float) $v == 0);
        if ($empty($a) && $empty($b)) {
            return true;
        }
        if (is_scalar($a) && is_scalar($b)) {
            return (string) $a === (string) $b || (is_numeric($a) && is_numeric($b) && (float) $a == (float) $b);
        }

        return json_encode($a) === json_encode($b);
    }

    protected static function decode($v)
    {
        if (is_array($v) || is_object($v)) {
            return json_decode(json_encode($v), true);
        }
        if (is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[')) {
            $d = json_decode($v, true);

            return is_array($d) ? $d : $v;
        }

        return $v;
    }

    protected static function short($v): string
    {
        $s = $v === null || $v === '' ? '—' : (string) $v;

        return mb_strlen($s) > 80 ? mb_substr($s, 0, 77) . '...' : $s;
    }

    /** A money amount as the business writes it (no currency symbol). */
    public static function money($v): string
    {
        try {
            return (new Util())->num_f((float) $v);
        } catch (\Throwable $e) {
            return number_format((float) $v, 2);
        }
    }
}
