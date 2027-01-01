<?php

namespace App\Utils;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * PosInnova: the safety net of Reports > Activity log. Many screens (consultations, laboratory, wards, hotel,
 * payroll, set-up lists...) wrote nothing there. Instead of trusting every screen to do it, everything a request
 * saves is noted here as it is saved, and when the request ends (App\Http\Middleware\RecordActivity) whatever has
 * no line of its own gets one:
 *   rec_added / rec_changed / rec_deleted   on the record itself (a consultation, an admission, a room...), what
 *                                           was saved with it (prescription lines, vitals...) under "also"
 *   acted                                   something was saved straight in the database: the screen and the action
 * Lines written by the screens themselves are never doubled. What was undone (rolled back) leaves nothing.
 * Medical content is never copied into the log: it says which part changed, not what it says (MEDICAL, SAFE).
 * Words are in App\Utils\AuditReader; the action's own name is lang/../audit_act.php. Nothing here stops a save.
 */
class AuditSweep
{
    /**
     * Records with a line of their own: [kind of record in the filter, rank, medical]. Rank below 20: something that
     * moves along with another record (the visit of a consultation, the bed of an admission), said on that line.
     */
    const ROOTS = [
        'App\Consultation' => ['clinic', 90, 1], 'App\Admission' => ['clinic', 85, 1], 'App\TheatreBooking' => ['clinic', 80, 1], 'App\SurgeryAsk' => ['clinic', 63, 1], 'App\AnaesthesiaVisit' => ['clinic', 76, 1], 'App\Caesarean' => ['clinic', 77, 1], 'App\TissueSample' => ['clinic', 74, 1], 'App\SterileLoad' => ['clinic', 73, 0], 'App\InstrumentSet' => ['clinic', 72, 0], 'App\Steriliser' => ['clinic', 71, 0], 'App\DeliveryRecord' => ['clinic', 80, 1],
        'App\AntenatalRecord' => ['clinic', 75, 1], 'App\MorgueRecord' => ['clinic', 75, 1], 'App\LabRequest' => ['clinic', 70, 1], 'App\ImagingRequest' => ['clinic', 70, 1],
        'App\ClinicOutsideTest' => ['clinic', 65, 1], 'App\HospitalReferral' => ['clinic', 61, 1], 'App\DentalItem' => ['clinic', 63, 1], 'App\DentalWork' => ['clinic', 65, 1], 'App\DentalMark' => ['clinic', 49, 1], 'App\DentalFile' => ['clinic', 47, 1], 'App\PhysioCourse' => ['clinic', 65, 1], 'App\ClinicDocument' => ['clinic', 60, 1], 'App\ClinicAttachment' => ['clinic', 50, 1], 'App\ClinicAppointment' => ['clinic', 45, 1],
        'App\ClinicClaim' => ['clinic', 60, 0], 'App\SocialCase' => ['clinic', 70, 1], 'App\ClinicSubscription' => ['clinic', 60, 0], 'App\Visit' => ['clinic', 15, 1],
        'App\BloodRequest' => ['clinic', 72, 1], 'App\BloodBag' => ['clinic', 62, 1], 'App\BloodDonor' => ['clinic', 64, 1],
        'App\WardStockRequest' => ['clinic', 58, 0], 'App\OxygenCourse' => ['clinic', 69, 1], 'App\OxygenSource' => ['clinic', 59, 0], 'App\ComaScore' => ['clinic', 52, 1], 'App\LabourWatch' => ['clinic', 78, 1], 'App\FpVisit' => ['clinic', 60, 1], 'App\GrowthVisit' => ['clinic', 58, 1], 'App\NewbornResus' => ['clinic', 74, 1], 'App\PatientProcedure' => ['clinic', 68, 1],
        'App\Campaign' => ['clinic', 57, 0], // (the people seen there: never here, the log would say why they were tested)
        'App\InjuryCase' => ['clinic', 66, 1], 'App\CareCase' => ['clinic', 67, 1], 'App\SickleFile' => ['clinic', 67, 1], 'App\IcuStay' => ['clinic', 67, 1], 'App\EyeExam' => ['clinic', 67, 1], 'App\MindFile' => ['clinic', 67, 1], 'App\VaccineFile' => ['clinic', 14, 1], 'App\Vaccination' => ['clinic', 55, 1], 'App\VaccineBatch' => ['clinic', 48, 0],
        'App\SpecialistGuide' => ['setup', 42, 0], 'App\SpecialistGuidePlace' => ['setup', 41, 0],
        'App\ClinicInsurer' => ['setup', 40, 0], 'App\ClinicPackage' => ['setup', 40, 0], 'App\ClinicPartnerFacility' => ['setup', 40, 0], 'App\ClinicExamTemplate' => ['setup', 40, 0],
        'App\ClinicWhatsappAccount' => ['setup', 40, 0], 'App\HospitalService' => ['setup', 40, 0], 'App\LabTest' => ['setup', 40, 0], 'App\ImagingCatalogue' => ['setup', 40, 0], 'App\ClinicProcedure' => ['setup', 40, 0],
        'App\Procedure' => ['setup', 40, 0], 'App\StaffShareRule' => ['setup', 40, 0], 'App\Ward' => ['setup', 40, 0], 'App\Bed' => ['setup', 10, 0], 'App\MorgueSlot' => ['setup', 10, 0], 'App\Department' => ['setup', 40, 0],
        'App\HotelReservation' => ['hotel', 80, 0], 'App\HotelGroup' => ['hotel', 85, 0], 'App\HotelNightAudit' => ['hotel', 85, 0], 'App\HotelRoom' => ['hotel', 18, 0], 'App\HotelRoomType' => ['hotel', 40, 0], 'App\HotelSitePhoto' => ['hotel', 20, 0],
        'App\PressingOrder' => ['pressing', 80, 0], 'App\PressingItem' => ['pressing', 40, 0], 'App\PressingService' => ['pressing', 40, 0], 'App\PressingPrice' => ['pressing', 30, 0],
        'App\GymMember' => ['gym', 80, 0], 'App\GymVisit' => ['gym', 60, 0], 'App\GymPlan' => ['gym', 40, 0],
        'App\HallBooking' => ['halls', 80, 0], 'App\Hall' => ['halls', 40, 0], 'App\HallExtra' => ['halls', 39, 0],
        'App\Payroll\Payroll' => ['payroll', 80, 0], 'App\Payroll\PayrollLoan' => ['payroll', 80, 0], 'App\Payroll\PayrollRemittance' => ['payroll', 80, 0], 'App\Payroll\PayrollStaff' => ['payroll', 70, 0],
        'App\Payroll\PayrollLineType' => ['payroll', 40, 0], 'App\Payroll\PayrollTaxGroup' => ['payroll', 41, 0], 'App\Payroll\PayrollTaxSetting' => ['payroll', 40, 0],
        'App\BulkItem' => ['stock', 60, 0], 'App\InventoryCountSession' => ['inventory_count', 60, 0],
        'App\AccountType' => ['setup', 40, 0], 'App\Barcode' => ['setup', 40, 0], 'App\NotificationTemplate' => ['setup', 40, 0], 'App\Printer' => ['setup', 40, 0], 'App\TypesOfService' => ['setup', 40, 0],
        'App\VariationTemplate' => ['setup', 40, 0], 'App\Warranty' => ['setup', 40, 0], 'App\DocumentAndNote' => ['setup', 30, 0], 'App\ChannelLink' => ['setup', 40, 0],
        'App\ChannelProduct' => ['setup', 35, 0], 'App\Restaurant\Booking' => ['setup', 60, 0], 'App\Restaurant\ResTable' => ['setup', 40, 0], 'App\EdutrustPay\Models\Setting' => ['setup', 40, 0],
        // these screens write their own line: only when one did not
        'App\Contact' => ['contact', 12, 0], 'App\User' => ['user', 12, 0], 'App\Business' => ['settings', 12, 0], 'App\CashRegister' => ['cash_register', 12, 0], 'App\Transaction' => ['', 5, 0],
    ];

