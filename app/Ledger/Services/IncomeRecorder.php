<?php

namespace App\Ledger\Services;

use App\AccountTransaction;
use App\Ledger\Ledger;
use App\Ledger\Models\Income;
use App\Ledger\Models\TransactionMapping;
use Illuminate\Support\Facades\DB;

/**
 * Records, corrects and removes an income (Accounting › Income, paxhitestbed's IncomeController::store
 * and update), all in one database transaction:
 *  - the record itself;
 *  - its credit movement on the Payment Account the money came into (sub_type 'income'), so the
 *    account's balance shows it (paxhitestbed creates a PaymentAccountTransaction the same way). The
 *    ledger does not post that movement: the income's own entry is the posting;
 *  - its ledger entry, posted at once (LedgerSync::income): Dr where it came in, Cr the category's
 *    income account. A change reverses and reposts; a removal reverses.
 * When the entry cannot be posted (no income account, a Payment Account not linked to the ledger)
 * nothing is kept and the reason is thrown, for the screen to say.
 */
class IncomeRecorder
{
    public static function save(Income $income, array $data, ?int $userId): Income
    {
        return DB::transaction(function () use ($income, $data, $userId) {
            $isNew = ! $income->exists;
            $income->fill($data);
            if ($isNew) {
                $income->business_id = Ledger::businessId();
                $income->created_by = $userId;
            } else {
                $income->updated_by = $userId;
            }
            $income->save();
            self::syncAccountMovement($income, $userId);
            self::post($income);

            return $income->fresh();
        });
    }

    public static function delete(Income $income, ?int $userId): void
    {
        DB::transaction(function () use ($income, $userId) {
            $income->updated_by = $userId;
            $income->save();
            $income->delete();
            if ($income->account_transaction_id) {
                AccountTransaction::where('id', $income->account_transaction_id)->delete();
            }
            self::post($income);
        });
    }

    /** Post (or repost / reverse) its entry now; a failure undoes the whole save. */
    private static function post(Income $income): void
    {
        $result = (new LedgerSync())->income((int) $income->id);
        if ($result === 'failed') {
            $why = TransactionMapping::where('transaction_type', 'income')->where('transaction_id', $income->id)->value('error');
            throw new \RuntimeException($why ?: __('ledger.check_failed'));
        }
    }

    /** The credit movement on the Payment Account the money came into, kept in step with the record. */
    private static function syncAccountMovement(Income $income, ?int $userId): void
    {
        $movement = $income->account_transaction_id ? AccountTransaction::find($income->account_transaction_id) : null;
        if (! $income->account_id) {
            if ($movement) {
                $movement->delete();
                $income->forceFill(['account_transaction_id' => null])->saveQuietly();
            }

            return;
        }
        $values = [
            'account_id' => $income->account_id,
            'type' => 'credit',
            'sub_type' => 'income',
            'amount' => $income->amount,
            'reff_no' => $income->invoice_id ?: $income->reference,
            'operation_date' => $income->date->format('Y-m-d').' '.now()->format('H:i:s'),
            'note' => mb_substr(__('ledger_income.movement_note', ['title' => $income->title]), 0, 250),
        ];
        if ($movement) {
            $movement->fill($values)->save();
        } else {
            $movement = AccountTransaction::create($values + ['created_by' => $userId]);
            $income->forceFill(['account_transaction_id' => $movement->id])->saveQuietly();
        }
    }
}
