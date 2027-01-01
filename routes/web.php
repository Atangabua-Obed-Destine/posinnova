<?php

use App\Http\Controllers\AccountController;
use App\Http\Controllers\AccountReportsController;
use App\Http\Controllers\AccountTypeController;
// use App\Http\Controllers\Auth;
use App\Http\Controllers\BackUpController;
use App\Http\Controllers\BarcodeController;
use App\Http\Controllers\BrandController;
use App\Http\Controllers\BusinessController;
use App\Http\Controllers\BusinessLocationController;
use App\Http\Controllers\CashRegisterController;
use App\Http\Controllers\CategoryController;
use App\Http\Controllers\CombinedPurchaseReturnController;
use App\Http\Controllers\ContactController;
use App\Http\Controllers\CustomerGroupController;
use App\Http\Controllers\DashboardConfiguratorController;
use App\Http\Controllers\DiscountController;
use App\Http\Controllers\DocumentAndNoteController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\GroupTaxController;
use App\Http\Controllers\HomeController;
use App\Http\Controllers\ImportOpeningStockController;
use App\Http\Controllers\ImportProductsController;
use App\Http\Controllers\ImportSalesController;
use App\Http\Controllers\Install;
use App\Http\Controllers\InvoiceLayoutController;
use App\Http\Controllers\InvoiceSchemeController;
use App\Http\Controllers\LabelsController;
use App\Http\Controllers\LedgerDiscountController;
use App\Http\Controllers\LocationSettingsController;
use App\Http\Controllers\ManageUserController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\NotificationTemplateController;
use App\Http\Controllers\OpeningStockController;
use App\Http\Controllers\PrinterController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\PurchaseController;
use App\Http\Controllers\PurchaseOrderController;
use App\Http\Controllers\PurchaseRequisitionController;
use App\Http\Controllers\PurchaseReturnController;
use App\Http\Controllers\ReportController;
use App\Http\Controllers\Restaurant;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SalesCommissionAgentController;
use App\Http\Controllers\SalesOrderController;
use App\Http\Controllers\SellController;
use App\Http\Controllers\SellingPriceGroupController;
use App\Http\Controllers\SellPosController;
use App\Http\Controllers\SellReturnController;
use App\Http\Controllers\StockAdjustmentController;
use App\Http\Controllers\StockTransferController;
use App\Http\Controllers\DepartmentController;
use App\Http\Controllers\DepartmentIssueController;
use App\Http\Controllers\DepartmentIssueReportController;
use App\Http\Controllers\TaxonomyController;
use App\Http\Controllers\TaxRateController;
use App\Http\Controllers\TransactionPaymentController;
use App\Http\Controllers\TypesOfServiceController;
use App\Http\Controllers\UnitController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\VariationTemplateController;
use App\Http\Controllers\WarrantyController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| Here is where you can register web routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| contains the "web" middleware group. Now create something great!
|
*/

include_once 'install_r.php';

