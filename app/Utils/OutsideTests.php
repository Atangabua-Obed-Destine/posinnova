<?php

namespace App\Utils;

use App\ClinicAttachment;
use App\ClinicOutsideTest;
use App\ClinicPartnerFacility;
use App\Consultation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: lab tests and scans done in another facility, because this one does not do them (a doctor's request).
 *
 *  - At the consultation the doctor ticks "done outside" on a test or scan of the list, or types one the hospital
 *    does not do at all, and may say where (a partner facility, or a name). Nothing is billed for the test and
 *    nothing waits in the lab or imaging queue; the patient gets a printed request slip. A hospital may charge a
 *    small fee for the slip (Clinic settings, outside_slip_fee; 0 = free).
 *  - When the patient comes back, the result is recorded: where and when it was done, the paper (a photo or PDF,
 *    App\ClinicAttachment type outside_test), the values typed if wanted, positive / negative when it says so.
 *  - Until then it is "awaited": the doctor sees what is still awaited, and the next consultation reminds him.
 *  - Reports: a result from outside counts as the patient being tested (e.g. for malaria), never as work done by
 *    this hospital's own laboratory (App\EdutrustPay\Indicators\Engine, HealthFigures).
 *
 * Every entry is checked here; nothing is saved when a check fails.
 */
class OutsideTests
{
    const NAME_MIN = 2;

    const NAME_MAX = 150;

    const NOTE_MAX = 1000;

    const RESULT_MAX = 5000;

    const REASON_MIN = 5;

    const FLAGS = ['positive', 'negative'];

    const DUPLICATE_DAYS = 30;     // the same test still awaited from another consultation this recently: refused

    const MAX_PER_SLIP = 20;

    public static function available(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('clinic_outside_tests');
    }

    public static function canRequest(): bool
    {
        return auth()->check() && auth()->user()->can('consultation.create');
    }

    /** Who records a result brought back: the doctors, the lab and imaging staff, reception. */
    public static function canRecord(): bool
    {
        $u = auth()->user();

        return $u && ($u->can('consultation.create') || $u->can('lab_result.enter') || $u->can('imaging_result.enter') || $u->can('visit.create'));
    }

    public static function canView(): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }
        foreach (['consultation.view_own', 'consultation.view_all', 'lab_request.view', 'imaging_request.view', 'patient.view'] as $p) {
            if ($u->can($p)) {
                return true;
            }
        }

        return self::canRecord();
    }

    private static function clean($v): string
    {
        return trim(preg_replace('/\s+/u', ' ', (string) $v));
    }

    // ------------------------------------------------------------------ from the consultation

    /**
     * What the consultation form asks to be done outside, read and checked (without saving).
     *
     * @return array{0: ?string, 1: array} [refusal, items]; items: [kind, lab_test_id, imaging_catalogue_id, name]
     */
    public static function read(int $bid, Request $r, $contact_id, ?int $consultation_id = null): array
    {
        $items = [];
        $lab_ids = array_values(array_unique(array_map('intval', (array) $r->input('lab_outside_ids', []))));
        $img_ids = array_values(array_unique(array_map('intval', (array) $r->input('imaging_outside_ids', []))));
        if ($lab_ids) {
            $tests = DB::table('lab_tests')->where('business_id', $bid)->whereNull('deleted_at')->whereIn('id', $lab_ids)->pluck('name', 'id');
            if ($tests->count() !== count($lab_ids)) {
                return [__('outside.err_not_ours'), []];
            }
            foreach ($tests as $id => $name) {
                $items[] = ['kind' => 'lab', 'lab_test_id' => (int) $id, 'imaging_catalogue_id' => null, 'name' => mb_substr($name, 0, self::NAME_MAX)];
            }
        }
        if ($img_ids) {
            $studies = DB::table('imaging_catalogue')->where('business_id', $bid)->whereNull('deleted_at')->whereIn('id', $img_ids)->pluck('name', 'id');
            if ($studies->count() !== count($img_ids)) {
                return [__('outside.err_not_ours'), []];
            }
            foreach ($studies as $id => $name) {
                $items[] = ['kind' => 'imaging', 'lab_test_id' => null, 'imaging_catalogue_id' => (int) $id, 'name' => mb_substr($name, 0, self::NAME_MAX)];
            }
        }
        // typed: what this hospital does not do at all
        // (only what it does: a test switched off is not done here)
        $ours = DB::table('lab_tests')->where('business_id', $bid)->whereNull('deleted_at')->where('is_active', 1)->pluck('name')->merge(
            DB::table('imaging_catalogue')->where('business_id', $bid)->whereNull('deleted_at')->where('is_active', 1)->pluck('name'))
            ->map(fn ($n) => mb_strtolower(self::clean($n)))->flip();
        foreach ((array) $r->input('outside_free', []) as $row) {
            $name = self::clean($row['name'] ?? '');
            if ($name === '') {
                continue;
            }
            $kind = ($row['kind'] ?? '') === 'imaging' ? 'imaging' : (($row['kind'] ?? '') === 'lab' ? 'lab' : null);
            if (! $kind) {
                return [__('outside.err_kind', ['name' => $name]), []];
            }
            if (mb_strlen($name) < self::NAME_MIN || mb_strlen($name) > self::NAME_MAX) {
                return [__('outside.err_name', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX]), []];
            }
            if (isset($ours[mb_strtolower($name)])) {
                return [__('outside.err_done_here', ['name' => $name]), []];
            }
            $items[] = ['kind' => $kind, 'lab_test_id' => null, 'imaging_catalogue_id' => null, 'name' => $name];
        }
        if (! $items) {
            return [null, []];
        }
        if (count($items) > self::MAX_PER_SLIP) {
            return [__('outside.err_too_many', ['max' => self::MAX_PER_SLIP]), []];
        }
        $seen = [];
        foreach ($items as $it) {
            $k = $it['kind'].'|'.mb_strtolower($it['name']);
            if (isset($seen[$k])) {
                return [__('outside.err_twice', ['name' => $it['name']]), []];
            }
            $seen[$k] = true;
        }
        // where to: a partner of this hospital, active, doing that kind; or a name typed
        $partner_id = (int) $r->input('outside_partner_id');
        if ($partner_id) {
            $p = ClinicPartnerFacility::forBusiness($bid)->where('is_active', 1)->find($partner_id);
            if (! $p) {
                return [__('outside.err_partner'), []];
            }
            foreach ($items as $it) {
                if (! $p->does($it['kind'])) {
                    return [__('outside.err_partner_kind', ['partner' => $p->name, 'name' => $it['name']]), []];
                }
            }
        }
        $facility = self::clean($r->input('outside_facility_name'));
        if (mb_strlen($facility) > self::NAME_MAX) {
            return [__('outside.err_facility', ['max' => self::NAME_MAX]), []];
        }
        if (mb_strlen((string) $r->input('outside_notes')) > self::NOTE_MAX) {
            return [__('outside.err_notes', ['max' => self::NOTE_MAX]), []];
        }
        // the same test still awaited from another consultation: record or cancel that one first
        foreach ($items as $it) {
            $dup = ClinicOutsideTest::forBusiness($bid)->where('contact_id', (int) $contact_id)->where('status', 'awaited')
                ->where('kind', $it['kind'])->where('name', $it['name'])->where('requested_at', '>=', now()->subDays(self::DUPLICATE_DAYS))
                ->when($consultation_id, fn ($q) => $q->where(fn ($w) => $w->whereNull('consultation_id')->orWhere('consultation_id', '!=', $consultation_id)))
                ->first();
            if ($dup) {
                return [__('outside.err_awaited', ['name' => $it['name'], 'date' => $dup->requested_at->format('d/m/Y'), 'slip' => $dup->slip_no]), []];
            }
        }

        return [null, $items];
    }

    /**
     * Saves what was read for a consultation: one slip for them. Items already asked on this consultation
     * (the form sent again on an edit) are not asked twice. Returns the slip number, or null when nothing new.
     */
    public static function save(int $bid, Consultation $c, Request $r, array $items, int $user_id, $location_id = null): ?string
    {
        $new = array_values(array_filter($items, fn ($it) => ! ClinicOutsideTest::forBusiness($bid)->where('consultation_id', $c->id)
            ->where('kind', $it['kind'])->where('name', $it['name'])->where('status', '!=', 'cancelled')->exists()));
        if (! $new) {
            return null;
        }
        $util = new Util();
        $count = $util->setAndGetReferenceCount('outside_slip', $bid);
        $slip = $util->generateReferenceNumber('outside_slip', $count, $bid, 'OUT-');
        $partner_id = (int) $r->input('outside_partner_id') ?: null;
        $facility = self::clean($r->input('outside_facility_name')) ?: null;
        $notes = trim((string) $r->input('outside_notes')) ?: (trim((string) $r->input('lab_clinical_notes')) ?: null);
        $fee = (float) ClinicSettings::get($bid, 'outside_slip_fee');
        $tx = null;
        if ($fee > 0) {
            $loc = $location_id ?: \App\BusinessLocation::where('business_id', $bid)->value('id');
            $tx = (new HospitalBillingUtil())->chargePatientFee([
                'business_id' => $bid, 'contact_id' => $c->contact_id, 'amount' => $fee, 'charge_type' => 'other',
                'description' => __('outside.slip_fee_line', ['slip' => $slip]), 'location_id' => $loc, 'visit_id' => $c->visit_id,
                'created_by' => $user_id, 'reference_type' => 'outside_slip',
            ]);
        }
        foreach ($new as $it) {
            ClinicOutsideTest::create($it + [
                'business_id' => $bid, 'contact_id' => $c->contact_id, 'visit_id' => $c->visit_id, 'consultation_id' => $c->id,
                'slip_no' => $slip, 'clinical_notes' => $notes ? mb_substr($notes, 0, self::NOTE_MAX) : null,
                'partner_facility_id' => $partner_id, 'facility_name' => $partner_id ? null : $facility,
                'requested_by' => $user_id, 'requested_at' => now(), 'fee' => $tx ? $fee : 0, 'fee_transaction_id' => optional($tx)->id,
                'status' => 'awaited',
            ]);
        }

        return $slip;
    }

    // ------------------------------------------------------------------ the result brought back

    /** Why this result cannot be recorded, or null. */
    /** A date as the date picker sends it (YYYY-MM-DD), or in the business's own format; null when it is not one. */
    public static function date($raw): ?Carbon
    {
        $raw = trim((string) $raw);
        if ($raw === '') {
            return null;
        }
        try {
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $raw)) {
                $d = Carbon::createFromFormat('!Y-m-d', $raw);

                return $d && $d->format('Y-m-d') === $raw ? $d->startOfDay() : null;
            }
            $u = (new Util())->uf_date($raw);

            return $u ? Carbon::parse($u)->startOfDay() : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** $vals: a blood count / kidney / liver result typed value by value (App\Utils\BloodCount::read), null for others. */
    public static function resultRefusal(ClinicOutsideTest $t, array $in, ?array $vals = null): ?string
    {
        if ($t->status === 'received') {
            return __('outside.err_already', ['date' => optional($t->received_at)->format('d/m/Y')]);
        }
        if ($t->status === 'cancelled') {
            return __('outside.err_cancelled');
        }

        return self::paperRefusal($t, $in, $vals);
    }

    /** Where and when it was done, the text, the flag, something to keep: recording and correcting alike. */
    private static function paperRefusal(ClinicOutsideTest $t, array $in, ?array $vals): ?string
    {
        $where = self::clean($in['done_at_facility'] ?? '');
        if (mb_strlen($where) < self::NAME_MIN || mb_strlen($where) > self::NAME_MAX) {
            return __('outside.err_done_at', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX]);
        }
        $date = self::date($in['result_date'] ?? '');
        if (! $date) {
            return __('outside.err_date');
        }
        if ($date->gt(today())) {
            return __('outside.err_date_future');
        }
        if ($date->lt($t->requested_at->copy()->startOfDay())) {
            return __('outside.err_date_before', ['date' => $t->requested_at->format('d/m/Y')]);
        }
        $text = trim((string) ($in['result_text'] ?? ''));
        if (mb_strlen($text) > self::RESULT_MAX) {
            return __('outside.err_result_long', ['max' => self::RESULT_MAX]);
        }
        $flag = $vals === null ? (string) ($in['result_flag'] ?? '') : '';
        if ($flag !== '' && ! in_array($flag, self::FLAGS, true)) {
            return __('outside.err_flag');
        }
        $files = DB::table('clinic_attachments')->where('business_id', $t->business_id)->where('attachable_type', 'outside_test')->where('attachable_id', $t->id)->count();
        if ($text === '' && $flag === '' && ! $vals && $files === 0) {
            return __('outside.err_nothing');
        }

        return null;
    }

    public static function recordResult(ClinicOutsideTest $t, array $in, int $user_id, ?array $vals = null): ?string
    {
        if ($why = self::resultRefusal($t, $in, $vals)) {
            return $why;
        }
        $comment = trim((string) ($in['result_text'] ?? ''));
        $t->done_at_facility = self::clean($in['done_at_facility']);
        $t->result_date = self::date($in['result_date'])->toDateString();
        if ($vals !== null) {
            // value by value: the short text of the values (read everywhere results are read), then the comment;
            // the flag is the values' (normal, low, high, critical - critical calls the doctor who asked)
            $t->result_text = trim(BloodCount::text($vals)."\n".$comment) ?: null;
            $t->result_flag = BloodCount::lineFlag($vals);
        } else {
            $t->result_text = $comment ?: null;
            $t->result_flag = ($in['result_flag'] ?? '') !== '' ? $in['result_flag'] : null;
        }
        $t->status = 'received';
        $t->received_by = $user_id;
        $t->received_at = now();
        if (self::amendmentsReady()) {
            $t->amended_at = null; // a result recorded again after one was taken back: not "corrected"
        }
        DB::transaction(function () use ($t, $vals) {
            $t->save();
            if ($vals !== null) {
                BloodCount::saveOutside($t, $vals);
            }
        });
        self::alertAgain($t);

        return null;
    }

    // ------------------------------------------------------------------ correcting a recorded result

    /** The result as it would be after these entries: [text, flag, where, date]. */
    private static function stateFrom(array $in, ?array $vals): array
    {
        $comment = trim((string) ($in['result_text'] ?? ''));
        if ($vals !== null) {
            $text = trim(BloodCount::text($vals)."\n".$comment) ?: null;
            $flag = BloodCount::lineFlag($vals);
        } else {
            $text = $comment ?: null;
            $flag = ($in['result_flag'] ?? '') !== '' ? $in['result_flag'] : null;
        }

        return [$text, $flag, self::clean($in['done_at_facility'] ?? ''), optional(self::date($in['result_date'] ?? ''))->toDateString()];
    }

    /** Why this correction cannot be kept, or null. $in as for recording, plus reason. */
    public static function amendRefusal(ClinicOutsideTest $t, array $in, ?array $vals = null): ?string
    {
        if ($t->status !== 'received') {
            return __('outside.err_amend_status');
        }
        $reason = self::clean($in['reason'] ?? '');
        if (mb_strlen($reason) < self::REASON_MIN || mb_strlen($reason) > 255) {
            return __('outside.err_amend_reason', ['min' => self::REASON_MIN]);
        }
        if ($why = self::paperRefusal($t, $in, $vals)) {
            return $why;
        }
        [$text, $flag, $where, $date] = self::stateFrom($in, $vals);
        if (BloodCount::sameText($text, $t->result_text) && $flag === $t->result_flag && $where === $t->done_at_facility && $date === optional($t->result_date)->toDateString()) {
            return __('outside.err_amend_same');
        }

        return null;
    }

    /**
     * A recorded result corrected (a value copied wrong, the wrong date or facility): the old one is kept in
     * clinic_outside_amendments with the reason; the doctor who asked is told (at once again when it is now critical).
     */
    public static function amend(ClinicOutsideTest $t, array $in, int $user_id, ?array $vals = null): ?string
    {
        if ($why = self::amendRefusal($t, $in, $vals)) {
            return $why;
        }
        [$text, $flag, $where, $date] = self::stateFrom($in, $vals);
        DB::transaction(function () use ($t, $in, $user_id, $vals, $text, $flag, $where, $date) {
            DB::table('clinic_outside_amendments')->insert(['business_id' => $t->business_id, 'outside_test_id' => $t->id, 'kind' => 'correct',
                'old_text' => $t->result_text, 'new_text' => $text, 'old_flag' => $t->result_flag, 'new_flag' => $flag,
                'old_where' => $t->done_at_facility, 'new_where' => $where, 'old_date' => optional($t->result_date)->toDateString(), 'new_date' => $date,
                'reason' => self::clean($in['reason']), 'amended_by' => $user_id, 'created_at' => now()]);
            $t->result_text = $text;
            $t->result_flag = $flag;
            $t->done_at_facility = $where;
            $t->result_date = $date;
            $t->amended_at = now();
            $t->save();
            if ($vals !== null) {
                BloodCount::saveOutside($t, $vals);
            }
        });
        self::alertAgain($t);

        return null;
    }

    /** Where the paper of a taken-back result can go: kept with the history, or moved (the columns are there). */
    public static function paperReady(): bool
    {
        static $on = null;

        return $on ??= self::amendmentsReady() && Schema::hasColumn('clinic_outside_amendments', 'paper_n');
    }

    /** The other tests of the same patient still awaiting their result: where a paper recorded on the wrong test can go. */
    public static function paperTargets(ClinicOutsideTest $t)
    {
        return ClinicOutsideTest::where('business_id', $t->business_id)->where('contact_id', $t->contact_id)->where('id', '!=', $t->id)
            ->where('status', 'awaited')->orderByDesc('requested_at')->orderByDesc('id')->get();
    }

    /** "Widal · asked 12/12/2026" */
    public static function testLabel(?ClinicOutsideTest $t): string
    {
        return $t ? __('outside.paper_test', ['name' => $t->name, 'date' => optional($t->requested_at)->format('d/m/Y') ?: '—']) : '—';
    }

    /**
     * A result recorded on the wrong test (or the wrong patient): taken back, the test awaited again; kept in the history.
     * Its paper (photos, PDF) leaves the test: kept with the history (staff can still open it, no one can delete it, the
     * portal never shows it), or - $paper_to, the paper of this patient's other test - moved to that awaited test.
     */
    public static function undo(ClinicOutsideTest $t, $reason, int $user_id, $paper_to = null): ?string
    {
        if ($t->status !== 'received') {
            return __('outside.err_amend_status');
        }
        $reason = self::clean($reason);
        if (mb_strlen($reason) < self::REASON_MIN || mb_strlen($reason) > 255) {
            return __('outside.err_amend_reason', ['min' => self::REASON_MIN]);
        }
        $files = ClinicAttachment::where('business_id', $t->business_id)->where('attachable_type', 'outside_test')->where('attachable_id', $t->id)->whereNull('draft_token')->pluck('id');
        $to = null;
        if ($files->isNotEmpty() && $paper_to !== null && $paper_to !== '' && $paper_to !== 'keep') {
            $to = self::paperTargets($t)->firstWhere('id', (int) $paper_to);
            if (! $to) {
                return __('outside.err_paper_to');
            }
        }
        DB::transaction(function () use ($t, $reason, $user_id, $files, $to) {
            $row = ['business_id' => $t->business_id, 'outside_test_id' => $t->id, 'kind' => 'undo',
                'old_text' => $t->result_text, 'old_flag' => $t->result_flag, 'old_where' => $t->done_at_facility,
                'old_date' => optional($t->result_date)->toDateString(), 'reason' => $reason, 'amended_by' => $user_id, 'created_at' => now()];
            if (self::paperReady()) {
                $row += ['paper_n' => $files->count() ?: null, 'paper_to' => $to ? $to->id : null];
            }
            $aid = DB::table('clinic_outside_amendments')->insertGetId($row);
            if ($files->isNotEmpty()) {
                ClinicAttachment::whereIn('id', $files)->update($to ? ['attachable_id' => $to->id, 'updated_at' => now()]
                    : ['attachable_type' => 'outside_undo', 'attachable_id' => $aid, 'updated_at' => now()]);
            }
            $t->status = 'awaited';
            $t->result_text = $t->result_flag = $t->done_at_facility = $t->result_date = null;
            $t->received_by = $t->received_at = null;
            $t->amended_at = now();
            $t->save();
            if (BloodCount::outsideReady()) {
                DB::table('lab_result_values')->where('outside_test_id', $t->id)->delete();
            }
        });

        return null;
    }

    /** A critical result recorded or corrected: the doctor's "seen" mark goes, so he is called again. */
    private static function alertAgain(ClinicOutsideTest $t): void
    {
        if ($t->result_flag === 'critical' && Schema::hasTable('clinic_seen_alerts')) {
            DB::table('clinic_seen_alerts')->where('business_id', $t->business_id)->where('alert', 'out'.$t->id)->delete();
        }
    }

    public static function amendmentsReady(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('clinic_outside_amendments');
    }

    /** The changes of a test, newest first, each with ->lines (what changed, in words) and ->who. */
    public static function amendments(ClinicOutsideTest $t)
    {
        if (! self::amendmentsReady()) {
            return collect();
        }

        return DB::table('clinic_outside_amendments as a')->leftJoin('users as u', 'u.id', '=', 'a.amended_by')
            ->where('a.outside_test_id', $t->id)->where('a.business_id', $t->business_id)
            ->orderByDesc('a.id')->get(['a.*', DB::raw("TRIM(CONCAT(COALESCE(u.surname, ''), ' ', COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) as who")])
            ->map(function ($a) {
                $a->lines = self::changeLines($a);
                // the paper of a result taken back: kept here, or where it went
                $a->files = $a->kind === 'undo' ? ClinicAttachment::where('business_id', $a->business_id)->where('attachable_type', 'outside_undo')->where('attachable_id', $a->id)->orderBy('id')->get() : collect();
                $a->paper_test = ! empty($a->paper_to) ? ClinicOutsideTest::where('business_id', $a->business_id)->find($a->paper_to) : null;

                return $a;
            });
    }

    /** What a change changed, in words: ["Glucose 0.42 g/L ↓↓ → Glucose 0.92 g/L", "Result: Positive → Negative", ...]. */
    public static function changeLines($a): array
    {
        $flag = fn ($f) => $f ? __('outside.flag_'.$f) : '—';
        $date = fn ($d) => $d ? Carbon::parse($d)->format('d/m/Y') : '—';
        if ($a->kind === 'undo') {
            return array_values(array_filter([trim(($a->old_text ? explode("\n", $a->old_text)[0] : '').($a->old_flag ? ' ('.$flag($a->old_flag).')' : '')), $a->old_where ? $a->old_where.' · '.$date($a->old_date) : null]));
        }
        $out = [];
        // the flag first: what the doctor acts on (positive → negative)
        if ($a->old_flag !== $a->new_flag) {
            $out[] = __('outside.h_change', ['what' => __('outside.result_flag'), 'from' => $flag($a->old_flag), 'to' => $flag($a->new_flag)]);
        }
        [$o1, $oc] = array_pad(explode("\n", (string) $a->old_text, 2), 2, '');
        [$n1, $nc] = array_pad(explode("\n", (string) $a->new_text, 2), 2, '');
        if ($o1 !== $n1) {
            [$from, $to] = BloodCount::changes($o1, $n1) ?? [$o1, $n1];
            $out[] = ($from !== '' ? $from : '—').' → '.($to !== '' ? $to : '—');
        }
        if (trim($oc) !== trim($nc)) {
            $out[] = __('outside.h_change', ['what' => __('outside.comment'), 'from' => trim($oc) !== '' ? \Illuminate\Support\Str::limit(trim($oc), 120) : '—', 'to' => trim($nc) !== '' ? \Illuminate\Support\Str::limit(trim($nc), 120) : '—']);
        }
        if ($a->old_where !== $a->new_where) {
            $out[] = __('outside.h_change', ['what' => __('outside.done_at'), 'from' => $a->old_where, 'to' => $a->new_where]);
        }
        if ($a->old_date !== $a->new_date) {
            $out[] = __('outside.h_change', ['what' => __('outside.result_date'), 'from' => $date($a->old_date), 'to' => $date($a->new_date)]);
        }

        return $out;
    }

    public static function cancel(ClinicOutsideTest $t, $reason, int $user_id): ?string
    {
        if ($t->status !== 'awaited') {
            return $t->status === 'received' ? __('outside.err_cancel_received') : __('outside.err_cancelled');
        }
        $reason = self::clean($reason);
        if (mb_strlen($reason) < self::REASON_MIN || mb_strlen($reason) > 255) {
            return __('outside.err_reason', ['min' => self::REASON_MIN]);
        }
        $t->status = 'cancelled';
        $t->cancel_reason = $reason;
        $t->cancelled_by = $user_id;
        $t->cancelled_at = now();
        $t->save();

        return null;
    }

    // ------------------------------------------------------------------ partners

    /** Why this partner cannot be saved, or null; $in: name, does, town, phone. */
    public static function partnerRefusal(int $bid, array $in, ?int $id = null): ?string
    {
        $name = self::clean($in['name'] ?? '');
        if (mb_strlen($name) < self::NAME_MIN || mb_strlen($name) > self::NAME_MAX) {
            return __('outside.err_partner_name', ['min' => self::NAME_MIN, 'max' => self::NAME_MAX]);
        }
        if (! in_array($in['does'] ?? '', ['lab', 'imaging', 'both'], true)) {
            return __('outside.err_partner_does');
        }
        if (mb_strlen(self::clean($in['town'] ?? '')) > 100) {
            return __('outside.err_partner_town');
        }
        $phone = self::clean($in['phone'] ?? '');
        if ($phone !== '' && ! preg_match('/^\+?[0-9 ()\-]{6,25}$/', $phone)) {
            return __('outside.err_partner_phone');
        }
        $same = ClinicPartnerFacility::forBusiness($bid)->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($id, fn ($q) => $q->where('id', '!=', $id))->exists();
        if ($same) {
            return __('outside.err_partner_twice', ['name' => $name]);
        }

        return null;
    }

    // ------------------------------------------------------------------ what is awaited

    /** The patient's outside tests still awaited (shown at the next consultation). */
    public static function awaitedFor(int $bid, $contact_id)
    {
        return self::available() ? ClinicOutsideTest::forBusiness($bid)->where('contact_id', (int) $contact_id)->where('status', 'awaited')->with('partner')->orderBy('requested_at')->get() : collect();
    }

    /** How many results a doctor (or everybody: null) still awaits from outside. */
    public static function awaitedCount(int $bid, ?int $doctor_id = null): int
    {
        return self::available() ? ClinicOutsideTest::forBusiness($bid)->where('status', 'awaited')->when($doctor_id, fn ($q) => $q->where('requested_by', $doctor_id))->count() : 0;
    }
}
