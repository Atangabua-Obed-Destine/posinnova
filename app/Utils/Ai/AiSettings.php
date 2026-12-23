<?php

namespace App\Utils\Ai;

use App\System;
use App\Utils\PlanLevel;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The AI assistant's settings for the whole platform (Superadmin > AI assistant): on / off, the services in the order
 * they are tried (Gemini, Grok), their models and keys (stored encrypted), and the daily limits.
 *
 * Each business has its own key (table ai_business_keys, written by the superadmin only): forBusiness() is what one
 * business may use. Its own key never falls back on the common one: what a business asks is paid by its own key.
 * Each business can still switch the assistant off (Business settings, common_settings.pi_ai_off).
 */
class AiSettings
{
    const PROVIDERS = [
        'gemini' => ['label' => 'Google Gemini', 'model' => 'gemini-flash-latest'],
        'grok' => ['label' => 'xAI Grok', 'model' => 'grok-3-mini'],
    ];

    const PER_USER_DAILY = 30;

    const PER_BUSINESS_DAILY = 300;

    const MODES = ['own', 'common', 'off'];

    /** The rows of ai_business_keys read during this request. */
    protected static $rows = [];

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
                'key_hint' => self::hint($key),
                'rest' => self::restKey($name, $key),
            ];
        }

        return [
            'enabled' => (bool) (int) self::get('enabled', 1),
            'per_user_daily' => min(500, max(1, (int) self::get('per_user_daily', self::PER_USER_DAILY))),
            'per_business_daily' => min(10000, max(5, (int) self::get('per_business_daily', self::PER_BUSINESS_DAILY))),
            'providers' => $providers,
        ];
    }

    // ------------------------------------------------------------------ one business

    /** What a business nobody decided about gets: 'own' (it waits for its key) or 'common'. */
    public static function policy(): string
    {
        $v = self::get('new');

        // where plans are sold, each new business has its own key; an installation of one client keeps the one key it has
        return in_array($v, ['own', 'common'], true) ? $v : (PlanLevel::selling() ? 'own' : 'common');
    }

    public static function row($business_id)
    {
        $id = (int) $business_id;
        if (! array_key_exists($id, self::$rows)) {
            self::$rows[$id] = Schema::hasTable('ai_business_keys') ? DB::table('ai_business_keys')->where('business_id', $id)->first() : null;
        }

        return self::$rows[$id];
    }

    public static function mode($business_id): string
    {
        $r = self::row($business_id);

        return $r && in_array($r->mode, self::MODES, true) ? $r->mode : self::policy();
    }

    /** The settings as they apply to one business: same shape as all(). */
    public static function forBusiness($business_id): array
    {
        $s = self::all();
        $r = self::row($business_id);
        $mode = self::mode($business_id);
        $s['mode'] = $mode;
        $s['enabled'] = $s['enabled'] && $mode !== 'off';
        if ($r && $r->per_user_daily) {
            $s['per_user_daily'] = (int) $r->per_user_daily;
        }
        if ($r && $r->per_business_daily) {
            $s['per_business_daily'] = (int) $r->per_business_daily;
        }
        if ($mode === 'own') {
            $s['providers'] = array_map(function ($p) use ($r) {
                $key = $r ? self::decrypt((string) $r->{$p['name'] . '_key'}) : '';
                $model = $r ? trim((string) $r->{$p['name'] . '_model'}) : '';

                return array_merge($p, ['enabled' => $key !== '', 'key' => $key, 'key_hint' => self::hint($key), 'rest' => self::restKey($p['name'], $key), 'model' => $model !== '' ? $model : $p['model']]);
            }, $s['providers']);
        }

        return $s;
    }

    /** Write what the superadmin decided for a business. $values: mode, limits, *_model, and *_key in clear ('' removes it). */
    public static function saveBusiness($business_id, array $values, $user_id = null): void
    {
        foreach (array_keys(self::PROVIDERS) as $name) {
            if (array_key_exists($name . '_key', $values)) {
                $values[$name . '_key'] = (string) $values[$name . '_key'] === '' ? null : Crypt::encryptString($values[$name . '_key']);
            }
        }
        // the query builder on purpose: a model's changes go to the activity log, a key must not
        $new = ! DB::table('ai_business_keys')->where('business_id', $business_id)->exists();
        DB::table('ai_business_keys')->updateOrInsert(['business_id' => (int) $business_id], $values + ['updated_by' => $user_id, 'updated_at' => now()] + ($new ? ['created_at' => now()] : []));
        self::forget($business_id);
    }

    public static function forget($business_id = null): void
    {
        if ($business_id === null) {
            self::$rows = [];
        } else {
            unset(self::$rows[(int) $business_id]);
        }
    }

    /** Businesses at work (a plan running) that wait for their key. */
    public static function waiting()
    {
        $q = DB::table('business as b')->leftJoin('ai_business_keys as k', 'k.business_id', '=', 'b.id')->where('b.is_active', 1);
        self::whereWaiting($q);

        return $q->whereExists(fn ($s) => $s->select(DB::raw(1))->from('subscriptions as s')->whereColumn('s.business_id', 'b.id')->whereNull('s.deleted_at')
            ->where('s.status', 'approved')->whereDate('s.start_date', '<=', today())->whereDate('s.end_date', '>=', today()));
    }

    public static function whereWaiting($q)
    {
        return $q->where(fn ($w) => self::policy() === 'own' ? $w->whereNull('k.mode')->orWhere('k.mode', 'own') : $w->where('k.mode', 'own'))
            ->whereNull('k.gemini_key')->whereNull('k.grok_key');
    }

    /** One short call that proves a key and a model. @return array{ok:bool, msg:string} */
    public static function check(array $p): array
    {
        $t = microtime(true);
        try {
            $out = BusinessAssistant::parse(self::client($p['name'])->complete('Reply with JSON only: {"answer": "OK"}', 'Say OK.', $p['key'], $p['model']));
            \Cache::forget($p['rest']);

            return ['ok' => true, 'msg' => __('ai.test_ok', ['service' => $p['label'], 'ms' => (int) ((microtime(true) - $t) * 1000), 'answer' => mb_substr($out['answer'], 0, 40)])];
        } catch (\Throwable $e) {
            return ['ok' => false, 'msg' => mb_substr($e->getMessage(), 0, 200)];
        }
    }

    protected static function hint(string $key): string
    {
        return $key === '' ? '' : '••••' . mb_substr($key, -4);
    }

    /** A key refused or used up rests alone: the businesses with another key go on. */
    protected static function restKey(string $name, string $key): string
    {
        return 'pi_ai_rest_' . $name . '_' . substr(sha1($key), 0, 12);
    }

    /** On, and at least one service has a key: for a business, or (no business) for the common settings. */
    public static function ready($business_id = null): bool
    {
        $s = $business_id ? self::forBusiness($business_id) : self::all();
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