    /** What belongs to a record, said on its line: [record, column, medical]. */
    const PARTS = [
        'App\ConsultationPrescription' => ['App\Consultation', 'consultation_id', 1], 'App\ConsultationExam' => ['App\Consultation', 'consultation_id', 1], 'App\ConsultationCorrection' => ['App\Consultation', 'consultation_id', 1],
        'App\LabRequestLine' => ['App\LabRequest', 'lab_request_id', 1],
        'App\AdmissionBedDay' => ['App\Admission', 'admission_id', 0], 'App\AdmissionCaretaker' => ['App\Admission', 'admission_id', 0], 'App\AdmissionMoney' => ['App\Admission', 'admission_id', 0],
        'App\NursingNote' => ['App\Admission', 'admission_id', 1], 'App\NursingVital' => ['App\Admission', 'admission_id', 1], 'App\MedicationAdministration' => ['App\Admission', 'admission_id', 1], 'App\WardTransfer' => ['App\Admission', 'admission_id', 1], 'App\WardMedicine' => ['App\Admission', 'admission_id', 1],
        'App\FluidOrder' => ['App\Admission', 'admission_id', 1], 'App\FluidDrip' => ['App\Admission', 'admission_id', 1], 'App\FluidEntry' => ['App\Admission', 'admission_id', 1],
        'App\WardStockItem' => ['App\Ward', 'ward_id', 0], 'App\WardStockMove' => ['App\Ward', 'ward_id', 0], 'App\WardStockBatch' => ['App\Ward', 'ward_id', 0], 'App\WardStockRequestLine' => ['App\WardStockRequest', 'request_id', 0],
        'App\TheatreCheck' => ['App\TheatreBooking', 'theatre_booking_id', 1], 'App\TheatreTeamMember' => ['App\TheatreBooking', 'theatre_booking_id', 1], 'App\TheatreReading' => ['App\TheatreBooking', 'theatre_booking_id', 1], 'App\TheatreNote' => ['App\TheatreBooking', 'theatre_booking_id', 1],
        'App\SterilePack' => ['App\SterileLoad', 'sterile_load_id', 0],
        'App\CampaignKit' => ['App\Campaign', 'campaign_id', 0], 'App\PhysioSession' => ['App\PhysioCourse', 'course_id', 1], 'App\PhysioLot' => ['App\PhysioCourse', 'course_id', 0], 'App\SpecialistGuideLine' => ['App\SpecialistGuidePlace', 'place_id', 0],
        'App\OxygenFlow' => ['App\OxygenCourse', 'course_id', 1], 'App\OxygenCharge' => ['App\OxygenCourse', 'course_id', 0], 'App\OxygenReading' => ['App\OxygenSource', 'source_id', 0],
        'App\WoundFollow' => ['App\TheatreBooking', 'theatre_booking_id', 1], 'App\WoundCheck' => ['App\TheatreBooking', 'theatre_booking_id', 1],
        'App\StaffShare' => ['App\TheatreBooking', 'theatre_booking_id', 0], 'App\StaffSharePay' => ['App\StaffShare', 'staff_share_id', 0],
        'App\TheatreKitLine' => ['App\TheatreBooking', 'theatre_booking_id', 0], 'App\TheatreEstimate' => ['App\TheatreBooking', 'theatre_booking_id', 0], 'App\TheatreMoney' => ['App\TheatreBooking', 'theatre_booking_id', 0], 'App\ProcedureKit' => ['App\Procedure', 'procedure_id', 0],
        'App\BloodIssue' => ['App\BloodRequest', 'request_id', 1], 'App\BloodReading' => ['App\BloodRequest', 'request_id', 1], 'App\BloodDonation' => ['App\BloodDonor', 'donor_id', 1],
        'App\IcuOrder' => ['App\IcuStay', 'stay_id', 1], 'App\IcuHour' => ['App\IcuStay', 'stay_id', 1], 'App\IcuLine' => ['App\IcuStay', 'stay_id', 1], 'App\IcuPump' => ['App\IcuStay', 'stay_id', 1], 'App\IcuDay' => ['App\IcuStay', 'stay_id', 1],
        'App\SickleVisit' => ['App\SickleFile', 'file_id', 1], 'App\SickleCrisis' => ['App\SickleFile', 'file_id', 1], 'App\SickleCheck' => ['App\SickleFile', 'file_id', 1], 'App\MindTalk' => ['App\MindFile', 'file_id', 1],
        'App\CareVisit' => ['App\CareCase', 'case_id', 1], 'App\CareResult' => ['App\CareCase', 'case_id', 1], 'App\CarePerson' => ['App\CareCase', 'case_id', 1],
        'App\AntenatalVisit' => ['App\AntenatalRecord', 'antenatal_record_id', 1], 'App\MorgueFamilyVisit' => ['App\MorgueRecord', 'morgue_record_id', 1], 'App\VisitCharge' => ['App\Visit', 'visit_id', 1], 'App\VisitCheck' => ['App\Visit', 'visit_id', 1], 'App\LabourCheck' => ['App\LabourWatch', 'labour_watch_id', 1], 'App\PostnatalCheck' => ['App\DeliveryRecord', 'delivery_record_id', 1],
        'App\ClinicInsuranceShare' => ['App\ClinicClaim', 'claim_id', 1], 'App\ClinicSubscriptionPeriod' => ['App\ClinicSubscription', 'subscription_id', 0], 'App\SocialCaseShare' => ['App\SocialCase', 'case_id', 0], 'App\SocialInstalment' => ['App\SocialCase', 'case_id', 0], 'App\PatientDetail' => ['App\Contact', 'contact_id', 1],
        'App\ClinicDoctorHour' => ['App\User', 'user_id', 0], 'App\ClinicDoctorDayOff' => ['App\User', 'user_id', 0], 'App\ClinicDoctorFee' => ['App\User', 'user_id', 0], 'App\UserContactAccess' => ['App\User', 'user_id', 0],
        'App\HotelFolioLine' => ['App\HotelReservation', 'reservation_id', 0], 'App\HotelGuest' => ['App\HotelReservation', 'reservation_id', 0],
        'App\PressingPiece' => ['App\PressingOrder', 'order_id', 0], 'App\PressingEvent' => ['App\PressingOrder', 'order_id', 0], 'App\PressingProblem' => ['App\PressingOrder', 'order_id', 0],
        'App\HallLine' => ['App\HallBooking', 'booking_id', 0],
        'App\GymMembership' => ['App\GymMember', 'member_id', 0], 'App\Payroll\PayrollDetail' => ['App\Payroll\Payroll', 'payroll_id', 0], 'App\Payroll\PayrollTaxLine' => ['App\Payroll\Payroll', 'payroll_id', 0],
        'App\BulkItemCycle' => ['App\BulkItem', 'bulk_item_id', 0], 'App\VariationValueTemplate' => ['App\VariationTemplate', 'variation_template_id', 0],
    ];

