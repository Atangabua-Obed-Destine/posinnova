<?php

namespace App\Http\Middleware;

use App\Utils\Warehouse;
use Closure;

/** A warehouse (App\Utils\Warehouse) has no till, no invoice and no order form: said on opening them, not at the end of the sale. */
class WarehouseNeverSells
{
    const PAGES = ['pos', 'pos/create', 'sells', 'sells/create', 'sales-order', 'sales-order/create', 'simple', 'simple/*', 'import-sales', 'import-sales/*'];

    public function handle($request, Closure $next)
    {
        if (! Warehouse::here() || ! $request->is(...self::PAGES) || ($request->isMethod('GET') && $request->is('sells', 'sales-order', 'pos', 'import-sales'))) {
            return $next($request); // the lists stay readable: a shop turned into a warehouse keeps its old sales
        }
        $say = ['success' => 0, 'msg' => __('warehouse.no_sale')];

        return $request->ajax() || $request->expectsJson() ? response()->json($say) : redirect('/home')->with('status', $say);
    }
}
