<?php

namespace App\Http\Controllers;

use App\Business;
use App\Utils\ClinicSettings;
use Illuminate\Http\Request;

/**
 * Clinic settings page (hospital module): how this clinic runs. Values live in
 * business.hospital_settings through App\Utils\ClinicSettings; the file number
 * prefix and the default consultation / morgue fees keep their own business
 * columns.
 */
class ClinicSettingsController extends Controller
{
    private function authorizeAccess()
    {
        $enabled_modules = request()->session()->get('business.enabled_modules', []);
        if (! is_array($enabled_modules) || ! in_array('hospital', $enabled_modules)) {
            abort(404);
        }
        if (! auth()->user()->can('clinic_settings.manage')) {
            abort(403, 'Unauthorized action.');
        }
    }

    public function index()
    {
        $this->authorizeAccess();

        $business_id = request()->session()->get('user.business_id');
        $business = Business::findOrFail($business_id, ['id', 'name', 'slug', 'hospital_file_prefix', 'hospital_file_counter', 'consultation_fee', 'morgue_daily_fee']);
        $settings = ClinicSettings::all($business_id);

        $prefix = $business->hospital_file_prefix ?: 'PMI';
        $next_file_number = $prefix.'-'.str_pad(($business->hospital_file_counter ?? 0) + 1, 4, '0', STR_PAD_LEFT);

        $admins = \App\Utils\ClinicQueue::admins($business_id);
        $doctors = \App\Utils\ClinicQueue::doctors($business_id);
        $doctor_specialties = \App\Utils\ClinicDoctors::specialties(array_keys($doctors));
        // staff listed as doctors through their role ("Receives patients"), with the role's name
        $role_doctors = [];
        foreach (array_diff_key($doctors, $admins) as $doc_id => $doc_name) {
            $roles = \App\User::find($doc_id)?->getRoleNames()->map(fn ($r) => preg_replace('/#\d+$/', '', $r))->implode(', ');
            $role_doctors[$doc_id] = [$doc_name, $roles];
        }
        $specialty_choices = \App\Utils\ClinicDoctors::choices($business_id);

        return view('clinic.settings', compact('business', 'settings', 'next_file_number', 'admins', 'doctors', 'doctor_specialties', 'specialty_choices', 'role_doctors'));
    }

