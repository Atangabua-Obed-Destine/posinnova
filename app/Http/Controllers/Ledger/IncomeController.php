<?php

namespace App\Http\Controllers\Ledger;

use App\Ledger\Ledger;
use App\Ledger\Models\FiscalYear;
use App\Ledger\Models\Income;
use App\Ledger\Models\IncomeCategory;
use App\Ledger\Models\TransactionMapping;
use App\Ledger\Services\BudgetLineChoices;
use App\Ledger\Services\IncomeRecorder;
use App\Ledger\Services\LedgerHealth;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Income that is not a sale (paxhitestbed Admin\IncomeController, Account › Income List): the list with
 * its period band, method split and filters, the printed report, and the form in three parts (what it
 * is, how it was received, what proves it). Saving goes through the review dialog (route middleware
 * ledger.review) and posts at once: Dr where it came in, Cr the category's income account.
 * Permissions are paxhitestbed's: income-view / -create / -edit / -delete.
 */
class IncomeController extends LedgerController
{
    public function index(Request $request)
    {
        $this->allow('income-view', 'income-create', 'income-edit', 'income-delete');
        $filter = $this->filter($request);
        $rows = $this->rows($filter);
        $categories = IncomeCategory::where('status', 1)->orderBy('title')->get();
        $postings = TransactionMapping::where('transaction_type', 'income')->whereIn('transaction_id', $rows->pluck('id'))
            ->get(['transaction_id', 'status', 'error', 'journal_entry_id'])->keyBy('transaction_id');

        return view('ledger.income.index', [
            'rows' => $rows,
            'categories' => $categories,
            'filter' => $filter,
            'summary' => $this->summarise($rows),
            'methods' => LedgerHealth::paymentMethods(),
            'postings' => $postings,
        ]);
    }

    /** The filtered list as a document (paxhitestbed income.report): what the screen shows, every row. */
    public function report(Request $request)
    {
        $this->allow('income-view', 'income-create', 'income-edit', 'income-delete');
        $filter = $this->filter($request);
        $rows = $this->rows($filter);
        $html = view('ledger.income.report', [
            'rows' => $rows,
            'filter' => $filter,
            'summary' => $this->summarise($rows),
            'methods' => LedgerHealth::paymentMethods(),
            'businessName' => (string) (optional(session('business'))->name ?: \DB::table('business')->where('id', Ledger::businessId())->value('name')),
            'categories' => IncomeCategory::withTrashed()->whereIn('id', (array) $filter['categories'])->pluck('title')->all(),
        ])->render();
        $mpdf = $this->getMpdf('P');
        $mpdf->SetTitle(__('ledger_income.report_title'));
        $mpdf->WriteHTML($html);
        $name = 'income-'.($filter['start'] ?: 'all').'-'.($filter['end'] ?: '').'.pdf';

        return response($mpdf->Output($name, 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$name.'"',
        ]);
    }

    public function create()
    {
        $this->allow('income-create');

        return view('ledger.income.form', $this->formData(null));
    }

    public function store(Request $request)
    {
        $this->allow('income-create');
        if (! $this->reviewed($request)) {
            return $this->needReview();
        }
        $data = $this->validated($request);
        $data['attach'] = $this->upload($request);
        try {
            IncomeRecorder::save(new Income(), $data, auth()->id());
        } catch (\RuntimeException $e) {
            return $this->err(back(), $e->getMessage());
        }

        return $this->ok(route('ledger.income.index'), __('ledger_income.saved'));
    }

    public function show($id)
    {
        return redirect()->route('ledger.income.index');
    }

    public function edit($id)
    {
        $this->allow('income-edit');
        $income = Income::findOrFail($id);

        return view('ledger.income.form', $this->formData($income));
    }

