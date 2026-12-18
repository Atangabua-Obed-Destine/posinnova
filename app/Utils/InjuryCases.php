<?php

namespace App\Utils;

use App\ClinicDocument;
use App\InjuryCase;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova hospital: accidents and violence: the register, the certificates (on the day, and when it is healed), and to
 * whom each paper was given.
 *
 * Rules of the certificate (medico-legal practice in Cameroon: Nseme et al., Health Sci. Dis. 19(2), 2018):
 *   - what the person says happened, what the doctor sees, how many days the person cannot live normally (ITT)
 *   - no diagnosis: it is read by others than doctors
 *   - given to the person (or the parent); to the police or the court on their written request
 *   - a certificate is never changed: it is cancelled, and written again
 */
class InjuryCases
{
    const CAUSES = ['road', 'assault', 'partner', 'sexual', 'work', 'home', 'sport', 'bite', 'self', 'other'];

    const ROLES = ['foot', 'bike_driver', 'bike_rider', 'car_driver', 'car_rider', 'cycle', 'other'];

    const PARTS = ['head', 'face', 'eye', 'ear', 'nose', 'mouth', 'neck', 'chest', 'back', 'belly', 'hip', 'private', 'shoulder', 'arm', 'elbow', 'forearm', 'wrist', 'hand', 'finger', 'thigh', 'knee', 'leg', 'ankle', 'foot', 'toe', 'other'];

    const KINDS = ['wound', 'graze', 'bruise', 'haematoma', 'swelling', 'burn', 'fracture', 'dislocation', 'tooth', 'other'];

    const SIDES = ['left', 'right', 'both', 'middle'];

    const ASKED = ['patient', 'guardian', 'police', 'court', 'insurer', 'other'];

    const HANDED = ['patient', 'guardian', 'police', 'court', 'other'];

    /** Days usually written, to help (the doctor decides). Nseme et al. 2018. */
    const ITT = ['head' => '4–7', 'cornea' => '4–7', 'black_eye' => '4–7', 'orbit' => '15–21', 'nose' => '4–7', 'nose_moved' => '10–15', 'eardrum' => '≥ 10', 'tooth' => '< 8', 'jaw' => '≥ 15', 'jaw_tied' => '> 30', 'neck_bruise' => '4–7', 'neck_sprain' => '7–10',
        'ribs' => '10–15', 'collarbone' => '35–40', 'shoulder_blade' => '35–40', 'shoulder_out' => '28–35', 'elbow_out' => '28–35', 'scaphoid' => '60–90', 'hand_bone' => '21–25', 'finger' => '15–21',
        'pelvis' => '≥ 45', 'hip_out' => '30', 'hip_broken' => '120', 'kneecap_out' => '60–90', 'kneecap' => '90', 'leg' => '≥ 45', 'ankle_mild' => '6–10', 'ankle' => '21–30', 'toe' => '21–30', 'shock' => '4–7', ];

    /** Not to forget: what => [for which causes (null = all), hours in which it still helps]. */
    const CARE = ['tetanus' => [null, null], 'rabies' => [['bite'], null], 'hiv_prev' => [['sexual'], 72], 'pregnancy' => [['sexual'], 120], 'sti' => [['sexual'], null], 'hepb' => [['sexual'], null], 'support' => [['sexual', 'partner', 'self'], null]];

    const CARE_DONE = ['done', 'no_need', 'refused'];

    const PAPERS = ['injury_certificate', 'healing_certificate'];

    public static function find($business_id, $id): InjuryCase
    {
        return InjuryCase::forBusiness($business_id)->with(['patient.patientDetails', 'admission', 'papers.issuer', 'by'])->findOrFail($id);
    }

    // ------------------------------------------------------------------ writing the accident

