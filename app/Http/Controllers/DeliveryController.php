<?php

namespace App\Http\Controllers;

use App\AntenatalRecord;
use App\Contact;
use App\DeliveryRecord;
use App\PatientDetail;
use App\Utils\ContactUtil;
use App\Utils\HospitalBillingUtil;
use App\Utils\ModuleUtil;
use App\Utils\Util;
use DB;
use Illuminate\Http\Request;
use Yajra\DataTables\Facades\DataTables;

/**
 * Deliveries (hospital module, maternity). Records the birth, auto-registers
 * the baby as a patient linked to the mother, and bills the delivery fee.
 */
class DeliveryController extends Controller
{
    /** PosInnova: the medicine given against bleeding after the birth (the third stage). */
    const UTEROTONICS = ['oxytocin', 'misoprostol', 'ergometrine', 'carbetocin', 'none'];

    protected $commonUtil;

    protected $moduleUtil;

    protected $contactUtil;

    public function __construct(Util $commonUtil, ModuleUtil $moduleUtil, ContactUtil $contactUtil)
    {
        $this->commonUtil = $commonUtil;
        $this->moduleUtil = $moduleUtil;
        $this->contactUtil = $contactUtil;
    }

    private function checkHospitalEnabled()
    {
        $enabled_modules = request()->session()->get('business.enabled_modules', []);
        if (! is_array($enabled_modules) || ! in_array('hospital', $enabled_modules)) {
            abort(404);
        }
        //PosInnova: section switched off in Clinic settings
        if (! \App\Utils\ClinicSettings::sectionOn(request()->session()->get('user.business_id'), 'maternity')) {
            abort(404);
        }
    }

    public function index()
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('delivery.record') && ! auth()->user()->can('antenatal.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        if (request()->ajax()) {
            $query = DeliveryRecord::leftjoin('contacts AS m', 'delivery_records.mother_contact_id', '=', 'm.id')
                ->leftjoin('contacts AS baby', 'delivery_records.baby_contact_id', '=', 'baby.id')
                ->where('delivery_records.business_id', $business_id)
                ->select([
                    'delivery_records.id',
                    'delivery_records.ref_no',
                    'delivery_records.delivery_date',
                    'delivery_records.delivery_type',
                    'delivery_records.baby_sex',
                    'delivery_records.baby_weight',
                    'm.name as mother_name',
                    'baby.name as baby_name',
                ]);

            return DataTables::of($query)
                ->editColumn('delivery_date', '{{ @format_datetime($delivery_date) }}')
                ->editColumn('delivery_type', function ($row) {
                    return __('lang_v1.delivery_type_'.$row->delivery_type);
                })
                ->editColumn('baby_weight', function ($row) {
                    return $row->baby_weight ? $row->baby_weight.' kg' : '-';
                })
                ->addColumn('action', function ($row) {
                    return '<a href="'.action([\App\Http\Controllers\DeliveryController::class, 'show'], [$row->id]).'" class="btn btn-xs btn-info"><i class="fas fa-eye"></i> '.__('messages.view').'</a>';
                })
                ->rawColumns(['action'])
                ->make(true);
        }

