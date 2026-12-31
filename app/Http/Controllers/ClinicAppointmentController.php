<?php

namespace App\Http\Controllers;

use App\ClinicAppointment;
use App\ClinicDoctorDayOff;
use App\ClinicDoctorHour;
use App\ClinicVisitWait;
use App\Utils\ClinicAppointments;
use App\Utils\ClinicDoctors;
use App\Utils\ClinicQueue;
use App\Utils\ClinicSettings;
use App\Utils\VisitingDays;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Appointments (clinic): the day's diary per doctor, the upcoming list, booking,
 * confirming patients' requests from the portal, moving a booking to another
 * slot, reminders by WhatsApp link, and the doctors' consulting hours.
 *
 * appointment.view sees every doctor's diary; appointment.manage books,
 * confirms, moves, cancels and sends reminders for every doctor;
 * appointment.manage_own lets a doctor see and do the same on their own
 * appointments only. clinic_schedule.manage sets every doctor's hours and days
 * off, clinic_schedule.manage_own a doctor's own. See ClinicAppointments::access.
 * Checking a booked patient in goes through the normal check-in screen
 * (visits/create?appointment_id=...).
 */
class ClinicAppointmentController extends Controller
{
    private function hospitalOn()
    {
        $enabled_modules = request()->session()->get('business.enabled_modules', []);
        if (! is_array($enabled_modules) || ! in_array('hospital', $enabled_modules)) {
            abort(404);
        }
    }

    private function access()
    {
        return ClinicAppointments::access(request()->session()->get('user.business_id'), auth()->user());
    }

    private function authorizeView()
    {
        $this->hospitalOn();
        $access = $this->access();
        if (! $access['see']) {
            abort(403, 'Unauthorized action.');
        }

        return $access;
    }

    /** The user may act on this doctor's appointments, or 403. */
    private function authorizeFor($doctor_id)
    {
        $this->hospitalOn();
        $access = $this->access();
        if (! ClinicAppointments::mayManage($access, $doctor_id)) {
            abort(403, 'Unauthorized action.');
        }

        return $access;
    }

    private function authorizeSchedule($doctor_id = null)
    {
        $this->hospitalOn();
        $access = $this->access();
        $ok = $doctor_id === null ? ($access['schedule_all'] || $access['schedule_own'] !== null)
            : ClinicAppointments::maySchedule($access, $doctor_id);
        if (! $ok) {
            abort(403, 'Unauthorized action.');
        }

        return $access;
    }

    /**
     * Which doctor the diary / list shows: [doctor id or null for all, value
     * to keep in links]. A doctor who cannot see the whole clinic always sees
     * their own; a doctor away from the front desk starts on their own and can
     * pick "all doctors" (kept as doctor_id=all).
     */
    private function doctorFilter(Request $request, array $access, array $all_doctors)
    {
        if (! $access['see_all']) {
            return [$access['own'], null];
        }
        $param = $request->input('doctor_id');
        if ($param === 'all') {
            return [null, 'all'];
        }
        if ($param !== null && $param !== '' && isset($all_doctors[(int) $param])) {
            return [(int) $param, (int) $param];
        }
        if ($access['mine_first']) {
            return [(int) auth()->id(), null];
        }

        return [null, null];
    }