Route::middleware(['setData'])->group(function () {
    Route::get('/', function () {
        // a business's own sub-address: its sign-in page (or the app when signed in)
        if ($host = \App\Utils\BusinessHost::business(request())) {
            // its own domain name, a clinic with its public page on: visitors see the booking page
            if (! auth()->check() && \App\Utils\BusinessHost::onCustomDomain(request())
                && ($b = \App\Business::find($host['id'])) && \App\Http\Controllers\ClinicPublicController::available($b)) {
                return app(\App\Http\Controllers\ClinicPublicController::class)->show(request(), $host['slug']);
            }
            // its own domain name, a hotel with its website open: visitors see the hotel
            if (! auth()->check() && \App\Utils\BusinessHost::onCustomDomain(request()) && \App\Utils\HotelSite::available(\App\Business::find($host['id']))) {
                return app(\App\Http\Controllers\HotelSiteController::class)->show(request(), $host['slug']);
            }

            return redirect(auth()->check() ? '/home' : '/login');
        }
        // an installation with a default business (DEFAULT_BUSINESS in .env) opens that business's sign-in page
        if (! auth()->check() && ($biz = \App\Utils\LoginBusiness::defaultBusiness())) {
            return redirect()->route('business.login', $biz['slug']);
        }

        // PosInnova: a Business Lite on its phone, still signed in: its shop, not the presentation page
        if (auth()->check() && ! request()->query() && \App\Utils\PhoneShop::byDefault(auth()->user(), auth()->user()->business_id)) {
            return redirect('/home');
        }

        // PosInnova: the landing page, once the administrator switched it on
        if (\App\Http\Controllers\PlanController::landingOn()) {
            return app(\App\Http\Controllers\PlanController::class)->landing(request());
        }

        return view('welcome');
    });

    // Business Plus: ask for a quotation, and the quotation itself (its client opens it by its link)
    Route::get('/business-plus', [\App\Http\Controllers\PlanController::class, 'ask'])->name('plus.ask');
    Route::post('/business-plus', [\App\Http\Controllers\PlanController::class, 'store'])->middleware('throttle:8,10,business-plus-send');
    Route::prefix('offer/{token}')->where(['token' => '[a-z0-9]{32}'])->group(function () {
        Route::get('/', [\App\Http\Controllers\PlanController::class, 'quote']);
        Route::post('/answer', [\App\Http\Controllers\PlanController::class, 'answer'])->middleware('throttle:10,1,answer-send');
        Route::post('/pay', [\App\Http\Controllers\PlanController::class, 'pay'])->middleware('throttle:10,1,pay-send');
        Route::get('/pay/{ref}', [\App\Http\Controllers\PlanController::class, 'payStatus'])->where('ref', 'quo[0-9]+-[a-z0-9]+')->middleware('throttle:60,1,pay');
        Route::get('/pdf', [\App\Http\Controllers\PlanController::class, 'pdf'])->middleware('throttle:30,1,pdf');
    });

    Auth::routes();
    // PosInnova: businesses sign up at /business/register; Laravel's own /register page (auth.register) was never
    // used and failed with an error for anyone who typed it — send them to the real sign-up.
    Route::get('register', fn () => redirect()->route('business.getRegister'))->name('register');

    // the patient portal's short address: /p/{clinic's web name} -> that clinic's portal sign-in
    Route::get('/p/{slug}', fn ($slug) => \App\Utils\PortalClinic::bySlug($slug)
        ? redirect()->route('portal.login', ['c' => $slug]) : redirect()->route('portal.login'))->name('portal.short');

    // PosInnova as an app (PWA): each business installs as itself (its name, colour and logo as the icon)
    Route::get('/app.webmanifest', [\App\Http\Controllers\PwaController::class, 'manifest'])->name('pwa.manifest');
    Route::get('/app-icon/{slug}/{size}.png', [\App\Http\Controllers\PwaController::class, 'icon'])->where('size', '[0-9]+')->name('pwa.icon');
    Route::get('/offline', [\App\Http\Controllers\PwaController::class, 'offline'])->name('pwa.offline');

    // the hire of a hall: the customer's page, by its secret link (App\Utils\Halls)
    Route::get('/hall/{token}', [\App\Http\Controllers\HallPublicController::class, 'show'])->where('token', '[a-z0-9]{32}')->middleware('throttle:60,1,hall')->name('hall.public');
    Route::get('/hall/book/{slug}', [\App\Http\Controllers\HallPublicController::class, 'ask'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1,hall-book')->name('hall.book');
    Route::get('/hall/book/{slug}/free', [\App\Http\Controllers\HallPublicController::class, 'free'])->where('slug', '[a-z0-9-]+')->middleware('throttle:60,1,hall-book-free');
    Route::post('/hall/book/{slug}', [\App\Http\Controllers\HallPublicController::class, 'send'])->where('slug', '[a-z0-9-]+')->middleware('throttle:10,10,hall-book-send');
    Route::post('/hall/{token}/accept', [\App\Http\Controllers\HallPublicController::class, 'accept'])->where('token', '[a-z0-9]{32}')->middleware('throttle:10,1,hall-accept-send');

    // a hotel's website (App\Utils\HotelSite): rooms, prices, what is free, booking
    Route::prefix('h/{slug}')->where(['slug' => '[a-z0-9-]+', 'token' => '[a-z0-9]{32}'])->group(function () {
        $H = \App\Http\Controllers\HotelSiteController::class;
        Route::get('/', [$H, 'show'])->name('hotel-site.show');
        Route::get('/free', [$H, 'free'])->middleware('throttle:60,1,free');
        Route::post('/book', [$H, 'book'])->middleware('throttle:10,10,book-send');
        Route::get('/r/{token}', [$H, 'reservation'])->name('hotel-site.booking');
        Route::post('/r/{token}/paid', [$H, 'paid'])->middleware('throttle:10,1,r-paid-send');
        Route::post('/r/{token}/cancel', [$H, 'cancel'])->middleware('throttle:10,1,r-cancel-send');
        Route::get('/{part}', [$H, 'part'])->whereIn('part', ['rooms', 'menu', 'gym', 'pressing', 'halls', 'contact']);
    });

    // each business's own staff sign-in page (its logo, name and colours; remembered on that computer)
    Route::get('/b/{slug}', [\App\Http\Controllers\Auth\LoginController::class, 'showBusinessLogin'])->name('business.login');

    Route::get('/business/register', [BusinessController::class, 'getRegister'])->name('business.getRegister');
    Route::post('/business/register', [BusinessController::class, 'postRegister'])->name('business.postRegister');
    Route::post('/business/register/check-username', [BusinessController::class, 'postCheckUsername'])->name('business.postCheckUsername');
    Route::post('/business/register/check-email', [BusinessController::class, 'postCheckEmail'])->name('business.postCheckEmail');

    // I-NNOVA POS installation, last step: the one-time link printed by php artisan innova:install
    Route::get('/setup/{token}', [\App\Http\Controllers\InnovaSetupController::class, 'show'])->name('innova.setup');
    Route::post('/setup/{token}', [\App\Http\Controllers\InnovaSetupController::class, 'store'])->middleware('throttle:10,1,setup-send')->name('innova.setup.store');

    Route::get('/invoice/{token}', [SellPosController::class, 'showInvoice'])
        ->name('show_invoice');
    Route::get('/quote/{token}', [SellPosController::class, 'showInvoice'])
        ->name('show_quote');

    Route::get('/pay/{token}', [SellPosController::class, 'invoicePayment'])
        ->name('invoice_payment');
    Route::post('/confirm-payment/{id}', [SellPosController::class, 'confirmPayment'])
        ->name('confirm_payment');
});

//Routes for authenticated users only
Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone', 'WarehouseNeverSells', 'AdminSidebarMenu', 'CheckUserLogin'])->group(function () {
    Route::get('pos/payment/{id}', [SellPosController::class, 'edit'])->name('edit-pos-payment');
    Route::get('service-staff-availability', [SellPosController::class, 'showServiceStaffAvailibility']);
    Route::get('pause-resume-service-staff-timer/{user_id}', [SellPosController::class, 'pauseResumeServiceStaffTimer']);
    Route::get('mark-as-available/{user_id}', [SellPosController::class, 'markAsAvailable']);

    Route::resource('purchase-requisition', PurchaseRequisitionController::class)->except(['edit', 'update']);
    Route::post('/get-requisition-products', [PurchaseRequisitionController::class, 'getRequisitionProducts'])->name('get-requisition-products');
    Route::get('/get-purchase-requisition-product-row/{variation_id}', [PurchaseRequisitionController::class, 'getProductRow'])->name('get-purchase-requisition-product-row');
    Route::get('get-purchase-requisitions/{location_id}', [PurchaseRequisitionController::class, 'getPurchaseRequisitions']);
    Route::get('get-purchase-requisition-lines/{purchase_requisition_id}', [PurchaseRequisitionController::class, 'getPurchaseRequisitionLines']);

    Route::get('/sign-in-as-user/{id}', [ManageUserController::class, 'signInAsUser'])->name('sign-in-as-user');

    // PosInnova: the shop on a telephone (App\Utils\PhoneShop), what a Business Lite opens on a phone
    Route::prefix('simple')->group(function () {
        Route::get('/', [\App\Http\Controllers\SimpleController::class, 'index'])->name('simple');
        Route::get('/data', [\App\Http\Controllers\SimpleController::class, 'data']);
        Route::get('/find', [\App\Http\Controllers\SimpleController::class, 'find']);
        Route::get('/week', [\App\Http\Controllers\SimpleController::class, 'week']);
        Route::get('/status', [\App\Http\Controllers\SimpleController::class, 'status']);
        Route::get('/full', [\App\Http\Controllers\SimpleController::class, 'full']);
        Route::get('/receipt/{id}', [\App\Http\Controllers\SimpleController::class, 'receipt'])->whereNumber('id');
        Route::post('/lang', [\App\Http\Controllers\SimpleController::class, 'lang']);
        Route::post('/place', [\App\Http\Controllers\SimpleController::class, 'place']);
        Route::post('/{what}', [\App\Http\Controllers\SimpleController::class, 'save'])->whereIn('what', ['sale', 'spend', 'buy', 'paid', 'product', 'undo', 'helper']);
    });

    Route::get('/home', [HomeController::class, 'index'])->name('home');
    Route::get('/home/get-totals', [HomeController::class, 'getTotals']);
    Route::get('/home/product-stock-alert', [HomeController::class, 'getProductStockAlert']);
    Route::get('/home/purchase-payment-dues', [HomeController::class, 'getPurchasePaymentDues']);
    Route::get('/home/sales-payment-dues', [HomeController::class, 'getSalesPaymentDues']);
    Route::post('/attach-medias-to-model', [HomeController::class, 'attachMediasToGivenModel'])->name('attach.medias.to.model');
    Route::get('/calendar', [HomeController::class, 'getCalendar'])->name('calendar');

    Route::post('/test-email', [BusinessController::class, 'testEmailConfiguration']);
    Route::post('/test-sms', [BusinessController::class, 'testSmsConfiguration']);
    Route::get('/business/settings', [BusinessController::class, 'getBusinessSettings'])->name('business.getBusinessSettings');
    Route::post('/business/update', [BusinessController::class, 'postBusinessSettings'])->name('business.postBusinessSettings');

    //Shift settings (PosInnova hospital shifts)
    Route::get('/shift-settings', [\App\Http\Controllers\ShiftSettingController::class, 'index'])->name('shift-settings.index');
    Route::post('/shift-settings', [\App\Http\Controllers\ShiftSettingController::class, 'update'])->name('shift-settings.update');
    Route::get('/user/profile', [UserController::class, 'getProfile'])->name('user.getProfile');
    Route::post('/user/update', [UserController::class, 'updateProfile'])->name('user.updateProfile');
    Route::post('/user/update-password', [UserController::class, 'updatePassword'])->name('user.updatePassword');

    Route::resource('brands', BrandController::class);

    Route::resource('payment-account', 'PaymentAccountController');

    Route::resource('tax-rates', TaxRateController::class);

    Route::resource('units', UnitController::class);

    Route::resource('ledger-discount', LedgerDiscountController::class)->only('edit', 'destroy', 'store', 'update');

    Route::post('check-mobile', [ContactController::class, 'checkMobile']);
    Route::get('/get-contact-due/{contact_id}', [ContactController::class, 'getContactDue']);
    Route::get('/contacts/payments/{contact_id}', [ContactController::class, 'getContactPayments']);
    Route::get('/contacts/map', [ContactController::class, 'contactMap']);
    Route::get('/contacts/update-status/{id}', [ContactController::class, 'updateStatus']);
    Route::get('/contacts/stock-report/{supplier_id}', [ContactController::class, 'getSupplierStockReport']);
    Route::get('/contacts/ledger', [ContactController::class, 'getLedger']);
    Route::post('/contacts/send-ledger', [ContactController::class, 'sendLedger']);
    Route::get('/contacts/import', [ContactController::class, 'getImportContacts'])->name('contacts.import');
    Route::post('/contacts/import', [ContactController::class, 'postImportContacts']);
    Route::post('/contacts/check-contacts-id', [ContactController::class, 'checkContactId']);

    Route::post('/contacts/check-tax-number', [ContactController::class, 'checkTaxNumber']);

    Route::get('/contacts/customers', [ContactController::class, 'getCustomers']);
    Route::resource('contacts', ContactController::class);

    Route::get('taxonomies-ajax-index-page', [TaxonomyController::class, 'getTaxonomyIndexPage']);
    Route::resource('taxonomies', TaxonomyController::class);

    Route::resource('variation-templates', VariationTemplateController::class);

    Route::get('/products/download-excel', [ProductController::class, 'downloadExcel']);

    Route::get('/products/stock-history/{id}', [ProductController::class, 'productStockHistory']);
    Route::post('/products/stock-history/{id}/correct', [ProductController::class, 'correctStock'])->whereNumber('id');
    Route::get('/delete-media/{media_id}', [ProductController::class, 'deleteMedia']);
    Route::post('/products/mass-deactivate', [ProductController::class, 'massDeactivate']);
    Route::get('/products/activate/{id}', [ProductController::class, 'activate']);
    Route::get('/products/view-product-group-price/{id}', [ProductController::class, 'viewGroupPrice']);
    Route::get('/products/add-selling-prices/{id}', [ProductController::class, 'addSellingPrices']);
    Route::post('/products/save-selling-prices', [ProductController::class, 'saveSellingPrices']);
    Route::post('/products/mass-delete', [ProductController::class, 'massDestroy']);
    Route::get('/products/view/{id}', [ProductController::class, 'view']);
    Route::get('/products/list', [ProductController::class, 'getProducts']);
    Route::get('/products/list-no-variation', [ProductController::class, 'getProductsWithoutVariations']);
    Route::post('/products/bulk-edit', [ProductController::class, 'bulkEdit']);
    Route::post('/products/bulk-update', [ProductController::class, 'bulkUpdate']);
    Route::post('/products/bulk-update-location', [ProductController::class, 'updateProductLocation']);
    Route::get('/products/get-product-to-edit/{product_id}', [ProductController::class, 'getProductToEdit']);

    Route::post('/products/get_sub_categories', [ProductController::class, 'getSubCategories']);
    Route::get('/products/get_sub_units', [ProductController::class, 'getSubUnits']);
    // PosInnova: "Add a product" in the activity bubble (App\Utils\ProductAssistant)
    Route::get('/products/assistant', [\App\Http\Controllers\ProductAssistantController::class, 'setup']);
    Route::get('/products/assistant/find', [\App\Http\Controllers\ProductAssistantController::class, 'find']);
    Route::post('/products/assistant/read', [\App\Http\Controllers\ProductAssistantController::class, 'read'])->middleware('throttle:10,1,padd-read');
    Route::post('/products/assistant/ask', [\App\Http\Controllers\ProductAssistantController::class, 'ask'])->middleware('throttle:20,1,padd-ask');
    Route::post('/products/assistant/check', [\App\Http\Controllers\ProductAssistantController::class, 'check'])->middleware('throttle:60,1,padd-check');
    Route::post('/products/assistant/create', [\App\Http\Controllers\ProductAssistantController::class, 'create'])->middleware('throttle:20,1,padd-save');
    // PosInnova: "Record a purchase" in the activity bubble (App\Utils\PurchaseAssistant)
    Route::get('/purchases/assistant', [\App\Http\Controllers\PurchaseAssistantController::class, 'setup']);
    Route::get('/purchases/assistant/suppliers', [\App\Http\Controllers\PurchaseAssistantController::class, 'suppliers']);
    Route::get('/purchases/assistant/products', [\App\Http\Controllers\PurchaseAssistantController::class, 'products']);
    Route::post('/purchases/assistant/read', [\App\Http\Controllers\PurchaseAssistantController::class, 'read'])->middleware('throttle:10,1,pbuy-read');
    Route::post('/purchases/assistant/ask', [\App\Http\Controllers\PurchaseAssistantController::class, 'ask'])->middleware('throttle:20,1,pbuy-ask');
    Route::post('/purchases/assistant/check', [\App\Http\Controllers\PurchaseAssistantController::class, 'check'])->middleware('throttle:90,1,pbuy-check');
    Route::post('/purchases/assistant/create', [\App\Http\Controllers\PurchaseAssistantController::class, 'create'])->middleware('throttle:20,1,pbuy-save');
    // "Receive a payment" from a customer who owes, in the activity bubble (App\Utils\CustomerPaymentAssistant)
    Route::get('/payments/receive', [\App\Http\Controllers\CustomerPaymentAssistantController::class, 'setup']);
    Route::get('/payments/receive/customers', [\App\Http\Controllers\CustomerPaymentAssistantController::class, 'customers']);
    Route::post('/payments/receive/check', [\App\Http\Controllers\CustomerPaymentAssistantController::class, 'check'])->middleware('throttle:90,1,prcv-check');
    Route::post('/payments/receive/create', [\App\Http\Controllers\CustomerPaymentAssistantController::class, 'create'])->middleware('throttle:20,1,prcv-save');
    // "Pay a supplier" what the business owes (App\Utils\SupplierPaymentAssistant, the same flow from the other side)
    Route::get('/payments/pay-supplier', [\App\Http\Controllers\SupplierPaymentAssistantController::class, 'setup']);
    Route::get('/payments/pay-supplier/customers', [\App\Http\Controllers\SupplierPaymentAssistantController::class, 'customers']);
    Route::post('/payments/pay-supplier/check', [\App\Http\Controllers\SupplierPaymentAssistantController::class, 'check'])->middleware('throttle:90,1,ppay-check');
    Route::post('/payments/pay-supplier/create', [\App\Http\Controllers\SupplierPaymentAssistantController::class, 'create'])->middleware('throttle:20,1,ppay-save');
    // "Record an expense" (App\Utils\ExpenseAssistant)
    Route::get('/expenses/assistant', [\App\Http\Controllers\ExpenseAssistantController::class, 'setup']);
    Route::post('/expenses/assistant/check', [\App\Http\Controllers\ExpenseAssistantController::class, 'check'])->middleware('throttle:90,1,pexp-check');
    Route::post('/expenses/assistant/create', [\App\Http\Controllers\ExpenseAssistantController::class, 'create'])->middleware('throttle:20,1,pexp-save');
    // "Find an invoice" in the activity bubble (App\Utils\DocumentFinder)
    Route::get('/sells/quick-find', [\App\Http\Controllers\InvoiceFinderController::class, 'search'])->middleware('throttle:120,1,pfind');
    Route::get('/products/quick-find', [\App\Http\Controllers\ProductFinderController::class, 'search'])->middleware('throttle:120,1,pfprod');
    Route::post('/products/quick-find/{id}/name', [\App\Http\Controllers\ProductFinderController::class, 'rename'])->middleware('throttle:30,1,pfprod-name');
    // "Check stock" and "Change a price" (App\Utils\StockCheckAssistant, App\Utils\PriceAssistant)
    Route::get('/products/quick-stock', [\App\Http\Controllers\StockPriceAssistantController::class, 'stockSetup']);
    Route::get('/products/quick-stock/products', [\App\Http\Controllers\StockPriceAssistantController::class, 'stockProducts']);
    Route::post('/products/quick-stock/check', [\App\Http\Controllers\StockPriceAssistantController::class, 'stockCheck'])->middleware('throttle:90,1,pstk-check');
    Route::post('/products/quick-stock/create', [\App\Http\Controllers\StockPriceAssistantController::class, 'stockCreate'])->middleware('throttle:20,1,pstk-save');
    Route::get('/products/quick-price', [\App\Http\Controllers\StockPriceAssistantController::class, 'priceSetup']);
    Route::get('/products/quick-price/products', [\App\Http\Controllers\StockPriceAssistantController::class, 'priceProducts']);
    Route::post('/products/quick-price/check', [\App\Http\Controllers\StockPriceAssistantController::class, 'priceCheck'])->middleware('throttle:90,1,pprc-check');
    Route::post('/products/quick-price/create', [\App\Http\Controllers\StockPriceAssistantController::class, 'priceCreate'])->middleware('throttle:20,1,pprc-save');
    Route::get('/products/get_per_unit_prices_rows', [ProductController::class, 'getPerUnitPricesRows']);
    Route::post('/products/product_form_part', [ProductController::class, 'getProductVariationFormPart']);
    Route::post('/products/get_product_variation_row', [ProductController::class, 'getProductVariationRow']);
    Route::post('/products/get_variation_template', [ProductController::class, 'getVariationTemplate']);
    Route::get('/products/get_variation_value_row', [ProductController::class, 'getVariationValueRow']);
    Route::post('/products/check_product_sku', [ProductController::class, 'checkProductSku']);
    Route::post('/products/check_product_name', [ProductController::class, 'checkProductName']);
    Route::post('/products/validate_variation_skus', [ProductController::class, 'validateVaritionSkus']); //validates multiple skus at once
    Route::get('/products/quick_add', [ProductController::class, 'quickAdd']);
    Route::post('/products/save_quick_product', [ProductController::class, 'saveQuickProduct']);
    Route::get('/products/get-combo-product-entry-row', [ProductController::class, 'getComboProductEntryRow']);
    Route::post('/products/toggle-woocommerce-sync', [ProductController::class, 'toggleWooCommerceSync']);

    Route::resource('products', ProductController::class);
    Route::get('/toggle-subscription/{id}', 'SellPosController@toggleRecurringInvoices');
    Route::post('/sells/pos/get-types-of-service-details', 'SellPosController@getTypesOfServiceDetails');
    Route::get('/sells/subscriptions', 'SellPosController@listSubscriptions');
    Route::get('/sells/customer-statement/{contact}', [\App\Http\Controllers\SellController::class, 'customerStatement']); // PosInnova: statement of invoices PDF
    Route::get('/sells/customer-statement/{contact}/invoices', [\App\Http\Controllers\SellController::class, 'customerStatementInvoices']); // PosInnova: the same invoices as printed
    Route::get('/sells/duplicate/{id}', 'SellController@duplicateSell');
    Route::get('/sells/drafts', 'SellController@getDrafts');
    Route::get('/sells/convert-to-draft/{id}', 'SellPosController@convertToInvoice');
    Route::get('/sells/convert-to-proforma/{id}', 'SellPosController@convertToProforma');
    Route::get('/sells/quotations', 'SellController@getQuotations');
    Route::get('/sells/draft-dt', 'SellController@getDraftDatables');
    Route::resource('sells', 'SellController')->except(['show']);
    Route::get('/sells/copy-quotation/{id}', [SellPosController::class, 'copyQuotation']);

    Route::post('/import-purchase-products', [PurchaseController::class, 'importPurchaseProducts']);
    Route::post('/purchases/update-status', [PurchaseController::class, 'updateStatus']);
    Route::get('/purchases/get_products', [PurchaseController::class, 'getProducts']);
    Route::get('/purchases/get_suppliers', [PurchaseController::class, 'getSuppliers']);
    Route::post('/purchases/get_purchase_entry_row', [PurchaseController::class, 'getPurchaseEntryRow']);
    Route::post('/purchases/check_ref_number', [PurchaseController::class, 'checkRefNumber']);
    Route::resource('purchases', PurchaseController::class)->except(['show']);

    Route::get('/toggle-subscription/{id}', [SellPosController::class, 'toggleRecurringInvoices']);
    Route::post('/sells/pos/get-types-of-service-details', [SellPosController::class, 'getTypesOfServiceDetails']);
    Route::get('/sells/subscriptions', [SellPosController::class, 'listSubscriptions']);
    Route::get('/sells/duplicate/{id}', [SellController::class, 'duplicateSell']);
    Route::get('/sells/drafts', [SellController::class, 'getDrafts']);
    Route::get('/sells/convert-to-draft/{id}', [SellPosController::class, 'convertToInvoice']);
    Route::get('/sells/convert-to-proforma/{id}', [SellPosController::class, 'convertToProforma']);
    Route::get('/sells/quotations', [SellController::class, 'getQuotations']);
    Route::get('/sells/draft-dt', [SellController::class, 'getDraftDatables']);
    Route::get('/sells-by-shift', [SellController::class, 'salesByShift'])->name('sells.by_shift');
    // PosInnova: the sales lists update by themselves (public/js/live_sales.js)
    Route::get('/sells/live-check', [SellController::class, 'liveCheck']);
    Route::resource('sells', SellController::class)->except(['show']);

    // PosInnova: open bills at the till (App\Utils\OpenBills)
    Route::get('/open-bills', [\App\Http\Controllers\OpenBillController::class, 'index']);
    Route::get('/open-bills/removed', [\App\Http\Controllers\OpenBillController::class, 'removed']);
    Route::get('/open-bills/{id}', [\App\Http\Controllers\OpenBillController::class, 'show'])->whereNumber('id');
    Route::post('/open-bills/{id}/{what}', [\App\Http\Controllers\OpenBillController::class, 'act'])->whereNumber('id')->whereIn('what', ['off', 'undo', 'move', 'name', 'pay', 'later', 'cancel']);

    Route::get('/import-sales', [ImportSalesController::class, 'index']);
    Route::post('/import-sales/preview', [ImportSalesController::class, 'preview']);
    Route::post('/import-sales', [ImportSalesController::class, 'import']);
    Route::get('/revert-sale-import/{batch}', [ImportSalesController::class, 'revertSaleImport']);

    Route::get('/sells/pos/get_product_row/{variation_id}/{location_id}', [SellPosController::class, 'getProductRow']);
    Route::post('/sells/pos/change-product-base-unit', [SellPosController::class, 'changeProductBaseUnit']);
    Route::get('/sells/pos/get-base-units', [SellPosController::class, 'getBaseUnitsList']);
    Route::post('/sells/pos/get_payment_row', [SellPosController::class, 'getPaymentRow']);
    Route::post('/sells/pos/get-reward-details', [SellPosController::class, 'getRewardDetails']);
    Route::get('/sells/pos/get-recent-transactions', [SellPosController::class, 'getRecentTransactions']);
    Route::get('/sells/pos/sale-status', [SellPosController::class, 'saleStatus']); // PosInnova: did a sale with this checkout key go through?
    Route::get('/sells/pos/get-product-suggestion', [SellPosController::class, 'getProductSuggestion']);
    Route::get('/sells/pos/get-featured-products/{location_id}', [SellPosController::class, 'getFeaturedProducts']);
    Route::get('/sells/pos/get-variation-location-qty/{variation_id}/{location_id}', [SellPosController::class, 'getVariationLocationQty']);
    Route::get('/sells/pos/get-variation-locations/{variation_id}', [SellPosController::class, 'getVariationLocations']);
    // pos display screen route
    Route::get('/customer-display', [SellPosController::class, 'posDisplay'])->name('pos_display');
    Route::get('/customer-display/details', [SellPosController::class, 'posDisplayDetails'])->name('pos_display_details');

    Route::get('/pos/variations/bulk', [\App\Http\Controllers\ProductController::class, 'getVariationDetailsBulk']);
    // end pos display screen route

    // PosInnova Stock Doctor: detect & heal display/purchase stock drift that
    // blocks POS sales ("Mismatch between sold and purchase quantity").
    Route::get('/pos/stock-integrity/scan', [\App\Http\Controllers\StockIntegrityController::class, 'scan'])->name('stock_integrity.scan');
    Route::post('/pos/stock-integrity/heal', [\App\Http\Controllers\StockIntegrityController::class, 'heal'])->name('stock_integrity.heal');

    Route::resource('pos', SellPosController::class);

    Route::post('roles/ready', [RoleController::class, 'ready']); // PosInnova: ready-made roles (App\Utils\ReadyRoles)
    Route::resource('roles', RoleController::class);

    Route::resource('users', ManageUserController::class);

    Route::resource('group-taxes', GroupTaxController::class);

    Route::get('/barcodes/set_default/{id}', [BarcodeController::class, 'setDefault']);
    Route::post('/barcodes/preview', [BarcodeController::class, 'preview'])->name('barcodes.preview');
    Route::resource('barcodes', BarcodeController::class);

    //Invoice schemes..
    Route::get('/invoice-schemes/set_default/{id}', [InvoiceSchemeController::class, 'setDefault']);
    Route::resource('invoice-schemes', InvoiceSchemeController::class);

    //Print Labels
    Route::get('/labels/show', [LabelsController::class, 'show']);
    Route::get('/labels/add-product-row', [LabelsController::class, 'addProductRow']);
    Route::get('/labels/preview', [LabelsController::class, 'preview']);

    //Reports...
    Route::get('/reports/gst-purchase-report', [ReportController::class, 'gstPurchaseReport']);
    Route::get('/reports/gst-sales-report', [ReportController::class, 'gstSalesReport']);
    Route::get('/reports/get-stock-by-sell-price', [ReportController::class, 'getStockBySellingPrice']);
    Route::get('/reports/purchase-report', [ReportController::class, 'purchaseReport']);
    Route::get('/reports/sale-report', [ReportController::class, 'saleReport']);
    Route::get('/reports/service-staff-report', [ReportController::class, 'getServiceStaffReport']);
    Route::get('/reports/service-staff-line-orders', [ReportController::class, 'serviceStaffLineOrders']);
    Route::get('/reports/table-report', [ReportController::class, 'getTableReport']);
    Route::get('/reports/profit-loss', [ReportController::class, 'getProfitLoss']);
    // PosInnova: the periodic reviews (financial summary, quarterly stock control)
    Route::get('/reports/stock-to-act-on', [\App\Http\Controllers\BusinessReviewController::class, 'stockActions']);
    // PosInnova: dashboards (App\Analytics): charts, comparisons, presentation mode
    Route::get('/dashboards', [\App\Http\Controllers\AnalyticsController::class, 'index']);
    Route::get('/dashboards/{key}', [\App\Http\Controllers\AnalyticsController::class, 'show'])->where('key', '[a-z_]+');
    Route::get('/dashboards/{key}/data', [\App\Http\Controllers\AnalyticsController::class, 'data'])->where('key', '[a-z_]+')->middleware('throttle:60,1,pdash');
    Route::get('/reports/business-insights', [\App\Http\Controllers\BusinessReviewController::class, 'insights']);
    Route::get('/reports/guide', [\App\Http\Controllers\ReportGuideController::class, 'index']);
    Route::get('/reports/growth', [\App\Http\Controllers\BusinessReviewController::class, 'growth']);
    // PosInnova: what customers buy (the customer's page tab, Reports > Customers & products)
    Route::get('/contacts/{id}/buying', [\App\Http\Controllers\CustomerBuyingController::class, 'forContact'])->whereNumber('id');
    Route::get('/reports/customer-products', [\App\Http\Controllers\CustomerBuyingController::class, 'report']);
    Route::get('/reports/customer-products/products', [\App\Http\Controllers\CustomerBuyingController::class, 'products']);
    // PosInnova: the AI assistant (asked from the activity bubble and the report pages) and its superadmin screen
    // PosInnova: a business pays its subscription by Mobile Money, and comes back here (App\Utils\SubscriptionPay)
    Route::post('/subscription/{package}/mobile-money', [\App\Http\Controllers\SubscriptionPayController::class, 'start'])->whereNumber('package')->middleware('throttle:20,1,subscription-mobile-money-send');
    Route::get('/subscription/payment/{ref}', [\App\Http\Controllers\SubscriptionPayController::class, 'show'])->where('ref', 'sub[0-9]+-[a-z0-9]+');
    Route::get('/subscription/payment/{ref}/status', [\App\Http\Controllers\SubscriptionPayController::class, 'status'])->where('ref', 'sub[0-9]+-[a-z0-9]+')->middleware('throttle:60,1,subscription-payment-status');
    Route::get('/subscription/payment/{ref}/receipt', [\App\Http\Controllers\SubscriptionPayController::class, 'receipt'])->where('ref', 'sub[0-9]+-[a-z0-9]+');
    Route::post('/ai/ask', [\App\Http\Controllers\AiAssistantController::class, 'ask'])->middleware('throttle:20,1,ai-ask-send');
    Route::middleware('superadmin')->group(function () {
        // PosInnova: the health-service accounts that hospitals grant access to their statistics (App\Utils\Oversight)
        Route::get('/superadmin/oversight-accounts', [\App\Http\Controllers\OversightController::class, 'accounts']);
        Route::post('/superadmin/oversight-accounts', [\App\Http\Controllers\OversightController::class, 'createAccount']);
        Route::post('/superadmin/oversight-accounts/{id}/toggle', [\App\Http\Controllers\OversightController::class, 'toggleAccount'])->whereNumber('id');
        Route::get('/superadmin/ai-assistant', [\App\Http\Controllers\AiAssistantController::class, 'settings']);
        Route::post('/superadmin/ai-assistant', [\App\Http\Controllers\AiAssistantController::class, 'saveSettings']);
        Route::post('/superadmin/ai-assistant/test', [\App\Http\Controllers\AiAssistantController::class, 'test']);
        // each business's own AI key
        Route::get('/superadmin/ai-assistant/business/{id}', [\App\Http\Controllers\AiAssistantController::class, 'business'])->whereNumber('id');
        Route::post('/superadmin/ai-assistant/business/{id}', [\App\Http\Controllers\AiAssistantController::class, 'saveBusiness'])->whereNumber('id')->middleware('throttle:20,1,superadmin-ai-assistant-business-send');
        // the stock of every business, checked and put right (App\Utils\StockHealth)
        Route::get('/superadmin/stock-check', [\App\Http\Controllers\StockHealthController::class, 'businesses']);
        Route::get('/superadmin/stock-check/{id}', [\App\Http\Controllers\StockHealthController::class, 'business'])->whereNumber('id');
        Route::get('/superadmin/stock-check/{id}/run', [\App\Http\Controllers\StockHealthController::class, 'businessCheck'])->whereNumber('id');
        Route::post('/superadmin/stock-check/{id}/fix', [\App\Http\Controllers\StockHealthController::class, 'businessFix'])->whereNumber('id');
        // a business's own domain name instead of its sub-address
        Route::get('/superadmin/domains', [\App\Http\Controllers\BusinessDomainController::class, 'index']);
        // PosInnova: the platform's Fapshi account, where businesses pay their subscription by Mobile Money
        Route::get('/superadmin/mobile-money', [\App\Http\Controllers\SubscriptionPayController::class, 'settings']);
        Route::post('/superadmin/mobile-money', [\App\Http\Controllers\SubscriptionPayController::class, 'save']);
        Route::post('/superadmin/mobile-money/test', [\App\Http\Controllers\SubscriptionPayController::class, 'test'])->middleware('throttle:20,1,superadmin-mobile-money-test-send');
        Route::post('/superadmin/mobile-money/{id}/check', [\App\Http\Controllers\SubscriptionPayController::class, 'check'])->whereNumber('id');
        Route::post('/superadmin/mobile-money/{id}/settled', [\App\Http\Controllers\SubscriptionPayController::class, 'handled'])->whereNumber('id');
        // Business Plus: who asks, their quotations, what they paid, starting the plan; and the landing page's switch
        Route::prefix('superadmin/quotations')->whereNumber('id')->whereNumber('quote')->group(function () {
            Route::get('/', [\App\Http\Controllers\PlanAdminController::class, 'index']);
            Route::get('/new', [\App\Http\Controllers\PlanAdminController::class, 'create']);
            Route::post('/new', [\App\Http\Controllers\PlanAdminController::class, 'store']);
            Route::get('/landing', [\App\Http\Controllers\PlanController::class, 'preview']);
            Route::post('/landing', [\App\Http\Controllers\PlanAdminController::class, 'landing']);
            Route::get('/{id}', [\App\Http\Controllers\PlanAdminController::class, 'show']);
            Route::post('/{id}', [\App\Http\Controllers\PlanAdminController::class, 'update']);
            Route::post('/{id}/link', [\App\Http\Controllers\PlanAdminController::class, 'link']);
            Route::post('/{id}/unlink', [\App\Http\Controllers\PlanAdminController::class, 'unlink']);
            Route::get('/{id}/write/{quote?}', [\App\Http\Controllers\PlanAdminController::class, 'quoteForm']);
            Route::post('/{id}/write/{quote?}', [\App\Http\Controllers\PlanAdminController::class, 'quoteSave']);
            Route::post('/{id}/{quote}/delete', [\App\Http\Controllers\PlanAdminController::class, 'quoteDelete']);
            Route::post('/{id}/{quote}/pay', [\App\Http\Controllers\PlanAdminController::class, 'pay']);
            Route::post('/{id}/{quote}/start', [\App\Http\Controllers\PlanAdminController::class, 'start']);
        });
        Route::post('/superadmin/domains/{id}', [\App\Http\Controllers\BusinessDomainController::class, 'save'])->whereNumber('id');
    });
    Route::get('/reports/month-end', [\App\Http\Controllers\BusinessReviewController::class, 'monthEnd']);
    Route::post('/reports/month-end/pdf', [\App\Http\Controllers\BusinessReviewController::class, 'monthEndPdf']);
    Route::get('/reports/month-end/excel', [\App\Http\Controllers\BusinessReviewController::class, 'monthEndExcel']);
    Route::post('/reports/business-insights/pdf', [\App\Http\Controllers\BusinessReviewController::class, 'insightsPdf']);
    Route::get('/reports/financial-summary', [\App\Http\Controllers\BusinessReviewController::class, 'financial']);
    Route::post('/reports/financial-summary/pdf', [\App\Http\Controllers\BusinessReviewController::class, 'financialPdf']);
    Route::get('/reports/stock-control', [\App\Http\Controllers\BusinessReviewController::class, 'stockControl']);
    Route::post('/reports/stock-control/pdf', [\App\Http\Controllers\BusinessReviewController::class, 'stockControlPdf']);
    Route::get('/reports/get-opening-stock', [ReportController::class, 'getOpeningStock']);
    Route::get('/reports/purchase-sell', [ReportController::class, 'getPurchaseSell']);
    Route::get('/reports/customer-supplier', [ReportController::class, 'getCustomerSuppliers']);
    Route::get('/reports/stock-report', [ReportController::class, 'getStockReport']);
    Route::get('/reports/products-price-list', [ReportController::class, 'getProductsPriceList']);
    Route::get('/reports/stock-details', [ReportController::class, 'getStockDetails']);
    Route::get('/reports/tax-report', [ReportController::class, 'getTaxReport']);
    Route::get('/reports/tax-details', [ReportController::class, 'getTaxDetails']);
    Route::get('/reports/trending-products', [ReportController::class, 'getTrendingProducts']);
    Route::get('/reports/expense-report', [ReportController::class, 'getExpenseReport']);
    Route::get('/reports/stock-adjustment-report', [ReportController::class, 'getStockAdjustmentReport']);
    Route::get('/reports/register-report', [ReportController::class, 'getRegisterReport']);
    Route::get('/reports/shift-summary', [ReportController::class, 'getShiftSummaryReport']);
    Route::get('/reports/sales-representative-report', [ReportController::class, 'getSalesRepresentativeReport']);
    Route::get('/reports/sales-representative-total-expense', [ReportController::class, 'getSalesRepresentativeTotalExpense']);
    Route::get('/reports/sales-representative-total-sell', [ReportController::class, 'getSalesRepresentativeTotalSell']);
    Route::get('/reports/sales-representative-total-commission', [ReportController::class, 'getSalesRepresentativeTotalCommission']);
    Route::get('/reports/stock-expiry', [ReportController::class, 'getStockExpiryReport']);
    Route::get('/reports/stock-expiry-edit-modal/{purchase_line_id}', [ReportController::class, 'getStockExpiryReportEditModal']);
    Route::post('/reports/stock-expiry-update', [ReportController::class, 'updateStockExpiryReport'])->name('updateStockExpiryReport');
    Route::get('/reports/customer-group', [ReportController::class, 'getCustomerGroup']);
    Route::get('/reports/product-purchase-report', [ReportController::class, 'getproductPurchaseReport']);
    Route::get('/reports/product-sell-grouped-by', [ReportController::class, 'productSellReportBy']);
    Route::get('/reports/product-sell-report', [ReportController::class, 'getproductSellReport']);
    Route::get('/reports/product-sell-report-with-purchase', [ReportController::class, 'getproductSellReportWithPurchase']);
    Route::get('/reports/product-sell-grouped-report', [ReportController::class, 'getproductSellGroupedReport']);
    Route::get('/reports/lot-report', [ReportController::class, 'getLotReport']);
    Route::get('/reports/purchase-payment-report', [ReportController::class, 'purchasePaymentReport']);
    Route::get('/reports/sell-payment-report', [ReportController::class, 'sellPaymentReport']);
    // PosInnova: check and fix the stock, all places at once (App\Utils\StockHealth); the first address is where the list of one place was
    Route::get('/reports/product-stock-details', [\App\Http\Controllers\StockHealthController::class, 'moved']);
    Route::get('/reports/check-stock', [\App\Http\Controllers\StockHealthController::class, 'index']);
    Route::get('/reports/check-stock/run', [\App\Http\Controllers\StockHealthController::class, 'check']);
    Route::post('/reports/check-stock/fix', [\App\Http\Controllers\StockHealthController::class, 'fix']);
    Route::post('/reports/check-stock/count', [\App\Http\Controllers\StockHealthController::class, 'count']);
    Route::get('/reports/get-profit/{by?}', [ReportController::class, 'getProfit']);
    Route::get('/reports/items-report', [ReportController::class, 'itemsReport']);
    Route::get('/reports/get-stock-value', [ReportController::class, 'getStockValue']);

    // ── Rich server-side export routes (Excel & PDF) ────────────────────────
    Route::get('/reports/export/sale-report',         [ReportController::class, 'exportSaleReport']);
    Route::get('/reports/export/purchase-report',     [ReportController::class, 'exportPurchaseReport']);
    Route::get('/reports/export/stock-report',        [ReportController::class, 'exportStockReport']);
    Route::get('/reports/export/stock-expiry',        [ReportController::class, 'exportStockExpiryReport']);
    Route::get('/reports/export/profit-loss',         [ReportController::class, 'exportProfitLoss']);
    Route::get('/reports/export/sell-payment',        [ReportController::class, 'exportSellPaymentReport']);
    Route::get('/reports/export/register-report',     [ReportController::class, 'exportRegisterReport']);
    Route::get('/reports/export/tax-report',          [ReportController::class, 'exportTaxReport']);
    Route::get('/reports/export/product-sell-report', [ReportController::class, 'exportProductSellReport']);
    Route::get('/reports/export/contact-report',      [ReportController::class, 'exportContactReport']);
    // ────────────────────────────────────────────────────────────────────────

    Route::get('business-location/activate-deactivate/{location_id}', [BusinessLocationController::class, 'activateDeactivateLocation']);

    //Business Location Settings...
    Route::prefix('business-location/{location_id}')->name('location.')->group(function () {
        Route::get('settings', [LocationSettingsController::class, 'index'])->name('settings');
        Route::post('settings', [LocationSettingsController::class, 'updateSettings'])->name('settings_update');
    });

    //Business Locations...
    Route::post('business-location/check-location-id', [BusinessLocationController::class, 'checkLocationId']);
    Route::resource('business-location', BusinessLocationController::class);

    //Invoice layouts..
    Route::resource('invoice-layouts', InvoiceLayoutController::class);

    Route::post('get-expense-sub-categories', [ExpenseCategoryController::class, 'getSubCategories']);

    //Expense Categories...
    Route::resource('expense-categories', ExpenseCategoryController::class);

    //Expenses...
    Route::resource('expenses', ExpenseController::class);
    Route::get('import-expense', [ExpenseController::class, 'importExpense']);
    Route::post('store-import-expense', [ExpenseController::class, 'storeExpenseImport']);

    //Transaction payments...
    // Route::get('/payments/opening-balance/{contact_id}', 'TransactionPaymentController@getOpeningBalancePayments');
    Route::get('/payments/show-child-payments/{payment_id}', [TransactionPaymentController::class, 'showChildPayments']);
    Route::get('/payments/view-payment/{payment_id}', [TransactionPaymentController::class, 'viewPayment']);
    Route::get('/payments/add_payment/{transaction_id}', [TransactionPaymentController::class, 'addPayment']);
    Route::get('/payments/pay-contact-due/{contact_id}', [TransactionPaymentController::class, 'getPayContactDue']);
    Route::post('/payments/pay-contact-due', [TransactionPaymentController::class, 'postPayContactDue']);
    Route::resource('payments', TransactionPaymentController::class);

    //Printers...
    Route::resource('printers', PrinterController::class);

    Route::get('/stock-adjustments/remove-expired-stock/{purchase_line_id}', [StockAdjustmentController::class, 'removeExpiredStock']);
    Route::post('/stock-adjustments/get_product_row', [StockAdjustmentController::class, 'getProductRow']);
    Route::resource('stock-adjustments', StockAdjustmentController::class);

    // PosInnova online channels: E-Ride (Settings › Modules › E-Ride). POS only calls out.
    Route::prefix('eride')->group(function () {
        $C = \App\Http\Controllers\ChannelController::class;
        Route::get('/', [$C, 'index']);
        Route::post('/link/{location_id}', [$C, 'save']);
        Route::post('/link/{location_id}/test', [$C, 'test']);
        Route::post('/link/{location_id}/resend', [$C, 'resend']);
        Route::post('/link/{location_id}/toggle', [$C, 'toggle']);
        Route::post('/link/{location_id}/remove', [$C, 'remove']);
        Route::get('/products', [$C, 'products']);
        Route::post('/products/bulk', [$C, 'bulk']);
        Route::post('/products/categories', [$C, 'categories']);
        Route::post('/products/{product_id}', [$C, 'saveProduct']);
        Route::get('/pos/pending', [$C, 'posPending']);
        Route::get('/pos/order/{order_id}', [$C, 'posOrder']);
        Route::post('/pos/cancel-seen', [$C, 'posCancelSeen']);
        Route::post('/pos/unbill', [$C, 'posUnbill']);
    });

    // PosInnova online shop (Settings › Modules › Online shop): orders from the shop link / QR code
    Route::prefix('online-shop')->group(function () {
        $S = \App\Http\Controllers\ShopController::class;
        Route::get('/', fn () => redirect()->to(url('online-shop/orders')));
        Route::get('/orders', [$S, 'index']);
        Route::get('/orders/{id}', [$S, 'show'])->whereNumber('id');
        Route::get('/orders/{id}/cart', [$S, 'cart'])->whereNumber('id');
        Route::post('/orders/{id}/accept', [$S, 'accept'])->whereNumber('id');
        Route::post('/orders/{id}/decline', [$S, 'decline'])->whereNumber('id');
        Route::post('/orders/{id}/ready', [$S, 'ready'])->whereNumber('id');
        Route::post('/orders/{id}/cancel', [$S, 'cancel'])->whereNumber('id');
        Route::post('/orders/{id}/refunded', [$S, 'refunded'])->whereNumber('id');
        Route::get('/settings', [$S, 'settings']);
        Route::post('/settings/{location_id}', [$S, 'save'])->whereNumber('location_id');
        Route::post('/settings/{location_id}/test', [$S, 'testKeys'])->whereNumber('location_id');
        Route::get('/poster/{location_id}', [$S, 'poster'])->whereNumber('location_id');
        Route::post('/hidden/categories', [$S, 'hideCategories']);
        Route::post('/hidden/product', [$S, 'hideProduct']);
        Route::get('/find-products', [$S, 'findProducts']);
    });

    // PosInnova: receipts and payments sent to customers on WhatsApp (Settings › Receipts on WhatsApp)
    Route::get('whatsapp-receipts', [\App\Http\Controllers\CustomerWhatsAppController::class, 'index']);
    Route::post('whatsapp-receipts', [\App\Http\Controllers\CustomerWhatsAppController::class, 'save']);
    Route::post('whatsapp-receipts/check', [\App\Http\Controllers\CustomerWhatsAppController::class, 'checkTemplates']);
    Route::get('whatsapp-receipts/sale/{id}', [\App\Http\Controllers\CustomerWhatsAppController::class, 'sale'])->whereNumber('id');
    Route::get('whatsapp-receipts/delivery/{id}', [\App\Http\Controllers\CustomerWhatsAppController::class, 'delivery'])->whereNumber('id');
    Route::get('whatsapp-receipts/payment/{id}', [\App\Http\Controllers\CustomerWhatsAppController::class, 'payment'])->whereNumber('id');

    // PosInnova accounting (Settings › Modules › Accounting): the paxhitestbed ledger
    require __DIR__.'/ledger.php';

    // PosInnova hotel module (Settings › Modules › Hotel)
    Route::prefix('hotel')->group(function () {
        $H = \App\Http\Controllers\HotelController::class;
        $R = \App\Http\Controllers\HotelReservationController::class;
        $A = \App\Http\Controllers\HotelAuditController::class;
        $S = \App\Http\Controllers\HotelSetupController::class;
        Route::get('/', [$H, 'home']);
        // E-Ride Hotels: the link (setup) and the requests on the hotel home
        $E = \App\Http\Controllers\HotelErideController::class;
        Route::post('/eride/link', [$E, 'save']);
        Route::post('/eride/test', [$E, 'test']);
        Route::post('/eride/resend', [$E, 'resend']);
        Route::post('/eride/toggle', [$E, 'toggle']);
        Route::post('/eride/remove', [$E, 'remove']);
        Route::get('/eride/inbox', [$E, 'inbox']);
        Route::post('/eride/keep/{inquiry_id}', [$E, 'keep']);
        Route::post('/eride/decline/{inquiry_id}', [$E, 'decline']);
        Route::post('/eride/reply/{inquiry_id}', [$E, 'reply']);
        Route::get('/room-charge/in-house', [\App\Http\Controllers\HotelRoomChargeController::class, 'inHouse']);
        Route::get('/board', [$H, 'board']);
        Route::get('/calendar', [$H, 'calendar']);
        Route::get('/housekeeping', [$H, 'housekeeping']);
        Route::post('/rooms/{id}/housekeeping', [$H, 'markRoom'])->whereNumber('id');
        Route::get('/guests/search', [$H, 'guestSearch']);
        Route::get('/availability', [$H, 'availability']);
        $G = \App\Http\Controllers\HotelGroupController::class;
        Route::get('/groups/create', [$G, 'create']);
        Route::post('/groups', [$G, 'store']);
        Route::get('/groups/{id}', [$G, 'show'])->whereNumber('id');
        Route::post('/groups/{id}/payment', [$G, 'payment'])->whereNumber('id');
        Route::post('/groups/{id}/rooms', [$G, 'addRoom'])->whereNumber('id');
        Route::get('/groups/{id}/print', [$G, 'printBill'])->whereNumber('id');
        Route::get('/reservations', [$R, 'index']);
        Route::get('/reservations/create', [$R, 'create']);
        Route::post('/reservations', [$R, 'store']);
        Route::get('/reservations/{id}', [$R, 'show'])->whereNumber('id');
        Route::post('/reservations/{id}/update', [$R, 'update'])->whereNumber('id');
        Route::post('/reservations/{id}/confirm', [$R, 'confirm'])->whereNumber('id');
        Route::post('/reservations/{id}/cancel', [$R, 'cancel'])->whereNumber('id');
        Route::get('/reservations/{id}/check-in', [$R, 'checkInForm'])->whereNumber('id');
        Route::post('/reservations/{id}/check-in', [$R, 'checkIn'])->whereNumber('id');
        Route::get('/reservations/{id}/last-card', [$R, 'lastCard'])->whereNumber('id');
        Route::post('/reservations/{id}/payment', [$R, 'payment'])->whereNumber('id');
        Route::post('/reservations/{id}/charge', [$R, 'charge'])->whereNumber('id');
        Route::post('/reservations/{id}/discount', [$R, 'discount'])->whereNumber('id');
        Route::post('/reservations/{id}/void', [$R, 'void'])->whereNumber('id');
        Route::post('/reservations/{id}/move', [$R, 'move'])->whereNumber('id');
        Route::get('/reservations/{id}/check-out', [$R, 'checkOutForm'])->whereNumber('id');
        Route::post('/reservations/{id}/check-out', [$R, 'checkOut'])->whereNumber('id');
        Route::get('/reservations/{id}/print', [$R, 'printFolio'])->whereNumber('id');
        Route::get('/night-audit', [$A, 'index']);
        Route::post('/night-audit', [$A, 'run']);
        Route::get('/night-audit/{id}', [$A, 'show'])->whereNumber('id');
        Route::get('/reports', [\App\Http\Controllers\HotelReportController::class, 'index']);
        Route::get('/setup', [$S, 'index']);
        // the hotel's own website: words, photos, switch
        $W = \App\Http\Controllers\HotelSiteSetupController::class;
        Route::post('/setup/website', [$W, 'save']);
        Route::post('/setup/website/open', [$W, 'open']);
        Route::post('/setup/website/photos', [$W, 'addPhotos']);
        Route::post('/setup/website/photos/{id}', [$W, 'photo'])->whereNumber('id');
        // PosInnova: the hotel on WhatsApp (settings, guest requests, ratings, deposit proofs)
        Route::post('/setup/whatsapp', [$S, 'saveWhatsapp']);
        Route::post('/setup/whatsapp/templates', [$S, 'checkWhatsappTemplates']);
        $Q = \App\Http\Controllers\HotelGuestRequestController::class;
        Route::get('/requests', [$Q, 'index']);
        Route::post('/requests/{id}/finish', [$Q, 'finish'])->whereNumber('id');
        Route::post('/requests/{id}/reply', [$Q, 'reply'])->whereNumber('id');
        Route::get('/requests/{id}/media', [$Q, 'media'])->whereNumber('id');
        Route::post('/ratings/{id}/seen', [$Q, 'ratingSeen'])->whereNumber('id');
        Route::get('/reservations/{id}/proof', [$Q, 'proof'])->whereNumber('id');
        Route::post('/reservations/{id}/whatsapp', [$Q, 'optIn'])->whereNumber('id');
        Route::post('/setup/types', [$S, 'storeType']);
        Route::post('/setup/types/{id}', [$S, 'updateType'])->whereNumber('id');
        Route::post('/setup/rooms', [$S, 'storeRooms']);
        Route::post('/setup/rooms/{id}', [$S, 'updateRoom'])->whereNumber('id');
        Route::post('/setup/rooms/{id}/out-of-order', [$S, 'outOfOrder'])->whereNumber('id');
        Route::post('/setup/settings', [$S, 'saveSettings']);
    });

    // PosInnova pressing module (Settings › Modules › Pressing)
    Route::prefix('pressing')->group(function () {
        $P = \App\Http\Controllers\PressingController::class;
        $S = \App\Http\Controllers\PressingSetupController::class;
        Route::get('/', [$P, 'index']);
        Route::get('/orders/create', [$P, 'create']);
        Route::post('/orders', [$P, 'store']);
        Route::get('/orders/{id}', [$P, 'show'])->whereNumber('id');
        Route::get('/orders/{id}/ticket', [$P, 'ticket'])->whereNumber('id');
        Route::post('/orders/{id}/stage', [$P, 'stage'])->whereNumber('id');
        Route::post('/orders/{id}/ready', [$P, 'ready'])->whereNumber('id');
        Route::post('/orders/{id}/pay', [$P, 'pay'])->whereNumber('id');
        Route::post('/orders/{id}/notify', [$P, 'notify'])->whereNumber('id');
        Route::post('/orders/{id}/cancel', [$P, 'cancel'])->whereNumber('id');
        Route::post('/orders/{id}/problem', [$P, 'problem'])->whereNumber('id');
        Route::get('/collect', [$P, 'collectFind']);
        Route::get('/orders/{id}/collect', [$P, 'collectForm'])->whereNumber('id');
        Route::post('/orders/{id}/collect', [$P, 'collect'])->whereNumber('id');
        Route::get('/reports', [$P, 'reports']);
        Route::get('/setup', [$S, 'index']);
        Route::post('/setup/prices', [$S, 'prices']);
        Route::post('/setup/items', [$S, 'addItem']);
        Route::post('/setup/items/usual', [$S, 'usualItems']);
        Route::post('/setup/items/{id}/toggle', [$S, 'toggleItem'])->whereNumber('id');
        Route::post('/setup/services', [$S, 'service']);
        Route::post('/setup/settings', [$S, 'settings']);
    });

    // PosInnova payroll (Settings › Modules › Payroll): paxhitestbed's payroll; paying goes through the review
    Route::prefix('payroll')->group(function () {
        $P = \App\Http\Controllers\PayrollController::class;
        Route::get('/', [$P, 'index']);
        Route::get('/generate/{user_id}/{month}/{year}', [$P, 'generate'])->whereNumber(['user_id', 'month', 'year']);
        Route::post('/preview', [$P, 'preview']);
        Route::post('/store', [$P, 'store']);
        Route::post('/{id}/approve', [$P, 'approve'])->whereNumber('id');
        Route::post('/{id}/pay', [$P, 'pay'])->whereNumber('id')->middleware('ledger.review');
        Route::post('/{id}/unpay', [$P, 'unpay'])->whereNumber('id')->middleware('ledger.review');
        Route::post('/bulk', [$P, 'bulk']);
        Route::post('/bulk-pay', [$P, 'bulkPay'])->middleware('ledger.review');
        Route::get('/{id}/payslip', [$P, 'payslip'])->whereNumber('id');
        Route::get('/report', [$P, 'report']);
        Route::get('/staff', [$P, 'staff']);
        Route::post('/staff/{user_id}', [$P, 'saveStaff'])->whereNumber('user_id');
        Route::get('/settings', [$P, 'settings']);
        Route::post('/settings', [$P, 'saveSettings']);
        Route::post('/settings/taxes/cameroon', [$P, 'installTaxes']);
        Route::post('/settings/taxes', [$P, 'saveTaxes']);
        Route::post('/settings/types', [$P, 'addType']);
        Route::post('/settings/types/{id}/toggle', [$P, 'toggleType'])->whereNumber('id');
        Route::get('/bank-file', [$P, 'bankFile']);
        Route::get('/loans', [$P, 'loans']);
        Route::post('/loans', [$P, 'giveLoan'])->middleware('ledger.review');
        Route::post('/loans/{id}/cancel', [$P, 'cancelLoan'])->whereNumber('id')->middleware('ledger.review');
        Route::get('/remittances', [$P, 'remittances']);
        Route::post('/remittances', [$P, 'remit'])->middleware('ledger.review');
        Route::post('/remittances/{id}/void', [$P, 'voidRemit'])->whereNumber('id')->middleware('ledger.review');
    });

    // PosInnova gym module (Settings › Modules › Gym)
    Route::prefix('gym')->group(function () {
        $G = \App\Http\Controllers\GymController::class;
        $S = \App\Http\Controllers\GymSetupController::class;
        Route::get('/', [$G, 'door']);
        Route::post('/day-pass', [$G, 'dayPass']);
        Route::post('/guest-in', [$G, 'guestIn']);
        Route::get('/members', [$G, 'members']);
        Route::get('/members/create', [$G, 'create']);
        Route::post('/members', [$G, 'store']);
        Route::get('/members/{id}', [$G, 'show'])->whereNumber('id');
        Route::post('/members/{id}/check-in', [$G, 'checkIn'])->whereNumber('id');
        Route::post('/members/{id}/renew', [$G, 'renew'])->whereNumber('id');
        Route::get('/members/{id}/card', [$G, 'card'])->whereNumber('id');
        Route::get('/setup', [$S, 'index']);
        Route::post('/setup/plans', [$S, 'plans']);
        Route::post('/setup/plans/usual', [$S, 'usualPlans']);
        Route::post('/setup/plans/add', [$S, 'addPlan']);
        Route::post('/setup/settings', [$S, 'settings']);
    });

    // PosInnova halls module (Settings › Modules › Halls)
    Route::prefix('halls')->group(function () {
        $H = \App\Http\Controllers\HallController::class;
        $S = \App\Http\Controllers\HallSetupController::class;
        Route::get('/', [$H, 'index']);
        Route::get('/bookings', [$H, 'bookings']);
        Route::get('/bookings/create', [$H, 'create']);
        Route::get('/check', [$H, 'check']);
        Route::get('/people', [$H, 'people']);
        Route::post('/bookings', [$H, 'store']);
        Route::post('/close', [$H, 'close']);
        Route::get('/bookings/{id}', [$H, 'show'])->whereNumber('id');
        Route::post('/bookings/{id}', [$H, 'update'])->whereNumber('id');
        Route::get('/bookings/{id}/paper/{kind}', [$H, 'paper'])->whereNumber('id')->whereIn('kind', ['quote', 'booking', 'sheet']);
        foreach (['extras', 'discount', 'quote', 'hold', 'confirm', 'money', 'back', 'bill', 'charge', 'cancel', 'undo'] as $do) {
            Route::post('/bookings/{id}/'.$do, [$H, $do])->whereNumber('id');
        }
        Route::get('/setup', [$S, 'index']);
        Route::post('/setup/hall', [$S, 'hall']);
        Route::post('/setup/hall/{id}/remove', [$S, 'removeHall'])->whereNumber('id');
        Route::post('/setup/photos', [$S, 'addPhotos']);
        Route::post('/setup/photos/{id}/remove', [$S, 'removePhoto'])->whereNumber('id');
        Route::post('/setup/usual', [$S, 'usual']);
        Route::post('/setup/extras', [$S, 'extras']);
        Route::post('/setup/settings', [$S, 'settings']);
    });

    // Inventory Count (physical recount – separate from Stock Adjustment)
    // PosInnova bulk items: bags / packs / bottles opened and used a little at a time
    Route::get('/bulk-items', [\App\Http\Controllers\BulkItemController::class, 'index']);
    Route::get('/bulk-items/pos-panel', [\App\Http\Controllers\BulkItemController::class, 'posPanel']);
    Route::get('/bulk-items/products', [\App\Http\Controllers\BulkItemController::class, 'products']);
    Route::get('/bulk-items/cycles/{id}', [\App\Http\Controllers\BulkItemController::class, 'cycle'])->whereNumber('id');
    Route::post('/bulk-items/cycles/{id}/undo', [\App\Http\Controllers\BulkItemController::class, 'undo'])->whereNumber('id');
    Route::post('/bulk-items', [\App\Http\Controllers\BulkItemController::class, 'store']);
    Route::post('/bulk-items/{id}/start', [\App\Http\Controllers\BulkItemController::class, 'start'])->whereNumber('id');
    Route::post('/bulk-items/{id}/finish', [\App\Http\Controllers\BulkItemController::class, 'finish'])->whereNumber('id');
    Route::post('/bulk-items/{id}/toggle', [\App\Http\Controllers\BulkItemController::class, 'toggle'])->whereNumber('id');
    Route::post('/bulk-items/{id}', [\App\Http\Controllers\BulkItemController::class, 'update'])->whereNumber('id');
    Route::get('/inventory-count', [\App\Http\Controllers\InventoryCountController::class, 'index']);
    // PosInnova: while a count goes on - the till's watch, a manager's "allow it", paused products for the notice; pause switch
    Route::get('/inventory-count/watch', [\App\Http\Controllers\InventoryCountPauseController::class, 'watch'])->middleware('throttle:120,1,inventory-count-watch');
    Route::get('/inventory-count/paused', [\App\Http\Controllers\InventoryCountPauseController::class, 'paused'])->middleware('throttle:60,1,inventory-count-paused');
    Route::post('/inventory-count/pause/allow', [\App\Http\Controllers\InventoryCountPauseController::class, 'allow'])->middleware('throttle:20,1,inventory-count-pause-allow-send');
    Route::post('/inventory-count/{id}/toggle-pause', [\App\Http\Controllers\InventoryCountController::class, 'togglePause'])->whereNumber('id');
    Route::get('/inventory-count/blank-pdf', [\App\Http\Controllers\InventoryCountController::class, 'blankPdf']);
    Route::get('/inventory-count/recount-queue', [\App\Http\Controllers\InventoryCountController::class, 'recountQueue']);
    Route::post('/inventory-count/recount-queue/create', [\App\Http\Controllers\InventoryCountController::class, 'createRecountSession']);
    Route::post('/inventory-count/recount-queue/dismiss', [\App\Http\Controllers\InventoryCountController::class, 'dismissRecountLines']);
    Route::post('/inventory-count/create', [\App\Http\Controllers\InventoryCountController::class, 'create']);
    Route::get('/inventory-count/{id}', [\App\Http\Controllers\InventoryCountController::class, 'show'])->whereNumber('id');
    Route::get('/inventory-count/{id}/data', [\App\Http\Controllers\InventoryCountController::class, 'sessionData'])->whereNumber('id');
    Route::get('/inventory-count/{id}/variance-pdf', [\App\Http\Controllers\InventoryCountController::class, 'variancePdf'])->whereNumber('id');
    Route::get('/inventory-count/{id}/csv-template', [\App\Http\Controllers\InventoryCountController::class, 'csvTemplate'])->whereNumber('id');
    Route::post('/inventory-count/{id}/csv-import', [\App\Http\Controllers\InventoryCountController::class, 'csvImport'])->whereNumber('id');
    Route::post('/inventory-count/{id}/scan', [\App\Http\Controllers\InventoryCountController::class, 'scanLookup'])->whereNumber('id');
    Route::post('/inventory-count/{id}/save-line', [\App\Http\Controllers\InventoryCountController::class, 'saveLine'])->whereNumber('id');
    Route::get('/inventory-count/{id}/variation-search', [\App\Http\Controllers\InventoryCountController::class, 'variationSearch'])->whereNumber('id');
    Route::post('/inventory-count/{id}/add-lot', [\App\Http\Controllers\InventoryCountController::class, 'addLot'])->whereNumber('id');
    Route::post('/inventory-count/{id}/update-lot', [\App\Http\Controllers\InventoryCountController::class, 'updateLot'])->whereNumber('id');
    Route::post('/inventory-count/{id}/update-sell-price', [\App\Http\Controllers\InventoryCountController::class, 'updateSellPrice'])->whereNumber('id');
    Route::post('/inventory-count/{id}/update-unit-cost', [\App\Http\Controllers\InventoryCountController::class, 'updateUnitCost'])->whereNumber('id');
    Route::post('/inventory-count/{id}/update-alert-quantity', [\App\Http\Controllers\InventoryCountController::class, 'updateAlertQuantity'])->whereNumber('id');
    Route::post('/inventory-count/{id}/update-product-unit', [\App\Http\Controllers\InventoryCountController::class, 'updateProductUnit'])->whereNumber('id');
    Route::post('/inventory-count/{id}/update-product-info', [\App\Http\Controllers\InventoryCountController::class, 'updateProductInfo'])->whereNumber('id');
    Route::get('/inventory-count/{id}/unit-prices-grid', [\App\Http\Controllers\InventoryCountController::class, 'unitPricesGrid'])->whereNumber('id');
    Route::post('/inventory-count/{id}/post', [\App\Http\Controllers\InventoryCountController::class, 'post'])->whereNumber('id');
    Route::post('/inventory-count/{id}/approve', [\App\Http\Controllers\InventoryCountController::class, 'approve'])->whereNumber('id');
    Route::post('/inventory-count/{id}/reject', [\App\Http\Controllers\InventoryCountController::class, 'reject'])->whereNumber('id');
    Route::post('/inventory-count/{id}/toggle-purpose', [\App\Http\Controllers\InventoryCountController::class, 'toggleCountPurpose'])->whereNumber('id');
    Route::post('/inventory-count/{id}/cancel', [\App\Http\Controllers\InventoryCountController::class, 'cancel'])->whereNumber('id');

    //Shift handover (PosInnova hospital shifts)
    Route::post('/cash-register/extend-shift', [CashRegisterController::class, 'extendShift']);
    Route::post('/cash-register/start-next-shift', [CashRegisterController::class, 'startNextShift']);

    Route::get('/cash-register/register-details', [CashRegisterController::class, 'getRegisterDetails']);
    Route::get('/cash-register/close-register/{id?}', [CashRegisterController::class, 'getCloseRegister']);
    Route::post('/cash-register/close-register', [CashRegisterController::class, 'postCloseRegister']);
    //PosInnova (safety step 3): the warnings of a money entry, asked by the page before it sends the form
    Route::post('/unusual-check/{area}', [\App\Http\Controllers\UnusualCheckController::class, 'check'])->where('area', '[a-z_]+');
    Route::resource('cash-register', CashRegisterController::class);

    //Import products
    Route::get('/import-products', [ImportProductsController::class, 'index']);
    Route::post('/import-products/store', [ImportProductsController::class, 'store']);

    //Sales Commission Agent
    Route::resource('sales-commission-agents', SalesCommissionAgentController::class);

    //Stock Transfer
    Route::get('stock-transfers/print/{id}', [StockTransferController::class, 'printInvoice']);
    Route::post('stock-transfers/update-status/{id}', [StockTransferController::class, 'updateStatus']);
    Route::resource('stock-transfers', StockTransferController::class);

    // PosInnova: goods between two shops of one owner that each have their own install (App\EdutrustPay\Trade\Moves)
    Route::get('shop-moves', [\App\Http\Controllers\ShopMoveController::class, 'index']);
    Route::post('shop-moves', [\App\Http\Controllers\ShopMoveController::class, 'store']);
    Route::post('shop-moves/sync', [\App\Http\Controllers\ShopMoveController::class, 'sync']);
    Route::get('shop-moves/products', [\App\Http\Controllers\ShopMoveController::class, 'products']);
    Route::get('shop-moves/advice', [\App\Http\Controllers\ShopMoveController::class, 'advice']);
    Route::post('shop-moves/early', [\App\Http\Controllers\ShopMoveController::class, 'early']);
    Route::get('shop-moves/{id}/note', [\App\Http\Controllers\ShopMoveController::class, 'note']);
    Route::post('shop-moves/{id}/forget', [\App\Http\Controllers\ShopMoveController::class, 'forget']);
    Route::post('shop-moves/{id}/send', [\App\Http\Controllers\ShopMoveController::class, 'sendAsked']);
    Route::post('shop-moves/{id}/refuse', [\App\Http\Controllers\ShopMoveController::class, 'refuse']);
    Route::post('shop-moves/{id}/receive', [\App\Http\Controllers\ShopMoveController::class, 'receive']);
    Route::post('shop-moves/{id}/cancel', [\App\Http\Controllers\ShopMoveController::class, 'cancel']);
    Route::post('shop-moves/{id}/seen', [\App\Http\Controllers\ShopMoveController::class, 'seen']);

    /*
    |------------------------------------------------------------------
    | Hospital module (gated per-controller by `hospital` enabled_module)
    | Views reference these via action([Controller::class,'method']).
    |------------------------------------------------------------------
    */
    //Patients
    Route::get('patients/search', [\App\Http\Controllers\PatientController::class, 'search'])->name('patients.search');
    Route::post('patients/{id}/not-deceased', [\App\Http\Controllers\PatientController::class, 'notDeceased']); // PosInnova safety step 4
    Route::resource('patients', \App\Http\Controllers\PatientController::class);

    //Visits / OPD
    //PosInnova: state changes are POST (with CSRF), never plain GET links
    Route::get('visits/cover', [\App\Http\Controllers\VisitController::class, 'cover']);
    Route::get('visits/profile-gaps/{contact}', [\App\Http\Controllers\VisitController::class, 'profileGaps'])->whereNumber('contact'); // PosInnova
    Route::get('visits/{id}/vitals', [\App\Http\Controllers\VisitController::class, 'vitals']);
    Route::post('visits/{id}/vitals', [\App\Http\Controllers\VisitController::class, 'saveVitals']);
    Route::post('visits/{id}/checks/{check}/strike', [\App\Http\Controllers\VisitController::class, 'strikeCheck']);
    Route::get('visits/{id}/checks/print', [\App\Http\Controllers\VisitController::class, 'printChecks'])->whereNumber('id'); // PosInnova: the observation chart on paper
    Route::post('visits/{id}/close', [\App\Http\Controllers\VisitController::class, 'close']);
    Route::post('visits/{id}/cancel', [\App\Http\Controllers\VisitController::class, 'cancel']);
    Route::post('visits/{id}/doctor', [\App\Http\Controllers\VisitController::class, 'changeDoctor'])->whereNumber('id'); // PosInnova: another doctor before being seen
    // PosInnova: a procedure without a consultation, and the consultation fee of one patient (App\Utils\VisitFee)
    Route::get('visits/{id}/procedure', [\App\Http\Controllers\VisitProcedureController::class, 'form'])->whereNumber('id');
    Route::post('visits/{id}/procedure', [\App\Http\Controllers\VisitProcedureController::class, 'save'])->whereNumber('id');
    Route::get('visits/{id}/procedure-only', [\App\Http\Controllers\VisitProcedureController::class, 'changeForm'])->whereNumber('id');
    Route::post('visits/{id}/procedure-only', [\App\Http\Controllers\VisitProcedureController::class, 'change'])->whereNumber('id');
    Route::post('visits/{id}/fee', [\App\Http\Controllers\VisitProcedureController::class, 'fee'])->whereNumber('id');
    Route::get('clinic/procedures/new', [\App\Http\Controllers\VisitProcedureController::class, 'create']);
    Route::post('clinic/procedures/new', [\App\Http\Controllers\VisitProcedureController::class, 'store']);
    Route::get('clinic/procedures/patient/{contact}', [\App\Http\Controllers\VisitProcedureController::class, 'patient'])->whereNumber('contact');
    Route::get('clinic/procedures/paid/{contact}', [\App\Http\Controllers\VisitProcedureController::class, 'paid'])->whereNumber('contact');
    Route::resource('visits', \App\Http\Controllers\VisitController::class)->only(['index', 'create', 'store', 'show']);

    //Consultations
    Route::get('consultations', [\App\Http\Controllers\ConsultationController::class, 'index']);
    Route::get('consultations/create', [\App\Http\Controllers\ConsultationController::class, 'create']);
    Route::get('consultations/drug-search', [\App\Http\Controllers\ConsultationController::class, 'drugSearch']);
    Route::post('consultations', [\App\Http\Controllers\ConsultationController::class, 'store']);
    Route::get('consultations/{id}', [\App\Http\Controllers\ConsultationController::class, 'show'])->whereNumber('id');
    Route::get('consultations/{id}/edit', [\App\Http\Controllers\ConsultationController::class, 'edit'])->whereNumber('id');
    Route::post('consultations/{id}/update', [\App\Http\Controllers\ConsultationController::class, 'update'])->whereNumber('id');
    // PosInnova: correcting a finished consultation, with a trace
    Route::get('consultations/{id}/correct', [\App\Http\Controllers\ConsultationController::class, 'correct'])->whereNumber('id');
    Route::post('consultations/{id}/correct', [\App\Http\Controllers\ConsultationController::class, 'saveCorrection'])->whereNumber('id');
    Route::get('consultations/{id}/corrections/{correction}', [\App\Http\Controllers\ConsultationController::class, 'correction'])->whereNumber('id')->whereNumber('correction');
    Route::get('consultations/corrections/{correction}/drawing/{block}', [\App\Http\Controllers\ConsultationController::class, 'correctionDrawing'])->whereNumber('correction')->where('block', '[a-z0-9_]+');
    Route::get('consultations/{id}/results', [\App\Http\Controllers\ConsultationController::class, 'results'])->whereNumber('id');
    Route::post('consultations/{id}/finalize', [\App\Http\Controllers\ConsultationController::class, 'finalize']);
    Route::get('consultations/{id}/prescription', [\App\Http\Controllers\ConsultationController::class, 'prescription']);
    Route::get('consultations/{id}/report', [\App\Http\Controllers\ConsultationController::class, 'report'])->whereNumber('id');
    Route::post('consultations/{id}/report-fee', [\App\Http\Controllers\ConsultationController::class, 'chargeReportFee'])->whereNumber('id');
    Route::post('consultations/{id}/staff-copy', [\App\Http\Controllers\ConsultationController::class, 'staffCopy'])->whereNumber('id');
    Route::get('consultations/exam-form', [\App\Http\Controllers\ConsultationExamController::class, 'form']);
    Route::get('consultations/exam/{id}/drawing/{block}', [\App\Http\Controllers\ConsultationExamController::class, 'drawing'])->whereNumber('id')->where('block', '[a-z0-9_]+');

    //Laboratory
    Route::resource('lab-tests', \App\Http\Controllers\LabTestController::class)->except(['show']);
    // PosInnova: the shared list of tests and scans, what this hospital does and at what price (App\Utils\SharedTests)
    Route::get('clinic/tests-offered', [\App\Http\Controllers\SharedTestController::class, 'index']);
    Route::post('clinic/tests-offered', [\App\Http\Controllers\SharedTestController::class, 'save']);
    Route::post('clinic/tests-offered/{kind}/{id}/price', [\App\Http\Controllers\SharedTestController::class, 'price'])->where('kind', 'lab|imaging')->whereNumber('id');
    Route::post('clinic/tests-offered/{kind}/{id}/not-here', [\App\Http\Controllers\SharedTestController::class, 'notHere'])->where('kind', 'lab|imaging')->whereNumber('id');
    Route::get('clinic/shared-tests/search', [\App\Http\Controllers\SharedTestController::class, 'search']);
    // PosInnova: procedures done in the room (an endoscopy, a hearing test, stitches): not lab tests
    Route::get('clinic/patient-prices', [\App\Http\Controllers\PatientPriceController::class, 'index']);
    Route::post('clinic/patient-prices/seen', [\App\Http\Controllers\PatientPriceController::class, 'seen']);
    Route::get('clinic/procedures', [\App\Http\Controllers\ClinicProcedureController::class, 'index']);
    Route::post('clinic/procedures', [\App\Http\Controllers\ClinicProcedureController::class, 'save']);
    Route::post('clinic/procedures/own', [\App\Http\Controllers\ClinicProcedureController::class, 'addOwn']);
    Route::post('clinic/procedures/move-lab/{id}', [\App\Http\Controllers\ClinicProcedureController::class, 'moveLab'])->whereNumber('id');
    Route::get('clinic/procedures/search', [\App\Http\Controllers\ClinicProcedureController::class, 'search']);
    Route::get('clinic/procedures/done', [\App\Http\Controllers\ClinicProcedureController::class, 'done']);
    Route::get('clinic/procedures/done/{id}', [\App\Http\Controllers\ClinicProcedureController::class, 'showDone'])->whereNumber('id');
    Route::post('clinic/procedures/done/{id}/strike', [\App\Http\Controllers\ClinicProcedureController::class, 'strike'])->whereNumber('id');
    Route::get('consultations/{id}/procedures', [\App\Http\Controllers\ClinicProcedureController::class, 'create'])->whereNumber('id');
    Route::post('consultations/{id}/procedures', [\App\Http\Controllers\ClinicProcedureController::class, 'store'])->whereNumber('id');
    Route::get('lab-requests/{id}/result', [\App\Http\Controllers\LabRequestController::class, 'enterResult']);
    Route::post('lab-requests/{id}/result', [\App\Http\Controllers\LabRequestController::class, 'saveResult']);
    Route::post('lab-requests/{id}/validate', [\App\Http\Controllers\LabRequestController::class, 'validateResult']);
    Route::post('lab-requests/{id}/amend', [\App\Http\Controllers\LabRequestController::class, 'amendResult']);
    Route::get('lab-requests/{id}/print', [\App\Http\Controllers\LabRequestController::class, 'print']);
    Route::post('lab-requests/{id}/print', [\App\Http\Controllers\LabRequestController::class, 'printUnpaid']);
    Route::resource('lab-requests', \App\Http\Controllers\LabRequestController::class)->only(['index', 'create', 'store', 'show']);

    //Imaging / Radiology
    Route::get('imaging-catalogue', [\App\Http\Controllers\ImagingController::class, 'catalogue']);
    Route::get('imaging-catalogue/create', [\App\Http\Controllers\ImagingController::class, 'createCatalogue']);
    Route::post('imaging-catalogue', [\App\Http\Controllers\ImagingController::class, 'storeCatalogue']);
    Route::get('imaging-catalogue/{id}/edit', [\App\Http\Controllers\ImagingController::class, 'editCatalogue']);
    Route::put('imaging-catalogue/{id}', [\App\Http\Controllers\ImagingController::class, 'updateCatalogue']);
    Route::delete('imaging-catalogue/{id}', [\App\Http\Controllers\ImagingController::class, 'destroyCatalogue']);
    Route::get('imaging-requests/{id}/report', [\App\Http\Controllers\ImagingController::class, 'enterReport']);
    Route::post('imaging-requests/{id}/report', [\App\Http\Controllers\ImagingController::class, 'saveReport']);
    Route::resource('imaging-requests', \App\Http\Controllers\ImagingController::class)->only(['index', 'create', 'store', 'show']);

    //Wards & beds
    Route::resource('wards', \App\Http\Controllers\WardController::class)->except(['show']);

    //Admissions
    Route::get('admissions/{id}/discharge', [\App\Http\Controllers\AdmissionController::class, 'dischargeForm']);
    Route::post('admissions/{id}/discharge', [\App\Http\Controllers\AdmissionController::class, 'discharge']);
    Route::post('admissions/{id}/caretaker', [\App\Http\Controllers\AdmissionController::class, 'addCaretaker']);
    Route::post('admissions/{id}/transfer-ward', [\App\Http\Controllers\AdmissionController::class, 'transferWard']);
    Route::get('admissions/{id}/round', [\App\Http\Controllers\AdmissionController::class, 'round']);
    Route::post('admissions/{id}/bed', [\App\Http\Controllers\AdmissionController::class, 'setBed']);
    // PosInnova inpatient billing
    Route::post('admissions/{id}/payment', [\App\Http\Controllers\AdmissionController::class, 'takePayment']);
    Route::post('admissions/{id}/service', [\App\Http\Controllers\AdmissionController::class, 'addService']);
    Route::post('admissions/{id}/refund', [\App\Http\Controllers\AdmissionController::class, 'refund']);
    Route::get('admissions/{id}/bill', [\App\Http\Controllers\AdmissionController::class, 'printBill']);
    Route::resource('admissions', \App\Http\Controllers\AdmissionController::class)->only(['index', 'create', 'store', 'show']);

    //Nursing (tied to an admission)
    Route::post('nursing/{admission_id}/vitals', [\App\Http\Controllers\NursingController::class, 'storeVitals']);
    // PosInnova: the medicine chart with due times, and the medicine round (App\Utils\MedicineChart)
    Route::get('medicine-round', [\App\Http\Controllers\MedicineChartController::class, 'round']);
    Route::get('medicine-round/print', [\App\Http\Controllers\MedicineChartController::class, 'printRound']);
    Route::get('medicine-round/follow-up', [\App\Http\Controllers\MedicineChartController::class, 'followUp']);
    Route::get('nursing/{admission_id}/medicines/print', [\App\Http\Controllers\MedicineChartController::class, 'printChart']);
    Route::post('nursing/{admission_id}/medicines', [\App\Http\Controllers\MedicineChartController::class, 'add']);
    Route::post('nursing/{admission_id}/medicines/give', [\App\Http\Controllers\MedicineChartController::class, 'give']);
    Route::post('nursing/{admission_id}/medicines/record/{id}/void', [\App\Http\Controllers\MedicineChartController::class, 'void']);
    Route::post('nursing/{admission_id}/medicines/{id}/hours', [\App\Http\Controllers\MedicineChartController::class, 'change']);
    Route::post('nursing/{admission_id}/medicines/{id}/stop', [\App\Http\Controllers\MedicineChartController::class, 'stop']);
    Route::post('nursing/{admission_id}/medicines/{id}/resume', [\App\Http\Controllers\MedicineChartController::class, 'resume']);
    Route::post('nursing/{admission_id}/medicines/{id}/confirm', [\App\Http\Controllers\MedicineChartController::class, 'confirm']);
    Route::post('nursing/{admission_id}/note', [\App\Http\Controllers\NursingController::class, 'storeNote']);
    // PosInnova: the fluid balance chart (App\Utils\FluidBalance)
    Route::get('fluid-round', [\App\Http\Controllers\FluidController::class, 'round']);
    Route::get('nursing/{admission_id}/fluids/print', [\App\Http\Controllers\FluidController::class, 'printChart']);
    Route::post('nursing/{admission_id}/fluids/order', [\App\Http\Controllers\FluidController::class, 'order']);
    Route::post('nursing/{admission_id}/fluids/drip', [\App\Http\Controllers\FluidController::class, 'start']);
    Route::post('nursing/{admission_id}/fluids/drip/{id}/speed', [\App\Http\Controllers\FluidController::class, 'speed']);
    Route::post('nursing/{admission_id}/fluids/drip/{id}/stop', [\App\Http\Controllers\FluidController::class, 'stop']);
    Route::post('nursing/{admission_id}/fluids/entry', [\App\Http\Controllers\FluidController::class, 'add']);
    Route::post('nursing/{admission_id}/fluids/{kind}/{id}/void', [\App\Http\Controllers\FluidController::class, 'void'])->where('kind', 'drip|entry');

    // PosInnova: the ward cupboard and the wards' requests to the pharmacy (App\Utils\WardStock)
    // oxygen (App\Utils\OxygenCare)
    Route::get('oxygen', [\App\Http\Controllers\OxygenController::class, 'board']);
    Route::get('oxygen/bottles', [\App\Http\Controllers\OxygenController::class, 'bottles']);
    Route::get('oxygen/month', [\App\Http\Controllers\OxygenController::class, 'month']);
    Route::post('oxygen/start', [\App\Http\Controllers\OxygenController::class, 'start']);
    Route::post('oxygen/receive', [\App\Http\Controllers\OxygenController::class, 'receive']);
    Route::post('oxygen/back', [\App\Http\Controllers\OxygenController::class, 'back']);
    Route::post('oxygen/settings', [\App\Http\Controllers\OxygenController::class, 'settings']);
    Route::post('oxygen/machines/{id?}', [\App\Http\Controllers\OxygenController::class, 'machine'])->whereNumber('id');
    Route::get('oxygen/courses/{id}/sheet', [\App\Http\Controllers\OxygenController::class, 'sheet'])->whereNumber('id');
    Route::post('oxygen/courses/{id}/{what}', [\App\Http\Controllers\OxygenController::class, 'step'])->whereNumber('id')->whereIn('what', ['check', 'change', 'stop', 'order']);
    Route::post('oxygen/sources/{id}/{what}', [\App\Http\Controllers\OxygenController::class, 'source'])->whereNumber('id')->whereIn('what', ['read', 'place', 'gone', 'broken', 'works']);

    Route::get('ward-stock', [\App\Http\Controllers\WardStockController::class, 'index']);
    Route::get('ward-stock/patients', [\App\Http\Controllers\WardStockController::class, 'patients']);
    Route::get('ward-stock/products', [\App\Http\Controllers\WardStockController::class, 'products']);
    Route::get('ward-stock/history', [\App\Http\Controllers\WardStockController::class, 'history']);
    Route::get('ward-stock/report', [\App\Http\Controllers\WardStockController::class, 'report']);
    Route::get('ward-stock/requests', [\App\Http\Controllers\WardStockController::class, 'requests']);
    Route::get('ward-stock/requests/{id}', [\App\Http\Controllers\WardStockController::class, 'showRequest'])->whereNumber('id');
    Route::get('ward-stock/requests/{id}/print', [\App\Http\Controllers\WardStockController::class, 'printRequest'])->whereNumber('id');
    Route::post('ward-stock/requests/{id}/issue', [\App\Http\Controllers\WardStockController::class, 'issue'])->whereNumber('id');
    Route::post('ward-stock/requests/{id}/receive', [\App\Http\Controllers\WardStockController::class, 'receive'])->whereNumber('id');
    Route::post('ward-stock/requests/{id}/take-back', [\App\Http\Controllers\WardStockController::class, 'takeBack'])->whereNumber('id');
    Route::post('ward-stock/requests/{id}/cancel', [\App\Http\Controllers\WardStockController::class, 'cancel'])->whereNumber('id');
    Route::post('ward-stock/loans/{id}/back', [\App\Http\Controllers\WardStockController::class, 'loanBack'])->whereNumber('id');
    Route::post('ward-stock/loans/{id}/bill', [\App\Http\Controllers\WardStockController::class, 'loanBill'])->whereNumber('id');
    Route::post('ward-stock/moves/{id}/void', [\App\Http\Controllers\WardStockController::class, 'void'])->whereNumber('id');
    Route::post('ward-stock/stay/{admission_id}/bill-loans', [\App\Http\Controllers\WardStockController::class, 'billStayLoans'])->whereNumber('admission_id');
    Route::get('ward-stock/{ward_id}/count', [\App\Http\Controllers\WardStockController::class, 'countPage'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/count', [\App\Http\Controllers\WardStockController::class, 'count'])->whereNumber('ward_id');
    Route::get('ward-stock/{ward_id}/list', [\App\Http\Controllers\WardStockController::class, 'listPage'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/list', [\App\Http\Controllers\WardStockController::class, 'setItem'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/list/remove', [\App\Http\Controllers\WardStockController::class, 'unlist'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/list/copy', [\App\Http\Controllers\WardStockController::class, 'copyList'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/use', [\App\Http\Controllers\WardStockController::class, 'useFor'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/ask', [\App\Http\Controllers\WardStockController::class, 'ask'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/send', [\App\Http\Controllers\WardStockController::class, 'send'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/back', [\App\Http\Controllers\WardStockController::class, 'sendBack'])->whereNumber('ward_id');
    Route::post('ward-stock/{ward_id}/take-out', [\App\Http\Controllers\WardStockController::class, 'takeOut'])->whereNumber('ward_id');

    //Theatre
    Route::get('theatre-procedures', [\App\Http\Controllers\TheatreController::class, 'catalogue']);
    Route::get('theatre-procedures/create', [\App\Http\Controllers\TheatreController::class, 'createProcedure']);
    Route::post('theatre-procedures', [\App\Http\Controllers\TheatreController::class, 'storeProcedure']);
    Route::get('theatre-procedures/{id}/edit', [\App\Http\Controllers\TheatreController::class, 'editProcedure']);
    Route::put('theatre-procedures/{id}', [\App\Http\Controllers\TheatreController::class, 'updateProcedure']);
    Route::delete('theatre-procedures/{id}', [\App\Http\Controllers\TheatreController::class, 'destroyProcedure']);
    // PosInnova: what an operation costs and needs: kit, estimate, deposit, what was used (App\Utils\TheatreCosts)
    // PosInnova: what the staff earns on operations (App\Utils\StaffShares)
    Route::get('theatre/shares', [\App\Http\Controllers\StaffShareController::class, 'board']);
    Route::get('theatre/my-shares', [\App\Http\Controllers\StaffShareController::class, 'mine']);
    Route::get('theatre/shares/rules', [\App\Http\Controllers\StaffShareController::class, 'rules']);
    Route::post('theatre/shares/rules', [\App\Http\Controllers\StaffShareController::class, 'saveRules']);
    Route::post('theatre/shares/exceptions', [\App\Http\Controllers\StaffShareController::class, 'exception']);
    Route::post('theatre/shares/exceptions/{id}/remove', [\App\Http\Controllers\StaffShareController::class, 'removeException'])->whereNumber('id');
    Route::post('theatre/shares/work-out', [\App\Http\Controllers\StaffShareController::class, 'workOut']);
    Route::post('theatre/shares/pay', [\App\Http\Controllers\StaffShareController::class, 'pay']);
    Route::post('theatre/shares/salary', [\App\Http\Controllers\StaffShareController::class, 'salary']);
    Route::post('theatre/shares/salary/{pay}/remove', [\App\Http\Controllers\StaffShareController::class, 'offSalary'])->whereNumber('pay');
    Route::post('theatre/shares/{id}/change', [\App\Http\Controllers\StaffShareController::class, 'change'])->whereNumber('id');
    Route::post('theatre/{id}/shares', [\App\Http\Controllers\StaffShareController::class, 'add'])->whereNumber('id');
    Route::get('theatre/shares/{key}', [\App\Http\Controllers\StaffShareController::class, 'person'])->where('key', '(u\d+|n[0-9a-f]{32})');
    Route::get('theatre/shares/{key}/paper', [\App\Http\Controllers\StaffShareController::class, 'paper'])->where('key', '(u\d+|n[0-9a-f]{32})');
    Route::get('theatre/money', [\App\Http\Controllers\TheatreCostController::class, 'board']);
    Route::post('theatre/money/settings', [\App\Http\Controllers\TheatreCostController::class, 'settings']);
    Route::get('theatre/items', [\App\Http\Controllers\TheatreCostController::class, 'items']);
    Route::get('theatre-procedures/{id}/kit', [\App\Http\Controllers\TheatreCostController::class, 'template'])->whereNumber('id');
    Route::post('theatre-procedures/{id}/kit', [\App\Http\Controllers\TheatreCostController::class, 'saveTemplate'])->whereNumber('id');
    Route::post('theatre-procedures/{id}/kit/copy', [\App\Http\Controllers\TheatreCostController::class, 'copyTemplate'])->whereNumber('id');
    Route::get('theatre/{id}/costs', [\App\Http\Controllers\TheatreCostController::class, 'show'])->whereNumber('id');
    Route::post('theatre/{id}/kit', [\App\Http\Controllers\TheatreCostController::class, 'saveKit'])->whereNumber('id');
    Route::post('theatre/{id}/kit/here/{line?}', [\App\Http\Controllers\TheatreCostController::class, 'got'])->whereNumber('id')->whereNumber('line');
    Route::post('theatre/{id}/estimate/preview', [\App\Http\Controllers\TheatreCostController::class, 'preview'])->whereNumber('id');
    Route::post('theatre/{id}/estimate', [\App\Http\Controllers\TheatreCostController::class, 'estimate'])->whereNumber('id');
    Route::post('theatre/{id}/deposit', [\App\Http\Controllers\TheatreCostController::class, 'deposit'])->whereNumber('id');
    Route::post('theatre/{id}/give-back', [\App\Http\Controllers\TheatreCostController::class, 'refund'])->whereNumber('id');
    Route::post('theatre/{id}/used', [\App\Http\Controllers\TheatreCostController::class, 'used'])->whereNumber('id');
    Route::post('theatre/{id}/used/{move}/cross', [\App\Http\Controllers\TheatreCostController::class, 'cross'])->whereNumber('id')->whereNumber('move');
    Route::get('theatre/{id}/costs/paper/{what}', [\App\Http\Controllers\TheatreCostController::class, 'paper'])->whereNumber('id')->whereIn('what', ['estimate', 'list', 'receipt']);
    // PosInnova: the operation step by step (App\Utils\TheatreSafety)
    // PosInnova: before an operation: asked by a doctor, the anaesthetist's visit, the patient's sheet (App\Utils\SurgeryPlan)
    Route::get('theatre/before', [\App\Http\Controllers\SurgeryPlanController::class, 'board']);
    Route::post('theatre/before/settings', [\App\Http\Controllers\SurgeryPlanController::class, 'settings']);
    Route::post('theatre/asks', [\App\Http\Controllers\SurgeryPlanController::class, 'ask']);
    Route::post('theatre/asks/{id}/waiting', [\App\Http\Controllers\SurgeryPlanController::class, 'waiting'])->whereNumber('id');
    Route::post('theatre/asks/{id}/drop', [\App\Http\Controllers\SurgeryPlanController::class, 'drop'])->whereNumber('id');
    Route::post('theatre/asks/{id}/reopen', [\App\Http\Controllers\SurgeryPlanController::class, 'reopen'])->whereNumber('id');
    Route::get('theatre/asks/{id}/anaesthesia', [\App\Http\Controllers\SurgeryPlanController::class, 'visitOfAsk'])->whereNumber('id');
    Route::post('theatre/asks/{id}/anaesthesia', [\App\Http\Controllers\SurgeryPlanController::class, 'saveVisitOfAsk'])->whereNumber('id');
    Route::post('theatre/anaesthesia/{id}/done', [\App\Http\Controllers\SurgeryPlanController::class, 'condition'])->whereNumber('id');
    Route::get('theatre/anaesthesia/{id}/paper', [\App\Http\Controllers\SurgeryPlanController::class, 'paperVisit'])->whereNumber('id');
    Route::get('theatre/{id}/anaesthesia', [\App\Http\Controllers\SurgeryPlanController::class, 'visit'])->whereNumber('id');
    Route::post('theatre/{id}/anaesthesia', [\App\Http\Controllers\SurgeryPlanController::class, 'saveVisit'])->whereNumber('id');
    Route::post('theatre/{id}/keep', [\App\Http\Controllers\SurgeryPlanController::class, 'keep'])->whereNumber('id');
    Route::get('theatre/{id}/before/paper', [\App\Http\Controllers\SurgeryPlanController::class, 'paperPatient'])->whereNumber('id');
    Route::get('theatre/{id}/before/send', [\App\Http\Controllers\SurgeryPlanController::class, 'sendPatient'])->whereNumber('id');

    // the pieces taken in an operation (App\Utils\TissueCare)
    Route::get('theatre/samples', [\App\Http\Controllers\TissueController::class, 'board']);
    Route::post('theatre/samples/settings', [\App\Http\Controllers\TissueController::class, 'settings']);
    Route::post('theatre/samples/{id}/{what}', [\App\Http\Controllers\TissueController::class, 'step'])->whereNumber('id')->whereIn('what', ['fix', 'given', 'unsend', 'expect', 'close', 'reopen', 'read', 'tell']);
    Route::post('theatre/{id}/samples', [\App\Http\Controllers\TissueController::class, 'store'])->whereNumber('id');
    Route::post('theatre/{id}/samples/send', [\App\Http\Controllers\TissueController::class, 'send'])->whereNumber('id');
    Route::get('theatre/{id}/samples/labels', [\App\Http\Controllers\TissueController::class, 'labels'])->whereNumber('id');

    // the sets of instruments and their sterilisation (App\Utils\SterileCare)
    Route::get('theatre/instruments', [\App\Http\Controllers\SterileController::class, 'board']);
    Route::get('theatre/instruments/new', [\App\Http\Controllers\SterileController::class, 'create']);
    Route::get('theatre/instruments/lists', [\App\Http\Controllers\SterileController::class, 'lists']);
    Route::post('theatre/instruments/settings', [\App\Http\Controllers\SterileController::class, 'settings']);
    Route::post('theatre/instruments/loads', [\App\Http\Controllers\SterileController::class, 'begin']);
    Route::post('theatre/instruments/loads/{id}/{what}', [\App\Http\Controllers\SterileController::class, 'load'])->whereNumber('id')->whereIn('what', ['finish', 'fail', 'restore', 'drop']);
    Route::get('theatre/instruments/loads/{id}/labels', [\App\Http\Controllers\SterileController::class, 'labels'])->whereNumber('id');
    Route::post('theatre/instruments/machines/{id?}', [\App\Http\Controllers\SterileController::class, 'machine'])->whereNumber('id');
    Route::post('theatre/instruments/sets/{id?}', [\App\Http\Controllers\SterileController::class, 'set'])->whereNumber('id');
    Route::get('theatre/instruments/sets/{id}', [\App\Http\Controllers\SterileController::class, 'history'])->whereNumber('id');
    Route::post('theatre/instruments/sets/{id}/{what}', [\App\Http\Controllers\SterileController::class, 'step'])->whereNumber('id')->whereIn('what', ['spoil', 'open', 'off', 'on']);
    Route::post('theatre/instruments/packs/{id}/{what}', [\App\Http\Controllers\SterileController::class, 'pack'])->whereNumber('id')->whereIn('what', ['check', 'not-opened']);
    Route::post('theatre/{id}/instruments', [\App\Http\Controllers\SterileController::class, 'uses'])->whereNumber('id');

    // the wound after an operation (App\Utils\WoundCare)
    Route::get('theatre/wounds', [\App\Http\Controllers\WoundController::class, 'board']);
    Route::get('theatre/wounds/figures', [\App\Http\Controllers\WoundController::class, 'figures']);
    Route::post('theatre/wounds/settings', [\App\Http\Controllers\WoundController::class, 'settings']);
    Route::post('theatre/wounds/checks/{id}/{what}', [\App\Http\Controllers\WoundController::class, 'check'])->whereNumber('id')->whereIn('what', ['judge', 'remove']);
    Route::get('theatre/{id}/wound/paper', [\App\Http\Controllers\WoundController::class, 'paper'])->whereNumber('id');
    Route::post('theatre/{id}/wound/{what}', [\App\Http\Controllers\WoundController::class, 'step'])->whereNumber('id')->whereIn('what', ['look', 'tried', 'kind', 'stitches', 'close', 'reopen']);

    Route::get('theatre/all', [\App\Http\Controllers\TheatreController::class, 'all']);
    Route::get('theatre/follow-up', [\App\Http\Controllers\TheatreController::class, 'followUp']);
    Route::get('theatre/print', [\App\Http\Controllers\TheatreController::class, 'printDay']);
    Route::get('theatre/{id}/paper/{what}', [\App\Http\Controllers\TheatreController::class, 'paper'])->whereNumber('id');
    Route::post('theatre/{id}/check/{step}', [\App\Http\Controllers\TheatreController::class, 'check'])->whereNumber('id');
    Route::post('theatre/{id}/start-now', [\App\Http\Controllers\TheatreController::class, 'startNow'])->whereNumber('id');
    Route::post('theatre/{id}/consent', [\App\Http\Controllers\TheatreController::class, 'consent'])->whereNumber('id');
    Route::post('theatre/{id}/cancel', [\App\Http\Controllers\TheatreController::class, 'cancel'])->whereNumber('id');
    Route::post('theatre/{id}/restore', [\App\Http\Controllers\TheatreController::class, 'restore'])->whereNumber('id');
    Route::post('theatre/{id}/reading', [\App\Http\Controllers\TheatreController::class, 'reading'])->whereNumber('id');
    Route::post('theatre/{id}/reading/{reading}/remove', [\App\Http\Controllers\TheatreController::class, 'removeReading'])->whereNumber('id')->whereNumber('reading');
    Route::post('theatre/{id}/report', [\App\Http\Controllers\TheatreController::class, 'report'])->whereNumber('id');
    Route::post('theatre/{id}/note', [\App\Http\Controllers\TheatreController::class, 'note'])->whereNumber('id');
    Route::resource('theatre', \App\Http\Controllers\TheatreController::class)->only(['index', 'create', 'store', 'show', 'edit', 'update'])->whereNumber('theatre');

    // PosInnova: the blood bank (App\Utils\BloodBank, App\Utils\BloodCare)
    Route::prefix('blood-bank')->controller(\App\Http\Controllers\BloodBankController::class)->whereNumber('id')->group(function () {
        Route::get('/', 'index');
        Route::get('find-patient', 'findPatient');
        Route::get('find-donor', 'findDonor');
        Route::get('donors', 'donors');
        Route::get('donate', 'donateForm');
        Route::post('donate', 'donate');
        Route::get('donors/{id}', 'donor');
        Route::post('donors/{id}', 'changeDonor');
        Route::get('donors/{id}/card', 'card');
        Route::post('donations/{id}/told', 'told');
        Route::get('bags', 'bags');
        Route::get('receive', 'receiveForm');
        Route::post('receive', 'receive');
        Route::post('throw-past', 'throwPast');
        Route::get('bags/{id}', 'showBag');
        Route::get('bags/{id}/label', 'label');
        Route::post('bags/{id}/test', 'testBag');
        Route::post('bags/{id}/throw', 'throwBag');
        Route::post('bags/{id}/send', 'sendBag');
        Route::post('bags/{id}/split', 'splitBag');
        Route::get('ask', 'askForm');
        Route::post('ask', 'ask');
        Route::get('requests', 'requestList');
        Route::get('requests/{id}', 'show');
        Route::get('requests/{id}/paper/{what}', 'paper');
        Route::post('requests/{id}/units', 'units');
        Route::post('requests/{id}/cancel', 'cancel');
        Route::post('requests/{id}/group', 'group');
        Route::post('requests/{id}/match', 'match');
        Route::post('issues/{id}/let-go', 'letGo');
        Route::post('issues/{id}/out', 'giveOut');
        Route::post('issues/{id}/back', 'takeBack');
        Route::post('issues/{id}/start', 'start');
        Route::post('issues/{id}/reading', 'reading');
        Route::post('issues/{id}/end', 'end');
        Route::post('issues/{id}/reaction', 'reaction');
        Route::post('issues/{id}/finding', 'finding');
        Route::post('readings/{id}/remove', 'removeReading');
        Route::get('follow-up', 'followUp');
    });

    // PosInnova: the registers: accidents and violence, HIV, tuberculosis, vaccination (App\Utils\Registers)
    Route::prefix('registers')->controller(\App\Http\Controllers\RegisterInjuryController::class)->whereNumber('id')->group(function () {
        Route::get('/', 'home');
        Route::get('find-patient', 'findPatient');
        Route::get('figures/{what}', 'figures');
        Route::get('accidents', 'index');
        Route::get('accidents/new', 'create');
        Route::post('accidents', 'store');
        Route::get('accidents/{id}', 'show');
        Route::get('accidents/{id}/edit', 'edit');
        Route::post('accidents/{id}', 'update');
        Route::post('accidents/{id}/care', 'care');
        Route::post('accidents/{id}/void', 'void');
        Route::get('accidents/{id}/certificate', 'paperForm');
        Route::post('accidents/{id}/certificate', 'writePaper');
        Route::post('certificates/{id}/handed', 'handed');
    });
    Route::prefix('registers/vaccines')->controller(\App\Http\Controllers\RegisterVaccineController::class)->whereNumber('id')->group(function () {
        Route::get('/', 'index');
        Route::get('late', 'late');
        Route::get('all', 'all');
        Route::post('new', 'newPerson');
        Route::get('card/{id}', 'card');
        Route::get('card/{id}/print', 'paper');
        Route::post('card/{id}/give', 'give');
        Route::post('card/{id}/elsewhere', 'elsewhere');
        Route::post('card/{id}/course', 'course');
        Route::post('card/{id}/close', 'close');
        Route::post('doses/{id}/after', 'after');
        Route::post('doses/{id}/void', 'void');
        Route::get('stock', 'stock');
        Route::post('stock', 'receive');
        Route::post('stock/{id}/{what}', 'batch');
    });
    Route::prefix('registers')->controller(\App\Http\Controllers\RegisterCareController::class)->where(['program' => 'hiv|tb|baby', 'id' => '[0-9]+', 'pid' => '[0-9]+'])->group(function () {
        Route::get('hiv/tests', 'testList');
        Route::post('hiv/tests', 'testStore');
        Route::post('hiv/tests/{id}/{what}', 'testAct');
        Route::get('{program}', 'index');
        Route::get('{program}/all', 'all');
        Route::get('{program}/new', 'create');
        Route::post('{program}', 'store');
        Route::post('{program}/pass', 'pass');
        Route::get('{program}/{id}', 'show');
        Route::get('{program}/{id}/edit', 'edit');
        Route::post('{program}/{id}', 'update');
        Route::get('{program}/{id}/paper/{what}', 'paper');
        Route::post('{program}/{id}/{what}', 'act');
        Route::post('{program}/{id}/{part}/{pid}/{what}', 'part');
    });

    // PosInnova: sickle cell disease (App\Utils\SickleCare); mental health, named people only (App\Utils\MindCare)
    Route::prefix('registers/sickle')->controller(\App\Http\Controllers\RegisterSickleController::class)->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('all', 'all');
        Route::get('new', 'create');
        Route::post('pass', 'pass');
        Route::get('{id}', 'show');
        Route::post('{id}', 'update');
        Route::get('{id}/edit', 'edit');
        Route::get('{id}/paper/{what}', 'paper')->whereIn('what', ['card', 'advice']);
        Route::post('{id}/{what}', 'act')->whereIn('what', ['visit', 'crisis', 'move', 'check', 'next', 'strike', 'end', 'again']);
    });
    Route::prefix('registers/mind')->controller(\App\Http\Controllers\RegisterMindController::class)->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('all', 'all');
        Route::get('new', 'create');
        Route::get('ask', 'askForm');
        Route::post('ask', 'askSend');
        Route::get('{id}', 'show');
        Route::post('{id}', 'update');
        Route::get('{id}/edit', 'edit');
        Route::get('{id}/paper', 'paper');
        Route::post('{id}/{what}', 'act')->whereIn('what', ['talk', 'plan', 'next', 'strike', 'end', 'again']);
    });

    // PosInnova: the dentist (App\Utils\DentalCare)
    Route::prefix('dental')->controller(\App\Http\Controllers\DentalController::class)->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::get('find', 'find');
        Route::get('figures', 'figures');
        Route::get('{id}', 'show');
        Route::get('{id}/paper/{what}', 'paper')->whereIn('what', ['plan', 'advice']);
        Route::post('{id}/{what}', 'act')->whereIn('what', ['mark', 'unmark', 'plan', 'bill', 'drop', 'health', 'work', 'strike', 'next']);
    });

    // PosInnova: physiotherapy (App\Utils\PhysioCare)
    Route::prefix('physio')->controller(\App\Http\Controllers\PhysioController::class)->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('find', 'find');
        Route::get('figures', 'figures');
        Route::get('new', 'create');
        Route::get('{id}', 'show');
        Route::post('{id}', 'update');
        Route::get('{id}/edit', 'edit');
        Route::get('{id}/paper/{what}', 'paper')->whereIn('what', ['sheet', 'report']);
        Route::post('{id}/{what}', 'act')->whereIn('what', ['session', 'buy', 'unbuy', 'bill', 'strike', 'next', 'end', 'again']);
    });

    // PosInnova: eye exams and glasses (App\Utils\EyeCare)
    Route::prefix('eyes')->controller(\App\Http\Controllers\EyeController::class)->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::get('find', 'find');
        Route::get('figures', 'figures');
        Route::get('exams/{id}', 'exam');
        Route::get('exams/{id}/paper/{what}', 'paper')->whereIn('what', ['glasses', 'sight']);
        Route::post('exams/{id}/{what}', 'act')->whereIn('what', ['order', 'ready', 'given', 'dropped', 'undo', 'next', 'strike']);
        Route::get('{id}', 'show');
        Route::get('{id}/new', 'create');
        Route::post('{id}/exams', 'store');
    });

    // PosInnova: the hourly sheet of intensive care (App\Utils\IntensiveCare)
    Route::prefix('icu')->controller(\App\Http\Controllers\IntensiveCareController::class)->where(['id' => '[0-9]+', 'admission' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::get('new/{admission}', 'create');
        Route::post('new/{admission}', 'store');
        Route::get('{id}', 'show');
        Route::get('{id}/write', 'write');
        Route::get('{id}/paper/{what}', 'paper')->whereIn('what', ['sheet', 'blank']);
        Route::post('{id}/{what}', 'act')->whereIn('what', ['goals', 'hour', 'order', 'line', 'out', 'pump', 'speed', 'new', 'stop', 'day', 'strike', 'end']);
    });

    // PosInnova: patients sent to another hospital, with the appointment (App\Utils\HospitalReferrals)
    Route::prefix('referrals')->controller(\App\Http\Controllers\HospitalReferralController::class)->where(['id' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::get('new', 'create');
        Route::post('/', 'store');
        Route::get('times', 'times');
        Route::get('{id}', 'show');
        Route::get('{id}/times', 'ownTimes');
        Route::post('{id}/{what}', 'act')->whereIn('what', ['received', 'time', 'file', 'decline', 'cancel']);
    });

    // PosInnova: the guide of specialists of a group of hospitals (App\Utils\SpecialistGuides)
    Route::prefix('specialist-guides')->controller(\App\Http\Controllers\SpecialistGuideController::class)->where(['id' => '[0-9]+', 'pid' => '[0-9]+', 'lid' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::post('join', 'join')->middleware('throttle:10,1,guide-join-send');
        Route::post('leave/{pid}', 'leave');
        Route::get('{id}', 'show');
        Route::post('{id}', 'update');
        Route::post('{id}/delete', 'destroy');
        Route::post('{id}/import', 'import');
        Route::post('{id}/places', 'storePlace');
        Route::post('{id}/places/{pid}', 'updatePlace');
        Route::post('{id}/places/{pid}/{what}', 'placeAct')->whereIn('what', ['checked', 'remove', 'part']);
        Route::get('{id}/places/{pid}/line/{lid?}', 'line');
        Route::post('{id}/places/{pid}/line/{lid?}', 'saveLine');
        Route::post('{id}/places/{pid}/line/{lid}/remove', 'removeLine');
    });

    // PosInnova: health campaigns, free tests outside the hospital (App\Utils\Campaigns)
    Route::prefix('campaigns')->controller(\App\Http\Controllers\CampaignController::class)->where(['id' => '[0-9]+', 'pid' => '[0-9]+', 'kid' => '[0-9]+'])->group(function () {
        Route::get('/', 'index');
        Route::post('/', 'store');
        Route::get('new', 'create');
        Route::get('products', 'products');
        Route::get('follow', 'follow');
        Route::get('slip', 'slip');
        Route::post('slip', 'arrive');
        Route::get('{id}', 'show');
        Route::post('{id}', 'update');
        Route::get('{id}/edit', 'edit');
        Route::get('{id}/type', 'type');
        Route::post('{id}/type', 'write');
        Route::get('{id}/apart', 'apart');
        Route::post('{id}/apart', 'writeApart');
        Route::get('{id}/people', 'people');
        Route::get('{id}/people/{pid}', 'person');
        Route::post('{id}/people/{pid}', 'change');
        Route::post('{id}/people/{pid}/{what}', 'personAct');
        Route::post('{id}/kits', 'kitAdd');
        Route::post('{id}/kits/{kid}/{what}', 'kitAct');
        Route::get('{id}/print', 'printing');
        Route::get('{id}/paper/{what}', 'paper');
        Route::get('{id}/report', 'report');
        Route::get('{id}/report/print', 'reportPaper');
        Route::get('{id}/lines', 'lines');
        Route::post('{id}/do/{what}', 'act');
    });

    //Maternity
    Route::post('antenatal/{id}/visit', [\App\Http\Controllers\AntenatalController::class, 'recordVisit']);
    Route::resource('antenatal', \App\Http\Controllers\AntenatalController::class)->only(['index', 'create', 'store', 'show']);
    Route::post('deliveries/{id}/void', [\App\Http\Controllers\DeliveryController::class, 'void']); // PosInnova safety step 4
    Route::resource('deliveries', \App\Http\Controllers\DeliveryController::class)->only(['index', 'create', 'store', 'show']);
    // PosInnova maternity: the family planning clinic
    Route::controller(\App\Http\Controllers\FamilyPlanningController::class)->prefix('family-planning')->group(function () {
        Route::get('/', 'index');
        Route::get('find', 'find');
        Route::post('settings', 'settings');
        Route::get('client/{id}', 'client')->whereNumber('id');
        Route::get('client/{id}/visit', 'visit')->whereNumber('id');
        Route::post('client/{id}/visit', 'saveVisit')->whereNumber('id');
        Route::post('client/{id}/end', 'end')->whereNumber('id');
        Route::get('client/{id}/card', 'card')->whereNumber('id');
        Route::get('visits/{id}', 'showVisit')->whereNumber('id');
        Route::post('visits/{id}/strike', 'strike')->whereNumber('id');
    });
    // PosInnova maternity: care after the birth, the mother and the baby
    Route::controller(\App\Http\Controllers\PostnatalController::class)->prefix('postnatal')->group(function () {
        Route::get('/', 'index');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::get('{id}/check', 'check')->whereNumber('id');
        Route::post('{id}/check', 'saveCheck')->whereNumber('id');
        Route::post('{id}/checks/{check}/strike', 'strike')->whereNumber('id');
        Route::post('{id}/end', 'end')->whereNumber('id');
    });
    // PosInnova maternity: the labour ward (partograph)
    Route::controller(\App\Http\Controllers\LabourController::class)->prefix('labour')->group(function () {
        Route::get('/', 'index');
        Route::get('create', 'create');
        Route::post('/', 'store');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::get('{id}/check', 'check')->whereNumber('id');
        Route::post('{id}/check', 'saveCheck')->whereNumber('id');
        Route::post('{id}/checks/{check}/strike', 'strike')->whereNumber('id');
        Route::post('{id}/end', 'end')->whereNumber('id');
        Route::get('{id}/print', 'printChart')->whereNumber('id');
        Route::post('settings', 'settings');
    });
    // PosInnova maternity: caesareans, from the labour ward to the baby (App\Utils\CaesareanCare)
    Route::get('caesareans', [\App\Http\Controllers\CaesareanController::class, 'index']);
    Route::get('caesareans/new', [\App\Http\Controllers\CaesareanController::class, 'create']);
    Route::post('caesareans', [\App\Http\Controllers\CaesareanController::class, 'store']);
    Route::post('caesareans/{id}/back', [\App\Http\Controllers\CaesareanController::class, 'back'])->whereNumber('id');
    Route::post('theatre/{id}/caesarean', [\App\Http\Controllers\CaesareanController::class, 'explain'])->whereNumber('id');
    // PosInnova maternity: a newborn helped to breathe at birth
    Route::controller(\App\Http\Controllers\NewbornResusController::class)->prefix('newborn-resus')->group(function () {
        Route::get('/', 'index');
        Route::get('create', 'create');
        Route::post('/', 'store');
        Route::get('{id}', 'show')->whereNumber('id');
        Route::post('{id}/strike', 'strike')->whereNumber('id');
    });
    // PosInnova: the growth of children under five
    Route::controller(\App\Http\Controllers\ChildGrowthController::class)->prefix('child-growth')->group(function () {
        Route::get('/', 'index');
        Route::get('find', 'find');
        Route::get('search', 'search');
        Route::get('child/{id}', 'show')->whereNumber('id');
        Route::get('child/{id}/weigh', 'create')->whereNumber('id');
        Route::post('child/{id}/weigh', 'store')->whereNumber('id');
        Route::post('child/{id}/end', 'end')->whereNumber('id');
        Route::get('child/{id}/card', 'card')->whereNumber('id');
        Route::get('visits/{id}', 'showVisit')->whereNumber('id');
        Route::post('visits/{id}/strike', 'strike')->whereNumber('id');
    });

    //Morgue
    Route::match(['get', 'post'], 'morgue/slots', [\App\Http\Controllers\MorgueController::class, 'slots']);
    Route::post('morgue/{id}/release', [\App\Http\Controllers\MorgueController::class, 'release']);
    Route::post('morgue/{id}/visit', [\App\Http\Controllers\MorgueController::class, 'recordVisit']);
    Route::post('morgue/{id}/receive', [\App\Http\Controllers\MorgueController::class, 'receive'])->whereNumber('id');
    Route::get('morgue/{id}/release-form', [\App\Http\Controllers\MorgueController::class, 'releaseForm'])->whereNumber('id');
    Route::resource('morgue', \App\Http\Controllers\MorgueController::class)->only(['index', 'create', 'store', 'show']);

    //Hospital reports
    Route::get('reports/hospital/dashboard', [\App\Http\Controllers\HospitalReportController::class, 'dashboard']);
    Route::get('reports/hospital/opd', [\App\Http\Controllers\HospitalReportController::class, 'opd']);
    Route::get('reports/hospital/admissions', [\App\Http\Controllers\HospitalReportController::class, 'admissions']);
    Route::get('reports/hospital/lab', [\App\Http\Controllers\HospitalReportController::class, 'lab']);
    Route::get('reports/hospital/ward', [\App\Http\Controllers\HospitalReportController::class, 'ward']);
    Route::get('reports/hospital/revenue', [\App\Http\Controllers\HospitalReportController::class, 'revenue']);
    Route::get('reports/hospital/mortality', [\App\Http\Controllers\HospitalReportController::class, 'mortality']);
    Route::get('reports/hospital/antenatal', [\App\Http\Controllers\HospitalReportController::class, 'antenatal']);
    Route::get('reports/hospital/morgue', [\App\Http\Controllers\HospitalReportController::class, 'morgue']);
    Route::get('reports/hospital/mutual-claims', [\App\Http\Controllers\HospitalReportController::class, 'mutualClaims']);

    //Clinic reports (hospital module)
    Route::get('clinic/reports', [\App\Http\Controllers\ClinicReportController::class, 'index']);
    Route::get('clinic/reports/{key}', [\App\Http\Controllers\ClinicReportController::class, 'show'])->where('key', '[a-z_]+');

    //PosInnova: tests and scans done in another facility (App\Utils\OutsideTests)
    Route::get('clinic/outside-tests', [\App\Http\Controllers\OutsideTestController::class, 'index']);
    Route::get('clinic/outside-tests/partners', [\App\Http\Controllers\OutsideTestController::class, 'partners']);
    Route::post('clinic/outside-tests/partners', [\App\Http\Controllers\OutsideTestController::class, 'savePartner']);
    Route::post('clinic/outside-tests/partners/{id}', [\App\Http\Controllers\OutsideTestController::class, 'savePartner'])->whereNumber('id');
    Route::post('clinic/outside-tests/partners/{id}/toggle', [\App\Http\Controllers\OutsideTestController::class, 'togglePartner'])->whereNumber('id');
    Route::get('clinic/outside-tests/{id}/slip', [\App\Http\Controllers\OutsideTestController::class, 'slip'])->whereNumber('id');
    Route::get('clinic/outside-tests/{id}', [\App\Http\Controllers\OutsideTestController::class, 'show'])->whereNumber('id');
    Route::post('clinic/outside-tests/{id}/result', [\App\Http\Controllers\OutsideTestController::class, 'saveResult'])->whereNumber('id');
    Route::post('clinic/outside-tests/{id}/amend', [\App\Http\Controllers\OutsideTestController::class, 'amend'])->whereNumber('id');
    Route::post('clinic/outside-tests/{id}/undo', [\App\Http\Controllers\OutsideTestController::class, 'undo'])->whereNumber('id');
    Route::post('clinic/outside-tests/{id}/cancel', [\App\Http\Controllers\OutsideTestController::class, 'cancel'])->whereNumber('id');

    //Clinic settings (hospital module)
    Route::post('clinic/attachments/{type}/{id}', [\App\Http\Controllers\ClinicAttachmentController::class, 'store'])->where('type', 'lab_request|imaging_request|consultation|outside_test|social_case|theatre_booking')->whereNumber('id');
    Route::get('clinic/exam-templates', [\App\Http\Controllers\ClinicExamTemplateController::class, 'index']);
    Route::get('clinic/exam-templates/guide', [\App\Http\Controllers\ClinicExamTemplateController::class, 'guide']);
    Route::get('clinic/exam-templates/create', [\App\Http\Controllers\ClinicExamTemplateController::class, 'create']);
    Route::post('clinic/exam-templates', [\App\Http\Controllers\ClinicExamTemplateController::class, 'store']);
    Route::post('clinic/exam-templates/ready-made', [\App\Http\Controllers\ClinicExamTemplateController::class, 'readyMade']);
    Route::post('clinic/exam-templates/images', [\App\Http\Controllers\ClinicExamTemplateController::class, 'uploadImage']);
    Route::post('clinic/exam-templates/preview', [\App\Http\Controllers\ClinicExamTemplateController::class, 'preview']);
    Route::get('clinic/exam-templates/{id}/edit', [\App\Http\Controllers\ClinicExamTemplateController::class, 'edit'])->whereNumber('id');
    Route::post('clinic/exam-templates/{id}', [\App\Http\Controllers\ClinicExamTemplateController::class, 'update'])->whereNumber('id');
    Route::post('clinic/exam-templates/{id}/delete', [\App\Http\Controllers\ClinicExamTemplateController::class, 'destroy'])->whereNumber('id');
    Route::post('clinic/exam-templates/{id}/duplicate', [\App\Http\Controllers\ClinicExamTemplateController::class, 'duplicate'])->whereNumber('id');
    Route::post('clinic/exam-templates/{id}/toggle', [\App\Http\Controllers\ClinicExamTemplateController::class, 'toggle'])->whereNumber('id');
    Route::get('clinic/attachments/{id}', [\App\Http\Controllers\ClinicAttachmentController::class, 'show'])->whereNumber('id');
    Route::post('clinic/attachments/{id}/delete', [\App\Http\Controllers\ClinicAttachmentController::class, 'destroy'])->whereNumber('id');
    Route::post('clinic/options', [\App\Http\Controllers\ClinicOptionController::class, 'quickAdd']);
    Route::get('clinic/doctor-lists', [\App\Http\Controllers\ClinicOptionController::class, 'index']);
    Route::post('clinic/doctor-lists', [\App\Http\Controllers\ClinicOptionController::class, 'store']);
    Route::post('clinic/doctor-lists/{id}', [\App\Http\Controllers\ClinicOptionController::class, 'update'])->whereNumber('id');
    Route::post('clinic/doctor-lists/{id}/delete', [\App\Http\Controllers\ClinicOptionController::class, 'destroy'])->whereNumber('id');
    Route::post('clinic/doctor-lists/{id}/move', [\App\Http\Controllers\ClinicOptionController::class, 'move'])->whereNumber('id');
    Route::get('clinic/settings', [\App\Http\Controllers\ClinicSettingsController::class, 'index']);
    Route::post('clinic/settings', [\App\Http\Controllers\ClinicSettingsController::class, 'update']);
    //PosInnova clinic phase 2: consultation packages and the doctor's queue
    // PosInnova inpatient billing: stay services (injections, dressings...)
    Route::get('clinic/hospital-services', [\App\Http\Controllers\HospitalServiceController::class, 'index']);
    Route::post('clinic/hospital-services', [\App\Http\Controllers\HospitalServiceController::class, 'store']);
    Route::put('clinic/hospital-services/{id}', [\App\Http\Controllers\HospitalServiceController::class, 'update']);
    Route::get('clinic/packages', [\App\Http\Controllers\ClinicPackageController::class, 'index']);
    Route::get('clinic/packages/create', [\App\Http\Controllers\ClinicPackageController::class, 'create']);
    Route::post('clinic/packages', [\App\Http\Controllers\ClinicPackageController::class, 'store']);
    Route::get('clinic/packages/{id}/edit', [\App\Http\Controllers\ClinicPackageController::class, 'edit']);
    Route::post('clinic/packages/{id}', [\App\Http\Controllers\ClinicPackageController::class, 'update']);
    Route::post('clinic/packages/{id}/delete', [\App\Http\Controllers\ClinicPackageController::class, 'destroy']);
    // PosInnova hospital step 2: emergencies and documents
    // PosInnova hospital step 3: ICD-10 search, allergies from the consultation, notifiable cases told to the district
    Route::get('clinic/icd10/search', [\App\Http\Controllers\ClinicPublicHealthController::class, 'icdSearch']);
    Route::post('patients/{id}/allergies', [\App\Http\Controllers\ClinicPublicHealthController::class, 'allergies']);
    Route::post('clinic/diagnoses/{id}/notified', [\App\Http\Controllers\ClinicPublicHealthController::class, 'notified']);
    Route::get('clinic/emergency', [\App\Http\Controllers\ClinicEmergencyController::class, 'index']);
    Route::get('clinic/emergency/create', [\App\Http\Controllers\ClinicEmergencyController::class, 'create']);
    Route::post('clinic/emergency', [\App\Http\Controllers\ClinicEmergencyController::class, 'store']);
    Route::post('clinic/emergency/{id}/triage', [\App\Http\Controllers\ClinicEmergencyController::class, 'retriage']);
    Route::post('clinic/emergency/{id}/person', [\App\Http\Controllers\ClinicEmergencyController::class, 'person']);
    Route::get('clinic/documents/create', [\App\Http\Controllers\ClinicDocumentController::class, 'create']);
    Route::post('clinic/documents', [\App\Http\Controllers\ClinicDocumentController::class, 'store']);
    Route::get('clinic/documents/{id}', [\App\Http\Controllers\ClinicDocumentController::class, 'show'])->whereNumber('id');
    Route::post('clinic/documents/{id}/void', [\App\Http\Controllers\ClinicDocumentController::class, 'void'])->whereNumber('id');
    Route::get('clinic/queue', [\App\Http\Controllers\ClinicQueueController::class, 'index']);
    Route::get('clinic/queue/waiting', [\App\Http\Controllers\ClinicQueueController::class, 'waiting']);
    Route::post('clinic/queue/{id}/start', [\App\Http\Controllers\ClinicQueueController::class, 'start']);
    Route::post('clinic/queue/{id}/let-through', [\App\Http\Controllers\ClinicQueueController::class, 'letThrough']);
    Route::post('clinic/queue/{id}/no-show', [\App\Http\Controllers\ClinicQueueController::class, 'noShow']);
    Route::post('clinic/queue/{id}/requeue', [\App\Http\Controllers\ClinicQueueController::class, 'requeue']);
    Route::post('clinic/queue/{id}/uncall', [\App\Http\Controllers\ClinicQueueController::class, 'uncall'])->whereNumber('id'); // PosInnova: back to the waiting room
    Route::get('clinic/dispensary', [\App\Http\Controllers\ClinicDispensaryController::class, 'index']);
    Route::get('clinic/dispensary/{id}', [\App\Http\Controllers\ClinicDispensaryController::class, 'show']);
    Route::post('clinic/dispensary/line/{id}/close', [\App\Http\Controllers\ClinicDispensaryController::class, 'close']);
    Route::post('clinic/dispensary/line/{id}/reopen', [\App\Http\Controllers\ClinicDispensaryController::class, 'reopen']);
    Route::get('clinic/plans', [\App\Http\Controllers\ClinicPlanController::class, 'index']);
    Route::get('clinic/plans/create', [\App\Http\Controllers\ClinicPlanController::class, 'create']);
    Route::get('clinic/plans/coverage', [\App\Http\Controllers\ClinicPlanController::class, 'coverage']);
    Route::post('clinic/plans', [\App\Http\Controllers\ClinicPlanController::class, 'store']);
    Route::post('clinic/plans/bill-now', [\App\Http\Controllers\ClinicPlanController::class, 'billNow']);
    Route::get('clinic/plans/{id}', [\App\Http\Controllers\ClinicPlanController::class, 'show']);
    Route::post('clinic/plans/{id}/cancel', [\App\Http\Controllers\ClinicPlanController::class, 'cancel']);
    Route::get('clinic/accounts', [\App\Http\Controllers\ClinicAccountController::class, 'index']);
    Route::get('clinic/accounts/{contact_id}', [\App\Http\Controllers\ClinicAccountController::class, 'show']);
    Route::post('clinic/accounts/{contact_id}/pay', [\App\Http\Controllers\ClinicAccountController::class, 'pay']);
    // PosInnova: one receipt for all of a patient's bills (a visit's, or those ticked on the account)
    Route::get('clinic/receipts/visit/{id}', [\App\Http\Controllers\ClinicReceiptController::class, 'visit'])->whereNumber('id');
    Route::get('clinic/receipts/patient/{contact_id}', [\App\Http\Controllers\ClinicReceiptController::class, 'patient'])->whereNumber('contact_id');
    // PosInnova: patients who cannot pay (a reduction, somebody who takes a part, a payment plan)
    Route::get('clinic/social', [\App\Http\Controllers\SocialHelpController::class, 'index']);
    Route::get('clinic/social/create', [\App\Http\Controllers\SocialHelpController::class, 'create']);
    Route::get('clinic/social/schedule', [\App\Http\Controllers\SocialHelpController::class, 'schedule']);
    Route::post('clinic/social', [\App\Http\Controllers\SocialHelpController::class, 'store']);
    Route::get('clinic/social/{id}', [\App\Http\Controllers\SocialHelpController::class, 'show'])->whereNumber('id');
    Route::get('clinic/social/{id}/edit', [\App\Http\Controllers\SocialHelpController::class, 'edit'])->whereNumber('id');
    Route::post('clinic/social/{id}', [\App\Http\Controllers\SocialHelpController::class, 'update'])->whereNumber('id');
    Route::get('clinic/social/{id}/agreement', [\App\Http\Controllers\SocialHelpController::class, 'agreement'])->whereNumber('id');
    Route::post('clinic/social/{id}/approve', [\App\Http\Controllers\SocialHelpController::class, 'approve'])->whereNumber('id');
    Route::post('clinic/social/{id}/refuse', [\App\Http\Controllers\SocialHelpController::class, 'refuse'])->whereNumber('id');
    Route::post('clinic/social/{id}/cancel', [\App\Http\Controllers\SocialHelpController::class, 'cancel'])->whereNumber('id');
    Route::post('clinic/social/{id}/put-back', [\App\Http\Controllers\SocialHelpController::class, 'putBack'])->whereNumber('id');
    Route::post('clinic/social/{id}/reminded', [\App\Http\Controllers\SocialHelpController::class, 'reminded'])->whereNumber('id');
    Route::get('clinic/insurers', [\App\Http\Controllers\ClinicInsurerController::class, 'index']);
    Route::get('clinic/insurers/create', [\App\Http\Controllers\ClinicInsurerController::class, 'create']);
    Route::post('clinic/insurers', [\App\Http\Controllers\ClinicInsurerController::class, 'store']);
    Route::get('clinic/insurers/{id}/edit', [\App\Http\Controllers\ClinicInsurerController::class, 'edit']);
    Route::post('clinic/insurers/{id}', [\App\Http\Controllers\ClinicInsurerController::class, 'update']);
    Route::post('clinic/insurers/{id}/delete', [\App\Http\Controllers\ClinicInsurerController::class, 'destroy']);
    Route::get('clinic/claims', [\App\Http\Controllers\ClinicClaimController::class, 'index']);
    Route::get('clinic/claims/create', [\App\Http\Controllers\ClinicClaimController::class, 'create']);
    Route::post('clinic/claims', [\App\Http\Controllers\ClinicClaimController::class, 'store']);
    Route::get('clinic/claims/{id}', [\App\Http\Controllers\ClinicClaimController::class, 'show']);
    Route::get('clinic/claims/{id}/print', [\App\Http\Controllers\ClinicClaimController::class, 'printClaim']);
    Route::post('clinic/claims/{id}/refresh', [\App\Http\Controllers\ClinicClaimController::class, 'refresh']);
    Route::post('clinic/claims/{id}/items/{share_id}/remove', [\App\Http\Controllers\ClinicClaimController::class, 'removeItem']);
    Route::post('clinic/claims/{id}/submit', [\App\Http\Controllers\ClinicClaimController::class, 'submit']);
    Route::post('clinic/claims/{id}/reopen', [\App\Http\Controllers\ClinicClaimController::class, 'reopen']);
    Route::post('clinic/claims/{id}/delete', [\App\Http\Controllers\ClinicClaimController::class, 'destroy']);
    Route::post('clinic/claims/{id}/settle', [\App\Http\Controllers\ClinicClaimController::class, 'settle']);
    Route::get('clinic/appointments', [\App\Http\Controllers\ClinicAppointmentController::class, 'index']);
    Route::post('clinic/appointments', [\App\Http\Controllers\ClinicAppointmentController::class, 'store']);
    Route::get('clinic/fees', [\App\Http\Controllers\ClinicFeeController::class, 'index']);
    Route::post('clinic/fees', [\App\Http\Controllers\ClinicFeeController::class, 'save']);
    Route::get('clinic/whatsapp', [\App\Http\Controllers\ClinicWhatsAppController::class, 'index']);
    Route::post('clinic/whatsapp', [\App\Http\Controllers\ClinicWhatsAppController::class, 'save']);
    Route::post('clinic/whatsapp/test-connection', [\App\Http\Controllers\ClinicWhatsAppController::class, 'testConnection']);
    Route::post('clinic/whatsapp/register', [\App\Http\Controllers\ClinicWhatsAppController::class, 'register']);
    Route::post('clinic/whatsapp/subscribe', [\App\Http\Controllers\ClinicWhatsAppController::class, 'subscribe']);
    Route::post('clinic/whatsapp/check-templates', [\App\Http\Controllers\ClinicWhatsAppController::class, 'checkTemplates']);
    Route::post('clinic/whatsapp/send-test', [\App\Http\Controllers\ClinicWhatsAppController::class, 'sendTest']);
    Route::post('clinic/whatsapp/new-verify-token', [\App\Http\Controllers\ClinicWhatsAppController::class, 'newVerifyToken']);
    Route::get('clinic/whatsapp/inbox', [\App\Http\Controllers\ClinicWhatsAppController::class, 'inbox']);
    Route::post('clinic/whatsapp/inbox/{id}/handled', [\App\Http\Controllers\ClinicWhatsAppController::class, 'handled']);
    Route::post('clinic/whatsapp/inbox/{id}/reply', [\App\Http\Controllers\ClinicWhatsAppController::class, 'reply']);
    // PosInnova: the hospital guide (every page explained + the glossary)
    Route::get('clinic/guide', [\App\Http\Controllers\WorkGuideController::class, 'index']);
    Route::get('clinic/my-practice', [\App\Http\Controllers\ClinicMyPracticeController::class, 'index']);
    Route::post('clinic/my-practice/fee', [\App\Http\Controllers\ClinicMyPracticeController::class, 'saveFee']);
    Route::post('clinic/my-practice/phone', [\App\Http\Controllers\ClinicMyPracticeController::class, 'savePhone']);
    Route::post('clinic/my-practice/specialty', [\App\Http\Controllers\ClinicMyPracticeController::class, 'saveSpecialty']);
    Route::get('clinic/appointments/upcoming', [\App\Http\Controllers\ClinicAppointmentController::class, 'upcoming']);
    Route::get('clinic/appointments/pending', [\App\Http\Controllers\ClinicAppointmentController::class, 'pending']);
    Route::get('clinic/activity', [\App\Http\Controllers\ClinicActivityController::class, 'index']);
    Route::get('clinic/alert/{key}', [\App\Http\Controllers\ClinicActivityController::class, 'open']);
    // the activity widget's list: clinic and E-Ride together (clinic/activity kept for pages still open)
    Route::get('activity', [\App\Http\Controllers\ClinicActivityController::class, 'index']);
    Route::get('clinic/appointments/free-slots', [\App\Http\Controllers\ClinicAppointmentController::class, 'freeSlots']);
    Route::post('clinic/appointments/doctor-cap/{doctor}', [\App\Http\Controllers\ClinicAppointmentController::class, 'storeDoctorCap']);
    Route::post('clinic/appointments/{id}/move', [\App\Http\Controllers\ClinicAppointmentController::class, 'move']);
    // PosInnova: specialists who do not come every week, and the people waiting for them (App\Utils\VisitingDays)
    Route::get('clinic/appointments/visiting', [\App\Http\Controllers\ClinicAppointmentController::class, 'visiting']);
    Route::post('clinic/appointments/waits', [\App\Http\Controllers\ClinicAppointmentController::class, 'storeWait']);
    Route::post('clinic/appointments/waits/{id}/told', [\App\Http\Controllers\ClinicAppointmentController::class, 'waitTold'])->whereNumber('id');
    Route::post('clinic/appointments/waits/{id}/close', [\App\Http\Controllers\ClinicAppointmentController::class, 'waitClose'])->whereNumber('id');
    Route::post('clinic/appointments/waits/{id}/book', [\App\Http\Controllers\ClinicAppointmentController::class, 'waitBook'])->whereNumber('id');
    Route::post('clinic/appointments/{id}/early-told', [\App\Http\Controllers\ClinicAppointmentController::class, 'earlyTold'])->whereNumber('id');
    Route::get('clinic/appointments/hours', [\App\Http\Controllers\ClinicAppointmentController::class, 'hours']);
    Route::post('clinic/appointments/hours', [\App\Http\Controllers\ClinicAppointmentController::class, 'storeHours']);
    Route::post('clinic/appointments/hours/{id}/delete', [\App\Http\Controllers\ClinicAppointmentController::class, 'deleteHours']);
    Route::post('clinic/appointments/days-off', [\App\Http\Controllers\ClinicAppointmentController::class, 'storeDayOff']);
    Route::post('clinic/appointments/days-off/{id}/delete', [\App\Http\Controllers\ClinicAppointmentController::class, 'deleteDayOff']);
    Route::get('clinic/appointments/{id}/review', [\App\Http\Controllers\ClinicAppointmentController::class, 'review'])->whereNumber('id');
    Route::post('clinic/appointments/{id}/confirm', [\App\Http\Controllers\ClinicAppointmentController::class, 'confirm']);
    Route::post('clinic/appointments/{id}/decline', [\App\Http\Controllers\ClinicAppointmentController::class, 'decline']);
    Route::post('clinic/appointments/{id}/cancel', [\App\Http\Controllers\ClinicAppointmentController::class, 'cancel']);
    Route::post('clinic/appointments/{id}/no-show', [\App\Http\Controllers\ClinicAppointmentController::class, 'noShow']);
    Route::post('clinic/appointments/{id}/reminded', [\App\Http\Controllers\ClinicAppointmentController::class, 'reminded']);

    //Hospital Departments
    Route::resource('departments', DepartmentController::class);

    //Department Issues
    Route::get('department-issues/print/{id}', [DepartmentIssueController::class, 'printVoucher']);
    Route::resource('department-issues', DepartmentIssueController::class)->except(['edit', 'update']);

    // Department Issue Report
    Route::get('/reports/department-issue', [DepartmentIssueReportController::class, 'index']);
    Route::get('/reports/department-issue/details', [DepartmentIssueReportController::class, 'details']);
    Route::get('/reports/department-issue/by-department', [DepartmentIssueReportController::class, 'byDepartment']);
    Route::get('/reports/department-issue/by-product', [DepartmentIssueReportController::class, 'byProduct']);
    Route::get('/reports/department-issue/by-period', [DepartmentIssueReportController::class, 'byPeriod']);

    Route::get('/opening-stock/add/{product_id}', [OpeningStockController::class, 'add']);
    Route::post('/opening-stock/save', [OpeningStockController::class, 'save']);

    //Customer Groups
    Route::resource('customer-group', CustomerGroupController::class);

    //Import opening stock
    Route::get('/import-opening-stock', [ImportOpeningStockController::class, 'index']);
    Route::post('/import-opening-stock/store', [ImportOpeningStockController::class, 'store']);

    //Sell return
    Route::get('validate-invoice-to-return/{invoice_no}', [SellReturnController::class, 'validateInvoiceToReturn']);
    // service staff replacement
    Route::get('validate-invoice-to-service-staff-replacement/{invoice_no}', [SellPosController::class, 'validateInvoiceToServiceStaffReplacement']);
    Route::put('change-service-staff/{id}', [SellPosController::class, 'change_service_staff'])->name('change_service_staff');

    Route::resource('sell-return', SellReturnController::class);
    Route::get('sell-return/get-product-row', [SellReturnController::class, 'getProductRow']);
    Route::get('/sell-return/print/{id}', [SellReturnController::class, 'printInvoice']);
    Route::get('/sell-return/add/{id}', [SellReturnController::class, 'add']);

    //Backup
    //PosInnova: Settings > Repair payments (sales whose change was subtracted twice)
    Route::get('payment-repair', [\App\Http\Controllers\PaymentRepairController::class, 'index']);
    Route::post('payment-repair', [\App\Http\Controllers\PaymentRepairController::class, 'repair']);

    // PosInnova: connection to the diocesan / body console (EdutrustPay), business Admins
    Route::get('diocesan-console', [\App\Http\Controllers\EdutrustPayController::class, 'index']);
    Route::put('diocesan-console', [\App\Http\Controllers\EdutrustPayController::class, 'update']);
    Route::post('diocesan-console/test', [\App\Http\Controllers\EdutrustPayController::class, 'test']);
    Route::post('diocesan-console/send-now', [\App\Http\Controllers\EdutrustPayController::class, 'sendNow']);
    Route::post('diocesan-console/retry', [\App\Http\Controllers\EdutrustPayController::class, 'retry']);
    // PosInnova: the statistics pages the diocesan console links to, and who from the health service may open them
    Route::post('diocesan-console/oversight', [\App\Http\Controllers\OversightController::class, 'grant']);
    Route::post('diocesan-console/oversight/{id}/revoke', [\App\Http\Controllers\OversightController::class, 'revoke'])->whereNumber('id');
    Route::get('oversight', [\App\Http\Controllers\OversightController::class, 'index']);
    Route::get('oversight/{business}', [\App\Http\Controllers\OversightController::class, 'hospitalPage'])->whereNumber('business');
    Route::get('oversight/{business}/statistics/{dataset}', [\App\Http\Controllers\OversightController::class, 'statistics'])->whereNumber('business')->where('dataset', '[A-Za-z0-9._-]+');
    Route::get('oversight/{business}/activity', [\App\Http\Controllers\OversightController::class, 'activity'])->whereNumber('business');
    Route::get('oversight/{business}/stock', [\App\Http\Controllers\OversightController::class, 'stock'])->whereNumber('business');
    Route::get('oversight/{business}/money', [\App\Http\Controllers\OversightController::class, 'money'])->whereNumber('business');
    // PosInnova: health indicators for the diocesan health coordinator (contract 1.6)
    Route::get('health-indicators', [\App\Http\Controllers\HealthIndicatorController::class, 'index']);
    Route::post('health-indicators', [\App\Http\Controllers\HealthIndicatorController::class, 'save']);
    Route::get('health-indicators/matching', [\App\Http\Controllers\HealthIndicatorController::class, 'matching']);
    Route::put('health-indicators/matching', [\App\Http\Controllers\HealthIndicatorController::class, 'saveMatching']);
    Route::get('health-indicators/matching/products', [\App\Http\Controllers\HealthIndicatorController::class, 'matchingProducts']);
    Route::get('health-indicators/month', [\App\Http\Controllers\HealthIndicatorController::class, 'month']);
    Route::get('health-indicators/assign', [\App\Http\Controllers\HealthIndicatorController::class, 'assign']);
    Route::put('health-indicators/assign', [\App\Http\Controllers\HealthIndicatorController::class, 'saveAssign']);
    Route::post('health-indicators/refresh', [\App\Http\Controllers\HealthIndicatorController::class, 'refresh']);
    Route::post('health-indicators/starter', [\App\Http\Controllers\HealthIndicatorController::class, 'starter']);
    Route::get('backup/download/{file_name}', [BackUpController::class, 'download']);
    Route::post('backup/{id}/delete', [BackUpController::class, 'delete'])->name('delete_backup');
    Route::post('backup/run', [BackUpController::class, 'create'])->name('backup.run');
    Route::resource('backup', BackUpController::class)->only('index');

    Route::get('selling-price-group/activate-deactivate/{id}', [SellingPriceGroupController::class, 'activateDeactivate']);
    Route::get('update-product-price', [SellingPriceGroupController::class, 'updateProductPrice'])->name('update-product-price');
    Route::get('export-product-price', [SellingPriceGroupController::class, 'export']);
    Route::post('import-product-price', [SellingPriceGroupController::class, 'import']);

    Route::resource('selling-price-group', SellingPriceGroupController::class);

    Route::resource('notification-templates', NotificationTemplateController::class)->only(['index', 'store']);
    Route::get('notification/get-template/{transaction_id}/{template_for}', [NotificationController::class, 'getTemplate']);
    Route::post('notification/send', [NotificationController::class, 'send']);

    Route::post('/purchase-return/update', [CombinedPurchaseReturnController::class, 'update']);
    Route::get('/purchase-return/edit/{id}', [CombinedPurchaseReturnController::class, 'edit']);
    Route::post('/purchase-return/save', [CombinedPurchaseReturnController::class, 'save']);
    Route::post('/purchase-return/get_product_row', [CombinedPurchaseReturnController::class, 'getProductRow']);
    Route::get('/purchase-return/create', [CombinedPurchaseReturnController::class, 'create']);
    Route::get('/purchase-return/add/{id}', [PurchaseReturnController::class, 'add']);
    Route::resource('/purchase-return', PurchaseReturnController::class)->except('create');

    Route::get('/discount/activate/{id}', [DiscountController::class, 'activate']);
    Route::post('/discount/mass-deactivate', [DiscountController::class, 'massDeactivate']);
    Route::resource('discount', DiscountController::class);

    Route::prefix('account')->group(function () {
        Route::resource('/account', AccountController::class);
        Route::get('/fund-transfer/{id}', [AccountController::class, 'getFundTransfer']);
        Route::post('/fund-transfer', [AccountController::class, 'postFundTransfer']);
        Route::get('/deposit/{id}', [AccountController::class, 'getDeposit']);
        Route::post('/deposit', [AccountController::class, 'postDeposit']);
        Route::get('/close/{id}', [AccountController::class, 'close']);
        Route::get('/activate/{id}', [AccountController::class, 'activate']);
        Route::get('/delete-account-transaction/{id}', [AccountController::class, 'destroyAccountTransaction']);
        Route::get('/edit-account-transaction/{id}', [AccountController::class, 'editAccountTransaction']);
        Route::post('/update-account-transaction/{id}', [AccountController::class, 'updateAccountTransaction']);
        Route::get('/get-account-balance/{id}', [AccountController::class, 'getAccountBalance']);
        Route::get('/balance-sheet', [AccountReportsController::class, 'balanceSheet']);
        Route::get('/trial-balance', [AccountReportsController::class, 'trialBalance']);
        Route::get('/payment-account-report', [AccountReportsController::class, 'paymentAccountReport']);
        Route::get('/link-account/{id}', [AccountReportsController::class, 'getLinkAccount']);
        Route::post('/link-account', [AccountReportsController::class, 'postLinkAccount']);
        Route::get('/cash-flow', [AccountController::class, 'cashFlow']);
    });

    Route::resource('account-types', AccountTypeController::class);

    //Restaurant module
    Route::prefix('modules')->group(function () {
        Route::resource('tables', Restaurant\TableController::class);
        Route::resource('modifiers', Restaurant\ModifierSetsController::class);

        //Map modifier to products
        Route::get('/product-modifiers/{id}/edit', [Restaurant\ProductModifierSetController::class, 'edit']);
        Route::post('/product-modifiers/{id}/update', [Restaurant\ProductModifierSetController::class, 'update']);
        Route::get('/product-modifiers/product-row/{product_id}', [Restaurant\ProductModifierSetController::class, 'product_row']);

        Route::get('/add-selected-modifiers', [Restaurant\ProductModifierSetController::class, 'add_selected_modifiers']);

        Route::get('/kitchen', [Restaurant\KitchenController::class, 'index']);
        Route::get('/kitchen/mark-as-cooked/{id}', [Restaurant\KitchenController::class, 'markAsCooked']);
        Route::post('/refresh-orders-list', [Restaurant\KitchenController::class, 'refreshOrdersList']);
        Route::post('/refresh-line-orders-list', [Restaurant\KitchenController::class, 'refreshLineOrdersList']);

        Route::get('/orders', [Restaurant\OrderController::class, 'index']);
        Route::get('/orders/mark-as-served/{id}', [Restaurant\OrderController::class, 'markAsServed']);
        Route::get('/data/get-pos-details', [Restaurant\DataController::class, 'getPosDetails']);
        Route::get('/data/check-staff-pin', [Restaurant\DataController::class, 'checkStaffPin']);
        Route::get('/orders/mark-line-order-as-served/{id}', [Restaurant\OrderController::class, 'markLineOrderAsServed']);
        Route::get('/print-line-order', [Restaurant\OrderController::class, 'printLineOrder']);
    });

    Route::get('bookings/get-todays-bookings', [Restaurant\BookingController::class, 'getTodaysBookings']);
    Route::resource('bookings', Restaurant\BookingController::class);

    Route::resource('types-of-service', TypesOfServiceController::class);
    Route::get('sells/edit-shipping/{id}', [SellController::class, 'editShipping']);
    Route::put('sells/update-shipping/{id}', [SellController::class, 'updateShipping']);
    Route::get('shipments', [SellController::class, 'shipments']);

    Route::post('upload-module', [Install\ModulesController::class, 'uploadModule']);
    Route::delete('manage-modules/destroy/{module_name}', [Install\ModulesController::class, 'destroy']);
    Route::resource('manage-modules', Install\ModulesController::class)
        ->only(['index', 'update']);
    Route::get('regenerate', [Install\ModulesController::class, 'regenerate']);

    Route::resource('warranties', WarrantyController::class);

    Route::resource('dashboard-configurator', DashboardConfiguratorController::class)
    ->only(['edit', 'update']);

    Route::get('view-media/{model_id}', [SellController::class, 'viewMedia']);

    //common controller for document & note
    Route::get('get-document-note-page', [DocumentAndNoteController::class, 'getDocAndNoteIndexPage']);
    Route::post('post-document-upload', [DocumentAndNoteController::class, 'postMedia']);
    Route::resource('note-documents', DocumentAndNoteController::class);
    Route::resource('purchase-order', PurchaseOrderController::class);
    Route::get('get-purchase-orders/{contact_id}', [PurchaseOrderController::class, 'getPurchaseOrders']);
    Route::get('get-purchase-order-lines/{purchase_order_id}', [PurchaseController::class, 'getPurchaseOrderLines']);
    Route::get('edit-purchase-orders/{id}/status', [PurchaseOrderController::class, 'getEditPurchaseOrderStatus']);
    Route::put('update-purchase-orders/{id}/status', [PurchaseOrderController::class, 'postEditPurchaseOrderStatus']);
    // PosInnova: price requests (requests for quotation) to suppliers — App\Utils\PriceRequests
    Route::prefix('price-requests')->group(function () {
        $P = \App\Http\Controllers\PriceRequestController::class;
        Route::get('/', [$P, 'index']);
        Route::get('create', [$P, 'create']);
        Route::post('/', [$P, 'store']);
        Route::get('find/products', [$P, 'products']);
        Route::get('find/suppliers', [$P, 'suppliers']);
        Route::get('find/low-stock', [$P, 'lowStock']);
        Route::get('find/requisition/{rid}', [$P, 'requisition'])->whereNumber('rid');
        Route::get('{id}', [$P, 'show'])->whereNumber('id');
        Route::get('{id}/edit', [$P, 'edit'])->whereNumber('id');
        Route::put('{id}', [$P, 'update'])->whereNumber('id');
        Route::get('{id}/print', [$P, 'printView'])->whereNumber('id');
        foreach (['send', 'approve', 'refuse', 'close', 'reopen', 'cancel', 'choose', 'link', 'order'] as $act) {
            Route::post('{id}/'.$act, [$P, $act])->whereNumber('id');
        }
        Route::post('{id}/suppliers', [$P, 'addSuppliers'])->whereNumber('id');
        Route::delete('{id}/suppliers/{sid}', [$P, 'removeSupplier'])->whereNumber('id')->whereNumber('sid');
        Route::get('{id}/suppliers/{sid}/send/{via}', [$P, 'sendTo'])->whereNumber('id')->whereNumber('sid')->whereIn('via', ['wa', 'mail']);
        Route::post('{id}/suppliers/{sid}/copied', [$P, 'copied'])->whereNumber('id')->whereNumber('sid');
        Route::get('{id}/suppliers/{sid}/file', [$P, 'file'])->whereNumber('id')->whereNumber('sid');
    });
    Route::resource('sales-order', SalesOrderController::class)->only(['index']);
    // PosInnova: deposits on sales orders (App\Utils\OrderDeposits)
    Route::get('sales-order/{id}/deposit', [\App\Http\Controllers\OrderDepositController::class, 'show'])->whereNumber('id');
    Route::post('sales-order/{id}/deposit', [\App\Http\Controllers\OrderDepositController::class, 'take'])->whereNumber('id');
    Route::post('sales-order/{id}/deposit/back', [\App\Http\Controllers\OrderDepositController::class, 'giveBack'])->whereNumber('id');
    Route::post('sales-order/{id}/deposit/keep', [\App\Http\Controllers\OrderDepositController::class, 'keep'])->whereNumber('id');
    Route::get('sales-order/{id}/paper', [\App\Http\Controllers\OrderDepositController::class, 'paper'])->whereNumber('id');
    Route::get('get-sales-orders/{customer_id}', [SalesOrderController::class, 'getSalesOrders']);
    Route::get('get-sales-order-lines', [SellPosController::class, 'getSalesOrderLines']);
    Route::get('edit-sales-orders/{id}/status', [SalesOrderController::class, 'getEditSalesOrderStatus']);
    Route::put('update-sales-orders/{id}/status', [SalesOrderController::class, 'postEditSalesOrderStatus']);
    Route::get('reports/activity-log', [ReportController::class, 'activityLog']);
    Route::get('reports/activity-log/summary', [ReportController::class, 'activityLogSummary']);
    Route::get('reports/activity-log/export', [ReportController::class, 'activityLogExport']);
    Route::post('reports/activity-log/review', [ReportController::class, 'activityLogReview'])->middleware('throttle:60,1,reports-activity-log-review-send');
    Route::get('reports/activity-log/{id}', [ReportController::class, 'activityLogDetail'])->whereNumber('id');
    Route::get('user-location/{latlng}', [HomeController::class, 'getUserLocation']);
});

