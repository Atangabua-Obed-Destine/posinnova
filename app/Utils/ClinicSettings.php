<?php

namespace App\Utils;

use App\Business;

/**
 * The Clinic settings page (hospital module), read in one place.
 *
 * Stored as JSON in business.hospital_settings; anything missing falls back to
 * DEFAULTS, so a business that never opened the page behaves exactly as before
 * (every hospital section on, pay after the doctor, portal on).
 *
 * The file number prefix and the default consultation / morgue fees keep their
 * own existing business columns and are read from there.
 */
class ClinicSettings
{
    const DEFAULTS = [
        // Reception
        'pay_first' => false,              // true: a visit reaches the doctor only once its fee is paid
        'admin_doctors' => [],             // Admin users who also see patients (Admins pass every permission check, so they are not doctors by default)
        // Monthly plans
        'plan_billing_anchor' => 'start',  // 'start' = each patient's start date, 'fixed' = one day for everyone
        'plan_fixed_day' => 1,             // 1-28, used when anchor = fixed
        'plan_grace_days' => 0,            // an unpaid period still covers visits this many days
        'plan_unpaid_rule' => 'charge',    // after grace: 'charge' per-visit fee | 'block' check-in | 'cover' anyway
        // Appointments
        'appointments_enabled' => true,
        'appointments_portal' => true,     // patients may ask for a slot from the portal (reception confirms)
        'appointments_days_ahead' => 30,   // how far ahead the portal offers slots
        'appointments_min_notice_hours' => 2, // the portal offers no slot starting sooner than this
        'appointments_booked_first' => true, // booked patients are seen before walk-ins in the doctor queue
        'appointments_approval' => 'reception', // who is loudly alerted to approve a booking request: 'reception' | 'doctor' | 'both'
        'appointments_daily_cap' => 0,     // most appointments a doctor takes in a day (0 = no limit); blocks online booking only, reception may override
        'appointments_doctor_caps' => [],  // per-doctor override of the daily cap, [user_id => n]
        'appointments_whatsapp_bot' => false, // patients may book over the clinic WhatsApp number (the chat bot)
        // Public clinic page (/c/{slug}): a shareable page with the clinic's doctors and open slots
        'public_page_enabled' => false,    // the page is live (a slug on the business is also required)
        'public_tagline' => '',            // a short line under the clinic name
        'public_description' => '',         // a paragraph about the clinic
        'public_map_lat' => null,           // map pin
        'public_map_lng' => null,
        'public_doctors' => [],            // which doctor user_ids to show (empty = all with hours)
        'whatsapp_country_code' => '237',  // added to local numbers in WhatsApp reminder links
        // Insurance
        'insurance_covers_plans' => false, // true: an insured patient's monthly plan invoice is split with the insurer too
        // Hospital sections shown in the menu (a consultation centre turns these off)
        'sections' => ['wards' => true, 'theatre' => true, 'maternity' => true, 'morgue' => true, 'imaging' => true, 'departments' => true, 'blood' => true, 'registers' => true, 'campaigns' => true],
        // Patient portal
        'portal_enabled' => true,
        'portal_idle_minutes' => 30,       // signed out after this long without activity
        'portal_consultation_detail' => 'diagnosis', // 'diagnosis' only, or 'full' notes
        // Printing: the prescription is free; the full consultation report costs this (0 = free)
        'report_fee' => 0,
        // Inpatient billing (App\Utils\AdmissionBill)
        'bed_day_rule' => 'nights',        // 'nights': each night spent (a same-day stay counts one) | 'days': each calendar day begun
        'discharge_needs_payment' => true, // discharge only when the stay is paid, or by someone allowed to leave a balance (with a reason)
        'morgue_release_needs_payment' => true, // the same for releasing a body
        'medicine_hours' => [],            // the hours of the medicine rounds, ['3' => '06:00, 14:00, 22:00'...]; empty = App\Utils\MedicineTimes::DEFAULTS
        // The fluid balance chart (App\Utils\FluidBalance): the hour its day begins and ends (the balance is made then); drops in one ml of the usual giving set
        'fluid_day_starts' => 7,
        'fluid_drops_ml' => 20,
        // The family planning clinic (App\Utils\FamilyPlanning): the ward cupboard its methods are given from (none: not from stock)
        'fp_ward_id' => null,
        // The labour ward (App\Utils\Partograph): the ward cupboard oxytocin and the delivery medicines come from (none: the ward she is admitted in)
        'labour_ward_id' => null,
        // operations (App\Utils\TheatreCosts): the theatre's cupboard, who brings the kit, the deposit asked (% of the estimate), a word when it is missing
        'theatre_ward_id' => null, 'theatre_kit_mode' => 'family', 'theatre_deposit_pct' => 50, 'theatre_deposit_ask' => false,
        // what the staff earns on an operation (App\Utils\StaffShares): owed when done | paid | part, the items the hospital paid for taken off first, each person sees their own
        'share_on' => false, 'share_when' => 'done', 'share_less_items' => false, 'share_show' => true,
        // before an operation (App\Utils\SurgeryPlan): the anaesthetist's visit missing: off | say | ask a reason; good for so many days; its price; hours without
        // food and water; hours to come before; the hospital's own lines on the patient's sheet
        'anv_need' => 'say', 'anv_days' => 30, 'anv_fee' => 0, 'anv_food' => 6, 'anv_water' => 2, 'anv_arrive' => 2, 'anv_words' => '',
        // the pieces taken in an operation (App\Utils\TissueCare): days a laboratory elsewhere usually takes
        'tissue_days' => 21,
        // the sets of instruments (App\Utils\SterileCare): days a closed pack stays sterile
        'sterile_days' => 21,
        // the wound after an operation (App\Utils\WoundCare): followed, asked at 14 days too, the hospital's own advice on the sheet
        'wound_on' => 1, 'wound_14' => 0, 'wound_words' => '',
        // oxygen (App\Utils\OxygenCare): how it is billed and its price, warned with fewer full bottles than, so many minutes before a bottle ends, checked every so many hours
        'oxy_bill' => 'none', 'oxy_price' => 0, 'oxy_low' => 2, 'oxy_warn' => 60, 'oxy_every' => 4,
        // Emergency (App\Utils\ClinicEmergency): the fee of an emergency visit; 0 = the consultation price
        'emergency_fee' => 0,
        // Tests and scans done in another facility (App\Utils\OutsideTests): a fee for the request slip; 0 = free
        'outside_slip_fee' => 0,
        // The blood bank (App\Utils\BloodBank): the price of a bag, ['whole' => ['full' => 25000, 'less' => 15000]...] (less: when the family gave), and from how few bags of a group the stock is said to be low
        'blood_fees' => [],
        'blood_min' => 2,
        // The registers (App\Utils\Registers): who keeps the HIV register, named one by one (nobody else opens it); the price of an accident certificate (0: free);
        // the doses of the calendar this district does not give; the price of the vaccines that are not free ['rabies' => 8000..]
        'hiv_people' => [],
        'mind_people' => [],                                     // mental health (App\Utils\MindCare): the same rule
        'certificate_fee' => 0,
        'vaccine_off' => ['rota.3', 'ipv.2'],
        'vaccine_fees' => [],
        'icd_required' => false,           // finishing a consultation needs an ICD-10 coded diagnosis (App\Utils\ClinicIcd10)
    ];

