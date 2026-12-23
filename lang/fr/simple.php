<?php

// PosInnova: the shop on a telephone (/simple, App\Utils\PhoneShop). Short words: read by people who sell, not by accountants.
// A sentence with | has one form for 1 and another for more (public/js/simple.js, and trans_choice here).
return [
    'title' => 'Mon commerce',

    // the five places
    'today' => 'Aujourd’hui', 'products' => 'Produits', 'sell' => 'Vendre', 'customers' => 'Clients', 'more' => 'Plus', 'mine' => 'Mes ventes',

    // today
    'came' => 'entrés aujourd’hui',
    'sold' => 'Vendu', 'owed' => 'À crédit', 'spent' => 'Dépensé',
    'better' => 'Vous avez vendu :amount de plus que :day dernier. Bonne journée.',
    'less' => 'Vous avez vendu :amount de moins que :day dernier, et la journée n’est pas finie.',
    'same' => 'Vous avez vendu autant que :day dernier.',
    'count' => 'Une vente pour l’instant aujourd’hui.|:n ventes pour l’instant aujourd’hui.',
    'none' => 'Pas encore de vente aujourd’hui. Touchez Vendre pour la première.',
    'a_spend' => 'Argent dépensé', 'a_buy' => 'Achat de stock', 'a_paid' => 'Dette payée',
    'q' => 'Avez-vous dépensé quelque chose aujourd’hui ?',
    'qs' => 'Transport, repas, crédit téléphone : vous saurez ce qui reste.',
    'no_nothing' => 'Non, rien', 'yes' => 'Oui', 'no' => 'Non',
    'feed' => 'Ce qui s’est passé aujourd’hui',
    'feed_none' => 'Vos ventes, vos dépenses et les dettes payées s’afficheront ici.',
    'mine_none' => 'Vos ventes du jour s’afficheront ici.',
    'cash' => 'Espèces', 'momo' => 'Mobile Money', 'credit' => 'À crédit', 'other' => 'Autre moyen',
    'cash_s' => 'Argent en main', 'momo_s' => 'MTN ou Orange', 'credit_s' => 'Le client paie plus tard',
    'days' => ['dimanche', 'lundi', 'mardi', 'mercredi', 'jeudi', 'vendredi', 'samedi'],
    'days1' => ['D', 'L', 'M', 'M', 'J', 'V', 'S'],

    // selling
    'type' => 'Taper le montant', 'choose' => 'Choisir', 'another' => 'Ajouter un autre article', 'next' => 'Suivant',
    'erase' => 'Effacer',
    'items' => ':n article|:n articles',
    'item' => 'Article',
    'how' => 'Comment paie le client ?',
    'what' => 'Qu’avez-vous vendu ? (facultatif)',
    'change' => 'Changer le prix', 'agreed' => 'Prix convenu', 'ok' => 'OK',
    'who' => 'Qui prend à crédit ?',
    'name' => 'Nom', 'phone' => 'Numéro de téléphone (WhatsApp)', 'now' => 'Combien paie-t-on maintenant ?',
    'keep' => 'Enregistrer', 'keeping' => 'Enregistrement…', 'again' => 'Nouvelle vente', 'try' => 'Réessayer', 'back' => 'Revenir', 'close' => 'Fermer',
    'howmany' => 'Combien ?',
    'search' => 'Chercher', 'nothing_found' => 'Rien trouvé avec ce mot.',
    'no_products' => 'Vous n’avez pas encore de produits. Vous pouvez déjà vendre en tapant le montant, et ajouter vos produits quand vous aurez un moment.',
    'any_name' => 'Vente au montant', 'extra' => 'Prix convenu',
    'sure' => 'Est-ce correct ?', 'over_yes' => 'Vendre quand même', 'unusual_yes' => 'Oui, c’est correct', 'reason' => 'Que s’est-il passé ?',
    'short' => ':name : d’après votre compte, il n’en reste que :n.', 'short_none' => ':name : d’après votre compte, il n’en reste plus.',
    'short_fix' => 'Corrigez d’abord le nombre dans Produits, puis vendez.',

    // after a sale
    'done' => 'Vendu', 'receipt' => 'Reçu', 'send' => 'Envoyer le reçu sur WhatsApp', 'pick' => 'WhatsApp s’ouvre et vous choisissez la personne. Rien à installer.',
    'pick_to' => 'WhatsApp s’ouvre sur :name, avec le message prêt.', 'auto' => 'Le reçu part tout seul sur le WhatsApp de :name.',
    'r_total' => 'Total : :amount', 'r_paid' => 'Payé : :amount (:how)', 'r_left' => 'Reste à payer : :amount', 'r_credit' => 'À crédit, à payer : :amount',
    'r_less' => 'Prix réduit de :amount', 'r_no' => 'Reçu :no du :date', 'r_thanks' => 'Merci !',
    'p_done' => 'Argent reçu', 'p_got' => ':name a payé :amount (:how).', 'p_clear' => 'Il ne reste rien à payer.', 'p_send' => 'Le dire sur WhatsApp',

    // customers
    'owes' => 'doit', 'clear' => 'Ne doit rien', 'since' => 'Depuis :n jour|Depuis :n jours', 'since0' => 'Depuis aujourd’hui',
    'owing' => 'Une personne vous doit cet argent.|:n personnes vous doivent cet argent.', 'nobody' => 'Personne ne vous doit d’argent.',
    'no_customers' => 'Un client s’ajoute tout seul la première fois qu’il prend quelque chose à crédit.',
    'remind' => 'Rappeler sur WhatsApp', 'they' => 'Dette payée', 'got' => 'Combien avez-vous reçu ?',
    'remind_msg' => 'Bonjour :name, ici :shop. Petit rappel : il reste :amount à payer. Merci !',
    'whopaid' => 'Qui a payé ?',

    // products
    'left' => ':n restant|:n restants', 'nostock' => 'Non compté', 'low' => 'Presque fini : :n restant|Presque fini : :n restants', 'out' => 'Fini', 'minus' => 'À recompter',
    'add' => 'Ajouter un produit', 'add_s' => 'Ce que vous vendez, avec son prix',
    'pname' => 'Nom du produit', 'price' => 'Prix de vente', 'count_q' => 'Combien en avez-vous ? (si vous savez)', 'cost' => 'Combien vous coûte un seul ? (si vous savez)',
    'earn' => 'Vous gagnez :amount sur chacun.', 'loss' => 'Vous perdez :amount sur chacun.',
    'hide' => 'Ne plus le vendre', 'hide_q' => 'Ne plus vendre :name ? Ses ventes passées restent.', 'hidden' => ':name n’est plus en vente.',
    'added' => ':name est ajouté.', 'more_products' => 'Voici les produits que vous vendez le plus. Cherchez pour trouver les autres.',

    // money spent, goods bought
    'howmuch' => 'Combien ?', 'forwhat' => 'Pour quoi ?', 'note' => 'Un mot à ce sujet (facultatif)',
    'spends' => ['Transport', 'Repas', 'Crédit téléphone', 'Loyer', 'Électricité', 'Eau', 'Paie de l’aide', 'Autre'],
    'paidby' => 'Payé avec',
    'bwhat' => 'Qu’avez-vous acheté ?', 'bqty' => 'Combien de pièces ?', 'btotal' => 'Combien avez-vous payé en tout ?',
    'bprice' => 'Nouveau : à quel prix vendrez-vous un seul ? (laissez vide si ce n’est pas à vendre)',
    'cat_goods' => 'Marchandises à vendre', 'bought' => ':name : :n de plus dans votre commerce.',
    'saved' => 'Enregistré.', 'undo' => 'Annuler cette ligne', 'undo_q' => 'Annuler cette ligne ? Ce sera comme si rien ne s’était passé.', 'undone' => 'Ligne annulée.',

    // more
    'biz' => 'Mon commerce marche-t-il bien ?', 'biz_s' => 'Cette semaine en mots simples',
    'ask' => 'Poser une question', 'ask_s' => 'L’assistant répond avec vos chiffres', 'ask_ph' => 'Qu’est-ce que je vends le plus ?', 'ask_wait' => 'Je regarde vos chiffres…',
    'ask_hi' => 'Posez votre question sur votre commerce, comme à une personne.', 'ask_ideas' => ['Qu’est-ce que je vends le plus ?', 'Quel est mon meilleur jour ?', 'Qui me doit de l’argent ?'],
    'write' => 'Écrire comme un message', 'write_s' => 'vendu 2 riz 1000 momo',
    'write_hi' => "Écrivez ce qui s’est passé, comme à un proche.\n\nvendu 2 riz 1000 momo\ndépensé 500 transport\nBrenda a payé 2000",
    'mean' => 'J’ai compris :', 'yes_save' => 'Oui, enregistrer', 'huh' => 'Je n’ai pas compris. Essayez : vendu 2 riz 1000 momo', 'huh_who' => 'Qui est-ce ? Écrivez le nom du client comme dans Clients.', 'send_msg' => 'Envoyer',
    'helper' => 'Quelqu’un vend pour moi', 'helper_s' => 'Cette personne voit seulement Vendre, Clients et ses propres ventes',
    'helper_t' => 'Un accès pour votre aide', 'helper_what' => 'Cette personne vend et encaisse pour vous. Elle ne voit ni vos totaux, ni vos coûts, ni la marche de votre commerce.',
    'helper_login' => 'Le mot pour se connecter', 'helper_pass' => 'Un mot de passe pour elle (6 lettres ou plus)', 'helper_add' => 'Créer l’accès', 'helper_see' => 'Voir ce que votre aide verra',
    'helper_ok' => ':name peut maintenant se connecter avec le mot :login et le mot de passe choisi.', 'helper_view' => 'Ce que voit votre aide', 'owner' => 'Quitter cette vue',
    'plan' => 'Mon abonnement', 'plan_s' => 'Le voir, ou payer par Mobile Money', 'all' => 'Tous les menus', 'all_s' => 'La version complète, quand vous voulez',
    'install' => 'Mettre sur mon téléphone', 'install_s' => 'S’ouvre comme une application', 'signout' => 'Se déconnecter', 'branch' => 'Boutique', 'language' => 'English',
    'back_simple' => 'Revenir à la vue simple', 'menu' => 'Vue simple',

    // the subscription
    'plan_trial' => '{0} Vos jours gratuits finissent aujourd’hui.|{1} Vos jours gratuits finissent dans :n jour, le :date.|[2,*] Vos jours gratuits finissent dans :n jours, le :date.',
    'plan_soon' => '{0} Votre abonnement finit aujourd’hui.|{1} Votre abonnement finit dans :n jour, le :date.|[2,*] Votre abonnement finit dans :n jours, le :date.',
    'plan_ended' => 'Votre abonnement est terminé. Payez-le pour continuer à vendre ici.', 'plan_ended_helper' => 'L’abonnement est terminé. Prévenez le propriétaire.', 'plan_pay' => 'Payer',

    // how is my business doing?
    'w_none_t' => 'Aucune vente en 7 jours', 'w_none' => 'Notez vos ventes au fur et à mesure, même seulement le montant. Dans quelques jours, je pourrai vous dire comment ça va.',
    'w_up_t' => 'Oui, il grandit', 'w_up' => 'Vous avez vendu :amount en 7 jours, :pct % de plus que les 7 jours d’avant.',
    'w_down_t' => 'Moins vite que la semaine dernière', 'w_down' => 'Vous avez vendu :amount en 7 jours, :pct % de moins que les 7 jours d’avant.',
    'w_same_t' => 'Comme la semaine dernière', 'w_same' => 'Vous avez vendu :amount en 7 jours, à peu près comme les 7 jours d’avant.',
    'w_first_t' => 'Un bon début', 'w_first' => 'Vous avez vendu :amount en 7 jours. La semaine prochaine, je pourrai comparer.',
    'f_spent_both' => 'Vous avez dépensé :run pour faire marcher le commerce, et :goods en marchandises à vendre.', 'f_spent_run' => 'Vous avez dépensé :run pour faire marcher le commerce.', 'f_spent_goods' => 'Vous avez acheté des marchandises pour :goods.',
    'f_spent_none' => 'Vous n’avez noté aucune dépense. Transport, repas, crédit téléphone : notez-les aussi, je pourrai vous dire ce qui reste.',
    'f_won' => 'Après le prix des marchandises et vos dépenses, vous avez gagné environ :amount.', 'f_lost' => 'Après le prix des marchandises et vos dépenses, vous avez perdu environ :amount.',
    'f_part' => 'Vous avez gagné environ :amount sur les produits dont je connais le coût (:pct % de vos ventes).',
    'f_part_lost' => 'Vous avez perdu environ :amount sur les produits dont je connais le coût (:pct % de vos ventes) : regardez leurs prix et leurs coûts.',
    'f_left' => 'Il reste :amount après vos dépenses, avant le prix des marchandises.',
    'f_over' => 'Vous avez dépensé :amount de plus que vos ventes.',
    'f_best' => 'Votre meilleur jour : :day, avec :amount.', 'f_top' => ':name rapporte le plus : :amount.', 'f_earn' => 'Vous gagnez :amount sur chacun.',
    'f_owed' => 'Un client vous doit :amount.|:n clients vous doivent :amount.',
    'tell' => 'Dites-moi combien vous coûte :name', 'tell_s' => 'Je pourrai alors vous dire le vrai bénéfice.',

    // what cannot be done
    'e_right' => 'Vous n’avez pas le droit de faire cela. Demandez au propriétaire.', 'e_price_right' => 'Seul le propriétaire peut changer un prix.',
    'e_wrong' => 'Cela n’a pas marché. Réessayez.', 'e_busy' => 'Enregistrement en cours. Patientez un instant.',
    'e_net' => 'Pas de connexion : ce n’est peut-être pas enregistré. Réessayez, ce ne sera pas compté deux fois.', 'e_load' => 'Pas de connexion. Ces chiffres sont peut-être anciens.',
    'e_ended' => 'L’abonnement est terminé : plus rien ne peut être enregistré.',
    'e_product' => 'Ce produit n’est plus là. Revenez et choisissez à nouveau.', 'e_qty' => ':name : combien ?', 'e_empty' => 'Tapez un montant ou choisissez un produit.',
    'e_name' => 'Écrivez le nom.', 'e_amount' => 'Écrivez le montant.', 'e_what' => 'Écrivez ce que vous avez acheté.', 'e_who' => 'Choisissez le client.', 'e_price' => 'Écrivez le prix de vente.',
    'e_same' => 'Vous avez déjà un produit nommé :name.', 'e_undo' => 'Cette ligne ne peut plus être annulée ici. Passez par Tous les menus.',
    'e_login' => 'Le mot pour se connecter doit avoir 4 lettres ou plus, sans espace ni accent.', 'e_login_taken' => 'Ce mot est déjà pris. Choisissez-en un autre.', 'e_pass' => 'Le mot de passe doit avoir 6 lettres ou plus.',
    'reg_note' => 'ouverte et fermée par la page du téléphone, argent non compté',
    'trial_ready' => 'Votre commerce est prêt. Vos :n jours gratuits finissent le :date.',
    // the words of a printed receipt: [as created, in French] (App\Utils\PhoneShop::inFrench)
    'receipt_words' => [
        'invoice_no_prefix' => ['Invoice No.', 'Facture n°'],
        'invoice_heading' => ['Invoice', 'Facture'],
        'sub_total_label' => ['Subtotal', 'Sous-total'],
        'discount_label' => ['Discount', 'Réduction'],
        'tax_label' => ['Tax', 'Taxe'],
        'total_due_label' => ['Total Due', 'Reste à payer'],
        'paid_label' => ['Total Paid', 'Total payé'],
        'customer_label' => ['Customer', 'Client'],
        'table_product_label' => ['Product', 'Article'],
        'table_qty_label' => ['Quantity', 'Quantité'],
        'table_unit_price_label' => ['Unit Price', 'Prix'],
        'table_subtotal_label' => ['Subtotal', 'Montant'],
    ],
    'walk_in' => 'Client de passage',
];