    public function index(Request $request)
    {
        $access = $this->authorizeView();
        $business_id = $request->session()->get('user.business_id');

        try {
            $date = Carbon::parse($request->input('date', Carbon::today()->toDateString()))->startOfDay();
        } catch (\Exception $e) {
            $date = Carbon::today();
        }
        $all_doctors = ClinicQueue::doctors($business_id);
        $with_hours = ClinicAppointments::doctorsWithHours($business_id);
        [$doctor_id, $doctor_param] = $this->doctorFilter($request, $access, $all_doctors);

        // a column per doctor who consults that day (or holds bookings on it)
        $booked_doctors = ClinicAppointment::forBusiness($business_id)->whereDate('date', $date->toDateString())
            ->whereNotNull('slot_key')->distinct()->pluck('doctor_id')->all();
        $columns = [];
        foreach ($all_doctors as $id => $name) {
            if ($doctor_id && $id != $doctor_id) {
                continue;
            }
            $slots = ClinicAppointments::slots($business_id, $id, $date);
            $off = ClinicAppointments::isDayOff($business_id, $id, $date);
            if (empty($slots) && ! $off && ! in_array($id, $booked_doctors) && ! $doctor_id) {
                continue;
            }
            $columns[] = ['id' => $id, 'name' => $name, 'slots' => $slots, 'off' => $off,
                'off_reason' => $off ? ClinicDoctorDayOff::forBusiness($business_id)->where('user_id', $id)->whereDate('date', $date->toDateString())->value('reason') : null];
        }

        $scope = function ($q) use ($doctor_id) {
            return $doctor_id ? $q->where('doctor_id', $doctor_id) : $q;
        };
        $requests = $scope(ClinicAppointment::forBusiness($business_id)->where('status', 'requested'))
            ->whereDate('date', '>=', Carbon::today()->toDateString())
            ->with(['patient.patientDetails', 'doctor', 'whatsappMessages'])->orderBy('date')->orderBy('start_time')->get();
        $tomorrow = Carbon::tomorrow();
        $reminders = $scope(ClinicAppointment::forBusiness($business_id)->where('status', 'confirmed'))
            ->whereDate('date', $tomorrow->toDateString())->whereNull('reminded_at');
        if (! $access['manage_all']) {
            $reminders->where('doctor_id', (int) $access['own']);
        }
        $reminders_due = $reminders->count();
        $cancelled = $scope(ClinicAppointment::forBusiness($business_id)->whereDate('date', $date->toDateString()))
            ->whereIn('status', ['cancelled', 'declined'])->with(['patient', 'doctor'])->orderBy('start_time')->get();

        $settings = ClinicSettings::all($business_id);

        return view('clinic.appointments.index', compact('date', 'columns', 'all_doctors', 'with_hours', 'doctor_id', 'doctor_param',
            'requests', 'reminders_due', 'tomorrow', 'cancelled', 'access', 'settings'));
    }

    /** The coming days' bookings as a list, patients' requests first. */
    public function upcoming(Request $request)
    {
        $access = $this->authorizeView();
        $business_id = $request->session()->get('user.business_id');
        $all_doctors = ClinicQueue::doctors($business_id);
        [$doctor_id, $doctor_param] = $this->doctorFilter($request, $access, $all_doctors);
        $days = in_array((int) $request->input('days'), [7, 14, 30, 90]) ? (int) $request->input('days') : 14;
        $today = Carbon::today();
        $to = $today->copy()->addDays($days - 1);

        $base = ClinicAppointment::forBusiness($business_id)->open()->whereDate('date', '>=', $today->toDateString());
        if ($doctor_id) {
            $base->where('doctor_id', $doctor_id);
        }
        $requests = (clone $base)->where('status', 'requested')
            ->with(['patient.patientDetails', 'doctor', 'whatsappMessages'])->orderBy('date')->orderBy('start_time')->get();
        $booked = (clone $base)->where('status', 'confirmed')->whereDate('date', '<=', $to->toDateString())
            ->with(['patient.patientDetails', 'doctor', 'whatsappMessages'])->orderBy('date')->orderBy('start_time')->get();
        $by_day = $booked->groupBy(fn ($a) => $a->date->toDateString());

        // days off in the range, to flag bookings that fall on one
        $offs = ClinicDoctorDayOff::forBusiness($business_id)->whereDate('date', '>=', $today->toDateString())
            ->whereDate('date', '<=', $to->toDateString())
            ->when($doctor_id, fn ($q) => $q->where('user_id', $doctor_id))->get()
            ->map(fn ($o) => $o->user_id.'|'.Carbon::parse($o->date)->toDateString())->all();

        return view('clinic.appointments.upcoming', compact('access', 'all_doctors', 'doctor_id', 'doctor_param',
            'days', 'today', 'to', 'requests', 'by_day', 'booked', 'offs'));
    }

    /**
     * The loud "pending requests" bar polls this (JSON). Returns the booking
     * requests this user should approve, honouring the appointments_approval
     * setting, or {can:false} for anyone who is not an audience. Never aborts,
     * so the poller just stays quiet (mirrors the doctor queue's waiting()).
     */
    public function pending(Request $request)
    {
        $enabled_modules = $request->session()->get('business.enabled_modules', []);
        if (! is_array($enabled_modules) || ! in_array('hospital', $enabled_modules)) {
            return response()->json(['can' => false]);
        }
        $business_id = $request->session()->get('user.business_id');

        return response()->json(ClinicAppointments::pendingFor($business_id, auth()->user()));
    }