    public function update(Request $request, $id)
    {
        $this->allow('income-edit');
        $income = Income::findOrFail($id);
        if (! $this->reviewed($request)) {
            return $this->needReview();
        }
        $data = $this->validated($request, $income);
        if ($file = $this->upload($request)) {
            $data['attach'] = $file;
        }
        try {
            IncomeRecorder::save($income, $data, auth()->id());
        } catch (\RuntimeException $e) {
            return $this->err(back(), $e->getMessage());
        }

        return $this->ok(route('ledger.income.index'), __('ledger_income.updated'));
    }

    public function destroy(Request $request, $id)
    {
        $this->allow('income-delete');
        $income = Income::findOrFail($id);
        if (! $this->reviewed($request)) {
            return $this->needReview();
        }
        try {
            IncomeRecorder::delete($income, auth()->id());
        } catch (\RuntimeException $e) {
            return $this->err(back(), $e->getMessage());
        }

        return $this->ok(route('ledger.income.index'), __('ledger_income.deleted'));
    }

    // ------------------------------------------------------------------ helpers

    private function formData(?Income $income): array
    {
        $bid = Ledger::businessId();
        // the categories offered: the active ones, plus the one already on the record
        $categories = IncomeCategory::where(function ($q) use ($income) {
            $q->where('status', 1);
            if ($income) {
                $q->orWhere('id', $income->category_id);
            }
        })->orderBy('title')->get();

        return [
            'income' => $income,
            'categories' => $categories,
            'methods' => LedgerHealth::paymentMethods(),
            'accounts' => \App\Account::where('business_id', $bid)->where('is_closed', 0)->orderBy('name')->get(['id', 'name', 'chart_of_account_id']),
            'locations' => BudgetLineChoices::locations(),
        ];
    }

    private function validated(Request $request, ?Income $income = null): array
    {
        $bid = Ledger::businessId();
        $request->validate([
            'category_id' => ['required', 'integer', function ($attr, $value, $fail) use ($income) {
                $ok = IncomeCategory::where('id', $value)->where(fn ($q) => $q->where('status', 1)->when($income, fn ($w) => $w->orWhere('id', $income->category_id)))->exists();
                if (! $ok) {
                    $fail(__('ledger_income.choose_category'));
                }
            }],
            'title' => 'required|string|max:191',
            'amount' => 'required|numeric|min:0.01',
            'date' => 'required|date|before_or_equal:today',
            'payment_method' => 'required|in:'.implode(',', array_keys(LedgerHealth::paymentMethods())),
            'account_id' => ['nullable', 'integer', function ($attr, $value, $fail) use ($bid) {
                if (! \App\Account::where('business_id', $bid)->where('id', $value)->exists()) {
                    $fail(__('ledger_income.choose_account'));
                }
            }],
            'location_id' => ['nullable', 'integer', function ($attr, $value, $fail) {
                if (! BudgetLineChoices::locationBelongs($value)) {
                    $fail(__('ledger_income.choose_location'));
                }
            }],
            'invoice_id' => 'nullable|string|max:100',
            'reference' => 'nullable|string|max:191',
            'note' => 'nullable|string|max:2000',
            'attach' => 'nullable|file|mimes:jpg,jpeg,png,pdf,doc,docx,xls,xlsx,csv|max:10240',
        ], [], [
            'category_id' => __('ledger_income.category'),
            'title' => __('ledger_income.title'),
            'amount' => __('ledger_income.amount'),
            'date' => __('ledger_income.date'),
            'payment_method' => __('ledger_income.payment_method'),
            'account_id' => __('ledger_income.payment_account'),
        ]);

        return [
            'category_id' => (int) $request->category_id,
            'title' => trim($request->title),
            'amount' => round((float) $request->amount, 4),
            'date' => Carbon::parse($request->date)->toDateString(),
            'payment_method' => $request->payment_method,
            'account_id' => $request->account_id ?: null,
            'location_id' => $request->location_id ?: null,
            'invoice_id' => $request->invoice_id ?: null,
            'reference' => $request->reference ?: null,
            'note' => $request->note ?: null,
        ];
    }

