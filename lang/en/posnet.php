<?php

// PosInnova: what the till says when the connection is weak or drops (public/js/pos.js, "never hang").
return [
    'offline_bar' => 'No connection: your cart is kept. Carry on when the connection is back.',
    'online_bar' => 'Back online: you can carry on.',
    'offline' => 'No connection. Check your mobile data or Wi-Fi.',
    'slow' => 'The connection is too slow: the server did not answer in time.',
    'session' => 'You were signed out. Sign in again: your cart is kept on this device.',
    'server' => 'The server had a problem. Please try again.',
    'offline_lock' => 'You appear to be offline. Nothing will go through until the connection is back.',
    'add_failed' => 'The product was not added. :reason Tap it again.',
    'scan_failed' => 'The scan did not go through. :reason The code is back in the box: press Enter to try again.',
    'products_failed' => 'The products could not be loaded. :reason',
    'checking' => 'The connection dropped while sending the sale. Checking whether it went through…',
    'checking_again' => 'Still no answer. Checking again in a moment…',
    'stop_waiting' => 'Stop waiting',
    'close' => 'Close',
    'sale_went_through' => 'The sale went through: invoice :invoice.',
    'draft_went_through' => 'It was saved: :invoice.',
    'not_sent' => 'The sale was NOT recorded. The cart is still here: tap Cash or Pay again when ready.',
    'not_confirmed' => 'Not confirmed yet. Tapping Cash or Pay again is safe: the same sale can never be recorded twice.',
    'cart_changed' => 'This sale was already recorded as invoice :invoice (:total) before the connection dropped. Your cart has changed since: it is now a new sale, check it before paying.',
    'snapshot_sold' => 'Your last cart was already sold (invoice :invoice), so it is not offered back.',
    'walkin_required' => 'Type the customer\'s name first: it is required for walk-in customers.',
    'walkin_required_placeholder' => 'Walk-in customer name (required)',
    'no_products' => 'Add at least one product first.',
];