    /** Free slots of a doctor on a day, for moving a booking (JSON). */
    public function freeSlots(Request $request)
    {
        $business_id = $request->session()->get('user.business_id');
        $doctor_id = (int) $request->input('doctor_id');
        $this->authorizeFor($doctor_id);
        try {
            $date = Carbon::parse($request->input('date'))->startOfDay();
        } catch (\Exception $e) {
            return ['off' => false, 'slots' => []];
        }
        if ($date->lt(Carbon::today()) || ! isset(ClinicQueue::doctors($business_id)[$doctor_id])) {
            return ['off' => false, 'slots' => []];
        }
        $slots = collect(ClinicAppointments::slots($business_id, $doctor_id, $date))->where('state', 'free')
            ->map(fn ($s) => ['start' => $s['start'], 'end' => $s['end']])->values();

        return ['off' => ClinicAppointments::isDayOff($business_id, $doctor_id, $date), 'slots' => $slots];
    }

    /** Reception (or the doctor, on their own column) books a free slot, confirmed at once. */
    public function store(Request $request)
    {
        $this->authorizeFor((int) $request->input('doctor_id'));
        $business_id = $request->session()->get('user.business_id');
        [$appt, $error] = ClinicAppointments::book($business_id, $request->input('contact_id'), $request->input('doctor_id'),
            $request->input('date'), (string) $request->input('start'), 'reception', $request->session()->get('user.id'),
            $request->input('reason'), $request->input('notes'));

        $back = $this->diary($request->input('date'), $request->input('doctor_filter'));
        if ($error) {
            return $back->with('status', ['success' => false, 'msg' => $error]);
        }
        app(\App\Utils\Util::class)->activityLog($appt, 'appointment_booked', null, ['patient' => optional($appt->patient)->name, 'date' => $appt->date->toDateString(), 'time' => $appt->start]);

        return $back->with('status', ['success' => true, 'msg' => __('clinic.appt_booked', ['time' => $appt->start])])
            ->with($this->whatsappFlash($appt, 'confirmation'));
    }

    /**
     * After a booking event: the automatic WhatsApp message when the clinic sends
     * them (and the patient agreed), otherwise - or when it failed - the link
     * reception opens by hand.
     */
    private function whatsappFlash(ClinicAppointment $appt, $kind)
    {
        $appt->load(['patient.patientDetails', 'doctor']);
        $sent = \App\Utils\ClinicWhatsApp::notify($appt, $kind, auth()->id());
        if ($sent && $sent->status != 'failed') {
            return ['appt_whatsapp_auto' => true];
        }
        $flash = ['appt_whatsapp' => ClinicAppointments::whatsappFor($appt, $kind == 'moved')];
        if ($sent) {
            $flash['appt_whatsapp_error'] = $sent->error_message;
        }

        return $flash;
    }

