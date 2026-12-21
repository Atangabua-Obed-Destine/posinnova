<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\PurchaseLine;
use App\Transaction;
use App\TransactionSellLinesPurchaseLines;
use App\Utils\ModuleUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use Datatables;
use DB;
use Illuminate\Http\Request;
use Spatie\Activitylog\Models\Activity;
use App\Events\StockTransferCreatedOrModified;

class StockTransferController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $productUtil;

    protected $transactionUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  ProductUtils  $product
     * @return void
     */
    public function __construct(ProductUtil $productUtil, TransactionUtil $transactionUtil, ModuleUtil $moduleUtil)
    {
        $this->productUtil = $productUtil;
        $this->transactionUtil = $transactionUtil;
        $this->moduleUtil = $moduleUtil;
        $this->status_colors = [
            'in_transit' => 'bg-yellow',
            'completed' => 'bg-green',
            'pending' => 'bg-red',
        ];
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        if (! auth()->user()->can('stock_transfer.view') && ! auth()->user()->can('stock_transfer.create') && ! auth()->user()->can('stock_transfer.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $statuses = $this->stockTransferStatuses();

        if (request()->ajax()) {
            $business_id = request()->session()->get('user.business_id');
            $edit_days = request()->session()->get('business.transaction_edit_days');

            $stock_transfers = Transaction::join(
                'business_locations AS l1',
                'transactions.location_id',
                '=',
                'l1.id'
            )
                    ->join('transactions as t2', 't2.transfer_parent_id', '=', 'transactions.id')
                    ->join(
                        'business_locations AS l2',
                        't2.location_id',
                        '=',
                        'l2.id'
                    )
                    ->where('transactions.business_id', $business_id)
                    ->where('transactions.type', 'sell_transfer');

                    if (! auth()->user()->can('stock_transfer.view') && auth()->user()->can('stock_transfer.view_own')) {
                        $stock_transfers->where('t2.created_by', request()->session()->get('user.id'));
                    }
                    // PosInnova (BranchTransfers): a person kept to some branches sees the transfers from or to them
                    $pi_perm = auth()->user()->permitted_locations();
                    if ($pi_perm !== 'all') {
                        $stock_transfers->where(fn ($w) => $w->whereIn('transactions.location_id', (array) $pi_perm)->orWhereIn('t2.location_id', (array) $pi_perm));
                    }

                    $stock_transfers->addSelect('t2.status as r_status', 'transactions.sub_status', 't2.location_id as to_id', 'transactions.location_id as from_id');
                    $stock_transfers->addSelect(
                        'transactions.id',
                        'transactions.transaction_date',
                        'transactions.ref_no',
                        'l1.name as location_from',
                        'l2.name as location_to',
                        'transactions.final_total',
                        'transactions.shipping_charges',
                        'transactions.additional_notes',
                        'transactions.id as DT_RowId',
                        'transactions.status'
                    );



            return Datatables::of($stock_transfers)
                ->addColumn('action', function ($row) use ($edit_days) {
                    $html = '';
                    if (auth()->user()->can('stock_transfer.view') || auth()->user()->can('stock_transfer.view_own')) {
                        $html .= '<button type="button" title="'.__('stock_adjustment.view_details').'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-accent btn-modal" data-container=".view_modal" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'show'], [$row->id]).'"><i class="fa fa-eye" aria-hidden="true"></i> '.__('messages.view').'</button>';
                    }

                    $html .= ' <a href="#" class="print-invoice tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-info" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'printInvoice'], [$row->id]).'"><i class="fa fa-print" aria-hidden="true"></i> '.__('messages.print').'</a>';

                    $date = \Carbon::parse($row->transaction_date)
                        ->addDays($edit_days);
                    $today = today();

                    if ($date->gte($today) && auth()->user()->can('stock_transfer.delete')) {
                        $html .= '&nbsp;
                        <button type="button" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'destroy'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-error delete_stock_transfer"><i class="fa fa-trash" aria-hidden="true"></i> '.__('messages.delete').'</button>';
                    }

                    if ($row->status != 'final' && auth()->user()->can('stock_transfer.update') && \App\Utils\BranchTransfers::mine(auth()->user(), $row->from_id)) {
                        $html .= '&nbsp;
                        <a href="'.action([\App\Http\Controllers\StockTransferController::class, 'edit'], [$row->id]).'" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline  tw-dw-btn-primary"><i class="fa fa-edit" aria-hidden="true"></i> '.__('messages.edit').'</a>';
                    }

                    return $html;
                })
                ->editColumn(
                    'final_total',
                    function($row) {
                        if (auth()->user()->can('view_purchase_price')) {
                            return '<span class="display_currency" data-currency_symbol="true">' . $row->final_total . '</span>';
                        } else {
                            return '<span>-</span>';
                        }
                    }
                )
                ->editColumn(
                    'shipping_charges',
                    '<span class="display_currency" data-currency_symbol="true">{{$shipping_charges}}</span>'
                )
                ->editColumn('status', function ($row) use ($statuses) {
                    // PosInnova (BranchTransfers): asked by a branch / on the road / received, with the next step for this person
                    $bt = \App\Utils\BranchTransfers::class;
                    $me = auth()->user();
                    $on_road = $row->status == 'final' && $row->r_status == 'in_transit';
                    $asked = $row->status == 'pending' && $row->sub_status == $bt::REQUEST;
                    if ($on_road || $asked || $row->status == 'final') {
                        $to_name = e((string) \App\BusinessLocation::where('id', $row->to_id)->value('name'));
                        if ($on_road) {
                            $html = '<span class="label bg-yellow">'.__('branchx.st_on_road').'</span>';
                            if ($me->can('stock_transfer.update') && $bt::mine($me, $row->to_id)) {
                                $html .= ' <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-success tw-text-white bt-receive" data-id="'.$row->id.'" data-ref="'.e($row->ref_no).'" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'updateStatus'], [$row->id]).'"><i class="fa fa-check"></i> '.__('branchx.receive').'</button>';
                            }

                            return $html;
                        }
                        if ($asked) {
                            $html = '<span class="label bg-orange">'.__('branchx.st_asked', ['to' => $to_name]).'</span>';
                            if ($me->can('stock_transfer.update') && $bt::mine($me, $row->from_id)) {
                                $html .= ' <a class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-primary tw-text-white" href="'.action([\App\Http\Controllers\StockTransferController::class, 'edit'], [$row->id]).'"><i class="fa fa-truck"></i> '.__('branchx.send_it').'</a>';
                            }
                            if (! $me->can('stock_transfer.delete') && $me->can('stock_transfer.update') && ($bt::mine($me, $row->from_id) || $bt::mine($me, $row->to_id))) {
                                $html .= ' <button type="button" class="tw-dw-btn tw-dw-btn-xs tw-dw-btn-outline tw-dw-btn-error delete_stock_transfer" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'destroy'], [$row->id]).'">'
                                    .__($bt::mine($me, $row->from_id) ? 'branchx.say_no' : 'branchx.cancel_ask').'</button>';
                            }

                            return $html;
                        }

                        return '<span class="label bg-green">'.__('branchx.st_received').'</span>';
                    }
                    $row->status = $row->status == 'final' ? 'completed' : $row->status;
                    $status = $statuses[$row->status];
                    $status_color = ! empty($this->status_colors[$row->status]) ? $this->status_colors[$row->status] : 'bg-gray';
                    $status = $row->status != 'completed' ? '<a href="#" class="stock_transfer_status" data-status="'.$row->status.'" data-href="'.action([\App\Http\Controllers\StockTransferController::class, 'updateStatus'], [$row->id]).'"><span class="label '.$status_color.'">'.$statuses[$row->status].'</span></a>' : '<span class="label '.$status_color.'">'.$statuses[$row->status].'</span>';

                    return $status;
                })
                ->editColumn('transaction_date', '{{@format_datetime($transaction_date)}}')
                ->rawColumns(['final_total', 'action', 'shipping_charges', 'status'])
                ->setRowAttr([
                    'data-href' => function ($row) {
                        return  action([\App\Http\Controllers\StockTransferController::class, 'show'], [$row->id]);
                    }, ])
                ->make(true);
        }

        return view('stock_transfer.index')->with(compact('statuses'));
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        if (! auth()->user()->can('stock_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        //Check if subscribed or not
        if (! $this->moduleUtil->isSubscribed($business_id)) {
            return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
        }

        $business_locations = BusinessLocation::forDropdown($business_id);

        $statuses = $this->stockTransferStatuses();

        // PosInnova (BranchTransfers): send from my branch to ANY branch of the business; or ask another branch
        // ("?ask=1": from one of the other branches, to mine, waiting for them to send it).
        $all = \App\Utils\BranchTransfers::allBranches($business_id);
        $ask = (bool) request()->input('ask');
        $to_locations = $all;
        $from_locations = $business_locations;
        if ($ask) {
            $mine = $business_locations->toArray();
            $from_locations = array_diff_key($all, auth()->user()->permitted_locations() === 'all' ? [] : $mine);
            $to_locations = $mine;
        }

        return view('stock_transfer.create')
                ->with(compact('business_locations', 'statuses', 'from_locations', 'to_locations', 'ask'));
    }

    private function stockTransferStatuses()
    {
        return [
            'pending' => __('lang_v1.pending'),
            'in_transit' => __('lang_v1.in_transit'),
            'completed' => __('restaurant.completed'),
        ];
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        if (! auth()->user()->can('stock_transfer.create')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
            }

            DB::beginTransaction();

            $input_data = $request->only(['location_id', 'ref_no', 'transaction_date', 'additional_notes', 'shipping_charges', 'final_total']);
            $status = $request->input('status');
            $user_id = $request->session()->get('user.id');

            $input_data['total_before_tax'] = $input_data['final_total'];

            $input_data['type'] = 'sell_transfer';
            $input_data['business_id'] = $business_id;
            $input_data['created_by'] = $user_id;
            $input_data['transaction_date'] = $this->productUtil->uf_date($input_data['transaction_date'], true);
            $input_data['shipping_charges'] = $this->productUtil->num_uf($input_data['shipping_charges']);
            $input_data['payment_status'] = 'paid';
            $input_data['status'] = $status == 'completed' ? 'final' : $status;

            //Update reference count
            $ref_count = $this->productUtil->setAndGetReferenceCount('stock_transfer');
            //Generate reference number
            if (empty($input_data['ref_no'])) {
                $input_data['ref_no'] = $this->productUtil->generateReferenceNumber('stock_transfer', $ref_count);
            }

            $products = $request->input('products');
            $sell_lines = [];
            $purchase_lines = [];

            // PosInnova (safety step 1): two different locations of this business, its products, quantities above 0,
            // and (when the transfer is completed now and stock moves) no more than the sending location holds.
            // "Same location" was checked by the browser only; the rest not at all.
            $to_location = (int) $request->input('transfer_location_id');
            $refused = null;
            // PosInnova (BranchTransfers): asking another branch = a pending transfer from it to my branch
            $asking = (bool) $request->input('ask');
            if ($asking) {
                $status = 'pending';
                $input_data['status'] = 'pending';
                $input_data['sub_status'] = \App\Utils\BranchTransfers::REQUEST;
            }
            $from_location = (int) ($input_data['location_id'] ?? 0);
            if (! $to_location || ! \App\BusinessLocation::where('business_id', $business_id)->where('id', $to_location)->exists()
                || ! $from_location || ! \App\BusinessLocation::where('business_id', $business_id)->where('id', $from_location)->exists()) {
                $refused = __('lang_v1.purchase_location_invalid');
            } elseif ($to_location === $from_location) {
                $refused = __('lang_v1.transfer_same_location');
            } elseif ($asking ? ! \App\Utils\BranchTransfers::mine(auth()->user(), $to_location) : ! \App\Utils\BranchTransfers::mine(auth()->user(), $from_location)) {
                // a branch sends only from itself, and asks only for itself
                $refused = __($asking ? 'branchx.not_your_to' : 'branchx.not_your_from');
            } elseif ($status == 'completed' && ! \App\Utils\BranchTransfers::mine(auth()->user(), $to_location)) {
                // the receiving branch says what arrived: the sender marks it "In transit"
                $refused = __('branchx.receiver_confirms', ['to' => (string) \App\BusinessLocation::where('id', $to_location)->value('name')]);
            } elseif (! $asking) {
                $refused = \App\Utils\EntryChecks::stockOutRefusal($products, $business_id, $input_data['location_id'] ?? null, $this->productUtil, 'unit_price', in_array($status, ['completed', 'in_transit'], true));
            }
            if ($refused) {
                DB::rollBack();

                return redirect()->back()->with('status', ['success' => 0, 'msg' => $refused]);
            }

            if (! empty($products)) {
                foreach ($products as $product) {
                    $sell_line_arr = [
                        'product_id' => $product['product_id'],
                        'variation_id' => $product['variation_id'],
                        'quantity' => $this->productUtil->num_uf($product['quantity']),
                        'item_tax' => 0,
                        'line_total_tax' => 0,
                        'tax_id' => null, ];

                    if (! empty($product['product_unit_id'])) {
                        $sell_line_arr['product_unit_id'] = $product['product_unit_id'];
                    }
                    if (! empty($product['sub_unit_id'])) {
                        $sell_line_arr['sub_unit_id'] = $product['sub_unit_id'];
                    }

                    $purchase_line_arr = $sell_line_arr;

                    if (! empty($product['base_unit_multiplier'])) {
                        $sell_line_arr['base_unit_multiplier'] = $product['base_unit_multiplier'];
                    }

                    $sell_line_arr['unit_price'] = $this->productUtil->num_uf($product['unit_price']);
                    $sell_line_arr['unit_price_inc_tax'] = $sell_line_arr['unit_price'];

                    $purchase_line_arr['purchase_price'] = $sell_line_arr['unit_price'];
                    $purchase_line_arr['purchase_price_inc_tax'] = $sell_line_arr['unit_price'];

                    if (! empty($product['lot_no_line_id'])) {
                        //Add lot_no_line_id to sell line
                        $sell_line_arr['lot_no_line_id'] = $product['lot_no_line_id'];

                        //Copy lot number and expiry date to purchase line
                        $lot_details = PurchaseLine::whereHas('transaction', fn ($q) => $q->where('business_id', request()->session()->get('user.business_id')))->find($product['lot_no_line_id']); // PosInnova: a lot of this business only
                        $purchase_line_arr['lot_number'] = $lot_details->lot_number;
                        $purchase_line_arr['mfg_date'] = $lot_details->mfg_date;
                        $purchase_line_arr['exp_date'] = $lot_details->exp_date;
                    }

                    if (! empty($product['base_unit_multiplier'])) {
                        $purchase_line_arr['quantity'] = $purchase_line_arr['quantity'] * $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price'] = $purchase_line_arr['purchase_price'] / $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price_inc_tax'] = $purchase_line_arr['purchase_price_inc_tax'] / $product['base_unit_multiplier'];
                    }

                    if (isset($purchase_line_arr['sub_unit_id']) && $purchase_line_arr['sub_unit_id'] == $purchase_line_arr['product_unit_id']) {
                        unset($purchase_line_arr['sub_unit_id']);
                    }
                    unset($purchase_line_arr['product_unit_id']);

                    $sell_lines[] = $sell_line_arr;
                    $purchase_lines[] = $purchase_line_arr;
                }
            }

            //Create Sell Transfer transaction
            $sell_transfer = Transaction::create($input_data);

            //Create Purchase Transfer at transfer location
            $input_data['type'] = 'purchase_transfer';
            $input_data['location_id'] = $request->input('transfer_location_id');
            $input_data['transfer_parent_id'] = $sell_transfer->id;
            $input_data['status'] = $status == 'completed' ? 'received' : $status;

            $purchase_transfer = Transaction::create($input_data);

            //Sell Product from first location
            if (! empty($sell_lines)) {
                // PosInnova bug-fix: $input_data['location_id'] was mutated to the
                // destination above; the sell_lines must carry the SOURCE location
                // so mapPurchaseSell consumes source purchase_lines, not the just-
                // created purchase_transfer lines at the destination.
                $this->transactionUtil->createOrUpdateSellLines($sell_transfer, $sell_lines, $sell_transfer->location_id, false, null, [], false);
            }

            //Purchase product in second location
            if (! empty($purchase_lines)) {
                $purchase_transfer->purchase_lines()->createMany($purchase_lines);
            }

            //Decrease product stock from sell location
            //And increase product stock at purchase location
            if ($status == 'completed') {
                foreach ($products as $product) {
                    if ($product['enable_stock']) {
                        $decrease_qty = $this->productUtil
                                    ->num_uf($product['quantity']);
                        if (! empty($product['base_unit_multiplier'])) {
                            $decrease_qty = $decrease_qty * $product['base_unit_multiplier'];
                        }

                        $this->productUtil->decreaseProductQuantity(
                            $product['product_id'],
                            $product['variation_id'],
                            $sell_transfer->location_id,
                            $decrease_qty
                        );

                        $this->productUtil->updateProductQuantity(
                            $purchase_transfer->location_id,
                            $product['product_id'],
                            $product['variation_id'],
                            $decrease_qty,
                            0,
                            null,
                            false
                        );
                    }
                }

                //Adjust stock over selling if found
                $this->productUtil->adjustStockOverSelling($purchase_transfer);
                \App\Utils\BranchTransfers::sellHere($purchase_transfer); // PosInnova: sold where it arrived

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $sell_transfer->location_id,
                ];
                $this->transactionUtil->mapPurchaseSell($business, $sell_transfer->sell_lines, 'purchase');
            } elseif ($status == 'in_transit') {
                // PosInnova (BranchTransfers): on the truck = out of the sender's stock now, into the receiver's when it confirms
                \App\Utils\BranchTransfers::dispatch($sell_transfer->fresh(), $purchase_transfer, $this->productUtil, $this->transactionUtil,
                    ['id' => $business_id, 'accounting_method' => $request->session()->get('business.accounting_method')]);
            }

            $this->transactionUtil->activityLog($sell_transfer, 'added');

            event( new StockTransferCreatedOrModified($sell_transfer, 'added'));

            $output = ['success' => 1,
                'msg' => __('lang_v1.stock_transfer_added_successfully'),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        return redirect('stock-transfers')->with('status', $output);
    }

    /**
     * Display the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('stock_transfer.view') && ! auth()->user()->can('stock_transfer.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $sell_transfer = Transaction::where('business_id', $business_id)
                            ->where('id', $id)
                            ->where('type', 'sell_transfer')
                            ->with(
                                'contact',
                                'sell_lines',
                                'sell_lines.product',
                                'sell_lines.variations',
                                'sell_lines.variations.product_variation',
                                'sell_lines.lot_details',
                                'sell_lines.sub_unit',
                                'location',
                                'sell_lines.product.unit'
                            )
                            ->first();

        foreach ($sell_transfer->sell_lines as $key => $value) {
            if (! empty($value->sub_unit_id)) {
                $formated_sell_line = $this->transactionUtil->recalculateSellLineTotals($business_id, $value);

                $sell_transfer->sell_lines[$key] = $formated_sell_line;
            }
        }

        $purchase_transfer = Transaction::where('business_id', $business_id)
                    ->where('transfer_parent_id', $sell_transfer->id)
                    ->where('type', 'purchase_transfer')
                    ->first();

        $location_details = ['sell' => $sell_transfer->location, 'purchase' => $purchase_transfer->location];

        $lot_n_exp_enabled = false;
        if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
            $lot_n_exp_enabled = true;
        }

        $statuses = $this->stockTransferStatuses();

        $statuses['final'] = __('restaurant.completed');
        // PosInnova (BranchTransfers): say where it is (asked / on the road / received) and keep the receiver's note
        $pi_state = \App\Utils\BranchTransfers::state($sell_transfer, $purchase_transfer);
        $statuses[$sell_transfer->status] = ['requested' => __('branchx.st_asked', ['to' => optional($purchase_transfer->location)->name]),
            'on_road' => __('branchx.st_on_road'), 'received' => __('branchx.st_received')][$pi_state] ?? ($statuses[$sell_transfer->status] ?? '');
        if ($pi_state === 'received' && $purchase_transfer->additional_notes !== $sell_transfer->additional_notes) {
            $sell_transfer->additional_notes = $purchase_transfer->additional_notes;
        }

        $activities = Activity::forSubject($sell_transfer)
           ->with(['causer', 'subject'])
           ->latest()
           ->get();

        return view('stock_transfer.show')
                ->with(compact('sell_transfer', 'location_details', 'lot_n_exp_enabled', 'statuses', 'activities'));
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function destroy($id)
    {
        // PosInnova (BranchTransfers): a request between branches can be said no to (or cancelled) by the people
        // who handle transfers, without the right to delete transfers in general
        $pi_request = ! auth()->user()->can('stock_transfer.delete') && auth()->user()->can('stock_transfer.update')
            && Transaction::where('id', $id)->where('business_id', request()->session()->get('user.business_id'))->where('type', 'sell_transfer')
                ->where('status', 'pending')->where('sub_status', \App\Utils\BranchTransfers::REQUEST)->exists();
        if (! auth()->user()->can('stock_transfer.delete') && ! $pi_request) {
            abort(403, 'Unauthorized action.');
        }
        try {
            if (request()->ajax()) {
                $edit_days = request()->session()->get('business.transaction_edit_days');
                if (! $this->transactionUtil->canBeEdited($id, $edit_days)) {
                    return ['success' => 0,
                        'msg' => __('messages.transaction_edit_not_allowed', ['days' => $edit_days]), ];
                }

                //Get sell transfer transaction
                // PosInnova: only a transfer of this business (any business's could be deleted)
                $sell_transfer = Transaction::where('id', $id)
                                    ->where('business_id', request()->session()->get('user.business_id'))
                                    ->where('type', 'sell_transfer')
                                    ->with(['sell_lines'])
                                    ->firstOrFail();

                //Get purchase transfer transaction
                $purchase_transfer = Transaction::where('transfer_parent_id', $sell_transfer->id)
                                    ->where('type', 'purchase_transfer')
                                    ->with(['purchase_lines'])
                                    ->first();

                // PosInnova (BranchTransfers): one of the two branches only (the asking branch cancels, the asked one says no)
                if (! \App\Utils\BranchTransfers::mine(auth()->user(), $sell_transfer->location_id) && ! \App\Utils\BranchTransfers::mine(auth()->user(), $purchase_transfer->location_id)) {
                    return ['success' => 0, 'msg' => __('branchx.not_your_transfer')];
                }
                // on the road: the goods left the sender but never reached the receiver; deleting puts them back at the sender only
                $on_road = \App\Utils\BranchTransfers::onTheRoad($sell_transfer, $purchase_transfer);

                //Check if any transfer stock is deleted and delete purchase lines
                $purchase_lines = $purchase_transfer->purchase_lines;
                foreach ($purchase_lines as $purchase_line) {
                    if ($purchase_line->quantity_sold > 0) {
                        return ['success' => 0,
                            'msg' => __('lang_v1.stock_transfer_cannot_be_deleted'),
                        ];
                    }
                }

                event( new StockTransferCreatedOrModified($sell_transfer, 'deleted'));

                DB::beginTransaction();
                //Get purchase lines from transaction_sell_lines_purchase_lines and decrease quantity_sold
                $sell_lines = $sell_transfer->sell_lines;
                $deleted_sell_purchase_ids = [];
                $products = []; //variation_id as array

                foreach ($sell_lines as $sell_line) {
                    $purchase_sell_line = TransactionSellLinesPurchaseLines::where('sell_line_id', $sell_line->id)->first();

                    if (! empty($purchase_sell_line)) {
                        //Decrease quntity sold from purchase line
                        PurchaseLine::where('id', $purchase_sell_line->purchase_line_id)
                                ->decrement('quantity_sold', $sell_line->quantity);

                        $deleted_sell_purchase_ids[] = $purchase_sell_line->id;

                        //variation details
                        if (isset($products[$sell_line->variation_id])) {
                            $products[$sell_line->variation_id]['quantity'] += $sell_line->quantity;
                            $products[$sell_line->variation_id]['product_id'] = $sell_line->product_id;
                        } else {
                            $products[$sell_line->variation_id]['quantity'] = $sell_line->quantity;
                            $products[$sell_line->variation_id]['product_id'] = $sell_line->product_id;
                        }
                    }
                }

                //Update quantity available in both location
                if (! empty($products)) {
                    foreach ($products as $key => $value) {
                        //Decrease from location 2 (PosInnova: not when it never arrived there)
                        if (! $on_road) {
                            $this->productUtil->decreaseProductQuantity(
                                $products[$key]['product_id'],
                                $key,
                                $purchase_transfer->location_id,
                                $products[$key]['quantity']
                            );
                        }

                        //Increase in location 1
                        $this->productUtil->updateProductQuantity(
                            $sell_transfer->location_id,
                            $products[$key]['product_id'],
                            $key,
                            $products[$key]['quantity']
                        );
                    }
                }

                //Delete sale line purchase line
                if (! empty($deleted_sell_purchase_ids)) {
                    TransactionSellLinesPurchaseLines::whereIn('id', $deleted_sell_purchase_ids)
                        ->delete();
                }

                // PosInnova: a deleted transfer leaves a trace
                $this->transactionUtil->activityLog($sell_transfer, 'stock_transfer_deleted', null, ['id' => $sell_transfer->id, 'ref_no' => $sell_transfer->ref_no,
                    'final_total' => (float) $sell_transfer->final_total, 'location_id' => $sell_transfer->location_id,
                    'to' => optional(\App\BusinessLocation::find($purchase_transfer->location_id))->name, ], false);

                //Delete both transactions
                $sell_transfer->delete();
                $purchase_transfer->delete();
                event( new StockTransferCreatedOrModified($sell_transfer, 'deleted'));
                $output = ['success' => 1,
                    'msg' => __('lang_v1.stock_transfer_delete_success'),
                ];
                DB::commit();
            }
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Checks if ref_number and supplier combination already exists.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function printInvoice($id)
    {
        try {
            $business_id = request()->session()->get('user.business_id');

            $sell_transfer = Transaction::where('business_id', $business_id)
                                ->where('id', $id)
                                ->where('type', 'sell_transfer')
                                ->with(
                                    'contact',
                                    'sell_lines',
                                    'sell_lines.product',
                                    'sell_lines.variations',
                                    'sell_lines.variations.product_variation',
                                    'sell_lines.lot_details',
                                    'location',
                                    'sell_lines.product.unit'
                                )
                                ->first();

            $purchase_transfer = Transaction::where('business_id', $business_id)
                        ->where('transfer_parent_id', $sell_transfer->id)
                        ->where('type', 'purchase_transfer')
                        ->first();

            $location_details = ['sell' => $sell_transfer->location, 'purchase' => $purchase_transfer->location];

            $lot_n_exp_enabled = false;
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $lot_n_exp_enabled = true;
            }

            $output = ['success' => 1, 'receipt' => [], 'print_title' => $sell_transfer->ref_no];
            $output['receipt']['html_content'] = view('stock_transfer.print', compact('sell_transfer', 'location_details', 'lot_n_exp_enabled'))->render();
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return $output;
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function edit($id)
    {
        $business_id = request()->session()->get('user.business_id');

        $business_locations = BusinessLocation::forDropdown($business_id);

        $statuses = $this->stockTransferStatuses();

        $sell_transfer = Transaction::where('business_id', $business_id)
                ->where('type', 'sell_transfer')
                ->where('status', '!=', 'final')
                ->with(['sell_lines'])
                ->findOrFail($id);

        $purchase_transfer = Transaction::where('business_id',
                $business_id)
                ->where('transfer_parent_id', $id)
                ->where('status', '!=', 'received')
                ->where('type', 'purchase_transfer')
                ->first();

        // PosInnova (BranchTransfers): the sending branch prepares and sends it (also what another branch asked for);
        // both branches are shown by name even when this person works at only one of them
        if (! \App\Utils\BranchTransfers::mine(auth()->user(), $sell_transfer->location_id)) {
            return redirect('stock-transfers')->with('status', ['success' => 0, 'msg' => __('branchx.sender_sends', ['from' => (string) \App\BusinessLocation::where('id', $sell_transfer->location_id)->value('name')])]);
        }
        $business_locations = \App\Utils\BranchTransfers::allBranches($business_id);
        $asked = \App\Utils\BranchTransfers::isRequest($sell_transfer);

        $products = [];
        foreach ($sell_transfer->sell_lines as $sell_line) {
            $product = $this->productUtil->getDetailsFromVariation(
                $sell_line->variation_id,
                $business_id,
                $sell_transfer->location_id,
                true,
                // Allow zero stock here so an existing transfer can still be edited/viewed
                // even if the current location stock has since reached 0.
                true
            );
            $product->formatted_qty_available = $this->productUtil->num_f($product->qty_available);
            $product->sub_unit_id = $sell_line->sub_unit_id;
            $product->quantity_ordered = $sell_line->quantity;
            $product->transaction_sell_lines_id = $sell_line->id;
            $product->lot_no_line_id = $sell_line->lot_no_line_id;

            $product->unit_details = $this->productUtil->getSubUnits($business_id, $product->unit_id);

            //Get lot number dropdown if enabled
            $lot_numbers = [];
            if (request()->session()->get('business.enable_lot_number') == 1 || request()->session()->get('business.enable_product_expiry') == 1) {
                $lot_number_obj = $this->transactionUtil->getLotNumbersFromVariation($sell_line->variation_id, $business_id, $sell_transfer->location_id, true);
                foreach ($lot_number_obj as $lot_number) {
                    $lot_number->qty_formated = $this->productUtil->num_f($lot_number->qty_available);
                    $lot_numbers[] = $lot_number;
                }
            }
            $product->lot_numbers = $lot_numbers;

            $products[] = $product;
        }

        return view('stock_transfer.edit')
                ->with(compact('sell_transfer', 'purchase_transfer', 'business_locations', 'statuses', 'products', 'asked'));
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
        if (! auth()->user()->can('purchase.create')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = $request->session()->get('user.business_id');

            //Check if subscribed or not
            if (! $this->moduleUtil->isSubscribed($business_id)) {
                return $this->moduleUtil->expiredResponse(action([\App\Http\Controllers\StockTransferController::class, 'index']));
            }

            $business_id = request()->session()->get('user.business_id');

            // PosInnova: begun here so the rollBack of the catch below always undoes this edit's own transaction
            DB::beginTransaction();

            // PosInnova (safety step 1): a completed transfer cannot be edited (the screen hid it; a direct post
            // moved its stock a second time).
            $sell_transfer = Transaction::where('business_id', $business_id)
                    ->where('type', 'sell_transfer')
                    ->where('status', '!=', 'final')
                    ->findOrFail($id);

            $sell_transfer_before = $sell_transfer->replicate();

            $purchase_transfer = Transaction::where('business_id',
                    $business_id)
                    ->where('transfer_parent_id', $id)
                    ->where('type', 'purchase_transfer')
                    ->with(['purchase_lines'])
                    ->first();

            $status = $request->input('status');

            // PosInnova (BranchTransfers): the sender edits and sends; only the receiver marks it arrived
            if (! \App\Utils\BranchTransfers::mine(auth()->user(), $sell_transfer->location_id)) {
                throw new \App\Exceptions\RefusedEntry(__('branchx.sender_sends', ['from' => (string) \App\BusinessLocation::where('id', $sell_transfer->location_id)->value('name')]));
            }
            if ($status == 'completed' && ! \App\Utils\BranchTransfers::mine(auth()->user(), $purchase_transfer->location_id)) {
                throw new \App\Exceptions\RefusedEntry(__('branchx.receiver_confirms', ['to' => (string) \App\BusinessLocation::where('id', $purchase_transfer->location_id)->value('name')]));
            }
            $dispatch_now = $status == 'in_transit' && $sell_transfer->status == 'pending';

            $input_data = $request->only(['transaction_date', 'additional_notes', 'shipping_charges', 'final_total']);
            $status = $request->input('status');

            $input_data['total_before_tax'] = $input_data['final_total'];

            $input_data['transaction_date'] = $this->productUtil->uf_date($input_data['transaction_date'], true);
            $input_data['shipping_charges'] = $this->productUtil->num_uf($input_data['shipping_charges']);
            $input_data['status'] = $status == 'completed' ? 'final' : $status;

            $products = $request->input('products');
            $sell_lines = [];
            $purchase_lines = [];
            $edited_purchase_lines = [];

            // PosInnova (safety step 1): its products, quantities above 0, and when completed now, no more than the
            // sending location holds (nothing moved before: only a transfer not completed can be edited).
            if ($refused = \App\Utils\EntryChecks::stockOutRefusal($products, $business_id, $sell_transfer->location_id, $this->productUtil, 'unit_price', $status == 'completed' || $dispatch_now)) {
                throw new \App\Exceptions\RefusedEntry($refused);
            }

            if (! empty($products)) {
                foreach ($products as $product) {
                    $sell_line_arr = [
                        'product_id' => $product['product_id'],
                        'variation_id' => $product['variation_id'],
                        'quantity' => $this->productUtil->num_uf($product['quantity']),
                        'item_tax' => 0,
                        'line_total_tax' => 0,
                        'tax_id' => null, ];

                    if (! empty($product['product_unit_id'])) {
                        $sell_line_arr['product_unit_id'] = $product['product_unit_id'];
                    }
                    if (! empty($product['sub_unit_id'])) {
                        $sell_line_arr['sub_unit_id'] = $product['sub_unit_id'];
                    }

                    $purchase_line_arr = $sell_line_arr;

                    if (! empty($product['base_unit_multiplier'])) {
                        $sell_line_arr['base_unit_multiplier'] = $product['base_unit_multiplier'];
                    }

                    $sell_line_arr['unit_price'] = $this->productUtil->num_uf($product['unit_price']);
                    $sell_line_arr['unit_price_inc_tax'] = $sell_line_arr['unit_price'];

                    $purchase_line_arr['purchase_price'] = $sell_line_arr['unit_price'];
                    $purchase_line_arr['purchase_price_inc_tax'] = $sell_line_arr['unit_price'];
                    if (isset($product['transaction_sell_lines_id'])) {
                        $sell_line_arr['transaction_sell_lines_id'] = $product['transaction_sell_lines_id'];
                    }

                    if (! empty($product['lot_no_line_id'])) {
                        //Add lot_no_line_id to sell line
                        $sell_line_arr['lot_no_line_id'] = $product['lot_no_line_id'];

                        //Copy lot number and expiry date to purchase line
                        $lot_details = PurchaseLine::whereHas('transaction', fn ($q) => $q->where('business_id', request()->session()->get('user.business_id')))->find($product['lot_no_line_id']); // PosInnova: a lot of this business only
                        $purchase_line_arr['lot_number'] = $lot_details->lot_number;
                        $purchase_line_arr['mfg_date'] = $lot_details->mfg_date;
                        $purchase_line_arr['exp_date'] = $lot_details->exp_date;
                    }

                    if (! empty($product['base_unit_multiplier'])) {
                        $purchase_line_arr['quantity'] = $purchase_line_arr['quantity'] * $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price'] = $purchase_line_arr['purchase_price'] / $product['base_unit_multiplier'];
                        $purchase_line_arr['purchase_price_inc_tax'] = $purchase_line_arr['purchase_price_inc_tax'] / $product['base_unit_multiplier'];
                    }

                    if (isset($purchase_line_arr['sub_unit_id']) && $purchase_line_arr['sub_unit_id'] == $purchase_line_arr['product_unit_id']) {
                        unset($purchase_line_arr['sub_unit_id']);
                    }
                    unset($purchase_line_arr['product_unit_id']);

                    $sell_lines[] = $sell_line_arr;

                    $purchase_line = [];
                    //check if purchase_line for the variation exists else create new
                    foreach ($purchase_transfer->purchase_lines as $pl) {
                        if ($pl->variation_id == $purchase_line_arr['variation_id']) {
                            $pl->update($purchase_line_arr);
                            $edited_purchase_lines[] = $pl->id;
                            $purchase_line = $pl;
                            break;
                        }
                    }
                    if (empty($purchase_line)) {
                        $purchase_line = new PurchaseLine($purchase_line_arr);
                    }

                    $purchase_lines[] = $purchase_line;
                }
            }

            //Create Sell Transfer transaction
            $sell_transfer->update($input_data);
            $sell_transfer->save();

            event( new StockTransferCreatedOrModified($sell_transfer, 'updated'));

            //Create Purchase Transfer at transfer location
            $input_data['status'] = $status == 'completed' ? 'received' : $status;

            $purchase_transfer->update($input_data);
            $purchase_transfer->save();

            //Sell Product from first location
            if (! empty($sell_lines)) {
                $this->transactionUtil->createOrUpdateSellLines($sell_transfer, $sell_lines, $sell_transfer->location_id, false, 'draft', [], false);
            }

            //Purchase product in second location
            if (! empty($purchase_lines)) {
                if (! empty($edited_purchase_lines)) {
                    PurchaseLine::where('transaction_id', $purchase_transfer->id)
                    ->whereNotIn('id', $edited_purchase_lines)
                    ->delete();
                }
                $purchase_transfer->purchase_lines()->saveMany($purchase_lines);
            }

            //Decrease product stock from sell location
            //And increase product stock at purchase location
            if ($status == 'completed') {
                foreach ($products as $product) {
                    if ($product['enable_stock']) {
                        $decrease_qty = $this->productUtil
                                    ->num_uf($product['quantity']);
                        if (! empty($product['base_unit_multiplier'])) {
                            $decrease_qty = $decrease_qty * $product['base_unit_multiplier'];
                        }

                        $this->productUtil->decreaseProductQuantity(
                            $product['product_id'],
                            $product['variation_id'],
                            $sell_transfer->location_id,
                            $decrease_qty
                        );

                        $this->productUtil->updateProductQuantity(
                            $purchase_transfer->location_id,
                            $product['product_id'],
                            $product['variation_id'],
                            $decrease_qty,
                            0,
                            null,
                            false
                        );
                    }
                }

                //Adjust stock over selling if found
                $this->productUtil->adjustStockOverSelling($purchase_transfer);
                \App\Utils\BranchTransfers::sellHere($purchase_transfer); // PosInnova: sold where it arrived

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $sell_transfer->location_id,
                ];
                $this->transactionUtil->mapPurchaseSell($business, $sell_transfer->sell_lines, 'purchase');
            } elseif ($dispatch_now) {
                // PosInnova (BranchTransfers): sent now: out of the sender's stock, waiting for the receiver
                \App\Utils\BranchTransfers::dispatch($sell_transfer->fresh(), $purchase_transfer->fresh(), $this->productUtil, $this->transactionUtil,
                    ['id' => $business_id, 'accounting_method' => $request->session()->get('business.accounting_method')]);
            }

            $this->transactionUtil->activityLog($sell_transfer, 'edited', $sell_transfer_before);

            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_succesfully'),
            ];

            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => $e->getMessage(),
            ];
        }

        return redirect('stock-transfers')->with('status', $output);
    }

    /**
     * Update the specified resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  int  $id
     * @return \Illuminate\Http\Response
     */
    public function updateStatus(Request $request, $id)
    {
        if (! auth()->user()->can('stock_transfer.update')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            $business_id = request()->session()->get('user.business_id');

            $sell_transfer = Transaction::where('business_id', $business_id)
                    ->where('type', 'sell_transfer')
                    ->with(['sell_lines', 'sell_lines.product'])
                    ->findOrFail($id);

            $purchase_transfer = Transaction::where('business_id',
                    $business_id)
                    ->where('transfer_parent_id', $id)
                    ->where('type', 'purchase_transfer')
                    ->with(['purchase_lines'])
                    ->first();

            $status = $request->input('status');
            $bt = \App\Utils\BranchTransfers::class;
            $me = auth()->user();

            // PosInnova (BranchTransfers): goods on the road: only the receiving branch confirms they arrived
            if ($bt::onTheRoad($sell_transfer, $purchase_transfer)) {
                if ($status !== 'completed') {
                    return ['success' => 0, 'msg' => __('branchx.on_road_no_change')];
                }
                if (! $bt::mine($me, $purchase_transfer->location_id)) {
                    return ['success' => 0, 'msg' => __('branchx.receiver_confirms', ['to' => (string) optional($purchase_transfer->location)->name])];
                }
                DB::beginTransaction();
                $bt::receive($sell_transfer, $purchase_transfer, $this->productUtil, mb_substr((string) $request->input('note'), 0, 500), $me);
                $this->transactionUtil->activityLog($sell_transfer, 'stock_transfer_received', null, ['ref_no' => $sell_transfer->ref_no, 'note' => (string) $request->input('note')], false);
                DB::commit();

                return ['success' => 1, 'msg' => __('branchx.received_ok')];
            }

            // PosInnova (safety step 1): a completed transfer stays completed. The stored status is 'final', so the
            // old test (!= 'completed') let a second "completed" move the stock again.
            if ($sell_transfer->status == 'final' || ! in_array($status, ['pending', 'in_transit', 'completed'], true)) {
                return ['success' => 0, 'msg' => __('lang_v1.transfer_already_completed')];
            }
            $from_mine = $bt::mine($me, $sell_transfer->location_id);
            $to_mine = $bt::mine($me, $purchase_transfer->location_id);
            $to_name = (string) \App\BusinessLocation::where('id', $purchase_transfer->location_id)->value('name');
            $from_name = (string) \App\BusinessLocation::where('id', $sell_transfer->location_id)->value('name');
            if ($sell_transfer->status === 'in_transit') {
                // an older transfer marked in transit before stock left at dispatch: nothing moved yet; the receiver completes it
                if ($status === 'completed' && ! $to_mine) {
                    return ['success' => 0, 'msg' => __('branchx.receiver_confirms', ['to' => $to_name])];
                }
                if ($status !== 'completed' && ! $from_mine) {
                    return ['success' => 0, 'msg' => __('branchx.sender_sends', ['from' => $from_name])];
                }
            } elseif ($status === 'completed' && ! ($from_mine && $to_mine)) {
                // pending / asked: the sender sends it first ("In transit"), then the receiver confirms
                return ['success' => 0, 'msg' => $from_mine ? __('branchx.receiver_confirms', ['to' => $to_name]) : __('branchx.sender_sends', ['from' => $from_name])];
            } elseif (! $from_mine) {
                return ['success' => 0, 'msg' => __('branchx.sender_sends', ['from' => $from_name])];
            }
            if ($status === 'in_transit' && $sell_transfer->status === 'pending') {
                $wanted = [];
                foreach ($sell_transfer->sell_lines as $sell_line) {
                    $wanted[$sell_line->variation_id] = ($wanted[$sell_line->variation_id] ?? 0) + (float) $sell_line->quantity;
                }
                if ($refused = \App\Utils\EntryChecks::stockShortfall($wanted, $business_id, $sell_transfer->location_id, $this->productUtil)) {
                    return ['success' => 0, 'msg' => $refused];
                }
                DB::beginTransaction();
                $bt::dispatch($sell_transfer, $purchase_transfer, $this->productUtil, $this->transactionUtil,
                    ['id' => $business_id, 'accounting_method' => $request->session()->get('business.accounting_method')]);
                $this->transactionUtil->activityLog($sell_transfer, 'stock_transfer_sent', null, ['ref_no' => $sell_transfer->ref_no], false);
                DB::commit();

                return ['success' => 1, 'msg' => __('branchx.sent_ok', ['to' => $to_name])];
            }
            if ($status == 'completed') {
                $wanted = [];
                foreach ($sell_transfer->sell_lines as $sell_line) {
                    $wanted[$sell_line->variation_id] = ($wanted[$sell_line->variation_id] ?? 0) + (float) $sell_line->quantity;
                }
                if ($refused = \App\Utils\EntryChecks::stockShortfall($wanted, $business_id, $sell_transfer->location_id, $this->productUtil)) {
                    return ['success' => 0, 'msg' => $refused];
                }
            }

            DB::beginTransaction();
            if ($status == 'completed' && $sell_transfer->status != 'final') {
                foreach ($sell_transfer->sell_lines as $sell_line) {
                    if ($sell_line->product->enable_stock) {
                        $this->productUtil->decreaseProductQuantity(
                            $sell_line->product_id,
                            $sell_line->variation_id,
                            $sell_transfer->location_id,
                            $sell_line->quantity
                        );

                        $this->productUtil->updateProductQuantity(
                            $purchase_transfer->location_id,
                            $sell_line->product_id,
                            $sell_line->variation_id,
                            $sell_line->quantity,
                            0,
                            null,
                            false
                        );
                    }
                }

                //Adjust stock over selling if found
                $this->productUtil->adjustStockOverSelling($purchase_transfer);
                \App\Utils\BranchTransfers::sellHere($purchase_transfer); // PosInnova: sold where it arrived

                //Map sell lines with purchase lines
                $business = ['id' => $business_id,
                    'accounting_method' => $request->session()->get('business.accounting_method'),
                    'location_id' => $sell_transfer->location_id,
                ];
                $this->transactionUtil->mapPurchaseSell($business, $sell_transfer->sell_lines, 'purchase');
            }
            $purchase_transfer->status = $status == 'completed' ? 'received' : $status;
            $purchase_transfer->save();
            $sell_transfer->status = $status == 'completed' ? 'final' : $status;
            $sell_transfer->save();

            DB::commit();

            $output = ['success' => 1,
                'msg' => __('lang_v1.updated_succesfully'),
            ];
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            $output = ['success' => 0,
                'msg' => 'File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage(),
            ];
        }

        return $output;
    }
}
