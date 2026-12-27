<?php

namespace App\Utils;

use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

/**
 * PosInnova: ready-made roles for a shop (branch manager, salesperson, storekeeper, delivery person, accountant) and for
 * a hotel with its bar, gym and pressing (hotel manager, receptionist, housekeeper, waiter, pressing, gym).
 * The role form has more than 120 boxes; an owner who guessed them wrong saw staff meet a "403" page in the middle
 * of a sale. Each one is a normal role once added (User Management > Roles): it can be edited or deleted.
 * WHICH BRANCHES a person works in is never in the role: it is ticked on the person (Users).
 */
class ReadyRoles
{
    const KEYS = ['manager', 'seller', 'storekeeper', 'delivery', 'accountant', 'hotel_manager', 'reception', 'housekeeper', 'waiter', 'pressing', 'gym', 'halls'];

    /** These are for the businesses that work with this module only. */
    const NEEDS = ['hotel_manager' => 'hotel', 'reception' => 'hotel', 'housekeeper' => 'hotel', 'waiter' => 'tables', 'pressing' => 'pressing', 'gym' => 'gym', 'halls' => 'halls'];

    const ICONS = ['hotel_manager' => 'fa-hotel', 'reception' => 'fa-concierge-bell', 'housekeeper' => 'fa-broom', 'waiter' => 'fa-utensils', 'pressing' => 'fa-tshirt', 'gym' => 'fa-dumbbell', 'halls' => 'fa-glass-cheers',
        'manager' => 'fa-user-tie', 'seller' => 'fa-tags', 'storekeeper' => 'fa-boxes', 'delivery' => 'fa-truck', 'accountant' => 'fa-calculator'];

    /** The kinds of business that start with these roles (the others can add them from the Roles page). */
    const SHOPS = ['shop', 'furniture', 'supermarket', 'pharmacy'];

    /** What a new business of each kind gets at once. */
    const AT_SIGN_UP = [
        'furniture' => ['manager', 'seller', 'storekeeper', 'delivery'],
        'shop' => ['manager', 'seller', 'storekeeper'],
        'supermarket' => ['manager', 'storekeeper'],
        'pharmacy' => ['manager', 'storekeeper'],
        'warehouse' => ['storekeeper', 'accountant'],
        'hotel' => ['hotel_manager', 'reception', 'housekeeper'],
    ];

    private const SELL = [
        'customer.view', 'customer.create', 'customer.update', 'customer_irrespective_of_sell', 'product.view', 'access_default_selling_price',
        'sell.view', 'sell.create', 'print_invoice', 'direct_sell.access', 'sell.payments',
        'so.create', 'so.update', 'draft.update', 'quotation.update', 'view_cash_register', 'close_cash_register',
    ];

