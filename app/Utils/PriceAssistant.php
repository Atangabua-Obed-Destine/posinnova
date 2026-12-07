<?php

namespace App\Utils;

use App\Variation;
use App\VariationUnitPrice;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: "Change a price" in the activity bubble: find a product, see each unit's selling price (the single
 * unit and the packs ticked on it) with what it costs and what is earned on it, type the new price(s), check,
 * save. For anyone allowed to edit products; the cost and what is earned only for those who may see purchase
 * prices.
 *
 * Saved as the product form does: the single unit's price is the variation's (price without tax worked out from
 * the product's tax, the margin recomputed); a pack's is its own per-unit price (variation_unit_prices). A pack with
 * no own price follows the single price × its size, and the summary says so. Saved through the models, so the
 * product audit trail (ProductChangeObserver) and Month-end > Selling prices changed show every change. Selling
 * price groups are left as they are.
 *
 * Draft: vid, prices {unit_id: new price inc. tax}.
 */
class PriceAssistant
{
    protected $util;

    public function __construct(Util $util = null)
    {
        $this->util = $util ?: new Util();
    }

    public static function available($user, $business_id)
    {
        try {
            return $user && $business_id && $user->can('product.update');
        } catch (\Throwable $e) {
            return false;
        }
    }

    public function setup($user, $business_id)
    {
        return ['can_cost' => $user->can('view_purchase_price'), 'currency' => session('currency.symbol') ?: 'FCFA'];
    }

    /** Products (services too) by name or code. */
    public function products($user, $business_id, $q)
    {
        $q = trim(mb_substr((string) $q, 0, 120));
        if (mb_strlen($q) < 2) {
            return [];
        }
        $words = array_values(array_filter(preg_split('/\s+/u', mb_strtolower($q)), fn ($w) => mb_strlen($w) >= 2));
        $vids = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $business_id)->where('p.is_inactive', 0)->where('p.type', '!=', 'modifier')->whereNull('v.deleted_at')
            ->where(function ($w) use ($words, $q) {
                $w->where(function ($a) use ($words) {
                    foreach (array_slice($words, 0, 4) as $word) {
                        $a->whereRaw("LOWER(CONCAT(p.name, ' ', COALESCE(v.name, ''))) LIKE ?", ['%' . addcslashes($word, '%_\\') . '%']);
                    }
                })->orWhere('p.sku', $q)->orWhere('v.sub_sku', $q);
            })
            ->orderByRaw('CASE WHEN v.sub_sku = ? OR p.sku = ? THEN 0 WHEN LOWER(p.name) LIKE ? THEN 1 ELSE 2 END', [$q, $q, addcslashes(mb_strtolower($q), '%_\\') . '%'])
            ->orderBy('p.name')->limit(8)->pluck('v.id')->all();

        return array_map(fn ($it) => $this->shape($user, $business_id, $it), (new PurchaseAssistant($this->util))->items($business_id, $vids, 0));
    }

    public function item($user, $business_id, $vid)
    {
        $it = (new PurchaseAssistant($this->util))->items($business_id, [(int) $vid], 0)[0] ?? null;

        return $it ? $this->shape($user, $business_id, $it) : null;
    }

    /** Each unit: its price now, whether it is its own (a pack's) or follows the single price, and its cost. */
    protected function shape($user, $business_id, array $it)
    {
        $own = DB::table('variation_unit_prices')->where('variation_id', $it['vid'])->where('price_inc_tax', '>', 0)->pluck('price_inc_tax', 'unit_id');
        $see = $user->can('view_purchase_price');
        $it['units'] = array_map(fn ($u) => $u + [
            'price' => (float) ($it['prices'][$u['id']] ?? 0), 'own' => $u['size'] == 1 || isset($own[$u['id']]),
            'cost' => $see && $it['cost'] ? round($it['cost'] * $u['size'], 4) : null,
        ], $it['units']);
        unset($it['prices'], $it['stock']);
        if (! $see) {
            $it['cost'] = null;
        }

        return $it;
    }

    protected static function num($v)
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (is_numeric($v)) {
            return (float) $v;
        }
        $s = preg_replace('/[^\d.,\-]/', '', (string) $v);
        if (preg_match('/^-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } elseif (preg_match('/^-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace(['.', ','], ['', '.'], $s);
        } elseif (preg_match('/^-?\d+,\d{1,2}$/', $s)) {
            $s = str_replace(',', '.', $s);
        } else {
            $s = str_replace(',', '', $s);
        }

        return is_numeric($s) ? (float) $s : null;
    }

    public function check($user, $business_id, array $d)
    {
        $errors = [];
        $warnings = [];
        $f = fn ($n) => $this->util->num_f($n);
        $cur = session('currency.symbol') ?: 'FCFA';
        $it = ! empty($d['vid']) ? $this->item($user, $business_id, (int) $d['vid']) : null;
        if (! $it) {
            return ['ok' => false, 'errors' => [['step' => 1, 'msg' => __('pprc.e_product')]], 'warnings' => []];
        }
        $cost = (float) ((new PurchaseAssistant($this->util))->items($business_id, [$it['vid']], 0)[0]['cost'] ?? 0);   // the warnings use it even when not shown
        $changes = [];
        $single = null;
        foreach ($it['units'] as $u) {
            $raw = $d['prices'][$u['id']] ?? ($d['prices'][(string) $u['id']] ?? null);
            if ($raw === null || trim((string) $raw) === '') {
                continue;
            }
            $new = self::num($raw);
            if ($new === null || $new <= 0) {
                $errors[] = ['step' => 2, 'msg' => __('pprc.e_price', ['unit' => $u['name']])];

                continue;
            }
            if (abs($new - $u['price']) < 0.005) {
                continue;   // the same price
            }
            $changes[] = ['unit' => $u, 'from' => $u['price'], 'to' => $new];
            if ($u['size'] == 1) {
                $single = $new;
            }
            $ucost = $cost * $u['size'];
            if ($ucost > 0 && $new < $ucost) {
                $warnings[] = ['step' => 2, 'msg' => __('pprc.w_below_cost', ['unit' => $u['name'], 'price' => $f($new), 'cost' => $f($ucost)])];
            }
            if ($u['price'] > 0 && ($new / $u['price'] > 1.5 || $new / $u['price'] < 0.5)) {
                $warnings[] = ['step' => 2, 'msg' => __('pprc.w_big', ['unit' => $u['name'], 'from' => $f($u['price']), 'to' => $f($new)])];
            }
        }
        if (! $changes && ! $errors) {
            $errors[] = ['step' => 2, 'msg' => __('pprc.e_nothing')];
        }
        // packs with no own price follow the single price
        $follow = [];
        if ($single !== null) {
            foreach ($it['units'] as $u) {
                if ($u['size'] != 1 && ! $u['own'] && ! collect($changes)->contains(fn ($c) => $c['unit']['id'] === $u['id'])) {
                    $follow[] = [$u['name'], $f($u['price']) . ' → ' . $f($single * $u['size']) . ' ' . $cur];
                }
            }
        }
        $rows = array_map(fn ($c) => ['1 ' . $c['unit']['name'], $f($c['from']) . ' → ' . $f($c['to']) . ' ' . $cur], $changes);
        $sections = [['title' => $it['name'], 'step' => 2, 'rows' => $rows]];
        if ($follow) {
            $sections[] = ['title' => __('pprc.sec_follow'), 'step' => 2, 'rows' => $follow];
        }

        return ['ok' => ! $errors, 'errors' => $errors, 'warnings' => $warnings, 'plan' => ['it' => $it, 'changes' => $changes],
            'summary' => $errors ? [] : ['sections' => $sections, 'line' => __('pprc.s_line')]];
    }

    public function create($user, $business_id, array $d)
    {
        $c = $this->check($user, $business_id, $d);
        if (! $c['ok']) {
            unset($c['plan']);

            return $c;
        }
        $p = $c['plan'];
        try {
            DB::transaction(function () use ($p) {
                $v = Variation::with('product.product_tax')->findOrFail($p['it']['vid']);
                $tax = ! empty($v->product->product_tax->amount) ? (float) $v->product->product_tax->amount : 0;
                foreach ($p['changes'] as $ch) {
                    $exc = $this->util->calc_percentage_base($ch['to'], $tax);
                    if ($ch['unit']['size'] == 1) {
                        $v->sell_price_inc_tax = $ch['to'];
                        $v->default_sell_price = $exc;
                        $v->profit_percent = (float) $v->default_purchase_price > 0 ? $this->util->get_percent($v->default_purchase_price, $exc) : $v->profit_percent;
                        $v->save();
                    } else {
                        VariationUnitPrice::updateOrCreate(['variation_id' => $v->id, 'unit_id' => $ch['unit']['id']], ['price_exc_tax' => $exc, 'price_inc_tax' => $ch['to']]);
                    }
                }
            });
        } catch (\Throwable $e) {
            \Log::emergency('Price assistant: ' . $e->getFile() . ':' . $e->getLine() . ' ' . $e->getMessage());

            return ['ok' => false, 'errors' => [['step' => 3, 'msg' => __('messages.something_went_wrong')]], 'warnings' => []];
        }

        return ['ok' => true, 'name' => $p['it']['name'], 'n' => count($p['changes']), 'vid' => $p['it']['vid'],
            'edit' => url('products/' . $p['it']['pid'] . '/edit')];
    }
}
