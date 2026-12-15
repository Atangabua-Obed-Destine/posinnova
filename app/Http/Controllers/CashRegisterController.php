<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\CashRegister;
use App\Utils\CashRegisterUtil;
use App\Utils\ModuleUtil;
use Illuminate\Http\Request;

class CashRegisterController extends Controller
{
    /**
     * All Utils instance.
     */
    protected $cashRegisterUtil;

    protected $moduleUtil;

    /**
     * Constructor
     *
     * @param  CashRegisterUtil  $cashRegisterUtil
     * @return void
     */
    public function __construct(CashRegisterUtil $cashRegisterUtil, ModuleUtil $moduleUtil)
    {
        $this->cashRegisterUtil = $cashRegisterUtil;
        $this->moduleUtil = $moduleUtil;
    }

    /**
     * Display a listing of the resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function index()
    {
        return view('cash_register.index');
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        //like:repair
        $sub_type = request()->get('sub_type');
        //PosInnova: opened from Patient accounts -> go back there afterwards
        if (request()->get('return_to') == 'accounts') {
            request()->session()->put('register_return_to', 'accounts');
        }

        //Check if there is a open register, if yes then redirect to POS screen.
        if ($this->cashRegisterUtil->countOpenedRegister() != 0) {
            return $this->afterOpenRedirect($sub_type);
        }
        $business_id = request()->session()->get('user.business_id');
        $business_locations = BusinessLocation::forDropdown($business_id);

        // PosInnova hospital shifts: when enabled the opening float is auto-zero
        // and the screen turns into a one-click "Start <shift> Shift".
        $shift_enabled = $this->cashRegisterUtil->isShiftEnabled();
        $shift_settings = $this->cashRegisterUtil->getShiftSettings();
        $current_shift = $shift_enabled ? $this->cashRegisterUtil->shiftFor() : null;
        $current_shift_label = $this->cashRegisterUtil->shiftLabel($current_shift);

        return view('cash_register.create')->with(compact(
            'business_locations', 'sub_type',
            'shift_enabled', 'shift_settings', 'current_shift', 'current_shift_label'
        ));
    }

    /**
     * PosInnova: where to go once the register is open. The POS for those who sell;
     * a clinic cashier without POS access goes to the patient accounts instead of
     * landing on an "Unauthorized" page right after starting the shift.
     */
    private function afterOpenRedirect($sub_type)
    {
        $user = auth()->user();
        $business_id = request()->session()->get('user.business_id');
        $return_to = request()->session()->pull('register_return_to');
        // PosInnova: back to the prescription / ward order that sent the user here
        $return_url = request()->session()->pull('register_return_url');
        if (! empty($return_url) && str_starts_with($return_url, url('/'))) {
            return redirect($return_url);
        }
        if ($return_to == 'accounts' && in_array('hospital', (array) request()->session()->get('business.enabled_modules', [])) && $user->can('patient.view_bill')) {
            return redirect()->action([\App\Http\Controllers\ClinicAccountController::class, 'index']);
        }
        $can_pos = $user->can('superadmin') || $user->can('sell.create')
            || ($this->moduleUtil->hasThePermissionInSubscription($business_id, 'repair_module') && $user->can('repair.create'));
        if ($can_pos) {
            return redirect()->action([\App\Http\Controllers\SellPosController::class, 'create'], ['sub_type' => $sub_type]);
        }
        $enabled_modules = (array) request()->session()->get('business.enabled_modules', []);
        if (in_array('hospital', $enabled_modules) && $user->can('patient.view_bill')) {
            return redirect()->action([\App\Http\Controllers\ClinicAccountController::class, 'index']);
        }

        return redirect('/home');
    }

