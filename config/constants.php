<?php

return [

    /*
    |--------------------------------------------------------------------------
    | App Constants
    |--------------------------------------------------------------------------
    |List of all constants for the app
    */

    'langs' => [
        'en' => ['full_name' => 'English', 'short_name' => 'English'],
        'fr' => ['full_name' => 'French - Français', 'short_name' => 'French'],
    ],
    'langs_rtl' => ['ar'],
    'non_utf8_languages' => ['ar', 'hi', 'ps'],

    'document_size_limit' => '5000000', //in Bytes,
    'image_size_limit' => '5000000', //in Bytes

    'asset_version' => 802,
    // public/js/vendor.js + public/css/vendor.css: bump ONLY when those two files change (they are cached a year)
    'vendor_asset_version' => 2,

    // Phase 6 — Inventory count recount queue thresholds.
    // A counted line is flagged for recount when |diff_qty| / theoretical * 100 >= pct
    // OR |diff_value| >= value. Set either to 0 to disable that trigger.
    // ENV overrides: INVENTORY_COUNT_RECOUNT_THRESHOLD_PCT, INVENTORY_COUNT_RECOUNT_THRESHOLD_VALUE
    'inventory_count_recount_threshold_pct' => env('INVENTORY_COUNT_RECOUNT_THRESHOLD_PCT', 20),
    'inventory_count_recount_threshold_value' => env('INVENTORY_COUNT_RECOUNT_THRESHOLD_VALUE', 10000),

    'disable_purchase_in_other_currency' => true,

    'iraqi_selling_price_adjustment' => false,

    //currency_precision & quantity_precision moved to business settings

    'product_img_path' => 'img',

    'enable_sell_in_diff_currency' => false,
    'currency_exchange_rate' => 1,
    'orders_refresh_interval' => 600, //Auto refresh interval on Kitchen and Orders page in seconds,

    'pos_recent_transactions_display_limit' => env('POS_RECENT_TRANSACTIONS_DISPLAY_LIMIT', 10), //Controls how many recent transactions are shown in POS recent transactions list default is 10

    'default_date_format' => 'm/d/Y', //Default date format to be used if session is not set. All valid formats can be found on https://www.php.net/manual/en/function.date.php

    'new_notification_count_interval' => 60, //Interval to check for new notifications in seconds;Default is 60sec

    'administrator_usernames' => env('ADMINISTRATOR_USERNAMES'),
    'SHOW_REPAIR_STATUS_LOGIN_SCREEN' => env('SHOW_REPAIR_STATUS_LOGIN_SCREEN', true),
    'allow_registration' => env('ALLOW_REGISTRATION', true),

    // Who sells and supports the system: shown on the public pages and on quotations (App\Http\Controllers\PlanController)
    'innova_email' => env('INNOVA_EMAIL', 'contact@i-nnovacmr.com'),
    'innova_phone' => env('INNOVA_PHONE', '+237 671 008 494'),
    'innova_address' => env('INNOVA_ADDRESS', 'Belgocam Building, 1st Floor, Commercial Avenue, Bamenda'),

    // A business's web name (its /b/{slug} sign-in page) this installation opens by default: the front page goes
    // there, and /login shows it when the computer remembers no other business. Empty: no business is chosen.
    'default_business' => env('DEFAULT_BUSINESS', ''),

    // Each business at its own sub-address, {web name}.{this domain} (e.g. gents-clinic.pos.innovakickstarter.com):
    // its sign-in page, and installed as its own app. Empty (local installations): off, nothing changes.
    'business_subdomains' => env('BUSINESS_SUBDOMAINS', ''),

    // PosInnova online shop: Fapshi (Mobile Money) addresses; a test bed points the sandbox at a fake
    'fapshi_sandbox_url' => env('FAPSHI_SANDBOX_URL', 'https://sandbox.fapshi.com'),
    'fapshi_live_url' => env('FAPSHI_LIVE_URL', 'https://live.fapshi.com'),
    // The server's public IP address, shown to a business that brings its own domain name (its DNS points
    // there). Empty: looked up from BUSINESS_SUBDOMAINS.
    'server_ip' => env('SERVER_IP', ''),
    'app_title' => env('APP_TITLE'),

    'google_recaptcha_key' => env('GOOGLE_RECAPTCHA_KEY'),
    'google_recaptcha_secret' => env('GOOGLE_RECAPTCHA_SECRET'),
    'enable_recaptcha' => env('ENABLE_RECAPTCHA', false),
    // Enable disposable email validation (public registration)
    'do_not_allow_disposable_email' => env('DO_NOT_ALLOW_DISPOSABLE_EMAIL', false),
    
    'mpdf_temp_path' => storage_path('app/pdf'), //Temporary path used by mpdf

    'document_upload_mimes_types' => ['application/pdf' => '.pdf',
        'text/csv' => '.csv',
        'application/zip' => '.zip',
        'application/msword' => '.doc',
        'application/vnd.openxmlformats-officedocument.wordprocessingml.document' => '.docx',
        'image/jpeg' => '.jpeg',
        'image/jpg' => '.jpg',
        'image/png' => '.png',

    ], //List of MIME type: https://developer.mozilla.org/en-US/docs/Web/HTTP/Basics_of_HTTP/MIME_types/Common_types
    'show_report_606' => false,
    'show_report_607' => false,
    'whatsapp_base_url' => 'https://wa.me',
    'enable_crm_call_log' => false,
    'enable_product_bulk_edit' => false,  //Will be depreciated in future
    'enable_convert_draft_to_invoice' => false, //Experimental beta feature.
    'enable_download_pdf' => false,         //Experimental feature
    'invoice_scheme_separator' => '-',
    'show_payments_recovered_today' => false, //Displays payment recovered today table on dashboard
    'enable_b2b_marketplace' => false,
    'enable_contact_assign' => true, //Used in add/edit contacts screen
    'show_payment_type_on_contact_pay' => false,
    'enable_gst_report_india' => env('ENABLE_GST_REPORT_INDIA', false),
    'enable_secondary_unit' => false, //Experimental feature, may depreciate
];