    /** The only fields of a medical record whose values may be written in the log. */
    const SAFE = ['status', 'queue_status', 'is_dispensed', 'legal_hold', 'fee', 'fee_charged', 'anaesthesia_fee', 'daily_storage_fee', 'preparation_fee', 'total_fee_charged', 'deposit_amount', 'credit',
        'discharge_balance', 'price_pending', 'quantity', 'amount', 'insurance_covered', 'patient_owes', 'is_paid', 'insurer_id', 'insurance_coverage_pct', 'pct', 'full_amount',
        'ward_id', 'bed_id', 'doctor_id', 'admitting_doctor_id', 'surgeon_id', 'anaesthetist_id', 'attended_by', 'consulted_by', 'validated_by', 'resulted_by', 'reported_by', 'ref_no', 'file_number', 'number', 'slip_no',
        'admission_date', 'discharge_date', 'scheduled_at', 'started_at', 'ended_at', 'received_at', 'released_at', 'released_to', 'date', 'start_time', 'end_time', 'location_id', 'package_id', 'partner_facility_id', 'facility_name',
        'from_ward_id', 'to_ward_id', 'from_bed_id', 'to_bed_id', 'voided_by', 'prints', 'queue_no', 'review_date', 'result_date',
        'void_reason', 'cancel_reason', 'discharge_balance_reason', 'legal_hold_reason', 'unpaid_ack_due', 'unpaid_ack_reason', 'unpaid_print_due', 'unpaid_print_reason',
        'debt', 'ask_reduction', 'ask_sponsor', 'sponsor_name', 'reduction', 'sponsor_amount', 'may_leave', 'decision_note', 'plan_down', 'plan_count', 'plan_every', 'plan_first', 'plan_total', 'plan_ended_why',
        'urgency', 'room', 'side', 'est_minutes', 'anaesthesia', 'blood_units', 'consent_by', 'outcome', 'charged_amount', 'kit_mode', 'deposit_asked', 'step', 'skipped', 'why_anyway', 'cancel_note', 'cancelled_by',
        'product', 'units', 'crossmatch', 'taken_by', 'out_at', 'back_at', 'back_why', 'needed_at', 'expires_on', 'collected_on', 'facility', 'paid_elsewhere', 'reduced', 'second_id', 'second_name', 'ml',
        'happened_on', 'happened_time', 'police', 'requisition_no', 'requisition_on', 'handed_at', 'handed_as', 'handed_to', 'handed_why', 'entered_on', 'treatment_on', 'next_on', 'ended_on', 'to_facility', 'from_facility', 'vaccine', 'dose', 'given_on', 'batch_no', 'doses', 'thrown', 'closed_on', ];

