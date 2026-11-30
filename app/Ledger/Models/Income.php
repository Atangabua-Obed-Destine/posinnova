<?php

namespace App\Ledger\Models;

use App\Ledger\Concerns\Auditable;
use App\Ledger\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Money received that is not a sale (paxhitestbed Income): rent, a commission, interest, a grant.
 * Posted by LedgerSync::income (transaction_type 'income'): Dr where it came in, Cr its category's
 * income account. One business's records.
 */
class Income extends Model
{
    use SoftDeletes, Auditable, BelongsToBusiness;

    protected $table = 'ledger_incomes';

    protected $fillable = [
        'business_id', 'location_id', 'category_id', 'title', 'invoice_id', 'amount', 'date', 'reference',
        'payment_method', 'account_id', 'account_transaction_id', 'note', 'attach', 'created_by', 'updated_by',
    ];

    protected $casts = ['date' => 'date', 'amount' => 'float'];

    public function category()
    {
        return $this->belongsTo(IncomeCategory::class, 'category_id')->withTrashed();
    }

    public function recordedBy()
    {
        return $this->belongsTo(\App\User::class, 'created_by');
    }

    public function paymentAccount()
    {
        return $this->belongsTo(\App\Account::class, 'account_id');
    }

    public function location()
    {
        return $this->belongsTo(\App\BusinessLocation::class, 'location_id');
    }

    /** Its posting (the mapping LedgerSync keeps), or null before the first sync. */
    public function mapping()
    {
        return TransactionMapping::where('transaction_type', 'income')->where('transaction_id', $this->id)->first();
    }

    public function getAuditDescription($event)
    {
        return "Income {$event}: {$this->title} ({$this->amount})";
    }
}
