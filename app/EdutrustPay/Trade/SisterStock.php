<?php

namespace App\EdutrustPay\Trade;

use App\EdutrustPay\Models\SisterMove;
use App\Utils\Warehouse;
use Illuminate\Support\Facades\DB;

/**
 * What the owner's other shops hold, as last heard: for the till, "Find a product" and the assistant. Quantities only, never a
 * cost; and only when the product with the same code has the same name there (codes given separately can clash).
 */
class SisterStock
{
    /** @return array<int, list<array{name: string, qty: float}>> by variation id, the fullest shop first; $zero: also the shops that have none */
    public static function of(int $bid, array $variation_ids, bool $zero = false): array
    {
        $sisters = Moves::sisters($bid);
        if (! $sisters || ! $variation_ids) {
            return [];
        }
        $mine = Moves::products($bid)->whereIn('v.id', array_map('intval', $variation_ids))->get();
        $there = DB::table('sister_stock')->where('business_id', $bid)->whereIn('sku', $mine->pluck('sub_sku')->filter()->values())->when(! $zero, fn ($q) => $q->where('qty', '>', 0))
            ->orderByDesc('qty')->get()->groupBy(fn ($r) => strtolower($r->sku));
        $out = [];
        foreach ($mine as $p) {
            foreach ($there[strtolower((string) $p->sub_sku)] ?? [] as $r) {
                if (isset($sisters[$r->ref]) && Moves::sameName($r->name, TradeFigures::name($p))) {
                    $out[(int) $p->id][] = ['name' => $sisters[$r->ref]['name'], 'qty' => (float) $r->qty];
                }
            }
        }

        return $out;
    }

    /** The other shops as the assistant is told of them: names, how fresh their stock is, goods on the way, what is worth moving. */
    public static function facts(int $bid): ?array
    {
        $sisters = Moves::sisters($bid);
        if (! $sisters) {
            return null;
        }
        $moves = SisterMove::where('business_id', $bid)->whereIn('state', ['asked', 'sent'])->orderByDesc('id')->limit(12)->get();
        $say = fn ($m) => ['shop' => $m->sister_name, 'what' => $m->summary(6), 'since' => optional($m->lastAt())->format('Y-m-d H:i')];

        return [
            'note' => (Warehouse::is($bid) ? 'This business is a warehouse: it buys and sends goods to the shops, it never sells. ' : '').'Each shop has its own stock and its own system. Goods move between them on the page "'.__('shopmoves.menu').'". This shop cannot see the sales or the money of the others.',
            'shops' => array_values(array_map(fn ($s) => ['name' => $s['name'], 'is' => $s['role'] ?? 'shop', 'stock_as_of' => $s['as_of']], $sisters)),
            'coming_to_us' => $moves->where('direction', 'in')->where('state', 'sent')->map($say)->values()->all(),
            'we_asked_for' => $moves->where('direction', 'in')->where('state', 'asked')->map($say)->values()->all(),
            'they_ask_us_for' => $moves->where('direction', 'out')->where('state', 'asked')->map($say)->values()->all(),
            'we_sent_not_arrived' => $moves->where('direction', 'out')->where('state', 'sent')->map($say)->values()->all(),
            'worth_doing' => array_map(fn ($a) => self::words($a), Advice::for($bid)),
        ];
    }

    /** An advice in a sentence, with what to do about it. */
    public static function words(array $a): string
    {
        // in a warehouse: what a shop needs (App\Utils\Warehouse::needs)
        return __('shopmoves.adv_'.$a['kind'], ['item' => $a['item'], 'n' => $a['sold_30'], 'left' => $a['left'], 'days' => $a['days'], 'shop' => $a['shop'], 'have' => $a['have']]);
    }
}
