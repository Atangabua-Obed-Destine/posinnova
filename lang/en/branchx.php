<?php

// PosInnova: stock between the branches of one business (App\Utils\BranchTransfers)
return [
    'send_lead' => 'Send stock from your branch to another branch. It leaves your stock when you mark it "In transit", and enters theirs when they confirm it arrived.',
    'ask_link' => 'Need something from another branch? Ask them.',
    'ask_btn' => 'Ask another branch',
    'ask_title' => 'Ask another branch for stock',
    'ask_lead' => 'Choose the branch that has it and the items you need. They see your request at once and send it; you confirm when it arrives.',
    'ask_from' => 'Ask this branch',
    'ask_to' => 'To send it to (your branch)',
    'status_help' => 'Pending: being prepared, nothing moves. In transit: it is on its way, it leaves the sending branch now. Completed: both branches at once (only someone who works at both).',

    'not_your_from' => 'You can send only from your own branch.',
    'not_your_to' => 'You can ask only for your own branch.',
    'not_your_transfer' => 'This transfer is between two branches you do not work at.',
    'receiver_confirms' => ':to confirms what arrives: mark it "In transit" and :to will receive it.',
    'sender_sends' => ':from prepares and sends this transfer.',
    'on_road_no_change' => 'It is on its way: the receiving branch confirms it arrived. To cancel it, delete it (the stock goes back to the sender).',
    'sent_ok' => 'Sent. It has left your stock; :to will confirm when it arrives.',
    'received_ok' => 'Received: the items are now in your stock.',
    'received_by' => 'Received by :name on :when',

    'st_asked' => 'Asked by :to',
    'st_on_road' => 'On the road',
    'st_received' => 'Received',
    'receive' => 'Receive',
    'send_it' => 'Send it',
    'asked_title' => ':to asks for these items',
    'asked_lead' => ':to asked for these items. Change the quantities if you cannot send everything, then save with status "In transit": they leave your stock and :to confirms when they arrive. If you cannot send any, delete it.',

    'receive_title' => 'Receive transfer',
    'receive_lead' => 'Check what arrived against this list. Confirming puts the items in your branch\'s stock.',
    'receive_note' => 'Anything missing or damaged? (optional)',
    'receive_note_ph' => 'e.g. one chair has a broken leg',
    'receive_go' => 'Everything is here: receive',

    'bub_receive' => 'On the way from :from: receive it',
    'bub_asked' => ':to asks you for stock',
    'bub_open' => 'Open',
    'bub_peek_receive' => 'Stock on its way',
    'bub_peek_asked' => 'Stock asked for',
    'loc_sell_all' => 'Sell our :n products at this branch too',
    'loc_sell_all_help' => 'Untick only if this branch sells different things: you then choose the products one by one (Products › Edit › Business locations).',
    'say_no' => 'Say no',
    'cancel_ask' => 'Cancel the request',
];
