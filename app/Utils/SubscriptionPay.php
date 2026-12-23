<?php

namespace App\Utils;

use App\Business;
use App\SubscriptionPayment;
use App\System;
use App\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Superadmin\Entities\Package;
use Modules\Superadmin\Entities\Subscription;
use Modules\Superadmin\Http\Controllers\BaseController;

/**
 * PosInnova: a business pays its own subscription by MTN MoMo or Orange Money, into the platform's Fapshi account
 * (Superadmin > Mobile Money). The plan is given only by settle(), only from what Fapshi answers to our own question
 * (never from a webhook's body or the return address), once per payment, and only for the whole amount. The payer's
 * return, the webhook and the every-minute check all end up in sync(). The same rules as E-Ride's FapshiPayments.
 *
 * Money is never lost: two payments give two periods one after the other; money that arrives and cannot be used is
 * kept as a "problem" for the administrator to settle.
 */
class SubscriptionPay
{
    const PROP = 'pi_subpay';

    const KEEP_CHECKING_DAYS = 7;

    const REMIND_DAYS = 10;

    // ------------------------------------------------------------------ settings

    /** {on, api_user, api_key, webhook_secret, fee_percent, fee_fixed, ok_at} */
    public static function settings(): array
    {
        $v = (string) System::getProperty(self::PROP);
        $s = [];
        if ($v !== '') {
            try {
                $s = json_decode(Crypt::decryptString($v), true) ?: [];
            } catch (\Throwable $e) {
                $s = [];
            }
        }

        return $s + ['on' => false, 'api_user' => '', 'api_key' => '', 'webhook_secret' => '', 'fee_percent' => 0, 'fee_fixed' => 0, 'ok_at' => null];
    }

    public static function save(array $s): void
    {
        System::addProperty(self::PROP, Crypt::encryptString(json_encode($s)));
    }

    public static function client(?string $env = null): ?FapshiClient
    {
        $s = self::settings();

        return $s['api_user'] !== '' && $s['api_key'] !== '' ? new FapshiClient($s['api_user'], $s['api_key'], $env) : null;
    }

    public static function installed(): bool
    {
        return (new ModuleUtil())->isSuperadminInstalled() && Schema::hasTable('subscription_payments');
    }

    public static function francs(): bool
    {
        return in_array(strtoupper((string) optional(System::getCurrency())->code), ['XAF', 'FCFA'], true);
    }

    /**
     * May this person pay by Mobile Money? With test keys no real money moves, so only the administrator sees it:
     * a customer can never get a plan with test money.
     */
    public static function ready($user = null): bool
    {
        if (! self::installed()) {
            return false;
        }
        $s = self::settings();
        if (! $s['on'] || ! $s['ok_at'] || $s['api_user'] === '' || $s['api_key'] === '' || ! self::francs()) {
            return false;
        }

        return FapshiClient::environment($s['api_key']) === 'live' || ($user && $user->can('superadmin'));
    }

    /** A new business can choose a plan and pay it at once. */
    public static function sellsOnline($user = null): bool
    {
        return self::ready($user) && self::publicPlans()->where('price', '>', 0)->isNotEmpty();
    }

    public static function publicPlans()
    {
        return Package::listPackages(true)->filter(fn ($p) => ! is_array(json_decode((string) $p->businesses, true)))->values();
    }

    // ------------------------------------------------------------------ words

    public static function money($v): string
    {
        if (self::francs()) {
            return number_format(round((float) $v), 0, '', app()->getLocale() === 'en' ? ',' : ' ').' FCFA';
        }
        $c = System::getCurrency();

        return trim(optional($c)->symbol.' '.number_format((float) $v, 2, optional($c)->decimal_separator ?: '.', optional($c)->thousand_separator ?: ','));
    }

    /** Dates as the business writes them everywhere else. */
    public static function dateFormat(): string
    {
        return session('business.date_format') ?: 'd/m/Y';
    }

    public static function date($v): string
    {
        return $v ? \Carbon::parse($v)->format(self::dateFormat()) : '';
    }

    /** "per month", "for 3 months" */
    public static function period($p): string
    {
        $n = (int) $p->interval_count;

        return $n === 1 ? __('subpay.per_'.$p->interval) : trans_choice('subpay.for_'.$p->interval, $n, ['n' => $n]);
    }

    // ------------------------------------------------------------------ paying

    /** What the payer is asked, in whole francs (rounded up, so the figure shown is never below the fee taken). */
    public static function quote(float $price): array
    {
        $s = self::settings();
        $base = (int) ceil(round($price, 2));
        $fee = (int) (ceil(round($base * max(0, (float) $s['fee_percent']) / 100, 4)) + ceil(max(0, (float) $s['fee_fixed'])));

        return ['price' => $base, 'fee' => $fee, 'amount' => $base + $fee];
    }

