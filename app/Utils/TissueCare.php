<?php

namespace App\Utils;

use App\ClinicOutsideTest;
use App\ClinicPartnerFacility;
use App\LabRequest;
use App\LabRequestLine;
use App\LabTest;
use App\TheatreBooking;
use App\TissueSample;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova theatre: the pieces taken in an operation.
 *
 *  - Written at the operation: what it is, how many pots, what it is kept in, what to look for. To the laboratory,
 *    given to the family, or destroyed here. A label for each pot.
 *  - Sent: to our own laboratory (an ordinary lab request, billed as always) or to another one (an ordinary test
 *    "done elsewhere", App\Utils\OutsideTests, with its slip): who carries it, when the result is expected.
 *  - Followed: not sent, late, arrived, read by the surgeon (what it says, what next), the patient told. It leaves the
 *    list only then, or when somebody says why it stops (lost, spoiled, refused, a mistake).
 *
 * Results are never typed here: they are those of the lab request or of the test done elsewhere, with their
 * corrections. A result corrected after it was read has to be read, and told, again.
 */
class TissueCare
{
    const PLANS = ['lab', 'family', 'destroy'];

    const EXAMS = ['histo', 'cyto', 'culture', 'other'];

    const KEPT = ['formalin', 'saline', 'dry', 'other'];

    const FINDINGS = ['benign', 'cancer', 'infection', 'unclear'];

    const CLOSE = ['mistake', 'lost', 'spoiled', 'refused'];

    /** The states of a piece still to follow, in the order of the page. */
    const STATES = ['to_read', 'to_tell', 'to_send', 'to_give', 'waiting'];

    const WITH = ['patient.patientDetails', 'booking', 'doctor', 'writer', 'sender', 'reader', 'teller', 'closer', 'outside.partner', 'outside.attachments', 'labRequest.lines', 'labRequest.attachments'];