        return view('maternity.delivery_index');
    }

    public function create(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('delivery.record')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = $request->session()->get('user.business_id');

        //Optional preselected mother (from antenatal record).
        $mother = null;
        $antenatal_record = null;
        if ($request->filled('antenatal_record_id')) {
            $antenatal_record = AntenatalRecord::forBusiness($business_id)->with('mother.patientDetails')->find($request->input('antenatal_record_id'));
            $mother = optional($antenatal_record)->mother;
        } elseif ($request->filled('contact_id')) {
            $mother = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find($request->input('contact_id'));
        }
        // PosInnova: written from the caesarean (App\Utils\CaesareanCare): the mother and the kind of birth are known,
        // and the operation is already on her bill
        $Cs = \App\Utils\CaesareanCare::class;
        $cs = $Cs::forBirth($business_id, $request->input('theatre_booking_id'));
        $cs_found = null;
        if ($cs) {
            $mother = $cs->patient;
            $antenatal_record = $antenatal_record && (int) $antenatal_record->contact_id === (int) $mother->id ? $antenatal_record : null;
        } elseif ($mother) {
            $cs_found = $Cs::waitingBirth($business_id, $mother->id);
        }

        $default_fee = $cs ? '' : (\App\Business::where('id', $business_id)->value('consultation_fee') ?: 0);

        // PosInnova: her labour watched on the partograph (App\Utils\Partograph)
        $labour_watch = $mother && \App\Utils\Partograph::ready() ? \App\LabourWatch::where('business_id', $business_id)->where('contact_id', $mother->id)->where('status', 'open')->first() : null;

        // PosInnova: the medicine given after the birth (oxytocin) from the labour ward's cupboard (App\Utils\Partograph::ward)
        $ward = \App\Utils\Partograph::ready() ? \App\Utils\Partograph::ward($business_id, optional($mother)->id) : null;
        $cupboard = \App\Utils\Partograph::cupboard($ward);
        $in_care = $ward && (! $mother || \App\Utils\WardStock::careOf($business_id, $mother->id));

        return view('maternity.delivery_create')->with(compact('mother', 'antenatal_record', 'default_fee', 'labour_watch', 'ward', 'cupboard', 'in_care', 'cs', 'cs_found'));
    }

    public function store(Request $request)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('delivery.record')) {
            abort(403, 'Unauthorized action.');
        }

        $request->validate([
            'mother_contact_id' => 'required',
            'delivery_date' => 'required',
            'delivery_type' => 'required',
        ]);

        try {
            $business_id = $request->session()->get('user.business_id');

            $mother = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->findOrFail($request->input('mother_contact_id'));

            // PosInnova (safety step 1): what cannot be true is refused. The pregnancy closed by this delivery is
            // an open one of THIS mother (any record id was closed, even another business's); with none chosen,
            // her open pregnancy is linked.
            $antenatal_record_id = null;
            $refused = $this->deliveryRefusal($request, $business_id, $mother, $antenatal_record_id);
            if ($refused) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $refused]);
            }

            // PosInnova: the caesarean this birth belongs to: the one it is written from, or hers of these days
            $cs = null;
            if ($refused = $this->operationOf($request, $business_id, $mother, $cs)) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $refused]);
            }

            // PosInnova: the medicine against bleeding after the birth, and what was taken from the cupboard for it
            $ward = \App\Utils\Partograph::ready() ? \App\Utils\Partograph::ward($business_id, $mother->id) : null;
            $stock_lines = $ward ? \App\Utils\Partograph::stockLines($request->all()) : [];
            if ($stock_lines && ! \App\Utils\WardStock::careOf($business_id, $mother->id)) {
                return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('labour.cb_err_care')]);
            }

            DB::beginTransaction();

            $ref_count = $this->commonUtil->setAndGetReferenceCount('delivery', $business_id);
            $ref_no = $this->commonUtil->generateReferenceNumber('delivery', $ref_count, $business_id, 'DEL-');

            //Auto-register the baby as a patient linked to the mother (per design).
            $baby_contact_id = null;
            $baby_outcome = in_array($request->input('baby_outcome'), ['alive', 'stillbirth_fresh', 'stillbirth_macerated'], true) ? $request->input('baby_outcome') : 'alive';
            if ($request->boolean('register_baby') && $baby_outcome === 'alive') {
                $baby_contact_id = $this->registerBaby($business_id, $mother, $request);
            }

            $delivery = DeliveryRecord::create([
                'business_id' => $business_id,
                'antenatal_record_id' => $antenatal_record_id,
                'mother_contact_id' => $mother->id,
                'admission_id' => $request->input('admission_id') ?: (\App\Utils\Partograph::ready() ? \App\LabourWatch::where('business_id', $business_id)->where('contact_id', $mother->id)->where('status', 'open')->value('admission_id') : null),
                'ref_no' => $ref_no,
                'delivery_date' => $request->input('delivery_date'),
                'delivery_type' => $request->input('delivery_type'),
                'attended_by' => $request->session()->get('user.id'),
                'baby_sex' => $request->input('baby_sex') ?: 'Unknown',
                'baby_outcome' => $baby_outcome,
                'baby_weight' => $request->filled('baby_weight') ? $request->input('baby_weight') : null,
                'apgar_1min' => $request->input('apgar_1min') !== null && $request->input('apgar_1min') !== '' ? $request->input('apgar_1min') : null,
                'apgar_5min' => $request->input('apgar_5min') !== null && $request->input('apgar_5min') !== '' ? $request->input('apgar_5min') : null,
                'complications' => $request->input('complications') ?: null,
                'baby_contact_id' => $baby_contact_id,
                'notes' => $request->input('notes') ?: null,
                'fee' => $request->filled('fee') ? $this->commonUtil->num_uf($request->input('fee')) : 0,
                'created_by' => $request->session()->get('user.id'),
            ] + ($cs ? ['theatre_booking_id' => $cs->id] : []));

            // PosInnova: the third stage (oxytocin within a minute), and the items out of the cupboard on her bill
            if (\Illuminate\Support\Facades\Schema::hasColumn('delivery_records', 'uterotonic')) {
                $ut = in_array($request->input('uterotonic'), self::UTEROTONICS, true) ? $request->input('uterotonic') : null;
                $delivery->forceFill(['uterotonic' => $ut, 'uterotonic_min' => $ut && $ut !== 'none' && $request->filled('uterotonic_min') ? (int) $request->input('uterotonic_min') : null])->save();
                if ($stock_lines) {
                    $token = 'del-'.\Illuminate\Support\Str::random(24);
                    \App\Utils\WardStock::useFor($ward, $mother->id, $stock_lines, __('labour.cb_note_birth', ['ref' => $ref_no]), '', (int) $request->session()->get('user.id'), $token, \Carbon::parse($delivery->delivery_date)->min(now()));
                    $delivery->forceFill(['stock_token' => $token])->save();
                }
            }

            // PosInnova: her labour watch ends with the birth (App\Utils\Partograph)
            if (\App\Utils\Partograph::ready()) {
                $wid = \App\LabourWatch::where('business_id', $business_id)->where('contact_id', $mother->id)->where('status', 'open')->value('id');
                \App\Utils\Partograph::delivered($business_id, $wid, $delivery->id, (int) $request->session()->get('user.id'));
            }

            //Mark the pregnancy as delivered.
            if ($delivery->antenatal_record_id) {
                AntenatalRecord::forBusiness($business_id)->where('id', $delivery->antenatal_record_id)->update(['status' => 'delivered']);
            }

            //Bill the delivery fee to the mother (reuse Phase 8 billing).
            if ($delivery->fee > 0) {
                $location_id = \App\BusinessLocation::where('business_id', $business_id)->value('id');
                if ($location_id) {
                    $fee_tx = (new HospitalBillingUtil())->chargePatientFee([
                        'business_id' => $business_id,
                        'contact_id' => $mother->id,
                        'amount' => (float) $delivery->fee,
                        'charge_type' => 'procedure',
                        'description' => __('lang_v1.delivery').' · '.$delivery->ref_no,
                        'location_id' => $location_id,
                        'visit_id' => null,
                        'admission_id' => $delivery->admission_id,
                        'created_by' => $request->session()->get('user.id'),
                        'reference_type' => 'delivery',
                    ]);
                    // its invoice, so a delivery voided by mistake takes it back (safety step 4)
                    if ($fee_tx && \Illuminate\Support\Facades\Schema::hasColumn('delivery_records', 'fee_transaction_id')) {
                        $delivery->fee_transaction_id = $fee_tx->id;
                        $delivery->save();
                    }
                }
            }

            // PosInnova: a resuscitation written on the labour ward before this record joins it (App\Utils\NewbornResus)
            if (\App\Utils\NewbornResus::ready()) {
                \App\Utils\NewbornResus::attach($delivery);
            }

            DB::commit();

            $output = ['success' => true, 'msg' => __('lang_v1.delivery_recorded_success')];
            if ($cs && ! $request->filled('theatre_booking_id')) { // tied by itself: said, and the money looked at
                $output['msg'] = rtrim($output['msg'], '. ').'. '.__('caesar.linked', ['time' => $cs->started_at->format('d/m H:i')]).($delivery->fee > 0 ? ' '.__('caesar.linked_fee') : '');
            }
            // the baby needed help to breathe: the resuscitation record next (unless already written)
            if ($request->boolean('needed_help') && $baby_outcome !== 'stillbirth_macerated' && \App\Utils\NewbornResus::ready() && ! \App\Utils\NewbornResus::forDelivery($delivery->id)) {
                return redirect()->to(url('newborn-resus/create?delivery='.$delivery->id))->with('status', ['success' => true, 'msg' => rtrim(__('lang_v1.delivery_recorded_success'), '. ').'. '.__('resus.now_write')]);
            }

            return redirect()->action([\App\Http\Controllers\DeliveryController::class, 'show'], [$delivery->id])->with('status', $output);
        } catch (\App\Utils\WardStockException $e) {
            DB::rollBack();

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => $e->ask ? implode(' ', $e->ask).' '.__('labour.cb_err_allergy') : $e->getMessage()]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return redirect()->back()->withInput()->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }
    }

    /**
     * PosInnova (safety step 4): a delivery recorded by mistake (wrong mother, a test, entered twice) is voided
     * with a reason, never edited away: it no longer counts in the reports, the pregnancy it closed is open again,
     * and its fee invoice is cancelled when nothing was paid on it (a paid one must be refunded first, as when a
     * check-in is cancelled). The record stays, voided, with who, when and why. A baby registered with it stays a
     * patient (a person, not a figure).
     */
    public function void(Request $request, $id)
    {
        $this->checkHospitalEnabled();
        if (! auth()->user()->can('delivery.record')) {
            abort(403, 'Unauthorized action.');
        }
        $business_id = (int) $request->session()->get('user.business_id');
        $delivery = DeliveryRecord::forBusiness($business_id)->findOrFail($id);
        $back = redirect()->action([self::class, 'show'], [$delivery->id]);
        $reason = trim((string) $request->input('void_reason'));
        if (mb_strlen($reason) < 5) {
            return $back->with('status', ['success' => false, 'msg' => __('checks.void_reason_required')]);
        }

        // its fee invoice: kept on the record since this step, found by its charge before that
        $tx_id = $delivery->fee_transaction_id ?: \App\VisitCharge::where('business_id', $business_id)->where('reference_type', 'delivery')
            ->where('contact_id', $delivery->mother_contact_id)->where('description', 'like', '%'.$delivery->ref_no)->value('reference_id');
        $tx = $tx_id ? \App\Transaction::where('business_id', $business_id)->where('type', 'sell')->find($tx_id) : null;
        if ($tx) {
            if (! auth()->user()->can('hospital_charge.void')) {
                return $back->with('status', ['success' => false, 'msg' => __('clinic.void_needs_permission')]);
            }
            $paid = (float) $tx->payment_lines()->sum('amount');
            if ($paid - \App\Utils\ClinicInsurance::legacyInsurerPaid($tx->id) > 0.0001) {
                return $back->with('status', ['success' => false, 'msg' => __('checks.void_delivery_paid', ['invoice' => $tx->invoice_no])]);
            }
            if ($blocker = \App\Utils\ClinicInsurance::voidBlocker($tx->id)) {
                return $back->with('status', ['success' => false, 'msg' => $blocker]);
            }
        }

        $tx_level = DB::transactionLevel();
        try {
            DB::beginTransaction();
            if ($tx) {
                $result = \App\Utils\ClinicInsurance::voidFor($business_id, $tx->id);
                if ($result === true) {
                    $result = (new \App\Utils\TransactionUtil())->deleteSale($business_id, $tx->id);
                }
                if (is_array($result) && isset($result['success']) && ! $result['success']) {
                    DB::rollBack();

                    return $back->with('status', $result);
                }
                \App\VisitCharge::where('business_id', $business_id)->where('reference_id', $tx->id)->where('reference_type', 'delivery')->delete();
            }
            // PosInnova: what was taken from the cupboard for this birth goes back (refused once paid)
            if (! empty($delivery->stock_token) && class_exists(\App\WardStockMove::class)
                && ($mv = \App\WardStockMove::where('token', $delivery->stock_token)->whereNull('voided_at')->first())) {
                \App\Utils\WardStock::void($mv, $reason, (int) auth()->id());
            }
            $delivery->void_reason = mb_substr($reason, 0, 2000);
            $delivery->voided_by = auth()->id();
            $delivery->voided_at = now();
            $delivery->save();
            $delivery->delete();
            // the pregnancy it closed is open again, unless another delivery still closes it
            if ($delivery->antenatal_record_id && ! DeliveryRecord::where('antenatal_record_id', $delivery->antenatal_record_id)->exists()) {
                AntenatalRecord::forBusiness($business_id)->where('id', $delivery->antenatal_record_id)->where('status', 'delivered')->update(['status' => 'active']);
            }
            // the labour watch it ended is open again (the birth was written by mistake), unless she has another open
            if (\App\Utils\Partograph::ready()) {
                $lw = \App\LabourWatch::where('business_id', $business_id)->where('delivery_record_id', $delivery->id)->where('status', 'delivered')->first();
                if ($lw && ! \App\LabourWatch::where('business_id', $business_id)->where('contact_id', $lw->contact_id)->where('status', 'open')->exists()) {
                    $lw->forceFill(['status' => 'open', 'delivery_record_id' => null, 'ended_by' => null, 'ended_at' => null])->save();
                }
            }
            $this->commonUtil->activityLog($delivery, 'delivery_voided', null, ['ref_no' => $delivery->ref_no, 'reason' => $reason, 'voided_invoice' => optional($tx)->invoice_no]);
            DB::commit();
        } catch (\App\Utils\WardStockException $e) {
            if (DB::transactionLevel() > $tx_level) {
                DB::rollBack();
            }

            return $back->with('status', ['success' => false, 'msg' => __('labour.cb_err_strike', ['why' => $e->getMessage()])]);
        } catch (\Exception $e) {
            if (DB::transactionLevel() > $tx_level) {
                DB::rollBack();
            }
            \Log::emergency('File:'.$e->getFile().'Line:'.$e->getLine().'Message:'.$e->getMessage());

            return $back->with('status', ['success' => false, 'msg' => __('messages.something_went_wrong')]);
        }

        return redirect()->action([self::class, 'index'])->with('status', ['success' => true,
            'msg' => __('checks.delivery_voided', ['ref' => $delivery->ref_no]).($tx ? ' '.__('checks.delivery_voided_invoice', ['invoice' => $tx->invoice_no]) : '')]);
    }

    public function show($id)
    {
        $this->checkHospitalEnabled();

        if (! auth()->user()->can('delivery.record') && ! auth()->user()->can('antenatal.view')) {
            abort(403, 'Unauthorized action.');
        }

        $business_id = request()->session()->get('user.business_id');

        $delivery = DeliveryRecord::forBusiness($business_id)
            ->with(['mother.patientDetails', 'baby.patientDetails', 'attendedBy', 'antenatalRecord'])
            ->findOrFail($id);

        $resus = \App\Utils\NewbornResus::forDelivery($delivery->id);

        return view('maternity.delivery_show')->with(compact('delivery', 'resus'));
    }

    /**
     * PosInnova (safety step 1): why this delivery cannot be recorded, or null. Sets $antenatal_record_id to the
     * pregnancy it closes (the one chosen, or the mother's open one).
     */
    private function deliveryRefusal(Request $request, $business_id, Contact $mother, &$antenatal_record_id): ?string
    {
        $C = \App\Utils\ClinicalChecks::class;
        $when = $C::when($request->input('delivery_date'));
        if ($r = $C::pastDateRefusal($request->input('delivery_date'), __('checks.the_delivery_date'))) {
            return $r;
        }
        if ($r = $C::motherRefusal($mother, $when)) {
            return $r;
        }
        $dob = optional($mother->patientDetails)->date_of_birth;
        if ($dob && $when && $when->lt(\Carbon::parse($dob))) {
            return __('checks.date_before', ['what' => __('checks.the_delivery_date'), 'other' => __('checks.the_birth_date_of', ['name' => $mother->name])]);
        }
        if (! in_array($request->input('delivery_type'), ['normal', 'cs', 'forceps', 'vacuum', 'breech'], true)) {
            return __('checks.delivery_type_invalid');
        }

        $weight = $C::number($request->input('baby_weight'));
        if ($weight !== null && $weight !== false && $weight > 10) {
            return __('checks.baby_weight_kg', ['weight' => $request->input('baby_weight')]);
        }
        foreach ([
            $C::rangeRefusal($request->input('baby_weight'), 0.2, 10, __('checks.baby_weight')),
            $C::rangeRefusal($request->input('apgar_1min'), 0, 10, __('checks.apgar'), true),
            $C::rangeRefusal($request->input('apgar_5min'), 0, 10, __('checks.apgar'), true),
            $C::rangeRefusal($request->input('uterotonic') && $request->input('uterotonic') !== 'none' ? $request->input('uterotonic_min') : null, 0, 60, __('labour.ut_min'), true),
            $C::amountRefusal($request->filled('fee') ? $this->commonUtil->num_uf($request->input('fee')) : null, __('checks.fee')),
        ] as $r) {
            if ($r) {
                return $r;
            }
        }

        $open = AntenatalRecord::forBusiness($business_id)->where('contact_id', $mother->id)->where('status', 'active');
        if ($request->filled('antenatal_record_id')) {
            $record = (clone $open)->find($request->input('antenatal_record_id'));
            if (! $record) {
                return __('checks.pregnancy_not_of_mother');
            }
        } else {
            $record = $open->orderByDesc('id')->first();
        }
        if ($record && $record->lmp && $when && $when->lt($record->lmp)) {
            return __('checks.date_before', ['what' => __('checks.the_delivery_date'), 'other' => __('checks.the_lmp_lower')]);
        }
        $antenatal_record_id = $record->id ?? null;

        if ($request->filled('admission_id')
            && ! \App\Admission::forBusiness($business_id)->where('contact_id', $mother->id)->where('id', $request->input('admission_id'))->exists()) {
            return __('checks.admission_not_of_mother');
        }

        return null;
    }

    /** PosInnova: why this birth cannot be of this caesarean, or null; $cs: the operation it belongs to (App\Utils\CaesareanCare). */
    private function operationOf(Request $request, $business_id, Contact $mother, &$cs): ?string
    {
        $C = \App\Utils\CaesareanCare::class;
        $at = \App\Utils\ClinicalChecks::when($request->input('delivery_date')) ?: null;
        if (! $request->filled('theatre_booking_id')) {
            $cs = $request->input('delivery_type') === 'cs' ? $C::waitingBirth($business_id, $mother->id, $at) : null;

            return null;
        }
        $cs = $C::forBirth($business_id, $request->input('theatre_booking_id'));
        if (! $cs) {
            return __('caesar.e_operation');
        }
        if ((int) $cs->contact_id !== (int) $mother->id) {
            return __('caesar.e_mother');
        }
        if ($r = $C::timeRefusal($cs, $at)) {
            return $r;
        }
        $had = $C::births($cs);
        if ($had->isNotEmpty() && ! $request->boolean('another_baby')) { // the nurse and the midwife both write it
            return __('caesar.e_already', ['list' => $C::babies($had)]);
        }

        return null;
    }

    /**
     * Create the newborn as a patient contact linked to the mother. Returns the
     * baby's contact id.
     */
    private function registerBaby($business_id, Contact $mother, Request $request)
    {
        $baby_name = $request->filled('baby_name')
            ? $request->input('baby_name')
            : __('lang_v1.baby_of').' '.$mother->name;

        $out = $this->contactUtil->createNewContact([
            'type' => 'customer',
            'is_patient' => 1,
            'contact_type' => 'individual',
            'business_id' => $business_id,
            'created_by' => $request->session()->get('user.id'),
            'first_name' => $baby_name,
            'name' => $baby_name,
            'mobile' => $mother->mobile, // reachable via mother
        ]);
        $baby = $out['data'];

        PatientDetail::create([
            'contact_id' => $baby->id,
            'business_id' => $business_id,
            'file_number' => PatientDetail::generateFileNumber($business_id),
            'date_of_birth' => $request->input('delivery_date') ? \Carbon::parse($request->input('delivery_date'))->toDateString() : null,
            'sex' => in_array($request->input('baby_sex'), ['M', 'F']) ? $request->input('baby_sex') : null,
            'mother_contact_id' => $mother->id,
        ]);

        return $baby->id;
    }
}