    /**
     * "Pay with Mobile Money": a Fapshi link for this plan.
     *
     * @return array{ok:bool, link?:string, payment?:SubscriptionPayment, message?:string}
     */
    public static function start(Package $package, int $business_id, User $user, ?string $code = null): array
    {
        if (! self::ready($user)) {
            return ['ok' => false, 'message' => __('subpay.off')];
        }
        $lock = Cache::lock('subpay'.$business_id, 60);
        if (! $lock->get()) {
            return ['ok' => false, 'message' => __('subpay.busy')];   // tapped twice
        }
        try {
            return self::begin($package, $business_id, $user, $code);
        } finally {
            $lock->release();
        }
    }

    private static function begin(Package $package, int $business_id, User $user, ?string $code): array
    {
        // what is already in flight first: perhaps paid on an earlier link, before anyone told us
        foreach (self::open($business_id) as $p) {
            if (self::sync($p) === 'successful') {
                return ['ok' => true, 'payment' => $p, 'link' => self::pageUrl($p)];
            }
        }
        $offer = SubscriptionOffer::for($package, $business_id, $code, $user->can('superadmin'));
        if (! $offer['ok']) {
            return ['ok' => false, 'message' => $offer['message']];
        }
        if ($code !== null && trim($code) !== '' && ! $offer['code']) {
            return ['ok' => false, 'message' => $offer['coupon']['msg']];   // never charge more than the page showed
        }
        $q = self::quote($offer['price']);
        if ($q['price'] <= 0 || $q['amount'] < FapshiClient::MINIMUM) {
            return ['ok' => false, 'message' => __('subpay.too_small', ['min' => self::money(FapshiClient::MINIMUM)])];
        }
        $client = self::client();
        foreach (self::open($business_id) as $p) {
            $same = $p->package_id == $package->id && $p->amount == $q['amount'] && (string) $p->coupon_code === (string) $offer['code'] && $p->environment === $client->env();
            if ($same && $p->link && $p->created_at->gt(now()->subHours(FapshiClient::LINK_HOURS - 1))) {
                return ['ok' => true, 'payment' => $p, 'link' => $p->link];
            }
            // another plan or another price: the old link must not take money any more
            if (! self::close($p)) {
                return $p->fresh()->status === 'successful'
                    ? ['ok' => true, 'payment' => $p, 'link' => self::pageUrl($p)]
                    : ['ok' => false, 'payment' => $p, 'message' => __('subpay.other_running')];
            }
        }

        $p = SubscriptionPayment::create([
            'business_id' => $business_id, 'package_id' => $package->id, 'user_id' => $user->id, 'environment' => $client->env(),
            'external_id' => 'sub'.$business_id.'-'.Str::lower(Str::random(12)), 'original_price' => $offer['original'], 'price' => $offer['price'],
            'coupon_code' => $offer['code'], 'fee' => $q['fee'], 'amount' => $q['amount'], 'status' => 'created',
        ]);
        $payload = [
            'amount' => $q['amount'], 'externalId' => $p->external_id, 'userId' => 'business'.$business_id, 'redirectUrl' => self::pageUrl($p),
            'message' => Str::limit(config('app.name', 'I-NNOVA POS').' - '.$package->name, 60, ''),
        ];
        try {
            $r = $client->initiate($payload);
            $j = (array) $r->json();
        } catch (\Throwable $e) {
            Log::warning('subscription pay: Fapshi unreachable', ['payment' => $p->id, 'error' => $e->getMessage()]);
            $p->update(['status' => 'failed', 'reason' => 'Fapshi could not be reached.']);

            return ['ok' => false, 'message' => __('subpay.down')];
        }
        if (! $r->successful() || empty($j['link']) || empty($j['transId'])) {
            Log::warning('subscription pay: Fapshi refused', ['payment' => $p->id, 'status' => $r->status(), 'message' => $j['message'] ?? null]);
            $p->update(['status' => 'failed', 'reason' => Str::limit((string) ($j['message'] ?? 'HTTP '.$r->status()), 240, ''), 'raw' => ['initiate' => $j]]);

            return ['ok' => false, 'message' => __('subpay.down')];
        }
        $p->update(['trans_id' => (string) $j['transId'], 'link' => (string) $j['link'], 'raw' => ['initiate' => $j]]);

        return ['ok' => true, 'payment' => $p, 'link' => $p->link];
    }

    public static function pageUrl(SubscriptionPayment $p): string
    {
        return url('subscription/payment/'.$p->external_id);
    }

