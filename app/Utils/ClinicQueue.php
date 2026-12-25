<?php

namespace App\Utils;

use App\Transaction;
use App\User;
use App\Visit;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova clinic: check-in queue rules shared by reception, the doctor
 * queue and the consultation screen.
 *
 *  - doctors():   users whose role has visit.receive_patients, plus the
 *                 Admins ticked in Clinic settings (admin_doctors).
 *  - nextQueueNo: the day's running number, one sequence for the whole
 *                 waiting room so a called number is never ambiguous.
 *  - payState / payGateBlocks: when the clinic takes payment before the
 *                 doctor, an unpaid check-in invoice keeps the patient out of
 *                 the consulting room until it is paid or someone with
 *                 visit.override_pay_first lets them through.
 */
class ClinicQueue
{
    /**
     * [user_id => display name] of everyone who receives patients: users whose
     * role has visit.receive_patients, plus the Admins ticked in Clinic
     * settings. Admins pass every permission check (Gate::before), so the role
     * permission alone would list every Admin as a doctor.
     */
    public static function doctors($business_id)
    {
        $admin_doctors = array_filter(array_map('intval', (array) ClinicSettings::get($business_id, 'admin_doctors')));
        $permission = DB::table('permissions')->where('name', 'visit.receive_patients')->where('guard_name', 'web')->value('id');
        $admins = self::holders(DB::table('roles')->where('name', 'Admin#'.$business_id)->select('id'));

        // asked every few seconds by every open page (the bubble), so it is worked out in the database: loading
        // each user's roles with all their permissions made thousands of records only to look for one of them
        return self::names($business_id, function ($q) use ($permission, $admins, $admin_doctors) {
            $q->where(fn ($a) => $a->whereIn('id', $admins)->whereIn('id', $admin_doctors));
            if ($permission) {
                $q->orWhere(fn ($d) => $d->whereNotIn('id', $admins)->where(fn ($h) => $h
                    ->whereIn('id', self::holders(DB::table('role_has_permissions')->where('permission_id', $permission)->select('role_id')))
                    ->orWhereIn('id', DB::table('model_has_permissions')->where('model_type', User::class)->where('permission_id', $permission)->select('model_id'))));
            }
        });
    }

    /** Admin users of the business: [user_id => display name]. */
    public static function admins($business_id)
    {
        return self::names($business_id, fn ($q) => $q->whereIn('id', self::holders(DB::table('roles')->where('name', 'Admin#'.$business_id)->select('id'))));
    }

    /** The users who have one of these roles (a query of user ids). */
    private static function holders($roles)
    {
        return DB::table('model_has_roles')->where('model_type', User::class)->whereIn('role_id', $roles)->select('model_id');
    }

    /** [user_id => display name] of the business's working staff who answer $who, by first name. */
    private static function names($business_id, callable $who): array
    {
        return User::where('business_id', $business_id)
            ->where('status', 'active')
            ->where('user_type', 'user')
            ->where($who)
            ->orderBy('first_name')
            ->get(['id', 'surname', 'first_name', 'last_name'])
            ->mapWithKeys(fn ($user) => [$user->id => trim($user->user_full_name)])
            ->toArray();
    }

    /**
     * Visits of today's waiting room ($q on visits). An emergency brought in shortly before midnight and not seen yet is
     * still of it: it used to leave every doctor's queue, the board and the bubble at 00:00.
     */
    public static function onWaitingDay($q)
    {
        return $q->where(fn ($w) => $w->whereDate('visit_date', \Carbon::today()->toDateString())->orWhere(fn ($e) => self::nightEmergency($e)));
    }

    /** An emergency of the evening before, still waiting or with the doctor. */
    private static function nightEmergency($q)
    {
        return $q->where('type', 'emergency')->where('status', 'open')->whereIn('queue_status', ['waiting', 'with_doctor'])
            ->whereDate('visit_date', \Carbon::yesterday()->toDateString())->where('checked_in_at', '>=', now()->subHours(12));
    }

    /** Next queue number for the day. Call inside a DB transaction. */
    public static function nextQueueNo($business_id, $date)
    {
        $max = Visit::where('business_id', $business_id)
            ->whereDate('visit_date', $date)
            ->lockForUpdate()
            ->max('queue_no');

        return ((int) $max) + 1;
    }

    /** The open check-in a patient already has today, if any. */
    public static function activeCheckIn($business_id, $contact_id, $date)
    {
        return Visit::where('business_id', $business_id)
            ->where('contact_id', $contact_id)
            ->whereDate('visit_date', $date)
            ->where('status', 'open')
            ->whereIn('queue_status', ['waiting', 'with_doctor'])
            ->first();
    }

