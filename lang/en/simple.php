<?php

// PosInnova: the shop on a telephone (/simple, App\Utils\PhoneShop). Short words: read by people who sell, not by accountants.
// A sentence with | has one form for 1 and another for more (public/js/simple.js, and trans_choice here).
return [
    'title' => 'My shop',

    // the five places
    'today' => 'Today', 'products' => 'Products', 'sell' => 'Sell', 'customers' => 'Customers', 'more' => 'More', 'mine' => 'My sales',

    // today
    'came' => 'came in today',
    'sold' => 'Sold', 'owed' => 'On credit', 'spent' => 'Spent',
    'better' => 'You sold :amount more than last :day. Good day.',
    'less' => 'You sold :amount less than last :day, and the day is not over.',
    'same' => 'You sold as much as last :day.',
    'count' => 'One sale so far today.|:n sales so far today.',
    'none' => 'No sale yet today. Tap Sell for the first one.',
    'a_spend' => 'Money spent', 'a_buy' => 'Goods bought', 'a_paid' => 'A debt is paid',
    'q' => 'Did you spend anything today?',
    'qs' => 'Transport, food, airtime: then you know what remains.',
    'no_nothing' => 'No, nothing', 'yes' => 'Yes', 'no' => 'No',
    'feed' => 'What happened today',
    'feed_none' => 'Your sales, what you spend and the debts paid will be listed here.',
    'mine_none' => 'Your sales of today will be listed here.',
    'cash' => 'Cash', 'momo' => 'Mobile Money', 'credit' => 'On credit', 'other' => 'Another way',
    'cash_s' => 'Money in the hand', 'momo_s' => 'MTN or Orange', 'credit_s' => 'The customer pays later',
    'days' => ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'],
    'days1' => ['S', 'M', 'T', 'W', 'T', 'F', 'S'],

    // selling
    'type' => 'Type the amount', 'choose' => 'Choose products', 'another' => 'Add another item', 'next' => 'Next',
    'erase' => 'Erase',
    'items' => ':n item|:n items',
    'item' => 'Item',
    'how' => 'How do they pay?',
    'what' => 'What was sold? (you can leave it empty)',
    'change' => 'Change the price', 'agreed' => 'Price agreed', 'ok' => 'OK',
    'who' => 'Who takes it on credit?',
    'name' => 'Name', 'phone' => 'Phone number (for WhatsApp)', 'now' => 'How much do they pay now?',
    'keep' => 'Save', 'keeping' => 'Saving…', 'again' => 'New sale', 'try' => 'Try again', 'back' => 'Go back', 'close' => 'Close',
    'howmany' => 'How many?',
    'search' => 'Search', 'nothing_found' => 'Nothing found with this word.',
    'no_products' => 'You have no products yet. You can sell now by typing the amount, and add your products when you have a moment.',
    'any_name' => 'Sale by amount', 'extra' => 'Agreed price',
    'sure' => 'Is this correct?', 'over_yes' => 'Sell anyway', 'unusual_yes' => 'Yes, it is correct', 'reason' => 'What happened?',
    'short' => ':name: your count says only :n left.', 'short_none' => ':name: your count says none is left.',
    'short_fix' => 'Correct the number in Products first, then sell.',

    // after a sale
    'done' => 'Sold', 'receipt' => 'Receipt', 'send' => 'Send the receipt on WhatsApp', 'pick' => 'WhatsApp opens and you choose the person. Nothing to set up.',
    'pick_to' => 'WhatsApp opens on :name, with the message ready.', 'auto' => 'The receipt goes to :name on WhatsApp by itself.',
    'r_total' => 'Total: :amount', 'r_paid' => 'Paid: :amount (:how)', 'r_left' => 'Left to pay: :amount', 'r_credit' => 'On credit, to pay: :amount',
    'r_less' => 'Price reduced by :amount', 'r_no' => 'Receipt :no of :date', 'r_thanks' => 'Thank you!',
    'p_done' => 'Money received', 'p_got' => ':name has paid :amount (:how).', 'p_clear' => 'Nothing left to pay.', 'p_send' => 'Tell them on WhatsApp',

    // customers
    'owes' => 'owes', 'clear' => 'Owes nothing', 'since' => 'For :n day|For :n days', 'since0' => 'Since today',
    'owing' => 'One person owes you this money.|:n people owe you this money.', 'nobody' => 'Nobody owes you money.',
    'no_customers' => 'A customer is added by itself the first time they take something on credit.',
    'remind' => 'Remind them on WhatsApp', 'they' => 'They paid', 'got' => 'How much did they give?',
    'remind_msg' => 'Hello :name, this is :shop. A small reminder: :amount is left to pay. Thank you!',
    'whopaid' => 'Who paid?',

    // products
    'left' => ':n left', 'nostock' => 'Not counted', 'low' => 'Nearly finished: :n left', 'out' => 'Finished', 'minus' => 'To count again',
    'add' => 'Add a product', 'add_s' => 'What you sell, with its price',
    'pname' => 'Name of the product', 'price' => 'Selling price', 'count_q' => 'How many do you have? (if you know)', 'cost' => 'What does one cost you? (if you know)',
    'earn' => 'You earn :amount on each one.', 'loss' => 'You lose :amount on each one.',
    'hide' => 'Stop selling it', 'hide_q' => 'Stop selling :name? Its past sales stay.', 'hidden' => ':name is no longer for sale.',
    'added' => ':name is added.', 'more_products' => 'These are the products you sell most. Search to find the others.',

    // money spent, goods bought
    'howmuch' => 'How much?', 'forwhat' => 'What for?', 'note' => 'A word about it (you can leave it empty)',
    'spends' => ['Transport', 'Food', 'Airtime', 'Rent', 'Electricity', 'Water', 'Helper’s pay', 'Other'],
    'paidby' => 'Paid with',
    'bwhat' => 'What did you buy?', 'bqty' => 'How many?', 'btotal' => 'How much did you pay in total?',
    'bprice' => 'New: at what price will you sell one? (leave empty if it is not for sale)',
    'cat_goods' => 'Goods to sell', 'bought' => ':name: :n more in your shop.',
    'saved' => 'Saved.', 'undo' => 'Take back this entry', 'undo_q' => 'Take back this entry? It will be as if it had not happened.', 'undone' => 'Taken back.',

    // more
    'biz' => 'How is my business doing?', 'biz_s' => 'This week in plain words',
    'ask' => 'Ask a question', 'ask_s' => 'The assistant answers from your figures', 'ask_ph' => 'What do I sell the most?', 'ask_wait' => 'Looking at your figures…',
    'ask_hi' => 'Ask about your shop, as you would ask a person.', 'ask_ideas' => ['What do I sell the most?', 'Which day is my best?', 'Who owes me money?'],
    'write' => 'Write it like a message', 'write_s' => 'sold 2 rice 1000 momo',
    'write_hi' => "Write what happened, as you would to a friend.\n\nsold 2 rice 1000 momo\nspent 500 transport\nBrenda paid 2000",
    'mean' => 'I understood:', 'yes_save' => 'Yes, save it', 'huh' => 'I did not understand. Try: sold 2 rice 1000 momo', 'huh_who' => 'Who is it? Write the name of the customer as in Customers.', 'send_msg' => 'Send',
    'helper' => 'Someone sells for me', 'helper_s' => 'They see only Sell, Customers and their own sales',
    'helper_t' => 'An access for your helper', 'helper_what' => 'They sell and take money for you. They do not see your totals, your costs or how the business is doing.',
    'helper_login' => 'The word they sign in with', 'helper_pass' => 'A password for them (6 letters or more)', 'helper_add' => 'Create the access', 'helper_see' => 'See what they will see',
    'helper_ok' => ':name can now sign in with the word :login and the password you chose.', 'helper_view' => 'What your helper sees', 'owner' => 'Leave this view',
    'plan' => 'My subscription', 'plan_s' => 'See it, or pay by Mobile Money', 'all' => 'All the menus', 'all_s' => 'The full version, when you want it',
    'install' => 'Put it on my phone', 'install_s' => 'Opens like any other app', 'signout' => 'Sign out', 'branch' => 'Branch', 'language' => 'Français',
    'back_simple' => 'Back to the simple view', 'menu' => 'Simple view',

    // the subscription
    'plan_trial' => '{0} Your free days end today.|{1} Your free days end in :n day, on :date.|[2,*] Your free days end in :n days, on :date.',
    'plan_soon' => '{0} Your subscription ends today.|{1} Your subscription ends in :n day, on :date.|[2,*] Your subscription ends in :n days, on :date.',
    'plan_ended' => 'Your subscription has ended. Pay it to go on selling here.', 'plan_ended_helper' => 'The subscription has ended. Tell the owner.', 'plan_pay' => 'Pay',

    // how is my business doing?
    'w_none_t' => 'No sale in the last 7 days', 'w_none' => 'Write your sales as they happen, even just the amount. In a few days I can tell you how it is going.',
    'w_up_t' => 'Yes, it is growing', 'w_up' => 'You sold :amount in the last 7 days, :pct% more than the 7 days before.',
    'w_down_t' => 'Slower than last week', 'w_down' => 'You sold :amount in the last 7 days, :pct% less than the 7 days before.',
    'w_same_t' => 'The same as last week', 'w_same' => 'You sold :amount in the last 7 days, about the same as the 7 days before.',
    'w_first_t' => 'A good start', 'w_first' => 'You sold :amount in the last 7 days. Next week I can compare.',
    'f_spent_both' => 'You spent :run to run the shop, and :goods on goods to sell.', 'f_spent_run' => 'You spent :run to run the shop.', 'f_spent_goods' => 'You bought goods for :goods.',
    'f_spent_none' => 'You wrote no spending. Transport, food, airtime: write them too, then I can tell you what remains.',
    'f_won' => 'After the price of the goods and what you spent, you earned about :amount.', 'f_lost' => 'After the price of the goods and what you spent, you lost about :amount.',
    'f_part' => 'You earned about :amount on the products whose cost I know (:pct% of your sales).',
    'f_part_lost' => 'You lost about :amount on the products whose cost I know (:pct% of your sales): look at their prices and costs.',
    'f_left' => ':amount remains after what you spent, before the price of the goods.',
    'f_over' => 'You spent :amount more than you sold.',
    'f_best' => 'Your best day was :day, with :amount.', 'f_top' => ':name brings in the most: :amount.', 'f_earn' => 'You earn :amount on each one.',
    'f_owed' => 'One customer owes you :amount.|:n customers owe you :amount.',
    'tell' => 'Tell me what :name costs you', 'tell_s' => 'Then I can tell you the real profit.',

    // what cannot be done
    'e_right' => 'You are not allowed to do this. Ask the owner.', 'e_price_right' => 'Only the owner can change a price.',
    'e_wrong' => 'It did not work. Please try again.', 'e_busy' => 'Still saving. Wait a moment.',
    'e_net' => 'No connection, so it may not be saved. Try again: it will not be counted twice.', 'e_load' => 'No connection. These figures may be old.',
    'e_ended' => 'The subscription has ended, so nothing more can be saved.',
    'e_product' => 'This product is no longer there. Go back and choose again.', 'e_qty' => ':name: how many?', 'e_empty' => 'Type an amount or choose a product.',
    'e_name' => 'Write the name.', 'e_amount' => 'Write the amount.', 'e_what' => 'Write what you bought.', 'e_who' => 'Choose the customer.', 'e_price' => 'Write the selling price.',
    'e_same' => 'You already have a product called :name.', 'e_undo' => 'This entry can no longer be taken back here. Use All the menus.',
    'e_login' => 'The word to sign in needs 4 letters or more, without spaces or accents.', 'e_login_taken' => 'This word is already used. Choose another one.', 'e_pass' => 'The password needs 6 letters or more.',
    'reg_note' => 'opened and closed by the phone page, money not counted',
    'trial_ready' => 'Your shop is ready. Your :n free days end on :date.',
    // the words of a printed receipt: [as created, in French] (App\Utils\PhoneShop::inFrench)
    'receipt_words' => [],
    'walk_in' => 'Walk-In Customer',
];