    public static function open(int $business_id)
    {
        return SubscriptionPayment::where('business_id', $business_id)->whereIn('status', SubscriptionPayment::OPEN)->whereNotNull('trans_id')->orderByDesc('id')->get();
    }

    /** Close an unpaid link. False when Fapshi did not confirm it (perhaps it is being paid this very moment). */
    private static function close(SubscriptionPayment $p): bool
    {
        $client = self::client($p->environment);
        try {
            $r = $client->expire($p->trans_id);
        } catch (\Throwable $e) {
            return false;
        }
        if (! $r->successful() && ! str_contains(strtolower((string) $r->json('message')), 'expired')) {
            $st = self::sync($p);

            return in_array($st, ['failed', 'expired'], true);
        }
        if (self::sync($p) === 'successful') {
            return false;   // paid just before it closed
        }
        SubscriptionPayment::whereKey($p->id)->whereIn('status', SubscriptionPayment::OPEN)->update(['status' => 'expired', 'reason' => 'Replaced by another choice.']);

        return true;
    }

    // ------------------------------------------------------------------ the answer

    /** Ask Fapshi how a payment stands and apply the answer. $pause: not again within so many seconds. */
    public static function sync(SubscriptionPayment $p, int $pause = 0): string
    {
        if (! $p->isOpen() || ! $p->trans_id || ($pause && $p->last_checked_at && $p->last_checked_at->gt(now()->subSeconds($pause)))) {
            return $p->status;
        }
        $client = self::client($p->environment);
        if (! $client) {
            return $p->status;
        }
        $p->forceFill(['last_checked_at' => now()])->save();
        try {
            $r = $client->status($p->trans_id);
        } catch (\Throwable $e) {
            return $p->status;
        }
        if (! $r->successful()) {
            return $p->status;   // "ask again later", never "failed"
        }
        self::settle($p, (array) $r->json());
        $p->refresh();

        return $p->status;
    }

    /** Applied once, whoever asks first: the webhook and the returning payer often arrive together. */
    private static function settle(SubscriptionPayment $payment, array $j): void
    {
        $given = null;
        try {
            DB::transaction(function () use ($payment, $j, &$given) {
                $p = SubscriptionPayment::whereKey($payment->id)->lockForUpdate()->first();
                if (! $p || ! $p->isOpen()) {
                    return;
                }
                $st = strtoupper((string) ($j['status'] ?? ''));
                $p->raw = ['status' => $j] + (array) $p->raw;
                if (! empty($j['medium'])) {
                    $p->medium = Str::limit((string) $j['medium'], 30, '');
                }
                if ($st !== 'SUCCESSFUL') {
                    $dead = $st === 'CREATED' && $p->created_at->lt(now()->subHours(FapshiClient::LINK_HOURS));
                    $p->status = $dead ? 'expired' : (['FAILED' => 'failed', 'EXPIRED' => 'expired', 'CREATED' => 'created'][$st] ?? 'pending');
                    $p->save();

                    return;
                }
                $p->received = (int) ($j['amount'] ?? 0);
                $p->paid_at = now();
                $claimed = (string) ($j['externalId'] ?? '');
                $business = Business::find($p->business_id);
                $package = Package::withTrashed()->find($p->package_id);
                $why = null;
                if ($claimed !== '' && $claimed !== $p->external_id) {
                    $why = 'Fapshi reported another payment ('.$claimed.').';
                } elseif ($p->received < $p->amount) {
                    $why = 'Received '.$p->received.' FCFA of '.$p->amount.' FCFA.';
                } elseif (! $business || ! $package) {
                    $why = 'The business or the plan no longer exists.';
                }
                if ($why) {
                    $p->forceFill(['status' => 'problem', 'reason' => $why])->save();
                    Log::warning('subscription pay: money to look at', ['payment' => $p->id, 'reason' => $why]);

                    return;
                }
                $by = $p->user_id && User::whereKey($p->user_id)->exists() ? $p->user_id : $business->owner_id;
                $given = app(BaseController::class)->_add_subscription($p->coupon_code, $p->price, $p->business_id, $package, 'fapshi', $p->trans_id, $by, false, $p);
                $p->forceFill(['status' => 'successful', 'subscription_id' => $given->id, 'reason' => null])->save();
            });
        } catch (\Throwable $e) {
            // stays open: the next check gives the plan
            Log::error('subscription pay: plan not given yet, will retry', ['payment' => $payment->id, 'error' => $e->getMessage()]);

            return;
        }
        if ($given) {
            app(BaseController::class)->_tell_superadmin($given);
        }
    }

