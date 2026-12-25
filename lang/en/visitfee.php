<?php

// PosInnova: the consultation fee of one patient, and a visit for a procedure only (App\Utils\VisitFee)
return [
    'free' => 'Free',

    // the card on the visit's page
    'card_title' => 'Consultation fee',
    'card_checkin' => 'Put on the bill at check-in',
    'card_consultation' => 'Put on the bill at the end of the consultation',
    'card_none' => 'No consultation fee on this visit.',
    'btn_change' => 'Make it free or change it',
    'how_free' => 'Free for this patient',
    'how_other' => 'Another price',
    'amount' => 'New price',
    'why' => 'Why',
    'why_ph' => 'e.g. only a procedure was done, a check after surgery, a colleague…',
    'save' => 'Save the fee',
    'told' => 'The manager sees every fee changed for a patient, and why.',
    'no_right' => 'Your role cannot change it. A manager can, or can give you the right: Settings › Roles › "Give one patient a different price".',
    'waived_line' => 'Free for this patient: :reason',
    'waived_by' => ':name, :date. It was :amount.',

    // in the consultation form
    'f_title' => 'Fee for this patient',
    'f_keep' => 'As billed: :amount',
    'f_waived' => 'The consultation was made free for this patient: :reason',
    'f_link' => 'Change the fee',
    'only_ask' => 'Only a procedure today, no consultation?',
    'only_link' => 'Record it without a consultation fee',
    'only_info' => 'This patient came for a procedure only: no consultation fee was put on the bill. If you consult as well, type your fee in "Consultation fee" at the end of this form.',
    'only_info_billed' => 'This patient came for a procedure only, but the consultation fee is on the bill already: if you consult as well, nothing more is added.',
    'only_info_free' => 'This patient came for a procedure only, and the consultation is free.',
    'only_info_covered' => 'This patient came for a procedure only. If you consult as well, leave the fee at 0: :why',
    'consulted_free' => 'Came for a procedure only, then consulted (:ref) without a consultation fee',

    'changed' => 'The consultation fee is now :to instead of :from.',
    'made_free' => 'The consultation is now free for this patient; the bill of :from was cancelled.',

    // refusals
    'err_paid' => 'Invoice :no is already paid, at least in part: refund it at the cashier first, then come back here.',
    'err_shared_bill' => 'Invoice :no has other items too: correct it at the cashier.',
    'err_amount' => 'Type the new price, or choose "Free for this patient".',
    'err_max' => 'That price is too high.',
    'err_perm' => 'Your role cannot change the fee of a patient. Ask the manager.',
    'err_reason' => 'Say why the fee is changed.',
    'err_no_bill' => 'That bill was already changed or cancelled. Look at the fee below and try again.',
    'err_same' => 'That is already the price.',
    'err_refunded' => 'Invoice :no was already refunded at the cashier: there is nothing left to change.',
    'err_help' => 'Invoice :no already has a reduction or a sponsor\'s part (help to pay): change it there.',
    'err_plan' => 'Invoice :no is in the payment plan :ref: change that plan first.',
    'err_amount_back' => 'Type the fee to put back on the bill.',
    'was_cancelled' => 'This check-in was cancelled by :name at :time while you were writing. Nothing you typed is lost. If you consulted this patient, check the consultation fee and save again: the visit is opened again.',
    'was_taken_off' => 'While you were writing, the front desk took the consultation fee off the bill (procedure only). Nothing you typed is lost. If you did consult, type your fee, or leave 0, and save again.',
    'was_changed' => 'The front desk changed this check-in while you were writing. Nothing you typed is lost: check the consultation fee and save again.',
    'top_cancelled' => 'This check-in was cancelled (:name, :time). If you consult this patient all the same, saving opens the visit again: check the consultation fee.',
    'cancel_emergency' => 'This emergency is already with the doctor. Only someone allowed to cancel charges can cancel it: ask the manager.',

    // made free by mistake
    'put_back' => 'Put the fee back on the bill',
    'put_back_ph' => 'e.g. wrong patient',
    'put_back_done' => 'The consultation fee (:amount) is on the bill again.',
    'amount_back' => 'Fee',

    // only a procedure after all
    'po_not_open' => 'Only a patient who is waiting or with the doctor can be changed to "procedure only".',
    'po_draft' => 'A consultation was already started (:ref). Finish it, and tick the procedure in it; the fee can be made free on the visit\'s page.',
    'po_consulted' => 'This patient was already consulted (:ref). Add the procedure to that consultation; the fee can be made free on the visit\'s page.',
    'po_reason' => 'Procedure only, no consultation',
    'po_cancelled_new' => 'This check-in was cancelled at the front desk while you were writing. Nothing you typed is lost: save it here, without a check-in.',
    'po_cancelled' => 'This check-in was cancelled.',
    'po_done' => 'Changed to "procedure only".',
    'po_fee_off' => 'The consultation fee (:amount) was taken off the bill.',
    'po_fee_kept' => 'The consultation fee stays on the bill. :why',

    // what is already recorded in a visit
    'rec_draft' => 'a consultation was started (:ref)',
    'rec_consultation' => 'a consultation was recorded (:ref)',
    'rec_lab' => 'lab tests were requested',
    'rec_imaging' => 'a scan was requested',
    'rec_stay' => 'the patient was admitted',
    'rec_procedure' => 'a procedure was recorded',
    'rec_bill' => 'something else is on the bill (:no)',
    'rec_blood' => 'blood was requested',
    'rec_paper' => 'a document was given to the patient',
    'rec_theatre' => 'an operation is planned',
    'rec_ward' => 'something was taken from the ward cupboard',
    'rec_injury' => 'an accident was recorded',
    'rec_outside' => 'a test was asked elsewhere',

    // undoing a call-in
    'uncall' => 'Back to the waiting room',
    'uncall_help' => 'Called in by mistake, or not paid yet',
    'uncall_ask' => 'Send this patient back to the waiting room? Nothing is recorded or billed.',
    'uncall_not_in' => 'This patient is not with the doctor.',
    'uncall_recorded' => 'This patient cannot go back to the waiting room: :what.',
    'uncall_done' => ':name is back in the waiting room.',
    'cancel_recorded' => 'This check-in can no longer be cancelled: :what. The consultation fee can still be made free on the visit\'s page.',
    'cancel_ask_in' => 'Cancel this check-in? The patient was already called in. The unpaid bill is cancelled.',
];
