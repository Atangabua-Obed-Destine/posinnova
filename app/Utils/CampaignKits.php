<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\Campaign;
use App\CampaignKit;
use App\Transaction;
use App\TransactionSellLine;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use App\Variation;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: the test kits and other goods taken to a campaign: how many, which batch, what came back, what was
 * lost, and what nobody can explain. Given by a partner (only counted here), or taken out of the hospital's stock: then
 * they leave the stock as an issue, and what comes back makes that issue smaller.
 */
class CampaignKits
{
    /** What a line may serve: the tests of the campaign; with three HIV tests, each has its own kit. */
    public static function serves(Campaign $c): array
    {
        $out = [];
        foreach ($c->tests as $t) {
            if ($t['k'] === 'hiv' && ($t['steps'] ?? 1) === 3) {
                $out += ['hiv' => __('campaign.kit_hiv1'), 'hiv2' => __('campaign.kit_hiv2'), 'hiv3' => __('campaign.kit_hiv3')];
            } elseif (! in_array($t['kind'], ['bp', 'bmi', 'muac', 'look'], true)) {
                $out[$t['k']] = Campaigns::testName($t);
            }
        }

        return $out;
    }

    public static function mayStock($u = null): bool
    {
        return WardStock::mayIssue($u);
    }

    /** How many tests of each kind were done; HIV only when $hiv. */
    public static function done(Campaign $c, bool $hiv): array
    {
        $out = [];
        foreach (array_keys(self::serves($c)) as $k) {
            if (str_starts_with($k, 'hiv')) {
                $out[$k] = $hiv ? Campaigns::hivOf($c)->whereNotNull(['hiv' => 't1', 'hiv2' => 't2', 'hiv3' => 't3'][$k])->count() : null;
            } else {
                $out[$k] = $c->people()->whereNotNull('results')->whereRaw("JSON_CONTAINS_PATH(results, 'one', ?)", ['$.'.$k])->count();
            }
        }

        return $out;
    }

    /** By test: taken, back, lost, used, not explained. */
    public static function balance(Campaign $c, bool $hiv): array
    {
        $done = self::done($c, $hiv);
        $out = [];
        foreach ($c->kits->whereNotNull('test')->groupBy('test') as $k => $l) {
            $x = ['name' => self::serves($c)[$k] ?? $k, 'taken' => $l->sum('taken'), 'back' => $l->sum('back'), 'lost' => $l->sum('lost'), 'used' => $done[$k] ?? null];
            $x['gap'] = $x['used'] === null ? null : round($x['taken'] - $x['back'] - $x['lost'] - $x['used'], 2);
            $out[$k] = $x;
        }

        return $out;
    }

