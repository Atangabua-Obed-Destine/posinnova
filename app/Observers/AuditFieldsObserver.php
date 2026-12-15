<?php

namespace App\Observers;

use App\AccountTransaction;
use App\Contact;
use App\User;
use App\Utils\AuditTrail;
use Illuminate\Database\Eloquent\Model;

/**
 * PosInnova: what was changed on a contact or a member of staff, for the line their screen writes in the
 * activity log; and a line of its own for the set-up nobody logged: locations, taxes, discounts, price groups,
 * customer groups, invoice settings, payment accounts with their deposits and transfers, categories, units...
 */
class AuditFieldsObserver
{
    const SETUP = [\App\BusinessLocation::class, \App\TaxRate::class, \App\Discount::class, \App\SellingPriceGroup::class, \App\CustomerGroup::class,
        \App\InvoiceScheme::class, \App\InvoiceLayout::class, \App\Account::class, \App\AccountTransaction::class, \App\ExpenseCategory::class,
        \App\Category::class, \App\Brands::class, \App\Unit::class, ];

    public function created(Model $m)
    {
        $this->setup($m, 'setup_added');
    }

    public function updated(Model $m)
    {
        if ($m instanceof Contact || $m instanceof User) {
            try {
                AuditTrail::noteFields($m);
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('audit fields: ' . $e->getMessage());
            }

            return;
        }
        $this->setup($m, 'setup_changed');
    }

    public function deleted(Model $m)
    {
        $this->setup($m, 'setup_deleted');
    }

    protected function setup(Model $m, string $action)
    {
        if ($m instanceof Contact || $m instanceof User || ! auth()->check()) {
            return; // their screens write the line; a business being registered is not a change
        }
        try {
            $props = ['name' => $m->name, 'level' => 2];
            if ($m instanceof AccountTransaction) {
                // sales and expenses write here too: only money moved by hand is a line of its own
                if (! in_array($m->sub_type, ['deposit', 'fund_transfer', 'opening_balance'], true) || $m->transaction_payment_id) {
                    return;
                }
                $props = ['name' => \Illuminate\Support\Facades\DB::table('accounts')->where('id', $m->account_id)->value('name'), 'amount' => (float) $m->amount,
                    'money' => $m->sub_type, 'way' => $m->type, 'level' => $action === 'setup_added' ? 2 : 3, ];
            }
            if ($action === 'setup_changed') {
                $props['changes'] = AuditTrail::fieldChanges($m);
                if (! $props['changes']) {
                    return;
                }
            }
            $a = activity()->performedOn($m)->withProperties(array_filter($props, fn ($v) => $v !== null))->log($action);
            $a->business_id = $m->business_id ?: (session('user.business_id') ?: auth()->user()->business_id);
            $a->save();
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('audit set-up line: ' . $e->getMessage());
        }
    }
}