    const SECTIONS = ['wards', 'theatre', 'maternity', 'morgue', 'imaging', 'departments', 'blood', 'registers', 'campaigns'];

    private static $cache = [];

    /**
     * All settings for a business, defaults filled in.
     */
    public static function all($business_id)
    {
        if (empty($business_id)) {
            return self::DEFAULTS;
        }
        if (! isset(self::$cache[$business_id])) {
            $raw = Business::where('id', $business_id)->value('hospital_settings');
            self::$cache[$business_id] = self::merge(json_decode((string) $raw, true) ?: []);
        }

        return self::$cache[$business_id];
    }

    public static function get($business_id, $key)
    {
        $all = self::all($business_id);

        return $all[$key] ?? (self::DEFAULTS[$key] ?? null);
    }

    /**
     * Is a hospital section (wards, theatre, maternity, morgue) switched on?
     */
    public static function sectionOn($business_id, $section)
    {
        $sections = self::get($business_id, 'sections');

        return ! empty($sections[$section]);
    }

    /**
     * Validate and save the settings page. Unknown keys are dropped, values
     * are coerced to their type and clamped to their allowed range.
     */
    public static function save($business_id, array $input)
    {
        $s = self::DEFAULTS;
        $s['pay_first'] = ! empty($input['pay_first']);
        $s['admin_doctors'] = array_values(array_unique(array_filter(array_map('intval', (array) ($input['admin_doctors'] ?? [])))));
        $s['plan_billing_anchor'] = in_array($input['plan_billing_anchor'] ?? '', ['start', 'fixed']) ? $input['plan_billing_anchor'] : 'start';
        $s['plan_fixed_day'] = max(1, min(28, (int) ($input['plan_fixed_day'] ?? 1)));
        $s['plan_grace_days'] = max(0, min(60, (int) ($input['plan_grace_days'] ?? 0)));
        $s['plan_unpaid_rule'] = in_array($input['plan_unpaid_rule'] ?? '', ['charge', 'block', 'cover']) ? $input['plan_unpaid_rule'] : 'charge';
        $s['insurance_covers_plans'] = ! empty($input['insurance_covers_plans']);
        $s['appointments_enabled'] = ! empty($input['appointments_enabled']);
        $s['appointments_portal'] = ! empty($input['appointments_portal']);
        $s['appointments_days_ahead'] = max(1, min(180, (int) ($input['appointments_days_ahead'] ?? 30)));
        $s['appointments_min_notice_hours'] = max(0, min(72, (int) ($input['appointments_min_notice_hours'] ?? 2)));
        $s['appointments_booked_first'] = ! empty($input['appointments_booked_first']);
        $s['appointments_approval'] = in_array($input['appointments_approval'] ?? '', ['reception', 'doctor', 'both']) ? $input['appointments_approval'] : 'reception';
        $s['appointments_daily_cap'] = max(0, min(100, (int) ($input['appointments_daily_cap'] ?? 0)));
        // the per-doctor cap map is edited on the hours page, not this form: keep what is
        // stored unless this save explicitly carries the map (array_key_exists, so [] can clear it)
        $s['appointments_doctor_caps'] = array_key_exists('appointments_doctor_caps', $input)
            ? self::cleanCaps($input['appointments_doctor_caps'])
            : self::get($business_id, 'appointments_doctor_caps');
        $s['appointments_whatsapp_bot'] = ! empty($input['appointments_whatsapp_bot']);
        $s['public_page_enabled'] = ! empty($input['public_page_enabled']);
        $s['public_tagline'] = mb_substr(trim((string) ($input['public_tagline'] ?? '')), 0, 150);
        $s['public_description'] = mb_substr(trim((string) ($input['public_description'] ?? '')), 0, 2000);
        $s['public_map_lat'] = isset($input['public_map_lat']) && is_numeric($input['public_map_lat']) ? (float) $input['public_map_lat'] : null;
        $s['public_map_lng'] = isset($input['public_map_lng']) && is_numeric($input['public_map_lng']) ? (float) $input['public_map_lng'] : null;
        // the public-doctors map is edited on its own control; keep what is stored unless this save carries it
        $s['public_doctors'] = array_key_exists('public_doctors', $input)
            ? array_values(array_unique(array_filter(array_map('intval', (array) $input['public_doctors']))))
            : self::get($business_id, 'public_doctors');
        $cc = preg_replace('/\D+/', '', (string) ($input['whatsapp_country_code'] ?? ''));
        $s['whatsapp_country_code'] = substr($cc, 0, 4);
        foreach (self::SECTIONS as $sec) {
            $s['sections'][$sec] = ! empty($input['sections'][$sec]);
        }
        $s['portal_enabled'] = ! empty($input['portal_enabled']);
        $s['portal_idle_minutes'] = max(5, min(240, (int) ($input['portal_idle_minutes'] ?? 30)));
        $s['portal_consultation_detail'] = ($input['portal_consultation_detail'] ?? '') === 'full' ? 'full' : 'diagnosis';
        $s['report_fee'] = max(0, round((float) ($input['report_fee'] ?? 0), 4));
        // inpatient billing: kept as stored when this save does not carry them
        $s['bed_day_rule'] = array_key_exists('bed_day_rule', $input) ? (($input['bed_day_rule'] ?? '') === 'days' ? 'days' : 'nights') : self::get($business_id, 'bed_day_rule');
        $s['emergency_fee'] = array_key_exists('emergency_fee', $input) ? max(0, round((float) ($input['emergency_fee'] ?? 0), 4)) : (float) self::get($business_id, 'emergency_fee');
        $s['outside_slip_fee'] = array_key_exists('outside_slip_fee', $input) ? min(1000000, max(0, round((float) ($input['outside_slip_fee'] ?? 0), 4))) : (float) self::get($business_id, 'outside_slip_fee');
        $s['blood_min'] = array_key_exists('blood_min', $input) ? max(0, min(50, (int) $input['blood_min'])) : (int) self::get($business_id, 'blood_min');
        $s['blood_fees'] = (array) self::get($business_id, 'blood_fees');
        if (is_array($input['blood_fees'] ?? null)) {
            foreach (array_keys(BloodBank::PRODUCTS) as $k) {
                $v = fn ($x) => trim((string) ($input['blood_fees'][$k][$x] ?? '')) === '' ? null : min(10000000, max(0, round((float) (new Util())->num_uf($input['blood_fees'][$k][$x]), 4)));
                $s['blood_fees'][$k] = ['full' => $v('full') ?? 0, 'less' => $v('less')];
            }
        }
        $s['certificate_fee'] = array_key_exists('certificate_fee', $input) ? min(1000000, max(0, round((float) ($input['certificate_fee'] ?? 0), 4))) : (float) self::get($business_id, 'certificate_fee');
        $s['hiv_people'] = array_key_exists('hiv_people', $input) ? array_values(array_unique(array_filter(array_map('intval', (array) $input['hiv_people'])))) : (array) self::get($business_id, 'hiv_people');
        $s['mind_people'] = array_key_exists('mind_people', $input) ? array_values(array_unique(array_filter(array_map('intval', (array) $input['mind_people'])))) : (array) self::get($business_id, 'mind_people');
        $s['vaccine_off'] = array_key_exists('vaccine_on', $input) ? array_values(array_diff(Vaccines::CAN_BE_OFF, array_map('strval', (array) $input['vaccine_on']))) : (array) self::get($business_id, 'vaccine_off');
        $s['vaccine_fees'] = (array) self::get($business_id, 'vaccine_fees');
        if (is_array($input['vaccine_fees'] ?? null)) {
            foreach (array_keys(Vaccines::COURSES) as $k) {
                $s['vaccine_fees'][$k] = min(1000000, max(0, round((float) (new Util())->num_uf($input['vaccine_fees'][$k] ?? 0), 4)));
            }
        }
        $s['medicine_hours'] = (array) self::get($business_id, 'medicine_hours');
        if (is_array($input['medicine_hours'] ?? null)) {
            foreach (array_keys(MedicineTimes::DEFAULTS) as $k) {
                $hours = MedicineTimes::clean($input['medicine_hours'][$k] ?? '');
                if (count($hours) === MedicineTimes::needs($k)) {
                    $s['medicine_hours'][$k] = implode(', ', $hours);
                }
            }
        }
        $s['fluid_day_starts'] = array_key_exists('fluid_day_starts', $input) ? max(0, min(23, (int) $input['fluid_day_starts'])) : (int) self::get($business_id, 'fluid_day_starts');
        $s['fluid_drops_ml'] = array_key_exists('fluid_drops_ml', $input) && in_array((int) $input['fluid_drops_ml'], [15, 20], true) ? (int) $input['fluid_drops_ml'] : (int) self::get($business_id, 'fluid_drops_ml');
        $s['fp_ward_id'] = array_key_exists('fp_ward_id', $input) ? ((int) $input['fp_ward_id'] ?: null) : self::get($business_id, 'fp_ward_id');
        $s['labour_ward_id'] = array_key_exists('labour_ward_id', $input) ? ((int) $input['labour_ward_id'] ?: null) : self::get($business_id, 'labour_ward_id');
        foreach (['theatre_ward_id', 'theatre_kit_mode', 'theatre_deposit_pct', 'theatre_deposit_ask', 'share_on', 'share_when', 'share_less_items', 'share_show', 'anv_need', 'anv_days', 'anv_fee', 'anv_food', 'anv_water', 'anv_arrive', 'anv_words', 'tissue_days', 'sterile_days', 'wound_on', 'wound_14', 'wound_words', 'oxy_bill', 'oxy_price', 'oxy_low', 'oxy_warn', 'oxy_every'] as $k) { // set on their own pages (Theatre > Money and kits, Shares, Before surgery, Pieces taken, Instruments, Wounds; Oxygen)
            $s[$k] = self::get($business_id, $k);
        }
        foreach (['discharge_needs_payment', 'morgue_release_needs_payment', 'icd_required'] as $k) {
            $s[$k] = array_key_exists($k, $input) ? ! empty($input[$k]) : (bool) self::get($business_id, $k);
        }

        Business::where('id', $business_id)->update(['hospital_settings' => json_encode($s)]);
        unset(self::$cache[$business_id]);

        return $s;
    }