    const SECRET = '/password|secret|token|api_key|cipher|_pin$|^pin$|bank_account|id_number|credential/i';

    /** Fields that follow the others: kept only when nothing else changed. */
    const FOLLOW = '/(_at|_by|_hash|_key|_ok|_message|_code)$|^(seq|credit|balance|prints|reminded.*|last_.*|sort_order|slot_key|draft_token)$/';

    const NEVER = ['id', 'business_id', 'created_at', 'updated_at', 'deleted_at', 'created_by', 'updated_by', 'remember_token', 'balance', 'transaction_id', 'fee_transaction_id', 'admission_fee_transaction_id', 'invoice_transaction_id', 'bill_contact_id',
        'variation_id', 'product_id', 'journal_entry_id', 'account_transaction_id', 'collected_user_id', ];

    /** Written in the background of a request, or kept in a log of its own: nothing to say. */
    const QUIET = ['social_plan_invoices', 'activity_log', 'activity_reviews', 'sessions', 'cache', 'cache_locks', 'jobs', 'failed_jobs', 'notifications', 'patient_access_logs', 'oversight_access_log', 'patient_portal_logins', 'password_resets',
        'ai_questions', 'unusual_confirmations', 'reference_counts', 'system', 'clinic_wa_sessions', 'clinic_whatsapp_messages', 'channel_outbox', 'channel_sent', 'channel_hotel_sent', 'channel_orders', 'edutrustpay_outbox',
        'health_indicator_catalogues', 'transaction_mappings', 'journal_entries', 'journal_entry_lines', 'chart_of_accounts', 'inventory_count_session_lines', 'oauth_access_tokens', 'dashboard_configurations',
        'role_has_permissions', 'model_has_roles', 'model_has_permissions', 'permissions', 'ward_stock_batches', 'hall_times', 'hall_events', ];

    /** Requests that say nothing: typing in a long count, looking something up, signing in (its own line). */
    const SKIP_ACTS = '/^(InventoryCountController_(saveLine|scanLookup)|LoginController_|AuthController_|AiAssistantController_ask|BusinessController_postRegister|RegisterController_|InnovaSetupController_|UnusualCheckController_|ClinicWhatsAppController_(testConnection|checkTemplates|sendTest)|WhatsAppWebhookController_)/';

    /** Changed straight in the database by their screens (no model event): read before and after the change. */
    const RAW = ['business', 'hotel_settings', 'pressing_settings', 'gym_settings', 'hall_settings', 'payroll_settings', 'clinic_options', 'beds', 'wards', 'barcodes', 'account_types', 'lab_tests', 'imaging_catalogue',
        'channel_category_blocks', 'icd10_codes', ];

    /**
     * The HIV register (App\Utils\Registers): whoever reads the activity log is not one of the people who keep it. The log
     * says that an entry was made or a file opened, with the number of the file: never a name, never the illness.
     */
    protected static function confidential(Model $m): bool
    {
        if ($m instanceof \App\HivTest || $m instanceof \App\MindFile || $m instanceof \App\MindTalk) {
            return true;
        }
        if ($m instanceof \App\CareCase) {
            return $m->secret();
        }
        if ($m instanceof \App\CareVisit || $m instanceof \App\CareResult || $m instanceof \App\CarePerson) {
            return \App\CareCase::where('id', $m->case_id)->value('program') !== 'tb';
        }

        return false;
    }

    const QUIET_REGISTER = '#^registers/(hiv|baby|mind)(/|$)#';

    public static function openedQuietly($business_id, string $number): void
    {
        $k = 'quiet_file_'.$number;
        if (! session()->has($k) || now()->timestamp - (int) session($k) > 3600) {   // once an hour for one person
            session([$k => now()->timestamp]);
            self::write(null, 'acted', ['act' => 'ConfidentialRegister_open', 'doc' => ['no' => $number], 'level' => 1]);
        }
    }

    /** Nothing is saved in the database, but an auditor wants to know. */
    const ALWAYS = ['BackUpController_create', 'BackUpController_delete', 'BackUpController_download'];

    protected static $on = false;

    protected static $sql = false;

    protected static $hits = [];

    protected static $tables = [];

    protected static $raw = [];

    protected static $done = [];

    protected static $levels = [];

    protected static $warned = null;

    // ------------------------------------------------------------------ noting

    /** Once, when the application starts. Nothing is noted outside a request followed by RecordActivity. */
    public static function listen(): void
    {
        foreach (['created' => 'added', 'updated' => 'changed', 'deleted' => 'deleted'] as $event => $op) {
            \Illuminate\Support\Facades\Event::listen('eloquent.' . $event . ': *', function ($name, $data) use ($op) {
                if (self::$on && isset($data[0]) && $data[0] instanceof Model) {
                    self::note($data[0], $op);
                }
            });
        }
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\TransactionBeginning::class, function ($e) {
            if (self::$on) {
                self::$levels[$e->connection->transactionLevel()] = [self::$hits, self::$tables, self::$done, self::$warned];
            }
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Database\Events\TransactionRolledBack::class, function ($e) {
            $was = self::$levels[$e->connection->transactionLevel() + 1] ?? null;
            if (self::$on && $was) {
                [self::$hits, self::$tables, self::$done, self::$warned] = $was;   // undone: it never happened
            }
        });
        DB::connection()->beforeExecuting(function ($sql, $bindings, $conn) {
            if (self::$sql && preg_match('/^update `([a-z0-9_]+)` set (.+?) where (.+)$/is', $sql, $m) && in_array($m[1], self::RAW, true)) {
                self::before($conn, $m[1], $m[3], array_slice($bindings, substr_count($m[2], '?')));
            }
        });
        DB::listen(function ($q) {
            if (self::$sql && preg_match('/^\s*(?:insert\s+(?:ignore\s+)?into|replace\s+into|update|delete\s+from)\s+`?([a-z0-9_]+)/i', $q->sql, $m)) {
                self::$tables[strtolower($m[1])] = 1;
            }
        });
    }