    public static function add(Campaign $c, array $in, $user): CampaignKit
    {
        if ($c->closed_at) {
            throw new Stop(__('campaign.e_closed'));
        }
        $err = $ask = [];
        $from = R::one($in, 'source', ['given', 'stock']) ?: 'given';
        if ($from === 'stock' && ! self::mayStock($user)) {
            throw new Stop(__('campaign.e_stock_right'));
        }
        $test = R::one($in, 'test', array_keys(self::serves($c)));
        $qty = Campaigns::count($in, 'taken', 1, 100000, $err);
        if (! $qty && empty($err['taken'])) {
            $err['taken'] = __('campaign.e_how_many');
        }
        $ends = BloodBank::date($in['expires_on'] ?? null);
        if (! $ends && trim((string) ($in['expires_on'] ?? '')) !== '') {
            $err['expires_on'] = __('reg.e_date');
        }
        $v = $loc = null;
        if ($from === 'stock') {
            $v = Variation::with('product')->find((int) ($in['variation_id'] ?? 0));
            if (! $v || ! $v->product || (int) $v->product->business_id !== (int) $c->business_id) {
                $err['variation_id'] = __('campaign.e_product');
            }
            $loc = BusinessLocation::where('business_id', $c->business_id)->find((int) ($in['location_id'] ?? 0));
            $mine = $user->permitted_locations($c->business_id);
            if (! $loc || ($mine !== 'all' && ! in_array($loc->id, (array) $mine))) {
                $err['location_id'] = __('campaign.e_place');
            }
            if ($v && $loc && $qty && $v->product->enable_stock && ($have = WardStock::atPharmacy($loc->id, $v->id)) < $qty) {
                $err['taken'] = __('campaign.e_short', ['n' => WardStock::qty(max(0, $have)), 'place' => $loc->name]);
            }
        }
        $name = $from === 'stock' ? ($v && $v->product ? mb_substr(WardStock::name($v), 0, 190) : null) : R::text($in, 'name', 190);
        if ($from === 'given' && ! $name) {
            $err['name'] = __('campaign.e_kit_name');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($ends && $ends->lt($c->ends_on)) {
            $ask[] = __('campaign.a_expired', ['date' => $ends->format('d/m/Y')]);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }
        $row = ['business_id' => $c->business_id, 'campaign_id' => $c->id, 'test' => $test, 'name' => $name, 'batch' => R::text($in, 'batch', 60), 'expires_on' => optional($ends)->toDateString(), 'taken' => $qty, 'created_by' => $user->id];
        if ($from === 'given') {
            return CampaignKit::create($row);
        }

        return self::safely(fn () => StockLinks::begin([['variation_id' => $v->id]]), function () use ($c, $row, $v, $loc, $qty, $user) {
            if ($v->product->enable_stock && ($have = WardStock::atPharmacy($loc->id, $v->id)) < $qty) {   // sold meanwhile
                throw Stop::items(['taken' => __('campaign.e_short', ['n' => WardStock::qty(max(0, $have)), 'place' => $loc->name])]);
            }
            $cost = WardStock::cost($v);
            $t = Transaction::create(['business_id' => $c->business_id, 'location_id' => $loc->id, 'type' => 'department_issue', 'status' => 'final', 'payment_status' => 'paid', 'ref_no' => self::ref($c), 'transaction_date' => now(),
                'total_before_tax' => $cost * $qty, 'final_total' => $cost * $qty, 'tax_amount' => 0, 'discount_amount' => 0, 'discount_type' => 'fixed', 'created_by' => $user->id, 'additional_notes' => __('campaign.issue_note', ['no' => $c->number]), ]);
            $tu = new TransactionUtil();
            $tu->createOrUpdateSellLines($t, [['product_id' => $v->product_id, 'variation_id' => $v->id, 'quantity' => $qty, 'unit_price' => $cost, 'unit_price_inc_tax' => $cost, 'item_tax' => 0, 'line_total_tax' => 0, 'tax_id' => null]], $loc->id, false, null, [], false);
            if ($v->product->enable_stock) {
                (new ProductUtil())->decreaseProductQuantity($v->product_id, $v->id, $loc->id, $qty);
            }
            $biz = Business::find($c->business_id);
            $tu->mapPurchaseSell(['id' => $c->business_id, 'accounting_method' => $biz->accounting_method, 'location_id' => $loc->id, 'pos_settings' => $biz->pos_settings], $t->sell_lines()->get(), 'purchase');

            return CampaignKit::create($row + ['variation_id' => $v->id, 'location_id' => $loc->id, 'transaction_id' => $t->id, 'unit_cost' => $cost]);
        });
    }

    /** CAM-2026/0001-K2 */
    protected static function ref(Campaign $c): string
    {
        $n = CampaignKit::where('campaign_id', $c->id)->count();
        do {
            $r = $c->number.'-K'.(++$n);
        } while (Transaction::where('business_id', $c->business_id)->where('ref_no', $r)->exists());

        return $r;
    }

    /** What came back and what was lost, after the campaign. Whatever comes back to the stock is there again. */
    public static function settle(CampaignKit $k, Campaign $c, array $in, $user): void
    {
        if ($c->closed_at) {
            throw new Stop(__('campaign.e_closed'));
        }
        $err = [];
        $back = Campaigns::count($in, 'back', 0, 100000, $err) ?: 0;
        $lost = Campaigns::count($in, 'lost', 0, 100000, $err) ?: 0;
        if (! $err && $back + $lost > $k->taken) {
            $err['back'] = __('campaign.e_more_back', ['n' => WardStock::qty($k->taken)]);
        }
        if ($k->transaction_id && $back != $k->back && ! self::mayStock($user)) {
            throw new Stop(__('campaign.e_stock_right'));
        }
        if ($k->transaction_id && $back < $k->back && ! $err) {
            $err['back'] = __('campaign.e_back_less');   // it is in the stock already, perhaps sold
        }
        if ($err) {
            throw Stop::items($err);
        }
        self::moveBack($k, $back - $k->back, ['back' => $back, 'lost' => $lost]);
    }

    public static function remove(CampaignKit $k, Campaign $c, array $in, $user): void
    {
        if ($c->closed_at) {
            throw new Stop(__('campaign.e_closed'));
        }
        if ($k->transaction_id && ! self::mayStock($user)) {
            throw new Stop(__('campaign.e_stock_right'));
        }
        if (empty($in['sure'])) {
            throw Stop::ask([__($k->transaction_id ? 'campaign.a_kit_stock' : 'campaign.a_kit', ['name' => $k->name])]);
        }
        self::moveBack($k, $k->taken - $k->back, null);
    }

    /** $n goes back into the stock it was taken from: the issue becomes that much smaller. $then: the line, or null to delete it. */
    protected static function moveBack(CampaignKit $k, float $n, ?array $then): void
    {
        if (! $k->transaction_id || $n <= 0) {
            $then ? $k->update($then) : $k->delete();

            return;
        }
        self::safely(fn () => StockLinks::begin([['variation_id' => $k->variation_id]], [$k->transaction_id]), function () use ($k, $n, $then) {
            $line = TransactionSellLine::where('transaction_id', $k->transaction_id)->where('variation_id', $k->variation_id)->lockForUpdate()->first();
            $v = Variation::with('product')->find($k->variation_id);
            if (! $line || ! $v || $line->quantity + 0.001 < $n) {
                throw new Stop(__('messages.something_went_wrong'));
            }
            StockLinks::giveBack($line->id, $n);
            if ($v->product->enable_stock) {
                (new ProductUtil())->updateProductQuantity($k->location_id, $v->product_id, $v->id, $n, 0, null, false);
            }
            $left = round($line->quantity - $n, 4);
            $t = Transaction::find($k->transaction_id);
            if ($left < 0.001) {
                $line->delete();
                $t->delete();
                $then && $then += ['transaction_id' => null];
            } else {
                $line->update(['quantity' => $left]);
                $t->update(['total_before_tax' => $left * (float) $k->unit_cost, 'final_total' => $left * (float) $k->unit_cost]);
            }
            $then ? $k->update($then) : $k->delete();
        });
    }

    /** One transaction, undone when anything goes wrong. */
    protected static function safely(callable $begin, callable $do)
    {
        $begin();
        try {
            $r = $do();
            DB::commit();

            return $r;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }

    /** Taken along and worth money: for the report. */
    public static function value(Campaign $c): float
    {
        return round($c->kits->whereNotNull('unit_cost')->sum(fn ($k) => ($k->taken - $k->back) * $k->unit_cost), 2);
    }

    /** Is this issue one of a campaign? (the list of issues must not delete it: the kits would come back twice) */
    public static function owns($transaction_id): bool
    {
        return Campaigns::ready() && CampaignKit::where('transaction_id', $transaction_id)->exists();
    }
}