/*
|--------------------------------------------------------------------------
| Patient Portal (hospital module) — external, separate `patient` guard
|--------------------------------------------------------------------------
*/
// PosInnova clinic: Meta's WhatsApp webhook (public; /webhook/* is outside CSRF) and the privacy notice Meta asks for
Route::get('webhook/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'verify']);
Route::post('webhook/whatsapp', [\App\Http\Controllers\WhatsAppWebhookController::class, 'receive']);
Route::get('privacy', [\App\Http\Controllers\ClinicWhatsAppController::class, 'privacy'])->middleware('language');

// Public clinic page (hospital module) — no login; the clinic is resolved from the slug
Route::middleware(['setData', 'language'])->prefix('c')->name('clinic-public.')->group(function () {
    Route::get('{slug}', [\App\Http\Controllers\ClinicPublicController::class, 'show'])->name('show');
    Route::get('{slug}/dr/{doctor}', [\App\Http\Controllers\ClinicPublicController::class, 'show'])->whereNumber('doctor')->name('doctor');
    Route::get('{slug}/slots', [\App\Http\Controllers\ClinicPublicController::class, 'slots'])->name('slots');
    Route::post('{slug}/book', [\App\Http\Controllers\ClinicPublicController::class, 'book'])->middleware('throttle:12,1,book-send2')->name('book');
    // the clinic's own patient portal: its logo and name on the sign-in page, remembered on the phone
    Route::get('{slug}/portal', fn ($slug) => redirect()->route('portal.login', ['c' => $slug]))->name('portal');
});

// PosInnova: the public guide of specialists: which one, in which hospital, on which days (App\Utils\SpecialistGuides)
Route::middleware(['setData'])->prefix('guide')->controller(\App\Http\Controllers\SpecialistGuidePublicController::class)->group(function () {
    Route::get('{slug}', 'show')->name('guide.show');
    Route::get('{slug}/poster', 'poster')->name('guide.poster');
});

// PosInnova: a patient sent to a hospital that is not on this system: the page of the link (App\Utils\HospitalReferrals)
Route::middleware(['setData'])->prefix('ref')->where(['token' => '[A-Za-z0-9]{40}'])->controller(\App\Http\Controllers\HospitalReferralPublicController::class)->group(function () {
    Route::get('{token}', 'show');
    Route::post('{token}/open', 'open')->middleware('throttle:8,1,ref-open-send');
    Route::post('{token}/{what}', 'act')->whereIn('what', ['time', 'decline', 'came', 'answer'])->middleware('throttle:12,1,ref-act-send');
});

// PosInnova: the page a supplier opens from a price request link — no login, the token is theirs
Route::middleware(['setData'])->prefix('q')->group(function () {
    // the open link: any supplier types their name and phone, then answers on their own page
    Route::get('o/{open}', [\App\Http\Controllers\PriceRequestPublicController::class, 'join'])->where('open', '[A-Za-z0-9]{30,64}');
    Route::post('o/{open}', [\App\Http\Controllers\PriceRequestPublicController::class, 'joinPost'])->where('open', '[A-Za-z0-9]{30,64}')->middleware('throttle:10,1,o-send');
    Route::get('{token}', [\App\Http\Controllers\PriceRequestPublicController::class, 'show'])->where('token', '[A-Za-z0-9]{30,64}');
    Route::post('{token}', [\App\Http\Controllers\PriceRequestPublicController::class, 'answer'])->where('token', '[A-Za-z0-9]{30,64}')->middleware('throttle:20,1,answer-send2');
});

// PosInnova online shop: the customer's side (link and QR code) — no login; Fapshi's webhook under /webhook
Route::middleware(['setData'])->group(function () {
    $P = \App\Http\Controllers\ShopPublicController::class;
    Route::get('shop', [$P, 'home']);
    Route::get('shop/{slug}', [$P, 'show'])->where('slug', '[a-z0-9-]{3,60}');
    Route::get('shop/{slug}/items', [$P, 'items'])->where('slug', '[a-z0-9-]{3,60}')->middleware('throttle:300,1,shop-items');
    Route::get('shop/{slug}/img/{variation}', [$P, 'img'])->where('slug', '[a-z0-9-]{3,60}')->whereNumber('variation');
    Route::post('shop/{slug}/order', [$P, 'order'])->where('slug', '[a-z0-9-]{3,60}')->middleware('throttle:30,1,shop-order-send');
    Route::get('shop/{slug}/o/{token}', [$P, 'track'])->where(['slug' => '[a-z0-9-]{3,60}', 'token' => '[A-Za-z0-9]{40}']);
    Route::get('shop/{slug}/o/{token}/status', [$P, 'status'])->where(['slug' => '[a-z0-9-]{3,60}', 'token' => '[A-Za-z0-9]{40}'])->middleware('throttle:300,1,shop-o-status');
    Route::post('shop/{slug}/o/{token}/cancel', [$P, 'cancel'])->where(['slug' => '[a-z0-9-]{3,60}', 'token' => '[A-Za-z0-9]{40}'])->middleware('throttle:60,1,shop-o-cancel-send');
    Route::post('shop/{slug}/o/{token}/pay', [$P, 'pay'])->where(['slug' => '[a-z0-9-]{3,60}', 'token' => '[A-Za-z0-9]{40}'])->middleware('throttle:60,1,shop-o-pay-send');
    Route::post('webhook/fapshi-shop/{code}', [$P, 'webhook'])->where('code', '[a-z0-9]{20}')->middleware('throttle:60,1,webhook-fapshi-shop-send');
});

// PosInnova: Fapshi's notice that a subscription was paid (App\Utils\SubscriptionPay::webhook)
Route::post('webhook/fapshi-subscription', [\App\Http\Controllers\SubscriptionPayController::class, 'webhook'])->middleware('throttle:120,1,webhook-fapshi-subscription-send');

Route::middleware(['setData', 'language'])->prefix('portal')->name('portal.')->group(function () {
    Route::get('login', [\App\Http\Controllers\PatientPortal\AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [\App\Http\Controllers\PatientPortal\AuthController::class, 'login'])->name('login.submit');
    Route::post('logout', [\App\Http\Controllers\PatientPortal\AuthController::class, 'logout'])->name('logout');
    Route::get('lang/{locale}', [\App\Http\Controllers\PatientPortal\AuthController::class, 'setLocale'])->name('lang');
    Route::get('offline', fn () => view('patient_portal.offline'))->name('offline');
    Route::get('manifest.webmanifest', fn () => response()->json([
        'name' => 'Patient Portal', 'short_name' => 'Portal', 'start_url' => url('portal'),
        'scope' => url('portal').'/', 'display' => 'standalone', 'orientation' => 'portrait',
        'theme_color' => '#0f766e', 'background_color' => '#f5fbfa',
        'icons' => [
            ['src' => asset('img/pwa-icon-192.png'), 'sizes' => '192x192', 'type' => 'image/png', 'purpose' => 'any'],
            ['src' => asset('img/pwa-icon-512.png'), 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'any'],
        ],
    ])->header('Content-Type', 'application/manifest+json'))->name('manifest');

    Route::middleware(['PatientPortalAuth'])->group(function () {
        Route::get('/', [\App\Http\Controllers\PatientPortal\PortalController::class, 'dashboard'])->name('dashboard');
        Route::get('visits', [\App\Http\Controllers\PatientPortal\PortalController::class, 'visits'])->name('visits');
        Route::get('visits/{id}', [\App\Http\Controllers\PatientPortal\PortalController::class, 'visitShow'])->name('visit-show');
        Route::get('prescriptions', [\App\Http\Controllers\PatientPortal\PortalController::class, 'prescriptions'])->name('prescriptions');
        Route::get('plan', [\App\Http\Controllers\PatientPortal\PortalController::class, 'plan'])->name('plan');
        Route::get('appointments', [\App\Http\Controllers\PatientPortal\AppointmentController::class, 'index'])->name('appointments');
        Route::get('appointments/new', [\App\Http\Controllers\PatientPortal\AppointmentController::class, 'create'])->name('appointment-create');
        Route::get('appointments/slots', [\App\Http\Controllers\PatientPortal\AppointmentController::class, 'slots'])->name('appointment-slots');
        Route::post('appointments', [\App\Http\Controllers\PatientPortal\AppointmentController::class, 'store'])->name('appointment-store');
        Route::post('appointments/{id}/cancel', [\App\Http\Controllers\PatientPortal\AppointmentController::class, 'cancel'])->name('appointment-cancel');
        Route::get('lab-results', [\App\Http\Controllers\PatientPortal\PortalController::class, 'labResults'])->name('lab-results');
        Route::get('lab-results/{id}', [\App\Http\Controllers\PatientPortal\PortalController::class, 'labShow'])->name('lab-show');
        Route::get('imaging', [\App\Http\Controllers\PatientPortal\PortalController::class, 'imaging'])->name('imaging');
        Route::get('attachments/{id}', [\App\Http\Controllers\ClinicAttachmentController::class, 'portalShow'])->whereNumber('id')->name('attachment');
        Route::get('consultations/{id}/report', [\App\Http\Controllers\PatientPortal\PortalController::class, 'consultationReport'])->whereNumber('id')->name('consultation-report');
        Route::get('admissions', [\App\Http\Controllers\PatientPortal\PortalController::class, 'admissions'])->name('admissions');
        Route::get('maternity', [\App\Http\Controllers\PatientPortal\PortalController::class, 'maternity'])->name('maternity');
        Route::get('bills', [\App\Http\Controllers\PatientPortal\PortalController::class, 'bills'])->name('bills');
        Route::get('bills/{id}/receipt', [\App\Http\Controllers\PatientPortal\PortalController::class, 'billReceipt'])->name('bill-receipt');
        Route::get('profile', [\App\Http\Controllers\PatientPortal\PortalController::class, 'profile'])->name('profile');
        Route::get('profile/edit', [\App\Http\Controllers\PatientPortal\PortalController::class, 'profileEdit'])->name('profile-edit');
        Route::post('profile', [\App\Http\Controllers\PatientPortal\PortalController::class, 'profileUpdate'])->name('profile-update');
        // the patient's own PIN: required at the first sign-in with a PIN made by the system, any time after
        Route::get('pin', [\App\Http\Controllers\PatientPortal\PortalController::class, 'pinForm'])->name('pin');
        Route::post('pin', [\App\Http\Controllers\PatientPortal\PortalController::class, 'pinUpdate'])->middleware('throttle:10,1,pin-send')->name('pin-update');
    });
});

// Route::middleware(['EcomApi'])->prefix('api/ecom')->group(function () {
//     Route::get('products/{id?}', [ProductController::class, 'getProductsApi']);
//     Route::get('categories', [CategoryController::class, 'getCategoriesApi']);
//     Route::get('brands', [BrandController::class, 'getBrandsApi']);
//     Route::post('customers', [ContactController::class, 'postCustomersApi']);
//     Route::get('settings', [BusinessController::class, 'getEcomSettings']);
//     Route::get('variations', [ProductController::class, 'getVariationsApi']);
//     Route::post('orders', [SellPosController::class, 'placeOrdersApi']);
// });

//common route
Route::middleware(['auth'])->group(function () {
    Route::get('/logout', [App\Http\Controllers\Auth\LoginController::class, 'logout'])->name('logout');
});

Route::middleware(['setData', 'auth', 'SetSessionData', 'language', 'timezone'])->group(function () {
    Route::get('/load-more-notifications', [HomeController::class, 'loadMoreNotifications']);
    Route::get('/get-total-unread', [HomeController::class, 'getTotalUnreadNotifications']);
    Route::get('/purchases/print/{id}', [PurchaseController::class, 'printInvoice']);
    Route::get('/purchases/{id}', [PurchaseController::class, 'show']);
    Route::get('/download-purchase-order/{id}/pdf', [PurchaseOrderController::class, 'downloadPdf'])->name('purchaseOrder.downloadPdf');
    Route::get('/sells/{id}', [SellController::class, 'show']);
    Route::get('/sells/{transaction_id}/print', [SellPosController::class, 'printInvoice'])->name('sell.printInvoice');
    Route::get('/download-sells/{transaction_id}/pdf', [SellPosController::class, 'downloadPdf'])->name('sell.downloadPdf');
    Route::get('/download-quotation/{id}/pdf', [SellPosController::class, 'downloadQuotationPdf'])
        ->name('quotation.downloadPdf');
    Route::get('/download-packing-list/{id}/pdf', [SellPosController::class, 'downloadPackingListPdf'])
        ->name('packing.downloadPdf');
    Route::get('/sells/invoice-url/{id}', [SellPosController::class, 'showInvoiceUrl']);
    Route::get('/show-notification/{id}', [HomeController::class, 'showNotification']);
    Route::post('/sell/check-invoice-number', [SellController::class, 'checkInvoiceNumber']);
});