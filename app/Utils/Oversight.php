<?php

namespace App\Utils;

use App\System;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: health-service people (the diocesan director, a coordinator) open a hospital's statistics pages
 * (App\Http\Controllers\OversightController), linked from the diocesan console, which itself holds no PosInnova
 * credentials and never fetches them.
 *
 *  - Their accounts live in one "Health service oversight" business (created with the first account, by the
 *    superadmin): signing in shows only the hospitals that granted them access.
 *  - A hospital grants a named account access (Settings > Diocesan console): the Ministry and diocese statistics
 *    always; the activity summary, the stock position and money in / out only if it ticks them. It can take the
 *    access back at any time. Every opening is logged and shown to the hospital.
 *  - The hospital's own managers (Admin, health indicators managers) open the same pages for their hospital.
 *  - The pages show counts only: no patient is named, no cash screen is reachable.
 */
class Oversight
{
    const HOME_KEY = 'oversight_home_business_id';

    const SCOPES = ['statistics', 'activity', 'stock', 'money'];

    const MAX_DAYS = 366;

    public static function available(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('oversight_grants');
    }

    public static function homeBusinessId(): ?int
    {
        $id = (int) System::getProperty(self::HOME_KEY);

        return $id > 0 && DB::table('business')->where('id', $id)->exists() ? $id : null;
    }

    public static function isOverseer($user): bool
    {
        $home = self::homeBusinessId();

        return $user && $home && (int) $user->business_id === $home;
    }

    /** The hospitals this health-service account may open (active grants). */
    public static function grantsOf($user)
    {
        if (! $user || ! self::available()) {
            return collect();
        }

        return DB::table('oversight_grants as g')->join('business as b', 'b.id', '=', 'g.business_id')
            ->where('g.user_id', $user->id)->whereNull('g.revoked_at')->orderBy('b.name')
            ->get(['g.*', 'b.name as business_name']);
    }

    /** May this user open this page of this hospital? $scope: statistics, activity, stock, money. */
    public static function may($user, int $bid, string $scope): bool
    {
        if (! $user || ! in_array($scope, self::SCOPES, true) || ! DB::table('business')->where('id', $bid)->exists()) {
            return false;
        }
        if ($user->can('superadmin')) {
            return true;
        }
        if ((int) $user->business_id === $bid) {
            // the hospital's own managers (the same who manage its statistics)
            return \App\EdutrustPay\Indicators\Workflow::access($user, $bid) === \App\EdutrustPay\Indicators\Workflow::MANAGE;
        }
        if (! self::available() || ! self::isOverseer($user) || $user->status !== 'active') {
            return false;
        }
        $g = DB::table('oversight_grants')->where('business_id', $bid)->where('user_id', $user->id)->whereNull('revoked_at')->first();
        if (! $g) {
            return false;
        }

        return $scope === 'statistics' || ! empty($g->{'see_'.$scope});
    }

    public static function log(int $bid, $user, string $page, ?string $subject = null, ?string $d1 = null, ?string $d2 = null): void
    {
        if (! self::available() || ! $user || (int) $user->business_id === $bid) {
            return; // the hospital's own staff are not logged here
        }
        DB::table('oversight_access_log')->insert([
            'business_id' => $bid, 'user_id' => $user->id, 'page' => mb_substr($page, 0, 40), 'subject' => $subject ? mb_substr($subject, 0, 60) : null,
            'start_date' => $d1, 'end_date' => $d2, 'ip' => mb_substr((string) request()->ip(), 0, 45), 'created_at' => now(),
        ]);
    }

    /**
     * The dates asked for (YYYY-MM-DD), in the hospital's own time: [start, end, so_far, refusal]. None given: last
     * month. The end may be today or later (the page then says "so far" and stops at today); a run longer than a
     * year, an end before the start or a start still to come is refused.
     */
    public static function dates(int $bid, $start, $end): array
    {
        $today = now(\App\EdutrustPay\DailyFigures::timezone($bid))->toDateString();
        $ok = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && checkdate((int) substr($v, 5, 2), (int) substr($v, 8, 2), (int) substr($v, 0, 4));
        if (($start === null || $start === '') && ($end === null || $end === '')) {
            $m = Carbon::parse($today)->startOfMonth()->subMonth();

            return [$m->toDateString(), $m->copy()->endOfMonth()->toDateString(), false, null];
        }
        if (! $ok($start) || ! $ok($end)) {
            return [null, null, false, __('oversight.err_dates')];
        }
        if ($end < $start) {
            return [null, null, false, __('oversight.err_order')];
        }
        if ($start > $today) {
            return [null, null, false, __('oversight.err_future')];
        }
        if ($start < '2000-01-01') {
            return [null, null, false, __('oversight.err_dates')];
        }
        if (Carbon::parse($start)->diffInDays(Carbon::parse($end)) + 1 > self::MAX_DAYS) {
            return [null, null, false, __('oversight.err_long', ['n' => self::MAX_DAYS])];
        }
        $soFar = $end >= $today;

        return [$start, $soFar ? $today : $end, $soFar, null];
    }

