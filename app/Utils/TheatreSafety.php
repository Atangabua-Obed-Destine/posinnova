<?php

namespace App\Utils;

use App\Admission;
use App\NursingVital;
use App\PatientDetail;
use App\Procedure;
use App\TheatreBooking;
use App\TheatreCheck;
use App\TheatreNote;
use App\TheatreReading;
use App\TheatreTeamMember;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: an operation, step by step, as it happens:
 *
 *   booked → consent → ready (the ward) → before anaesthesia → before the cut (= it starts) → before leaving the room
 *   (= it is finished, and billed) → recovery (= back to the ward) ; the surgeon writes the report.
 *
 * The three middle ones are the Safe Surgery checklist of the World Health Organization. Rules:
 *   - every question has an answer; nothing is ticked beforehand
 *   - something serious not right (CRITICAL) does not block the team: it asks why they go on, and that is kept and shown
 *     to the person in charge; only a patient who refused stops everything
 *   - a life in danger: start at once, the missing checks are marked "not done" with the reason; the count at the end
 *     is never left out
 *   - a check can be corrected until the next one is done; a finished operation only receives notes
 */
class TheatreSafety
{
    const STEPS = ['ready', 'sign_in', 'time_out', 'sign_out', 'recovery'];

    /** The checks of the WHO. */
    const WHO = ['sign_in', 'time_out', 'sign_out'];

    /** step => item => [answers, critical]. Words: theatre.i_<step>_<item>, theatre.a_<answer>. */
    const ITEMS = [
        'ready' => [
            'who' => [['yes', 'no'], 1], 'fasting' => [['yes', 'no'], 0], 'site' => [['yes', 'na', 'no'], 0], 'tests' => [['yes', 'na', 'no'], 0],
            'blood' => [['yes', 'no'], 1], 'kit' => [['yes', 'no'], 0], 'body' => [['yes', 'no'], 0],
        ],
        'sign_in' => [
            'confirm' => [['yes', 'no'], 1], 'allergies' => [['yes', 'no'], 1], 'machine' => [['yes', 'no'], 1], 'oximeter' => [['yes', 'no'], 1],
            'airway' => [['none', 'ready', 'not_ready'], 1], 'bleeding' => [['none', 'ready', 'not_ready'], 1],
        ],
        'time_out' => [
            'names' => [['yes', 'no'], 0], 'agree' => [['yes', 'no'], 1], 'talk' => [['yes', 'no'], 0], 'sterile' => [['yes', 'no'], 1],
            'antibiotic' => [['yes', 'na', 'no'], 0], 'images' => [['yes', 'na', 'no'], 0],
        ],
        'sign_out' => [
            'counts' => [['yes', 'na', 'no'], 1], 'specimen' => [['yes', 'na', 'no'], 0], 'equipment' => [['none', 'problem'], 0], 'plan' => [['yes', 'no'], 0],
        ],
        'recovery' => [
            'awake' => [['yes', 'no'], 1], 'breathing' => [['yes', 'no'], 1], 'bleeding' => [['yes', 'no'], 1], 'pain' => [['yes', 'no'], 0],
        ],
    ];

    /** More questions for a caesarean (App\Utils\CaesareanCare). */
    const CS_ITEMS = [
        'ready' => ['baby' => [['yes', 'no'], 1]],
        'time_out' => ['baby' => [['yes', 'no'], 1], 'oxytocin' => [['yes', 'no'], 0]],
        'sign_out' => ['womb' => [['yes', 'no'], 1]],
    ];

    /** Answers that say something is not right. */
    const BAD = ['no', 'not_ready', 'problem'];

    /** item => answers that need a few words. */
    const TELL = ['sign_out.counts' => ['no'], 'sign_out.equipment' => ['problem']];

    const URGENCY = ['planned', 'urgent', 'emergency'];

    const SIDES = ['none', 'left', 'right', 'both'];

    const ANAESTHESIA = ['general', 'spinal', 'epidural', 'block', 'sedation', 'local'];

    const CONSENT = ['patient', 'parent', 'spouse', 'relative', 'guardian', 'doctors', 'refused'];

    const OUTCOMES = ['done', 'stopped', 'died'];

    /** Why an operation is cancelled or moved. */
    const REASONS = ['refused', 'not_fit', 'not_fasted', 'no_blood', 'no_tests', 'no_money', 'no_staff', 'no_power', 'emergency', 'absent', 'died', 'other'];

    const ROLES = ['assistant', 'scrub', 'circulating'];

    const GOING = ['ward', 'icu', 'home', 'other'];

    /** Minutes of an operation whose length nobody gave. */
    const LENGTH = 60;

    /** After this, the report no longer changes: notes are added. */
    const REPORT_HOURS = 48;

    protected static $ready = null;

    public static function available(): bool
    {
        return self::$ready ??= Schema::hasTable('theatre_checks') && Schema::hasColumn('theatre_bookings', 'urgency');
    }

    // ------------------------------------------------------------------ who may

    public static function mayBook($u = null): bool
    {
        return ($u ?: auth()->user())->can('theatre.book');
    }

    /** In the operating room: the checks, the readings, the report. */
    public static function mayRun($u = null): bool
    {
        return ($u ?: auth()->user())->can('theatre.record_procedure');
    }

    /** Getting the patient ready, consent: the theatre, whoever books, and the nurses of the ward. */
    public static function mayPrepare($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('theatre.record_procedure') || $u->can('theatre.book') || $u->can('nursing.chart_vitals');
    }

    public static function maySee($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('theatre.view') || self::mayPrepare($u);
    }

    /** The programme of the theatre: not for a nurse who only prepares the patients of a ward. */
    public static function mayPlan($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('theatre.view') || $u->can('theatre.book') || $u->can('theatre.record_procedure');
    }

    // ------------------------------------------------------------------ where an operation stands

    /** The questions of a step for this operation: [item => [answers, critical]]. */
    public static function items(TheatreBooking $b, $step): array
    {
        $items = self::ITEMS[$step];
        if ($step === 'ready') {
            if (! $b->blood_units) {
                unset($items['blood']);
            }
            if ($b->anaesthesia === 'local') {
                unset($items['fasting']);
            }
            if (in_array($b->side, ['left', 'right', 'both'], true)) {
                $items['site'] = [['yes', 'no'], 1]; // a side: it is marked, or it is not
            }
        }
        if ($step === 'sign_in' && $b->anaesthesia === 'local') {
            unset($items['machine'], $items['airway']);
        }
        if (isset(self::CS_ITEMS[$step]) && CaesareanCare::is($b)) {
            $items += self::CS_ITEMS[$step];
        }

        return $items;
    }

