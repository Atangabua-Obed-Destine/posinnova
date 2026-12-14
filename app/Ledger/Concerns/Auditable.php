<?php

namespace App\Ledger\Concerns;

/**
 * paxhitestbed's Auditable: every create / update / delete of a ledger record
 * goes to the audit trail with the model's own readable description. PosInnova
 * keeps its audit trail in the activity log (spatie), so it is written there.
 */
trait Auditable
{
    /**
     * PosInnova: what the activity log does not need (it was half the log): a journal entry's lines (the entry
     * is logged), the entries the books post by themselves for sales, purchases, payments... (the document
     * itself is in the log), and an account's running balance moving with every posting.
     */
    protected static function auditSkip($model, $event)
    {
        if ($model instanceof \App\Ledger\Models\JournalEntryLine) {
            return true;
        }
        if ($model instanceof \App\Ledger\Models\JournalEntry && ! empty($model->is_system_generated)) {
            return true;
        }
        if ($event === 'updated' && $model instanceof \App\Ledger\Models\ChartOfAccount
            && ! array_diff(array_keys($model->getChanges()), ['current_balance', 'debit_balance', 'credit_balance', 'updated_at'])) {
            return true;
        }

        return false;
    }

    protected static function bootAuditable()
    {
        foreach (['created', 'updated', 'deleted'] as $event) {
            static::$event(function ($model) use ($event) {
                try {
                    if (! function_exists('activity') || static::auditSkip($model, $event)) {
                        return;
                    }
                    $text = method_exists($model, 'getAuditDescription') ? $model->getAuditDescription($event) : class_basename($model).' '.$event;
                    $log = activity()->performedOn($model)->withProperties([
                        'business_id' => $model->business_id ?? null,
                        'changes' => $event === 'updated' ? $model->getChanges() : null,
                    ]);
                    if (auth()->check()) {
                        $log->causedBy(auth()->user());
                    }
                    $activity = $log->log($text);
                    if (! empty($model->business_id)) {
                        $activity->business_id = $model->business_id; // the activity log screen filters by business
                        $activity->save();
                    }
                } catch (\Throwable $e) {
                    // the audit trail never stops an accounting action
                }
            });
        }
    }
}