    /** Some settings only, without disturbing any other (keys of DEFAULTS). */
    public static function put($business_id, array $some)
    {
        $all = array_merge(self::all($business_id), $some);
        Business::where('id', $business_id)->update(['hospital_settings' => json_encode($all)]);
        unset(self::$cache[$business_id]);
    }

    /** The family planning cupboard (a ward id, or null), without disturbing any other setting. */
    /** The labour ward's cupboard (App\Utils\Partograph::ward). */
    public static function setLabourWard($business_id, $ward_id)
    {
        $all = self::all($business_id);
        $all['labour_ward_id'] = (int) $ward_id ?: null;
        Business::where('id', $business_id)->update(['hospital_settings' => json_encode($all)]);
        unset(self::$cache[$business_id]);

        return $all['labour_ward_id'];
    }

    public static function setFpWard($business_id, $ward_id)
    {
        $all = self::all($business_id);
        $all['fp_ward_id'] = (int) $ward_id ?: null;
        Business::where('id', $business_id)->update(['hospital_settings' => json_encode($all)]);
        unset(self::$cache[$business_id]);

        return $all['fp_ward_id'];
    }

    /** Normalise a [user_id => max-per-day] map: positive ints only, 0/blank dropped. */
    private static function cleanCaps($caps)
    {
        $out = [];
        foreach ((array) $caps as $uid => $n) {
            $uid = (int) $uid;
            $n = max(0, min(100, (int) $n));
            if ($uid > 0 && $n > 0) {
                $out[$uid] = $n;
            }
        }

        return $out;
    }

