<?php

// PosInnova : ce que dit la caisse quand la connexion est faible ou coupée (public/js/pos.js).
return [
    'offline_bar' => 'Pas de connexion : votre panier est gardé. Continuez quand la connexion revient.',
    'online_bar' => 'Connexion revenue : vous pouvez continuer.',
    'offline' => 'Pas de connexion. Vérifiez vos données mobiles ou le Wi-Fi.',
    'slow' => 'La connexion est trop lente : le serveur n\'a pas répondu à temps.',
    'session' => 'Vous avez été déconnecté. Reconnectez-vous : votre panier est gardé sur cet appareil.',
    'server' => 'Le serveur a eu un problème. Veuillez réessayer.',
    'offline_lock' => 'Vous semblez hors ligne. Rien ne passera tant que la connexion n\'est pas revenue.',
    'add_failed' => 'Le produit n\'a pas été ajouté. :reason Touchez-le de nouveau.',
    'scan_failed' => 'Le scan n\'est pas passé. :reason Le code est remis dans la case : appuyez sur Entrée pour réessayer.',
    'products_failed' => 'Les produits n\'ont pas pu être chargés. :reason',
    'checking' => 'La connexion a été coupée pendant l\'envoi de la vente. Vérification en cours…',
    'checking_again' => 'Toujours pas de réponse. Nouvelle vérification dans un instant…',
    'stop_waiting' => 'Arrêter d\'attendre',
    'close' => 'Fermer',
    'sale_went_through' => 'La vente est passée : facture :invoice.',
    'draft_went_through' => 'C\'est enregistré : :invoice.',
    'not_sent' => 'La vente n\'a PAS été enregistrée. Le panier est toujours là : touchez Espèces ou Payer quand vous êtes prêt.',
    'not_confirmed' => 'Pas encore confirmée. Retoucher Espèces ou Payer est sans risque : une même vente ne peut jamais être enregistrée deux fois.',
    'cart_changed' => 'Cette vente était déjà enregistrée (facture :invoice, :total) avant la coupure. Votre panier a changé depuis : c\'est maintenant une nouvelle vente, vérifiez-la avant de payer.',
    'snapshot_sold' => 'Votre dernier panier a déjà été vendu (facture :invoice) : il n\'est donc pas proposé de nouveau.',
    'walkin_required' => 'Tapez d\'abord le nom du client : il est obligatoire pour les clients de passage.',
    'walkin_required_placeholder' => 'Nom du client de passage (obligatoire)',
    'no_products' => 'Ajoutez d\'abord au moins un produit.',
];
