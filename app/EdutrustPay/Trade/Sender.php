<?php

namespace App\EdutrustPay\Trade;

use App\EdutrustPay\DailyFigures;
use App\EdutrustPay\HealthFigures;
use App\EdutrustPay\Models\Outbox;
use App\EdutrustPay\Models\Setting;
use App\EdutrustPay\OutboxService;
use App\EdutrustPay\Settings;
use App\Utils\Warehouse;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * One shop among several of the same owner, each on its own install: what it tells the group console during the day
 * (contract 1.11), and what it hears back about its sister shops.
 *
 *  - Nothing is sent before the console says it follows shops: a question first (GET moves). A diocese's console, or an
 *    older one, says no, and the question is put again the next day.
 *  - The last days and the position go when they changed (a new sale within two minutes), and at least once an hour; the stock list when it changed, and at
 *    least once a day. Each night the last 31 days go again (a sale corrected later), and each week the months before are
 *    looked at again: a month goes when its figures are no longer the ones that were sent.
 *  - Without Internet the documents wait in the outbox; each new one takes the place of the one waiting, so nothing piles up.
 *  - Hospitals and pharmacies have their own reports (health facilities): never this.
 */
class Sender
{
    public const KINDS = ['trade', 'stock', 'move'];

    /** Months the console can compare with: this month and the same one a year before. */
    private const MONTHS = 14;

    public function __construct(private OutboxService $outbox, private Moves $moves)
    {
    }

    /** Shops connected to a console, switched on. @return int[] */
    public static function shops(): array
    {
        return array_values(array_filter(Settings::reportingBusinesses(), fn ($b) => self::isShop($b)));
    }

    public static function isShop(int $bid): bool
    {
        return HealthFigures::type($bid) === null;
    }

    /** Was anything sold, paid, bought or moved here since the last look? (by the newest numbers only: a quick question) */
    public static function news(int $bid): bool
    {
        $was = Cache::get('edutrustpay_news_'.$bid);
        $tx = (int) DB::table('transactions')->where('business_id', $bid)->max('id');
        $pay = (int) DB::table('transaction_payments')->max('id');
        Cache::put('edutrustpay_news_'.$bid, [$tx, $pay], now()->addDay());

        return ! is_array($was) || $was[0] !== $tx || ($pay > $was[1] && DB::table('transaction_payments')->where('id', '>', $was[1])->where('business_id', $bid)->exists());
    }

    /** Everything due for this shop. @return array<string, mixed> what was done, for the command's lines */
    public function run(int $bid, bool $force = false, bool $figures = true): array
    {
        $set = Setting::forBusiness($bid);
        if (! $set->exists || ! Settings::isReporting($bid) || ! self::isShop($bid)) {
            return ['state' => 'off'];
        }
        // a console without a shops side is asked once a day
        if (! $force && $set->group_state === 'unsupported' && $set->group_checked_at && $set->group_checked_at->gt(now()->subHours(20))) {
            return ['state' => 'unsupported'];
        }
        $done = ['state' => $this->listen($bid)];
        if ($done['state'] === 'unsupported') {
            return $done;
        }
        // figures are prepared even when nobody answers: they wait in the outbox (only for a console known to follow shops)
        if ($done['state'] === null) {
            return ['state' => 'no answer yet'];
        }
        if ($figures || $force) {
            $done += $this->figures($bid, $force);
        }
        $done['sent'] = $this->outbox->flush($bid, self::KINDS);

        return $done;
    }

    /** What the console has for this shop: moves first, then the sister shops' stock. @return string|null the state of the connection */
    public function listen(int $bid, int $timeout = 20): ?string
    {
        $set = Setting::forBusiness($bid);
        [$code, $body] = Console::get($bid, '/api/v1/moves', $timeout);
        if ($code === 200) {
            // the Internet is back: what was waiting for its next try goes now
            Outbox::where('business_id', $bid)->whereIn('kind', self::KINDS)->where('status', Outbox::PENDING)->whereNotNull('next_attempt_at')->update(['next_attempt_at' => null]);
            Console::ask($bid);
            $this->moves->hear($bid, (array) ($body['moves'] ?? []));
            [$c2, $b2] = Console::get($bid, '/api/v1/sister-stock', $timeout);
            if ($c2 === 200) {
                $this->sisters($bid, (array) ($b2['branches'] ?? []));
                $set->forceFill(['group_state' => 'on', 'group_checked_at' => now()])->save();
            } elseif ($c2 >= 400 && $c2 < 500 && $c2 !== 429) {
                $this->sisters($bid, []);
                $set->forceFill(['group_state' => 'trade_only', 'group_checked_at' => now()])->save();
            }
        } elseif (in_array($code, [403, 404], true) && ! in_array($body['error'] ?? $body['code'] ?? null, ['institution_inactive', 'institution_mismatch'], true)) {
            $this->sisters($bid, []);
            Outbox::where('business_id', $bid)->whereIn('kind', self::KINDS)->where('status', Outbox::PENDING)->delete();
            $set->forceFill(['group_state' => 'unsupported', 'group_checked_at' => now()])->save();
        }

        return $set->fresh()->group_state;
    }

