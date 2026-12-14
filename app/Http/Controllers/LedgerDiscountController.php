<?php

namespace App\Http\Controllers;

use App\Contact;
use App\Transaction;
use App\Utils\Util;
use Illuminate\Http\Request;

class LedgerDiscountController extends Controller
{
    protected $commonUtil;

    /**
     * Constructor
     *
     * @param  Util  $commonUtil
     * @return void
     */
    public function __construct(
        Util $commonUtil
    ) {
        $this->commonUtil = $commonUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        // PosInnova: a discount on an account lowers what a customer owes (or what is owed to a supplier):
        // the business's administrators only, as editing and deleting one already were (it was open to anyone signed in)
        if (! $this->commonUtil->is_admin(auth()->user(), $request->session()->get('user.business_id'))) {
            abort(403, 'Unauthorized action.');
        }
        try {
            $business_id = $request->session()->get('user.business_id');
            $input = $request->only(['date', 'amount', 'note', 'contact_id']);

            // PosInnova: a contact of this business only
            $contact = Contact::where('business_id', $business_id)->findOrFail($input['contact_id']);

            $sub_type = 'sell_discount';
            if ($contact->type == 'customer') {
                $sub_type = 'sell_discount';
            } elseif ($contact->type == 'supplier') {
                $sub_type = 'purchase_discount';
            } else {
                $sub_type = $request->input('sub_type');
            }
            $transaction_data = [
                'business_id' => $business_id,
                'final_total' => $this->commonUtil->num_uf($input['amount']),
                'total_before_tax' => $this->commonUtil->num_uf($input['amount']),
                'status' => 'final',
                'type' => 'ledger_discount',
                'sub_type' => $sub_type,
                'contact_id' => $input['contact_id'],
                'created_by' => auth()->user()->id,
                'additional_notes' => $input['note'],
                'transaction_date' => $this->commonUtil->uf_date($input['date'], true),
            ];

            $discount = Transaction::create($transaction_data);
            \App\Utils\AuditLog::write($discount, 'ledger_discount_added', self::auditNote($discount, $contact));

            $output = ['success' => true, 'msg' => __('lang_v1.success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    /** "Discount 5,000 to Mama Nkeng (customer side) · note" for the activity log. */
    protected static function auditNote($discount, $contact)
    {
        return __('lang_v1.al_discount', ['amount' => \App\Utils\AuditLog::money($discount->final_total), 'contact' => (string) optional($contact)->name,
            'side' => __($discount->sub_type === 'purchase_discount' ? 'lang_v1.al_side_supplier' : 'lang_v1.al_side_customer')])
            . (trim((string) $discount->additional_notes) !== '' ? ' · ' . trim((string) $discount->additional_notes) : '');
    }

    public function show($id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $is_admin = $this->commonUtil->is_admin(auth()->user());

        if (! $is_admin) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $discount = Transaction::where('business_id', $business_id)
                    ->where('type', 'ledger_discount')
                    ->find($id);

        $contact = Contact::find($discount->contact_id);

        return view('ledger_discount.edit')->with(compact('discount', 'contact'));
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function update(Request $request, $id)
    {
        if (! $this->commonUtil->is_admin(auth()->user(), $request->session()->get('user.business_id'))) {
            abort(403, 'Unauthorized action.');
        }
        try {
            $business_id = $request->session()->get('user.business_id');
            $input = $request->only(['date', 'amount', 'note', 'contact_id']);

            $transaction_data = [
                'final_total' => $this->commonUtil->num_uf($input['amount']),
                'total_before_tax' => $this->commonUtil->num_uf($input['amount']),
                'additional_notes' => $input['note'],
                'transaction_date' => $this->commonUtil->uf_date($input['date'], true),
            ];

            if ($request->has('sub_type')) {
                $transaction_data['sub_type'] = $request->input('sub_type');
            }

            $before = Transaction::where('business_id', $business_id)->where('type', 'ledger_discount')->find($id);
            Transaction::where('business_id', $business_id)
                    ->where('type', 'ledger_discount')
                    ->where('id', $id)
                    ->update($transaction_data);
            if ($before) {
                $after = Transaction::find($id);
                \App\Utils\AuditLog::write($after, 'ledger_discount_edited', self::auditNote($after, Contact::find($after->contact_id))
                    . ((float) $before->final_total != (float) $after->final_total ? ' · ' . __('lang_v1.al_was', ['amount' => \App\Utils\AuditLog::money($before->final_total)]) : ''));
            }

            $output = ['success' => true, 'msg' => __('lang_v1.success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        $is_admin = $this->commonUtil->is_admin(auth()->user());

        if (! $is_admin) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        try {
            $before = Transaction::where('business_id', $business_id)->where('type', 'ledger_discount')->find($id);
            if ($before) {
                \App\Utils\AuditLog::write($before, 'ledger_discount_deleted', self::auditNote($before, Contact::find($before->contact_id)));
            }
            Transaction::where('business_id', $business_id)
                    ->where('type', 'ledger_discount')
                    ->where('id', $id)
                    ->delete();

            $output = ['success' => true, 'msg' => __('lang_v1.success')];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => 'File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage(),
            ];
        }

        return $output;
    }
}