    /** Accepts a patient's request from the portal. */
    public function confirm(Request $request, $id)
    {
        $appt = $this->find($id);
        $this->authorizeFor($appt->doctor_id);
        if ($appt->status != 'requested') {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'msg' => __('clinic.appt_not_requested')], 409);
            }

            return $this->back($request, $appt->date)->with('status', ['success' => false, 'msg' => __('clinic.appt_not_requested')]);
        }
        // a public-page guest request: register (or match) the real patient now, so
        // the booking has a contact, can be checked in, and gets the confirmation message
        // several patients may share the number (a mother and her children): reception
        // says which one it is (patient_choice: an id on that number, or 'new')
        $new_patient = false;
        if ($appt->isGuest()) {
            $choice = $request->input('patient_choice');
            $choice = $choice === 'new' ? 'new' : ((int) $choice ?: null);
            $before = \App\Contact::where('business_id', $appt->business_id)->max('id');
            $linked = \App\Utils\ClinicAppointments::ensurePatient($appt, $request->session()->get('user.id'), $choice);
            $new_patient = $linked && (int) $linked->id > (int) $before; // freshly registered, or an existing file?
        }
        $appt->status = 'confirmed';
        $appt->confirmed_at = now();
        $appt->confirmed_by = $request->session()->get('user.id');
        $appt->save();
        ClinicAppointments::tellDoctor($appt, 'booked', $request->session()->get('user.id'));

        $flash = $this->whatsappFlash($appt, 'confirmation');
        $msg = $new_patient ? __('clinic.appt_confirmed_new_patient', ['name' => $appt->display_name]) : __('clinic.appt_confirmed');

        // the review window approves in the background, so the page (a sale in progress) is kept
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'msg' => $msg,
                'whatsapp_auto' => ! empty($flash['appt_whatsapp_auto']),
                'whatsapp_link' => $flash['appt_whatsapp'] ?? null,
                'whatsapp_error' => $flash['appt_whatsapp_error'] ?? null]);
        }

        return $this->back($request, $appt->date)->with('status', ['success' => true, 'msg' => $msg])->with($flash);
    }

    /**
     * Everything reception needs before approving a request (JSON for the review
     * window): who, when, with whom, and the doctor's whole day — how many
     * appointments, the daily limit, and whether this one overbooks the doctor.
     */
    public function review(Request $request, $id)
    {
        $appt = $this->find($id);
        $this->authorizeFor($appt->doctor_id);
        $bid = $appt->business_id;
        $locale = app()->getLocale();
        $appt->load(['patient.patientDetails', 'doctor']);

        $day = ClinicAppointment::forBusiness($bid)->where('doctor_id', $appt->doctor_id)
            ->whereDate('date', $appt->date->toDateString())
            ->whereIn('status', ['requested', 'confirmed', 'checked_in'])
            ->with('patient')->orderBy('start_time')->get();
        $confirmed = $day->whereIn('status', ['confirmed', 'checked_in'])->count();
        $pending = $day->where('status', 'requested')->count();
        $after = $confirmed + ($appt->status == 'requested' ? 1 : 0);
        $cap = ClinicAppointments::dailyCap($bid, $appt->doctor_id);
        $free = collect(ClinicAppointments::slots($bid, $appt->doctor_id, $appt->date))->where('state', 'free')->count();
        $hours = VisitingDays::blocks($bid, $appt->doctor_id, $appt->date)
            ->map(fn ($h) => substr($h->start_time, 0, 5).'–'.substr($h->end_time, 0, 5))->implode(', ');

        // a guest request: the patients already on that number, and the one the typed name means
        $match = null;
        $family = [];
        $suggest = null;
        if ($appt->isGuest() && $appt->guest_phone) {
            $members = \App\Utils\ClinicFamily::members($bid, $appt->guest_phone);
            $family = $members->map(fn ($m) => \App\Utils\ClinicFamily::memberRow($m))->values()->all();
            $m = \App\Utils\ClinicFamily::match($members, $appt->guest_name);
            if ($m) {
                $match = ['name' => $m->name, 'file' => optional($m->patientDetails)->file_number];
                $suggest = (int) $m->id;
            }
        }
        $same_day = null;
        if ($appt->contact_id) {
            $o = ClinicAppointment::forBusiness($bid)->open()->where('contact_id', $appt->contact_id)
                ->whereDate('date', $appt->date->toDateString())->where('id', '!=', $appt->id)->with('doctor')->first();
            if ($o) {
                $same_day = ['time' => $o->start, 'doctor' => trim(optional($o->doctor)->user_full_name)];
            }
        }

        return response()->json([
            'id' => $appt->id,
            'status' => $appt->status,
            'patient' => $appt->display_name,
            'phone' => $appt->display_mobile,
            'guest' => $appt->isGuest(),
            'file' => $appt->isGuest() ? null : optional(optional($appt->patient)->patientDetails)->file_number,
            'match' => $match,
            'family' => $family,
            'suggest' => $suggest,
            'contact_line' => $appt->contact_line,
            'guest_age' => $appt->guest_dob ? $appt->guest_dob->age : null,
            'guest_age_est' => ! empty($appt->guest_dob_estimated),
            'guest_sex' => in_array((string) $appt->guest_sex, ['M', 'F'], true) ? __($appt->guest_sex === 'M' ? 'lang_v1.male' : 'lang_v1.female') : null,
            'doctor' => trim(optional($appt->doctor)->user_full_name),
            'date_label' => $appt->date->copy()->locale($locale)->isoFormat('dddd D MMMM YYYY'),
            'time' => $appt->start.'–'.$appt->end,
            'reason' => $appt->reason,
            'source' => $appt->source,
            'asked' => $appt->created_at ? $appt->created_at->locale($locale)->diffForHumans() : null,
            'day' => $day->map(fn ($a) => [
                'time' => $a->start, 'name' => $a->display_name, 'status' => $a->status,
                'status_label' => __('clinic.appt_status_'.$a->status), 'guest' => $a->isGuest(), 'this' => $a->id == $appt->id,
            ])->values(),
            'confirmed' => $confirmed,
            'pending' => $pending,
            'after' => $after,
            'cap' => $cap,
            'over' => $cap > 0 && $after > $cap,
            'fills' => $cap > 0 && $after == $cap,
            'free' => $free,
            'hours' => $hours,
            'day_off' => ClinicAppointments::isDayOff($bid, $appt->doctor_id, $appt->date),
            'same_day' => $same_day,
            'diary_url' => action([self::class, 'index'], ['date' => $appt->date->toDateString(), 'doctor_id' => $appt->doctor_id]),
        ]);
    }

    public function decline(Request $request, $id)
    {
        $appt = $this->find($id);
        $this->authorizeFor($appt->doctor_id);
        if ($appt->status != 'requested') {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'msg' => __('clinic.appt_not_requested')], 409);
            }

            return $this->back($request, $appt->date)->with('status', ['success' => false, 'msg' => __('clinic.appt_not_requested')]);
        }
        // the patient is told why: a decline always carries a reason
        $reason = trim((string) $request->input('reason'));
        if (mb_strlen($reason) < 3) {
            if ($request->expectsJson()) {
                return response()->json(['ok' => false, 'field' => 'reason', 'msg' => __('clinic.rv_reason_required')], 422);
            }

            return $this->back($request, $appt->date)->with('status', ['success' => false, 'msg' => __('clinic.rv_reason_required')]);
        }
        ClinicAppointments::release($appt, 'declined', $request->session()->get('user.id'), $reason);
        if ($request->expectsJson()) {
            return response()->json(['ok' => true, 'msg' => __('clinic.appt_declined'),
                'whatsapp_link' => ClinicAppointments::whatsappDeclined($appt, $reason)]);
        }

        return $this->back($request, $appt->date)->with('status', ['success' => true, 'msg' => __('clinic.appt_declined')]);
    }

    public function cancel(Request $request, $id)
    {
        $appt = $this->find($id);
        $this->authorizeFor($appt->doctor_id);
        if (! in_array($appt->status, ClinicAppointment::OPEN)) {
            return $this->back($request, $appt->date)->with('status', ['success' => false, 'msg' => __('clinic.appt_not_open')]);
        }
        ClinicAppointments::release($appt, 'cancelled', $request->session()->get('user.id'), $request->input('reason'));

        return $this->back($request, $appt->date)->with('status', ['success' => true, 'msg' => __('clinic.appt_cancelled')]);
    }

    /** Moves a booking to another free slot (another day, time or doctor). */
    public function move(Request $request, $id)
    {
        $appt = $this->find($id);
        $to_doctor = $request->filled('doctor_id') ? (int) $request->input('doctor_id') : (int) $appt->doctor_id;
        $this->authorizeFor($appt->doctor_id);
        $this->authorizeFor($to_doctor);

        [$moved, $error, $from] = ClinicAppointments::move($appt, $to_doctor, $request->input('date'), (string) $request->input('start'), $request->session()->get('user.id'));
        if ($error) {
            return $this->back($request, $appt->date)->with('status', ['success' => false, 'msg' => $error]);
        }
        $util = app(\App\Utils\Util::class);
        $util->activityLog($moved, 'appointment_moved', null, ['patient' => optional($moved->patient)->name,
            'from' => $from['date'].' '.$from['start'], 'to' => $moved->date->toDateString().' '.$moved->start]);

        return $this->back($request, $moved->date)
            ->with('status', ['success' => true, 'msg' => __('clinic.appt_moved', ['date' => $util->format_date($moved->date->toDateString()), 'time' => $moved->start])])
            ->with($this->whatsappFlash($moved, 'moved'));
    }

    /** The patient did not come (only once the slot has started). */
    public function noShow(Request $request, $id)
    {
        $appt = $this->find($id);
        $this->authorizeFor($appt->doctor_id);
        if ($appt->status != 'confirmed' || $appt->startsAt()->isFuture()) {
            return $this->back($request, $appt->date)->with('status', ['success' => false, 'msg' => __('clinic.appt_cannot_no_show')]);
        }
        $appt->status = 'no_show';
        $appt->save();

        return $this->back($request, $appt->date)->with('status', ['success' => true, 'msg' => __('clinic.appt_marked_no_show')]);
    }

    /** The WhatsApp reminder was opened (AJAX). */
    public function reminded(Request $request, $id)
    {
        $appt = $this->find($id);
        $this->authorizeFor($appt->doctor_id);
        $appt->reminded_at = now();
        $appt->save();

        return ['success' => true];
    }

    /* ---------------- doctors' hours ---------------- */

    public function hours(Request $request)
    {
        $access = $this->authorizeSchedule();
        $business_id = $request->session()->get('user.business_id');
        $doctors = array_filter(ClinicQueue::doctors($business_id), fn ($id) => ClinicAppointments::maySchedule($access, $id), ARRAY_FILTER_USE_KEY);
        $hours = ClinicDoctorHour::forBusiness($business_id)
            ->where(fn ($q) => $q->whereNull('on_date')->orWhereDate('on_date', '>=', Carbon::today()->toDateString()))
            ->orderByRaw("repeats = 'week' desc")->orderBy('on_date')->orderBy('weekday')->orderBy('start_time')->get()->groupBy('user_id');
        $days_off = ClinicDoctorDayOff::forBusiness($business_id)->whereDate('date', '>=', Carbon::today()->toDateString())
            ->orderBy('date')->get()->groupBy('user_id');
        $caps = (array) ClinicSettings::get($business_id, 'appointments_doctor_caps');
        $default_cap = (int) ClinicSettings::get($business_id, 'appointments_daily_cap');

        return view('clinic.appointments.hours', compact('doctors', 'hours', 'days_off', 'access', 'caps', 'default_cap'));
    }

    /** Set (or clear, with 0/blank) one doctor's maximum appointments per day. */
    public function storeDoctorCap(Request $request, $doctor)
    {
        $doctor = (int) $doctor;
        $this->authorizeSchedule($doctor);
        $business_id = $request->session()->get('user.business_id');
        if (! isset(ClinicQueue::doctors($business_id)[$doctor])) {
            return $this->scheduleBack($request)->with('status', ['success' => false, 'msg' => __('clinic.choose_doctor')]);
        }
        ClinicSettings::setDoctorCap($business_id, $doctor, (int) $request->input('max_per_day', 0));

        return $this->scheduleBack($request)->with('status', ['success' => true, 'msg' => __('clinic.appt_cap_saved')]);
    }

    /** Back to the hours page, or to My practice when the change was made there. */
    private function scheduleBack(Request $request)
    {
        return $request->input('return') === 'my-practice'
            ? redirect()->to(action([ClinicMyPracticeController::class, 'index']).'#mp_settings')
            : redirect()->action([self::class, 'hours']);
    }

    public function storeHours(Request $request)
    {
        $doctor_id = (int) $request->input('user_id');
        $this->authorizeSchedule($doctor_id);
        $business_id = $request->session()->get('user.business_id');
        $doctors = ClinicQueue::doctors($business_id);
        $back = redirect()->action([self::class, 'hours']);

        if (! isset($doctors[$doctor_id])) {
            return $back->with('status', ['success' => false, 'msg' => __('clinic.choose_doctor')]);
        }
        [$new, $error] = VisitingDays::read($business_id, $doctor_id, $request->all());
        if ($error) {
            return $back->withInput()->with('status', ['success' => false, 'msg' => $error]);
        }
        \DB::transaction(fn () => collect($new)->each->save());
        if ($new[0]->isVisit()) {
            $next = array_map(fn ($d) => VisitingDays::dayWords($d), VisitingDays::visits($business_id, $doctor_id, 4));

            return $back->with('status', ['success' => true, 'msg' => __('visiting.saved', ['days' => VisitingDays::join($next)])]);
        }

        return $back->with('status', ['success' => true, 'msg' => __('clinic.appt_hours_saved')]);
    }

    public function deleteHours(Request $request, $id)
    {
        $block = ClinicDoctorHour::forBusiness($request->session()->get('user.business_id'))->findOrFail($id);
        $this->authorizeSchedule($block->user_id);
        $block->delete();

        return redirect()->action([self::class, 'hours'])->with('status', ['success' => true, 'msg' => __('clinic.appt_hours_removed')]);
    }

    public function storeDayOff(Request $request)
    {
        $doctor_id = (int) $request->input('user_id');
        $this->authorizeSchedule($doctor_id);
        $business_id = $request->session()->get('user.business_id');
        $back = $this->scheduleBack($request);
        try {
            $from = Carbon::parse($request->input('date'))->startOfDay();
            $to = $request->filled('date_to') ? Carbon::parse($request->input('date_to'))->startOfDay() : $from->copy();
        } catch (\Exception $e) {
            return $back->with('status', ['success' => false, 'msg' => __('clinic.appt_day_off_invalid')]);
        }
        if (! isset(ClinicQueue::doctors($business_id)[$doctor_id]) || $from->lt(Carbon::today()) || $to->lt($from) || $from->diffInDays($to) > 60) {
            return $back->with('status', ['success' => false, 'msg' => __('clinic.appt_day_off_invalid')]);
        }

        for ($d = $from->copy(); $d->lte($to); $d->addDay()) {
            ClinicDoctorDayOff::firstOrCreate(['user_id' => $doctor_id, 'date' => $d->toDateString()],
                ['business_id' => $business_id, 'reason' => mb_substr(trim((string) $request->input('reason')), 0, 191) ?: null]);
        }
        // patients already booked on those days: listed so they can be moved or cancelled
        $clash = ClinicAppointment::forBusiness($business_id)->open()->where('doctor_id', $doctor_id)
            ->whereDate('date', '>=', $from->toDateString())->whereDate('date', '<=', $to->toDateString())
            ->with('patient')->orderBy('date')->orderBy('start_time')->get();
        $msg = __('clinic.appt_day_off_saved');
        if ($clash->isNotEmpty()) {
            $msg .= ' '.trans_choice('clinic.appt_day_off_has_bookings', $clash->count(), ['n' => $clash->count()]);
            $back->with('dayoff_clash', ['doctor_id' => $doctor_id, 'rows' => $clash->map(fn ($a) => [
                'date' => $a->date->toDateString(), 'start' => $a->start, 'patient' => $a->display_name,
                'mobile' => $a->display_mobile, 'status' => $a->status,
            ])->all()]);
        }

        return $back->with('status', ['success' => true, 'msg' => $msg]);
    }

    public function deleteDayOff(Request $request, $id)
    {
        $off = ClinicDoctorDayOff::forBusiness($request->session()->get('user.business_id'))->findOrFail($id);
        $this->authorizeSchedule($off->user_id);
        $off->delete();

        return redirect()->action([self::class, 'hours'])->with('status', ['success' => true, 'msg' => __('clinic.appt_day_off_removed')]);
    }

    /* ---------------- specialists who do not come every week ---------------- */

    public function visiting(Request $request)
    {
        $access = $this->authorizeView();
        abort_unless(VisitingDays::ready(), 404);
        $bid = $request->session()->get('user.business_id');
        $only = $access['see_all'] ? null : (int) $access['own'];
        $doctors = VisitingDays::doctors($bid, $only);
        $all = array_filter(ClinicQueue::doctors($bid), fn ($id) => ClinicAppointments::mayManage($access, $id), ARRAY_FILTER_USE_KEY);
        $waits = ClinicVisitWait::forBusiness($bid)->where('status', 'waiting')->orderBy('id')->get()->groupBy('doctor_id');
        $specialties = ClinicDoctors::specialties(array_keys($doctors));
        $rows = [];
        foreach ($doctors as $id => $name) {
            $hours = VisitingDays::hours($bid, $id);
            $visits = $hours->contains(fn ($h) => $h->isVisit()) ? VisitingDays::visits($bid, $id, 4, $hours)
                : array_map(fn ($x) => $x['date'], VisitingDays::onlineDays($bid, $id, 3));
            $days = array_map(function ($d) use ($bid, $id) {
                $slots = collect(ClinicAppointments::slots($bid, $id, $d));

                return ['date' => $d, 'places' => $slots->count(), 'booked' => $slots->where('state', 'taken')->count(), 'free' => $slots->where('state', 'free')->count()];
            }, $visits);
            $day = $visits[0] ?? null;
            $rows[$id] = ['name' => $name, 'specialty' => $specialties[$id] ?? null, 'days' => $days, 'day' => $day,
                'words' => $hours->filter(fn ($h) => $h->isVisit() && $h->repeats === 'month')->map(fn ($h) => VisitingDays::words($h))->unique()->values(),
                'waits' => $waits->get($id, collect()), 'early' => $day && $day->gt(Carbon::tomorrow()) ? VisitingDays::early($bid, $id, $day) : collect(),
                'may' => ClinicAppointments::mayManage($access, $id)];
        }
        uasort($rows, fn ($a, $b) => ($a['day'] ? $a['day']->timestamp : PHP_INT_MAX) <=> ($b['day'] ? $b['day']->timestamp : PHP_INT_MAX));

        return view('clinic.appointments.visiting', compact('access', 'rows', 'all'));
    }

    private function visitingBack($doctor_id)
    {
        return redirect()->to(url('clinic/appointments/visiting').'#d'.$doctor_id);
    }

    public function storeWait(Request $request)
    {
        $doctor_id = (int) $request->input('doctor_id');
        $this->authorizeFor($doctor_id);
        [$w, $error] = VisitingDays::wait($request->session()->get('user.business_id'), $doctor_id, $request->all(), auth()->id());

        return $this->visitingBack($doctor_id)->withInput($error ? $request->all() : [])
            ->with('status', $error ? ['success' => false, 'msg' => $error] : ['success' => true, 'msg' => __('visiting.wait_saved', ['name' => $w->name])]);
    }

    private function findWait($id)
    {
        $w = ClinicVisitWait::forBusiness(request()->session()->get('user.business_id'))->findOrFail($id);
        $this->authorizeFor($w->doctor_id);

        return $w;
    }

    /** Told of the next visit (the WhatsApp link was opened, or a call). */
    public function waitTold(Request $request, $id)
    {
        $w = $this->findWait($id);
        $day = VisitingDays::visits($w->business_id, $w->doctor_id, 1)[0] ?? (VisitingDays::onlineDays($w->business_id, $w->doctor_id, 1)[0]['date'] ?? null);
        if ($w->status === 'waiting' && $day) {
            $w->update(['told_for' => $day->toDateString(), 'told_at' => now(), 'told_by' => auth()->id()]);
        }

        return $request->ajax() ? ['success' => true] : $this->visitingBack($w->doctor_id);
    }

    public function waitClose($id)
    {
        $w = $this->findWait($id);
        if ($w->status === 'waiting') {
            $w->update(['status' => 'closed']);
        }

        return $this->visitingBack($w->doctor_id)->with('status', ['success' => true, 'msg' => __('visiting.wait_closed', ['name' => $w->name])]);
    }

    public function waitBook(Request $request, $id)
    {
        $w = $this->findWait($id);
        if ($w->status !== 'waiting') {
            return $this->visitingBack($w->doctor_id);
        }
        [$appt, $error] = ClinicAppointments::book($w->business_id, $w->contact_id ?: $request->input('contact_id'), $w->doctor_id,
            $request->input('date'), (string) $request->input('start'), 'reception', auth()->id(), $w->note);
        if ($error) {
            return $this->visitingBack($w->doctor_id)->with('status', ['success' => false, 'msg' => $error]);
        }
        VisitingDays::booked($appt, $w->id);
        app(\App\Utils\Util::class)->activityLog($appt, 'appointment_booked', null, ['patient' => optional($appt->patient)->name, 'date' => $appt->date->toDateString(), 'time' => $appt->start]);

        return $this->diary($appt->date->toDateString(), $appt->doctor_id)->with('status', ['success' => true, 'msg' => __('clinic.appt_booked', ['time' => $appt->start])])
            ->with($this->whatsappFlash($appt, 'confirmation'));
    }

    /** A booking made long before: reminded a week ahead, by hand. */
    public function earlyTold(Request $request, $id)
    {
        $appt = $this->find($id);
        $this->authorizeFor($appt->doctor_id);
        $appt->update(['early_told_at' => now()]);

        return $request->ajax() ? ['success' => true] : $this->visitingBack($appt->doctor_id);
    }

    private function find($id)
    {
        $this->hospitalOn();

        return ClinicAppointment::forBusiness(request()->session()->get('user.business_id'))->findOrFail($id);
    }

    /** Back to the screen the action came from: the upcoming list, or the diary on that day. */
    private function back(Request $request, $date)
    {
        if ($request->input('from') == 'upcoming') {
            return redirect()->action([self::class, 'upcoming'], array_filter([
                'doctor_id' => $request->input('doctor_filter'), 'days' => $request->input('days'),
            ]));
        }

        return $this->diary($date, $request->input('doctor_filter'));
    }

    private function diary($date, $doctor_id = null)
    {
        try {
            $d = Carbon::parse($date)->toDateString();
        } catch (\Exception $e) {
            $d = Carbon::today()->toDateString();
        }

        return redirect()->action([self::class, 'index'], array_filter(['date' => $d, 'doctor_id' => $doctor_id]));
    }
}