    /** The sister shops' stock as last heard: quantities only, kept here so the till can say it without Internet. */
    private function sisters(int $bid, array $branches): void
    {
        $me = strtolower((string) Setting::forBusiness($bid)->institution_ref);
        $list = [];
        $rows = [];
        foreach (array_slice($branches, 0, 60) as $b) {
            $ref = strtolower(trim((string) ($b['ref'] ?? '')));
            if ($ref === '' || $ref === $me || strlen($ref) > 64 || isset($list[$ref])) {
                continue;
            }
            $role = ($b['role'] ?? null) === Warehouse::TYPE ? ['role' => Warehouse::TYPE] : [];
            $n = fn ($v) => is_numeric($v) ? round((float) $v, 4) : null;
            $list[$ref] = $role + ['ref' => $ref, 'name' => mb_substr(trim((string) ($b['name'] ?? '')), 0, 150) ?: $ref, 'as_of' => is_string($b['as_of'] ?? null) ? substr($b['as_of'], 0, 32) : null];
            foreach ((array) ($b['items'] ?? []) as $i) {
                $sku = (string) ($i['sku'] ?? '');
                if (preg_match(Doc::SKU, $sku) && is_numeric($i['qty'] ?? null)) {
                    $rows[$ref.'|'.strtolower($sku)] = ['business_id' => $bid, 'ref' => $ref, 'sku' => $sku, 'name' => mb_substr((string) ($i['name'] ?? ''), 0, 191), 'qty' => round((float) $i['qty'], 4),
                        'sold_30' => $n($i['sold_30'] ?? null), 'sold_90' => $n($i['sold_90'] ?? null), 'on_order' => $n($i['on_order'] ?? null)]; // told to a warehouse only
                }
            }
        }
        DB::transaction(function () use ($bid, $list, $rows) {
            DB::table('sister_stock')->where('business_id', $bid)->delete();
            foreach (array_chunk(array_values($rows), 500) as $c) {
                DB::table('sister_stock')->insert($c);
            }
            Setting::where('business_id', $bid)->update(['sisters' => json_encode(array_values($list), JSON_UNESCAPED_UNICODE)]);
        });
    }