    public function update(Request $request)
    {
        $this->authorizeAccess();

        $request->validate([
            'hospital_file_prefix' => ['required', 'string', 'max:20', 'regex:/^[A-Za-z0-9]+$/'],
            'consultation_fee' => 'nullable|string|max:30',
            'morgue_daily_fee' => 'nullable|string|max:30',
            'report_fee' => 'nullable|string|max:30',
            'plan_fixed_day' => 'nullable|integer|min:1|max:28',
            'plan_grace_days' => 'nullable|integer|min:0|max:60',
            'portal_idle_minutes' => 'nullable|integer|min:5|max:240',
            'appointments_days_ahead' => 'nullable|integer|min:1|max:180',
            'appointments_min_notice_hours' => 'nullable|integer|min:0|max:72',
            'appointments_daily_cap' => 'nullable|integer|min:0|max:100',
            'whatsapp_country_code' => 'nullable|regex:/^\+?\d{1,4}$/',
            'public_slug' => 'nullable|string|max:150',
            'public_map_lat' => 'nullable|numeric|between:-90,90',
            'public_map_lng' => 'nullable|numeric|between:-180,180',
        ]);

        $business_id = $request->session()->get('user.business_id');

        // PosInnova: "3 times a day" must hold three hours (App\Utils\MedicineTimes)
        foreach ((array) $request->input('medicine_hours', []) as $k => $text) {
            if (isset(\App\Utils\MedicineTimes::DEFAULTS[$k]) && count(\App\Utils\MedicineTimes::clean($text)) !== \App\Utils\MedicineTimes::needs($k)) {
                return redirect()->action([self::class, 'index'])->withInput()->with('status', ['success' => 0, 'msg' => __('medchart.set_wrong',
                    ['what' => __('medchart.set_'.$k), 'n' => \App\Utils\MedicineTimes::needs($k), 'ex' => \App\Utils\MedicineTimes::DEFAULTS[$k]])]);
            }
        }

        $update = ['hospital_file_prefix' => strtoupper($request->input('hospital_file_prefix'))];
        foreach (['consultation_fee', 'morgue_daily_fee'] as $fee) {
            if ($request->has($fee)) {
                $update[$fee] = $this->num_uf($request->input($fee));
            }
        }
        // the public-page slug lives on the business row (indexed for /c/{slug} lookup)
        if ($request->has('public_slug')) {
            $slug = \Illuminate\Support\Str::slug((string) $request->input('public_slug'));
            if ($slug === '') {
                // emptied: the old name stays (the staff sign-in page /b/{slug} uses it too; the page has its own switch)
            } elseif (! \App\Business::where('slug', $slug)->where('id', '!=', $business_id)->exists()) {
                $update['slug'] = $slug;
            } else {
                return redirect()->action([self::class, 'index'])->with('status', ['success' => 0, 'msg' => __('clinic.public_slug_taken')]);
            }
        }
        Business::where('id', $business_id)->update($update);

        $input = $request->only([
            'pay_first', 'plan_billing_anchor', 'plan_fixed_day', 'plan_grace_days', 'plan_unpaid_rule', 'insurance_covers_plans',
            'appointments_enabled', 'appointments_portal', 'appointments_days_ahead', 'appointments_min_notice_hours', 'appointments_booked_first',
            'appointments_approval', 'appointments_daily_cap', 'appointments_whatsapp_bot', 'whatsapp_country_code',
            'public_page_enabled', 'public_tagline', 'public_description', 'public_map_lat', 'public_map_lng', 'public_doctors',
            'sections', 'portal_enabled', 'portal_idle_minutes', 'portal_consultation_detail',
            // inpatient billing (only when the form shows them: missing keys keep what is stored)
            'bed_day_rule', 'discharge_needs_payment', 'morgue_release_needs_payment',
            'icd_required', 'medicine_hours', 'blood_fees', 'blood_min', 'fluid_day_starts', 'fluid_drops_ml',
            // the registers
            'vaccine_on', 'vaccine_fees',
        ]);
        $off = ClinicSettings::get($business_id, 'vaccine_off');
        if ($request->has('registers_shown')) {
            $input['certificate_fee'] = $this->num_uf($request->input('certificate_fee'));
            // only people who work here
            $input['hiv_people'] = \App\User::where('business_id', $business_id)->whereIn('id', array_map('intval', (array) $request->input('hiv_people', [])))->pluck('id')->all();
            $input['mind_people'] = \App\User::where('business_id', $business_id)->whereIn('id', array_map('intval', (array) $request->input('mind_people', [])))->pluck('id')->all();
            $input['vaccine_on'] = (array) $request->input('vaccine_on', []);
        }
        $input['report_fee'] = $this->num_uf($request->input('report_fee'));
        if ($request->has('emergency_fee')) {
            $input['emergency_fee'] = $this->num_uf($request->input('emergency_fee'));
        }
        if ($request->has('outside_slip_fee')) {
            $input['outside_slip_fee'] = $this->num_uf($request->input('outside_slip_fee'));
        }
        // only real Admins of this business can be ticked as also seeing patients
        $input['admin_doctors'] = array_values(array_intersect(
            array_map('intval', (array) $request->input('admin_doctors', [])),
            array_keys(\App\Utils\ClinicQueue::admins($business_id))
        ));
        ClinicSettings::save($business_id, $input);
        if (array_diff($off, ClinicSettings::get($business_id, 'vaccine_off')) || array_diff(ClinicSettings::get($business_id, 'vaccine_off'), $off)) {
            \App\Utils\Vaccines::refreshAll($business_id);   // another calendar: other days due
        }

        // doctors' specialties live on each doctor's user row, not in the settings JSON
        if ($request->has('doctor_specialty')) {
            $doctor_ids = array_keys(\App\Utils\ClinicQueue::doctors($business_id));
            $now = \App\Utils\ClinicDoctors::specialties($doctor_ids);
            foreach ((array) $request->input('doctor_specialty') as $doc_id => $value) {
                $doc_id = (int) $doc_id;
                if (! in_array($doc_id, $doctor_ids, true)) {
                    continue;
                }
                $value = trim((string) $value);
                if (\App\Utils\ClinicDoctors::fold($value) !== \App\Utils\ClinicDoctors::fold($now[$doc_id] ?? '')) {
                    \App\Utils\ClinicDoctors::set($business_id, $doc_id, $value, auth()->id());
                }
            }
        }

        return redirect()->action([self::class, 'index'])
            ->with('status', ['success' => 1, 'msg' => __('clinic.settings_saved')]);
    }

    private function num_uf($value)
    {
        return app(\App\Utils\Util::class)->num_uf($value ?? 0);
    }
}
