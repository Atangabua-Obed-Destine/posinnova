<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: the product form saved a per-unit selling price in its visible column only (exc. tax for an exclusive
 * product, inc. tax for an inclusive one) and 0 in the other; the till reads exc. tax and the E-Ride catalogue
 * inc. tax, so one of them ignored the price. Fill the missing column from the product's tax rate; a row with both
 * at 0 overrides nothing (both fall back to base x multiplier) and goes.
 */
return new class extends Migration
{
    public function up()
    {
        $rows = DB::table('variation_unit_prices as u')
            ->join('variations as v', 'v.id', '=', 'u.variation_id')
            ->join('products as p', 'p.id', '=', 'v.product_id')
            ->leftJoin('tax_rates as t', 't.id', '=', 'p.tax')
            ->where(function ($q) {
                $q->where('u.price_exc_tax', 0)->orWhere('u.price_inc_tax', 0);
            })
            ->get(['u.id', 'u.price_exc_tax', 'u.price_inc_tax', 't.amount']);

        foreach ($rows as $r) {
            $exc = (float) $r->price_exc_tax;
            $inc = (float) $r->price_inc_tax;
            $rate = (float) ($r->amount ?? 0);
            if ($exc <= 0 && $inc <= 0) {
                DB::table('variation_unit_prices')->where('id', $r->id)->delete();
            } elseif ($inc <= 0) {
                DB::table('variation_unit_prices')->where('id', $r->id)->update(['price_inc_tax' => round($exc * (1 + $rate / 100), 4)]);
            } elseif ($exc <= 0) {
                DB::table('variation_unit_prices')->where('id', $r->id)->update(['price_exc_tax' => round($inc / (1 + $rate / 100), 4)]);
            }
        }
    }

    public function down()
    {
        // nothing to undo: the filled column is what the other one already said
    }
};