    /**
     * Store a newly created resource in storage.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {
        //like:repair
        $sub_type = request()->get('sub_type');
        $shift_welcome = null;

        try {
            // PosInnova hospital shifts: each shift opens with an empty drawer.
            $shift_enabled = $this->cashRegisterUtil->isShiftEnabled();
            $shift = $shift_enabled ? $this->cashRegisterUtil->shiftFor() : null;

            $initial_amount = 0;
            if (! $shift_enabled && ! empty($request->input('amount'))) {
                $initial_amount = $this->cashRegisterUtil->num_uf($request->input('amount'));
            }
            $user_id = $request->session()->get('user.id');
            $business_id = $request->session()->get('user.business_id');

            // PosInnova (safety step 1): an opening amount not below 0, a location of this business the cashier
            // may use, and one open register per person - a second tab or a double click opened two, and the
            // day's sales were split between them. The user row is locked so two clicks at once open one.
            $permitted = auth()->user()->permitted_locations($business_id);
            $location_ok = BusinessLocation::where('business_id', $business_id)->where('id', $request->input('location_id'))->exists()
                && ($permitted == 'all' || in_array((int) $request->input('location_id'), array_map('intval', (array) $permitted), true));
            if ($initial_amount < 0 || ! $location_ok) {
                return redirect()->back()->withInput()->with('status', ['success' => 0,
                    'msg' => $initial_amount < 0 ? __('checks.amount_negative', ['what' => __('cash_register.cash_in_hand')]) : __('lang_v1.purchase_location_invalid')]);
            }
            \DB::beginTransaction();
            \App\User::where('id', $user_id)->lockForUpdate()->first();
            if ($this->cashRegisterUtil->countOpenedRegister() != 0) {
                \DB::commit();

                return $this->afterOpenRedirect($sub_type);
            }

            $register = CashRegister::create([
                'business_id' => $business_id,
                'user_id' => $user_id,
                'status' => 'open',
                'shift' => $shift,
                'location_id' => $request->input('location_id'),
                'created_at' => \Carbon::now()->format('Y-m-d H:i:00'),
            ]);
            if (! empty($initial_amount)) {
                $register->cash_register_transactions()->create([
                    'amount' => $initial_amount,
                    'pay_method' => 'cash',
                    'type' => 'credit',
                    'transaction_type' => 'initial',
                ]);
            }
            \DB::commit();
            \App\Utils\AuditLog::write($register, 'register_opened', __('lang_v1.al_register_opened', [
                'amount' => \App\Utils\AuditLog::money($initial_amount),
                'location' => (string) BusinessLocation::where('id', $register->location_id)->value('name'),
            ]) . ($shift ? ' · ' . $this->cashRegisterUtil->shiftLabel($shift) : ''));

            // PosInnova hospital shifts: welcome the cashier into the shift.
            if ($shift_enabled && ! empty($shift)) {
                $shift_settings = $this->cashRegisterUtil->getShiftSettings();
                $window = $shift === 'morning'
                    ? $shift_settings['morning_start'].'–'.$shift_settings['morning_end']
                    : $shift_settings['night_start'].'–'.$shift_settings['night_end'];
                $shift_welcome = ['success' => 1, 'msg' => __('lang_v1.joined_shift', [
                    'shift' => $this->cashRegisterUtil->shiftLabel($shift),
                    'window' => $window,
                ])];
            }
        } catch (\Exception $e) {
            if (\DB::transactionLevel() > 0) {
                \DB::rollBack();
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
        }

        $redirect = $this->afterOpenRedirect($sub_type);
        if (! empty($shift_welcome)) {
            $redirect->with('status', $shift_welcome);
        }

        return $redirect;
    }

    /**
     * Display the specified resource.
     *
     * @param  \App\CashRegister  $cashRegister
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        if (! auth()->user()->can('view_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $register_details = $this->cashRegisterUtil->getRegisterDetails($id);
        $user_id = $register_details->user_id;
        $open_time = $register_details['open_time'];
        $close_time = ! empty($register_details['closed_at']) ? $register_details['closed_at'] : \Carbon::now()->toDateTimeString();
        $details = $this->cashRegisterUtil->getRegisterTransactionDetails($user_id, $open_time, $close_time);

        $payment_types = $this->cashRegisterUtil->payment_types(null, false, $business_id);

        return view('cash_register.register_details')
                    ->with(compact('register_details', 'details', 'payment_types', 'close_time'));
    }

    /**
     * Shows register details modal.
     *
     * @param  void
     * @return \Illuminate\Http\Response
     */
    public function getRegisterDetails()
    {
        if (! auth()->user()->can('view_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $register_details = $this->cashRegisterUtil->getRegisterDetails();

        $user_id = auth()->user()->id;
        $open_time = $register_details['open_time'];
        $close_time = \Carbon::now()->toDateTimeString();

        $is_types_of_service_enabled = $this->moduleUtil->isModuleEnabled('types_of_service');

        $details = $this->cashRegisterUtil->getRegisterTransactionDetails($user_id, $open_time, $close_time, $is_types_of_service_enabled);

        $payment_types = $this->cashRegisterUtil->payment_types($register_details->location_id, true, $business_id);

        return view('cash_register.register_details')
                ->with(compact('register_details', 'details', 'payment_types', 'close_time'));
    }

    /**
     * Shows close register form.
     *
     * @param  void
     * @return \Illuminate\Http\Response
     */
    public function getCloseRegister($id = null)
    {
        if (! auth()->user()->can('close_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');
        $register_details = $this->cashRegisterUtil->getRegisterDetails($id);

        $user_id = $register_details->user_id;
        $open_time = $register_details['open_time'];
        $close_time = \Carbon::now()->toDateTimeString();

        $is_types_of_service_enabled = $this->moduleUtil->isModuleEnabled('types_of_service');

        $details = $this->cashRegisterUtil->getRegisterTransactionDetails($user_id, $open_time, $close_time, $is_types_of_service_enabled);

        $payment_types = $this->cashRegisterUtil->payment_types($register_details->location_id, true, $business_id);

        $pos_settings = ! empty(request()->session()->get('business.pos_settings')) ? json_decode(request()->session()->get('business.pos_settings'), true) : [];

        return view('cash_register.close_register_modal')
                    ->with(compact('register_details', 'details', 'payment_types', 'pos_settings'));
    }

    /**
     * Closes currently opened register.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return \Illuminate\Http\Response
     */
    public function postCloseRegister(Request $request)
    {
        if (! auth()->user()->can('close_cash_register')) {
            abort(403, 'Unauthorized action.');
        }

        try {
            //Disable in demo
            if (config('app.env') == 'demo') {
                $output = ['success' => 0,
                    'msg' => 'Feature disabled in demo!!',
                ];

                return redirect()->action([\App\Http\Controllers\HomeController::class, 'index'])->with('status', $output);
            }

            $input = $request->only(['closing_amount', 'total_card_slips', 'total_cheques', 'closing_note']);
            // PosInnova: was the cash counted? (the field is not there for a closer who may not see the register)
            $counted_raw = trim((string) $request->input('closing_amount', ''));
            $blind = \App\Utils\CashCount::blindOn($request->session()->get('user.business_id'));
            if ($blind && $counted_raw === '') {
                return redirect()->back()->with('status', ['success' => 0, 'msg' => __('control.count_required')]);
            }
            // PosInnova (safety step 3): a count that does not match is said, with what happened (kept with the count)
            $unusual = \App\Utils\MoneyChecks::register((int) $request->session()->get('user.business_id'), $request);
            if (! \App\Utils\Unusual::cleared($request, $unusual)) {
                return redirect()->back()->with('status', ['success' => 0, 'msg' => __('checks.not_checked')]);
            }
            if ($unusual && trim((string) $request->input('unusual_reason')) !== '') {
                $input['closing_note'] = trim(trim((string) ($input['closing_note'] ?? ''))."\n".trim((string) $request->input('unusual_reason')));
            }
            $input['closing_amount'] = $this->cashRegisterUtil->num_uf($input['closing_amount']);
            // PosInnova: one's own register; another user's only for a supervisor who sees the register report
            // (where that button is). The form says whose register it is, so a cashier could close a colleague's.
            $user_id = (int) $request->input('user_id');
            if ($user_id !== (int) auth()->user()->id && ! auth()->user()->can('register_report.view')) {
                $user_id = (int) auth()->user()->id;
            }
            $input['closed_at'] = \Carbon::now()->format('Y-m-d H:i:s');
            $input['status'] = 'close';
            $input['denominations'] = ! empty(request()->input('denominations')) ? json_encode(request()->input('denominations')) : null;

            $open = CashRegister::where('business_id', $request->session()->get('user.business_id'))
                                ->where('user_id', $user_id)
                                ->where('status', 'open')
                                ->get();
            // the model casts denominations to an array: give it the array, not the JSON (no double encoding)
            $denominations = request()->input('denominations');
            unset($input['denominations']);
            foreach ($open as $register) {
                $register->fill($input);
                $register->denominations = ! empty($denominations) && is_array($denominations) ? $denominations : null;
                $register->forceFill(\App\Utils\CashCount::closing($register->id, $counted_raw === '' ? null : $input['closing_amount'], $blind));
                $register->save();
                \App\Utils\Unusual::record((int) $register->business_id, 'register', 'register #'.$register->id, $unusual, $request->input('unusual_reason'));
                $diff = $register->cash_difference;
                \App\Utils\AuditLog::write($register, 'register_closed', ($diff === null
                    ? __('lang_v1.al_register_not_counted', ['expected' => \App\Utils\AuditLog::money($register->expected_cash)])
                    : __('lang_v1.al_register_counted', ['counted' => \App\Utils\AuditLog::money($register->closing_amount),
                        'expected' => \App\Utils\AuditLog::money($register->expected_cash), 'difference' => \App\Utils\AuditLog::money($diff)])
                        . ($register->count_mode === 'blind' ? ' · ' . __('lang_v1.al_blind') : ''))
                    . ($user_id !== (int) auth()->user()->id ? ' · ' . __('lang_v1.al_register_of', ['name' => (string) optional(\App\User::find($user_id))->user_full_name]) : '')
                    . (trim((string) $register->closing_note) !== '' ? ' · ' . trim((string) $register->closing_note) : ''),
                    ['difference' => $diff === null ? null : (float) $diff, 'level' => $diff !== null && (float) $diff < -0.004 ? 3 : 2]);
            }
            $output = ['success' => 1,
                'msg' => __('cash_register.close_success'),
            ];
        } catch (\Exception $e) {
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());
            $output = ['success' => 0,
                'msg' => __('messages.something_went_wrong'),
            ];
        }

        return redirect()->back()->with('status', $output);
    }

    /**
     * PosInnova hospital shifts — cashier chose to extend the current shift
     * past its end time. Marks the open register so the prompt stops firing.
     */
    public function extendShift(Request $request)
    {
        $user_id = $request->session()->get('user.id');
        $register = $this->cashRegisterUtil->getCurrentCashRegister($user_id);
        if (empty($register)) {
            return response()->json(['success' => 0, 'msg' => __('lang_v1.no_open_shift')], 422);
        }

        if (empty($register->extended_at)) {
            $register->extended_at = \Carbon::now();
            $register->save();
        }

        return response()->json(['success' => 1, 'msg' => __('lang_v1.shift_extended_msg')]);
    }

    /**
     * PosInnova hospital shifts — close the current shift's register and open
     * a fresh zero-drawer register for the next shift.
     */
    public function startNextShift(Request $request)
    {
        if (! $this->cashRegisterUtil->isShiftEnabled()) {
            return response()->json(['success' => 0, 'msg' => __('lang_v1.shift_feature_disabled')], 422);
        }

        $user_id = $request->session()->get('user.id');
        $business_id = $request->session()->get('user.business_id');

        $register = $this->cashRegisterUtil->getCurrentCashRegister($user_id);
        if (empty($register)) {
            return response()->json(['success' => 0, 'msg' => __('lang_v1.no_open_shift')], 422);
        }

        // The cashier's current (possibly stale/extended) shift, used only for
        // the "is it over yet?" guard below.
        $current_shift = $register->shift ?: $this->cashRegisterUtil->shiftFor();

        // The shift to start is the one the SYSTEM says is active RIGHT NOW —
        // not a mechanical morning→night flip. If a cashier extends a shift and
        // returns later (e.g. the next day when the same shift is active again),
        // this starts the actual current shift instead of jumping to a shift
        // that has already passed. Falls back to the mechanical next shift only
        // if the clock can't resolve one (shouldn't happen while enabled).
        $new_shift = $this->cashRegisterUtil->shiftFor() ?: $this->cashRegisterUtil->nextShift($current_shift);

        // Guard: the next shift can only be started once the current shift's
        // time is actually up — or the cashier has extended it (and now wants
        // to close out). This blocks premature switching that would misattribute
        // later sales. Mirrors the UI gate; authoritative so it can't be bypassed.
        if (empty($register->extended_at)) {
            $ends_at = $this->cashRegisterUtil->shiftEndsAtForRegister($register);
            if (empty($ends_at)) {
                $ends_at = $this->cashRegisterUtil->shiftEndsAt($current_shift, $register->created_at);
            }
            if (! empty($ends_at) && \Carbon::now()->lt($ends_at)) {
                return response()->json(['success' => 0, 'msg' => __('lang_v1.shift_not_over_yet')], 422);
            }
        }

        \DB::beginTransaction();
        try {
            // Personal transition: close ONLY this cashier's own register.
            // Other cashiers stay in their current shift until each advances
            // individually — nobody can force-close another's drawer.
            $register->status = 'close';
            $register->closed_at = \Carbon::now()->format('Y-m-d H:i:s');
            $register->closing_note = __('lang_v1.auto_closed_shift_handover');
            // PosInnova: a handover is not a count — keep what was expected, mark it not counted
            $register->forceFill(\App\Utils\CashCount::closing($register->id, null, false));
            $register->save();

            \App\Utils\AuditLog::write($register, 'register_closed', __('lang_v1.al_register_handover', ['expected' => \App\Utils\AuditLog::money($register->expected_cash)]));

            // Open a fresh, empty drawer for the current user under the next shift.
            $next = CashRegister::create([
                'business_id' => $business_id,
                'user_id' => $user_id,
                'status' => 'open',
                'shift' => $new_shift,
                'location_id' => $register->location_id,
                'created_at' => \Carbon::now()->format('Y-m-d H:i:00'),
            ]);

            \App\Utils\AuditLog::write($next, 'register_opened', __('lang_v1.al_register_opened', ['amount' => \App\Utils\AuditLog::money(0),
                'location' => (string) BusinessLocation::where('id', $next->location_id)->value('name')]) . ' · ' . $this->cashRegisterUtil->shiftLabel($new_shift));

            \DB::commit();
        } catch (\Exception $e) {
            \DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return response()->json(['success' => 0, 'msg' => __('messages.something_went_wrong')], 500);
        }

        return response()->json([
            'success' => 1,
            'msg' => __('lang_v1.shift_started_msg', ['shift' => $this->cashRegisterUtil->shiftLabel($new_shift)]),
            'shift' => $new_shift,
        ]);
    }
}
