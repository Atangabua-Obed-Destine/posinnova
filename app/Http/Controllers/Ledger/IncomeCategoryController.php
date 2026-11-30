<?php

namespace App\Http\Controllers\Ledger;

use App\Ledger\Ledger;
use App\Ledger\Models\ChartOfAccount;
use App\Ledger\Models\DefaultAccountMapping;
use App\Ledger\Models\IncomeCategory;
use App\Ledger\Services\Preview;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Income categories (paxhitestbed Admin\IncomeCategoryController, Account › Income Category): the add
 * form beside the list, an edit dialog per row. PosInnova adds the income account each category posts
 * to (class 7; empty = the default, 758 Produits divers), kept as the category's account mapping
 * (DefaultAccountMapping income_category, key = its id) so Mapping settings reads the same.
 * Permissions: income-category-view / -create / -edit / -delete.
 */
class IncomeCategoryController extends LedgerController
{
    public function index()
    {
        $this->allow('income-category-view', 'income-category-create', 'income-category-edit', 'income-category-delete');
        $rows = IncomeCategory::withCount('incomes')->orderBy('title')->get();
        $default = DefaultAccountMapping::accountFor('income_category', '', 'credit');

        return view('ledger.income-category.index', [
            'rows' => $rows,
            'accounts' => $this->accounts(),
            'defaultAccount' => $default ? ChartOfAccount::find($default) : null,
        ]);
    }

    public function store(Request $request)
    {
        $this->allow('income-category-create');
        $data = $this->validated($request);
        $category = IncomeCategory::create($data + ['status' => 1, 'created_by' => auth()->id()]);
        $this->setAccount($category, $request->account_id);

        return $this->ok(route('ledger.income-category.index'), __('ledger_income.category_saved'));
    }

    public function show($id)
    {
        return redirect()->route('ledger.income-category.index');
    }

    public function edit($id)
    {
        return redirect()->route('ledger.income-category.index');
    }

    public function update(Request $request, $id)
    {
        $this->allow('income-category-edit');
        $category = IncomeCategory::findOrFail($id);
        $data = $this->validated($request, $category);
        $category->update($data + ['status' => $request->boolean('status'), 'updated_by' => auth()->id()]);
        $this->setAccount($category, $request->account_id);

        return $this->ok(route('ledger.income-category.index'), __('ledger_income.category_updated'));
    }

    public function destroy($id)
    {
        $this->allow('income-category-delete');
        $category = IncomeCategory::findOrFail($id);
        if ($category->incomes()->withTrashed()->exists()) {
            return $this->err(route('ledger.income-category.index'), __('ledger_income.category_in_use'));
        }
        DefaultAccountMapping::where('mapping_type', 'income_category')->where('category_key', (string) $category->id)->delete();
        $category->delete();

        return $this->ok(route('ledger.income-category.index'), __('ledger_income.category_deleted'));
    }

    /** Income accounts a category may post to: postable class-7 accounts (not 709, a debit). */
    private function accounts()
    {
        return ChartOfAccount::postable()->where('class_number', 7)->where('normal_balance', 'credit')
            ->orderBy('account_code')->get()
            ->mapWithKeys(fn ($a) => [$a->id => $a->account_code.' '.Preview::accountName($a)]);
    }

    private function validated(Request $request, ?IncomeCategory $category = null): array
    {
        $bid = Ledger::businessId();
        $request->validate([
            'title' => ['required', 'string', 'max:191',
                Rule::unique('ledger_income_categories', 'title')->where('business_id', $bid)->whereNull('deleted_at')->ignore($category->id ?? null)],
            'description' => 'nullable|string|max:1000',
            'account_id' => ['nullable', 'integer', function ($attr, $value, $fail) {
                if (! $this->accounts()->has((int) $value)) {
                    $fail(__('ledger_income.account_not_income'));
                }
            }],
        ], [], ['title' => __('ledger_income.title'), 'account_id' => __('ledger_income.income_account')]);

        return ['title' => trim($request->title), 'description' => $request->description ?: null];
    }

    /** The category's own income account (none = the default). */
    private function setAccount(IncomeCategory $category, $accountId): void
    {
        $key = (string) $category->id;
        $row = DefaultAccountMapping::where('mapping_type', 'income_category')->where('category_key', $key)->first();
        if (! $accountId) {
            $row?->delete();

            return;
        }
        if ($row) {
            $row->update(['debit_account_id' => $accountId, 'credit_account_id' => $accountId, 'status' => 1, 'updated_by' => auth()->id()]);
        } else {
            DefaultAccountMapping::create(['mapping_type' => 'income_category', 'category_key' => $key,
                'debit_account_id' => $accountId, 'credit_account_id' => $accountId, 'status' => 1, 'created_by' => auth()->id()]);
        }
    }
}
