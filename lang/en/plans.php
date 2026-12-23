<?php

// Business Lite and Business Plus (App\Utils\PlanLevel), quotations (App\Utils\PlanQuotes), the administrator's screens and the sign-up with free days.
return [
    'menu' => 'Quotations',
    'quotation' => 'Quotation',
    'name_lite' => 'Business Lite', 'name_plus' => 'Business Plus',
    'level' => 'Level',
    'level_lite' => 'small businesses sign up and pay alone. Hospital, hotel, laundry, gym, salaries, accounting, online shop, E-Ride and the AI assistant are off.',
    'level_plus' => 'every feature.',

    'saves' => 'You save :amount',
    'lite_desc' => 'One shop and its team',

    // limits of Lite
    'misfit_module' => 'Business Lite does not include what you use now: :what. Ask us for a Business Plus quotation.',
    'misfit_branches' => '{1} Business Lite is for :max branch and you have :n. Ask us for a Business Plus quotation.|[2,*] Business Lite is for :max branches and you have :n. Ask us for a Business Plus quotation.',
    'misfit_users' => 'Business Lite is for :max people who sign in and you have :n. Remove the access of some of them, or ask us for a Business Plus quotation.',
    'max_more' => 'Business Plus has no such limit.',
    'ask_quote' => 'Ask for a quotation',
    'locked_t' => 'With Business Plus',
    'locked_s' => 'These features come with Business Plus. We set them up with you, and your products, sales and customers stay as they are.',

    // sign-up and free days
    'reg_trial' => ':n days free, until :date. Then :price.',
    'reg_trial_s' => 'Nothing to pay today. At the end you choose a month or a year.',
    'reg_phone' => 'Business phone',
    'reg_phone_need' => 'Write the phone number of the business (at least 8 digits).',
    'reg_plus_t' => 'We set this up with you',
    'reg_plus_s' => 'A clinic or a hotel needs beds, rooms, prices and roles prepared before the first day. Tell us about yours and you get a clear quotation.',
    'reg_plus_only' => 'Clinics and hotels are set up by our team. Ask for a quotation here.',
    'trial_ready' => 'Your business is ready. Your :n free days end on :date. Start with your first product.',
    'trial_used' => 'Your business is ready. This phone number already had its free days, so choose your plan and pay to start.',
    'trial_now' => 'Free days',
    'trial_s' => 'You can pay now or on the last day: the time you pay for starts after the free days, so none is lost.',
    'trial_free' => 'First :n days free',
    'via_trial' => 'Free days', 'via_quotation' => 'Quotation',
    'plus_card_t' => 'Need more? Business Plus',
    'plus_card_s' => 'Several branches, hospital, hotel, salaries, accounting, online shop or an assistant that answers about your business. You keep everything you have.',

    // asking
    'ask_t' => 'Ask for your quotation',
    'ask_s' => 'Tell us about your business. We call you, then send a clear price. It costs nothing.',
    'ask_s_own' => 'Tell us what you need. We call you, then send a clear price. Your data stays as it is.',
    'sent_t' => 'We have your request', 'sent_s' => 'Thank you. We will contact :name on :phone.', 'sent_s0' => 'Thank you. We will contact you soon.',
    'sent_wa' => 'Talk to us on WhatsApp', 'sent_wa_text' => 'Hello, I asked for a Business Plus quotation for :name.', 'sent_home' => 'Back to my business', 'sent_site' => 'Back to the site',
    'f_name' => 'Name of the business', 'f_type' => 'Kind of business', 'f_choose' => 'Choose', 'f_city' => 'Town', 'f_person' => 'Your name', 'f_phone' => 'Phone or WhatsApp', 'f_email' => 'Email', 'f_opt' => 'if you want',
    'f_branches' => 'How many branches', 'f_users' => 'How many people will use it', 'f_needs' => 'What do you need?', 'f_message' => 'Something else we should know',
    'f_send' => 'Send my request', 'f_sending' => 'Sending', 'f_private' => 'We use this only to answer you.', 'f_check' => 'Look at the boxes marked in red.',
    'f_required' => 'Fill in this box.', 'f_phone_bad' => 'Write a phone number with at least 8 digits.', 'f_email_bad' => 'This email address is not complete.',
    'need_branches' => 'Several branches', 'need_hospital' => 'Clinic or hospital', 'need_hotel' => 'Hotel rooms', 'need_payroll' => 'Salaries', 'need_accounting' => 'Accounting', 'need_shop' => 'Sell online',
    'need_offline' => 'Work without internet', 'need_import' => 'Bring in my present data', 'need_training' => 'Train my team', 'need_hardware' => 'Computer, printer or scanner',

    // the quotation, as the client sees it
    'q_for' => 'For', 'q_attn' => 'Contact', 'q_date' => 'Date', 'q_until' => 'Valid until', 'q_costs' => 'What it costs', 'q_gets' => 'What you get', 'q_question' => 'A question? Write to us on WhatsApp',
    'q_draft_seen' => 'Draft: only you can see this page until you send it.',
    'c_what' => 'What', 'c_amount' => 'Amount', 'c_once' => 'Paid once', 'c_year' => 'Paid every year', 'c_month' => 'Paid every month', 'c_included' => 'Included', 'c_discount' => 'Discount', 'c_total' => 'To pay to start',
    'c_then_year' => 'After the first year: :amount per year.', 'c_then_month' => 'After the first month: :amount per month.', 'c_first' => 'First payment: :amount. The rest later: :rest.',
    'g_branches' => '{0} As many branches as you want|{1} 1 branch|[2,*] :n branches', 'g_users' => '{0} as many users as you want|{1} 1 user|[2,*] :n users', 'g_lite' => 'Till, stock, purchases, debts and reports',
    'a_t' => 'Your answer', 'a_s' => 'Accept to reserve this price. You can pay right after, or later.', 'a_name' => 'Your full name', 'a_note' => 'A word for us', 'a_yes' => 'I accept', 'a_no' => 'No, thank you',
    'a_name_need' => 'Write your full name first.', 'a_thanks_yes' => 'Thank you. Your quotation is accepted.', 'a_thanks_no' => 'Thank you for telling us. We will contact you.',
    'p_t' => 'Payment', 'p_done' => 'Everything is paid', 'p_yes' => 'Accepted by :name on :date', 'p_got' => 'Received on :date', 'p_all' => 'Paid', 'p_left' => 'Left to pay', 'p_first' => 'First payment', 'p_amount' => 'Amount to pay now',
    'p_btn' => 'Pay with Mobile Money', 'p_opening' => 'Opening the payment page', 'p_help' => 'You can pay in several parts. A secure Fapshi page opens; confirm with your code on your phone.', 'p_help_fee' => 'You can pay in several parts. A secure Fapshi page opens and adds the Mobile Money fee; confirm with your code on your phone.',
    'p_off' => 'To pay, call us on :phone.', 'p_next' => 'We are preparing your business and will call you.', 'p_live' => 'Your business is open. Welcome.',
    'back_ok' => 'We received :amount. Thank you.', 'back_wait' => 'We are waiting for your payment.', 'back_wait_s' => 'Confirm on your phone. This page changes by itself.', 'back_no' => 'The payment did not go through. Nothing was taken. You can try again.', 'back_problem' => 'We received something that does not match. We are checking and will call you.',
    'pdf_how' => 'Open this address to accept and pay, or sign below:', 'pdf_name' => 'Name', 'pdf_sign' => 'Signature',
    'wa_quote' => "Hello :person, here is the quotation :number for :business. You can read it, accept it and pay here:\n:url", 'wa_question' => 'Hello, I have a question about the quotation :number.',

    // refusals
    'q_locked' => 'This quotation was already answered. Write a new one.', 'q_no_lines' => 'Write at least one line.', 'q_past' => 'The last day must be today or later.',
    'q_expired' => 'This quotation was valid until :date. Write to us for a new one.', 'q_closed_accepted' => 'This quotation is already accepted.', 'q_closed_declined' => 'You said no to this quotation. Write to us if you changed your mind.', 'q_closed_replaced' => 'A newer quotation replaced this one. Look at our last message.', 'q_closed_draft' => 'This quotation is not ready yet.',
    'pay_not_accepted' => 'The client must accept the quotation first.', 'pay_wrong' => 'The amount must be between 1 and what is left: :left.', 'pay_nothing' => 'There is nothing to pay here.',
    'start_not_accepted' => 'The client has not accepted the quotation yet.', 'start_done' => 'This plan was already started.', 'start_no_business' => 'Create or choose the business first.',

    // the administrator
    'i_lead' => 'Who asks for Business Plus, what you offered and what they paid.', 'i_new' => 'New request', 'i_find' => 'Name, phone or number', 'i_none' => 'Nobody here.', 'i_client' => 'Already uses the system', 'i_left' => ':amount left to pay', 'i_opened' => 'Opened by the client', 'i_unopened' => 'Not opened yet', 'i_noquote' => 'Not written',
    'tab_open' => 'In progress', 'tab_new' => 'To answer', 'tab_quoted' => 'Sent', 'tab_won' => 'Accepted', 'tab_live' => 'Working', 'tab_lost' => 'Lost', 'tab_all' => 'All',
    'c_who' => 'Client', 'c_kind' => 'Business', 'c_when' => 'Asked on', 'c_state' => 'State',
    'st_new' => 'New', 'st_talking' => 'To answer', 'st_quoted' => 'Quotation sent', 'st_won' => 'Accepted', 'st_live' => 'Working', 'st_lost' => 'Lost',
    'qs_draft' => 'Draft', 'qs_sent' => 'Waiting for an answer', 'qs_accepted' => 'Accepted', 'qs_declined' => 'Refused', 'qs_replaced' => 'Replaced', 'qs_expired' => 'Too late',
    'step_ask' => 'Request', 'step_quote' => 'Quotation', 'step_yes' => 'Yes', 'step_setup' => 'Set up', 'step_live' => 'Working',
    'src_page' => 'Asked on the site', 'src_app' => 'Asked from inside the system', 'src_admin' => 'Written by you',
    'v_size' => 'Size', 'v_branches' => '{1} :n branch|[2,*] :n branches', 'v_users' => '{1} :n person|[2,*] :n people', 'v_needs' => 'Needs', 'v_notes' => 'Your notes (the client never sees them)', 'v_lost' => 'Mark as lost', 'v_reopen' => 'Open again',
    'v_write' => 'Write the quotation', 'v_write2' => 'Write a new one', 'v_wa' => 'Send on WhatsApp', 'v_copy' => 'Copy the link', 'v_see' => 'See as the client', 'v_older' => 'Older quotations', 'v_del_ask' => 'Delete this draft?',
    'v_opened' => 'The client opened it on :date.', 'v_unopened' => 'The client has not opened it yet.', 'v_said_no' => 'Refused by :name on :date', 'v_unused' => 'On Business Lite this client paid :amount that they will not use if they start Plus today. You can take it off as a discount.',
    'm_t' => 'Money', 'm_hand' => 'Write down money received', 'm_how' => 'How', 'm_note' => 'Note or reference', 'med_cash' => 'Cash', 'med_bank' => 'Bank transfer', 'med_momo' => 'Mobile Money',
    'b_t' => 'The business', 'b_none' => 'It does not exist in the system yet. The form is filled with what the client told you.', 'b_create' => 'Create the business', 'b_exists' => 'Or it is already here:', 'b_link' => 'Use this one', 'b_unlink' => 'Another business',
    'b_start_s' => 'Business Plus starts today and ends on :date. The plan running now stops; no data moves.', 'b_unpaid' => 'Nothing has been paid yet.', 'b_start' => 'Start Business Plus', 'b_live' => 'Business Plus is running until :date.',
    'w_lines' => 'Lines', 'w_qty' => 'Qty', 'w_price' => 'Price', 'w_when' => 'Paid', 'w_once' => 'Once', 'w_period' => 'Each period', 'w_add' => 'Add a line', 'w_interval' => 'The period is', 'w_years' => 'a year', 'w_months' => 'a month', 'w_first' => 'First payment', 'w_first_all' => 'All at once',
    'w_gets' => 'What the client gets', 'w_person' => 'Contact',
    'w_branches' => 'Branches', 'w_users' => 'Users', 'w_zero' => '0 means no limit.', 'w_modules' => 'Features to switch on', 'w_note' => 'Words for the client', 'w_note_ph' => 'Dates, what is included, what the client prepares', 'w_lang' => 'Language of the client',
    'w_send' => 'Save and make it ready to send', 'w_draft' => 'Keep as a draft', 'w_copied' => 'Lines copied from your last quotation.',
    'line_setup' => 'Setting up the system', 'line_training' => 'Training the team', 'line_year' => 'Business Plus, one year',
    'q_ready' => 'The quotation is ready. Send its link to the client.', 'q_deleted' => 'Draft deleted.', 'saved' => 'Saved.', 'pay_saved' => 'Payment written down.', 'linked' => 'This request is now about :name.', 'started' => 'Business Plus is running for :name.', 'prefilled' => 'Filled from the request of :name. After saving, you come back to the request to start the plan.',
    'l_t' => 'Business Lite', 'l_on' => 'On sale: :prices, :days free days.', 'l_change' => 'Change the plans', 'l_off' => 'No Business Lite plan is on sale. The site offers only quotations.', 'l_free' => 'A free plan is also open to everyone: :names. Make it private, or nobody will pay.',
    's_t' => 'The front page', 's_on' => 'On', 's_off' => 'Off', 's_s' => 'When it is on, visitors see the presentation page first. Your clients\' own sign-in pages do not change.', 's_see' => 'See the page', 's_go' => 'Make it the front page', 's_stop' => 'Take it off', 's_ask' => 'See the request form',
    'landing_on' => 'The presentation page is now the front page.', 'landing_off' => 'The front page is the old one again.',

    // the bubble
    'bub_new' => '{1} A business asks for a quotation|[2,*] :n businesses ask for a quotation', 'bub_new_s' => 'Call them, then write the quotation.',
    'bub_won' => '{1} A quotation was accepted|[2,*] :n accepted quotations', 'bub_won_s' => 'Follow the payment and set the business up.',
    'bub_trial' => '{1} Your free days end tomorrow|[2,*] Your free days end in :n days', 'bub_trial_today' => 'Your free days end today',
];
