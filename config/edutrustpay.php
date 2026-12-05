<?php

/*
|--------------------------------------------------------------------------
| EdutrustPay reporting client (the diocesan / body console)
|--------------------------------------------------------------------------
|
| Each business that is switched on PUSHES a signed summary of each calendar
| month to its body's EdutrustPay console. The console never reaches in here.
| The address, institution reference, key id and secret are entered per
| business on its own settings page (Settings > Diocesan console), never in
| .env. A business with nothing configured is simply skipped.
|
*/

return [
    // What the settings page offers when the field is empty.
    'default_endpoint' => env('EDUTRUSTPAY_DEFAULT_ENDPOINT', 'https://edutrustpay.innovakickstarter.com'),

    // Delivery: written to the outbox first, sent separately, retried with backoff.
    // A hospital on its own server may be offline for hours; a month must never be lost.
    'timeout' => (int) env('EDUTRUSTPAY_TIMEOUT', 30),
    'max_attempts' => (int) env('EDUTRUSTPAY_MAX_ATTEMPTS', 12),
    'backoff_minutes' => [1, 5, 15, 60, 240, 720],

    // The console accepts 60 requests a minute per key. A backfill stays well below.
    'max_sends_per_business_per_run' => 40,

    /*
    | What PosInnova reports. Declare only what is computed from real records:
    | on the console a missing figure and a zero are different facts.
    |   ledger       income / spending by SYSCOHADA group, cash, control totals
    |   receivables  customers and insurers owing (class 41), aged
    |   payables     suppliers owed (class 40), aged
    |   payroll      staff cost and CNPS / tax withheld (payroll module, when used)
    |   bank_recon   the month's completed bank reconciliation, when there is one
    |   integrity    ledger hash, reversals, entries added after the month ended
    |   staff        number, name, department, post. Never pay.
    | Not sent: budget (annual budgets are sent as the budget sheet), students,
    | enrolment, fees (schools only).
    */
    'capabilities' => ['ledger', 'receivables', 'payables', 'payroll', 'bank_recon', 'integrity', 'staff',
        // contract 1.5, hospitals and pharmacies only (see app/EdutrustPay/HealthFigures.php)
        'health_activity', 'pharmacy', 'insurance', 'health_controls',
        // contract 1.6: the health indicators the hospital confirmed (app/EdutrustPay/Indicators)
        'indicators',
        // contract 1.10: the month day by day, hospitals and pharmacies (app/EdutrustPay/DailyFigures.php)
        'daily'],

    // A month is "final" once its accounting period is closed; with no period
    // row, after this many days past month end.
    'assume_final_after_days' => (int) env('EDUTRUSTPAY_FINAL_AFTER_DAYS', 10),

    // Users whose username starts with one of these are the supplier's support
    // accounts, not hospital staff, and are left out of the staff list.
    'staff_excluded_prefixes' => ['kentojava', 'innova', 'support'],
];
