<?php

// Business Lite et Business Plus (App\Utils\PlanLevel), devis (App\Utils\PlanQuotes), écrans de l'administrateur et inscription avec jours gratuits.
return [
    'menu' => 'Devis',
    'quotation' => 'Devis',
    'name_lite' => 'Business Lite', 'name_plus' => 'Business Plus',
    'level' => 'Niveau',
    'level_lite' => 'les petites entreprises s\'inscrivent et paient seules. Hôpital, hôtel, pressing, salle de sport, salaires, comptabilité, boutique en ligne et E-Ride sont éteints. L\'assistant IA marche dès que vous donnez sa clé à l\'entreprise.',
    'level_plus' => 'toutes les fonctions.',

    'saves' => 'Vous gagnez :amount',
    'lite_desc' => 'Une boutique et son équipe',

    // limites de Lite
    'misfit_module' => 'Business Lite ne contient pas ce que vous utilisez : :what. Demandez-nous un devis Business Plus.',
    'misfit_branches' => '{1} Business Lite est prévu pour :max boutique et vous en avez :n. Demandez-nous un devis Business Plus.|[2,*] Business Lite est prévu pour :max boutiques et vous en avez :n. Demandez-nous un devis Business Plus.',
    'misfit_users' => 'Business Lite est prévu pour :max personnes qui se connectent et vous en avez :n. Retirez l\'accès de certaines, ou demandez-nous un devis Business Plus.',
    'max_more' => 'Business Plus n\'a pas cette limite.',
    'ask_quote' => 'Demander un devis',
    'locked_t' => 'Avec Business Plus',
    'locked_s' => 'Ces fonctions viennent avec Business Plus. Nous les installons avec vous ; vos produits, vos ventes et vos clients restent en place.',

    // inscription et jours gratuits
    'reg_trial' => ':n jours gratuits, jusqu\'au :date. Ensuite :price.',
    'reg_trial_s' => 'Rien à payer aujourd\'hui. À la fin, vous choisissez un mois ou un an.',
    'reg_phone' => 'Téléphone de l\'entreprise',
    'reg_phone_need' => 'Écrivez le numéro de téléphone de l\'entreprise (8 chiffres au moins).',
    'reg_plus_t' => 'Nous l\'installons avec vous',
    'reg_plus_s' => 'Une clinique ou un hôtel a besoin de lits, de chambres, de prix et de rôles préparés avant le premier jour. Parlez-nous du vôtre et recevez un devis clair.',
    'reg_plus_only' => 'Les cliniques et les hôtels sont installés par notre équipe. Demandez un devis ici.',
    'trial_ready' => 'Votre entreprise est prête. Vos :n jours gratuits finissent le :date. Commencez par votre premier produit.',
    'trial_used' => 'Votre entreprise est prête. Ce numéro a déjà eu ses jours gratuits : choisissez votre formule et payez pour commencer.',
    'trial_now' => 'Jours gratuits',
    'trial_s' => 'Vous pouvez payer maintenant ou le dernier jour : le temps payé commence après les jours gratuits, rien n\'est perdu.',
    'trial_free' => ':n premiers jours gratuits',
    'via_trial' => 'Jours gratuits', 'via_quotation' => 'Devis',
    'plus_card_t' => 'Besoin de plus ? Business Plus',
    'plus_card_s' => 'Plusieurs boutiques, hôpital, hôtel, salaires, comptabilité ou boutique en ligne. Vous gardez tout ce que vous avez.',

    // la demande
    'ask_t' => 'Demandez votre devis',
    'ask_s' => 'Parlez-nous de votre entreprise. Nous vous appelons, puis nous envoyons un prix clair. C\'est gratuit.',
    'ask_s_own' => 'Dites-nous ce qu\'il vous faut. Nous vous appelons, puis nous envoyons un prix clair. Vos données restent en place.',
    'sent_t' => 'Nous avons votre demande', 'sent_s' => 'Merci. Nous allons contacter :name au :phone.', 'sent_s0' => 'Merci. Nous vous contactons bientôt.',
    'sent_wa' => 'Nous parler sur WhatsApp', 'sent_wa_text' => 'Bonjour, j\'ai demandé un devis Business Plus pour :name.', 'sent_home' => 'Retour à mon entreprise', 'sent_site' => 'Retour au site',
    'f_name' => 'Nom de l\'entreprise', 'f_type' => 'Type d\'entreprise', 'f_choose' => 'Choisir', 'f_city' => 'Ville', 'f_person' => 'Votre nom', 'f_phone' => 'Téléphone ou WhatsApp', 'f_email' => 'E-mail', 'f_opt' => 'si vous voulez',
    'f_branches' => 'Nombre de boutiques ou sites', 'f_users' => 'Nombre de personnes qui l\'utiliseront', 'f_needs' => 'De quoi avez-vous besoin ?', 'f_message' => 'Autre chose à savoir',
    'f_send' => 'Envoyer ma demande', 'f_sending' => 'Envoi', 'f_private' => 'Nous utilisons ceci uniquement pour vous répondre.', 'f_check' => 'Regardez les cases marquées en rouge.',
    'f_required' => 'Remplissez cette case.', 'f_phone_bad' => 'Écrivez un numéro d\'au moins 8 chiffres.', 'f_email_bad' => 'Cette adresse e-mail n\'est pas complète.',
    'need_branches' => 'Plusieurs boutiques', 'need_hospital' => 'Clinique ou hôpital', 'need_hotel' => 'Chambres d\'hôtel', 'need_payroll' => 'Salaires', 'need_accounting' => 'Comptabilité', 'need_shop' => 'Vendre en ligne',
    'need_offline' => 'Travailler sans internet', 'need_import' => 'Reprendre mes données actuelles', 'need_training' => 'Former mon équipe', 'need_hardware' => 'Ordinateur, imprimante ou lecteur',

    // le devis, vu par le client
    'q_for' => 'Pour', 'q_attn' => 'Contact', 'q_date' => 'Date', 'q_until' => 'Valable jusqu\'au', 'q_costs' => 'Ce que cela coûte', 'q_gets' => 'Ce que vous recevez', 'q_question' => 'Une question ? Écrivez-nous sur WhatsApp',
    'q_draft_seen' => 'Brouillon : vous seul voyez cette page tant que vous ne l\'envoyez pas.',
    'c_what' => 'Quoi', 'c_amount' => 'Montant', 'c_once' => 'Payé une fois', 'c_year' => 'Payé chaque année', 'c_month' => 'Payé chaque mois', 'c_included' => 'Inclus', 'c_discount' => 'Remise', 'c_total' => 'À payer pour commencer',
    'c_then_year' => 'Après la première année : :amount par an.', 'c_then_month' => 'Après le premier mois : :amount par mois.', 'c_first' => 'Premier paiement : :amount. Le reste plus tard : :rest.',
    'g_branches' => '{0} Autant de sites que vous voulez|{1} 1 site|[2,*] :n sites', 'g_users' => '{0} autant d\'utilisateurs que vous voulez|{1} 1 utilisateur|[2,*] :n utilisateurs', 'g_lite' => 'Caisse, stock, achats, dettes et rapports',
    'a_t' => 'Votre réponse', 'a_s' => 'Acceptez pour garder ce prix. Vous pouvez payer juste après, ou plus tard.', 'a_name' => 'Votre nom complet', 'a_note' => 'Un mot pour nous', 'a_yes' => 'J\'accepte', 'a_no' => 'Non, merci',
    'a_name_need' => 'Écrivez d\'abord votre nom complet.', 'a_thanks_yes' => 'Merci. Votre devis est accepté.', 'a_thanks_no' => 'Merci de nous l\'avoir dit. Nous vous contacterons.',
    'p_t' => 'Paiement', 'p_done' => 'Tout est payé', 'p_yes' => 'Accepté par :name le :date', 'p_got' => 'Reçu le :date', 'p_all' => 'Payé', 'p_left' => 'Reste à payer', 'p_first' => 'Premier paiement', 'p_amount' => 'Montant à payer maintenant',
    'p_btn' => 'Payer par Mobile Money', 'p_opening' => 'Ouverture de la page de paiement', 'p_help' => 'Vous pouvez payer en plusieurs fois. Une page Fapshi sécurisée s\'ouvre ; confirmez avec votre code sur votre téléphone.', 'p_help_fee' => 'Vous pouvez payer en plusieurs fois. Une page Fapshi sécurisée s\'ouvre et ajoute les frais Mobile Money ; confirmez avec votre code sur votre téléphone.',
    'p_off' => 'Pour payer, appelez-nous au :phone.', 'p_next' => 'Nous préparons votre entreprise et vous appelons.', 'p_live' => 'Votre entreprise est ouverte. Bienvenue.',
    'back_ok' => 'Nous avons reçu :amount. Merci.', 'back_wait' => 'Nous attendons votre paiement.', 'back_wait_s' => 'Confirmez sur votre téléphone. Cette page change toute seule.', 'back_no' => 'Le paiement n\'a pas abouti. Rien n\'a été pris. Vous pouvez réessayer.', 'back_problem' => 'Nous avons reçu un montant qui ne correspond pas. Nous vérifions et vous appelons.',
    'pdf_how' => 'Ouvrez cette adresse pour accepter et payer, ou signez ci-dessous :', 'pdf_name' => 'Nom', 'pdf_sign' => 'Signature',
    'wa_quote' => "Bonjour :person, voici le devis :number pour :business. Vous pouvez le lire, l'accepter et payer ici :\n:url", 'wa_question' => 'Bonjour, j\'ai une question sur le devis :number.',

    // refus
    'q_locked' => 'Ce devis a déjà reçu une réponse. Écrivez-en un nouveau.', 'q_no_lines' => 'Écrivez au moins une ligne.', 'q_past' => 'Le dernier jour doit être aujourd\'hui ou plus tard.',
    'q_expired' => 'Ce devis était valable jusqu\'au :date. Écrivez-nous pour en avoir un nouveau.', 'q_closed_accepted' => 'Ce devis est déjà accepté.', 'q_closed_declined' => 'Vous avez refusé ce devis. Écrivez-nous si vous avez changé d\'avis.', 'q_closed_replaced' => 'Un devis plus récent a remplacé celui-ci. Regardez notre dernier message.', 'q_closed_draft' => 'Ce devis n\'est pas encore prêt.',
    'pay_not_accepted' => 'Le client doit d\'abord accepter le devis.', 'pay_wrong' => 'Le montant doit être entre 1 et le reste à payer : :left.', 'pay_nothing' => 'Il n\'y a rien à payer ici.',
    'start_not_accepted' => 'Le client n\'a pas encore accepté le devis.', 'start_done' => 'Cette formule a déjà commencé.', 'start_no_business' => 'Créez ou choisissez d\'abord l\'entreprise.',

    // l'administrateur
    'i_lead' => 'Qui demande Business Plus, ce que vous avez proposé et ce qui est payé.', 'i_new' => 'Nouvelle demande', 'i_find' => 'Nom, téléphone ou numéro', 'i_none' => 'Personne ici.', 'i_client' => 'Utilise déjà le système', 'i_left' => 'reste :amount à payer', 'i_opened' => 'Ouvert par le client', 'i_unopened' => 'Pas encore ouvert', 'i_noquote' => 'Pas écrit',
    'tab_open' => 'En cours', 'tab_new' => 'À répondre', 'tab_quoted' => 'Envoyés', 'tab_won' => 'Acceptés', 'tab_live' => 'En service', 'tab_lost' => 'Perdus', 'tab_all' => 'Tous',
    'c_who' => 'Client', 'c_kind' => 'Entreprise', 'c_when' => 'Demandé le', 'c_state' => 'État',
    'st_new' => 'Nouveau', 'st_talking' => 'À répondre', 'st_quoted' => 'Devis envoyé', 'st_won' => 'Accepté', 'st_live' => 'En service', 'st_lost' => 'Perdu',
    'qs_draft' => 'Brouillon', 'qs_sent' => 'Attend une réponse', 'qs_accepted' => 'Accepté', 'qs_declined' => 'Refusé', 'qs_replaced' => 'Remplacé', 'qs_expired' => 'Trop tard',
    'step_ask' => 'Demande', 'step_quote' => 'Devis', 'step_yes' => 'Accord', 'step_setup' => 'Installation', 'step_live' => 'En service',
    'src_page' => 'Demandé sur le site', 'src_app' => 'Demandé depuis le système', 'src_admin' => 'Écrit par vous',
    'v_size' => 'Taille', 'v_branches' => '{1} :n boutique ou site|[2,*] :n boutiques ou sites', 'v_users' => '{1} :n personne|[2,*] :n personnes', 'v_needs' => 'Besoins', 'v_notes' => 'Vos notes (le client ne les voit jamais)', 'v_lost' => 'Marquer comme perdu', 'v_reopen' => 'Rouvrir',
    'v_write' => 'Écrire le devis', 'v_write2' => 'En écrire un nouveau', 'v_wa' => 'Envoyer sur WhatsApp', 'v_copy' => 'Copier le lien', 'v_see' => 'Voir comme le client', 'v_older' => 'Anciens devis', 'v_del_ask' => 'Supprimer ce brouillon ?',
    'v_opened' => 'Le client l\'a ouvert le :date.', 'v_unopened' => 'Le client ne l\'a pas encore ouvert.', 'v_said_no' => 'Refusé par :name le :date', 'v_unused' => 'Sur Business Lite, ce client a payé :amount qu\'il n\'utilisera pas s\'il passe à Plus aujourd\'hui. Vous pouvez l\'enlever comme remise.',
    'm_t' => 'Argent', 'm_hand' => 'Noter de l\'argent reçu', 'm_how' => 'Comment', 'm_note' => 'Note ou référence', 'med_cash' => 'Espèces', 'med_bank' => 'Virement bancaire', 'med_momo' => 'Mobile Money',
    'b_t' => 'L\'entreprise', 'b_none' => 'Elle n\'existe pas encore dans le système. Le formulaire est rempli avec ce que le client a dit.', 'b_create' => 'Créer l\'entreprise', 'b_exists' => 'Ou elle est déjà ici :', 'b_link' => 'Utiliser celle-ci', 'b_unlink' => 'Une autre entreprise',
    'b_start_s' => 'Business Plus commence aujourd\'hui et finit le :date. La formule en cours s\'arrête ; aucune donnée ne bouge.', 'b_unpaid' => 'Rien n\'est encore payé.', 'b_start' => 'Démarrer Business Plus', 'b_live' => 'Business Plus est en service jusqu\'au :date.',
    'w_lines' => 'Lignes', 'w_qty' => 'Qté', 'w_price' => 'Prix', 'w_when' => 'Payé', 'w_once' => 'Une fois', 'w_period' => 'À chaque période', 'w_add' => 'Ajouter une ligne', 'w_interval' => 'La période est', 'w_years' => 'une année', 'w_months' => 'un mois', 'w_first' => 'Premier paiement', 'w_first_all' => 'Tout en une fois',
    'w_gets' => 'Ce que le client reçoit', 'w_person' => 'Contact',
    'w_branches' => 'Boutiques ou sites', 'w_users' => 'Utilisateurs', 'w_zero' => '0 veut dire sans limite.', 'w_modules' => 'Fonctions à activer', 'w_note' => 'Mots pour le client', 'w_note_ph' => 'Dates, ce qui est inclus, ce que le client prépare', 'w_lang' => 'Langue du client',
    'w_send' => 'Enregistrer et préparer l\'envoi', 'w_draft' => 'Garder en brouillon', 'w_copied' => 'Lignes reprises de votre dernier devis.',
    'line_setup' => 'Installation du système', 'line_training' => 'Formation de l\'équipe', 'line_year' => 'Business Plus, une année',
    'q_ready' => 'Le devis est prêt. Envoyez son lien au client.', 'q_deleted' => 'Brouillon supprimé.', 'saved' => 'Enregistré.', 'pay_saved' => 'Paiement noté.', 'linked' => 'Cette demande concerne maintenant :name.', 'started' => 'Business Plus est en service pour :name.', 'prefilled' => 'Rempli avec la demande de :name. Après l\'enregistrement, vous revenez à la demande pour démarrer la formule.',
    'l_t' => 'Business Lite', 'l_on' => 'En vente : :prices, :days jours gratuits.', 'l_change' => 'Changer les formules', 'l_off' => 'Aucune formule Business Lite n\'est en vente. Le site propose seulement des devis.', 'l_free' => 'Une formule gratuite est aussi ouverte à tous : :names. Rendez-la privée, sinon personne ne paiera.',
    's_t' => 'La page d\'accueil', 's_on' => 'Active', 's_off' => 'Éteinte', 's_s' => 'Quand elle est active, les visiteurs voient d\'abord la page de présentation. Les pages de connexion de vos clients ne changent pas.', 's_see' => 'Voir la page', 's_go' => 'En faire la page d\'accueil', 's_stop' => 'La retirer', 's_ask' => 'Voir le formulaire de demande',
    'landing_on' => 'La page de présentation est maintenant la page d\'accueil.', 'landing_off' => 'L\'ancienne page d\'accueil est revenue.',

    // la bulle
    'bub_new' => '{1} Une entreprise demande un devis|[2,*] :n entreprises demandent un devis', 'bub_new_s' => 'Appelez, puis écrivez le devis.',
    'bub_won' => '{1} Un devis est accepté|[2,*] :n devis acceptés', 'bub_won_s' => 'Suivez le paiement et installez l\'entreprise.',
    'bub_trial' => '{1} Vos jours gratuits finissent demain|[2,*] Vos jours gratuits finissent dans :n jours', 'bub_trial_today' => 'Vos jours gratuits finissent aujourd\'hui',
];