    /** The permissions of one ready-made role. */
    public static function permissions(string $key): array
    {
        switch ($key) {
            case 'seller':
                return array_merge(self::SELL, ['view_own_sell_only', 'so.view_own', 'draft.view_own', 'quotation.view_own', 'access_own_shipping']);
            case 'manager':
                return array_merge(self::SELL, [
                    'dashboard.data', 'direct_sell.view', 'sell.update', 'direct_sell.update', 'edit_sell_payment', 'edit_pos_payment',
                    'edit_product_price_from_pos_screen', 'edit_product_discount_from_pos_screen', 'edit_product_price_from_sale_screen', 'edit_product_discount_from_sale_screen',
                    'discount.access', 'access_sell_return', 'so.view_all', 'draft.view_all', 'quotation.view_all', 'draft.delete', 'quotation.delete', 'access_shipping',
                    'supplier.view', 'supplier.create', 'supplier.update', 'product.create', 'product.update', 'product.opening_stock', 'view_purchase_price',
                    'purchase.view', 'purchase.create', 'purchase.update', 'purchase.payments', 'purchase.update_status',
                    'purchase_requisition.view_all', 'purchase_requisition.create', 'purchase_order.view_all', 'purchase_order.create', 'purchase_order.update',
                    'stock_adjustment.view', 'stock_adjustment.create', 'stock_transfer.view', 'stock_transfer.create', 'stock_transfer.update',
                    'inventory_count.view', 'inventory_count.create', 'category.view', 'category.create', 'brand.view', 'brand.create', 'unit.view',
                    'expense.add', 'expense.edit', 'all_expense.access', 'shop.orders',
                    'stock_report.view', 'register_report.view', 'sales_representative.view', 'purchase_n_sell_report.view', 'trending_product_report.view',
                    'contacts_report.view', 'expense_report.view', 'view_export_buttons',
                ]);
            case 'storekeeper':
                return [
                    'product.view', 'product.create', 'product.update', 'product.opening_stock', 'view_purchase_price', 'supplier.view', 'supplier.create',
                    'purchase.view', 'purchase.create', 'purchase.update', 'purchase.update_status', 'purchase_requisition.view_all', 'purchase_requisition.create',
                    'purchase_order.view_all', 'purchase_order.create', 'stock_adjustment.view', 'stock_adjustment.create',
                    'stock_transfer.view', 'stock_transfer.create', 'stock_transfer.update', 'inventory_count.view', 'inventory_count.create',
                    'category.view', 'category.create', 'brand.view', 'brand.create', 'unit.view', 'access_shipping', 'stock_report.view',
                ];
            case 'waiter': // orders and bills at the bar or restaurant; bills already closed stay with the manager
                return ['sell.create', 'sell.view', 'view_own_sell_only', 'sell.payments', 'print_invoice', 'product.view', 'access_default_selling_price', 'customer.view', 'customer.create',
                    'customer_irrespective_of_sell', 'view_cash_register', 'close_cash_register', 'access_tables'];
            case 'housekeeper':
                return ['hotel.housekeeping'];
            case 'pressing':
                return ['pressing.view', 'pressing.counter', 'pressing.workshop', 'customer.view', 'customer.create', 'view_cash_register', 'close_cash_register'];
            case 'gym':
                return ['gym.door', 'gym.members', 'customer.view', 'customer.create', 'view_cash_register', 'close_cash_register'];
            case 'halls':
                return ['halls.view', 'halls.book', 'customer.view', 'customer.create', 'view_cash_register', 'close_cash_register'];
            case 'reception':
                return array_values(array_unique(array_merge(self::permissions('waiter'), self::permissions('pressing'), self::permissions('gym'), self::permissions('halls'),
                    ['hotel.view', 'hotel.reservations', 'hotel.front_desk', 'hotel.housekeeping', 'customer.update'])));
            case 'hotel_manager':
                return array_values(array_unique(array_merge(self::permissions('manager'), self::permissions('reception'),
                    ['hotel.manager', 'hotel.night_audit', 'hotel.reports', 'hotel.setup', 'pressing.reports', 'pressing.setup', 'gym.setup', 'halls.manage', 'halls.setup'])));
            case 'delivery':
                return ['access_own_shipping'];
            case 'accountant':
                return array_merge([
                    'dashboard.data', 'customer.view', 'customer_irrespective_of_sell', 'supplier.view', 'product.view', 'view_purchase_price',
                    'sell.view', 'direct_sell.view', 'purchase.view', 'print_invoice', 'sell.payments', 'purchase.payments',
                    'expense.add', 'expense.edit', 'all_expense.access', 'account.access', 'view_cash_register',
                    'purchase_n_sell_report.view', 'tax_report.view', 'contacts_report.view', 'expense_report.view', 'profit_loss_report.view', 'stock_report.view',
                    'view_product_stock_value', 'register_report.view', 'sales_representative.view', 'trending_product_report.view', 'view_export_buttons',
                ], array_values(array_filter(\App\Ledger\Permissions::all(), fn ($p) => ! preg_match('/-(delete|approve|reopen)$/', $p))));
        }

        return [];
    }

    /** The role's name in the reader's language. */
    public static function name(string $key, $lang = null): string
    {
        return (string) __('shopkit.role_'.$key, [], $lang);
    }

    /** The ones that make sense for this business: no receptionist in a shop. */
    public static function keysFor($business_id): array
    {
        $raw = \App\Business::where('id', $business_id)->value('enabled_modules');
        $mods = is_array($raw) ? $raw : (array) json_decode((string) $raw, true);
        if (Warehouse::is($business_id)) {
            return ['storekeeper', 'delivery', 'accountant']; // nobody sells in a warehouse
        }

        return array_values(array_filter(self::KEYS, fn ($k) => ! isset(self::NEEDS[$k]) || in_array(self::NEEDS[$k], $mods, true)));
    }

    /** The ones this business does not have yet (by name, in English or French). */
    public static function missing($business_id): array
    {
        $have = Role::where('business_id', $business_id)->pluck('name')->map(fn ($n) => mb_strtolower(explode('#', $n)[0]))->all();

        return array_values(array_filter(self::keysFor($business_id), fn ($k) => ! in_array(mb_strtolower(self::name($k, 'en')), $have, true) && ! in_array(mb_strtolower(self::name($k, 'fr')), $have, true)));
    }

    /** Adds one. Returns the role (the existing one when the name is taken). */
    public static function add($business_id, string $key, $lang = null): Role
    {
        $name = self::name($key, $lang).'#'.$business_id;
        $role = Role::where('business_id', $business_id)->where('name', $name)->first();
        if ($role) {
            return $role;
        }
        $permissions = self::permissions($key);
        $have = Permission::whereIn('name', $permissions)->pluck('name')->all();
        foreach (array_diff($permissions, $have) as $p) {
            Permission::create(['name' => $p, 'guard_name' => 'web']);
        }
        $role = Role::create(['name' => $name, 'business_id' => $business_id, 'guard_name' => 'web', 'is_service_staff' => 0]);
        $role->syncPermissions($permissions);

        return $role;
    }
}
