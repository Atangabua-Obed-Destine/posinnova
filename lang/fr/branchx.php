<?php

// PosInnova : le stock entre les agences d'une même entreprise (App\Utils\BranchTransfers)
return [
    'send_lead' => 'Envoyez du stock de votre agence vers une autre agence. Il sort de votre stock quand vous le marquez « En transit » et entre dans le leur quand ils confirment l\'arrivée.',
    'ask_link' => 'Besoin d\'un article d\'une autre agence ? Demandez-le.',
    'ask_btn' => 'Demander à une autre agence',
    'ask_title' => 'Demander du stock à une autre agence',
    'ask_lead' => 'Choisissez l\'agence qui l\'a et les articles voulus. Elle voit votre demande aussitôt et l\'envoie ; vous confirmez à l\'arrivée.',
    'ask_from' => 'Demander à cette agence',
    'ask_to' => 'À envoyer à (votre agence)',
    'status_help' => 'En attente : en préparation, rien ne bouge. En transit : en route, il sort de l\'agence qui envoie maintenant. Terminé : les deux agences d\'un coup (seulement pour qui travaille aux deux).',

    'not_your_from' => 'Vous ne pouvez envoyer que depuis votre agence.',
    'not_your_to' => 'Vous ne pouvez demander que pour votre agence.',
    'not_your_transfer' => 'Ce transfert est entre deux agences où vous ne travaillez pas.',
    'receiver_confirms' => ':to confirme ce qui arrive : marquez-le « En transit » et :to le recevra.',
    'sender_sends' => ':from prépare et envoie ce transfert.',
    'on_road_no_change' => 'Il est en route : l\'agence qui reçoit confirme l\'arrivée. Pour l\'annuler, supprimez-le (le stock revient à l\'agence qui envoie).',
    'sent_ok' => 'Envoyé. Il est sorti de votre stock ; :to confirmera à l\'arrivée.',
    'received_ok' => 'Reçu : les articles sont maintenant dans votre stock.',
    'received_by' => 'Reçu par :name le :when',

    'st_asked' => 'Demandé par :to',
    'st_on_road' => 'En route',
    'st_received' => 'Reçu',
    'receive' => 'Recevoir',
    'send_it' => 'L\'envoyer',
    'asked_title' => ':to demande ces articles',
    'asked_lead' => ':to a demandé ces articles. Changez les quantités si vous ne pouvez pas tout envoyer, puis enregistrez avec le statut « En transit » : ils sortent de votre stock et :to confirme à l\'arrivée. Si vous ne pouvez rien envoyer, supprimez-le.',

    'receive_title' => 'Recevoir le transfert',
    'receive_lead' => 'Vérifiez ce qui est arrivé avec cette liste. En confirmant, les articles entrent dans le stock de votre agence.',
    'receive_note' => 'Quelque chose manque ou est abîmé ? (facultatif)',
    'receive_note_ph' => 'ex. une chaise a un pied cassé',
    'receive_go' => 'Tout est là : recevoir',

    'bub_receive' => 'En route depuis :from : à recevoir',
    'bub_asked' => ':to vous demande du stock',
    'bub_open' => 'Ouvrir',
    'bub_peek_receive' => 'Stock en route',
    'bub_peek_asked' => 'Stock demandé',
    'loc_sell_all' => 'Vendre aussi nos :n produits dans cette agence',
    'loc_sell_all_help' => 'Décochez seulement si cette agence vend autre chose : vous choisirez alors les produits un par un (Produits › Modifier › Emplacements).',
    'say_no' => 'Refuser',
    'cancel_ask' => 'Annuler la demande',
];
