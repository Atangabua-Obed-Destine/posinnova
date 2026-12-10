<?php

// PosInnova: dashboards (App\Analytics, resources/views/analytics, public/js/pi-dash.js)
return [
    'menu' => 'Dashboards',
    't_owner' => 'How the business is doing',
    'd_owner' => 'Sales, profit, money and what needs attention',
    // filters
    'p_today' => 'Today', 'p_yesterday' => 'Yesterday', 'p_this_week' => 'This week', 'p_this_month' => 'This month', 'p_last_month' => 'Last month',
    'p_this_quarter' => 'This quarter', 'p_this_year' => 'This year', 'p_last_year' => 'Last year', 'p_custom' => 'Choose dates',
    'compare' => 'Compare with', 'c_previous' => 'the period before', 'c_last_year' => 'the same dates last year', 'c_none' => 'nothing',
    'from' => 'From', 'to' => 'To', 'apply' => 'Show', 'branch' => 'Branch', 'branch_all' => 'All branches',
    'refresh' => 'Refresh', 'present' => 'Present', 'print' => 'Print / PDF', 'tv' => 'TV screen',
    'exit' => 'Exit', 'next' => 'Next', 'prev' => 'Previous', 'slide_of' => ':n / :of', 'auto' => 'Move on by itself',
    'updated' => 'Figures of :time', 'loading' => 'Working out the figures…', 'error' => 'The figures could not be loaded. Check the connection and try again.',
    'vs' => 'vs :dates', 'compared_with' => 'Compared with :dates', 'no_data' => 'Nothing in these dates.',
    'see_figures' => 'See the figures', 'hide_figures' => 'Hide the figures', 'save_png' => 'Save as picture', 'open' => 'Open the report',
    'click_hint' => 'Click a bar to open its list.',
    'by_hour' => 'by hour', 'by_day' => 'by day', 'by_week' => 'by week', 'by_month' => 'by month',
    // figure cards
    'k_sales' => 'Sales', 'k_gross' => 'Gross profit', 'k_net' => 'Net profit', 'k_expenses' => 'Expenses', 'k_received' => 'Money received',
    'k_owed_to_you' => 'Customers owe you', 'k_you_owe' => 'You owe suppliers', 'k_customers' => 'Customers served',
    'n_sales' => '{1} :n sale · average :avg|[2,*] :n sales · average :avg', 'n_sales_short' => '{1} :n sale|[2,*] :n sales',
    'margin' => ':pct% of sales', 'n_customers' => '{0} nobody|{1} :n customer|[2,*] :n customers', 'n_suppliers' => '{0} nobody|{1} :n supplier|[2,*] :n suppliers',
    'returns' => 'Returns :amount',
    // widgets
    'w_trend' => 'Sales and profit', 's_sales' => 'Sales', 's_gross' => 'Gross profit', 's_expenses' => 'Expenses', 's_sales_then' => 'Sales :dates',
    'w_waterfall' => 'From sales to net profit', 'wf_revenue' => 'Sales', 'wf_cogs' => 'Cost of goods', 'wf_gross' => 'Gross profit',
    'wf_discounts' => 'Discounts', 'wf_expenses' => 'Expenses', 'wf_losses' => 'Stock losses', 'wf_other' => 'Other', 'wf_net' => 'Net profit',
    'w_categories' => 'What sells, by category', 'other' => 'Others', 'no_category' => 'No category',
    'w_products' => 'Best sellers', 'prod_note' => ':qty sold · margin :pct%',
    'w_hours' => 'Busiest hours (number of sales)', 'wd_0' => 'Mon', 'wd_1' => 'Tue', 'wd_2' => 'Wed', 'wd_3' => 'Thu', 'wd_4' => 'Fri', 'wd_5' => 'Sat', 'wd_6' => 'Sun',
    'w_branches' => 'Sales by branch', 'branch_note' => ':n sales · gross profit :gross',
    'w_expenses' => 'Expenses by category', 'w_customers' => 'Customers who buy most',
    'w_ages' => 'What customers owe, by age', 'age_0_30' => '0–30 days', 'age_31_60' => '31–60 days', 'age_61_90' => '61–90 days', 'age_90' => 'Over 90 days',
    'owed_to_you' => 'Owed to you',
    'w_attention' => 'Needs your attention', 'attention_none' => 'Nothing needs your attention right now.',
];