    const TEST_LIKE = '/histo|biops|cyto|patho|anapath|cultur|frottis|smear/iu';

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('tissue_samples') && TheatreSafety::available();
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'theatre');
    }

    // ------------------------------------------------------------------ who may

    /** Writes a piece, sends it, hands it over: the theatre, the nurses, the laboratory. */
    public static function mayWrite($u = null): bool
    {
        $u = $u ?: auth()->user();

        return TheatreSafety::mayPrepare($u) || $u->can('lab_result.enter');
    }

    /** Reads the result for the patient and tells them: a doctor. */
    public static function mayRead($u = null): bool
    {
        return ($u ?: auth()->user())->can('consultation.create');
    }

    public static function maySee($u = null): bool
    {
        $u = $u ?: auth()->user();

        return self::mayWrite($u) || self::mayRead($u) || $u->can('theatre.view');
    }

    /** What the result says: the doctors, and those who record results. */
    public static function mayKnow($u = null): bool
    {
        $u = $u ?: auth()->user();

        return self::mayRead($u) || $u->can('lab_result.enter') || $u->can('lab_result.view');
    }

    // ------------------------------------------------------------------ where a piece stands

    private static function clean($v, $max): ?string
    {
        $v = trim(preg_replace('/\s+/u', ' ', (string) $v));

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    /** It left for a laboratory, and that request still stands (one cancelled at the laboratory: to send again). */
    public static function isSent(TissueSample $s): bool
    {
        if (! $s->sent_at) {
            return false;
        }

        return $s->outside_test_id ? ($s->outside && $s->outside->status !== 'cancelled') : (bool) $s->labRequest;
    }

    /** When the result (or its last correction) came; null while it is awaited. */
    public static function arrivedAt(TissueSample $s): ?Carbon
    {
        if (! self::isSent($s)) {
            return null;
        }
        if ($o = $s->outside) {
            return $o->status === 'received' ? collect([$o->received_at, $o->amended_at])->filter()->max() : null;
        }
        $r = $s->labRequest;
        if (! in_array($r->status, ['resulted', 'validated'], true)) {
            return null;
        }
        $fix = Schema::hasTable('lab_result_amendments') ? DB::table('lab_result_amendments')->where('lab_request_id', $r->id)->max('created_at') : null;

        return collect([$r->resulted_at ?: $r->updated_at, $fix ? Carbon::parse($fix) : null])->filter()->max();
    }

    public static function state(TissueSample $s): string
    {
        if ($s->closed_at) {
            return 'closed';
        }
        if ($s->plan !== 'lab') {
            return $s->plan === 'family' && ! $s->given_at ? 'to_give' : 'done';
        }
        if (! self::isSent($s)) {
            return 'to_send';
        }
        $at = self::arrivedAt($s);
        if (! $at) {
            return 'waiting';
        }
        if (! $s->read_at || $s->read_at->lt($at)) {
            return 'to_read';
        }

        return ! $s->told_at || $s->told_at->lt($at) ? 'to_tell' : 'done';
    }

    public static function late(TissueSample $s): bool
    {
        return $s->expected_on && $s->expected_on->lt(today()) && self::state($s) === 'waiting';
    }

    /** The words of the result, as the laboratory gave them: [test => text]. */
    public static function result(TissueSample $s): array
    {
        if (! self::arrivedAt($s)) {
            return [];
        }
        if ($o = $s->outside) {
            return [$o->name => trim(($o->result_flag ? __('tissue.flag_'.$o->result_flag).' ' : '').$o->result_text) ?: __('tissue.on_paper')];
        }

        return $s->labRequest->lines->mapWithKeys(fn ($l) => [$l->test_name => trim($l->result_value.' '.$l->unit.($l->result_notes ? "\n".$l->result_notes : ''))])->all();
    }

    /** The page of the request at the laboratory: where the result is written, corrected and read in full. */
    public static function resultUrl(TissueSample $s): ?string
    {
        if (! self::isSent($s)) {
            return null;
        }
        $u = auth()->user();
        if ($s->outside_test_id) {
            return OutsideTests::canView() ? url('clinic/outside-tests/'.$s->outside_test_id) : null;
        }

        return $u && ($u->can('lab_request.view') || $u->can('lab_result.view')) ? url('lab-requests/'.$s->lab_request_id) : null;
    }

    /** One line: where it stands. What the result says is only for those who may know it. */
    public static function line(TissueSample $s): string
    {
        $d = fn ($t) => $t->format('d/m/Y');
        switch ($st = self::state($s)) {
            case 'closed':
                return __('tissue.c_'.$s->close_reason).($s->close_note ? ': '.$s->close_note : '');
            case 'to_give':
            case 'to_send':
                return __('tissue.s_'.$st);
            case 'waiting':
                return __('tissue.l_sent', ['where' => self::sentTo($s), 'date' => $d($s->sent_at)]).($s->expected_on ? ' · '.__('tissue.expected', ['date' => $d($s->expected_on)]) : '');
        }
        if ($s->plan !== 'lab') {
            return $s->plan === 'family' ? __('tissue.l_given', ['name' => $s->given_to, 'date' => $d($s->given_at)]) : __('tissue.p_destroy');
        }
        if ($st === 'to_read') {
            return __('tissue.s_to_read');
        }

        return implode(' · ', array_filter([$s->finding && self::mayKnow() ? __('tissue.f_'.$s->finding) : null, $st === 'done' ? __('tissue.l_told', ['who' => $s->told_who === 'family' ? $s->told_name : __('tissue.the_patient'), 'date' => $d($s->told_at)]) : __('tissue.s_to_tell')]));
    }

    /** On a paper the family may hold: what the result says only once the patient was told. */
    public static function paperLine(TissueSample $s): string
    {
        return in_array(self::state($s), ['to_read', 'to_tell'], true) ? __('tissue.l_sent', ['where' => self::sentTo($s), 'date' => $s->sent_at->format('d/m/Y')]) : self::line($s);
    }

    /** Where it was sent. */
    public static function sentTo(TissueSample $s): string
    {
        return $s->outside_test_id ? (optional($s->outside)->sentTo() ?: __('tissue.elsewhere')) : __('tissue.our_lab');
    }

    /**
     * The patient's own pages: what a piece shows is told by the doctor first, face to face. Until that is written (and
     * again after a correction), the result of such a request, and its papers, are not shown there.
     */
    public static function withheld($request): bool
    {
        if (! $request instanceof LabRequest || ! self::ready()) {
            return false;
        }

        return TissueSample::forBusiness($request->business_id)->where('lab_request_id', $request->id)->with(['outside', 'labRequest.lines'])->get()->contains(fn ($s) => self::state($s) !== 'done');
    }

    // ------------------------------------------------------------------ written at the operation

    public static function of(TheatreBooking $b)
    {
        return self::ready() ? TissueSample::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->with(self::WITH)->orderBy('id')->get() : collect();
    }

    /** Pieces can be written from the cut on. */
    public static function takes(TheatreBooking $b): bool
    {
        return in_array($b->status, ['in_progress', 'completed'], true);
    }

    /** The checklist said "pieces taken", and none is written. */
    public static function missing(TheatreBooking $b): bool
    {
        $c = $b->checks->firstWhere('step', 'sign_out');

        return self::takes($b) && $c && ($c->answers['specimen'] ?? null) === 'yes' && ! TissueSample::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->exists();
    }

    /** What was written, checked: [what is wrong, what is kept]. */
    private static function readPiece(array $in): array
    {
        $err = [];
        $d = ['piece' => self::clean($in['piece'] ?? '', 150), 'plan' => $in['plan'] ?? '', 'exam' => null, 'kept_in' => null, 'looking' => null, 'worry' => 0];
        if (mb_strlen((string) $d['piece']) < 2) {
            $err['piece'] = __('tissue.e_piece');
        }
        $pots = trim((string) ($in['pots'] ?? '1'));
        if (! ctype_digit($pots) || (int) $pots < 1 || (int) $pots > 20) {
            $err['pots'] = __('tissue.e_pots');
        }
        $d['pots'] = (int) $pots;
        if (! in_array($d['plan'], self::PLANS, true)) {
            $err['plan'] = __('tissue.e_plan');
        }
        if ($d['plan'] === 'lab') {
            $d['exam'] = $in['exam'] ?? '';
            $d['kept_in'] = $in['kept_in'] ?? '';
            $d['looking'] = self::clean($in['looking'] ?? '', 500);
            $d['worry'] = empty($in['worry']) ? 0 : 1;
            if (! in_array($d['exam'], self::EXAMS, true)) {
                $err['exam'] = __('tissue.e_exam');
            }
            if (! in_array($d['kept_in'], self::KEPT, true)) {
                $err['kept_in'] = __('tissue.e_kept');
            }
            if ($d['exam'] === 'other' && ! $d['looking']) {
                $err['looking'] = __('tissue.e_looking');
            }
        }

        return [$err, $d];
    }

    /** A pot in which the examination cannot be done. */
    private static function wrongPot(array $d): ?string
    {
        if ($d['exam'] === 'culture' && $d['kept_in'] === 'formalin') {
            return __('tissue.q_culture');
        }

        return $d['exam'] === 'histo' && in_array($d['kept_in'], ['dry', 'saline'], true) ? __('tissue.q_histo') : null;
    }

    public static function write(TheatreBooking $b, array $in, $user, $sure = false): TissueSample
    {
        if (! self::takes($b)) {
            throw new TheatreException(__('tissue.e_not_begun'));
        }
        [$err, $d] = self::readPiece($in);
        if ($err) {
            throw TheatreException::items($err);
        }
        $ask = array_filter([self::wrongPot($d),
            TissueSample::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->whereNull('closed_at')->where('piece', $d['piece'])->exists() ? __('tissue.q_twice', ['piece' => $d['piece']]) : null]);
        if ($ask && ! $sure) {
            throw TheatreException::ask($ask);
        }
        $given = $d['plan'] === 'family' ? self::clean($in['given_to'] ?? '', 150) : null;
        $doctor = $b->surgeon_id ?: (self::mayRead($user) ? $user->id : null);

        return DB::transaction(function () use ($b, $d, $user, $given, $doctor) {
            $util = new Util();

            return TissueSample::create($d + ['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'theatre_booking_id' => $b->id, 'doctor_id' => $doctor,
                'ref_no' => $util->generateReferenceNumber('tissue_sample', $util->setAndGetReferenceCount('tissue_sample', $b->business_id), $b->business_id, 'PC-'),
                'taken_at' => $b->ended_at && $b->ended_at->isPast() ? $b->ended_at : now(), 'written_by' => $user->id,
                'given_to' => $given, 'given_at' => $given ? now() : null, 'given_by' => $given ? $user->id : null]);
        });
    }

    /** Corrected, while it has not left. */
    public static function fix(TissueSample $s, array $in, $sure = false): void
    {
        if ($s->closed_at || $s->given_at || self::isSent($s)) {
            throw new TheatreException(__('tissue.e_gone'));
        }
        [$err, $d] = self::readPiece($in);
        if ($err) {
            throw TheatreException::items($err);
        }
        if (! $sure && ($q = self::wrongPot($d))) {
            throw TheatreException::ask([$q]);
        }
        $s->update($d);
    }

    // ------------------------------------------------------------------ sent

    /** The tests of our own laboratory that look at such a piece. */
    public static function ourTests($business_id)
    {
        return LabTest::forBusiness($business_id)->active()->orderBy('name')->get()->filter(fn ($t) => preg_match(self::TEST_LIKE, $t->name.' '.$t->code) || $t->category === 'pathology')->values();
    }

    /** What the laboratory reads on the request. */
    private static function words(TissueSample $s, TheatreBooking $b): string
    {
        return mb_substr(collect([
            $s->looking, $s->worry ? __('tissue.worry') : null,
            __('tissue.r_op', ['op' => $b->done_name ?: $b->procedure_name, 'date' => $s->taken_at->format('d/m/Y')]), $b->diagnosis ? __('theatre.diagnosis').': '.$b->diagnosis : null,
            __('tissue.r_pot', ['ref' => $s->ref_no, 'n' => $s->pots, 'kept' => __('tissue.k_'.$s->kept_in)]),
        ])->filter()->implode("\n"), 0, OutsideTests::NOTE_MAX);
    }

    /**
     * Pieces of one operation sent together: to our laboratory (a lab request for each), or elsewhere (one slip for all).
     *
     * @return \Illuminate\Support\Collection of the pieces sent
     */
    public static function send(TheatreBooking $b, array $in, $user)
    {
        $ids = array_map('intval', (array) ($in['pieces'] ?? []));
        $place = $in['place'] ?? '';
        $err = [];
        if (! $ids) {
            $err['pieces'] = __('tissue.e_pieces');
        }
        if (! in_array($place, ['here', 'away'], true)) {
            $err['place'] = __('tissue.e_place');
        }
        $tests = collect();
        $partner = $facility = $carrier = $phone = null;
        $fee = 0.0;
        $sent = $expected = null;
        if ($place === 'here') {
            $want = array_map('intval', (array) ($in['lab_test_ids'] ?? []));
            $tests = self::ourTests($b->business_id)->whereIn('id', $want)->values();
            if ($tests->isEmpty() || $tests->count() !== count(array_unique($want))) {
                $err['lab_test_ids'] = __('tissue.e_tests');
            }
            $sent = now();
            $expected = today()->addDays(max(1, (int) ceil(((int) $tests->max('turnaround_hours') ?: 24 * self::days($b->business_id)) / 24)));
        } elseif ($place === 'away') {
            if ($pid = (int) ($in['partner_id'] ?? 0)) {
                $partner = ClinicPartnerFacility::forBusiness($b->business_id)->where('is_active', 1)->find($pid);
                if (! $partner || ! $partner->does('lab')) {
                    $err['facility'] = __('outside.err_partner');
                }
            } else {
                $facility = self::clean($in['facility'] ?? '', 150);
                if (mb_strlen((string) $facility) < 2) {
                    $err['facility'] = __('tissue.e_facility');
                }
            }
            $carrier = self::clean($in['carrier'] ?? '', 120);
            if (mb_strlen((string) $carrier) < 2) {
                $err['carrier'] = __('tissue.e_carrier');
            }
            $phone = self::clean($in['carrier_phone'] ?? '', 30);
            if ($phone && ! preg_match('/^\+?[\d ().-]{6,}$/', $phone)) {
                $err['carrier_phone'] = __('tissue.e_phone');
            }
            $day = self::day($in['sent_on'] ?? '') ?: (trim((string) ($in['sent_on'] ?? '')) === '' ? today() : null);
            if (! $day || $day->gt(today()) || $day->lt(today()->subDays(60))) {
                $err['sent_on'] = __('tissue.e_sent_on');
            } else {
                $sent = $day->isToday() ? now() : $day->copy()->setTime(12, 0);
            }
            $raw = trim((string) ($in['expected_on'] ?? ''));
            $expected = $raw === '' ? ($day ? $day->copy()->addDays(self::days($b->business_id)) : null) : self::day($raw);
            if (! $expected || ($day && $expected->lt($day)) || $expected->gt(today()->addYear())) {
                $err['expected_on'] = __('tissue.e_expected');
            }
            $fee = trim((string) ($in['fee'] ?? '')) === '' ? 0.0 : (float) (new Util())->num_uf($in['fee']);
            if ($fee < 0 || $fee > 10000000) {
                $err['fee'] = __('oppre.e_fee');
            }
        }
        if ($err) {
            throw TheatreException::items($err);
        }

        return DB::transaction(function () use ($b, $ids, $place, $tests, $partner, $facility, $carrier, $phone, $fee, $sent, $expected, $user) {
            // (locked: two people pressing "send" make one request and one bill)
            $list = TissueSample::forBusiness($b->business_id)->where('theatre_booking_id', $b->id)->whereIn('id', $ids)->lockForUpdate()->orderBy('id')->get();
            if ($list->count() !== count(array_unique($ids)) || $list->contains(fn ($s) => self::state($s) !== 'to_send')) {
                throw new TheatreException(__('tissue.e_gone'));
            }
            if ($sent->toDateString() < $list->max('taken_at')->toDateString()) {
                throw TheatreException::items(['sent_on' => __('tissue.e_sent_on')]);
            }
            $sent = $sent->max($list->max('taken_at'));
            $stay = WardCare::activeAdmission($b->business_id, $b->contact_id);
            $visit_id = $b->visit_id ?: optional($stay)->visit_id;
            $keep = ['sent_at' => $sent, 'sent_by' => $user->id, 'carrier' => $carrier, 'carrier_phone' => $phone, 'expected_on' => $expected->toDateString(), 'lab_request_id' => null, 'outside_test_id' => null,
                'finding' => null, 'next_words' => null, 'read_at' => null, 'read_by' => null, 'told_at' => null, 'told_by' => null, 'told_who' => null, 'told_name' => null];
            $util = new Util();
            $bill = new HospitalBillingUtil();
            if ($place === 'here') {
                foreach ($list as $s) {
                    $r = LabRequest::create(['business_id' => $b->business_id, 'visit_id' => $visit_id, 'contact_id' => $b->contact_id, 'requested_by' => $s->doctor_id ?: $user->id,
                        'ref_no' => $util->generateReferenceNumber('lab_request', $util->setAndGetReferenceCount('lab_request', $b->business_id), $b->business_id, 'LAB-'),
                        'status' => 'sample_collected', 'clinical_notes' => $s->piece."\n".self::words($s, $b), 'requested_at' => now()]);
                    foreach ($tests as $t) {
                        LabRequestLine::create(['lab_request_id' => $r->id, 'lab_test_id' => $t->id, 'test_name' => mb_substr($t->name.': '.$s->piece, 0, 191), 'normal_range' => $t->normal_range, 'unit' => $t->unit, 'fee' => $t->fee]);
                    }
                    $bill->chargeLabRequest($r->load('lines'), $user->id);
                    $s->update(['lab_request_id' => $r->id] + $keep);
                }

                return $list;
            }
            $slip = $util->generateReferenceNumber('outside_slip', $util->setAndGetReferenceCount('outside_slip', $b->business_id), $b->business_id, 'OUT-');
            $tx = null;
            if ($fee > 0) {
                $loc = $stay ? (new AdmissionBill())->locationFor($stay) : \App\BusinessLocation::where('business_id', $b->business_id)->value('id');
                $tx = $bill->chargePatientFee(['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'amount' => $fee, 'charge_type' => 'other', 'description' => __('tissue.fee_line', ['slip' => $slip]),
                    'location_id' => $loc, 'visit_id' => $visit_id, 'admission_id' => optional($stay)->id, 'created_by' => $user->id, 'reference_type' => 'outside_slip']);
            }
            foreach ($list as $i => $s) {
                $o = ClinicOutsideTest::create(['business_id' => $b->business_id, 'contact_id' => $b->contact_id, 'visit_id' => $visit_id, 'slip_no' => $slip, 'kind' => 'lab',
                    'name' => mb_substr(__('tissue.x_'.$s->exam).': '.$s->piece, 0, OutsideTests::NAME_MAX), 'clinical_notes' => self::words($s, $b), 'partner_facility_id' => optional($partner)->id, 'facility_name' => $facility,
                    'requested_by' => $s->doctor_id ?: $user->id, 'requested_at' => $sent, 'fee' => $tx && $i === 0 ? $fee : 0, 'fee_transaction_id' => $i === 0 ? optional($tx)->id : null, 'status' => 'awaited']);
                $s->update(['outside_test_id' => $o->id] + $keep);
            }

            return $list;
        });
    }

    private static function day($raw): ?Carbon
    {
        $raw = trim((string) $raw);

        return preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw) ? OutsideTests::date($raw) : null;
    }

    /** How long a result usually takes (Theatre > Pieces taken). */
    public static function days($business_id): int
    {
        return max(1, (int) ClinicSettings::get($business_id, 'tissue_days'));
    }

    /** It did not leave after all (sent elsewhere only: what our laboratory received is settled there). */
    public static function unsend(TissueSample $s, $why, $user): void
    {
        if (self::state($s) !== 'waiting' || ! $s->outside_test_id) {
            throw new TheatreException(__($s->lab_request_id ? 'tissue.e_unsend_here' : 'tissue.e_gone'));
        }
        if (mb_strlen((string) self::clean($why, 250)) < OutsideTests::REASON_MIN) {
            throw TheatreException::items(['why' => __('tissue.e_why')]);
        }
        DB::transaction(function () use ($s, $why, $user) {
            if ($no = OutsideTests::cancel($s->outside, $why, $user->id)) {
                throw new TheatreException($no);
            }
            $s->update(['sent_at' => null, 'sent_by' => null, 'carrier' => null, 'carrier_phone' => null, 'expected_on' => null, 'outside_test_id' => null]);
        });
    }

    /** The result will come later: another day. */
    public static function expect(TissueSample $s, $day): void
    {
        $d = self::day($day);
        if (self::state($s) !== 'waiting') {
            throw new TheatreException(__('tissue.e_gone'));
        }
        if (! $d || $d->lt(today()) || $d->gt(today()->addYear())) {
            throw TheatreException::items(['expected_on' => __('tissue.e_expected')]);
        }
        $s->update(['expected_on' => $d->toDateString()]);
    }

    /** Handed to the family. */
    public static function give(TissueSample $s, $name, $user): void
    {
        if (self::state($s) !== 'to_give') {
            throw new TheatreException(__('tissue.e_gone'));
        }
        $name = self::clean($name, 150);
        if (mb_strlen((string) $name) < 2) {
            throw TheatreException::items(['given_to' => __('tissue.e_given')]);
        }
        $s->update(['given_to' => $name, 'given_at' => now(), 'given_by' => $user->id]);
    }

    // ------------------------------------------------------------------ the result, the patient

    public static function read(TissueSample $s, array $in, $user): void
    {
        if (! in_array(self::state($s), ['to_read', 'to_tell'], true)) {
            throw new TheatreException(__('tissue.e_no_result'));
        }
        $f = $in['finding'] ?? '';
        $next = self::clean($in['next_words'] ?? '', 500);
        $err = [];
        if (! in_array($f, self::FINDINGS, true)) {
            $err['finding'] = __('tissue.e_finding');
        } elseif ($f !== 'benign' && mb_strlen((string) $next) < 3) {
            $err['next_words'] = __('tissue.e_next');
        }
        $told = empty($in['told']) ? null : self::readTold($s, $in, $err);
        if ($err) {
            throw TheatreException::items($err);
        }
        $s->update(['finding' => $f, 'next_words' => $next, 'read_at' => now(), 'read_by' => $user->id, 'told_at' => null, 'told_by' => null, 'told_who' => null, 'told_name' => null]);
        if ($told) {
            $s->update($told + ['told_by' => $user->id]);
        }
    }

    private static function readTold(TissueSample $s, array $in, array &$err): ?array
    {
        $who = $in['told_who'] ?? '';
        $name = self::clean($in['told_name'] ?? '', 150);
        if (! in_array($who, ['patient', 'family'], true)) {
            $err['told_who'] = __('tissue.e_told_who');
        } elseif ($who === 'family' && mb_strlen((string) $name) < 2) {
            $err['told_name'] = __('tissue.e_told_name');
        }
        $raw = trim((string) ($in['told_on'] ?? ''));
        $day = $raw === '' ? today() : self::day($raw);
        $at = self::arrivedAt($s);
        if (! $day || $day->gt(today()) || ($at && $day->lt($at->copy()->startOfDay()))) {
            $err['told_on'] = __('tissue.e_told_on');
        }

        return $err ? null : ['told_who' => $who, 'told_name' => $who === 'family' ? $name : null, 'told_at' => $day->isToday() ? now() : $day->copy()->endOfDay()];
    }

    public static function tell(TissueSample $s, array $in, $user): void
    {
        if (self::state($s) !== 'to_tell') {
            throw new TheatreException(__('tissue.e_read_first'));
        }
        $err = [];
        $told = self::readTold($s, $in, $err);
        if ($err) {
            throw TheatreException::items($err);
        }
        $s->update($told + ['told_by' => $user->id]);
    }

    // ------------------------------------------------------------------ it stops here

    public static function close(TissueSample $s, $reason, $note, $user): void
    {
        $state = self::state($s);
        if (in_array($state, ['closed', 'to_read', 'to_tell'], true) || ($state === 'done' && $reason !== 'mistake') || ($s->plan === 'lab' && $state === 'done')) {
            throw new TheatreException(__('tissue.e_close'));
        }
        $note = self::clean($note, 250);
        $err = [];
        if (! in_array($reason, self::CLOSE, true)) {
            $err['close_reason'] = __('tissue.e_close_reason');
        } elseif ($reason === 'mistake' && self::isSent($s)) {
            $err['close_reason'] = __('tissue.e_mistake_sent');
        } elseif ($reason !== 'mistake' && mb_strlen((string) $note) < 3) {
            $err['close_note'] = __('tissue.e_close_note');
        }
        if ($err) {
            throw TheatreException::items($err);
        }
        DB::transaction(function () use ($s, $reason, $note, $user) {
            if ($s->outside_test_id && self::isSent($s) && ($no = OutsideTests::cancel($s->outside, __('tissue.c_'.$reason).': '.$note, $user->id))) {
                throw new TheatreException($no);
            }
            $s->update(['close_reason' => $reason, 'close_note' => $note, 'closed_at' => now(), 'closed_by' => $user->id]);
        });
    }

    /** Found again, or closed by error. */
    public static function reopen(TissueSample $s): void
    {
        if (! $s->closed_at) {
            throw new TheatreException(__('tissue.e_gone'));
        }
        $s->update(['close_reason' => null, 'close_note' => null, 'closed_at' => null, 'closed_by' => null]);
    }

    // ------------------------------------------------------------------ the page, the calls

    /** Every piece still to follow. */
    public static function live($business_id, $contact_id = null)
    {
        if (! self::ready()) {
            return collect();
        }
        $fixed = fn ($q) => $q->select(DB::raw(1))->from('clinic_outside_tests as o')->whereColumn('o.id', 'tissue_samples.outside_test_id')
            ->where(fn ($w) => $w->where('o.status', '!=', 'received')->orWhereColumn('o.received_at', '>', 'tissue_samples.told_at')->when(OutsideTests::amendmentsReady(), fn ($x) => $x->orWhereColumn('o.amended_at', '>', 'tissue_samples.told_at')));
        $corrected = fn ($q) => $q->select(DB::raw(1))->from('lab_result_amendments as m')->whereColumn('m.lab_request_id', 'tissue_samples.lab_request_id')->whereColumn('m.created_at', '>', 'tissue_samples.told_at');

        return TissueSample::forBusiness($business_id)->whereNull('closed_at')->when($contact_id, fn ($q) => $q->where('contact_id', $contact_id))
            ->where(fn ($q) => $q->where(fn ($w) => $w->where('plan', 'family')->whereNull('given_at'))
                ->orWhere(fn ($w) => $w->where('plan', 'lab')->where(fn ($x) => $x->whereNull('told_at')->orWhereExists($fixed)->when(Schema::hasTable('lab_result_amendments'), fn ($y) => $y->orWhereExists($corrected)))))
            ->with(self::WITH)->orderByDesc('worry')->orderBy('taken_at')->orderBy('id')->limit(500)->get()
            ->filter(fn ($s) => in_array(self::state($s), self::STATES, true))->values();
    }

    /** Finished operations of the last two weeks where the checklist says "pieces taken", and none is written. */
    public static function toWrite($business_id)
    {
        if (! self::ready()) {
            return collect();
        }

        return TheatreBooking::forBusiness($business_id)->where('status', 'completed')->where('ended_at', '>=', now()->subDays(14))
            ->whereHas('checks', fn ($c) => $c->where('step', 'sign_out')->where('answers', 'like', '%"specimen":"yes"%'))
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('tissue_samples as s')->whereColumn('s.theatre_booking_id', 'theatre_bookings.id'))
            ->with(['patient.patientDetails', 'surgeon', 'checks'])->orderBy('ended_at')->limit(50)->get();
    }

    /** How many wait for somebody: on the tab. */
    public static function count($business_id): int
    {
        return self::live($business_id)->filter(fn ($s) => self::state($s) !== 'waiting' || self::late($s))->count() + self::toWrite($business_id)->count();
    }

    /** The last three months in figures. */
    public static function figures($business_id): array
    {
        $all = TissueSample::forBusiness($business_id)->where('plan', 'lab')->where('taken_at', '>=', today()->subDays(90))->where(fn ($q) => $q->whereNull('close_reason')->orWhere('close_reason', '!=', 'mistake'))->with(['outside', 'labRequest.lines'])->get();
        $days = $all->map(fn ($s) => ($at = self::arrivedAt($s)) && ! $s->closed_at ? $s->sent_at->copy()->startOfDay()->diffInDays($at->copy()->startOfDay()) : null)->filter(fn ($d) => $d !== null)->sort()->values();

        return ['n' => $all->count(), 'back' => $days->count(), 'days' => $days->count() ? (int) $days[intdiv($days->count() - 1, 2)] : null, 'cancer' => $all->where('finding', 'cancer')->count(),
            'lost' => $all->whereIn('close_reason', ['lost', 'spoiled'])->count()];
    }

    /** The surgeon's list (shape of WardCare::forDoctor): results to read, patients to tell, pieces not sent, results late. */
    public static function forDoctor($business_id, $user_id, $seen = []): array
    {
        if (! self::on($business_id)) {
            return [];
        }
        $me = \App\User::find($user_id);
        if (! $me || ! self::mayRead($me)) {
            return [];
        }
        $out = [];
        foreach (self::live($business_id)->filter(fn ($s) => ! $s->doctor_id || (int) $s->doctor_id === (int) $user_id) as $s) {
            $st = self::state($s);
            $day = now()->format('ymd');
            $key = ['to_read' => 'tsr'.$s->id, 'to_tell' => 'tst'.$s->id.'x'.$day, 'to_send' => 'tss'.$s->id.'x'.$day, 'waiting' => 'tsl'.$s->id.'x'.now()->format('oW')][$st] ?? null;
            if (! $key || ($st === 'to_tell' && $s->finding !== 'cancer' && $s->read_at->gt(now()->subDay())) || ($st === 'to_send' && $s->taken_at->gt(now()->subDays(2))) || ($st === 'waiting' && ! self::late($s))
                || ($st !== 'to_read' && isset($seen[$key]))) {
                continue; // (a result to read stays until it is read)
            }
            $out[] = ['key' => $key, 'kind' => 'result', 'urgent' => ($st === 'to_read' && $s->worry) || ($st === 'to_tell' && $s->finding === 'cancer'), 'icon' => $st === 'to_tell' ? 'fa-comment-medical' : 'fa-microscope',
                'peek' => __('tissue.al_'.$st), 'title' => __('tissue.al_'.$st.'_of', ['name' => optional($s->patient)->name]),
                'sub' => $s->piece.' · '.($st === 'waiting' ? __('tissue.expected', ['date' => $s->expected_on->format('d/m')]) : $s->taken_at->format('d/m'))];
        }

        return array_slice($out, 0, 8);
    }

    /** For the theatre and the laboratory: pieces not written, not sent the next day, not handed over. */
    public static function forTheatre($business_id): ?array
    {
        if (! self::on($business_id)) {
            return null;
        }
        $late = self::live($business_id)->filter(fn ($s) => in_array(self::state($s), ['to_send', 'to_give'], true) && $s->taken_at->lt(now()->subHours(12)));
        $miss = self::toWrite($business_id);
        $n = $late->count() + $miss->count();

        return $n ? ['count' => $n, 'names' => $late->map(fn ($s) => optional($s->patient)->name)->merge($miss->map(fn ($b) => optional($b->patient)->name))->filter()->unique()->take(3)->implode(', ')] : null;
    }

    /** Where a call leads (App\Utils\WardCare::open). */
    public static function openUrl($business_id, $key): ?string
    {
        return self::ready() && preg_match('/^ts[rtsl](\d+)(x\d+)?$/', (string) $key, $m) && TissueSample::forBusiness($business_id)->where('id', (int) $m[1])->exists() ? url('theatre/samples').'#pc'.$m[1] : null;
    }
}