    public static function start(bool $sql): void
    {
        [self::$hits, self::$tables, self::$raw, self::$done, self::$levels, self::$warned] = [[], [], [], [], [], null];
        self::$on = true;
        self::$sql = $sql;
    }

    public static function stop(): void
    {
        self::$on = self::$sql = false;
    }

    /** The rows a direct change is about to touch. */
    protected static function before($conn, string $table, string $where, array $bindings): void
    {
        try {
            foreach ($conn->select('select * from `' . $table . '` where ' . $where . ' limit 30', $bindings) as $r) {
                if (isset($r->id) && ! isset(self::$raw[$table][$r->id])) {
                    self::$raw[$table][$r->id] = (array) $r;
                }
            }
        } catch (\Throwable $e) {
            self::warn('before ' . $table, $e);
        }
    }

    /** What those rows became, field by field. */
    protected static function rawChanges(): array
    {
        $out = [];
        $seen = array_map(fn ($h) => $h['m']->getTable(), self::$hits);   // saved by the model: its changes are known
        foreach (array_diff_key(self::$raw, array_flip(array_unique($seen))) as $table => $rows) {
            foreach (DB::table($table)->whereIn('id', array_keys($rows))->get() as $now) {
                $was = $rows[$now->id];
                $of = count($rows) > 1 || in_array($table, ['beds', 'clinic_options'], true) ? ($now->bed_number ?? ($now->value ?? ($now->name ?? null))) : null;
                foreach ((array) $now as $f => $v) {
                    if (in_array($f, self::NEVER, true) || (string) ($was[$f] ?? '') === (string) $v || count($out) >= 40) {
                        continue;
                    }
                    foreach (self::pair($f, $was[$f] ?? null, $v) as $c) {
                        $out[] = $c + ($of && empty($c['secret']) ? ['of' => (string) $of] : []);
                    }
                }
            }
        }

        return $out;
    }

    /** The person went ahead although the system warned (App\Utils\Unusual): said on the line of what was saved. */
    public static function warned(array $warnings, ?string $reason): void
    {
        self::$warned = ['t' => mb_substr(implode(' / ', array_column($warnings, 'text')), 0, 400), 'r' => mb_substr(trim((string) $reason), 0, 400)];
    }

    protected static function note(Model $m, string $op): void
    {
        try {
            if ($m instanceof Activity) {
                if ($op === 'added') {
                    self::$done[] = [(int) $m->id, (string) $m->subject_type, (int) $m->subject_id];
                }

                return;
            }
            $c = get_class($m);
            if ((! isset(self::ROOTS[$c]) && ! isset(self::PARTS[$c])) || self::confidential($m)) {
                return;
            }
            $k = $c . ':' . $m->getKey();
            $had = self::$hits[$k] ?? null;
            $ch = $op === 'changed' ? self::changes($m) : [];
            if ($op === 'changed' && ! $ch) {
                self::$hits[$k] = $had ?? ['m' => $m, 'op' => 'same', 'ch' => []];

                return;
            }
            if ($op === 'deleted' && $had && $had['op'] === 'added') {
                unset(self::$hits[$k]);

                return;
            }
            foreach ($had['ch'] ?? [] as $f => $x) {
                if (isset($ch[$f])) {
                    $ch[$f]['from'] = $x['from'];   // saved twice: from the first value to the last
                } else {
                    $ch[$f] = $x;
                }
            }
            $now = $had && $had['op'] === 'added' ? 'added' : $op;
            self::$hits[$k] = ['m' => $m, 'op' => $now, 'ch' => $now === 'changed' ? $ch : []];
        } catch (\Throwable $e) {
            self::warn('note', $e);
        }
    }

    protected static function changes(Model $m): array
    {
        $medical = self::medical(get_class($m));
        $main = $follow = [];
        foreach (AuditTrail::fieldChanges($m) as $c) {
            if (in_array($c['f'], self::NEVER, true)) {
                continue;
            }
            if (! $medical && ($keys = self::keys($m, $c['f'])) !== null) {
                $main += $keys;   // settings kept together in one column: the ones that changed
                continue;
            }
            if (empty($c['secret']) && (preg_match(self::SECRET, $c['f']) || ($medical && ! in_array($c['f'], self::SAFE, true)))) {
                $c = ['f' => $c['f'], 'secret' => 1, 'from' => null, 'to' => null];
            }
            if ($m instanceof \App\Payroll\Payroll && $c['f'] === 'status') {
                $paid = fn ($v) => $v === null ? null : ((int) $v ? 'paid' : 'unpaid');
                $c = ['f' => 'status', 'from' => $paid($c['from']), 'to' => $paid($c['to'])];
            } elseif ($m instanceof \App\Payroll\Payroll && $c['f'] === 'payment_method') {
                continue;   // the account's name again
            }
            if (preg_match(self::FOLLOW, $c['f'])) {
                $follow[$c['f']] = $c;
            } else {
                $main[$c['f']] = $c;
            }
        }

        return $main ?: $follow;
    }

