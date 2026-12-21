<?php

namespace App\Utils;

use App\Business;
use App\OnlineShop;
use App\ShopOrder;
use App\ShopPayment;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * PosInnova online shop: Mobile Money through the business's OWN Fapshi account (as an E-Ride shop with its
 * own payments). PosInnova never holds the money: the customer pays the business, the order says "paid",
 * and the till rings it up with the shop's Mobile Money method.
 *
 * Fapshi API (https://docs.fapshi.com): POST /initiate-pay -> {link, transId}; GET /payment-status/{transId}
 * -> status CREATED | PENDING | SUCCESSFUL | FAILED | EXPIRED; GET /balance tests the keys. A sandbox key
 * starts with FAK_TEST_. A webhook only wakes us up: the status is always asked from Fapshi itself.
 */
class ShopPay
{
    const MINIMUM = 100;

    public static function environment(OnlineShop $s)
    {
        $key = (string) data_get($s->fapshi, 'api_key', '');

        return str_starts_with($key, 'FAK_TEST_') ? 'sandbox' : 'live';
    }

    public static function base($env)
    {
        return rtrim((string) config($env === 'live' ? 'constants.fapshi_live_url' : 'constants.fapshi_sandbox_url'), '/');
    }

    private static function http(OnlineShop $s)
    {
        return Http::timeout(20)->acceptJson()->asJson()->withHeaders([
            'apiuser' => (string) data_get($s->fapshi, 'api_user', ''),
            'apikey' => (string) data_get($s->fapshi, 'api_key', ''),
        ]);
    }

    /** "Test the keys" on the settings page: reads the balance (changes nothing). */
    public static function test(OnlineShop $s)
    {
        if (empty(data_get($s->fapshi, 'api_user')) || empty(data_get($s->fapshi, 'api_key'))) {
            return ['ok' => false, 'message' => __('shop.fp_no_keys')];
        }
        try {
            $r = self::http($s)->get(self::base(self::environment($s)).'/balance');
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => __('shop.fp_unreachable')];
        }
        if ($r->successful()) {
            $s->forceFill(['fapshi_ok_at' => now()])->save();

            return ['ok' => true, 'message' => __('shop.fp_ok', ['env' => __('shop.fp_env_'.self::environment($s))])];
        }
        $s->forceFill(['fapshi_ok_at' => null])->save();
        $msg = $r->status() === 403 ? __('shop.fp_ip') : __('shop.fp_refused');

        return ['ok' => false, 'message' => $msg];
    }

    /** A payment link is out and not settled yet (the customer may be paying right now). */
    public static function busy(ShopOrder $o)
    {
        return ShopPayment::where('order_id', $o->id)->whereIn('status', ['created', 'pending'])->where('created_at', '>', now()->subMinutes(30))->exists();
    }

    /**
     * The customer taps "Pay by Mobile Money": a Fapshi link for the accepted total (an open one is reused).
     *
     * @return array{ok:bool, link?:string, message?:string}
     */
    public static function start(ShopOrder $o)
    {
        $s = $o->shop;
        $total = (int) round((float) $o->total);
        if (! $s || ! $s->paysOnline() || ! in_array($o->status, ['accepted', 'ready'], true) || $o->pay_status !== 'unpaid' || $total < self::MINIMUM) {
            return ['ok' => false, 'message' => __('shop.pay_not_now')];
        }
        $open = ShopPayment::where('order_id', $o->id)->whereIn('status', ['created', 'pending'])->where('amount', $total)
            ->where('created_at', '>', now()->subHours(2))->whereNotNull('link')->orderByDesc('id')->first();
        if ($open) {
            return ['ok' => true, 'link' => $open->link];
        }
        $env = self::environment($s);
        $ext = 'shop'.$o->id.'-'.Str::lower(Str::random(8));
        $biz = (string) Business::where('id', $o->business_id)->value('name');
        $payload = [
            'amount' => $total,
            'redirectUrl' => $o->link().'?paid=1',
            'externalId' => $ext,
            'userId' => 'shop'.$s->id,
            'message' => Str::limit($biz.' #'.$o->number, 90, ''),
        ];
        try {
            $r = self::http($s)->post(self::base($env).'/initiate-pay', $payload);
        } catch (\Throwable $e) {
            Log::warning('shop pay: Fapshi unreachable', ['order' => $o->id, 'error' => $e->getMessage()]);

            return ['ok' => false, 'message' => __('shop.pay_down')];
        }
        $j = (array) $r->json();
        if (! $r->successful() || empty($j['link']) || empty($j['transId'])) {
            Log::warning('shop pay: Fapshi refused', ['order' => $o->id, 'status' => $r->status(), 'message' => $j['message'] ?? null]);

            return ['ok' => false, 'message' => __('shop.pay_down')];
        }
        ShopPayment::create([
            'order_id' => $o->id, 'shop_id' => $s->id, 'environment' => $env, 'external_id' => $ext, 'trans_id' => (string) $j['transId'],
            'amount' => $total, 'status' => 'created', 'link' => (string) $j['link'], 'raw' => $j,
        ]);

        return ['ok' => true, 'link' => (string) $j['link']];
    }

    /** Ask Fapshi how one attempt stands; a success pays the order. $force skips the 10-second pause. */
    public static function sync(ShopPayment $p, $force = false)
    {
        if (! in_array($p->status, ['created', 'pending'], true) || ! $p->trans_id) {
            return $p->status;
        }
        if (! $force && $p->last_checked_at && $p->last_checked_at->gt(now()->subSeconds(10))) {
            return $p->status;
        }
        $s = OnlineShop::find($p->shop_id);
        if (! $s) {
            return $p->status;
        }
        $p->forceFill(['last_checked_at' => now()])->save();
        try {
            $r = self::http($s)->get(self::base($p->environment).'/payment-status/'.urlencode($p->trans_id));
        } catch (\Throwable $e) {
            return $p->status;
        }
        if (! $r->successful()) {
            return $p->status;
        }
        $j = (array) $r->json();
        $st = strtoupper((string) ($j['status'] ?? ''));
        if ($st === 'SUCCESSFUL') {
            self::paid($p, $j);
        } elseif (in_array($st, ['FAILED', 'EXPIRED'], true)) {
            $p->forceFill(['status' => strtolower($st), 'raw' => $j])->save();
        } elseif ($st === 'PENDING' && $p->status !== 'pending') {
            $p->forceFill(['status' => 'pending'])->save();
        }

        return $p->status;
    }

    /** The money arrived: the order is paid, or (cancelled meanwhile, wrong amount) the shop must look at it. */
    private static function paid(ShopPayment $p, array $j)
    {
        DB::transaction(function () use ($p, $j) {
            $p = ShopPayment::lockForUpdate()->find($p->id);
            if (! in_array($p->status, ['created', 'pending'], true)) {
                return;
            }
            $o = ShopOrder::lockForUpdate()->find($p->order_id);
            $amount = (float) ($j['amount'] ?? $p->amount);
            $medium = Str::limit((string) ($j['medium'] ?? ''), 30, '') ?: null;
            $ok = $o && $amount + 0.5 >= (float) $o->total;
            $p->forceFill(['status' => $ok ? 'successful' : 'mismatched', 'medium' => $medium, 'paid_at' => now(), 'raw' => $j])->save();
            if (! $o) {
                return;
            }
            if ($o->pay_status === 'unpaid' && in_array($o->status, ['accepted', 'ready'], true) && $ok) {
                $o->forceFill(['pay_status' => 'paid', 'paid_amount' => $amount, 'paid_at' => now(), 'paid_medium' => $medium])->save();
            } elseif ($o->pay_status === 'unpaid') {
                // paid after it was cancelled or declined, or not the whole amount: the shop sends it back
                $o->forceFill(['pay_status' => 'refund_due', 'paid_amount' => $amount, 'paid_at' => now(), 'paid_medium' => $medium])->save();
            } elseif ($ok) {
                // paid a second time: the order stays as it is, this payment is marked to send back
                $p->forceFill(['status' => 'mismatched'])->save();
            }
        });
        $p->refresh();
    }

    /** Every open attempt of an order (the customer's page and the staff's page ask). */
    public static function syncOrder(ShopOrder $o, $force = false)
    {
        foreach (ShopPayment::where('order_id', $o->id)->whereIn('status', ['created', 'pending'])->get() as $p) {
            self::sync($p, $force);
        }
        $o->refresh();
    }

    /** Fapshi's webhook for one shop: only a wake-up; the status is asked from Fapshi. */
    public static function webhook($code, array $payload)
    {
        $s = OnlineShop::where('fapshi_code', (string) $code)->first();
        $trans = (string) ($payload['transId'] ?? '');
        if (! $s || $trans === '') {
            return false;
        }
        $p = ShopPayment::where('shop_id', $s->id)->where('trans_id', $trans)->first();
        if (! $p) {
            return false;
        }
        self::sync($p, true);

        return true;
    }
}