    protected static function read(array $in, array &$err): array
    {
        $cause = R::one($in, 'cause', self::CAUSES);
        if (! $cause) {
            $err['cause'] = __('reg.e_cause');
        }
        $time = trim((string) ($in['happened_time'] ?? ''));
        if ($time !== '' && ! preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/', $time)) {
            $err['happened_time'] = __('reg.e_time');
            $time = '';
        }
        $time = $time !== '' ? str_pad($time, 5, '0', STR_PAD_LEFT) : null;
        $on = R::past($in, 'happened_on', $err);
        if ($on && $time && Carbon::parse($on->toDateString().' '.$time)->gt(now()->addMinutes(5))) {
            $err['happened_time'] = __('reg.e_future');
        }
        $road = $cause === 'road';

        return ['cause' => $cause, 'happened_on' => $on, 'happened_time' => $time, 'happened_where' => R::text($in, 'happened_where', 190), 'how' => R::text($in, 'how', 3000),
            'road_role' => $road ? R::one($in, 'road_role', self::ROLES) : null, 'road_with' => $road ? R::text($in, 'road_with', 190) : null, 'protected' => $road ? R::one($in, 'protected', ['yes', 'no', 'unknown']) : null,
            'police' => R::one($in, 'police', ['yes', 'no', 'unknown']), 'police_unit' => R::text($in, 'police_unit', 150), 'requisition_no' => R::text($in, 'requisition_no', 80), 'requisition_on' => R::past($in, 'requisition_on', $err), ];
    }