    /** What can be done now, the most expected first. */
    public static function next(TheatreBooking $b): ?string
    {
        $done = $b->checks->pluck('step')->all();
        switch ($b->status) {
            case 'scheduled':
                foreach (['ready', 'sign_in', 'time_out'] as $s) {
                    if (! in_array($s, $done, true) && ! ($s === 'ready' && in_array('sign_in', $done, true))) {
                        return $s;
                    }
                }

                return 'time_out';
            case 'in_progress':
                return 'sign_out';
            case 'completed':
                return $b->outcome !== 'died' && ! in_array('recovery', $done, true) && in_array('sign_out', $done, true) && $b->ended_at && $b->ended_at->gt(now()->subDays(2)) ? 'recovery' : null;
        }

        return null;
    }

    /** May this step still be corrected? Until the next one is done. */
    public static function correctable(TheatreBooking $b, $step): bool
    {
        $has = $b->checks->keyBy('step');
        if (! isset($has[$step]) || $has[$step]->skipped || $b->status === 'cancelled') {
            return false;
        }
        $after = ['ready' => 'sign_in', 'sign_in' => 'time_out', 'time_out' => 'sign_out', 'sign_out' => 'recovery'][$step] ?? null;
        if ($after && isset($has[$after])) {
            return false;
        }

        return ! in_array($step, ['sign_out', 'recovery'], true) || $has[$step]->done_at->gt(now()->subDay());
    }

    /** What is not right on this operation, in words, for its card and its page. */
    public static function warnings(TheatreBooking $b): array
    {
        $out = [];
        if ($b->status === 'cancelled') {
            return $out;
        }
        $checks = $b->checks->keyBy('step');
        if ($b->status === 'scheduled' && optional(optional($b->patient)->patientDetails)->deceased_at) {
            $out[] = __('theatre.e_deceased');
        }
        if ($b->consent_by === 'refused') {
            $out[] = __('theatre.w_refused');
        } elseif (! $b->consent_by && $b->status !== 'completed') {
            $out[] = __('theatre.w_consent');
        } elseif (! $b->consent_by && $checks->isNotEmpty()) {
            $out[] = __('theatre.w_no_consent');
        }
        if ($b->status === 'scheduled' && in_array(($anv = SurgeryPlan::state($b))[0], ['later', 'no'], true)) {
            $out[] = __('oppre.q_'.$anv[0], ['why' => mb_strimwidth((string) $anv[1]->decision_note, 0, 160, '…')]);
        }
        foreach ($checks as $step => $c) {
            if ($c->skipped) {
                $out[] = __('theatre.w_skipped', ['step' => __('theatre.s_'.$step)]);
            }
            foreach ((array) $c->answers as $item => $a) {
                // corrected by a later step (fasting, kit): only while waiting; a count that was not right stays
                if (in_array($a, self::BAD, true) && ($step !== 'ready' || $b->status === 'scheduled')) {
                    $out[] = __('theatre.b_'.$step.'_'.$item).(! empty($c->notes[$item]) ? ' ('.$c->notes[$item].')' : '');
                }
            }
        }

        return $out;
    }

    /** "10:40, 25 min late" for the programme. */
    public static function delay(TheatreBooking $b): ?int
    {
        return $b->started_at && $b->scheduled_at ? (int) round(($b->started_at->timestamp - $b->scheduled_at->timestamp) / 60) : null;
    }

    public static function minutes($n): string
    {
        $n = max(0, (int) $n);

        return $n < 60 ? __('theatre.min', ['n' => $n]) : (intdiv($n, 60).' h'.($n % 60 ? ' '.sprintf('%02d', $n % 60) : ''));
    }

    // ------------------------------------------------------------------ booking

    /** The form of the booking, read and refused in words: [field => what is wrong] thrown together. */
    private static function read($business_id, array $in): array
    {
        $err = [];
        $patient = \App\Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->find((int) ($in['contact_id'] ?? 0));
        if (! $patient) {
            $err['contact_id'] = __('theatre.e_patient');
        } elseif (optional($patient->patientDetails)->deceased_at) {
            $err['contact_id'] = __('theatre.e_deceased');
        }
        $procedure = Procedure::forBusiness($business_id)->find((int) ($in['procedure_id'] ?? 0));
        if (! $procedure) {
            $err['procedure_id'] = __('theatre.e_procedure');
        }
        $at = null;
        try {
            $at = Carbon::createFromFormat('Y-m-d H:i', trim(($in['day'] ?? '').' '.($in['hour'] ?? '').':'.($in['minute'] ?? '00')))->second(0);
        } catch (\Exception $e) {
            $err['day'] = __('theatre.e_when');
        }
        if ($at && ($at->lt(now()->subYear()) || $at->gt(now()->addYears(2)))) {
            $err['day'] = __('theatre.e_when');
        }
        $staff = fn ($k) => ! empty($in[$k]) ? (\App\User::where('business_id', $business_id)->where('id', (int) $in[$k])->value('id') ?: null) : null;
        $pick = fn ($k, $list, $else = null) => in_array($in[$k] ?? '', $list, true) ? $in[$k] : $else;
        $text = fn ($k, $n) => ($t = trim((string) ($in[$k] ?? ''))) !== '' ? mb_substr($t, 0, $n) : null;
        if (empty($in['urgency']) || ! in_array($in['urgency'], self::URGENCY, true)) {
            $err['urgency'] = __('theatre.e_urgency');
        }
        if ($err) {
            throw TheatreException::items($err);
        }

        return [$patient, $procedure, $at, [
            'urgency' => $in['urgency'], 'room' => $text('room', 60), 'side' => $pick('side', self::SIDES), 'diagnosis' => $text('diagnosis', 250),
            'est_minutes' => ($m = (int) ($in['est_minutes'] ?? 0)) > 0 ? min(1440, $m) : null, 'anaesthesia' => $pick('anaesthesia', self::ANAESTHESIA),
            'blood_units' => max(0, min(20, (int) ($in['blood_units'] ?? 0))), 'surgeon_id' => $staff('surgeon_id'), 'anaesthetist_id' => $staff('anaesthetist_id'), 'preop_notes' => $text('preop_notes', 5000),
        ]];
    }