    // ------------------------------------------------------------------ accounts (superadmin)

    /** Why this account cannot be created, or null. $in: first_name, last_name, username, email, password. */
    public static function accountRefusal(array $in): ?string
    {
        $first = trim((string) ($in['first_name'] ?? ''));
        if (mb_strlen($first) < 2 || mb_strlen($first) > 100) {
            return __('oversight.err_name');
        }
        $u = trim((string) ($in['username'] ?? ''));
        if (! preg_match('/^[A-Za-z0-9._-]{4,40}$/', $u)) {
            return __('oversight.err_username');
        }
        if (User::where('username', $u)->exists()) {
            return __('oversight.err_username_taken', ['u' => $u]);
        }
        $email = trim((string) ($in['email'] ?? ''));
        if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return __('oversight.err_email');
        }
        $pw = (string) ($in['password'] ?? '');
        if (mb_strlen($pw) < 8 || ! preg_match('/[A-Za-z]/', $pw) || ! preg_match('/\d/', $pw)) {
            return __('oversight.err_password');
        }

        return null;
    }

    /** Creates a health-service account (and, with the first one, the "Health service oversight" business). */
    public static function createAccount(array $in): User
    {
        $owner = ['first_name' => trim($in['first_name']), 'last_name' => trim((string) ($in['last_name'] ?? '')) ?: null, 'username' => trim($in['username']),
            'email' => trim((string) ($in['email'] ?? '')) ?: null, 'password' => $in['password'], 'language' => in_array($in['language'] ?? 'en', ['en', 'fr'], true) ? $in['language'] : 'en'];
        $home = self::homeBusinessId();
        if (! $home) {
            $biz = InnovaSetup::createClientBusiness(['name' => 'Health service oversight', 'currency_id' => InnovaSetup::defaultCurrencyId(),
                'time_zone' => 'Africa/Douala', 'country' => 'Cameroon', 'city' => 'Bamenda'], $owner);
            System::getProperty(self::HOME_KEY) === null ? System::addProperty(self::HOME_KEY, (string) $biz->id) : System::setProperty(self::HOME_KEY, (string) $biz->id);
            System::flushPropertyCache();

            return User::where('username', $owner['username'])->firstOrFail();
        }

        return DB::transaction(function () use ($owner, $home) {
            $user = User::create_user($owner + ['surname' => null]);
            $user->business_id = $home;
            $user->save();
            $role = \Spatie\Permission\Models\Role::firstOrCreate(['name' => 'Overseer#'.$home, 'guard_name' => 'web'], ['business_id' => $home, 'is_default' => 1]);
            $user->assignRole($role->name);

            return $user;
        });
    }

    // ------------------------------------------------------------------ grants (the hospital)

    /** Why this grant cannot be made, or null; on success the grant is made (or renewed). */
    public static function grant(int $bid, string $username, array $scopes, int $by): ?string
    {
        $user = User::where('username', trim($username))->first();
        if (! $user || ! self::isOverseer($user)) {
            return __('oversight.err_not_overseer', ['u' => trim($username)]);
        }
        if ($user->status !== 'active') {
            return __('oversight.err_inactive');
        }
        $row = ['see_activity' => in_array('activity', $scopes, true) ? 1 : 0, 'see_stock' => in_array('stock', $scopes, true) ? 1 : 0,
            'see_money' => in_array('money', $scopes, true) ? 1 : 0, 'granted_by' => $by, 'revoked_by' => null, 'revoked_at' => null, 'updated_at' => now()];
        $g = DB::table('oversight_grants')->where('business_id', $bid)->where('user_id', $user->id)->first();
        $g ? DB::table('oversight_grants')->where('id', $g->id)->update($row)
           : DB::table('oversight_grants')->insert($row + ['business_id' => $bid, 'user_id' => $user->id, 'created_at' => now()]);

        return null;
    }

    public static function revoke(int $bid, int $grant_id, int $by): bool
    {
        return DB::table('oversight_grants')->where('business_id', $bid)->where('id', $grant_id)->whereNull('revoked_at')
            ->update(['revoked_at' => now(), 'revoked_by' => $by, 'updated_at' => now()]) > 0;
    }
}
