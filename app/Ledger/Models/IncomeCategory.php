<?php

namespace App\Ledger\Models;

use App\Ledger\Concerns\Auditable;
use App\Ledger\Concerns\BelongsToBusiness;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An income category (paxhitestbed IncomeCategory): rent, commission, interest, grants...
 * Posts to the income account mapped to it (DefaultAccountMapping income_category, key = id;
 * none set = the default, 758 Produits divers). One business's categories.
 */
class IncomeCategory extends Model
{
    use SoftDeletes, Auditable, BelongsToBusiness;

    protected $table = 'ledger_income_categories';

    protected $fillable = ['business_id', 'title', 'description', 'status', 'created_by', 'updated_by'];

    protected $casts = ['status' => 'boolean'];

    public function incomes()
    {
        return $this->hasMany(Income::class, 'category_id');
    }

    /** The income account its records post to (its own, else the default). */
    public function accountId(): ?int
    {
        return DefaultAccountMapping::accountFor('income_category', (string) $this->id, 'credit');
    }

    /** Its own account (null when it uses the default). */
    public function ownAccountId(): ?int
    {
        $row = DefaultAccountMapping::where('mapping_type', 'income_category')->where('category_key', (string) $this->id)->first();

        return $row ? (int) ($row->credit_account_id ?: $row->debit_account_id) : null;
    }

    public function getAuditDescription($event)
    {
        return "Income category {$event}: {$this->title}";
    }
}