    /** What deserves a second look before booking: the same surgeon or room at that hour, the patient already booked. */
    public static function clashes($business_id, $contact_id, Carbon $at, array $d, $except = null): array
    {
        $out = [];
        $until = $at->copy()->addMinutes($d['est_minutes'] ?: self::LENGTH);
        if ($at->lt(now()->subHours(2))) {
            $out[] = __('theatre.q_past', ['time' => $at->format('d/m/Y H:i')]);
        }
        $near = TheatreBooking::forBusiness($business_id)->whereIn('status', ['scheduled', 'in_progress'])->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->where(fn ($q) => $q->whereBetween('scheduled_at', [$at->copy()->subDay(), $until])->orWhere('contact_id', $contact_id))->with(['patient', 'surgeon'])->orderBy('scheduled_at')->get();
        foreach ($near as $o) {
            if ((int) $o->contact_id === (int) $contact_id) {
                $out[] = __('theatre.q_patient', ['op' => $o->procedure_name, 'time' => $o->scheduled_at->format('d/m H:i')]);
                continue;
            }
            $end = $o->scheduled_at->copy()->addMinutes($o->est_minutes ?: self::LENGTH);
            if ($o->scheduled_at->gte($until) || $end->lte($at)) {
                continue;
            }
            $x = ['op' => $o->procedure_name, 'time' => $o->scheduled_at->format('H:i')];
            foreach (['surgeon_id', 'anaesthetist_id'] as $k) {
                if ($d[$k] && in_array((int) $d[$k], [(int) $o->surgeon_id, (int) $o->anaesthetist_id], true)) {
                    $out[] = __('theatre.q_person', $x + ['name' => trim(\App\User::find($d[$k])->user_full_name)]);
                }
            }
            if ($d['room'] && $o->room && mb_strtolower($d['room']) === mb_strtolower($o->room)) {
                $out[] = __('theatre.q_room', $x + ['room' => $o->room]);
            }
        }

        return array_values(array_unique($out));
    }

    public static function book($business_id, array $in, $user_id, $sure = false): TheatreBooking
    {
        [$patient, $procedure, $at, $d] = self::read($business_id, $in);
        if (! $sure && ($ask = self::clashes($business_id, $patient->id, $at, $d))) {
            throw TheatreException::ask($ask);
        }
        $stay = WardCare::activeAdmission($business_id, $patient->id); // a patient in a bed: the operation is of the stay

        return DB::transaction(function () use ($business_id, $patient, $procedure, $at, $d, $user_id, $stay, $in) {
            $util = new Util();
            $n = $util->setAndGetReferenceCount('theatre', $business_id);
            $b = TheatreBooking::create($d + [
                'business_id' => $business_id, 'visit_id' => optional($stay)->visit_id, 'admission_id' => optional($stay)->id, 'contact_id' => $patient->id,
                'procedure_id' => $procedure->id, 'procedure_name' => $procedure->name, 'fee' => $procedure->fee, 'anaesthesia_fee' => $procedure->anaesthesia_fee,
                'scheduled_at' => $at, 'status' => 'scheduled', 'ref_no' => $util->generateReferenceNumber('theatre', $n, $business_id, 'THT-'), 'created_by' => $user_id,
            ]);
            TheatreCosts::giveKit($b); // what this operation needs
            SurgeryPlan::booked($b, (int) ($in['ask_id'] ?? 0) ?: null, $user_id); // the doctor's request is answered

            return $b;
        });
    }