    private function upload(Request $request): ?string
    {
        if (! $request->hasFile('attach')) {
            return null;
        }

        return app(\App\Utils\Util::class)->uploadFile($request, 'attach', 'ledger_income', 'document') ?: null;
    }

    /**
     * The window and filters (paxhitestbed TransactionWindow + TransactionReport::filter): an explicit
     * start/end wins; "all" means no dates; otherwise the year the books are keeping.
     */
    private function filter(Request $request): array
    {
        $today = Carbon::today();
        $fy = FiscalYear::forDate($today->toDateString());
        $yearStart = $fy ? $fy->start_date->toDateString() : $today->copy()->startOfYear()->toDateString();
        $yearEnd = $fy ? $fy->end_date->toDateString() : $today->copy()->endOfYear()->toDateString();
        $prevFy = FiscalYear::forDate(Carbon::parse($yearStart)->subDay()->toDateString());

        if ($request->boolean('all')) {
            [$start, $end] = [null, null];
        } elseif ($request->filled('start_date') || $request->filled('end_date')) {
            $start = $request->filled('start_date') ? Carbon::parse($request->start_date)->toDateString() : null;
            $end = $request->filled('end_date') ? Carbon::parse($request->end_date)->toDateString() : null;
        } else {
            [$start, $end] = [$yearStart, $yearEnd];
        }

        $ranges = [
            ['label' => __('ledger_income.range_this_month'), 'start' => $today->copy()->startOfMonth()->toDateString(), 'end' => $today->copy()->endOfMonth()->toDateString()],
            ['label' => __('ledger_income.range_last_month'), 'start' => $today->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), 'end' => $today->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
            ['label' => __('ledger_income.range_this_year'), 'start' => $yearStart, 'end' => $yearEnd],
        ];
        if ($prevFy) {
            $ranges[] = ['label' => __('ledger_income.range_last_year'), 'start' => $prevFy->start_date->toDateString(), 'end' => $prevFy->end_date->toDateString()];
        }
        $ranges[] = ['label' => __('ledger_income.range_all'), 'start' => null, 'end' => null];
        foreach ($ranges as &$r) {
            $r['active'] = $r['start'] === $start && $r['end'] === $end;
        }
        unset($r);

        $label = collect($ranges)->firstWhere('active', true)['label'] ?? __('ledger_income.range_custom');

        return [
            'title' => trim((string) $request->input('title')),
            'categories' => array_values(array_filter(array_map('intval', (array) $request->input('category', [])))),
            'start' => $start,
            'end' => $end,
            'label' => $label,
            'ranges' => $ranges,
        ];
    }

    private function rows(array $f)
    {
        return Income::with(['category', 'recordedBy', 'paymentAccount', 'location'])
            ->when($f['start'], fn ($q) => $q->whereDate('date', '>=', $f['start']))
            ->when($f['end'], fn ($q) => $q->whereDate('date', '<=', $f['end']))
            ->when($f['title'] !== '', fn ($q) => $q->where('title', 'like', '%'.$f['title'].'%'))
            ->when($f['categories'], fn ($q) => $q->whereIn('category_id', $f['categories']))
            ->orderBy('date', 'desc')->orderBy('id', 'desc')->get();
    }

    /** The band above the table: total, count, and how it came in (by method), from the rows shown. */
    private function summarise($rows): array
    {
        $labels = LedgerHealth::paymentMethods();
        $methods = [];
        foreach ($rows as $row) {
            $key = $row->payment_method ?: '';
            if (! isset($methods[$key])) {
                $methods[$key] = ['label' => $key === '' ? __('ledger_income.not_recorded') : ($labels[$key] ?? $key), 'count' => 0, 'total' => 0.0];
            }
            $methods[$key]['count']++;
            $methods[$key]['total'] += (float) $row->amount;
        }
        uasort($methods, fn ($a, $b) => $b['total'] <=> $a['total']);

        return ['count' => $rows->count(), 'total' => (float) $rows->sum('amount'), 'methods' => $methods];
    }
}