    /**
     * Payment state of the check-in invoice: 'none' (nothing to pay),
     * 'paid', 'partial' or 'due'. PosInnova: a patient here for a procedure only pays for
     * the procedures asked at the front desk (App\Utils\ClinicProcedures), not for a consultation.
     */
    public static function payState(Visit $visit)
    {
        if ($visit->procedureOnly() && ($state = ClinicProcedures::visitPayState((int) $visit->id)) !== 'none') {
            return $state;
        }
        if (empty($visit->fee_transaction_id)) {
            return 'none';
        }

        $transaction = $visit->relationLoaded('feeTransaction')
            ? $visit->feeTransaction
            : Transaction::find($visit->fee_transaction_id);

        if (! $transaction || $transaction->final_total <= 0) {
            return 'none';
        }

        return in_array($transaction->payment_status, ['paid', 'partial']) ? $transaction->payment_status : 'due';
    }

    /** True when the patient may not see the doctor yet. */
    public static function payGateBlocks(Visit $visit)
    {
        if (! ClinicSettings::get($visit->business_id, 'pay_first')) {
            return false;
        }
        // PosInnova emergency: treated first, paid after
        if ($visit->type === 'emergency') {
            return false;
        }
        if (! empty($visit->pay_override_at)) {
            return false;
        }

        // PosInnova: a procedure only: what was asked and is not done yet; what the doctor adds while he works never shuts him out
        if ($visit->procedureOnly() && ClinicProcedures::visitPayState((int) $visit->id) !== 'none') {
            return ClinicProcedures::unpaidToDo((int) $visit->id);
        }

        return in_array(self::payState($visit), ['due', 'partial']);
    }

    /**
     * Does this user receive patients? The same rule as doctors(), for one user (no query over all users):
     * visit.receive_patients, and an Admin only when ticked in Clinic settings.
     */
    public static function isDoctor($user, $business_id)
    {
        if (! $user || empty($business_id)) {
            return false;
        }
        if ($user->hasRole('Admin#'.$business_id)) {
            return in_array($user->id, (array) ClinicSettings::get($business_id, 'admin_doctors'));
        }
        try {
            return $user->hasPermissionTo('visit.receive_patients');
        } catch (\Spatie\Permission\Exceptions\PermissionDoesNotExist $e) {
            return false;
        }
    }

    /**
     * The queue order of a checked-in patient: with the doctor first; then (Clinic setting) booked patients
     * by their appointment time; then walk-ins by number. Used by the doctor queue and the waiting alert.
     */
    public static function orderKey(Visit $v, $booked_first)
    {
        if ($v->queue_status == 'with_doctor') {
            return sprintf('0-%06d', $v->queue_no);
        }
        // PosInnova emergency: by triage colour (1 red first), then by arrival
        if ($v->type === 'emergency') {
            return sprintf('0E%d-%06d', (int) ($v->triage_level ?: 4), $v->queue_no);
        }
        if ($booked_first && $v->appointment) {
            return '1-'.$v->appointment->start.'-'.sprintf('%06d', $v->queue_no);
        }

        return sprintf('2-%06d', $v->queue_no);
    }

    /**
     * For the waiting alert shown to a doctor on every page: today's patients checked in for them.
     *  - waiting:     ready to be called in, in queue order [{id, queue_no, name, minutes}];
     *  - unpaid:      waiting but held back until they pay (clinic takes payment first);
     *  - with_doctor: patients already marked as "with the doctor" (then the alert is quiet).
     */
    public static function waitingFor($business_id, $user_id)
    {
        $visits = self::onWaitingDay(Visit::forBusiness($business_id))
            ->whereNotNull('queue_no')
            ->where('status', 'open')
            ->where(function ($q) use ($user_id) {
                $q->where('doctor_id', $user_id)
                    ->orWhere(function ($q) {
                        $q->where('type', 'emergency')->whereNull('doctor_id');
                    });
            })
            ->whereIn('queue_status', ['waiting', 'with_doctor'])
            ->with(['patient', 'appointment', 'feeTransaction'])
            ->get();
        $booked_first = (bool) ClinicSettings::get($business_id, 'appointments_booked_first');
        $visits = $visits->sortBy(fn ($v) => self::orderKey($v, $booked_first))->values();

        $waiting = [];
        $unpaid = 0;
        $with = [];
        foreach ($visits as $v) {
            if ($v->queue_status == 'with_doctor') {
                // an emergency another doctor took is not this doctor's
                if ((int) $v->doctor_id === (int) $user_id) {
                    $with[] = optional($v->patient)->name;
                }

                continue;
            }
            if (self::payGateBlocks($v)) {
                $unpaid++;

                continue;
            }
            $since = $v->created_at ? \Carbon::parse($v->created_at) : null;
            $tag = $v->type === 'emergency' ? __('emergency.tag', ['colour' => mb_strtoupper(ClinicEmergency::label($v->triage_level))]).' · ' : '';
            $waiting[] = ['id' => $v->id, 'queue_no' => $v->queue_no, 'name' => $tag.optional($v->patient)->name,
                'minutes' => $since ? max(0, (int) $since->diffInMinutes(now())) : 0,
                'emergency' => $v->type === 'emergency' ? (int) $v->triage_level : 0];
        }

        return ['waiting' => $waiting, 'unpaid' => $unpaid, 'with_doctor' => $with];
    }