    public static function change(TheatreBooking $b, array $in, $user_id, $sure = false): TheatreBooking
    {
        if ($b->status !== 'scheduled') {
            throw new TheatreException(__('theatre.e_started'));
        }
        $in['contact_id'] = $b->contact_id; // another patient = another operation
        [$patient, $procedure, $at, $d] = self::read($b->business_id, $in);
        $moved = abs($at->diffInMinutes($b->scheduled_at, false)) >= 15;
        $why = $in['move_reason'] ?? '';
        if ($moved && ! in_array($why, self::REASONS, true)) {
            throw TheatreException::items(['move_reason' => __('theatre.e_move')]);
        }
        $same = ! $moved && ($d['room'] === $b->room) && (int) $d['surgeon_id'] === (int) $b->surgeon_id && (int) $d['anaesthetist_id'] === (int) $b->anaesthetist_id;
        if (! $sure && ! $same && ($ask = self::clashes($b->business_id, $b->contact_id, $at, $d, $b->id))) {
            throw TheatreException::ask($ask);
        }

        return DB::transaction(function () use ($b, $procedure, $at, $d, $moved, $why, $in, $user_id) {
            if ($moved) {
                TheatreNote::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'kind' => 'moved', 'reason' => $why, 'created_by' => $user_id,
                    'body' => trim($b->scheduled_at->format('d/m/Y H:i').' → '.$at->format('d/m/Y H:i').(($n = trim((string) ($in['move_note'] ?? ''))) !== '' ? ' · '.mb_substr($n, 0, 250) : ''))]);
            }
            $other = (int) $procedure->id !== (int) $b->procedure_id || $d['side'] !== $b->side;
            if ((int) $procedure->id !== (int) $b->procedure_id) {
                $d += ['procedure_id' => $procedure->id, 'procedure_name' => $procedure->name, 'fee' => $procedure->fee, 'anaesthesia_fee' => $procedure->anaesthesia_fee];
            }
            if ($other) {
                // what was signed and checked was for another operation, or another side
                $d += ['consent_by' => null, 'consent_name' => null, 'consent_note' => null, 'consent_at' => null, 'consent_recorded_by' => null];
                $b->checks()->get()->each->delete();
            } elseif ($moved && ! $at->isSameDay($b->scheduled_at)) {
                $b->checks()->get()->each->delete(); // another day: fasting, washing... are done again; the consent stays
            }
            $another = (int) $procedure->id !== (int) $b->procedure_id;
            $b->update($d + ['scheduled_at' => $at]);
            if ($another) {
                TheatreCosts::giveKit($b);
            }

            return $b;
        });
    }

    public static function cancel(TheatreBooking $b, $reason, $note, $user_id): void
    {
        if ($b->status !== 'scheduled') {
            throw new TheatreException(__('theatre.e_started'));
        }
        if (! in_array($reason, self::REASONS, true)) {
            throw new TheatreException(__('theatre.e_why'));
        }
        $note = trim((string) $note);
        if ($reason === 'other' && mb_strlen($note) < 3) {
            throw new TheatreException(__('theatre.e_why_words'));
        }
        $b->update(['status' => 'cancelled', 'cancel_reason' => $reason, 'cancel_note' => $note !== '' ? mb_substr($note, 0, 250) : null, 'cancelled_at' => now(), 'cancelled_by' => $user_id]);
        SurgeryPlan::cancelled($b); // still needed: back on the list of those who wait for a day
    }

    /** Cancelled by mistake: back on the programme, as it was. */
    public static function restore(TheatreBooking $b): void
    {
        if ($b->status !== 'cancelled') {
            throw new TheatreException(__('theatre.e_not_cancelled'));
        }
        if (optional($b->patient->patientDetails)->deceased_at) {
            throw new TheatreException(__('theatre.e_deceased'));
        }
        $b->update(['status' => 'scheduled', 'cancel_reason' => null, 'cancel_note' => null, 'cancelled_at' => null, 'cancelled_by' => null]);
        SurgeryPlan::restored($b);
    }

    // ------------------------------------------------------------------ consent

    public static function consent(TheatreBooking $b, array $in, $user_id): void
    {
        if ($b->status === 'cancelled') {
            throw new TheatreException(__('theatre.e_cancelled'));
        }
        $by = $in['by'] ?? '';
        $name = trim((string) ($in['name'] ?? ''));
        $note = trim((string) ($in['note'] ?? ''));
        if (! in_array($by, self::CONSENT, true)) {
            throw new TheatreException(__('theatre.e_consent_who'));
        }
        if (! in_array($by, ['patient', 'refused'], true) && mb_strlen($name) < 3) {
            throw new TheatreException(__($by === 'doctors' ? 'theatre.e_consent_doctors' : 'theatre.e_consent_name'));
        }
        if ($by === 'refused' && mb_strlen($note) < 3) {
            throw new TheatreException(__('theatre.e_why_words'));
        }
        $b->update(['consent_by' => $by, 'consent_name' => $name !== '' ? mb_substr($name, 0, 150) : null, 'consent_note' => $note !== '' ? mb_substr($note, 0, 250) : null,
            'consent_at' => self::time($in['at'] ?? null), 'consent_recorded_by' => $user_id]);
    }

    // ------------------------------------------------------------------ the checks

    /** "Now", or the time given (never to come, not older than two days). */
    public static function time($at): Carbon
    {
        $at = trim((string) $at);
        if ($at === '') {
            return now();
        }
        try {
            $t = Carbon::createFromFormat('Y-m-d H:i', $at)->second(0);
        } catch (\Exception $e) {
            throw new TheatreException(__('theatre.e_time'));
        }
        if ($t->gt(now()->addMinutes(2))) {
            throw new TheatreException(__('theatre.e_future'));
        }

        return $t;
    }

    /** One check of an operation. $in: a[item], n[item] (words), at, why, sure, and what the step adds. */
    public static function record(TheatreBooking $b, $step, array $in, $user_id, $fix = false): TheatreCheck
    {
        if (! isset(self::ITEMS[$step])) {
            throw new TheatreException(__('messages.something_went_wrong'));
        }

        return DB::transaction(function () use ($b, $step, $in, $user_id, $fix) {
            $b = TheatreBooking::lockForUpdate()->findOrFail($b->id);
            $b->load('checks.by');
            $checks = $b->checks->keyBy('step');
            $old = $checks[$step] ?? null;
            if ($b->status === 'cancelled') {
                throw new TheatreException(__('theatre.e_cancelled'));
            }
            if ($old && ! ($fix && self::correctable($b, $step))) {
                throw new TheatreException($old->skipped || $fix ? __('theatre.e_passed') : __('theatre.e_already', ['name' => trim(optional($old->by)->user_full_name), 'time' => $old->done_at->format('H:i')]));
            }
            if (! $old) {
                self::inOrder($b, $step, $checks);
            }

            // every question answered
            $a = (array) ($in['a'] ?? []);
            $n = (array) ($in['n'] ?? []);
            $answers = $notes = $errors = $bad = [];
            foreach (self::items($b, $step) as $item => [$choices, $critical]) {
                $v = $a[$item] ?? '';
                if (! in_array($v, $choices, true)) {
                    $errors[$item] = __('theatre.e_answer');
                    continue;
                }
                $answers[$item] = $v;
                $words = mb_substr(trim((string) ($n[$item] ?? '')), 0, 250);
                if ($words !== '') {
                    $notes[$item] = $words;
                } elseif (in_array($v, self::TELL[$step.'.'.$item] ?? [], true)) {
                    $errors[$item] = __('theatre.e_tell_'.$item);
                }
                if ($critical && in_array($v, self::BAD, true)) {
                    $bad[] = __('theatre.b_'.$step.'_'.$item);
                }
            }
            if ($step === 'sign_out' && ! in_array($in['outcome'] ?? '', self::OUTCOMES, true)) {
                $errors['outcome'] = __('theatre.e_outcome');
            }
            // leaving the recovery room: the coma score (optional), read with the rest
            $coma = null;
            if ($step === 'recovery' && ComaScore::ready()) {
                $coma = ComaScore::read($in, $cerr);
                if ($cerr) {
                    $errors['gcs'] = $cerr;
                }
            }
            if ($errors) {
                throw TheatreException::items($errors);
            }
            $at = $old && empty($in['at']) ? $old->done_at : self::time($in['at'] ?? null); // corrected: the time stays unless another is given
            self::timeFits($b, $step, $at);

            // the deposit of a planned operation, when the hospital wants a word about it: asked once
            if (! $old && ($step === 'ready' || ($step === 'sign_in' && ! isset($checks['ready']))) && ($w = TheatreCosts::depositWorry($b))) {
                $bad[] = $w;
            }
            if ($step === 'sign_in' && ! $b->consent_by) {
                $bad[] = __('theatre.w_consent');
            }
            if ($step === 'sign_in' && ! $old) {
                array_push($bad, ...SurgeryPlan::worries($b)); // the anaesthetist said not now, or never saw the patient
            }
            if ($step === 'time_out' && ! $old && SterileCare::ready()) {
                array_push($bad, ...SterileCare::worries($b)); // a set written for this patient, whose sterilisation failed since
            }
            if ($step === 'time_out' && ! empty($notes['antibiotic']) && ($hit = ClinicAllergies::match(ClinicAllergies::rulesFor($b->contact_id), $notes['antibiotic']))) {
                $bad[] = $hit['message'];
            }
            $vit = $step === 'recovery' ? self::readVitals($in) : null;
            if ($vit && WardCare::danger($v = (object) ($vit + array_fill_keys(array_keys(self::VITALS), null)), VisitChecks::ageOf($b->contact_id))) {
                $bad[] = __('theatre.q_vitals', ['v' => WardCare::vitalsLine($v)]);
            }
            if ($coma) {
                foreach (self::comaWorries($b, $coma, $at, ($answers['awake'] ?? '') === 'yes') as $w) {
                    $bad[] = $w;
                }
            }
            $why = mb_substr(trim((string) ($in['why'] ?? '')), 0, 190);
            if ($bad && mb_strlen($why) < 3) {
                throw TheatreException::ask($bad, true);
            }

            $comaWas = $old ? ($old->notes['coma_id'] ?? null) : null;
            $row = ['answers' => $answers, 'notes' => $notes ?: null, 'why_anyway' => $bad ? $why : null, 'done_at' => $at, 'done_by' => $user_id];
            if ($old) {
                $old->update($row);
                $check = $old;
            } else {
                $check = TheatreCheck::create($row + ['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'step' => $step]);
            }
            if ($step === 'ready' && ($answers['kit'] ?? '') === 'yes' && TheatreCosts::ready() && $b->kitLines()->whereNull('got_at')->exists()) {
                TheatreCosts::got($b, null, true, $user_id); // "the kit is here": all of it
            }
            if ($step === 'time_out') {
                $b->update(['status' => 'in_progress', 'started_at' => $at] + self::people($b, $in));
            }
            if ($step === 'sign_out') {
                $b->update(array_filter(['blood_loss' => is_numeric($in['blood_loss'] ?? null) ? max(0, min(20000, (int) $in['blood_loss'])) : null], fn ($x) => $x !== null)
                    + ['status' => 'completed', 'ended_at' => $at, 'outcome' => $in['outcome']]);
                self::bill($b, $in, $user_id);
            }
            if ($step === 'recovery') {
                $vital = self::backToWard($b, $check, $in, $vit, $at, $user_id);
                if ($coma || $comaWas) {
                    $reading = self::keepComa($b, $coma, $at, $vital, $comaWas, $user_id);
                    $n = (array) $check->notes;
                    unset($n['coma_id']);
                    if ($reading) {
                        $n['coma_id'] = $reading->id;
                        $check->setRelation('coma', $reading);
                    }
                    $check->update(['notes' => $n ?: null]);
                }
            }
            if (in_array($step, ['time_out', 'sign_out'], true)) {
                StaffShares::refresh($b); // what each person earns, once it is finished
            }

            return $check;
        });
    }

    private static function inOrder(TheatreBooking $b, $step, $checks): void
    {
        $started = $b->status !== 'scheduled';
        if (in_array($step, ['ready', 'sign_in', 'time_out'], true) && $started) {
            throw new TheatreException(__('theatre.e_started'));
        }
        if (in_array($step, ['sign_in', 'time_out'], true) && $b->consent_by === 'refused') {
            throw new TheatreException(__('theatre.e_refused'));
        }
        if ($step === 'ready' && isset($checks['sign_in'])) {
            throw new TheatreException(__('theatre.e_passed'));
        }
        if ($step === 'time_out' && ! isset($checks['sign_in'])) {
            throw new TheatreException(__('theatre.e_sign_in_first'));
        }
        if ($step === 'sign_out' && $b->status !== 'in_progress') {
            throw new TheatreException(__($b->status === 'completed' ? 'theatre.e_passed' : 'theatre.e_not_started'));
        }
        if ($step === 'recovery' && ($b->status !== 'completed' || $b->outcome === 'died')) {
            throw new TheatreException(__('theatre.e_not_finished'));
        }
    }

    /** The order of the times: the cut after the anaesthesia, the end after the cut... */
    private static function timeFits(TheatreBooking $b, $step, Carbon $at): void
    {
        $c = $b->checks->keyBy('step');
        $after = ['time_out' => optional($c['sign_in'] ?? null)->done_at, 'sign_out' => $b->started_at, 'recovery' => $b->ended_at][$step] ?? null;
        if ($after && $at->copy()->second(59)->lt($after)) {
            throw new TheatreException(__('theatre.e_before', ['time' => $after->format('d/m H:i')]));
        }
        if ($at->lt(now()->subDays(7))) {
            throw new TheatreException(__('theatre.e_time'));
        }
    }

    /** Who is in the room, said at "before the cut". */
    private static function people(TheatreBooking $b, array $in): array
    {
        $staff = fn ($id) => $id ? (\App\User::where('business_id', $b->business_id)->where('id', (int) $id)->value('id') ?: null) : null;
        if (isset($in['team']) && is_array($in['team'])) {
            $b->team()->get()->each->delete();
            foreach (self::ROLES as $role) {
                $id = $staff($in['team'][$role] ?? null);
                $name = mb_substr(trim((string) ($in['team'][$role.'_name'] ?? '')), 0, 150);
                if ($id || $name !== '') {
                    TheatreTeamMember::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'role' => $role, 'user_id' => $id, 'name' => $id ? null : $name]);
                }
            }
        }

        return array_filter(['surgeon_id' => $staff($in['surgeon_id'] ?? null), 'anaesthetist_id' => $staff($in['anaesthetist_id'] ?? null),
            'anaesthesia' => in_array($in['anaesthesia'] ?? '', self::ANAESTHESIA, true) ? $in['anaesthesia'] : null]);
    }

    /** A life in danger: the operation starts now; the checks not done are marked so, with the reason. */
    public static function startNow(TheatreBooking $b, $why, $user_id): void
    {
        $why = mb_substr(trim((string) $why), 0, 190);
        DB::transaction(function () use ($b, $why, $user_id) {
            $b = TheatreBooking::lockForUpdate()->findOrFail($b->id);
            if ($b->status !== 'scheduled') {
                throw new TheatreException(__('theatre.e_started'));
            }
            if ($b->consent_by === 'refused') {
                throw new TheatreException(__('theatre.e_refused'));
            }
            if (mb_strlen($why) < 3) {
                throw new TheatreException(__('theatre.e_why_words'));
            }
            foreach (['sign_in', 'time_out'] as $s) {
                if (! $b->checks()->where('step', $s)->exists()) {
                    TheatreCheck::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'step' => $s, 'skipped' => 1, 'why_anyway' => $why, 'done_at' => now(), 'done_by' => $user_id]);
                }
            }
            $b->update(['status' => 'in_progress', 'started_at' => now(), 'urgency' => 'emergency']);
        });
    }

    // ------------------------------------------------------------------ money

    /** The operation and the anaesthesia on the patient's bill, once. Stopped early or died: what is charged is decided then. */
    private static function bill(TheatreBooking $b, array $in, $user_id): void
    {
        if ($b->fee_charged) {
            return;
        }
        $total = (float) $b->total_fee;
        if ($b->outcome !== 'done' && isset($in['charge'])) {
            $total = $in['charge'] === 'none' ? 0.0 : ($in['charge'] === 'part' ? min($total, max(0, (float) (new Util())->num_uf($in['charge_amount'] ?? 0))) : $total);
        }
        if ($total > 0) {
            // the stay it was done in; not one that ended before (came for tests, went home, came back for the day)
            $stay = $b->admission_id ? Admission::find($b->admission_id) : null;
            if (! $stay || ($stay->status !== 'active' && $stay->discharge_date && $b->started_at && $stay->discharge_date->lt($b->started_at))) {
                $stay = WardCare::activeAdmission($b->business_id, $b->contact_id);
                $b->admission_id = optional($stay)->id;
            }
            $location_id = $stay ? (new AdmissionBill())->locationFor($stay) : \App\BusinessLocation::where('business_id', $b->business_id)->value('id');
            if ($location_id) {
                $invoice = (new HospitalBillingUtil())->chargePatientFee([
                    'business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'amount' => $total, 'charge_type' => 'procedure', 'description' => $b->procedure_name.' · '.$b->ref_no,
                    'location_id' => $location_id, 'visit_id' => $b->visit_id ?: optional($stay)->visit_id, 'admission_id' => optional($stay)->id, 'created_by' => $user_id, 'reference_type' => 'theatre_booking',
                ]);
            }
            if ($stay && ! $b->admission_id) {
                $b->admission_id = $stay->id; // admitted between the booking and the operation
            }
        }
        $b->fee_charged = 1;
        $b->charged_amount = $total;
        if (TheatreCosts::ready()) {
            $b->fee_transaction_id = isset($invoice) ? optional($invoice)->id : null;
        }
        $b->save();
        if (empty($stay)) {
            TheatreCosts::useHeld($b, $user_id); // the deposit pays it at once
        }
    }

    // ------------------------------------------------------------------ readings, recovery

    const VITALS = ['bp_systolic' => [40, 300], 'bp_diastolic' => [20, 200], 'pulse' => [20, 260], 'spo2' => [30, 100], 'respiratory_rate' => [4, 90], 'temperature' => [25, 44]];

    public static function readVitals(array $in): array
    {
        $out = $err = [];
        foreach (self::VITALS as $k => [$min, $max]) {
            $v = str_replace(',', '.', trim((string) ($in[$k] ?? '')));
            if ($v === '') {
                continue;
            }
            if (! is_numeric($v) || $v < $min || $v > $max) {
                $err[$k] = __('theatre.e_value', ['what' => __('theatre.v_'.$k), 'min' => $min, 'max' => $max]);
            } else {
                $out[$k] = $k === 'temperature' ? round((float) $v, 1) : (int) round((float) $v);
            }
        }
        if (isset($out['bp_systolic'], $out['bp_diastolic']) && $out['bp_diastolic'] >= $out['bp_systolic']) {
            $err['bp_diastolic'] = __('theatre.e_bp');
        }
        if ($err) {
            throw TheatreException::items($err);
        }

        return $out;
    }

    /** One line of the anaesthesia chart. */
    public static function reading(TheatreBooking $b, array $in, $user_id): TheatreReading
    {
        if (! self::takesReadings($b)) {
            throw new TheatreException(__('theatre.e_no_reading'));
        }
        $v = self::readVitals($in);
        $given = mb_substr(trim((string) ($in['given'] ?? '')), 0, 250);
        // in the recovery room (after the operation): the coma score too
        $coma = null;
        if (self::comaInReadings($b)) {
            $coma = ComaScore::read($in, $cerr);
            if ($cerr) {
                throw TheatreException::items(['gcs' => $cerr]);
            }
        }
        if (! $v && $given === '' && ! $coma) {
            throw new TheatreException(__('theatre.e_empty'));
        }
        $at = self::time($in['at'] ?? null);
        if ($given !== '' && empty($in['sure']) && ($hit = ClinicAllergies::match(ClinicAllergies::rulesFor($b->contact_id), $given))) {
            throw TheatreException::ask([$hit['message']]);
        }

        return DB::transaction(function () use ($b, $v, $at, $given, $user_id, $coma) {
            $r = TheatreReading::create($v + ['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'taken_at' => $at, 'given' => $given ?: null, 'recorded_by' => $user_id]);
            if ($coma) {
                $r->setRelation('coma', self::keepComa($b, $coma, $at, null, null, $user_id));
            }

            return $r;
        });
    }

    /** The recovery room: the operation is over, readings still taken. */
    public static function comaInReadings(TheatreBooking $b): bool
    {
        return ComaScore::ready() && $b->status === 'completed' && self::takesReadings($b);
    }

    /** The coma scores of an operation, by the time they were taken ('Y-m-d H:i:s'). */
    public static function comaByTime(TheatreBooking $b): array
    {
        return ComaScore::ready() ? \App\ComaScore::where('business_id', $b->business_id)->where('theatre_booking_id', $b->id)->get()
            ->keyBy(fn ($r) => $r->observed_at->format('Y-m-d H:i'))->all() : [];
    }

    public static function takesReadings(TheatreBooking $b): bool
    {
        $c = $b->checks->keyBy('step');

        return $b->status === 'in_progress' || ($b->status === 'scheduled' && isset($c['sign_in'])) || ($b->status === 'completed' && isset($c['sign_out']) && $b->ended_at && $b->ended_at->gt(now()->subDay()));
    }

    /**
     * What a coma score in the recovery room says before it is kept: worse than before, a fixed or unequal pupil, a weak
     * side, a deep score - and, leaving the room, "awake" ticked with less than the full score.
     */
    private static function comaWorries(TheatreBooking $b, array $coma, Carbon $at, bool $awake): array
    {
        $probe = new \App\ComaScore($coma + ['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'observed_at' => $at]);
        $w = array_values(ComaScore::worries($probe, ComaScore::before($probe)));
        if (! $w && $awake && $coma['total'] !== null && (int) $coma['total'] < ComaScore::MAX[$coma['scale']]) {
            $w[] = __('theatre.q_coma_awake', ['score' => ComaScore::short($probe)]);
        }

        return $w;
    }

    /** The coma score of the operation: kept with it, on the ward's chart when the patient has a stay; corrected in place. */
    private static function keepComa(TheatreBooking $b, ?array $coma, Carbon $at, $vital, $was, $user_id): ?\App\ComaScore
    {
        $old = $was ? \App\ComaScore::where('business_id', $b->business_id)->find($was) : null;
        if (! $coma) {
            if ($old) {
                $old->delete();
            }

            return null;
        }
        if ($old) {
            $old->update(array_intersect_key($coma, array_flip(['scale', 'eyes', 'words', 'moves', 'total', 'pupil_r', 'pupil_l', 'pupil_size', 'limbs']))
                + ['observed_at' => $at, 'recorded_by' => $user_id, 'nursing_vital_id' => optional($vital)->id ?? $old->nursing_vital_id]);

            return $old;
        }
        $stay = $b->admission_id ? Admission::where('status', 'active')->find($b->admission_id) : null;

        return ComaScore::record($b->business_id, $b->contact_id, $coma, ['visit_id' => $b->visit_id ?: optional($stay)->visit_id, 'admission_id' => optional($stay)->id,
            'nursing_vital_id' => optional($vital)->id, 'theatre_booking_id' => $b->id, ], $user_id, $at);
    }

    /** Out of the recovery room: the last signs go to the ward's chart, where the nurse and the doctor see them. */
    private static function backToWard(TheatreBooking $b, TheatreCheck $check, array $in, array $vit, Carbon $at, $user_id): ?NursingVital
    {
        $n = (array) $check->notes;
        $n['to'] = in_array($in['to'] ?? '', self::GOING, true) ? $in['to'] : 'ward';
        $nurse = ! empty($in['handed_to']) ? \App\User::where('business_id', $b->business_id)->find((int) $in['handed_to']) : null;
        if ($nurse) {
            $n['handed_to'] = trim($nurse->user_full_name);
        }
        $check->update(['notes' => $n]);
        if (! $vit) {
            return null;
        }
        TheatreReading::updateOrCreate(['theatre_booking_id' => $b->id, 'taken_at' => $at], $vit + ['business_id' => $b->business_id, 'recorded_by' => $user_id]);
        $stay = $b->admission_id ? Admission::where('status', 'active')->find($b->admission_id) : null;
        if ($stay) {
            return NursingVital::updateOrCreate(['admission_id' => $stay->id, 'observed_at' => $at, 'notes' => __('theatre.after_op')], $vit + ['business_id' => $b->business_id, 'contact_id' => $stay->contact_id, 'recorded_by' => $user_id]);
        }

        return null;
    }

    // ------------------------------------------------------------------ the report, notes

    /** Until when can the report be written or changed? Always the first time; 48 hours after that. */
    public static function reportOpen(TheatreBooking $b): bool
    {
        return in_array($b->status, ['in_progress', 'completed'], true) && (! $b->reported_at || $b->reported_at->gt(now()->subHours(self::REPORT_HOURS)));
    }

    public static function report(TheatreBooking $b, array $in, $user_id): void
    {
        if (! self::reportOpen($b)) {
            throw new TheatreException(__($b->reported_at ? 'theatre.e_report_closed' : 'theatre.e_not_started'));
        }
        $t = fn ($k, $n) => ($v = trim((string) ($in[$k] ?? ''))) !== '' ? mb_substr($v, 0, $n) : null;
        if (! $t('intraop_notes', 10000)) {
            throw TheatreException::items(['intraop_notes' => __('theatre.e_report')]);
        }
        $loss = trim((string) ($in['blood_loss'] ?? ''));
        if ($loss !== '' && (! ctype_digit($loss) || (int) $loss > 20000)) {
            throw TheatreException::items(['blood_loss' => __('theatre.e_value', ['what' => __('theatre.blood_loss'), 'min' => 0, 'max' => 20000])]);
        }
        $b->update(['done_name' => $t('done_name', 190), 'intraop_notes' => $t('intraop_notes', 10000), 'complications' => $t('complications', 3000), 'specimens' => $t('specimens', 250), 'postop_notes' => $t('postop_notes', 10000),
            'blood_loss' => $loss === '' ? null : (int) $loss] + ($b->status === 'completed' ? ['reported_at' => $b->reported_at ?: now(), 'reported_by' => $b->reported_by ?: $user_id] : []));
    }

    public static function note(TheatreBooking $b, $body, $user_id): void
    {
        $body = trim((string) $body);
        if (mb_strlen($body) < 3) {
            throw new TheatreException(__('theatre.e_note'));
        }
        TheatreNote::create(['business_id' => $b->business_id, 'theatre_booking_id' => $b->id, 'kind' => 'note', 'body' => mb_substr($body, 0, 5000), 'created_by' => $user_id]);
    }

    // ------------------------------------------------------------------ the programme

    const WITH = ['patient.patientDetails', 'surgeon', 'anaesthetist', 'checks.by', 'admission.ward', 'admission.bed', 'kitLines', 'money', 'anaesthesiaVisits'];

    /** A day: the operations, and what was planned before and never happened. */
    public static function programme($business_id, Carbon $day): array
    {
        $q = fn () => TheatreBooking::forBusiness($business_id)->with(self::WITH);
        $list = $q()->whereBetween(DB::raw('COALESCE(started_at, scheduled_at)'), [$day->copy()->startOfDay(), $day->copy()->endOfDay()])->orderBy(DB::raw('COALESCE(started_at, scheduled_at)'))->get(); // (one begun at once, on the day it was done)
        $now = $day->isToday() ? $q()->where('status', 'in_progress')->whereNotIn('id', $list->pluck('id'))->orderBy('started_at')->get() : collect();
        $left = $day->isToday() ? $q()->where('status', 'scheduled')->where('scheduled_at', '<', $day->copy()->startOfDay())->orderByDesc('scheduled_at')->limit(30)->get() : collect();

        return ['list' => $now->merge($list), 'left' => $left];
    }

    /** Rooms already written, to choose from. */
    public static function rooms($business_id): array
    {
        $r = TheatreBooking::forBusiness($business_id)->whereNotNull('room')->distinct()->orderBy('room')->limit(20)->pluck('room')->all();

        return $r ?: [__('theatre.room_1')];
    }

    /** The last results and the blood group, for whoever prepares the patient. */
    public static function facts(TheatreBooking $b): array
    {
        $hb = DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->where('r.business_id', $b->business_id)->where('r.contact_id', $b->contact_id)->whereNull('r.deleted_at')
            ->whereIn('r.status', ['resulted', 'validated'])->where('r.resulted_at', '>=', now()->subDays(60))->whereNotNull('l.result_value')->orderByDesc('r.resulted_at')->limit(6)
            ->get(['r.id', 'l.test_name', 'l.result_value', 'l.unit', 'l.result_flag', 'r.resulted_at']);

        $group = optional($b->patient->patientDetails)->blood_group; // not on the file: the laboratory may have found it
        $group = $group ?: DB::table('lab_request_lines as l')->join('lab_requests as r', 'r.id', '=', 'l.lab_request_id')->where('r.business_id', $b->business_id)->where('r.contact_id', $b->contact_id)->whereNull('r.deleted_at')
            ->whereIn('r.status', ['resulted', 'validated'])->where(fn ($q) => $q->where('l.test_name', 'like', '%blood group%')->orWhere('l.test_name', 'like', '%groupe sanguin%'))->whereNotNull('l.result_value')->orderByDesc('r.resulted_at')->value('l.result_value');

        $earlier = TheatreBooking::forBusiness($b->business_id)->where('contact_id', $b->contact_id)->where('id', '!=', $b->id)->where('status', 'completed')
            ->where(DB::raw('COALESCE(started_at, scheduled_at)'), '<', $b->started_at ?: ($b->status === 'scheduled' ? now() : $b->scheduled_at))->orderByDesc('started_at')->limit(5)->get();

        return ['earlier' => $earlier, 'blood_group' => $group ? mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags($group))), 0, 40) : null, 'labs' => $hb];
    }

    // ------------------------------------------------------------------ who is called

    /** For the nurse of a ward: patients of the next hours not yet ready. */
    public static function toPrepare($business_id, $user): array
    {
        if (! self::available()) {
            return [];
        }
        $ward = $user->clinic_ward_id ? (int) $user->clinic_ward_id : null;

        return TheatreBooking::forBusiness($business_id)->where('status', 'scheduled')->whereBetween('scheduled_at', [now()->subHours(3), now()->addHours(16)])
            ->whereDoesntHave('checks')->whereHas('admission', fn ($a) => $a->where('status', 'active')->when($ward, fn ($q) => $q->where('ward_id', $ward)))
            ->with(['patient', 'admission.ward'])->orderBy('scheduled_at')->limit(6)->get()->all();
    }

    /** For the surgeon: reports to write (shape of WardCare::forDoctor). */
    public static function forDoctor($business_id, $user_id): array
    {
        if (! self::available()) {
            return [];
        }

        return TheatreBooking::forBusiness($business_id)->where('status', 'completed')->whereNull('reported_at')
            ->where(fn ($q) => $q->where('surgeon_id', $user_id)->orWhere(fn ($w) => $w->whereNull('surgeon_id')->where('created_by', $user_id))) // no surgeon said: whoever booked it
            ->whereBetween('ended_at', [now()->subDays(14), now()->subMinutes(20)])->with('patient')->orderBy('ended_at')->limit(6)->get()
            ->map(fn ($b) => ['key' => 'opr'.$b->id, 'kind' => 'result', 'urgent' => false, 'icon' => 'fa-cut', 'peek' => __('theatre.al_report'), 'title' => __('theatre.al_report_of', ['name' => optional($b->patient)->name]),
                'sub' => $b->procedure_name.' · '.$b->ended_at->format('d/m H:i')])->all();
    }

    // ------------------------------------------------------------------ the follow-up

    /** Between two days: done, cancelled and moved with why, the checks, the delays, what went wrong. */
    public static function followUp($business_id, Carbon $from, Carbon $to): array
    {
        $from = $from->copy()->startOfDay();
        $to = $to->copy()->endOfDay();
        $all = TheatreBooking::forBusiness($business_id)->whereBetween(DB::raw('COALESCE(started_at, scheduled_at)'), [$from, $to])
            ->with(['patient', 'surgeon', 'checks.by', 'canceller'])->orderByDesc(DB::raw('COALESCE(started_at, scheduled_at)'))->get();
        $done = $all->where('status', 'completed');
        $new = $done->filter(fn ($b) => $b->checks->isNotEmpty()); // from before the checks existed: counted as done, not judged
        $moved = TheatreNote::where('business_id', $business_id)->where('kind', 'moved')->whereBetween('created_at', [$from, $to])->whereHas('booking')->with('booking.patient')->get();
        $steps = [];
        foreach (self::WHO as $s) {
            $steps[$s] = $new->filter(fn ($b) => ($c = $b->checks->firstWhere('step', $s)) && ! $c->skipped)->count();
        }
        $delays = $done->map(fn ($b) => self::delay($b))->filter(fn ($d) => $d !== null);
        $look = [];
        foreach ($all->where('status', '!=', 'cancelled') as $b) {
            $what = [];
            foreach ($b->checks as $c) {
                if ($c->why_anyway) {
                    $bad = collect((array) $c->answers)->filter(fn ($a, $i) => in_array($a, self::BAD, true) && ! empty((self::ITEMS[$c->step][$i] ?? self::CS_ITEMS[$c->step][$i] ?? [0, 0])[1]))->keys()->map(fn ($i) => __('theatre.b_'.$c->step.'_'.$i))->implode(', ');
                    $what[] = ($c->skipped ? __('theatre.w_skipped', ['step' => __('theatre.s_'.$c->step)]) : ($bad ?: __($c->step === 'sign_in' ? 'theatre.w_no_consent' : 'theatre.s_'.$c->step))).': '.$c->why_anyway;
                }
                if (($c->notes['equipment'] ?? null) && ($c->answers['equipment'] ?? '') === 'problem') {
                    $what[] = __('theatre.b_sign_out_equipment').': '.$c->notes['equipment'];
                }
            }
            if ($b->outcome === 'stopped' || $b->outcome === 'died') {
                $what[] = __('theatre.o_'.$b->outcome);
            }
            if ($b->complications) {
                $what[] = __('theatre.complications').': '.mb_strimwidth($b->complications, 0, 160, '…');
            }
            if ($b->status === 'completed' && ! $b->reported_at) {
                $what[] = __('theatre.w_report');
            }
            if ($what) {
                $look[] = ['b' => $b, 'what' => array_values(array_unique($what))];
            }
        }

        return ['from' => $from, 'to' => $to, 'planned' => $all->count(), 'done' => $done->count(), 'emergency' => $done->where('urgency', 'emergency')->count(), 'cancelled' => $all->where('status', 'cancelled')->values(),
            'left' => $all->where('status', 'scheduled')->filter(fn ($b) => $b->scheduled_at->lt(now()->startOfDay()))->count(), 'moved' => $moved, 'with_checks' => $new->count(), 'steps' => $steps,
            'full' => $new->filter(fn ($b) => collect(self::WHO)->every(fn ($s) => ($c = $b->checks->firstWhere('step', $s)) && ! $c->skipped))->count(),
            'on_time' => $delays->filter(fn ($d) => $d <= 30)->count(), 'timed' => $delays->count(), 'delay' => $delays->count() ? (int) round($delays->map(fn ($d) => max(0, $d))->avg()) : 0,
            'no_report' => $done->whereNull('reported_at')->count(), 'stopped' => $done->where('outcome', 'stopped')->count(), 'died' => $done->where('outcome', 'died')->count(),
            'reasons' => $all->where('status', 'cancelled')->pluck('cancel_reason')->merge($moved->pluck('reason'))->map(fn ($r) => $r ?: 'other')->countBy()->sortDesc(),
            'by_op' => $done->groupBy(fn ($b) => $b->done_name ?: $b->procedure_name)->map(fn ($g) => ['n' => $g->count(),
                'min' => ($m = $g->filter(fn ($b) => $b->started_at && $b->ended_at)->map(fn ($b) => $b->started_at->diffInMinutes($b->ended_at)))->count() ? (int) round($m->avg()) : null])->sortByDesc('n')->take(15), 'look' => array_slice($look, 0, 200)];
    }
}