    /** A column of settings (JSON): the settings that changed, each before and after. Null: not such a column. */
    protected static function keys(Model $m, string $f): ?array
    {
        $a = $m->getRawOriginal($f);
        $b = $m->getAttributes()[$f] ?? null;
        $json = fn ($v) => is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[');

        return $json($a) || $json($b) ? self::pair($f, $a, $b) : null;
    }

    /** One field, before and after; a column of settings gives one change per setting. */
    protected static function pair(string $f, $from, $to): array
    {
        $read = function ($v) {
            $d = is_string($v) && $v !== '' && ($v[0] === '{' || $v[0] === '[') ? json_decode($v, true) : null;

            return is_array($d) ? $d : null;
        };
        $a = $read($from);
        $b = $read($to);
        $out = [];
        $flat = fn ($v) => $v === null || $v === '' ? null : mb_substr(is_scalar($v) ? (is_bool($v) ? (string) (int) $v : (string) $v) : json_encode($v, JSON_UNESCAPED_UNICODE), 0, 160);
        if ($a === null && $b === null) {
            return [$f => preg_match(self::SECRET, $f) ? ['f' => $f, 'secret' => 1, 'from' => null, 'to' => null] : ['f' => $f, 'from' => $flat($from), 'to' => $flat($to)]];
        }
        if (array_is_list((array) $a) && array_is_list((array) $b)) {
            return [$f => ['f' => $f, 'from' => $flat($a), 'to' => $flat($b)]];
        }
        foreach (array_unique(array_merge(array_keys((array) $a), array_keys((array) $b))) as $k) {
            if ($k === 'appointments_doctor_caps') {   // one limit per doctor: said with the doctor's name
                [$x, $y] = [(array) ($a[$k] ?? []), (array) ($b[$k] ?? [])];
                foreach (array_unique(array_merge(array_keys($x), array_keys($y))) as $u) {
                    if (($x[$u] ?? null) != ($y[$u] ?? null)) {
                        $out[$f . '.' . $k . $u] = ['f' => 'doctor_cap', 'from' => $flat($x[$u] ?? null), 'to' => $flat($y[$u] ?? null), 'of' => AuditTrail::userName($u)];
                    }
                }
                continue;
            }
            [$x, $y] = [$flat($a[$k] ?? null), $flat($b[$k] ?? null)];
            if ($x === $y || (! $x && ! $y) || count($out) >= 30) {
                continue;
            }
            $out[$f . '.' . $k] = preg_match(self::SECRET, (string) $k) ? ['f' => (string) $k, 'secret' => 1, 'from' => null, 'to' => null] : ['f' => (string) $k, 'from' => $x, 'to' => $y];
        }

        return $out;
    }

    protected static function medical(string $c): bool
    {
        return ! empty(self::ROOTS[$c][2]) || ! empty(self::PARTS[$c][2]);
    }

    // ------------------------------------------------------------------ the request is over

    public static function finish($request, $response): void
    {
        self::stop();
        try {
            $act = self::act($request);
            if (! $act || preg_match(self::SKIP_ACTS, $act)) {
                return;
            }
            $get = $request->isMethod('GET');
            if ($get && self::isPage($response)) {
                return;   // a page that was only opened
            }
            if (preg_match(self::QUIET_REGISTER, $request->path())) {
                if (! $get && array_diff(array_keys(self::$tables), self::QUIET)) {
                    $no = (int) $request->route('id') && $request->route('program') ? \App\CareCase::where('id', $request->route('id'))->value('number') : null;
                    $no = $no ?: ((int) $request->route('id') && str_starts_with($request->path(), 'registers/mind/') ? \App\MindFile::where('id', $request->route('id'))->value('number') : null);
                    self::write(null, 'acted', ['act' => 'ConfidentialRegister_save', 'doc' => $no ? ['no' => $no] : null, 'level' => 1]);
                }

                return;
            }
            $lines = self::lines($act);
            if (! $lines && ! self::$done) {
                $tables = $get ? [] : array_values(array_diff(array_keys(self::$tables), self::QUIET, self::quietHits()));
                $changes = self::rawChanges();
                $tables = $changes ? $tables : array_values(array_diff($tables, array_keys(self::$raw)));   // saved again as it was
                if ($tables || in_array($act, self::ALWAYS, true)) {
                    $m = self::subjectOf($request, $tables);
                    $lines[] = self::write($m, 'acted', ['act' => $act, 'tables' => array_slice($tables, 0, 8), 'changes' => $changes, 'level' => max(2, self::actLevel($act)),
                        'doc' => $m ? self::doc($m, self::medical(get_class($m)), 'changed') : null, ]);
                }
            }
            self::attachWarning(array_values(array_filter($lines)));
        } catch (\Throwable $e) {
            self::warn('finish', $e);
        }
        [self::$hits, self::$tables, self::$raw, self::$done, self::$levels, self::$warned] = [[], [], [], [], [], null];
    }

    /** The record a direct change was made on: the one the address names, when its table was written. */
    protected static function subjectOf($request, array $tables): ?Model
    {
        $id = (int) collect(optional($request->route())->parameters() ?? [])->first(fn ($v) => is_numeric($v));
        if (! $id) {
            return null;
        }
        foreach (array_keys(self::ROOTS) as $c) {
            if (in_array((new $c())->getTable(), $tables, true)) {
                $m = $c::find($id);

                return $m && (int) ($m instanceof \App\Business ? $m->id : $m->business_id) === (int) session('user.business_id') ? $m : null;
            }
        }

        return null;
    }

    /** "AdmissionController_discharge" */
    public static function act($request): ?string
    {
        $a = optional($request->route())->getActionName();

        return $a && str_contains($a, '@') ? str_replace('@', '_', class_basename(str_replace('\\', '/', $a))) : null;
    }

    protected static function isPage($response): bool
    {
        return method_exists($response, 'getStatusCode') && $response->getStatusCode() === 200 && str_contains((string) $response->headers->get('Content-Type'), 'text/html');
    }

    /** Touched without saying anything (a balance, a running number): no reason for a line. */
    protected static function quietHits(): array
    {
        $out = [];
        foreach (self::$hits as $h) {
            if ($h['op'] === 'same') {
                $out[] = $h['m']->getTable();
            }
        }

        return $out;
    }

    /** One line per record touched, with its parts; what only moved along is said on the main one. */
    protected static function lines(string $act): array
    {
        $g = [];
        foreach (self::$hits as $h) {
            if ($h['op'] === 'same') {
                continue;
            }
            $c = get_class($h['m']);
            if (isset(self::ROOTS[$c])) {
                $k = $c . ':' . $h['m']->getKey();
                $g[$k] = ['c' => $c, 'm' => $h['m'], 'op' => $h['op'], 'ch' => $h['ch'], 'parts' => $g[$k]['parts'] ?? []];
                continue;
            }
            [$pc, $fk] = self::PARTS[$c];
            $pid = (int) $h['m']->getAttribute($fk);
            $k = $pc . ':' . $pid;
            if (! isset($g[$k])) {
                $p = $pid ? (method_exists($pc, 'bootSoftDeletes') ? $pc::withTrashed()->find($pid) : $pc::find($pid)) : null;
                if (! $p) {
                    continue;
                }
                $g[$k] = ['c' => $pc, 'm' => $p, 'op' => 'changed', 'ch' => [], 'parts' => []];
            }
            $g[$k]['parts'][] = $h;
        }
        $said = [];
        foreach (self::$done as [, $type, $id]) {
            $said[$type . ':' . $id] = 1;
        }
        $g = array_diff_key($g, $said);
        uasort($g, fn ($a, $b) => self::ROOTS[$b['c']][1] <=> self::ROOTS[$a['c']][1]);
        $main = array_filter($g, fn ($x) => self::ROOTS[$x['c']][1] >= 20);
        $minor = array_diff_key($g, $main);
        if (! $main && self::$done) {
            return [];                    // the screen wrote its line: what moved along needs no other
        }
        if (! $main && $minor) {
            $k = array_key_first($minor);
            $main = [$k => $minor[$k]];
            unset($minor[$k]);
        }
        // many of the same at once (a month's pay for everybody, all prices): one line that counts them
        $by = [];
        foreach ($main as $x) {
            $by[$x['c'] . $x['op']][] = $x;
        }
        $out = [];
        $first = true;
        foreach ($by as $set) {
            $many = count($set) > 5;
            foreach ($many ? [$set[0]] : $set as $x) {
                $out[] = self::record($x, $act, $first, $first ? $minor : [], $many ? $set : []);
                $first = false;
            }
        }

        return $out;
    }

    protected static function record(array $x, string $act, bool $lead, array $minor, array $set): ?Activity
    {
        $m = $x['m'];
        $c = $x['c'];
        [$group, , $medical] = self::ROOTS[$c];
        $also = [];
        foreach ($x['parts'] as $h) {
            self::also($also, $h);
        }
        foreach ($minor as $h) {
            self::also($also, $h);
            foreach ($h['parts'] as $p) {
                self::also($also, $p);
            }
        }
        $level = max(self::actLevel($act), $x['op'] === 'deleted' ? (in_array($group, ['setup', 'pressing', 'gym', 'halls'], true) ? 2 : 3) : (in_array($group, ['setup', 'payroll', 'settings', 'user', 'stock'], true) ? 2 : 1));
        $props = ['act' => $act, 'lead' => $lead ? 1 : null, 'changes' => array_merge(array_values($x['ch']), $lead && ! isset(self::$raw['business']) ? self::rawChanges() : []), 'also' => array_values($also), 'doc' => self::doc($m, (bool) $medical, $x['op']), 'level' => $level];
        if ($set) {
            $props['many'] = count($set);
            $props['names'] = $medical ? null : mb_substr(implode(', ', array_filter(array_map(fn ($s) => self::name($s['m']), array_slice($set, 0, 60)))), 0, 900);
            $props['changes'] = [];
        }
        $desc = 'rec_' . $x['op'];
        if ($m instanceof \App\Contact || $m instanceof \App\User || $m instanceof \App\Transaction) {
            // the words these already have
            $desc = ['added' => 'added', 'changed' => 'edited', 'deleted' => $m instanceof \App\Contact ? 'contact_deleted' : 'deleted'][$x['op']];
            unset($props['doc']);
            if ($m instanceof \App\Transaction) {
                $desc = $x['op'] === 'deleted' ? 'sell_deleted' : $desc;
                $names = ['final_total' => 'total', 'transaction_date' => 'date', 'additional_notes' => 'note', 'tax_amount' => 'tax', 'shipping_charges' => 'shipping'];
                $props['changes'] = array_values(array_map(fn ($ch) => ['f' => $names[$ch['f']] ?? $ch['f']] + $ch, array_filter($props['changes'], fn ($ch) => ! preg_match('/^(created_from|recur|is_|import|total_before_tax)/', $ch['f']))));
                if ($x['op'] === 'changed' && ! $props['changes']) {
                    return null;
                }
            }
            $had = $props['changes'];
            unset($props['changes']);
            $props = AuditTrail::enrich($m, $desc, $props + ($m instanceof \App\Transaction ? ['changes' => $had] : []));
            if (empty($props['changes']) && $had) {
                $props['changes'] = $had;
            }
        }

        return self::write($m, $desc, $props);
    }

    /** "3 prescription lines added", "Visit: status waiting → seen" */
    protected static function also(array &$also, array $h): void
    {
        $c = get_class($h['m']);
        $name = self::medical($c) || $h['m'] instanceof \App\Payroll\PayrollTaxLine ? null : self::name($h['m']);
        $k = $c . $h['op'] . ($h['op'] === 'changed' ? $h['m']->getKey() : '');
        if (! isset($also[$k])) {
            if (count($also) >= 12) {
                return;
            }
            $also[$k] = array_filter(['op' => $h['op'], 'c' => class_basename($c), 'n' => 0, 'ch' => array_slice(array_values($h['ch']), 0, 6), 'names' => []]);
            $also[$k]['n'] = 0;
        }
        $also[$k]['n']++;
        if ($name && count($also[$k]['names'] ?? []) < 8 && ! in_array($name, $also[$k]['names'] ?? [], true)) {
            $also[$k]['names'][] = $name;
        }
    }

    /** What the record is: its number, whose it is, where, how much. */
    protected static function doc(Model $m, bool $medical, string $op): array
    {
        $a = $m->getAttributes();
        $contact = $a['contact_id'] ?? ($a['mother_contact_id'] ?? null);
        $who = $contact ? AuditTrail::nameOf('contacts', $contact) : null;
        $guest = $a['guest_name'] ?? ($a['deceased_name'] ?? ($a['occupant'] ?? null));
        if (! $who && str_starts_with(get_class($m), 'App\Payroll\\') && ! empty($a['user_id'])) {
            $who = AuditTrail::userName($a['user_id']);
        }
        $loc = $a['location_id'] ?? null;
        $total = $a['total'] ?? ($a['net_salary'] ?? ($a['amount'] ?? null));
        if ($m instanceof \App\SocialCase) {
            $total = $m->status === 'approved' ? (float) $m->reduction + (float) $m->sponsor_amount : (float) $m->ask_reduction + (float) $m->ask_sponsor;
        }

        return array_filter(['no' => self::number($a), 'contact' => $who ?: ($guest ?: ($medical ? null : self::name($m))), 'contact_id' => $contact, 'location' => $loc ? AuditTrail::nameOf('business_locations', $loc) : null,
            'when' => $m instanceof \App\ClinicAppointment ? trim(substr((string) ($a['date'] ?? ''), 0, 10) . ' ' . substr((string) ($a['start_time'] ?? ''), 0, 8)) : null,
            'month' => isset($a['salary_month']) ? substr((string) $a['salary_month'], 0, 7) : null, 'total' => is_numeric($total) && (float) $total != 0 ? (float) $total : null,
            'by' => ! empty($a['created_by']) && $op !== 'added' ? AuditTrail::userName($a['created_by']) : null, 'recorded' => $op !== 'added' ? substr((string) ($a['created_at'] ?? ''), 0, 16) : null,
        ], fn ($v) => $v !== null && $v !== '');
    }

    protected static function number(array $a): ?string
    {
        foreach (['ref_no', 'reference_no', 'ticket_no', 'member_no', 'slip_no', 'number', 'code'] as $f) {
            if (! empty($a[$f]) && is_scalar($a[$f])) {
                return (string) $a[$f];
            }
        }

        return null;
    }

    protected static function name(Model $m): ?string
    {
        $a = $m->getAttributes();
        if ($m instanceof \App\PressingPrice) {
            return implode(' · ', array_filter([AuditTrail::nameOf('pressing_items', $a['item_id'] ?? null), AuditTrail::nameOf('pressing_services', $a['service_id'] ?? null)])) ?: null;
        }
        foreach (['name', 'title', 'heading', 'bed_number', 'slot_number', 'description', 'tag', 'kind'] as $f) {
            if (! empty($a[$f]) && is_scalar($a[$f])) {
                return mb_substr((string) $a[$f], 0, 80) . (isset($a['amount']) && is_numeric($a['amount']) && $f !== 'name' ? ' ' . number_format((float) $a['amount'], 0, '.', ',') : '');
            }
        }
        if (! empty($a['user_id']) && str_starts_with(get_class($m), 'App\Payroll\\')) {
            return AuditTrail::userName($a['user_id']);
        }

        return isset($a['number']) ? (string) $a['number'] : null;
    }

    /** What the action's own name says: undoing money or a result is to check, cancelling is worth knowing. */
    protected static function actLevel(string $act): int
    {
        $m = explode('_', $act, 2)[1] ?? '';
        if (preg_match('/void|refund|amend|unpay|delete|destroy|unbill|notDeceased/i', $m)) {
            return 3;
        }

        return preg_match('/cancel|correct|discount|revoke|repair|heal|undo|^move$|letThrough|reopen|removeItem|noShow|decline|^price|saveSettings|^settings$/i', $m) ? 2 : 1;
    }

    protected static function write(?Model $m, string $desc, array $props): ?Activity
    {
        $bid = ($m ? ($m instanceof \App\Business ? $m->id : $m->business_id) : null) ?: (session('user.business_id') ?: optional(auth()->user())->business_id);
        if (! $bid) {
            return null;
        }
        if (! auth()->check() && ($patient = auth('patient')->user())) {
            $props['portal'] = trim((string) $patient->name);
        }
        $a = activity();
        if ($m) {
            $a->performedOn($m);
        }
        $a = $a->withProperties(array_filter($props, fn ($v) => $v !== null && $v !== [] && $v !== ''))->log($desc);
        $a->business_id = $bid;
        $a->save();

        return $a;
    }

    /** Gone ahead despite a warning: on the line of what was saved, whoever wrote it. */
    protected static function attachWarning(array $lines): void
    {
        if (! self::$warned) {
            return;
        }
        $a = $lines[0] ?? (self::$done ? Activity::find(self::$done[0][0]) : null);
        if (! $a) {
            return;
        }
        $p = collect($a->properties)->toArray();
        $p['warned'] = array_filter(self::$warned);
        $p['level'] = max(2, (int) ($p['level'] ?? 1));
        $a->properties = $p;
        $a->save();
    }

    /** The classes of a kind of record, for the filter. */
    public static function classes(string $group): array
    {
        return array_keys(array_filter(self::ROOTS, fn ($r) => $r[0] === $group));
    }

    protected static function warn(string $where, \Throwable $e): void
    {
        \Illuminate\Support\Facades\Log::warning('audit sweep, ' . $where . ': ' . $e->getMessage() . ' ' . basename($e->getFile()) . ':' . $e->getLine());
    }
}
