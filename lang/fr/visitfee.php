<?php

// PosInnova: the consultation fee of one patient, and a visit for a procedure only (App\Utils\VisitFee)
return [
    'free' => 'Gratuit',

    // the card on the visit's page
    'card_title' => 'Prix de la consultation',
    'card_checkin' => 'Mis sur la facture à l\'arrivée',
    'card_consultation' => 'Mis sur la facture à la fin de la consultation',
    'card_none' => 'Aucun prix de consultation sur cette visite.',
    'btn_change' => 'Rendre gratuite ou changer le prix',
    'how_free' => 'Gratuite pour ce patient',
    'how_other' => 'Un autre prix',
    'amount' => 'Nouveau prix',
    'why' => 'Pourquoi',
    'why_ph' => 'ex. un acte seulement, contrôle après une opération, un collègue…',
    'save' => 'Enregistrer le prix',
    'told' => 'Le responsable voit chaque prix changé pour un patient, et pourquoi.',
    'no_right' => 'Votre rôle ne peut pas le changer. Un responsable le peut, ou peut vous donner ce droit : Paramètres › Rôles › « Donner un autre prix à un patient ».',
    'waived_line' => 'Gratuite pour ce patient : :reason',
    'waived_by' => ':name, le :date. Elle coûtait :amount.',

    // in the consultation form
    'f_title' => 'Prix pour ce patient',
    'f_keep' => 'Comme facturé : :amount',
    'f_waived' => 'La consultation a été rendue gratuite pour ce patient : :reason',
    'f_link' => 'Changer le prix',
    'only_ask' => 'Un acte seulement aujourd\'hui, sans consultation ?',
    'only_link' => 'L\'enregistrer sans prix de consultation',
    'only_info' => 'Ce patient est venu pour un acte seulement : aucun prix de consultation n\'est sur la facture. Si vous le consultez aussi, tapez votre prix dans « Frais de consultation » à la fin de ce formulaire.',
    'only_info_billed' => 'Ce patient est venu pour un acte seulement, mais le prix de la consultation est déjà sur la facture : si vous consultez aussi, rien n\'est ajouté.',
    'only_info_free' => 'Ce patient est venu pour un acte seulement, et la consultation est gratuite.',
    'only_info_covered' => 'Ce patient est venu pour un acte seulement. Si vous consultez aussi, laissez le prix à 0 : :why',
    'consulted_free' => 'Venu pour un acte seulement, puis consulté (:ref) sans prix de consultation',

    'changed' => 'La consultation coûte maintenant :to au lieu de :from.',
    'made_free' => 'La consultation est maintenant gratuite pour ce patient ; la facture de :from est annulée.',

    // refusals
    'err_paid' => 'La facture :no est déjà payée, au moins en partie : remboursez-la d\'abord à la caisse, puis revenez ici.',
    'err_shared_bill' => 'La facture :no contient d\'autres éléments : corrigez-la à la caisse.',
    'err_amount' => 'Tapez le nouveau prix, ou choisissez « Gratuite pour ce patient ».',
    'err_max' => 'Ce prix est trop élevé.',
    'err_perm' => 'Votre rôle ne peut pas changer le prix d\'un patient. Demandez au responsable.',
    'err_reason' => 'Dites pourquoi le prix change.',
    'err_no_bill' => 'Cette facture a déjà été changée ou annulée. Regardez le prix ci-dessous et réessayez.',
    'err_same' => 'C\'est déjà ce prix.',
    'err_refunded' => 'La facture :no est déjà remboursée à la caisse : il n\'y a plus rien à changer.',
    'err_help' => 'La facture :no a déjà une réduction ou la part d\'un parrain (aide au paiement) : changez-la là-bas.',
    'err_plan' => 'La facture :no est dans le plan de paiement :ref : changez d\'abord ce plan.',
    'err_amount_back' => 'Tapez le prix à remettre sur la facture.',
    'was_cancelled' => 'Cette arrivée a été annulée par :name à :time pendant que vous écriviez. Rien de ce que vous avez tapé n\'est perdu. Si vous avez consulté ce patient, vérifiez le prix de la consultation et enregistrez de nouveau : la visite est rouverte.',
    'was_taken_off' => 'Pendant que vous écriviez, l\'accueil a retiré le prix de la consultation de la facture (acte seulement). Rien de ce que vous avez tapé n\'est perdu. Si vous avez consulté, tapez votre prix, ou laissez 0, et enregistrez de nouveau.',
    'was_changed' => 'L\'accueil a changé cette arrivée pendant que vous écriviez. Rien de ce que vous avez tapé n\'est perdu : vérifiez le prix de la consultation et enregistrez de nouveau.',
    'top_cancelled' => 'Cette arrivée a été annulée (:name, :time). Si vous consultez quand même ce patient, l\'enregistrement rouvre la visite : vérifiez le prix de la consultation.',
    'cancel_emergency' => 'Cette urgence est déjà chez le médecin. Seule une personne autorisée à annuler des frais peut l\'annuler : demandez au responsable.',

    // made free by mistake
    'put_back' => 'Remettre le prix sur la facture',
    'put_back_ph' => 'ex. mauvais patient',
    'put_back_done' => 'Le prix de la consultation (:amount) est de nouveau sur la facture.',
    'amount_back' => 'Prix',

    // only a procedure after all
    'po_not_open' => 'Seul un patient en attente ou chez le médecin peut passer en « acte seulement ».',
    'po_draft' => 'Une consultation est déjà commencée (:ref). Terminez-la et cochez-y l\'acte ; le prix peut être rendu gratuit sur la page de la visite.',
    'po_consulted' => 'Ce patient a déjà été consulté (:ref). Ajoutez l\'acte à cette consultation ; le prix peut être rendu gratuit sur la page de la visite.',
    'po_reason' => 'Acte seulement, sans consultation',
    'po_cancelled_new' => 'Cette arrivée a été annulée à l\'accueil pendant que vous écriviez. Rien de ce que vous avez tapé n\'est perdu : enregistrez-le ici, sans arrivée.',
    'po_cancelled' => 'Cette arrivée a été annulée.',
    'po_done' => 'Passé en « acte seulement ».',
    'po_fee_off' => 'Le prix de la consultation (:amount) est retiré de la facture.',
    'po_fee_kept' => 'Le prix de la consultation reste sur la facture. :why',

    // what is already recorded in a visit
    'rec_draft' => 'une consultation est commencée (:ref)',
    'rec_consultation' => 'une consultation est enregistrée (:ref)',
    'rec_lab' => 'des analyses ont été demandées',
    'rec_imaging' => 'une imagerie a été demandée',
    'rec_stay' => 'le patient a été hospitalisé',
    'rec_procedure' => 'un acte est enregistré',
    'rec_bill' => 'il y a autre chose sur la facture (:no)',
    'rec_blood' => 'du sang a été demandé',
    'rec_paper' => 'un document a été remis au patient',
    'rec_theatre' => 'une opération est prévue',
    'rec_ward' => 'quelque chose a été pris dans l\'armoire du service',
    'rec_injury' => 'un accident est enregistré',
    'rec_outside' => 'un examen a été demandé ailleurs',

    // undoing a call-in
    'uncall' => 'Retour en salle d\'attente',
    'uncall_help' => 'Appelé par erreur, ou pas encore payé',
    'uncall_ask' => 'Renvoyer ce patient en salle d\'attente ? Rien n\'est enregistré ni facturé.',
    'uncall_not_in' => 'Ce patient n\'est pas chez le médecin.',
    'uncall_recorded' => 'Ce patient ne peut pas retourner en salle d\'attente : :what.',
    'uncall_done' => ':name est de retour en salle d\'attente.',
    'cancel_recorded' => 'Cette arrivée ne peut plus être annulée : :what. Le prix de la consultation peut encore être rendu gratuit sur la page de la visite.',
    'cancel_ask_in' => 'Annuler cette arrivée ? Le patient a déjà été appelé. La facture impayée est annulée.',
];