    /**
     * Set (or clear, with 0) one doctor's daily-cap override without disturbing
     * any other setting. Used by the per-doctor field on the hours page.
     */
    public static function setDoctorCap($business_id, $doctor_id, $n)
    {
        $caps = self::cleanCaps(self::get($business_id, 'appointments_doctor_caps'));
        $doctor_id = (int) $doctor_id;
        $n = max(0, min(100, (int) $n));
        if ($n > 0) {
            $caps[$doctor_id] = $n;
        } else {
            unset($caps[$doctor_id]);
        }
        $all = self::all($business_id);
        $all['appointments_doctor_caps'] = $caps;
        Business::where('id', $business_id)->update(['hospital_settings' => json_encode($all)]);
        unset(self::$cache[$business_id]);

        return $caps;
    }

    public static function forget($business_id = null)
    {
        if ($business_id === null) {
            self::$cache = [];
        } else {
            unset(self::$cache[$business_id]);
        }
    }

    private static function merge(array $stored)
    {
        $s = array_merge(self::DEFAULTS, array_intersect_key($stored, self::DEFAULTS));
        $s['sections'] = array_merge(self::DEFAULTS['sections'], is_array($stored['sections'] ?? null) ? $stored['sections'] : []);
        if (is_array($stored['sections'] ?? null) && ! array_key_exists('blood', $stored['sections'])) {
            $s['sections']['blood'] = ! empty($s['sections']['wards']); // saved before the blood bank existed: for those who have beds
        }
        if (is_array($stored['sections'] ?? null) && ! array_key_exists('registers', $stored['sections'])) {
            $s['sections']['registers'] = ! empty($s['sections']['wards']) || ! empty($s['sections']['maternity']); // the same for the registers
        }

        return $s;
    }
}