    /**
     * PosInnova: patients checked in on an earlier day (the last $days days) who were waiting or called in and have no
     * consultation at all: seen without the system, still to be recorded. For one doctor (his own and those given to
     * no doctor) or for everyone ($doctor_id 'all'). Unfinished consultations are listed apart (openConsultations).
     */
    /** How many (for the activity bubble, asked every few seconds: a count only). */
    public static function notRecordedCount($business_id, $doctor_id, $days = 30): int
    {
        return Visit::forBusiness($business_id)->where('status', 'open')->whereIn('queue_status', ['waiting', 'with_doctor'])
            ->whereDate('visit_date', '<', \Carbon::today()->toDateString())
            ->whereDate('visit_date', '>=', \Carbon::today()->subDays($days)->toDateString())
            ->where(fn ($w) => $w->where('doctor_id', (int) $doctor_id)->orWhereNull('doctor_id'))
            ->whereNot(fn ($w) => self::nightEmergency($w))
            ->whereNotExists(function ($x) {
                $x->select(\DB::raw(1))->from('consultations')->whereColumn('consultations.visit_id', 'visits.id')->whereNull('consultations.deleted_at');
            })->count();
    }

    public static function notRecorded($business_id, $doctor_id, $days = 30)
    {
        $q = Visit::forBusiness($business_id)->where('status', 'open')->whereIn('queue_status', ['waiting', 'with_doctor'])
            ->whereDate('visit_date', '<', \Carbon::today()->toDateString())
            ->whereDate('visit_date', '>=', \Carbon::today()->subDays($days)->toDateString())
            ->whereNot(fn ($w) => self::nightEmergency($w))
            ->whereNotExists(function ($x) {
                $x->select(\DB::raw(1))->from('consultations')->whereColumn('consultations.visit_id', 'visits.id')->whereNull('consultations.deleted_at');
            })
            ->with(['patient.patientDetails', 'doctor']);
        if ($doctor_id !== 'all') {
            $q->where(fn ($w) => $w->where('doctor_id', (int) $doctor_id)->orWhereNull('doctor_id'));
        }

        return $q->orderBy('visit_date')->orderBy('queue_no')->get();
    }

    /** PosInnova: where a called-in patient is written up: the consultation form, or the short page of a procedure only. */
    public static function recordUrl(Visit $v): string
    {
        return $v->procedureOnly() ? url('visits/'.$v->id.'/procedure')
            : action([\App\Http\Controllers\ConsultationController::class, 'create'], ['visit_id' => $v->id]);
    }

    /**
     * The consultations a doctor has not finished: saved to go on later (drafts of the last two weeks, visit
     * still open) and patients called in today or yesterday and still "with the doctor" with nothing saved.
     * For the "Continue" bar shown on every page: [['kind' => draft|open|procedure, 'visit_id', 'name', 'time', 'url']].
     */
    public static function openConsultations($business_id, $user_id, $limit = 4)
    {
        $out = [];
        $drafts = \App\Consultation::forBusiness($business_id)->where('status', 'draft')->where('consulted_by', $user_id)
            ->where('updated_at', '>=', now()->subDays(14))
            ->whereHas('visit', fn ($q) => $q->whereIn('status', ['open', 'admitted'])) // put in a bed meanwhile: still to finish
            ->with('patient')->orderByDesc('updated_at')->limit($limit)->get();
        foreach ($drafts as $c) {
            $out[$c->visit_id] = ['kind' => 'draft', 'visit_id' => $c->visit_id, 'name' => optional($c->patient)->name,
                'time' => $c->updated_at->isToday() ? $c->updated_at->format('H:i') : $c->updated_at->format('d/m H:i'),
                'url' => action([\App\Http\Controllers\ConsultationController::class, 'edit'], [$c->id])];
        }
        $with = Visit::forBusiness($business_id)->where('status', 'open')->where('queue_status', 'with_doctor')->where('doctor_id', $user_id)
            ->whereDate('visit_date', '>=', \Carbon::yesterday()->toDateString())
            ->whereNotIn('id', array_keys($out) ?: [0])
            ->with('patient')->orderByDesc('called_at')->limit($limit)->get();
        foreach ($with as $v) {
            $at = $v->called_at ? \Carbon::parse($v->called_at) : null;
            $out[$v->id] = ['kind' => $v->procedureOnly() ? 'procedure' : 'open', 'visit_id' => $v->id, 'name' => optional($v->patient)->name,
                'time' => $at ? ($at->isToday() ? $at->format('H:i') : $at->format('d/m H:i')) : '',
                'url' => self::recordUrl($v)];
        }

        return array_slice(array_values($out), 0, $limit);
    }
}