    /** Fapshi's webhook: only a wake-up. */
    public static function webhook(array $payload, ?string $secret): bool
    {
        $expected = (string) self::settings()['webhook_secret'];
        if ($expected !== '' && ! hash_equals($expected, (string) $secret)) {
            Log::warning('subscription pay: webhook with a wrong secret ignored');

            return false;
        }
        $trans = is_scalar($payload['transId'] ?? null) ? trim((string) $payload['transId']) : '';
        $p = $trans === '' ? null : SubscriptionPayment::where('trans_id', $trans)->first();
        if (! $p) {
            return false;
        }
        self::sync($p, 2);

        return true;
    }

    /** Every minute: payments whose notice never came (the payer closed the page after approving). */
    public static function checkOpen(int $limit = 40): array
    {
        if (! self::installed() || ! self::client()) {
            return ['checked' => 0, 'paid' => 0];
        }
        $rows = SubscriptionPayment::whereIn('status', SubscriptionPayment::OPEN)->whereNotNull('trans_id')
            ->where('created_at', '>', now()->subDays(self::KEEP_CHECKING_DAYS))
            ->where(function ($q) {
                // the first hour every minute, later every 15 minutes
                $q->whereNull('last_checked_at')
                    ->orWhere(fn ($w) => $w->where('created_at', '>', now()->subHour())->where('last_checked_at', '<', now()->subSeconds(50)))
                    ->orWhere('last_checked_at', '<', now()->subMinutes(15));
            })->orderBy('last_checked_at')->limit($limit)->get();
        $paid = 0;
        foreach ($rows as $p) {
            $paid += self::sync($p) === 'successful' ? 1 : 0;
        }

        return ['checked' => $rows->count(), 'paid' => $paid];
    }

    // ------------------------------------------------------------------ how the business stands

    /** @return array{active:?Subscription, end:?\Carbon\Carbon, days:?int, ended:bool, starts:\Carbon\Carbon} end: of the last plan already taken */
    public static function standing(int $business_id): array
    {
        $active = Subscription::active_subscription($business_id);
        $last = Subscription::where('business_id', $business_id)->approved()->max('end_date');
        $end = $last ? \Carbon::parse($last)->startOfDay() : null;

        return [
            'active' => $active, 'end' => $end, 'days' => $end ? (int) \Carbon::today()->diffInDays($end, false) : null,
            'ended' => ! $active && $end && $end->lt(\Carbon::today()),
            'starts' => Subscription::end_date($business_id),
        ];
    }

    /** The activity bubble: the owner when the plan ends soon; the administrator when money needs a look. */
    public static function bubbleOn($user, $business_id)
    {
        try {
            if (! $user || ! $business_id || ! self::installed()) {
                return null;
            }
            // only when there is something to say: this runs on every page
            if ($user->can('superadmin')) {
                $n = SubscriptionPayment::where('status', 'problem')->whereNull('handled_at')->count();

                return $n ? ['problems' => $n] : null;
            }
            if (! $user->can('superadmin.access_package_subscriptions') || ! self::ready($user)) {
                return null;
            }
            $st = self::standing((int) $business_id);

            return $st['days'] !== null && $st['days'] <= self::REMIND_DAYS ? ['plan' => $st] : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function bubble(array $src): array
    {
        if (! empty($src['problems'])) {
            $n = $src['problems'];

            return [['key' => 'subprob'.$n, 'kind' => 'subpay_problem', 'group' => 'now', 'id' => 'subprob', 'icon' => 'fa-mobile-alt', 'color' => '#b42318',
                'title' => trans_choice('subpay.bub_problem', $n, ['n' => $n]), 'sub' => __('subpay.bub_problem_s'), 'action' => 'link', 'label' => __('subpay.bub_see'),
                'url' => url('superadmin/mobile-money').'#payments', 'peek' => __('subpay.bub_problem_s')]];
        }
        $st = $src['plan'];
        $urgent = $st['days'] <= 3;
        $title = $st['ended'] ? __('subpay.bub_ended') : ($st['days'] === 0 ? __('subpay.bub_today') : trans_choice('subpay.bub_soon', $st['days'], ['n' => $st['days']]));

        return [['key' => 'plan'.$st['end']->format('ymd').($urgent ? 'u' : ''), 'kind' => 'subpay_renew', 'group' => $urgent ? 'now' : 'remind', 'id' => 'plan', 'icon' => 'fa-calendar-check',
            'color' => $urgent ? '#b42318' : '#b54708', 'title' => $title, 'sub' => __('subpay.bub_soon_s'), 'action' => 'link', 'label' => __('subpay.renew'), 'url' => url('subscription'),
            'peek' => __('subpay.bub_soon_s')]];
    }
}