    public static function open($business_id, array $in, $user_id): InjuryCase
    {
        $err = [];
        $p = R::patient($business_id, $in['contact_id'] ?? null);
        if (! $p) {
            $err['contact_id'] = __('reg.e_patient');
        }
        $f = self::read($in, $err);
        if (! $f['happened_on'] && empty($err['happened_on']) && empty($in['day_unknown'])) {
            $err['happened_on'] = __('reg.e_day');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if (empty($in['sure'])) {
            $twin = InjuryCase::forBusiness($business_id)->valid()->where('contact_id', $p->id)->where('created_at', '>=', now()->subDays(3))->where('cause', $f['cause'])->first();
            if ($twin) {
                throw Stop::ask([__('reg.q_twice', ['no' => $twin->number, 'name' => $p->name])]);
            }
        }

        return DB::transaction(fn () => InjuryCase::create($f + self::links($business_id, $p->id, $in) + ['business_id' => $business_id, 'contact_id' => $p->id, 'number' => R::number($business_id, 'injury_cases', 'ACC'), 'created_by' => $user_id]));
    }

    /** The stay or the visit it belongs to: what was given, else the one that is open. */
    protected static function links($business_id, $contact_id, array $in): array
    {
        $of = fn ($table) => DB::table($table)->where('business_id', $business_id)->where('contact_id', $contact_id)->whereNull('deleted_at');
        $a = ! empty($in['admission_id']) ? $of('admissions')->where('id', (int) $in['admission_id'])->value('id') : optional(WardCare::activeAdmission($business_id, $contact_id))->id;
        $v = ! empty($in['visit_id']) ? $of('visits')->where('id', (int) $in['visit_id'])->value('id') : null;

        return ['admission_id' => $a, 'visit_id' => $v ?: $of('visits')->where('created_at', '>=', now()->subDays(3))->orderByDesc('id')->value('id')];
    }

    /** Said at the arrival of an emergency in one word: the line of the register is there, the rest is written later. */
    public static function fromEmergency($visit, ?string $cause, $user_id): ?InjuryCase
    {
        if (! in_array($cause, self::CAUSES, true) || ! R::on($visit->business_id)) {
            return null;
        }
        $had = InjuryCase::forBusiness($visit->business_id)->valid()->where('visit_id', $visit->id)->first();

        return $had ?: DB::transaction(fn () => InjuryCase::create(['business_id' => $visit->business_id, 'contact_id' => $visit->contact_id, 'visit_id' => $visit->id, 'cause' => $cause, 'how' => $visit->chief_complaint,
            'number' => R::number($visit->business_id, 'injury_cases', 'ACC'), 'created_by' => $user_id, ]));
    }

    /** Admitted after the register was written: the stay is known from then on. */
    public static function linkStay(InjuryCase $c): void
    {
        if (! $c->admission_id && ! $c->voided_at && $c->created_at->gt(now()->subDays(15))) {
            $a = DB::table('admissions')->where('business_id', $c->business_id)->where('contact_id', $c->contact_id)->whereNull('deleted_at')
                ->whereBetween('admission_date', [$c->created_at->copy()->subDay(), $c->created_at->copy()->addDays(2)])->orderBy('id')->value('id');
            if ($a) {
                InjuryCase::where('id', $c->id)->update(['admission_id' => $a]);
                $c->admission_id = $a;
                $c->syncOriginal()->load('admission');
            }
        }
    }

    public static function change(InjuryCase $c, array $in): void
    {
        self::live($c);
        $err = [];
        $f = self::read($in, $err);
        if ($err) {
            throw Stop::items($err);
        }
        $c->update($f);
    }

    protected static function live(InjuryCase $c): void
    {
        if ($c->voided_at) {
            throw new Stop(__('reg.e_voided'));
        }
    }

    public static function void(InjuryCase $c, array $in, $user_id): void
    {
        self::live($c);
        if ($c->papers->whereNull('voided_at')->isNotEmpty()) {
            throw new Stop(__('reg.e_has_paper'));
        }
        $why = R::text($in, 'void_reason', 190);
        if (mb_strlen((string) $why) < 4) {
            throw Stop::items(['void_reason' => __('theatre.e_why_words')]);
        }
        $c->update(['voided_at' => now(), 'voided_by' => $user_id, 'void_reason' => $why]);
    }

    // ------------------------------------------------------------------ not to forget

    public static function happenedAt(InjuryCase $c): ?Carbon
    {
        return $c->happened_on ? Carbon::parse($c->happened_on->toDateString().' '.($c->happened_time ?: '00:00')) : null;
    }

    /** [what => ['v' => answer, 'by', 'at', 'until' => until when it still helps, 'past' => too late]] */
    public static function care(InjuryCase $c): array
    {
        $out = [];
        $at = self::happenedAt($c);
        $sex = R::sex($c->patient);
        $age = R::age($c->patient);
        foreach (self::CARE as $k => [$for, $hours]) {
            if (($for && ! in_array($c->cause, $for, true)) || ($k === 'pregnancy' && ($sex === 'M' || ($age !== null && ($age < 9 || $age > 55))))) {
                continue;
            }
            $x = (array) (($c->care ?? [])[$k] ?? []);
            $until = $hours && $at ? $at->copy()->addHours($hours) : null;
            $out[$k] = ['v' => $x['v'] ?? null, 'by' => $x['by'] ?? null, 'at' => $x['at'] ?? null, 'until' => $until, 'past' => $until && $until->isPast()];
        }

        return $out;
    }

    public static function setCare(InjuryCase $c, array $in, $user_id): void
    {
        self::live($c);
        $care = (array) $c->care;
        foreach (array_keys(self::care($c)) as $k) {
            $v = R::one($in, 'care_'.$k, self::CARE_DONE);
            if ($v !== ($care[$k]['v'] ?? null)) {
                if ($v) {
                    $care[$k] = ['v' => $v, 'by' => $user_id, 'at' => now()->format('Y-m-d H:i')];
                } else {
                    unset($care[$k]);
                }
            }
        }
        $c->update(['care' => $care ?: null]);
    }

    /** The written request of an authority came, and no certificate has been written since. */
    public static function paperWaiting($business_id)
    {
        return InjuryCase::forBusiness($business_id)->valid()->whereNotNull('requisition_on')->where('requisition_on', '>=', today()->subDays(60)->toDateString())
            ->whereDoesntHave('papers', fn ($q) => $q->whereNull('voided_at'));
    }

    /** What is still to do for it: [['t' => words, 'hot' => bool]] */
    public static function todo(InjuryCase $c): array
    {
        $out = [];
        if ($c->voided_at) {
            return $out;
        }
        $papers = $c->papers->whereNull('voided_at');
        if ($c->requisition_on && $papers->isEmpty()) {
            $out[] = ['t' => __('reg.td_paper', ['date' => $c->requisition_on->format('d/m/Y')]), 'hot' => true];
        }
        if ($papers->whereNull('handed_at')->isNotEmpty()) {
            $out[] = ['t' => __('reg.td_hand'), 'hot' => false];
        }
        if ($c->created_at->gt(now()->subDays(7))) {
            foreach (self::care($c) as $k => $x) {
                if (! $x['v'] && ! $x['past']) {
                    $out[] = ['t' => __('reg.care_'.$k).($x['until'] ? ' ('.__('reg.before', ['when' => $x['until']->format('d/m H:i')]).')' : ''), 'hot' => (bool) $x['until']];
                }
            }
        }
        if (! $c->happened_on || ($c->cause === 'road' && ! $c->road_role)) {
            $out[] = ['t' => __('reg.td_fill'), 'hot' => false];
        }

        return $out;
    }

    // ------------------------------------------------------------------ the certificates

    /** What is already known, put on the form. */
    public static function start(InjuryCase $c, string $type, $user, ?ClinicDocument $again = null): array
    {
        if ($again) {
            return $again->fields;
        }
        $mine = ClinicDocument::where('business_id', $c->business_id)->where('issued_by', $user->id)->whereIn('type', self::PAPERS)->orderByDesc('id')->first();
        $mine = $mine ? $mine->fields : [];
        $out = ['examined_at' => now()->format('Y-m-d H:i'), 'doctor_title' => $mine['doctor_title'] ?? null, 'doctor_no' => $mine['doctor_no'] ?? null, 'asked_by' => $c->requisition_on ? 'police' : 'patient',
            'requisition' => $c->requisition_on ? trim(implode(', ', array_filter([$c->police_unit, $c->requisition_no, $c->requisition_on->format('d/m/Y')]))) : null, 'reserve' => true, ];
        if ($type === 'healing_certificate') {
            $first = $c->papers->whereNull('voided_at')->firstWhere('type', 'injury_certificate');

            return $out + ['first_no' => optional($first)->number, 'first_on' => optional(optional($first)->issued_at)->toDateString(), 'itt_total' => $first ? ($first->fields['itt_days'] ?? null) : null, 'healed_on' => today()->toDateString()];
        }
        $stay = $c->admission;
        $from = $stay ? Carbon::parse($stay->admission_date)->format('d/m/Y') : null;

        // PosInnova: the coma score on arrival (App\Utils\ComaScore), written for the doctor to keep or change
        $first = $c->visit_id && ComaScore::ready() ? \App\ComaScore::where('business_id', $c->business_id)->where('visit_id', $c->visit_id)->orderBy('observed_at')->orderBy('id')->first() : null;
        if ($first && ($line = ComaScore::line($first))) {
            $out['general'] = __('coma.on_arrival', ['time' => $first->observed_at->format('d/m/Y H:i'), 'line' => $line]);
        }

        return $out + ['said' => $c->how, 'care' => ! $stay ? null : ($stay->discharge_date ? __('reg.in_bed_from_to', ['from' => $from, 'to' => Carbon::parse($stay->discharge_date)->format('d/m/Y')]) : __('reg.in_bed_since', ['from' => $from]))];
    }

    /** Days in a bed so far, for this accident. */
    public static function bedDays(InjuryCase $c): int
    {
        $a = $c->admission;

        return $a ? max(1, (int) Carbon::parse($a->admission_date)->startOfDay()->diffInDays($a->discharge_date ? Carbon::parse($a->discharge_date)->startOfDay() : today())) : 0;
    }

    public static function fee($business_id): float
    {
        return (float) ClinicSettings::get($business_id, 'certificate_fee');
    }

    public static function write(InjuryCase $c, string $type, array $in, $user): ClinicDocument
    {
        self::live($c);
        $err = $ask = [];
        $at = ClinicalChecks::when(str_replace('T', ' ', trim((string) ($in['examined_at'] ?? ''))) ?: null) ?: null;
        if (! $at) {
            $err['examined_at'] = __('reg.e_exam');
        } elseif ($at->gt(now()->addMinutes(5))) {
            $err['examined_at'] = __('reg.e_future');
        } elseif ($c->happened_on && $at->lt($c->happened_on)) {
            $err['examined_at'] = __('reg.e_exam_before');
        }
        $by = R::one($in, 'asked_by', self::ASKED);
        if (! $by) {
            $err['asked_by'] = __('theatre.e_answer');
        }
        $req = R::text($in, 'requisition', 190);
        if (in_array($by, ['police', 'court'], true) && ! $req) {
            $err['requisition'] = __('reg.e_requisition');
        }
        $d = ['examined_at' => optional($at)->format('Y-m-d H:i'), 'asked_by' => $by, 'requisition' => in_array($by, ['police', 'court', 'insurer'], true) ? $req : null, 'shown_id' => R::text($in, 'shown_id', 80), 'doctor_title' => R::text($in, 'doctor_title', 120), 'doctor_no' => R::text($in, 'doctor_no', 40),
            'cause' => $c->cause, 'happened_on' => optional($c->happened_on)->toDateString(), 'happened_time' => $c->happened_time, 'happened_where' => $c->happened_where, ];
        $type === 'injury_certificate' ? self::readFirst($c, $in, $d, $err, $ask, $at) : self::readHealed($c, $in, $d, $err, $ask);
        if ($err) {
            throw Stop::items($err);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return DB::transaction(function () use ($c, $type, $d, $in, $user, $by) {
            $doc = ClinicDocument::create(['business_id' => $c->business_id, 'type' => $type, 'number' => ClinicDocuments::nextNumber($c->business_id, $type), 'contact_id' => $c->contact_id, 'visit_id' => $c->visit_id, 'admission_id' => $c->admission_id,
                'case_id' => $c->id, 'data' => json_encode($d, JSON_UNESCAPED_UNICODE), 'issued_by' => $user->id, 'issued_at' => now(), ]);
            $fee = self::fee($c->business_id);
            if ($fee > 0 && empty($in['free']) && ! in_array($by, ['police', 'court'], true)) {
                self::bill($c->business_id, $c->contact_id, $fee, 'certificate', __('hdocs.t_'.$type).' · '.$doc->number, $c->visit_id, $user->id);
            }

            return $doc;
        });
    }

    /** A price on the patient's bill (a certificate, a vaccine that is not free). */
    public static function bill($business_id, $contact_id, float $fee, string $type, string $what, $visit_id, $user_id)
    {
        $stay = WardCare::activeAdmission($business_id, $contact_id);
        $loc = $stay ? (new AdmissionBill())->locationFor($stay) : \App\BusinessLocation::where('business_id', $business_id)->orderBy('id')->value('id');

        return $loc ? (new HospitalBillingUtil())->chargePatientFee(['business_id' => $business_id, 'contact_id' => $contact_id, 'amount' => $fee, 'charge_type' => $type, 'description' => $what, 'location_id' => $loc,
            'visit_id' => optional($stay)->visit_id ?: $visit_id, 'admission_id' => optional($stay)->id, 'created_by' => $user_id, 'reference_type' => $type, ]) : null;
    }

    protected static function readFirst(InjuryCase $c, array $in, array &$d, array &$err, array &$ask, ?Carbon $at): void
    {
        $d['said'] = R::text($in, 'said', 3000);
        if (! $d['said']) {
            $err['said'] = __('reg.e_said');
        }
        $d['complaints'] = R::text($in, 'complaints', 2000);
        $d['general'] = R::text($in, 'general', 1000);
        $rows = [];
        foreach (array_slice((array) ($in['inj'] ?? []), 0, 40) as $r) {
            $r = (array) $r;
            $x = ['part' => R::one($r, 'part', self::PARTS), 'side' => R::one($r, 'side', self::SIDES), 'kind' => R::one($r, 'kind', self::KINDS), 'size' => R::text($r, 'size', 40), 'note' => R::text($r, 'note', 250)];
            if (! array_filter($x)) {
                continue;
            }
            if (! $x['part'] || ! $x['kind']) {
                $err['inj'] = __('reg.e_injury_row');
            }
            $rows[] = $x;
        }
        $d['injuries'] = $rows;
        $d['no_injury'] = ! empty($in['no_injury']);
        if ($rows && $d['no_injury']) {
            $err['inj'] = __('reg.e_injury_both');
        } elseif (! $rows && ! $d['no_injury']) {
            $err['inj'] = __('reg.e_injuries');
        }
        $d['tests'] = R::text($in, 'tests', 2000);
        $d['care'] = R::text($in, 'care', 2000);
        $d['cannot'] = R::text($in, 'cannot', 1000);
        $d['itt'] = $kind = R::one($in, 'itt', ['days', 'none', 'later']);
        $d['itt_days'] = $d['itt_again'] = null;
        if (! $kind) {
            $err['itt'] = __('reg.e_itt');
        } elseif ($kind === 'days') {
            $d['itt_days'] = R::amount($in, 'itt_days', 1, 730, $err);
            if ($d['itt_days'] === null && empty($err['itt_days'])) {
                $err['itt_days'] = __('reg.e_itt_days');
            }
        } elseif ($kind === 'later') {
            $d['itt_again'] = optional(R::coming($in, 'itt_again', $err))->toDateString();
        }
        $d['reserve'] = ! empty($in['reserve']);
        if ($err) {
            return;
        }
        $bed = self::bedDays($c);
        if ($kind === 'days' && $bed && $d['itt_days'] < $bed) {
            $ask[] = __('reg.q_itt_bed', ['days' => $d['itt_days'], 'bed' => $bed]);
        }
        if ($kind === 'none' && $bed) {
            $ask[] = __('reg.q_itt_none_bed', ['bed' => $bed]);
        }
        if ($kind === 'days' && $d['itt_days'] < 4 && in_array('fracture', array_column($rows, 'kind'), true)) {
            $ask[] = __('reg.q_itt_fracture', ['days' => $d['itt_days']]);
        }
        if (! $c->happened_on) {
            $ask[] = __('reg.q_no_day');
        } elseif ($at && ($late = (int) $c->happened_on->diffInDays($at)) > 30) {
            $ask[] = __('reg.q_late_exam', ['days' => $late]);
        }
        $same = $c->papers->whereNull('voided_at')->where('type', 'injury_certificate')->first();
        if ($same) {
            $ask[] = __('reg.q_second', ['no' => $same->number, 'date' => $same->issued_at->format('d/m/Y')]);
        }
    }

    protected static function readHealed(InjuryCase $c, array $in, array &$d, array &$err, array &$ask): void
    {
        $d['first_no'] = R::text($in, 'first_no', 60);
        $d['first_on'] = optional(R::past($in, 'first_on', $err))->toDateString();
        $d['state'] = R::text($in, 'state', 3000);
        if (! $d['state']) {
            $err['state'] = __('reg.e_state');
        }
        $d['healed'] = R::one($in, 'healed', ['clean', 'marks', 'not_yet']);
        if (! $d['healed']) {
            $err['healed'] = __('theatre.e_answer');
        }
        $h = $d['healed'] === 'not_yet' ? null : R::past($in, 'healed_on', $err, true, $c->happened_on);
        $d['healed_on'] = optional($h)->toDateString();
        $d['marks'] = $d['healed'] === 'marks' ? R::text($in, 'marks', 2000) : null;
        if ($d['healed'] === 'marks' && ! $d['marks']) {
            $err['marks'] = __('reg.e_marks');
        }
        $d['loss'] = $d['healed'] === 'marks' ? R::amount($in, 'loss', 0, 100, $err) : null;
        $d['itt_total'] = R::amount($in, 'itt_total', 0, 730, $err);
        if (! $err && $d['itt_total'] !== null && $h && $c->happened_on && $d['itt_total'] > ($since = (int) $c->happened_on->diffInDays($h)) + 1) {
            $ask[] = __('reg.q_itt_long', ['days' => $d['itt_total'], 'since' => $since]);
        }
    }

    /** "Forearm (left): wound, 4 cm. Clean edges" */
    public static function injuryWords(array $x): string
    {
        $size = trim((string) ($x['size'] ?? ''));

        return __('reg.pt_'.($x['part'] ?? 'other')).(! empty($x['side']) ? ' ('.mb_strtolower(__('reg.side_'.$x['side'])).')' : '').': '.mb_strtolower(__('reg.in_'.($x['kind'] ?? 'other'))).($size !== '' ? ', '.$size.(preg_match('/^[\d.,x× ]+$/u', $size) ? ' cm' : '') : '').(! empty($x['note']) ? '. '.$x['note'] : '');
    }

    /** The paper was given to somebody: who, with which card. */
    public static function hand(ClinicDocument $doc, array $in, $user_id): void
    {
        if ($doc->voided_at) {
            throw new Stop(__('reg.e_doc_void'));
        }
        $err = [];
        $as = R::one($in, 'handed_as', self::HANDED);
        if (! $as) {
            $err['handed_as'] = __('theatre.e_answer');
        }
        $to = R::text($in, 'handed_to', 150);
        if (! $to) {
            $err['handed_to'] = __('reg.e_name');
        }
        if ($err) {
            throw Stop::items($err);
        }
        $why = R::text($in, 'why', 180);
        $asked = in_array($doc->fields['asked_by'] ?? null, ['police', 'court'], true);
        if (! in_array($as, ['patient', 'guardian'], true) && ! ($asked && in_array($as, ['police', 'court'], true)) && mb_strlen((string) $why) < 4) {
            throw Stop::ask([__('reg.q_hand_other')], true);
        }
        $doc->update(['handed_at' => now(), 'handed_as' => $as, 'handed_to' => $to, 'handed_id' => R::text($in, 'handed_id', 60), 'handed_why' => $why, 'handed_by' => $user_id]);
    }

    // ------------------------------------------------------------------ the register

    public static function page($business_id, array $f)
    {
        return InjuryCase::forBusiness($business_id)->with(['patient.patientDetails', 'papers'])
            ->when($f['cause'] ?? null, fn ($q, $x) => $q->where('cause', $x))
            ->when(($f['show'] ?? '') === 'todo', fn ($q) => $q->whereIn('id', self::paperWaiting($business_id)->pluck('id')))
            ->when(($f['show'] ?? '') === 'no_paper', fn ($q) => $q->valid()->whereDoesntHave('papers', fn ($x) => $x->whereNull('voided_at')))
            ->when(trim((string) ($f['q'] ?? '')), fn ($q, $x) => $q->where(fn ($w) => $w->where('number', 'like', "%$x%")->orWhereHas('patient', fn ($c) => $c->where('name', 'like', "%$x%"))->orWhereHas('papers', fn ($p) => $p->where('number', 'like', "%$x%"))))
            ->when($f['from'] ?? null, fn ($q, $x) => $q->where('created_at', '>=', $x))->when($f['to'] ?? null, fn ($q, $x) => $q->where('created_at', '<=', $x))
            ->orderByDesc('id');
    }

    /** The numbers of a period, without names. */
    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        $in = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $l = InjuryCase::forBusiness($business_id)->valid()->whereBetween('created_at', $in)->with(['patient.patientDetails'])->get();
        $by = [];
        foreach ($l as $c) {
            $age = R::age($c->patient, $c->created_at);
            $x = ['all', R::sex($c->patient) ?: 'U', $age === null ? 'no_age' : ($age < 5 ? 'u5' : ($age < 15 ? 'a5' : 'a15'))];
            if ($c->admission_id) {
                $x[] = 'bed';
            }
            if (R::dead($c->patient) && Carbon::parse($c->patient->patientDetails->deceased_at)->between($c->created_at->copy()->subDay(), $c->created_at->copy()->addDays(30))) {
                $x[] = 'dead';
            }
            foreach ($x as $k) {
                $by[$c->cause][$k] = ($by[$c->cause][$k] ?? 0) + 1;
            }
        }
        $road = $l->where('cause', 'road');
        $papers = ClinicDocument::where('business_id', $business_id)->whereIn('type', self::PAPERS)->whereNull('voided_at')->whereBetween('issued_at', $in)->get();
        $itt = $papers->where('type', 'injury_certificate')->map(fn ($d) => $d->fields)->filter(fn ($d) => ($d['itt'] ?? '') === 'days')->pluck('itt_days');

        return ['from' => $from, 'to' => $to, 'all' => $l->count(), 'by' => array_filter(array_replace(array_fill_keys(self::CAUSES, null), $by)), 'road' => $road->countBy(fn ($c) => $c->road_role ?: 'unknown')->sortDesc(),
            'protected' => $road->whereIn('protected', ['yes', 'no'])->countBy('protected'), 'police' => $l->where('police', 'yes')->count(), 'papers' => $papers->countBy('type'), 'asked' => $papers->countBy(fn ($d) => $d->fields['asked_by'] ?? 'other'),
            'itt' => ['short' => $itt->filter(fn ($n) => $n <= 8)->count(), 'mid' => $itt->filter(fn ($n) => $n > 8 && $n <= 30)->count(), 'long' => $itt->filter(fn ($n) => $n > 30)->count()],
            'not_handed' => $papers->whereNull('handed_at')->count(), 'late_prev' => $l->where('cause', 'sexual')->filter(fn ($c) => self::happenedAt($c) && self::happenedAt($c)->diffInHours($c->created_at) > 72)->count(), ];
    }
}