    /** The figures that are due, put in the outbox. */
    public function figures(int $bid, bool $force = false): array
    {
        $set = Setting::forBusiness($bid);
        $f = new TradeFigures($bid);
        $now = TradeFigures::now($bid);
        $today = $now->toDateString();
        $done = [];

        // 1. the last days: since the last time the console took them, always with two days before today
        $night = $now->hour >= 2 && (string) $set->trade_full_on !== $today;
        $from = $now->copy()->subDays(2);
        if ($set->trade_sent_at && $set->trade_sent_at->lt($from)) {
            $from = $set->trade_sent_at->copy()->subDay();
        }
        if ($force || $night || ! $set->trade_sent_at || $from->lt($now->copy()->subDays(30))) {
            $from = $now->copy()->subDays(30);
        }
        $first = $this->firstDay($bid);
        $days = $f->days(max($from->toDateString(), $first), $today);
        $pos = $f->position();
        $hash = sha1(json_encode([$days, array_diff_key($pos, ['as_of' => 1])] + self::role($bid)));
        if ($days && ($force || $night || $hash !== $set->trade_hash || ! $set->trade_sent_at || $set->trade_sent_at->lt(now()->subMinutes(55)))) {
            $this->queueTrade($bid, $days, $pos, 'now');
            $set->forceFill(['trade_hash' => $hash] + ($night ? ['trade_full_on' => $today] : []))->save();
            $done['days'] = count($days);
        }

        // 2. the stock list
        $where = Console::speaks($bid) ? DB::table('business_locations')->where('business_id', $bid)->whereNull('deleted_at')->where('is_active', 1)->orderBy('id')->get(['id', 'name', 'city'])
            ->map(fn ($l) => ['id' => (string) $l->id, 'name' => mb_substr(trim((string) $l->name), 0, 200) ?: (string) $l->id, 'city' => trim((string) $l->city) !== '' ? mb_substr(trim((string) $l->city), 0, 100) : null])->all() : [];
        [$items, $skipped] = $f->stock(5000, array_map('intval', array_column($where, 'id')));
        $hash = sha1(json_encode([$items, $skipped] + self::role($bid) + ['places' => $where, 'taken' => $f->taken]));
        if ($force || $hash !== $set->stock_hash || ! $set->stock_sent_at || $set->stock_sent_at->lt(now()->subHours(20))) {
            $this->outbox->enqueue($bid, Doc::head('stock', (string) $set->institution_ref, (bool) $where) + self::role($bid) + ($where ? ['places' => $where] + (count($f->taken) <= 5000 ? ['taken' => $f->taken] : []) : []) + ['items' => $items, 'skipped' => $skipped], 'stock', 'now');
            $set->forceFill(['stock_hash' => $hash])->save();
            $done['items'] = count($items);
        }

        // 3. the months before: the first time, then each week
        if ($force || ! $set->trade_backfilled_on || $set->trade_backfilled_on <= $now->copy()->subDays(7)->toDateString()) {
            $done['months'] = $this->months($bid, $f, $first, $now);
            $set->forceFill(['trade_backfilled_on' => $today])->save();
        }

        return $done;
    }

    /** Whole months, one document each; a month goes only when its figures are not the ones sent last. */
    private function months(int $bid, TradeFigures $f, string $first, Carbon $now): int
    {
        $n = 0;
        $m = $now->copy()->startOfMonth()->subMonths(self::MONTHS - 1);
        for (; $m->format('Y-m') <= $now->format('Y-m'); $m->addMonth()) {
            if ($m->copy()->endOfMonth()->toDateString() < $first) {
                continue;
            }
            $days = $f->days(max($m->toDateString(), $first), $m->copy()->endOfMonth()->toDateString());
            $last = Outbox::where('business_id', $bid)->where('kind', 'trade')->where('period', $m->format('Y-m'))->first();
            if (! $days || ($last && $last->status !== Outbox::FAILED && sha1(json_encode(json_decode($last->payload, true)['days'] ?? null)) === sha1(json_encode(self::sorted($days))))) {
                continue;
            }
            // the month under way goes with "the last days" from its 1st on; older than those, it goes here once
            if ($m->format('Y-m') === $now->format('Y-m') && $last) {
                continue;
            }
            $this->queueTrade($bid, $days, null, $m->format('Y-m'));
            $n++;
        }

        return $n;
    }

    private function queueTrade(int $bid, array $days, ?array $now, string $period): void
    {
        $doc = Doc::head('trade', (string) Setting::forBusiness($bid)->institution_ref, Console::speaks($bid)) + self::role($bid) + [
            'currency' => (string) (DB::table('business as b')->join('currencies as c', 'c.id', '=', 'b.currency_id')->where('b.id', $bid)->value('c.code') ?: 'XAF'),
            'timezone' => DailyFigures::timezone($bid),
            'days' => $days,
        ];
        $this->outbox->enqueue($bid, $doc + ($now ? ['now' => $now] : []), 'trade', $period);
    }

    /** A warehouse says so: it is not a shop that sells nothing. (Nothing is added for a shop: consoles before 1.12 never see the word.) */
    private static function role(int $bid): array
    {
        return Warehouse::is($bid) ? ['role' => Warehouse::TYPE] : [];
    }

    /** The shop's first trading day (nothing before it is sent as "zero sales"). */
    private function firstDay(int $bid): string
    {
        $d = DB::table('transactions')->where('business_id', $bid)->whereIn('type', ['sell', 'purchase', 'expense'])->whereIn('status', ['final', 'received'])->min('transaction_date');

        return $d ? substr((string) $d, 0, 10) : TradeFigures::now($bid)->toDateString();
    }

    /** The order of the keys as the canonical bytes have them, for comparing with what was sent. */
    private static function sorted(array $a): array
    {
        return json_decode(\EdutrustPay\Contract\Canonical::encode($a), true);
    }
}
