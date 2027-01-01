<?php

namespace App\Http\Middleware;

use App\Utils\ModuleUtil;
use Closure;
use Menu;
use Modules\CustomDashboard\Entities\CustomDashboard;

class AdminSidebarMenu
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        if ($request->ajax()) {
            return $next($request);
        }

        Menu::create('admin-sidebar-menu', function ($menu) {
            $enabled_modules = !empty(session('business.enabled_modules')) ? session('business.enabled_modules') : [];

            $common_settings = !empty(session('business.common_settings')) ? session('business.common_settings') : [];
            $pos_settings = !empty(session('business.pos_settings')) ? json_decode(session('business.pos_settings'), true) : [];

            $is_admin = auth()->user()->hasRole('Admin#' . session('business.id')) ? true : false;
            //PosInnova: a health-service account sees the hospitals that granted it their statistics (App\Utils\Oversight)
            if (\App\Utils\Oversight::isOverseer(auth()->user())) {
                $menu->url(action([\App\Http\Controllers\OversightController::class, 'index']), __('oversight.title'), ['icon' => \App\Utils\ClinicIcons::svg('building-hospital'), 'active' => request()->is('oversight*')])->order(1);
            }
            //PosInnova: who keeps a guide of specialists (App\Utils\SpecialistGuides)
            if (\App\Utils\SpecialistGuides::kept(auth()->user())->isNotEmpty()) {
                $menu->url(url('specialist-guides'), __('sguide.menu'), ['icon' => \App\Utils\ClinicIcons::svg('stethoscope'), 'active' => request()->is('specialist-guides*')])->order(2);
            }
            //PosInnova: hospital module on = the menu is laid out by hospital area. $ord(normal, hospital)
            //gives an entry its place: 5.1x Front desk, 5.2x Clinical, 5.3x Billing, 5.4x Pharmacy & stock,
            //5.9 and up Administration (everything not moved keeps its usual number, all above 5.9).
            $hosp = in_array('hospital', $enabled_modules);
            $ord = function ($normal, $hospital) use ($hosp) {
                return $hosp ? $hospital : $normal;
            };
            //Home
            //     $menu->url(action([\App\Http\Controllers\HomeController::class, 'index']), __('home.home'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
            //     <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
            //     <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
            //     <path d="M5 12l-2 0l9 -9l9 9l-2 0"></path>
            //     <path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-7"></path>
            //     <path d="M10 12h4v4h-4z"></path>
            //   </svg>', 'active' => request()->segment(1) == 'home'])->order(5);

            
                  
            $menu->url(action([\App\Http\Controllers\HomeController::class, 'index']), __('home.home'), ['icon' => '<svg xmlns="http://www.w3.org/2000/svg" class="tw-size-5 tw-shrink-0" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
            <path stroke="none" d="M0 0h24v24H0z" fill="none"/>
            <path d="M5 12l-2 0l9 -9l9 9l-2 0" />
            <path d="M5 12v7a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-7" />
            <path d="M10 12h4v4h-4z" />
          </svg>', 'active' => request()->segment(1) == 'home'])->order(5);

            // PosInnova: the shop on a telephone, for a Business Lite (App\Utils\PhoneShop)
            if (\App\Utils\PhoneShop::wayBack()) {
                $menu->url(route('simple'), __('simple.menu'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
              <path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M6 5a2 2 0 0 1 2 -2h8a2 2 0 0 1 2 2v14a2 2 0 0 1 -2 2h-8a2 2 0 0 1 -2 -2v-14z"/><path d="M11 4h2"/><path d="M12 17v.01"/>
              </svg>'])->order(4.9);
            }

            // PosInnova: the AI assistant's settings, for the platform's administrators (the superadmin middleware's list)
            if (in_array(strtolower((string) auth()->user()->username), array_map('trim', explode(',', strtolower((string) config('constants.administrator_usernames')))), true)) {
                $menu->url(action([\App\Http\Controllers\AiAssistantController::class, 'settings']), __('ai.menu'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
              <path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M16 18a2 2 0 0 1 2 2a2 2 0 0 1 2 -2a2 2 0 0 1 -2 -2a2 2 0 0 1 -2 2zm0 -12a2 2 0 0 1 2 2a2 2 0 0 1 2 -2a2 2 0 0 1 -2 -2a2 2 0 0 1 -2 2zm-7 12a6 6 0 0 1 6 -6a6 6 0 0 1 -6 -6a6 6 0 0 1 -6 6a6 6 0 0 1 6 6z"/>
              </svg>', 'active' => request()->segment(2) == 'ai-assistant'])->order(2);
                $menu->url(action([\App\Http\Controllers\BusinessDomainController::class, 'index']), __('domains.menu'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
              <path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M3 12a9 9 0 1 0 18 0a9 9 0 0 0 -18 0"/><path d="M3.6 9h16.8"/><path d="M3.6 15h16.8"/><path d="M11.5 3a17 17 0 0 0 0 18"/><path d="M12.5 3a17 17 0 0 1 0 18"/>
              </svg>', 'active' => request()->segment(2) == 'domains'])->order(2);
            }

            //User management dropdown
            if (auth()->user()->can('user.view') || auth()->user()->can('user.create') || auth()->user()->can('roles.view')) {
                $menu->dropdown(
                    __('user.user_management'),
                    function ($sub) {
                        if (auth()->user()->can('user.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ManageUserController::class, 'index']),
                                __('user.users'),
                                ['icon' => '', 'active' => request()->segment(1) == 'users']
                            );
                        }
                        if (auth()->user()->can('roles.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\RoleController::class, 'index']),
                                __('user.roles'),
                                ['icon' => '', 'active' => request()->segment(1) == 'roles']
                            );
                        }
                        if (auth()->user()->can('user.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\SalesCommissionAgentController::class, 'index']),
                                __('lang_v1.sales_commission_agents'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sales-commission-agents']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M9 7m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"></path>
                    <path d="M3 21v-2a4 4 0 0 1 4 -4h4a4 4 0 0 1 4 4v2"></path>
                    <path d="M16 3.13a4 4 0 0 1 0 7.75"></path>
                    <path d="M21 21v-2a4 4 0 0 0 -3 -3.85"></path>
                  </svg>', ]
                )->order(10);
            }

            //Contacts dropdown
            if (auth()->user()->can('supplier.view') || auth()->user()->can('customer.view') || auth()->user()->can('supplier.view_own') || auth()->user()->can('customer.view_own')) {
                $menu->dropdown(
                    __('contact.contacts'),
                    function ($sub) {
                        if (auth()->user()->can('supplier.view') || auth()->user()->can('supplier.view_own')) {
                            $sub->url(
                                action([\App\Http\Controllers\ContactController::class, 'index'], ['type' => 'supplier']),
                                __('report.supplier'),
                                ['icon' => '', 'active' => request()->input('type') == 'supplier']
                            );
                        }
                        if (auth()->user()->can('customer.view') || auth()->user()->can('customer.view_own')) {
                            $sub->url(
                                action([\App\Http\Controllers\ContactController::class, 'index'], ['type' => 'customer']),
                                __('report.customer'),
                                ['icon' => '', 'active' => request()->input('type') == 'customer']
                            );
                            $sub->url(
                                action([\App\Http\Controllers\CustomerGroupController::class, 'index']),
                                __('lang_v1.customer_groups'),
                                ['icon' => '', 'active' => request()->segment(1) == 'customer-group']
                            );
                        }
                        if (auth()->user()->can('supplier.create') || auth()->user()->can('customer.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\ContactController::class, 'getImportContacts']),
                                __('lang_v1.import_contacts'),
                                ['icon' => '', 'active' => request()->segment(1) == 'contacts' && request()->segment(2) == 'import']
                            );
                        }

                        if (!empty(env('GOOGLE_MAP_API_KEY'))) {
                            $sub->url(
                                action([\App\Http\Controllers\ContactController::class, 'contactMap']),
                                __('lang_v1.map'),
                                ['icon' => 'fa fas fa-map-marker-alt', 'active' => request()->segment(1) == 'contacts' && request()->segment(2) == 'map']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M20 6v12a2 2 0 0 1 -2 2h-10a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2z"></path>
                    <path d="M10 16h6"></path>
                    <path d="M13 11m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path>
                    <path d="M4 8h3"></path>
                    <path d="M4 12h3"></path>
                    <path d="M4 16h3"></path>
                  </svg>', 'id' => 'tour_step4']
                )->order(15);
            }

            //Products dropdown
            if (auth()->user()->can('product.view') || auth()->user()->can('product.create') ||
                auth()->user()->can('brand.view') || auth()->user()->can('unit.view') ||
                auth()->user()->can('category.view') || auth()->user()->can('brand.create') ||
                auth()->user()->can('unit.create') || auth()->user()->can('category.create')) {
                $menu->dropdown(
                    __('sale.products'),
                    function ($sub) {
                        if (auth()->user()->can('product.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ProductController::class, 'index']),
                                __('lang_v1.list_products'),
                                ['icon' => '', 'active' => request()->segment(1) == 'products' && request()->segment(2) == '']
                            );
                        }

                        if (auth()->user()->can('product.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\ProductController::class, 'create']),
                                __('product.add_product'),
                                ['icon' => '', 'active' => request()->segment(1) == 'products' && request()->segment(2) == 'create']
                            );
                        }
                        if (auth()->user()->can('product.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellingPriceGroupController::class, 'updateProductPrice']),
                                __('lang_v1.update_product_price'),
                                ['icon' => '', 'active' => request()->segment(1) == 'update-product-price']
                            );
                        }
                        if (auth()->user()->can('product.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\LabelsController::class, 'show']),
                                __('barcode.print_labels'),
                                ['icon' => '', 'active' => request()->segment(1) == 'labels' && request()->segment(2) == 'show']
                            );
                        }
                        if (auth()->user()->can('product.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\VariationTemplateController::class, 'index']),
                                __('product.variations'),
                                ['icon' => '', 'active' => request()->segment(1) == 'variation-templates']
                            );
                            $sub->url(
                                action([\App\Http\Controllers\ImportProductsController::class, 'index']),
                                __('product.import_products'),
                                ['icon' => '', 'active' => request()->segment(1) == 'import-products']
                            );
                        }
                        if (auth()->user()->can('product.opening_stock')) {
                            $sub->url(
                                action([\App\Http\Controllers\ImportOpeningStockController::class, 'index']),
                                __('lang_v1.import_opening_stock'),
                                ['icon' => '', 'active' => request()->segment(1) == 'import-opening-stock']
                            );
                        }
                        if (auth()->user()->can('product.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellingPriceGroupController::class, 'index']),
                                __('lang_v1.selling_price_group'),
                                ['icon' => '', 'active' => request()->segment(1) == 'selling-price-group']
                            );
                        }
                        if (auth()->user()->can('unit.view') || auth()->user()->can('unit.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\UnitController::class, 'index']),
                                __('unit.units'),
                                ['icon' => '', 'active' => request()->segment(1) == 'units']
                            );
                        }
                        if (auth()->user()->can('category.view') || auth()->user()->can('category.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\TaxonomyController::class, 'index']) . '?type=product',
                                __('category.categories'),
                                ['icon' => '', 'active' => request()->segment(1) == 'taxonomies' && request()->get('type') == 'product']
                            );
                        }
                        if (auth()->user()->can('brand.view') || auth()->user()->can('brand.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\BrandController::class, 'index']),
                                __('brand.brands'),
                                ['icon' => '', 'active' => request()->segment(1) == 'brands']
                            );
                        }

                        $sub->url(
                            action([\App\Http\Controllers\WarrantyController::class, 'index']),
                            __('lang_v1.warranties'),
                            ['icon' => '', 'active' => request()->segment(1) == 'warranties']
                        );
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 3l8 4.5v9l-8 4.5l-8 -4.5v-9l8 -4.5"></path>
                    <path d="M12 12l8 -4.5"></path>
                    <path d="M8.2 9.8l7.6 -4.6"></path>
                    <path d="M12 12v9"></path>
                    <path d="M12 12l-8 -4.5"></path>
                  </svg>', 'id' => 'tour_step5']
                )->order($ord(20, 5.43));
            }

            //Purchase dropdown
            if (in_array('purchases', $enabled_modules) && (auth()->user()->can('purchase.view') || auth()->user()->can('purchase.create') || auth()->user()->can('purchase.update'))) {
                $menu->dropdown(
                    __('purchase.purchases'),
                    function ($sub) use ($common_settings) {
                        if (!empty($common_settings['enable_purchase_requisition']) && (auth()->user()->can('purchase_requisition.view_all') || auth()->user()->can('purchase_requisition.view_own'))) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseRequisitionController::class, 'index']),
                                __('lang_v1.purchase_requisition'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchase-requisition']
                            );
                        }

                        if (!empty($common_settings['enable_purchase_order']) && (auth()->user()->can('purchase_order.view_all') || auth()->user()->can('purchase_order.view_own'))) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseOrderController::class, 'index']),
                                __('lang_v1.purchase_order'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchase-order']
                            );
                        }
                        // PosInnova: price requests to suppliers (App\Utils\PriceRequests)
                        if (\App\Utils\PriceRequests::enabled(session('user.business_id')) && \App\Utils\PriceRequests::canSee(auth()->user())) {
                            $sub->url(url('price-requests'), __('rfq.menu'), ['icon' => '', 'active' => request()->segment(1) == 'price-requests']);
                        }
                        if (auth()->user()->can('purchase.view') || auth()->user()->can('view_own_purchase')) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseController::class, 'index']),
                                __('purchase.list_purchase'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchases' && request()->segment(2) == null]
                            );
                        }
                        if (auth()->user()->can('purchase.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseController::class, 'create']),
                                __('purchase.add_purchase'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchases' && request()->segment(2) == 'create']
                            );
                        }
                        if (auth()->user()->can('purchase.update')) {
                            $sub->url(
                                action([\App\Http\Controllers\PurchaseReturnController::class, 'index']),
                                __('lang_v1.list_purchase_return'),
                                ['icon' => '', 'active' => request()->segment(1) == 'purchase-return']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 3v12"></path>
                    <path d="M16 11l-4 4l-4 -4"></path>
                    <path d="M3 12a9 9 0 0 0 18 0"></path>
                  </svg>', 'id' => 'tour_step6']
                )->order($ord(25, 5.44));
            }
            //Sell dropdown (PosInnova: none in a warehouse, which never sells)
            if (! \App\Utils\Warehouse::here() && ($is_admin || auth()->user()->hasAnyPermission(['sell.view', 'sell.create', 'direct_sell.access', 'view_own_sell_only', 'view_commission_agent_sell', 'access_shipping', 'access_own_shipping', 'access_commission_agent_shipping', 'access_sell_return', 'direct_sell.view', 'direct_sell.update', 'access_own_sell_return']))) {
                $menu->dropdown(
                    __('sale.sale'),
                    function ($sub) use ($enabled_modules, $is_admin, $pos_settings) {
                        if (!empty($pos_settings['enable_sales_order']) && ($is_admin || auth()->user()->hasAnyPermission(['so.view_own', 'so.view_all', 'so.create']))) {
                            $sub->url(
                                action([\App\Http\Controllers\SalesOrderController::class, 'index']),
                                __('lang_v1.sales_order'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sales-order']
                            );
                        }

                        if ($is_admin || auth()->user()->hasAnyPermission(['sell.view', 'sell.create', 'direct_sell.access', 'direct_sell.view', 'view_own_sell_only', 'view_commission_agent_sell', 'access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'index']),
                                __('lang_v1.all_sales'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == null]
                            );
                        }
                        if (session('business.enable_shift') && ($is_admin || auth()->user()->hasAnyPermission(['sell.view', 'sell.create', 'direct_sell.access', 'direct_sell.view', 'view_own_sell_only', 'view_commission_agent_sell', 'access_shipping', 'access_own_shipping', 'access_commission_agent_shipping']))) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'salesByShift']),
                                __('lang_v1.sales_by_shift'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells-by-shift']
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'create']),
                                __('sale.add_sale'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == 'create' && empty(request()->get('status'))]
                            );
                        }
                        if (auth()->user()->can('sell.create')) {
                            if (in_array('pos_sale', $enabled_modules)) {
                                if (auth()->user()->can('sell.view')) {
                                    $sub->url(
                                        action([\App\Http\Controllers\SellPosController::class, 'index']),
                                        __('sale.list_pos'),
                                        ['icon' => '', 'active' => request()->segment(1) == 'pos' && request()->segment(2) == null]
                                    );
                                }

                                $sub->url(
                                    action([\App\Http\Controllers\SellPosController::class, 'create']),
                                    __('sale.pos_sale'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'pos' && request()->segment(2) == 'create']
                                );
                            }
                        }

                        if (in_array('add_sale', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'create'], ['status' => 'draft']),
                                __('lang_v1.add_draft'),
                                ['icon' => '', 'active' => request()->get('status') == 'draft']
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && ($is_admin || auth()->user()->hasAnyPermission(['draft.view_all', 'draft.view_own']))) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'getDrafts']),
                                __('lang_v1.list_drafts'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == 'drafts']
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'create'], ['status' => 'quotation']),
                                __('lang_v1.add_quotation'),
                                ['icon' => '', 'active' => request()->get('status') == 'quotation']
                            );
                        }
                        if (in_array('add_sale', $enabled_modules) && ($is_admin || auth()->user()->hasAnyPermission(['quotation.view_all', 'quotation.view_own']))) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'getQuotations']),
                                __('lang_v1.list_quotations'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sells' && request()->segment(2) == 'quotations']
                            );
                        }

                        if (auth()->user()->can('access_sell_return') || auth()->user()->can('access_own_sell_return')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellReturnController::class, 'index']),
                                __('lang_v1.list_sell_return'),
                                ['icon' => '', 'active' => request()->segment(1) == 'sell-return' && request()->segment(2) == null]
                            );
                        }

                        if ($is_admin || auth()->user()->hasAnyPermission(['access_shipping', 'access_own_shipping', 'access_commission_agent_shipping'])) {
                            $sub->url(
                                action([\App\Http\Controllers\SellController::class, 'shipments']),
                                __('lang_v1.shipments'),
                                ['icon' => '', 'active' => request()->segment(1) == 'shipments']
                            );
                        }

                        if (auth()->user()->can('discount.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\DiscountController::class, 'index']),
                                __('lang_v1.discounts'),
                                ['icon' => '', 'active' => request()->segment(1) == 'discount']
                            );
                        }
                        if (in_array('subscription', $enabled_modules) && auth()->user()->can('direct_sell.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\SellPosController::class, 'listSubscriptions']),
                                __('lang_v1.subscriptions'),
                                ['icon' => '', 'active' => request()->segment(1) == 'subscriptions']
                            );
                        }

                        if (auth()->user()->can('sell.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\ImportSalesController::class, 'index']),
                                __('lang_v1.import_sales'),
                                ['icon' => '', 'active' => request()->segment(1) == 'import-sales']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 15v-12"></path>
                    <path d="M16 7l-4 -4l-4 4"></path>
                    <path d="M3 12a9 9 0 0 0 18 0"></path>
                  </svg>', 'id' => 'tour_step7']
                )->order($ord(30, 5.42));
            }

            //Stock transfer dropdown
            if (in_array('stock_transfers', $enabled_modules) && (auth()->user()->can('stock_transfer.view') || auth()->user()->can('stock_transfer.create') || auth()->user()->can('stock_transfer.view_own'))) {
                $menu->dropdown(
                    __('lang_v1.stock_transfers'),
                    function ($sub) {
                        if (auth()->user()->can('stock_transfer.view') || auth()->user()->can('stock_transfer.view_own')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockTransferController::class, 'index']),
                                __('lang_v1.list_stock_transfers'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-transfers' && request()->segment(2) == null]
                            );
                        }
                        if (auth()->user()->can('stock_transfer.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockTransferController::class, 'create']),
                                __('lang_v1.add_stock_transfer'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-transfers' && request()->segment(2) == 'create']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M7 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path>
                    <path d="M17 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path>
                    <path d="M5 17h-2v-4m-1 -8h11v12m-4 0h6m4 0h2v-6h-8m0 -5h5l3 5"></path>
                    <path d="M3 9l4 0"></path>
                  </svg>']
                )->order($ord(35, 5.45));
            }

            // PosInnova: goods between two shops of one owner, each with its own install (App\EdutrustPay\Trade\Moves)
            if (\App\Http\Controllers\ShopMoveController::allowed() && \App\EdutrustPay\Trade\Moves::on((int) auth()->user()->business_id)) {
                $menu->url(url('shop-moves'), __(\App\Utils\Warehouse::here() ? 'warehouse.menu' : 'shopmoves.menu'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
              <path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M3 21v-11l4 -4l4 4v11"/><path d="M13 21v-11l4 -4l4 4v11"/><path d="M3 21h18"/><path d="M9 3h6m-2 -2l2 2l-2 2"/>
              </svg>', 'active' => request()->segment(1) == 'shop-moves'])->order($ord(35.1, 5.451));
            }

            //stock adjustment dropdown
            if (in_array('stock_adjustment', $enabled_modules) && (auth()->user()->can('stock_adjustment.view') || auth()->user()->can('stock_adjustment.create') || auth()->user()->can('view_own_stock_adjustment'))) {
                $menu->dropdown(
                    __('stock_adjustment.stock_adjustment'),
                    function ($sub) {
                        if (auth()->user()->can('stock_adjustment.view')  || auth()->user()->can('view_own_stock_adjustment')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockAdjustmentController::class, 'index']),
                                __('stock_adjustment.list'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-adjustments' && request()->segment(2) == null]
                            );
                        }
                        if (auth()->user()->can('stock_adjustment.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\StockAdjustmentController::class, 'create']),
                                __('stock_adjustment.add'),
                                ['icon' => '', 'active' => request()->segment(1) == 'stock-adjustments' && request()->segment(2) == 'create']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M12 6m-8 0a8 3 0 1 0 16 0a8 3 0 1 0 -16 0"></path>
                    <path d="M4 6v6a8 3 0 0 0 16 0v-6"></path>
                    <path d="M4 12v6a8 3 0 0 0 16 0v-6"></path>
                  </svg>']
                )->order($ord(40, 5.46));
            }

            //PosInnova: with the hospital module on, the hospital pages are laid out by hospital
            //area (Front desk, Clinical, Billing, Pharmacy & stock, Administration). Each page is
            //its own entry with its own icon; the area headings are added at the end of this
            //closure, only for areas the user can see something in. Order numbers: see $ord.
            if ($hosp) {
                $hosp_biz = request()->session()->get('user.business_id');
                $hosp_on = function ($section) use ($hosp_biz) {
                    return \App\Utils\ClinicSettings::sectionOn($hosp_biz, $section);
                };
                $u = auth()->user();
                $seg1 = request()->segment(1);
                $seg2 = request()->segment(2);
                $item = function ($url, $title, $icon, $active, $order) use ($menu) {
                    $menu->url($url, $title, ['icon' => \App\Utils\ClinicIcons::svg($icon), 'active' => $active])->order($order);
                };

                // ---- A doctor's own workspace (admins who see patients too), with what is new for him
                if (\App\Utils\ClinicQueue::isDoctor($u, $hosp_biz)) {
                    $mp_new = \App\Http\Controllers\ClinicMyPracticeController::unreadCount($u);
                    $item(action([\App\Http\Controllers\ClinicMyPracticeController::class, 'index']),
                        __('clinic.mp_title').($mp_new ? ' ('.$mp_new.')' : ''), 'clipboard-heart', $seg1 == 'clinic' && $seg2 == 'my-practice', 5.10);
                }

                // ---- Front desk
                if ($u->can('patient.view') || $u->can('patient.create')) {
                    $item(action([\App\Http\Controllers\PatientController::class, 'index']), __('lang_v1.patients'), 'users', $seg1 == 'patients', 5.11);
                }
                if ($u->can('visit.create')) {
                    $item(action([\App\Http\Controllers\VisitController::class, 'create']), __('clinic.check_in_patient'), 'door-enter', $seg1 == 'visits' && $seg2 == 'create', 5.12);
                }
                // PosInnova emergency: arrivals and today's board
                if ($u->can('emergency.register') || $u->can('visit.receive_patients')) {
                    $item(action([\App\Http\Controllers\ClinicEmergencyController::class, 'index']), __('emergency.menu'), 'ambulance', $seg1 == 'clinic' && $seg2 == 'emergency', 5.115);
                }
                // doctors with only "their own" rights reach their diary too (a non-doctor holding them gets a 403 there)
                $appt_see = $u->can('appointment.view') || $u->can('appointment.manage') || $u->can('appointment.manage_own');
                if (\App\Utils\ClinicAppointments::enabled($hosp_biz) && ($appt_see || $u->can('clinic_schedule.manage') || $u->can('clinic_schedule.manage_own'))) {
                    $item($appt_see
                            ? action([\App\Http\Controllers\ClinicAppointmentController::class, 'index'])
                            : action([\App\Http\Controllers\ClinicAppointmentController::class, 'hours']),
                        __('clinic.appt_menu'), 'calendar-event', $seg1 == 'clinic' && $seg2 == 'appointments', 5.13);
                }
                if ($u->can('visit.view') || $u->can('visit.create')) {
                    $item(action([\App\Http\Controllers\VisitController::class, 'index']), __('lang_v1.visits'), 'clipboard-list', $seg1 == 'visits' && $seg2 != 'create', 5.14);
                }

                // ---- Clinical
                if ($u->can('visit.receive_patients')) {
                    $item(action([\App\Http\Controllers\ClinicQueueController::class, 'index']), __('clinic.doctor_queue'), 'list-numbers', $seg1 == 'clinic' && $seg2 == 'queue', 5.21);
                }
                if ($u->can('consultation.view_own') || $u->can('consultation.view_all')) {
                    $item(action([\App\Http\Controllers\ConsultationController::class, 'index']), __('lang_v1.consultations'), 'stethoscope', $seg1 == 'consultations', 5.22);
                }
                // a doctor who sets their own fee (admins find every doctor's under Clinic setup)
                if ($u->can('clinic_fee.manage_own') && ! $u->can('clinic_package.manage') && $u->can('visit.receive_patients')) {
                    $item(action([\App\Http\Controllers\ClinicFeeController::class, 'index']), __('clinic.fee_title_own'), 'cash', $seg1 == 'clinic' && $seg2 == 'fees', 5.229);
                }
                if ($u->can('lab_request.view')) {
                    $item(action([\App\Http\Controllers\LabRequestController::class, 'index']), __('clinic.menu_laboratory'), 'microscope', $seg1 == 'lab-requests', 5.23);
                }
                if ($hosp_on('imaging') && $u->can('imaging_request.view')) {
                    $item(action([\App\Http\Controllers\ImagingController::class, 'index']), __('lang_v1.imaging'), 'scan', $seg1 == 'imaging-requests', 5.24);
                }
                // PosInnova: tests and scans done in another facility (App\Utils\OutsideTests)
                if (\App\Utils\OutsideTests::available() && \App\Utils\OutsideTests::canView()) {
                    $item(url('clinic/outside-tests'), __('outside.menu'), 'test-pipe', request()->is('clinic/outside-tests*'), 5.245);
                }
                if ($hosp_on('wards') && ($u->can('admission.view') || $u->can('admission.create'))) {
                    $item(action([\App\Http\Controllers\AdmissionController::class, 'index']), __('lang_v1.admissions'), 'bed', $seg1 == 'admissions', 5.25);
                }
                // PosInnova: the medicine round of the wards (App\Utils\MedicineChart)
                if ($hosp_on('wards') && \App\Utils\MedicineChart::ready() && \App\Utils\MedicineChart::maySee($u)) {
                    $item(action([\App\Http\Controllers\MedicineChartController::class, 'round']), __('medchart.menu'), 'calendar-time', in_array($seg1, ['medicine-round', 'fluid-round']), 5.255);
                }
                // PosInnova: oxygen: who is on it, what is left (App\Utils\OxygenCare)
                if (\App\Utils\OxygenCare::on($hosp_biz) && \App\Utils\OxygenCare::maySee($u) && (\App\Utils\OxygenCare::mayKeep($u) || \App\Utils\OxygenCare::used($hosp_biz))) {
                    $item(url('oxygen'), __('oxygen.menu'), 'flask', $seg1 == 'oxygen', 5.256);
                }
                // PosInnova: the hourly sheets of intensive care (App\Utils\IntensiveCare)
                if (\App\Utils\IntensiveCare::maySee($u) && \App\Utils\IntensiveCare::used($hosp_biz)) {
                    $item(url('icu'), __('icu.menu'), 'heartbeat', $seg1 == 'icu', 5.254);
                }
                // PosInnova: the ward cupboard, and the wards' requests for the pharmacy (App\Utils\WardStock)
                if ($hosp_on('wards') && \App\Utils\WardStock::ready() && \App\Utils\WardStock::maySee($u)) {
                    $item(url(\App\Utils\WardStock::mayIssue($u) && ! \App\Utils\WardStock::mayUse($u) ? 'ward-stock/requests' : 'ward-stock'), __('wardstock.menu'), 'first-aid-kit', $seg1 == 'ward-stock', 5.257);
                }
                if ($hosp_on('theatre') && \App\Utils\TheatreSafety::mayPlan($u)) {
                    $item(action([\App\Http\Controllers\TheatreController::class, 'index']), __('lang_v1.theatre'), 'heart-rate-monitor', in_array($seg1, ['theatre', 'theatre-procedures']), 5.26);
                }
                // PosInnova: the blood bank (App\Utils\BloodBank)
                if (\App\Utils\BloodBank::on($hosp_biz) && \App\Utils\BloodBank::mayLook($u)) {
                    $item(url('blood-bank'), __('blood.menu'), 'droplet', $seg1 == 'blood-bank', 5.265);
                }
                // PosInnova: accidents and violence, HIV, tuberculosis, vaccination (App\Utils\Registers)
                if (\App\Utils\Registers::on($hosp_biz) && \App\Utils\Registers::mayAny($u)) {
                    $item(url('registers'), __('reg.menu'), 'notebook', $seg1 == 'registers', 5.267);
                }
                // PosInnova: the dentist and physiotherapy, once the clinic has such treatments with a price (App\Utils\DentalCare, PhysioCare)
                if (\App\Utils\DentalCare::mayLook($u) && \App\Utils\DentalCare::on($hosp_biz)) {
                    $item(url('dental'), __('dental.menu'), 'dental', $seg1 == 'dental', 5.131);
                }
                if (\App\Utils\PhysioCare::mayLook($u) && \App\Utils\PhysioCare::on($hosp_biz)) {
                    $item(url('physio'), __('physio.menu'), 'stretching', $seg1 == 'physio', 5.132);
                }
                // PosInnova: eye exams and glasses (App\Utils\EyeCare)
                if (\App\Utils\EyeCare::mayLook($u) && \App\Utils\EyeCare::on($hosp_biz)) {
                    $item(url('eyes'), __('eye.menu'), 'eye', $seg1 == 'eyes', 5.133);
                }
                // PosInnova: patients sent to and from other hospitals (App\Utils\HospitalReferrals)
                if (\App\Utils\HospitalReferrals::mayLook($u) && \App\Utils\HospitalReferrals::used($hosp_biz)) {
                    $item(url('referrals'), __('refer.menu'), 'ambulance', $seg1 == 'referrals', 5.125);
                }
                // PosInnova: health campaigns, free tests outside the hospital (App\Utils\Campaigns)
                if (\App\Utils\Campaigns::on($hosp_biz) && \App\Utils\Campaigns::mayEnter($u)) {
                    $item(url('campaigns'), __('campaign.menu'), 'building-community', $seg1 == 'campaigns', 5.268);
                }
                if ($hosp_on('maternity') && $u->can('antenatal.view')) {
                    $item(action([\App\Http\Controllers\AntenatalController::class, 'index']), __('lang_v1.antenatal'), 'clipboard-heart', $seg1 == 'antenatal', 5.27);
                }
                // PosInnova: the labour ward, women in labour watched on the partograph (App\Utils\Partograph)
                if ($hosp_on('maternity') && \App\Utils\Partograph::ready() && \App\Utils\Partograph::mayView($u)) {
                    $item(url('labour'), __('labour.menu'), 'heart-rate-monitor', $seg1 == 'labour', 5.275);
                }
                // PosInnova: mothers and newborns after the birth (App\Utils\Postnatal)
                if ($hosp_on('maternity') && \App\Utils\Postnatal::ready() && \App\Utils\Postnatal::mayView($u)) {
                    $item(url('postnatal'), __('postnatal.menu'), 'mood-kid', $seg1 == 'postnatal', 5.285);
                }
                // PosInnova: the family planning clinic (App\Utils\FamilyPlanning)
                if ($hosp_on('maternity') && \App\Utils\FamilyPlanning::ready() && \App\Utils\FamilyPlanning::mayView($u)) {
                    $item(url('family-planning'), __('fp.menu'), 'heart-handshake', $seg1 == 'family-planning', 5.287);
                }
                // PosInnova: the growth of children under five (App\Utils\ChildGrowth)
                if ($hosp_on('maternity') && \App\Utils\ChildGrowth::ready() && \App\Utils\ChildGrowth::mayView($u)) {
                    $item(url('child-growth'), __('cgrowth.menu'), 'mood-kid', $seg1 == 'child-growth', 5.288);
                }
                if ($hosp_on('maternity') && $u->can('delivery.record')) {
                    $item(action([\App\Http\Controllers\DeliveryController::class, 'index']), __('lang_v1.deliveries'), 'baby-carriage', $seg1 == 'deliveries', 5.28);
                }
                if ($hosp_on('morgue') && ($u->can('morgue.view') || $u->can('morgue.receive'))) {
                    $item(action([\App\Http\Controllers\MorgueController::class, 'index']), __('lang_v1.morgue'), 'cross', $seg1 == 'morgue', 5.29);
                }

                // ---- Billing
                if ($u->can('patient.view_bill')) {
                    $item(action([\App\Http\Controllers\ClinicAccountController::class, 'index']), __('clinic.patient_accounts'), 'cash', $seg1 == 'clinic' && $seg2 == 'accounts', 5.31);
                }
                if (\App\Utils\SocialHelp::available() && \App\Utils\SocialHelp::canView($u)) {
                    $item(action([\App\Http\Controllers\SocialHelpController::class, 'index']), __('social.menu'), 'heart-handshake', $seg1 == 'clinic' && $seg2 == 'social', 5.315);
                }
                if ($u->can('clinic_plan.manage')) {
                    $item(action([\App\Http\Controllers\ClinicPlanController::class, 'index']), __('clinic.monthly_plans'), 'calendar-repeat', $seg1 == 'clinic' && $seg2 == 'plans', 5.32);
                }
                if ($u->can('clinic_insurance.manage')) {
                    $item(action([\App\Http\Controllers\ClinicClaimController::class, 'index']), __('clinic.ins_menu'), 'shield-check', $seg1 == 'clinic' && in_array($seg2, ['claims', 'insurers']), 5.33);
                }

                // ---- Reports
                if (! empty(\App\Utils\ClinicReports::available($u))) {
                    $item(action([\App\Http\Controllers\ClinicReportController::class, 'index']), __('clinic.rep_menu'), 'report-medical', $seg1 == 'clinic' && $seg2 == 'reports', 5.36);
                }
                if (\App\Http\Controllers\HealthIndicatorController::inMenu()) {
                    $item(action([\App\Http\Controllers\HealthIndicatorController::class, 'index']), __('hindicators.menu'), 'chart-dots', $seg1 == 'health-indicators', 5.37);
                }

                // ---- Pharmacy & stock (Sell, Products, Purchases, Stock ... are moved here by $ord)
                if ($u->can('prescription.dispense')) {
                    $item(action([\App\Http\Controllers\ClinicDispensaryController::class, 'index']), __('clinic.dispensary'), 'pill', $seg1 == 'clinic' && $seg2 == 'dispensary', 5.41);
                }
                if ($hosp_on('departments') && ($u->can('department.view') || $u->can('department.create') || $u->can('department_issue.access') || $u->can('department_issue.create'))) {
                    $menu->dropdown(
                        __('lang_v1.departments'),
                        function ($sub) use ($u) {
                            if ($u->can('department.view') || $u->can('department.create')) {
                                $sub->url(action([\App\Http\Controllers\DepartmentController::class, 'index']), __('lang_v1.departments'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'departments']);
                            }
                            if ($u->can('department_issue.access') || $u->can('department_issue.create')) {
                                $sub->url(action([\App\Http\Controllers\DepartmentIssueController::class, 'index']), __('lang_v1.department_issues'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'department-issues' && request()->segment(2) == null]);
                            }
                            if ($u->can('department_issue.create')) {
                                $sub->url(action([\App\Http\Controllers\DepartmentIssueController::class, 'create']), __('lang_v1.new_department_issue'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'department-issues' && request()->segment(2) == 'create']);
                            }
                        },
                        ['icon' => \App\Utils\ClinicIcons::svg('building-community')]
                    )->order(5.48);
                }

                // ---- Administration: clinic setup
                if ($u->can('clinic_settings.manage') || $u->can('clinic_package.manage') || $u->can('lab_test.manage_catalogue') || ($hosp_on('wards') && ($u->can('ward.manage') || $u->can('hospital_service.manage')))) {
                    $menu->dropdown(
                        __('clinic.menu_clinic_setup'),
                        function ($sub) use ($u, $hosp_on) {
                            if ($u->can('clinic_settings.manage')) {
                                $sub->url(action([\App\Http\Controllers\ClinicSettingsController::class, 'index']), __('clinic.clinic_settings'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'settings']);
                                $sub->url(action([\App\Http\Controllers\ClinicOptionController::class, 'index']), __('clinic.dl_menu'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'doctor-lists']);
                                $sub->url(action([\App\Http\Controllers\ClinicExamTemplateController::class, 'index']), __('clinic.ex_menu'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'exam-templates']);
                                $sub->url(action([\App\Http\Controllers\ClinicWhatsAppController::class, 'index']), __('clinic.wa_menu'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'whatsapp' && request()->segment(3) != 'inbox']);
                            }
                            if ($u->can('clinic_package.manage')) {
                                $sub->url(action([\App\Http\Controllers\ClinicPackageController::class, 'index']), __('clinic.packages'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'packages']);
                                $sub->url(action([\App\Http\Controllers\ClinicFeeController::class, 'index']), __('clinic.fee_title'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'fees']);
                            }
                            // PosInnova: the shared list of tests and scans, what this hospital does and its prices
                            if (\App\Utils\SharedTests::available() && ($u->can('lab_test.manage_catalogue') || $u->can('imaging.manage_catalogue'))) {
                                $sub->url(url('clinic/tests-offered'), __('shared_tests.menu'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'lab-tests' || request()->segment(1) == 'imaging-catalogue' || (request()->segment(1) == 'clinic' && request()->segment(2) == 'tests-offered')]);
                            } elseif ($u->can('lab_test.manage_catalogue')) {
                                $sub->url(action([\App\Http\Controllers\LabTestController::class, 'index']), __('lang_v1.lab_test_catalogue'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'lab-tests']);
                            }
                            // PosInnova: procedures done in the room (an endoscopy, a hearing test...) and their prices
                            if (\App\Utils\ClinicProcedures::available() && \App\Utils\ClinicProcedures::canManage($u)) {
                                $sub->url(url('clinic/procedures'), __('procedures.menu'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'procedures']);
                            }
                            // PosInnova: procedures, tests and scans billed to one patient at another price (PatientPrice)
                            if (\App\Utils\PatientPrice::canReview($u)) {
                                $sub->url(url('clinic/patient-prices'), __('pprice.menu'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'patient-prices']);
                            }
                            if ($hosp_on('wards') && $u->can('ward.manage')) {
                                $sub->url(action([\App\Http\Controllers\WardController::class, 'index']), __('lang_v1.wards'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'wards']);
                            }
                            //PosInnova inpatient billing: the priced services charged on a stay
                            if ($hosp_on('wards') && $u->can('hospital_service.manage')) {
                                $sub->url(action([\App\Http\Controllers\HospitalServiceController::class, 'index']), __('inpatient.services_title'),
                                    ['icon' => '', 'active' => request()->segment(1) == 'clinic' && request()->segment(2) == 'hospital-services']);
                            }
                        },
                        ['icon' => \App\Utils\ClinicIcons::svg('settings-heart')]
                    )->order(5.91);
                }
            }

            //inventory count dropdown (physical recount – separate workflow)
            if (in_array('stock_adjustment', $enabled_modules) && (auth()->user()->can('inventory_count.view') || auth()->user()->can('inventory_count.create'))) {
                $menu->url(
                    action([\App\Http\Controllers\InventoryCountController::class, 'index']),
                    __('inventory_count.inventory_count'),
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M9 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h10a2 2 0 0 0 2 -2v-12a2 2 0 0 0 -2 -2h-2"></path>
                    <path d="M9 3m0 2a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v0a2 2 0 0 1 -2 2h-2a2 2 0 0 1 -2 -2z"></path>
                    <path d="M9 12l2 2l4 -4"></path>
                  </svg>',
                    'active' => request()->segment(1) == 'inventory-count']
                )->order($ord(45, 5.47));
            }

            // PosInnova bulk items: bags / packs / bottles opened and used a little at a time
            if (\App\Http\Controllers\BulkItemController::canView()) {
                $menu->url(
                    action([\App\Http\Controllers\BulkItemController::class, 'index']),
                    __('bulk.menu'),
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M6 4h12l-1 4l1 12h-12l1 -12z"></path>
                    <path d="M7 8h10"></path>
                    <path d="M10 12h4"></path>
                  </svg>',
                    'active' => request()->segment(1) == 'bulk-items']
                )->order($ord(45.5, 5.475));
            }

            // PosInnova hotel module: its own group, right under Home
            if (in_array('hotel', $enabled_modules)) {
                $hu = auth()->user();
                $hcan = fn (...$p) => collect($p)->contains(fn ($x) => $hu->can($x));
                if ($hcan('hotel.view', 'hotel.front_desk', 'hotel.reservations', 'hotel.housekeeping', 'hotel.night_audit', 'hotel.reports', 'hotel.setup')) {
                    $menu->dropdown(
                        __('hotel.module'),
                        function ($sub) use ($hcan) {
                            $s1 = request()->segment(1) == 'hotel';
                            $s2 = request()->segment(2);
                            $H = \App\Http\Controllers\HotelController::class;
                            $R = \App\Http\Controllers\HotelReservationController::class;
                            if ($hcan('hotel.view')) {
                                $sub->url(action([$H, 'home']), __('hotel.menu_home'), ['icon' => '', 'active' => $s1 && $s2 == null]);
                                $sub->url(action([$H, 'board']), __('hotel.menu_board'), ['icon' => '', 'active' => $s1 && $s2 == 'board']);
                                $sub->url(action([$H, 'calendar']), __('hotel.menu_calendar'), ['icon' => '', 'active' => $s1 && $s2 == 'calendar']);
                                $sub->url(action([$R, 'index']), __('hotel.menu_reservations'), ['icon' => '', 'active' => $s1 && $s2 == 'reservations' && request()->segment(3) != 'create']);
                            }
                            if ($hcan('hotel.reservations', 'hotel.front_desk')) {
                                $sub->url(action([$R, 'create']), __('hotel.menu_new'), ['icon' => '', 'active' => $s1 && $s2 == 'reservations' && request()->segment(3) == 'create']);
                            }
                            if ($hcan('hotel.housekeeping', 'hotel.front_desk')) {
                                $sub->url(action([$H, 'housekeeping']), __('hotel.menu_housekeeping'), ['icon' => '', 'active' => $s1 && $s2 == 'housekeeping']);
                            }
                            // PosInnova: what guests ask for on WhatsApp (towels, laundry, food, one more night...)
                            if ($hcan('hotel.housekeeping', 'hotel.front_desk', 'hotel.reservations', 'hotel.manager')) {
                                $sub->url(action([\App\Http\Controllers\HotelGuestRequestController::class, 'index']), __('hotelwa.menu_requests'), ['icon' => '', 'active' => $s1 && $s2 == 'requests']);
                            }
                            if ($hcan('hotel.night_audit', 'hotel.reports')) {
                                $sub->url(action([\App\Http\Controllers\HotelAuditController::class, 'index']), __('hotel.menu_audit'), ['icon' => '', 'active' => $s1 && $s2 == 'night-audit']);
                            }
                            if ($hcan('hotel.reports')) {
                                $sub->url(action([\App\Http\Controllers\HotelReportController::class, 'index']), __('hotel.menu_reports'), ['icon' => '', 'active' => $s1 && $s2 == 'reports']);
                            }
                            if ($hcan('hotel.setup')) {
                                $sub->url(action([\App\Http\Controllers\HotelSetupController::class, 'index']), __('hotel.menu_setup'), ['icon' => '', 'active' => $s1 && $s2 == 'setup']);
                            }
                        },
                        ['icon' => \App\Utils\ClinicIcons::svg('bed')]
                    )->order(5.05);
                }
            }

            // PosInnova pressing module: its own group, after the hotel
            if (in_array('pressing', $enabled_modules)) {
                $pu = auth()->user();
                $pcan = fn (...$p) => collect($p)->contains(fn ($x) => $pu->can($x));
                if ($pcan('pressing.view', 'pressing.counter', 'pressing.workshop', 'pressing.reports', 'pressing.setup')) {
                    $menu->dropdown(
                        __('pressing.module'),
                        function ($sub) use ($pcan) {
                            $on = request()->segment(1) == 'pressing';
                            $s2 = request()->segment(2);
                            $P = \App\Http\Controllers\PressingController::class;
                            if ($pcan('pressing.view', 'pressing.counter', 'pressing.workshop')) {
                                $sub->url(action([$P, 'index']), __('pressing.menu_board'), ['icon' => '', 'active' => $on && $s2 == null]);
                            }
                            if ($pcan('pressing.counter')) {
                                $sub->url(action([$P, 'create']), __('pressing.menu_new'), ['icon' => '', 'active' => $on && $s2 == 'orders' && request()->segment(3) == 'create']);
                                $sub->url(action([$P, 'collectFind']), __('pressing.menu_collect'), ['icon' => '', 'active' => $on && $s2 == 'collect']);
                            }
                            if ($pcan('pressing.reports')) {
                                $sub->url(action([$P, 'reports']), __('pressing.menu_reports'), ['icon' => '', 'active' => $on && $s2 == 'reports']);
                            }
                            if ($pcan('pressing.setup')) {
                                $sub->url(action([\App\Http\Controllers\PressingSetupController::class, 'index']), __('pressing.menu_setup'), ['icon' => '', 'active' => $on && $s2 == 'setup']);
                            }
                        },
                        ['icon' => \App\Utils\ClinicIcons::svg('shirt')]
                    )->order(5.07);
                }
            }

            // PosInnova gym module: its own group, after the pressing
            if (in_array('gym', $enabled_modules)) {
                $gu = auth()->user();
                $gcan = fn (...$p) => collect($p)->contains(fn ($x) => $gu->can($x));
                if ($gcan('gym.door', 'gym.members', 'gym.setup')) {
                    $menu->dropdown(
                        __('gym.module'),
                        function ($sub) use ($gcan) {
                            $on = request()->segment(1) == 'gym';
                            $s2 = request()->segment(2);
                            $G = \App\Http\Controllers\GymController::class;
                            if ($gcan('gym.door', 'gym.members')) {
                                $sub->url(action([$G, 'door']), __('gym.menu_door'), ['icon' => '', 'active' => $on && $s2 == null]);
                                $sub->url(action([$G, 'members']), __('gym.menu_members'), ['icon' => '', 'active' => $on && $s2 == 'members' && request()->segment(3) != 'create']);
                            }
                            if ($gcan('gym.members')) {
                                $sub->url(action([$G, 'create']), __('gym.menu_new'), ['icon' => '', 'active' => $on && $s2 == 'members' && request()->segment(3) == 'create']);
                            }
                            if ($gcan('gym.setup')) {
                                $sub->url(action([\App\Http\Controllers\GymSetupController::class, 'index']), __('gym.menu_setup'), ['icon' => '', 'active' => $on && $s2 == 'setup']);
                            }
                        },
                        ['icon' => \App\Utils\ClinicIcons::svg('barbell')]
                    )->order(5.08);
                }
            }

            // PosInnova halls module: its own group, after the gym
            if (in_array('halls', $enabled_modules)) {
                $lu = auth()->user();
                $lcan = fn (...$p) => collect($p)->contains(fn ($x) => $lu->can($x));
                if ($lcan('halls.view', 'halls.book', 'halls.manage', 'halls.setup')) {
                    $menu->dropdown(
                        __('halls.module'),
                        function ($sub) use ($lcan) {
                            $on = request()->segment(1) == 'halls';
                            [$s2, $s3] = [request()->segment(2), request()->segment(3)];
                            $H = \App\Http\Controllers\HallController::class;
                            if ($lcan('halls.view', 'halls.book', 'halls.manage')) {
                                $sub->url(action([$H, 'index']), __('halls.menu_calendar'), ['icon' => '', 'active' => $on && $s2 == null]);
                                $sub->url(action([$H, 'bookings']), __('halls.menu_bookings'), ['icon' => '', 'active' => $on && $s2 == 'bookings' && $s3 != 'create']);
                            }
                            if ($lcan('halls.book', 'halls.manage')) {
                                $sub->url(action([$H, 'create']), __('halls.menu_new'), ['icon' => '', 'active' => $on && $s2 == 'bookings' && $s3 == 'create']);
                            }
                            if ($lcan('halls.setup')) {
                                $sub->url(action([\App\Http\Controllers\HallSetupController::class, 'index']), __('halls.menu_setup'), ['icon' => '', 'active' => $on && $s2 == 'setup']);
                            }
                        },
                        ['icon' => \App\Utils\ClinicIcons::svg('calendar-event')]
                    )->order(5.09);
                }
            }

            // PosInnova payroll: its own group (paxhitestbed's Payroll menu)
            if (in_array('payroll', $enabled_modules)) {
                $yu = auth()->user();
                $ycan = fn (...$p) => collect($p)->contains(fn ($x) => $yu->can($x));
                if ($ycan('payroll-view', 'payroll-action', 'payroll-report', 'payroll-setting', 'payroll-loans', 'payroll-remit')) {
                    $menu->dropdown(
                        __('payroll.module'),
                        function ($sub) use ($ycan) {
                            $on = request()->segment(1) == 'payroll';
                            $s2 = request()->segment(2);
                            $Y = \App\Http\Controllers\PayrollController::class;
                            if ($ycan('payroll-view', 'payroll-action')) {
                                $sub->url(action([$Y, 'index']), __('payroll.menu_payrolls'), ['icon' => '', 'active' => $on && in_array($s2, [null, 'generate'])]);
                            }
                            if ($ycan('payroll-report', 'payroll-view')) {
                                $sub->url(action([$Y, 'report']), __('payroll.menu_report'), ['icon' => '', 'active' => $on && $s2 == 'report']);
                            }
                            if ($ycan('payroll-setting', 'payroll-action')) {
                                $sub->url(action([$Y, 'staff']), __('payroll.menu_staff'), ['icon' => '', 'active' => $on && $s2 == 'staff']);
                            }
                            if ($ycan('payroll-loans', 'payroll-view')) {
                                $sub->url(action([$Y, 'loans']), __('payroll.menu_loans'), ['icon' => '', 'active' => $on && $s2 == 'loans']);
                            }
                            if ($ycan('payroll-remit', 'payroll-report')) {
                                $sub->url(action([$Y, 'remittances']), __('payroll.menu_remittances'), ['icon' => '', 'active' => $on && $s2 == 'remittances']);
                            }
                            if ($ycan('payroll-setting')) {
                                $sub->url(action([$Y, 'settings']), __('payroll.menu_settings'), ['icon' => '', 'active' => $on && $s2 == 'settings']);
                            }
                        },
                        ['icon' => \App\Utils\ClinicIcons::svg('cash')]
                    )->order(5.09);
                }
            }

            // PosInnova online channels: E-Ride linking and the products sent to it
            if (in_array('eride', $enabled_modules) && auth()->user()->can('business_settings.access')) {
                $menu->dropdown(
                    __('channel.menu'),
                    function ($sub) {
                        $C = \App\Http\Controllers\ChannelController::class;
                        $on = request()->segment(1) == 'eride';
                        $sub->url(action([$C, 'index']), __('channel.menu_link'), ['icon' => '', 'active' => $on && request()->segment(2) == null]);
                        $sub->url(action([$C, 'products']), __('channel.menu_products'), ['icon' => '', 'active' => $on && request()->segment(2) == 'products']);
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M5 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path><path d="M17 17m-2 0a2 2 0 1 0 4 0a2 2 0 1 0 -4 0"></path><path d="M7 17h8"></path><path d="M3 9l1.5 -4h9l3 4"></path><path d="M3 9h18v6h-2"></path></svg>']
                )->order(84);
            }

            // PosInnova online shop: the orders from the shop link / QR code, and the owner's settings
            if (in_array('shop', $enabled_modules) && (\App\Utils\Shop::canHandle() || \App\Utils\Shop::canSetUp())) {
                $menu->dropdown(
                    __('shop.menu'),
                    function ($sub) {
                        $on = request()->segment(1) == 'online-shop';
                        if (\App\Utils\Shop::canHandle()) {
                            $sub->url(url('online-shop/orders'), __('shop.menu_orders'), ['icon' => '', 'active' => $on && request()->segment(2) == 'orders']);
                        }
                        if (\App\Utils\Shop::canSetUp()) {
                            $sub->url(url('online-shop/settings'), __('shop.menu_settings'), ['icon' => '', 'active' => $on && request()->segment(2) == 'settings']);
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round"><path stroke="none" d="M0 0h24v24H0z" fill="none"></path><path d="M3 21l18 0"></path><path d="M3 7v1a3 3 0 0 0 6 0v-1m0 1a3 3 0 0 0 6 0v-1m0 1a3 3 0 0 0 6 0v-1h-18l2 -4h14l2 4"></path><path d="M5 21l0 -10.15"></path><path d="M19 21l0 -10.15"></path><path d="M9 21v-4a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v4"></path></svg>']
                )->order(84.5);
            }

            //Expense dropdown
            if (in_array('expenses', $enabled_modules) && (auth()->user()->can('all_expense.access') || auth()->user()->can('view_own_expense'))) {
                $menu->dropdown(
                    __('expense.expenses'),
                    function ($sub) {
                        $sub->url(
                            action([\App\Http\Controllers\ExpenseController::class, 'index']),
                            __('lang_v1.list_expenses'),
                            ['icon' => '', 'active' => request()->segment(1) == 'expenses' || request()->segment(1) == 'import-expense' && request()->segment(2) == null]
                        );

                        if (auth()->user()->can('expense.add')) {
                            $sub->url(
                                action([\App\Http\Controllers\ExpenseController::class, 'create']),
                                __('expense.add_expense'),
                                ['icon' => '', 'active' => request()->segment(1) == 'expenses' && request()->segment(2) == 'create']
                            );
                        }

                        if (auth()->user()->can('expense.add') || auth()->user()->can('expense.edit')) {
                            $sub->url(
                                action([\App\Http\Controllers\ExpenseCategoryController::class, 'index']),
                                __('expense.expense_categories'),
                                ['icon' => '', 'active' => request()->segment(1) == 'expense-categories']
                            );
                        }
                    },
                    ['icon' => ' <svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M5 21v-16a2 2 0 0 1 2 -2h10a2 2 0 0 1 2 2v16l-3 -2l-2 2l-2 -2l-2 2l-2 -2l-3 2"></path>
                    <path d="M14.8 8a2 2 0 0 0 -1.8 -1h-2a2 2 0 1 0 0 4h2a2 2 0 1 1 0 4h-2a2 2 0 0 1 -1.8 -1"></path>
                    <path d="M12 6v10"></path>
                  </svg>']
                )->order(45);
            }
            //Accounts dropdown
            if (auth()->user()->can('account.access') && in_array('account', $enabled_modules)) {
                $menu->dropdown(
                    __('lang_v1.payment_accounts'),
                    function ($sub) {
                        $sub->url(
                            action([\App\Http\Controllers\AccountController::class, 'index']),
                            __('account.list_accounts'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'account']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountReportsController::class, 'balanceSheet']),
                            __('account.balance_sheet'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'balance-sheet']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountReportsController::class, 'trialBalance']),
                            __('account.trial_balance'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'trial-balance']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountController::class, 'cashFlow']),
                            __('lang_v1.cash_flow'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'cash-flow']
                        );
                        $sub->url(
                            action([\App\Http\Controllers\AccountReportsController::class, 'paymentAccountReport']),
                            __('account.payment_account_report'),
                            ['icon' => '', 'active' => request()->segment(1) == 'account' && request()->segment(2) == 'payment-account-report']
                        );
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M3 5m0 3a3 3 0 0 1 3 -3h12a3 3 0 0 1 3 3v8a3 3 0 0 1 -3 3h-12a3 3 0 0 1 -3 -3z"></path>
                    <path d="M3 10l18 0"></path>
                    <path d="M7 15l.01 0"></path>
                    <path d="M11 15l2 0"></path>
                  </svg>']
                )->order(50);
            }

            // PosInnova accounting (the paxhitestbed ledger): the same groups, items and order as
            // paxhitestbed's sidebar (Budget, then Accounting, then Accounting Reports); its nested
            // sub-groups (Reports, Transaction Mappings, Fixed Assets, Budget reports) listed in place.
            if (in_array('accounting', $enabled_modules) && \App\Ledger\Permissions::can(...\App\Ledger\Permissions::all())) {
                $ledgerIcon = '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M5 4h14a1 1 0 0 1 1 1v14a1 1 0 0 1 -1 1h-14a1 1 0 0 1 -1 -1v-14a1 1 0 0 1 1 -1z"></path>
                    <path d="M4 9h16"></path><path d="M10 4v16"></path><path d="M13 13h4"></path><path d="M13 16h4"></path>
                  </svg>';
                $ledgerGroup = function ($title, array $items, $order) use ($menu, $ledgerIcon) {
                    $allowed = array_filter($items, fn ($i) => \App\Ledger\Permissions::can(...$i[2]) && \Illuminate\Support\Facades\Route::has($i[0]));
                    if (empty($allowed)) {
                        return;
                    }
                    $menu->dropdown($title, function ($sub) use ($allowed) {
                        $path = request()->path();
                        foreach ($allowed as [$route, $label, $perms, $prefix]) {
                            $active = request()->routeIs($route) || (request()->segment(1) == 'accounting' && $prefix && str_starts_with($path, 'accounting/'.$prefix));
                            $sub->url(route($route), __($label), ['icon' => '', 'active' => $active]);
                        }
                    }, ['icon' => $ledgerIcon])->order($order);
                };
                // [route, label, permissions (any), path prefix after accounting/ that marks it active]
                $ledgerGroup(__('ledger.menu_budget'), [
                    ['ledger.budget.dashboard', 'ledger.menu_budget_dashboard', ['budget-view'], null],
                    ['ledger.budget-sheet.index', 'ledger.menu_ie_sheet', ['budget-view'], null],
                    ['ledger.daybook.index', 'ledger.menu_daybook', ['daybook-view'], null],
                    ['ledger.daybook.summary', 'ledger.menu_daybook_summary', ['daybook-view'], null],
                    ['ledger.daybook.analysis', 'ledger.menu_daybook_analysis', ['daybook-view'], null],
                    ['ledger.budget.index', 'ledger.menu_departmental_budgets', ['budget-view'], null],
                    ['ledger.budget-line.index', 'ledger.menu_budget_lines', ['budget-line-view'], null],
                    ['ledger.budget.reports.performance', 'ledger.menu_performance_report', ['budget-view'], null],
                    ['ledger.budget.reports.variance', 'ledger.menu_variance_report', ['budget-view'], null],
                    ['ledger.budget.reports.department', 'ledger.menu_department_report', ['budget-view'], null],
                    ['ledger.budget.reports.cashflow', 'ledger.menu_cashflow_projection', ['budget-view'], null],
                ], 49.9);
                $ledgerGroup(__('ledger.menu_accounting'), [
                    ['ledger.chart-of-accounts.index', 'ledger.menu_chart_of_accounts', ['chart-of-accounts-view'], 'chart-of-accounts'],
                    ['ledger.fiscal-years.index', 'ledger.menu_fiscal_years', ['accounting-period-view'], 'fiscal-years'],
                    ['ledger.journal-entries.index', 'ledger.menu_journal_entries', ['journal-entry-view'], 'journal-entries'],
                    ['ledger.ledger-health', 'ledger.menu_ledger_health', ['transaction-mapping-view', 'general-ledger-view'], 'ledger-health'],
                    ['ledger.general-ledger.index', 'ledger.menu_general_ledger', ['general-ledger-view'], null],
                    ['ledger.general-ledger.trial-balance', 'ledger.menu_trial_balance', ['trial-balance-view'], 'general-ledger/trial-balance'],
                    ['ledger.mappings.settings', 'ledger.menu_mapping_settings', ['transaction-mapping-settings'], 'mappings/settings'],
                    ['ledger.cash-accounts', 'ledger.menu_cash_accounts', ['transaction-mapping-settings'], 'cash-accounts'],
                    ['ledger.mappings.transactions', 'ledger.menu_view_transactions', ['transaction-mapping-view'], 'mappings/transactions'],
                    ['ledger.fixed-assets.index', 'ledger.menu_asset_register', ['fixed-asset-list'], null],
                    ['ledger.fixed-asset-categories.index', 'ledger.menu_asset_categories', ['fixed-asset-list'], 'fixed-asset-categories'],
                    ['ledger.fixed-assets.register', 'ledger.menu_asset_report', ['fixed-asset-list'], null],
                    ['ledger.fixed-assets.depreciation-report', 'ledger.menu_depreciation_report', ['fixed-asset-list'], null],
                    ['ledger.bank-reconciliation.index', 'ledger.menu_bank_reconciliation', ['bank-reconciliation-list'], 'bank-reconciliation'],
                    ['ledger.recurring-entries.index', 'ledger.menu_recurring_entries', ['recurring-entry-list'], 'recurring-entries'],
                    ['ledger.year-end-closing.index', 'ledger.menu_year_end_closing', ['year-end-closing-list'], 'year-end-closing'],
                ], 50.5);
                // paxhitestbed's "Income & Expense" (Account): income recorded by the accountant, beside the
                // POS's own expenses and supplier bills (purchases), so the accountant finds them where they learned to
                $ledgerGroup(__('ledger.menu_income_expense'), [
                    ['ledger.income.index', 'ledger.menu_income_list', ['income-view', 'income-create', 'income-edit', 'income-delete'], 'income'],
                    ['ledger.income-category.index', 'ledger.menu_income_category', ['income-category-view', 'income-category-create', 'income-category-edit', 'income-category-delete'], 'income-category'],
                    ['expenses.index', 'ledger.menu_expense_list', ['all_expense.access', 'view_own_expense'], null],
                    ['expense-categories.index', 'ledger.menu_expense_category', ['all_expense.access', 'view_own_expense'], null],
                    ['purchases.index', 'ledger.menu_supplier_bills', ['purchase.view', 'view_own_purchase'], null],
                    ['ledger.accounting-reports.payables-aging', 'ledger.menu_payables_aging', ['accounting-report-view'], 'accounting-reports/payables-aging'],
                ], 50.45);
                $ledgerGroup(__('ledger.menu_accounting_reports'), [
                    ['ledger.accounting-reports.index', 'ledger.menu_reports_dashboard', ['accounting-report-view'], null],
                    ['ledger.accounting-reports.receivables-aging', 'ledger.menu_receivables_aging', ['accounting-report-view'], 'accounting-reports/receivables-aging'],
                    ['ledger.accounting-reports.payables-aging', 'ledger.menu_payables_aging', ['accounting-report-view'], 'accounting-reports/payables-aging'],
                    ['ledger.accounting-reports.cash-flow-statement', 'ledger.menu_cash_flow_statement', ['accounting-report-view', 'cash-flow-view'], 'accounting-reports/cash-flow'],
                    ['ledger.accounting-reports.budget-vs-actual', 'ledger.menu_budget_vs_actual', ['accounting-report-view', 'budget-view'], 'accounting-reports/budget-vs-actual'],
                    ['ledger.accounting-reports.financial-health', 'ledger.menu_financial_health', ['accounting-report-view'], 'accounting-reports/financial-health'],
                ], 50.6);
            }

            //Reports dropdown
            if (auth()->user()->can('purchase_n_sell_report.view') || auth()->user()->can('contacts_report.view')
                || auth()->user()->can('stock_report.view') || auth()->user()->can('tax_report.view')
                || auth()->user()->can('trending_product_report.view') || auth()->user()->can('sales_representative.view') || auth()->user()->can('register_report.view')
                || auth()->user()->can('shift_report.view')
                || (in_array('hospital', $enabled_modules) && auth()->user()->can('hospital_report.dashboard'))
                || auth()->user()->can('expense_report.view')) {
                $menu->dropdown(
                    __('report.reports'),
                    function ($sub) use ($enabled_modules, $is_admin) {
                        // PosInnova: the dashboards (AnalyticsController), first in the list
                        if (\App\Analytics\Dashboards\Registry::available(auth()->user(), session('user.business_id'))) {
                            $sub->url(
                                url('dashboards'),
                                __('dash.menu'),
                                ['icon' => '', 'active' => request()->segment(1) == 'dashboards']
                            );
                        }
                        if (in_array('hospital', $enabled_modules) && auth()->user()->can('hospital_report.dashboard')) {
                            $sub->url(
                                action([\App\Http\Controllers\HospitalReportController::class, 'dashboard']),
                                __('lang_v1.hospital_dashboard'),
                                ['icon' => '', 'active' => request()->segment(2) == 'hospital']
                            );
                        }
                        // PosInnova: how to use the reports (ReportGuideController), for everyone who sees a report
                        if (! empty(\App\Utils\ReportGuide::available(auth()->user()))) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportGuideController::class, 'index']),
                                __('rguide.menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'guide']
                            );
                        }
                        // PosInnova: the periodic reviews delivered to the client (BusinessReviewController)
                        if (auth()->user()->can('profit_loss_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\BusinessReviewController::class, 'monthEnd']),
                                __('control.menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'month-end']
                            );
                            $sub->url(
                                action([\App\Http\Controllers\BusinessReviewController::class, 'growth']),
                                __('growth.menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'growth']
                            );
                        }
                        if (auth()->user()->can('profit_loss_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\BusinessReviewController::class, 'insights']),
                                __('insights.menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'business-insights']
                            );
                        }
                        if (auth()->user()->can('profit_loss_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\BusinessReviewController::class, 'financial']),
                                __('review.fin_menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'financial-summary']
                            );
                        }
                        if (auth()->user()->can('inventory_count.view') || auth()->user()->can('inventory_count.create') || auth()->user()->can('stock_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\BusinessReviewController::class, 'stockControl']),
                                __('review.sc_menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'stock-control']
                            );
                        }
                        if (auth()->user()->can('stock_report.view') || auth()->user()->can('purchase.create') || auth()->user()->can('product.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\BusinessReviewController::class, 'stockActions']),
                                __('remind.page_menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'stock-to-act-on']
                            );
                        }
                        if (auth()->user()->can('profit_loss_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getProfitLoss']),
                                __('report.profit_loss'),
                                ['icon' => '', 'active' => request()->segment(2) == 'profit-loss']
                            );
                        }
                        if (config('constants.show_report_606') == true) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'purchaseReport']),
                                'Report 606 (' . __('lang_v1.purchase') . ')',
                                ['icon' => '', 'active' => request()->segment(2) == 'purchase-report']
                            );
                        }
                        if (config('constants.show_report_607') == true) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'saleReport']),
                                'Report 607 (' . __('business.sale') . ')',
                                ['icon' => '', 'active' => request()->segment(2) == 'sale-report']
                            );
                        }
                        if ((in_array('purchases', $enabled_modules) || in_array('add_sale', $enabled_modules) || in_array('pos_sale', $enabled_modules)) && auth()->user()->can('purchase_n_sell_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getPurchaseSell']),
                                __('report.purchase_sell_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'purchase-sell']
                            );
                        }

                        if (auth()->user()->can('tax_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getTaxReport']),
                                __('report.tax_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'tax-report']
                            );
                        }
                        if (auth()->user()->can('contacts_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getCustomerSuppliers']),
                                __('report.contacts'),
                                ['icon' => '', 'active' => request()->segment(2) == 'customer-supplier']
                            );
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getCustomerGroup']),
                                __('lang_v1.customer_groups_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'customer-group']
                            );
                            // PosInnova: what customers buy (CustomerBuyingController)
                            $sub->url(
                                action([\App\Http\Controllers\CustomerBuyingController::class, 'report']),
                                __('buying.menu'),
                                ['icon' => '', 'active' => request()->segment(2) == 'customer-products']
                            );
                        }
                        if (auth()->user()->can('stock_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getStockReport']),
                                __('report.stock_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'stock-report']
                            );
                            if (auth()->user()->can('report.stock_details')) {
                                // PosInnova: all places checked at once, and put right (StockHealthController)
                                $sub->url(url('/reports/check-stock'), __('stockbook.h_title'), ['icon' => '', 'active' => request()->segment(2) == 'check-stock']);
                            }
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getProductsPriceList']),
                                __('lang_v1.products_price_list'),
                                ['icon' => '', 'active' => request()->segment(2) == 'products-price-list']
                            );
                            if (session('business.enable_product_expiry') == 1) {
                                $sub->url(
                                    action([\App\Http\Controllers\ReportController::class, 'getStockExpiryReport']),
                                    __('report.stock_expiry_report'),
                                    ['icon' => '', 'active' => request()->segment(2) == 'stock-expiry']
                                );
                            }
                            if (session('business.enable_lot_number') == 1) {
                                $sub->url(
                                    action([\App\Http\Controllers\ReportController::class, 'getLotReport']),
                                    __('lang_v1.lot_report'),
                                    ['icon' => '', 'active' => request()->segment(2) == 'lot-report']
                                );
                            }

                            if (in_array('stock_adjustment', $enabled_modules)) {
                                $sub->url(
                                    action([\App\Http\Controllers\ReportController::class, 'getStockAdjustmentReport']),
                                    __('report.stock_adjustment_report'),
                                    ['icon' => '', 'active' => request()->segment(2) == 'stock-adjustment-report']
                                );
                            }

                            if (auth()->user()->can('department_issue.view_report') && \App\Utils\ClinicSettings::sectionOn(request()->session()->get('user.business_id'), 'departments')) {
                                $sub->url(
                                    action([\App\Http\Controllers\DepartmentIssueReportController::class, 'index']),
                                    __('lang_v1.department_issue_report'),
                                    ['icon' => '', 'active' => request()->segment(2) == 'department-issue' && request()->segment(1) == 'reports']
                                );
                            }
                        }

                        if (auth()->user()->can('trending_product_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getTrendingProducts']),
                                __('report.trending_products'),
                                ['icon' => '', 'active' => request()->segment(2) == 'trending-products']
                            );
                        }

                        if (auth()->user()->can('purchase_n_sell_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'itemsReport']),
                                __('lang_v1.items_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'items-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getproductPurchaseReport']),
                                __('lang_v1.product_purchase_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'product-purchase-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getproductSellReport']),
                                __('lang_v1.product_sell_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'product-sell-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'purchasePaymentReport']),
                                __('lang_v1.purchase_payment_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'purchase-payment-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'sellPaymentReport']),
                                __('lang_v1.sell_payment_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'sell-payment-report']
                            );
                        }
                        if (in_array('expenses', $enabled_modules) && auth()->user()->can('expense_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getExpenseReport']),
                                __('report.expense_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'expense-report']
                            );
                        }
                        if (auth()->user()->can('register_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getRegisterReport']),
                                __('report.register_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'register-report']
                            );
                        }
                        if (session('business.enable_shift') && auth()->user()->can('shift_report.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getShiftSummaryReport']),
                                __('lang_v1.shift_summary_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'shift-summary']
                            );
                        }
                        if (auth()->user()->can('sales_representative.view')) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getSalesRepresentativeReport']),
                                __('report.sales_representative'),
                                ['icon' => '', 'active' => request()->segment(2) == 'sales-representative-report']
                            );
                        }
                        if (auth()->user()->can('purchase_n_sell_report.view') && in_array('tables', $enabled_modules)) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getTableReport']),
                                __('restaurant.table_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'table-report']
                            );
                        }

                        if (auth()->user()->can('tax_report.view') && !empty(config('constants.enable_gst_report_india'))) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'gstSalesReport']),
                                __('lang_v1.gst_sales_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'gst-sales-report']
                            );

                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'gstPurchaseReport']),
                                __('lang_v1.gst_purchase_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'gst-purchase-report']
                            );
                        }

                        if (auth()->user()->can('sales_representative.view') && in_array('service_staff', $enabled_modules)) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'getServiceStaffReport']),
                                __('restaurant.service_staff_report'),
                                ['icon' => '', 'active' => request()->segment(2) == 'service-staff-report']
                            );
                        }

                        if ($is_admin) {
                            $sub->url(
                                action([\App\Http\Controllers\ReportController::class, 'activityLog']),
                                __('lang_v1.activity_log'),
                                ['icon' => '', 'active' => request()->segment(2) == 'activity-log']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M8 5h-2a2 2 0 0 0 -2 2v12a2 2 0 0 0 2 2h5.697"></path>
                    <path d="M18 14v4h4"></path>
                    <path d="M18 11v-4a2 2 0 0 0 -2 -2h-2"></path>
                    <path d="M8 3m0 2a2 2 0 0 1 2 -2h2a2 2 0 0 1 2 2v0a2 2 0 0 1 -2 2h-2a2 2 0 0 1 -2 -2z"></path>
                    <path d="M18 18m-4 0a4 4 0 1 0 8 0a4 4 0 1 0 -8 0"></path>
                    <path d="M8 11h4"></path>
                    <path d="M8 15h3"></path>
                  </svg>', 'id' => 'tour_step8']
                )->order(55);
            }

            //Backup menu - PosInnova: business Admins (and superadmin) only
            if (auth()->check() && (auth()->user()->can('superadmin') || auth()->user()->hasRole('Admin#'.request()->session()->get('user.business_id')))) {
                $menu->url(action([\App\Http\Controllers\BackUpController::class, 'index']), __('lang_v1.backup'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                <path d="M12 18.004h-5.343c-2.572 -.004 -4.657 -2.011 -4.657 -4.487c0 -2.475 2.085 -4.482 4.657 -4.482c.393 -1.762 1.794 -3.2 3.675 -3.773c1.88 -.572 3.956 -.193 5.444 1c1.488 1.19 2.162 3.007 1.77 4.769h.99c1.38 0 2.57 .811 3.128 1.986"></path>
                <path d="M19 22v-6"></path>
                <path d="M22 19l-3 -3l-3 3"></path>
              </svg>', 'active' => request()->segment(1) == 'backup'])->order(60);
            }

            //Modules menu
            if (auth()->user()->can('manage_modules')) {
                $menu->url(action([\App\Http\Controllers\Install\ModulesController::class, 'index']), __('lang_v1.modules'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
              <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
              <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
              <path d="M12 4l-8 4l8 4l8 -4l-8 -4"></path>
              <path d="M4 12l8 4l8 -4"></path>
              <path d="M4 16l8 4l8 -4"></path>
            </svg>', 'active' => request()->segment(1) == 'manage-modules'])->order(60);
            }

            //Booking menu
            if (in_array('booking', $enabled_modules) && (auth()->user()->can('crud_all_bookings') || auth()->user()->can('crud_own_bookings'))) {
                $menu->url(action([\App\Http\Controllers\Restaurant\BookingController::class, 'index']), __('restaurant.bookings'), ['icon' => '<svg  xmlns="http://www.w3.org/2000/svg"  width="24"  height="24"  viewBox="0 0 24 24"  fill="none"  stroke="currentColor"  stroke-width="2"  stroke-linecap="round"  stroke-linejoin="round"  class="icon icon-tabler icons-tabler-outline icon-tabler-calendar-check"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M11.5 21h-5.5a2 2 0 0 1 -2 -2v-12a2 2 0 0 1 2 -2h12a2 2 0 0 1 2 2v6" /><path d="M16 3v4" /><path d="M8 3v4" /><path d="M4 11h16" /><path d="M15 19l2 2l4 -4" /></svg>', 'active' => request()->segment(1) == 'bookings'])->order(65);
            }

            //Kitchen menu
            if (in_array('kitchen', $enabled_modules)) {
                $menu->url(action([\App\Http\Controllers\Restaurant\KitchenController::class, 'index']), __('restaurant.kitchen'), ['icon' => '<svg  xmlns="http://www.w3.org/2000/svg"  width="24"  height="24"  viewBox="0 0 24 24"  fill="none"  stroke="currentColor"  stroke-width="2"  stroke-linecap="round"  stroke-linejoin="round"  class="icon icon-tabler icons-tabler-outline icon-tabler-flame"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M12 12c2 -2.96 0 -7 -1 -8c0 3.038 -1.773 4.741 -3 6c-1.226 1.26 -2 3.24 -2 5a6 6 0 1 0 12 0c0 -1.532 -1.056 -3.94 -2 -5c-1.786 3 -2.791 3 -4 2z" /></svg>', 'active' => request()->segment(1) == 'modules' && request()->segment(2) == 'kitchen'])->order(70);
            }

            //Service Staff menu
            if (in_array('service_staff', $enabled_modules)) {
                $menu->url(action([\App\Http\Controllers\Restaurant\OrderController::class, 'index']), __('restaurant.orders'), ['icon' => '<svg  xmlns="http://www.w3.org/2000/svg"  width="24"  height="18"  viewBox="0 0 24 24"  fill="none"  stroke="currentColor"  stroke-width="2"  stroke-linecap="round"  stroke-linejoin="round"  class="icon icon-tabler icons-tabler-outline icon-tabler-baseline-density-medium"><path stroke="none" d="M0 0h24v24H0z" fill="none"/><path d="M4 20h16" /><path d="M4 12h16" /><path d="M4 4h16" /></svg>', 'active' => request()->segment(1) == 'modules' && request()->segment(2) == 'orders'])->order(75);
            }

            //Notification template menu
            if (auth()->user()->can('send_notifications')) {
                $menu->url(action([\App\Http\Controllers\NotificationTemplateController::class, 'index']), __('lang_v1.notification_templates'), ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M3 7a2 2 0 0 1 2 -2h14a2 2 0 0 1 2 2v10a2 2 0 0 1 -2 2h-14a2 2 0 0 1 -2 -2v-10z"></path>
                    <path d="M3 7l9 6l9 -6"></path>
                  </svg>', 'active' => request()->segment(1) == 'notification-templates'])->order(80);
            }

            //Settings Dropdown
            if (auth()->user()->can('business_settings.access') ||
                auth()->user()->can('barcode_settings.access') ||
                auth()->user()->can('invoice_settings.access') ||
                auth()->user()->can('tax_rate.view') ||
                auth()->user()->can('tax_rate.create') ||
                auth()->user()->can('shift_settings.access') ||
                auth()->user()->can('access_package_subscriptions')) {
                $menu->dropdown(
                    __('business.settings'),
                    function ($sub) use ($enabled_modules) {
                        if (auth()->user()->can('business_settings.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\BusinessController::class, 'getBusinessSettings']),
                                __('business.business_settings'),
                                ['icon' => '', 'active' => request()->segment(1) == 'business', 'id' => 'tour_step2']
                            );
                            $sub->url(
                                action([\App\Http\Controllers\BusinessLocationController::class, 'index']),
                                __('business.business_locations'),
                                ['icon' => '', 'active' => request()->segment(1) == 'business-location']
                            );
                            //PosInnova: receipts and payments to customers on WhatsApp
                            $sub->url(
                                action([\App\Http\Controllers\CustomerWhatsAppController::class, 'index']),
                                __('custwa.menu'),
                                ['icon' => '', 'active' => request()->segment(1) == 'whatsapp-receipts']
                            );
                        }
                        //PosInnova: Repair payments, business Admins only
                        if (auth()->user()->can('superadmin') || auth()->user()->hasRole('Admin#'.request()->session()->get('user.business_id'))) {
                            $sub->url(
                                action([\App\Http\Controllers\PaymentRepairController::class, 'index']),
                                __('lang_v1.payment_repair'),
                                ['icon' => '', 'active' => request()->segment(1) == 'payment-repair']
                            );
                        }
                        //PosInnova: connection to the diocesan / body console (EdutrustPay)
                        if (\App\Http\Controllers\EdutrustPayController::allowed()) {
                            $sub->url(
                                action([\App\Http\Controllers\EdutrustPayController::class, 'index']),
                                \App\Http\Controllers\EdutrustPayController::word((int) auth()->user()->business_id, 'menu'),
                                ['icon' => '', 'active' => request()->segment(1) == 'diocesan-console']
                            );
                        }
                        if (auth()->user()->can('invoice_settings.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\InvoiceSchemeController::class, 'index']),
                                __('invoice.invoice_settings'),
                                ['icon' => '', 'active' => in_array(request()->segment(1), ['invoice-schemes', 'invoice-layouts'])]
                            );
                        }
                        if (auth()->user()->can('barcode_settings.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\BarcodeController::class, 'index']),
                                __('barcode.barcode_settings'),
                                ['icon' => '', 'active' => request()->segment(1) == 'barcodes']
                            );
                        }
                        if (auth()->user()->can('access_printers')) {
                            $sub->url(
                                action([\App\Http\Controllers\PrinterController::class, 'index']),
                                __('printer.receipt_printers'),
                                ['icon' => '', 'active' => request()->segment(1) == 'printers']
                            );
                        }

                        if (auth()->user()->can('tax_rate.view') || auth()->user()->can('tax_rate.create')) {
                            $sub->url(
                                action([\App\Http\Controllers\TaxRateController::class, 'index']),
                                __('tax_rate.tax_rates'),
                                ['icon' => '', 'active' => request()->segment(1) == 'tax-rates']
                            );
                        }

                        if (auth()->user()->can('shift_settings.access')) {
                            $sub->url(
                                action([\App\Http\Controllers\ShiftSettingController::class, 'index']),
                                __('lang_v1.shift_settings'),
                                ['icon' => '', 'active' => request()->segment(1) == 'shift-settings']
                            );
                        }

                        if (in_array('tables', $enabled_modules) && auth()->user()->can('access_tables')) {
                            $sub->url(
                                action([\App\Http\Controllers\Restaurant\TableController::class, 'index']),
                                __('restaurant.tables'),
                                ['icon' => '', 'active' => request()->segment(1) == 'modules' && request()->segment(2) == 'tables']
                            );
                        }

                        if (in_array('modifiers', $enabled_modules) && (auth()->user()->can('product.view') || auth()->user()->can('product.create'))) {
                            $sub->url(
                                action([\App\Http\Controllers\Restaurant\ModifierSetsController::class, 'index']),
                                __('restaurant.modifiers'),
                                ['icon' => '', 'active' => request()->segment(1) == 'modules' && request()->segment(2) == 'modifiers']
                            );
                        }

                        if (in_array('types_of_service', $enabled_modules) && auth()->user()->can('access_types_of_service')) {
                            $sub->url(
                                action([\App\Http\Controllers\TypesOfServiceController::class, 'index']),
                                __('lang_v1.types_of_service'),
                                ['icon' => '', 'active' => request()->segment(1) == 'types-of-service']
                            );
                        }
                    },
                    ['icon' => '<svg aria-hidden="true" class="tw-size-5 tw-shrink-0" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path stroke="none" d="M0 0h24v24H0z" fill="none"></path>
                    <path d="M10.325 4.317c.426 -1.756 2.924 -1.756 3.35 0a1.724 1.724 0 0 0 2.573 1.066c1.543 -.94 3.31 .826 2.37 2.37a1.724 1.724 0 0 0 1.065 2.572c1.756 .426 1.756 2.924 0 3.35a1.724 1.724 0 0 0 -1.066 2.573c.94 1.543 -.826 3.31 -2.37 2.37a1.724 1.724 0 0 0 -2.572 1.065c-.426 1.756 -2.924 1.756 -3.35 0a1.724 1.724 0 0 0 -2.573 -1.066c-1.543 .94 -3.31 -.826 -2.37 -2.37a1.724 1.724 0 0 0 -1.065 -2.572c-1.756 -.426 -1.756 -2.924 0 -3.35a1.724 1.724 0 0 0 1.066 -2.573c-.94 -1.543 .826 -3.31 2.37 -2.37c1 .608 2.296 .07 2.572 -1.065z"></path>
                    <path d="M9 12a3 3 0 1 0 6 0a3 3 0 0 0 -6 0"></path>
                  </svg>', 'id' => 'tour_step3']
                )->order(85);
            }

            //PosInnova: hospital area headings, only for areas holding at least one entry
            if ($hosp) {
                $orders = collect($menu->getItems())->map(function ($i) {
                    return (float) $i->order;
                });
                foreach ([[5.10, 5.20, 'clinic.menu_front_desk'], [5.20, 5.30, 'clinic.menu_clinical'], [5.30, 5.35, 'clinic.menu_billing'], [5.35, 5.40, 'clinic.menu_reports'],
                    [5.40, 5.90, 'clinic.menu_pharmacy'], [5.90, 1000, 'clinic.menu_admin'], ] as [$from, $to, $key]) {
                    if ($orders->contains(function ($o) use ($from, $to) {
                        return $o > $from && $o < $to;
                    })) {
                        $menu->addHeader(__($key), $from);
                    }
                }
            }
        });

        //Add menus from modules
        $moduleUtil = new ModuleUtil;
        $moduleUtil->getModuleData('modifyAdminMenu');

        return $next($request);
    }
}
