<?php

namespace App\Utils;

use App\ClinicProcedure;
use App\LabRequestLine;
use App\LabTest;
use App\PatientProcedure;
use App\Transaction;
use App\VisitCharge;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: procedures done in the room - an endoscopy, a hearing test, stitches, an injection. They are not lab tests
 * (nobody in the lab does them, there is no "result" to wait for) and not scans.
 *
 *  - The shared list (database/data/shared_procedures.php) is the same for every clinic. A clinic ticks what it does
 *    and sets its price (clinic_procedures, linked by shared_id), and may add its own.
 *  - At the consultation the doctor ticks what he did and writes what he found. Each procedure goes on the patient's
 *    bill on an invoice of its own (one line, the generic "Procedures" service), on the visit. Nothing goes to the lab.
 *  - A patient may come for a procedure only (Visit::procedureOnly): asked and billed at the front desk ("booked",
 *    done_at empty), then said done by the doctor on a short page of its own (VisitProcedureController), without a
 *    consultation and without its fee.
 *  - A procedure recorded by mistake is crossed out while nothing is paid: its invoice is voided.
 *  - A procedure that a clinic had entered as a lab test (before this list existed) is moved over: the clinic's
 *    procedure is made at the same price, every request of it becomes a procedure done (same invoice, same payments,
 *    the lab result kept as the findings), the bill line becomes "Procedures", and the lab no longer sees it.
 */
class ClinicProcedures
{
    public const SPECIALTIES = ['ent', 'eye', 'digestive', 'women', 'urology', 'lungs_nerves', 'minor', 'dental', 'physio'];

    public const FEE_MAX = 100000000;

    public static function available(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('clinic_procedures') && Schema::hasTable('patient_procedures');
    }

    /** Who sets up the clinic's list and prices. */
    public static function canManage($user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && ($user->can('lab_test.manage_catalogue') || $user->can('clinic_settings.manage'));
    }

    /** Who records a procedure done (the doctor at the consultation). */
    public static function canRecord($user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && $user->can('consultation.create');
    }

    /** Who reads what the doctor found: whoever reads consultations or records them. */
    public static function readsFindings($user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && (self::canRecord($user) || $user->can('consultation.view_all') || $user->can('consultation.view_own'));
    }

    // ------------------------------------------------------------------ the shared list

    /** Loads database/data/shared_procedures.php into shared_procedures (by code; never deletes). */
    public static function sync(): int
    {
        $now = now();
        $n = 0;
        foreach (require base_path('database/data/shared_procedures.php') as $i => $r) {
            [$code, $en, $fr, $sp, $kw] = $r;
            DB::table('shared_procedures')->updateOrInsert(['code' => $code], [
                'name_en' => $en, 'name_fr' => $fr, 'specialty' => $sp, 'kw' => $kw ?: null, 'sort' => $i, 'is_active' => 1,
                'updated_at' => $now, 'created_at' => $now,
            ]);
            $n++;
        }

        return $n;
    }

    public static function specialtyLabel(?string $sp): string
    {
        if (! $sp) {
            return __('procedures.sp_other');
        }
        $t = __('procedures.sp_'.$sp);

        return $t === 'procedures.sp_'.$sp ? ucfirst($sp) : $t;
    }

    public static function sharedName($s, ?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'fr' ? $s->name_fr : $s->name_en;
    }

    public static function otherName($s, ?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'fr' ? $s->name_en : $s->name_fr;
    }

    private static function shared(): array
    {
        static $all = null;

        return $all ??= DB::table('shared_procedures')->where('is_active', 1)->orderBy('sort')->get()->keyBy('id')->all();
    }

    /**
     * The name shown to the reader: a shared procedure the clinic has not renamed reads in the reader's language
     * ("Endoscopie nasale" for a French doctor); a renamed or own one as the clinic wrote it. Takes a clinic procedure
     * or a procedure done (whose stored name, as billed, never changes).
     */
    public static function displayName($row): string
    {
        static $sid = [];
        $name = (string) $row->name;
        if ($row instanceof \App\PatientProcedure) {
            $cp = (int) $row->clinic_procedure_id;
            $shared = $cp ? ($sid[$cp] ??= (int) DB::table('clinic_procedures')->where('id', $cp)->value('shared_id')) : 0;
        } else {
            $shared = (int) ($row->shared_id ?? 0);
        }
        $s = $shared ? (self::shared()[$shared] ?? null) : null;
        if ($s && in_array(SharedTests::norm($name), [SharedTests::norm($s->name_en), SharedTests::norm($s->name_fr)], true)) {
            $name = self::sharedName($s);
        }

        return empty($row->detail) ? $name : $name.' ('.$row->detail.')';   // the tooth, or the number of sessions
    }

    /** What a clinic's procedure is found by: its name and code, and the shared names in both languages and words. */
    public static function findText($row): string
    {
        $t = $row->name.' '.$row->code;
        if (! empty($row->shared_id) && ($s = self::shared()[$row->shared_id] ?? null)) {
            $t .= ' '.$s->name_en.' '.$s->name_fr.' '.$s->kw;
        }

        return SharedTests::norm($t);
    }

    /** The shared entry a name stands for (English or French name, code, with or without what is in brackets), or null. */
    public static function matchShared(string $name)
    {
        static $by = null;
        if ($by === null) {
            $by = [];
            foreach (self::shared() as $s) {
                $names = [$s->name_en, $s->name_fr, $s->code, preg_replace('/\s*\(.*\)\s*/', ' ', $s->name_en), preg_replace('/\s*\(.*\)\s*/', ' ', $s->name_fr)];
                if (preg_match_all('/\(([^)]+)\)/', $s->name_en.' '.$s->name_fr, $m)) {
                    $names = array_merge($names, array_filter($m[1], fn ($x) => mb_strlen($x) > 4));
                }
                foreach (array_unique(array_filter(array_map([SharedTests::class, 'norm'], $names))) as $k) {
                    $by[$k][$s->id] = $s;
                }
            }
        }
        $hits = $by[SharedTests::norm($name)] ?? [];

        return count($hits) === 1 ? reset($hits) : null;
    }

    /**
     * Is this name a procedure rather than a lab test or a scan: a shared procedure's name, or a word that only
     * procedures have (…scopy except microscopy and fluoroscopy, audiometry, tympanometry, spirometry, suture…).
     */
    public static function looksLikeProcedure(string $name): bool
    {
        if (self::matchShared($name)) {
            return true;
        }
        $n = ' '.SharedTests::norm($name).' ';

        return (bool) preg_match('/ (?!micro|fluoro)[a-z]*(scopy|scopie) /', $n)
            || (bool) preg_match('/ (audiometr|tympanometr|impedancemetr|spirometr|suture|circumcis|circoncis|electroencephalogra|electromyogra|otoemission|cauteris|cauteriz)/', $n);
    }

    // ------------------------------------------------------------------ the clinic's list

    /**
     * The setup page: every shared procedure with the clinic's row (or none), plus the clinic's own procedures.
     *
     * @return array{shared: \Illuminate\Support\Collection, own: \Illuminate\Support\Collection}
     */
    public static function board(int $bid): array
    {
        $rows = ClinicProcedure::forBusiness($bid)->orderBy('name')->get();
        $by = $rows->whereNotNull('shared_id')->keyBy('shared_id');
        $shared = collect(self::shared())->values()->map(function ($s) use ($by) {
            $s->row = $by[$s->id] ?? null;

            return $s;
        });

        return ['shared' => $shared, 'own' => $rows->whereNull('shared_id')->values()];
    }

    /** The clinic's row for a shared procedure, made (with this price, switched on) when it has none. */
    public static function ensureRow(int $bid, int $sid, float $fee, ?int $user_id): ClinicProcedure
    {
        $row = ClinicProcedure::forBusiness($bid)->where('shared_id', $sid)->orderBy('id')->first();
        if ($row) {
            return $row;
        }
        $s = self::shared()[$sid] ?? null;
        if (! $s) {
            throw new \InvalidArgumentException('shared procedure '.$sid);
        }

        return ClinicProcedure::create(['business_id' => $bid, 'shared_id' => $sid, 'name' => self::sharedName($s), 'code' => $s->code,
            'specialty' => $s->specialty, 'fee' => $fee, 'is_active' => 1, 'created_by' => $user_id]);
    }

    public static function priceRefusal($fee, bool $free): ?string
    {
        if ($free) {
            return null;
        }
        if ($fee === null || $fee === '' || ! is_numeric($fee)) {
            return __('procedures.err_price');
        }
        if ((float) $fee <= 0) {
            return __('procedures.err_price_zero');
        }

        return (float) $fee > self::FEE_MAX ? __('procedures.err_price_max') : null;
    }

    /** What the clinic does, for the consultation form. */
    public static function offered(int $bid)
    {
        return ClinicProcedure::forBusiness($bid)->where('is_active', 1)->orderBy('name')->get();
    }

    /** For the doctor's search in the form: shared procedures the clinic has not set up (its own are on the page). */
    public static function notOffered(int $bid, string $q, int $limit = 8): array
    {
        $words = array_slice(array_filter(explode(' ', SharedTests::norm($q)), fn ($w) => mb_strlen($w) >= 2), 0, 6);
        if (! $words) {
            return [];
        }
        $have = ClinicProcedure::forBusiness($bid)->where('is_active', 1)->whereNotNull('shared_id')->pluck('shared_id')->all();
        $out = [];
        foreach (self::shared() as $s) {
            if (in_array($s->id, $have)) {
                continue;
            }
            $hay = ' '.SharedTests::norm($s->name_en.' '.$s->name_fr.' '.$s->code.' '.$s->kw).' ';
            $ok = true;
            foreach ($words as $w) {
                if (! str_contains($hay, ' '.$w)) {
                    $ok = false;
                    break;
                }
            }
            if ($ok) {
                $out[] = ['sid' => $s->id, 'name' => self::sharedName($s), 'other' => self::otherName($s), 'group' => self::specialtyLabel($s->specialty)];
            }
            if (count($out) >= $limit) {
                break;
            }
        }

        return $out;
    }

    // ------------------------------------------------------------------ recording what was done

    /**
     * Reads the procedures part of a form before anything is saved: [refusal or null, plan].
     *  proc_ids[]             the clinic's procedures ticked
     *  proc_new_findings[id]  what was found, for a ticked one
     *  proc_add[]             "sid:fee" a shared procedure the clinic does not have yet, added with its price (managers)
     *  proc_add_findings[sid] what was found, for one added so
     *  proc_findings[id]      the findings of one recorded before (continuing a draft)
     */
    public static function readForm(Request $r, int $bid, ?int $consultation_id = null): array
    {
        $plan = ['ticked' => [], 'add' => [], 'findings' => []];
        $clip = fn ($t) => self::clip($t);
        $ids = array_values(array_unique(array_filter(array_map('intval', (array) $r->input('proc_ids', [])))));
        if ($ids) {
            $rows = ClinicProcedure::forBusiness($bid)->where('is_active', 1)->whereIn('id', $ids)->get()->keyBy('id');
            if ($rows->count() !== count($ids)) {
                return [__('procedures.err_pick'), $plan];
            }
            // a price typed for this patient: a number, a reason, and the right to do it (PatientPrice)
            if ($why = PatientPrice::check($r, ['proc' => $rows->map(fn ($x) => [self::displayName($x), (float) $x->fee])->all()])) {
                return [$why, $plan];
            }
            foreach ($ids as $id) {
                $plan['ticked'][] = ['row' => $rows[$id], 'findings' => $clip($r->input('proc_new_findings.'.$id)),
                    'price' => PatientPrice::pick($r, 'proc', (int) $id, (float) $rows[$id]->fee)];   // another price for this patient
            }
        }
        foreach ((array) $r->input('proc_add', []) as $v) {
            if (! preg_match('/^(\d+):(.*)$/', (string) $v, $m)) {
                return [__('procedures.err_pick'), $plan];
            }
            $s = self::shared()[(int) $m[1]] ?? null;
            if (! $s) {
                return [__('procedures.err_pick'), $plan];
            }
            if (! self::canManage()) {
                return [__('procedures.err_add_manager', ['name' => self::sharedName($s)]), $plan];
            }
            if ($why = self::priceRefusal($m[2], false)) {
                return [self::sharedName($s).': '.$why, $plan];
            }
            $plan['add'][(int) $s->id] = ['fee' => round((float) $m[2], 4), 'findings' => $clip($r->input('proc_add_findings.'.$s->id))];
        }
        if ($consultation_id) {
            foreach ((array) $r->input('proc_findings', []) as $id => $text) {
                $plan['findings'][(int) $id] = $clip($text);
            }
        }

        return [null, $plan];
    }

    /**
     * Saves what readForm planned (inside the caller's database transaction). Returns the procedures recorded.
     * $at: when it was done (a visit of an earlier day recorded now), else now. $said: the procedures asked at the front
     * desk that the same form just said done (or kept): ticked a second time by mistake, they are not billed twice.
     */
    public static function saveForm(array $plan, int $bid, ?\App\Consultation $c, $visit, int $contact_id, int $user_id, ?int $location_id, $at = null, array $said = []): array
    {
        $done = [];
        foreach ($plan['add'] as $sid => $a) {
            $row = self::ensureRow($bid, $sid, $a['fee'], $user_id);
            if (! $row->is_active || (float) $row->fee <= 0) {
                $row->update(['is_active' => 1, 'fee' => $a['fee']]);
            }
            $plan['ticked'][] = ['row' => $row, 'findings' => $a['findings']];
        }
        $already = $c ? PatientProcedure::where('consultation_id', $c->id)->whereNull('struck_at')->pluck('clinic_procedure_id')->all() : [];
        $already = array_merge($already, array_map(fn ($p) => $p->clinic_procedure_id, $said));
        foreach ($plan['ticked'] as $t) {
            if (in_array($t['row']->id, $already)) {
                continue;   // sent twice (a second save of the same form)
            }
            if ($p = self::waiting($bid, $contact_id, (int) $t['row']->id, $visit)) {
                // asked at the front desk, or paid at an earlier visit and never done: already on the bill, never billed a second time
                $p->update(['visit_id' => optional($visit)->id, 'consultation_id' => optional($c)->id, 'done_by' => $user_id, 'done_at' => $at ?? now(), 'findings' => $t['findings'] ?: $p->findings]);
                $p->paid_before = in_array(self::payState($p), ['paid', 'partial'], true);
                $done[] = $p;
                $already[] = $t['row']->id;
                continue;
            }
            $done[] = self::record($bid, $t['row'], $c, $visit, $contact_id, $t['findings'], $user_id, $location_id, $t['price'] ?? null, false, $at);
            $already[] = $t['row']->id;
        }
        if ($c && $plan['findings']) {
            foreach (PatientProcedure::where('consultation_id', $c->id)->whereNull('struck_at')->whereIn('id', array_keys($plan['findings']))->get() as $p) {
                if ($p->findings !== $plan['findings'][$p->id]) {
                    $p->update(['findings' => $plan['findings'][$p->id]]);
                }
            }
        }

        return $done;
    }

    /**
     * One procedure done (or, $booked, asked at the front desk): the record, and its invoice (one line) on the visit.
     * $detail: the tooth (36), or how many sessions (x10), written after the name; $qty: how many times the price.
     */
    public static function record(int $bid, ClinicProcedure $row, ?\App\Consultation $c, $visit, int $contact_id, ?string $findings, int $user_id, ?int $location_id, ?array $price = null, bool $booked = false, $at = null, ?string $detail = null, int $qty = 1): PatientProcedure
    {
        // $price: another price for this patient (PatientPrice::pick), else the clinic's
        $each = $price ? (float) $price['fee'] : (float) $row->fee;
        $fee = $each * max(1, $qty);
        $name = $row->name.($detail ? ' ('.$detail.')' : '');
        $p = PatientProcedure::create([
            'business_id' => $bid, 'consultation_id' => optional($c)->id, 'visit_id' => optional($visit)->id, 'contact_id' => $contact_id,
            'clinic_procedure_id' => $row->id, 'name' => $row->name, 'fee' => $fee, 'findings' => $findings,
            'done_by' => $booked ? null : $user_id, 'done_at' => $booked ? null : ($at ?? now()),
        ] + ($detail ? ['detail' => mb_substr($detail, 0, 60)] : []) + ($booked ? ['booked_by' => $user_id, 'booked_at' => now()] : []));
        if ($fee > 0) {
            $location_id = $location_id ?: \App\BusinessLocation::where('business_id', $bid)->value('id');
            $service = ClinicServices::generic($bid, 'procedure', $user_id);
            $note = self::lineNote($name, $c ? $c->ref_no : optional($visit)->ref_no);
            $tx = (new HospitalBillingUtil())->chargePatientFee([
                'business_id' => $bid, 'contact_id' => $contact_id, 'location_id' => $location_id, 'created_by' => $user_id,
                'visit_id' => optional($visit)->id, 'charge_type' => 'procedure', 'reference_type' => 'patient_procedure',
                'description' => __('procedures.bill_note', ['name' => $name]),
                'lines' => [['variation_id' => $service->id, 'product_id' => $service->product_id, 'quantity' => max(1, $qty), 'unit_price' => $each, 'note' => $note]],
            ]);
            $p->update(['transaction_id' => optional($tx)->id]);
        }
        if ($price) {
            PatientPrice::log($bid, 'proc', (int) $p->id, $price, $name, $contact_id, optional($c)->id, $p->transaction_id, $user_id);
        }

        return $p;
    }

    // ------------------------------------------------------------------ a patient who comes for a procedure only

    /** Can this clinic check a patient in for a procedure only: it has procedures on its list. */
    public static function forVisits(int $bid): bool
    {
        return self::available() && VisitFee::ready() && ClinicProcedure::forBusiness($bid)->where('is_active', 1)->exists();
    }

    /** Asked at the front desk: each on the bill now, done later by the doctor (inside the caller's transaction). */
    public static function book(array $plan, int $bid, $visit, int $contact_id, int $user_id, ?int $location_id): array
    {
        $have = PatientProcedure::where('visit_id', $visit->id)->booked()->pluck('clinic_procedure_id')->all();
        $out = [];
        foreach ($plan['ticked'] as $t) {
            if (in_array($t['row']->id, $have)) {
                continue;
            }
            $have[] = $t['row']->id;
            if ($p = self::waiting($bid, $contact_id, (int) $t['row']->id, $visit)) {
                // paid at an earlier visit and never done: it comes along to this visit, its bill stays where it was paid
                $p->update(['visit_id' => $visit->id, 'findings' => $t['findings'] ?: $p->findings]);
                $p->paid_before = true;
                $out[] = $p;
                continue;
            }
            $out[] = self::record($bid, $t['row'], null, $visit, $contact_id, $t['findings'] ?? null, $user_id, $location_id, $t['price'] ?? null, true);
        }

        return $out;
    }

    /** This procedure, already on the patient's bill and still to be done: asked on this visit, else paid at an earlier one. */
    private static function waiting(int $bid, int $contact_id, int $procedure_id, $visit): ?PatientProcedure
    {
        $here = $visit ? PatientProcedure::where('visit_id', $visit->id)->where('clinic_procedure_id', $procedure_id)->booked()->lockForUpdate()->get()
            ->first(fn ($p) => self::payState($p) !== 'refunded') : null;

        return $here ?: self::paidWaiting($bid, $contact_id, optional($visit)->id)->firstWhere('clinic_procedure_id', $procedure_id);
    }

    /**
     * What this patient paid (at least in part) at an earlier visit and never had: kept for the day they come back. Not the
     * procedures of a check-in still going on today.
     */
    public static function paidWaiting(int $bid, ?int $contact_id = null, ?int $not_visit = null)
    {
        if (! self::available() || ! VisitFee::ready()) {
            return collect();
        }

        return PatientProcedure::forBusiness($bid)->booked()->whereNotNull('transaction_id')
            ->when($contact_id, fn ($q) => $q->where('contact_id', $contact_id))
            ->when($not_visit, fn ($q) => $q->where(fn ($w) => $w->whereNull('visit_id')->orWhere('visit_id', '!=', $not_visit)))
            ->whereDoesntHave('visit', fn ($q) => $q->where('status', 'open')->whereIn('queue_status', ['waiting', 'with_doctor'])->whereDate('visit_date', now()->toDateString()))
            ->with(['transaction', 'contact'])->orderBy('id')->get()
            ->filter(function ($p) {
                $p->pay = self::payState($p);

                return in_array($p->pay, ['paid', 'partial'], true);
            })->values();
    }

    /** "Pure-tone audiometry (12/12/2026)": what was paid before and is still to do, or ''. */
    public static function paidWaitingLine(int $bid, int $contact_id, ?int $not_visit = null): string
    {
        return self::paidWaiting($bid, $contact_id, $not_visit)->map(fn ($p) => self::displayName($p).' ('.optional($p->booked_at ?: $p->created_at)->format('d/m/Y').')')->implode(', ');
    }

    /** A check-in cancelled: a procedure that came along from an earlier visit goes back there. True when it did. */
    public static function giveBack(PatientProcedure $p): bool
    {
        $home = $p->transaction_id ? (int) Transaction::where('id', $p->transaction_id)->value('visit_id') : 0;
        if (! $home || $home === (int) $p->visit_id) {
            return false;
        }
        $p->update(['visit_id' => $home]);

        return true;
    }

    /** Did this bill come back whole (a sell return at the cashier)? It stays "paid", but nothing was bought in the end. */
    public static function refunded(?Transaction $t): bool
    {
        if (! $t || (float) $t->final_total <= 0) {
            return false;
        }
        $back = (float) Transaction::where('return_parent_id', $t->id)->where('type', 'sell_return')->where('status', 'final')->sum('final_total');

        return $back > 0 && $back >= (float) $t->final_total - 0.01;
    }

    /** The procedures of a visit that belong to no consultation (booked, done, crossed out), with their payment state. */
    public static function ofVisit(int $visit_id)
    {
        $rows = self::available() ? PatientProcedure::where('visit_id', $visit_id)->whereNull('consultation_id')->with(['doneBy', 'transaction'])->orderBy('id')->get() : collect();
        foreach ($rows as $p) {
            $p->pay = self::payState($p);
        }

        return $rows;
    }

    /** Asked at the front desk and still to be done. */
    public static function bookedOf(int $visit_id)
    {
        return self::ofVisit($visit_id)->filter(fn ($p) => ! $p->done_at && ! $p->struck_at)->values();
    }

    /** "Nasal endoscopy, Audiometry": what a procedure-only visit is for, or '' when nothing was ticked at the front desk. */
    public static function visitLine(int $visit_id): string
    {
        return self::ofVisit($visit_id)->whereNull('struck_at')->map(fn ($p) => self::displayName($p))->unique()->implode(', ');
    }

    /** paid | partial | due | none: the bills of a visit's procedures together. */
    public static function visitPayState(int $visit_id): string
    {
        $states = self::available() ? PatientProcedure::where('visit_id', $visit_id)->whereNull('struck_at')->whereNotNull('transaction_id')->with('transaction')->get()
            ->map(fn ($p) => self::payState($p))->filter(fn ($s) => in_array($s, ['paid', 'partial', 'due'], true)) : collect();
        if ($states->isEmpty()) {
            return 'none';
        }

        return $states->every(fn ($s) => $s === 'paid') ? 'paid' : ($states->contains(fn ($s) => $s !== 'due') ? 'partial' : 'due');
    }

    /** Is something asked at the front desk still to be done and not paid (a clinic that takes the money first)? */
    public static function unpaidToDo(int $visit_id): bool
    {
        return self::bookedOf($visit_id)->contains(fn ($p) => in_array($p->pay, ['due', 'partial'], true));
    }

    /**
     * The doctor says what became of the procedures asked at the front desk (proc_booked[id] = done | not | '' to say
     * nothing yet, proc_booked_findings[id]). Not done and not paid: crossed out, its bill cancelled. Not done and
     * paid: kept, to be done another day or refunded at the cashier. Inside the caller's transaction.
     *
     * @return array{done: array, off: array, kept: array} the procedures, by what became of them
     */
    public static function finishBooked($visit, Request $r, ?\App\Consultation $c, int $user_id, $at = null, bool $final = true): array
    {
        $out = ['done' => [], 'off' => [], 'kept' => []];
        $say = (array) $r->input('proc_booked', []);
        $text = (array) $r->input('proc_booked_findings', []);
        if (! self::available() || (! $say && ! $text)) {
            return $out;
        }
        foreach (PatientProcedure::where('visit_id', $visit->id)->booked()->lockForUpdate()->get() as $p) {
            $f = array_key_exists($p->id, $text) ? self::clip($text[$p->id]) : $p->findings;
            $what = $final ? ($say[$p->id] ?? '') : '';
            if ($what === 'done' && self::payState($p) === 'refunded') {
                // the money went back, and it was done after all: a new bill
                self::strike($p, __('procedures.refunded_reason'), $user_id);
                $row = ClinicProcedure::forBusiness((int) $p->business_id)->find($p->clinic_procedure_id);
                $out['done'][] = $row ? self::record((int) $p->business_id, $row, $c, $visit, (int) $p->contact_id, $f, $user_id, $visit->location_id, null, false, $at) : $p;
            } elseif ($what === 'done') {
                $p->update(['done_at' => $at ?? now(), 'done_by' => $user_id, 'findings' => $f, 'consultation_id' => optional($c)->id]);
                $out['done'][] = $p;
            } elseif ($what === 'not' && ! self::strikeBlocker($p)) {
                self::strike($p, __('procedures.not_done_reason'), $user_id);
                $out['off'][] = $p;
            } elseif ($what === 'not') {
                $out['kept'][] = $p;
            } elseif ($f !== $p->findings) {
                $p->update(['findings' => $f]);   // a consultation saved to go on later keeps what was typed
            }
        }

        return $out;
    }

    private static function clip($t): ?string
    {
        return ($t = trim(str_replace(["\r\n", "\r"], "\n", (string) $t))) === '' ? null : mb_substr($t, 0, 5000);
    }

    /** The procedures of a consultation, with their payment state. */
    public static function forConsultation(int $consultation_id)
    {
        $rows = PatientProcedure::where('consultation_id', $consultation_id)->with(['doneBy', 'transaction'])->orderBy('done_at')->orderBy('id')->get();
        foreach ($rows as $p) {
            $p->pay = self::payState($p);
        }

        return $rows;
    }

    /** free | paid | partial | due | refunded | void */
    public static function payState(PatientProcedure $p): string
    {
        if ($p->struck_at) {
            return 'void';
        }
        if ((float) $p->fee <= 0 || ! $p->transaction_id) {
            return 'free';
        }
        $t = $p->relationLoaded('transaction') ? $p->transaction : Transaction::find($p->transaction_id);
        if (! $t) {
            return 'void';
        }

        if (! in_array($t->payment_status, ['paid', 'partial'], true)) {
            return 'due';
        }

        return self::refunded($t) ? 'refunded' : $t->payment_status;
    }

    /** May this user cross it out: the one who did it (or asked it at the front desk), the same day; else whoever may void charges. */
    public static function mayStrike(PatientProcedure $p, $user = null): bool
    {
        $user = $user ?? auth()->user();
        if (! $user || $p->struck_at) {
            return false;
        }

        return $user->can('hospital_charge.void') || ((int) ($p->done_by ?: $p->booked_by) === (int) $user->id && $p->created_at && $p->created_at->isToday());
    }

    /** Why it cannot be crossed out (something paid, the bill has other items, the insurer's part is claimed), or null. */
    public static function strikeBlocker(PatientProcedure $p): ?string
    {
        if (! $p->transaction_id) {
            return null;
        }
        $t = Transaction::where('business_id', $p->business_id)->find($p->transaction_id);
        if (! $t) {
            return null;
        }
        if (self::refunded($t)) {
            return null;   // the money went back already: the bill stays with its return, only the procedure is crossed out
        }
        $paid = (float) $t->payment_lines()->sum('amount') - ClinicInsurance::legacyInsurerPaid($t->id);
        if ($paid > 0.0001) {
            return __('procedures.err_strike_paid');
        }
        if (DB::table('transaction_sell_lines')->where('transaction_id', $t->id)->count() > 1) {
            return __('procedures.err_strike_shared_bill', ['no' => $t->invoice_no]);
        }

        return ClinicInsurance::voidBlocker($t->id);
    }

    /** Crosses it out and voids its invoice (call inside a transaction; check strikeBlocker first). */
    public static function strike(PatientProcedure $p, string $reason, int $user_id): void
    {
        if ($p->transaction_id && ($t = Transaction::where('business_id', $p->business_id)->find($p->transaction_id)) && ! self::refunded($t)) {
            $ins = ClinicInsurance::voidFor($p->business_id, $t->id);
            if ($ins !== true) {
                throw new \RuntimeException(is_array($ins) ? ($ins['msg'] ?? 'insurance') : 'insurance');
            }
            $res = (new TransactionUtil())->deleteSale($p->business_id, $t->id);
            if (isset($res['success']) && ! $res['success']) {
                throw new \RuntimeException($res['msg'] ?? 'void');
            }
            VisitCharge::where('business_id', $p->business_id)->where('reference_id', $t->id)->delete();
        }
        $p->update(['struck_at' => now(), 'struck_by' => $user_id, 'struck_reason' => mb_substr($reason, 0, 500)]);
    }

    // ------------------------------------------------------------------ procedures entered as lab tests

    /**
     * The clinic's own lab tests that are procedures (by name), with how many times each was asked and for how much.
     *
     * @return \Illuminate\Support\Collection of {test, shared, lines, amount}
     */
    public static function labCandidates(int $bid)
    {
        $tests = LabTest::forBusiness($bid)->whereNull('shared_id')->get()->filter(fn ($t) => self::looksLikeProcedure((string) $t->name));

        return $tests->map(function ($t) {
            $lines = LabRequestLine::join('lab_requests as r', 'r.id', '=', 'lab_request_lines.lab_request_id')->whereNull('r.deleted_at')
                ->where('lab_request_lines.lab_test_id', $t->id)->select('lab_request_lines.fee')->get();

            return (object) ['test' => $t, 'shared' => self::matchShared((string) $t->name), 'lines' => $lines->count(), 'amount' => (float) $lines->sum('fee')];
        })->values();
    }

    /** A procedure's bill line: its name and the consultation it was done in. */
    public static function lineNote(string $name, ?string $consultation_ref): string
    {
        return $name.($consultation_ref ? ' · '.$consultation_ref : '');
    }

    /**
     * Procedures moved from the lab before 2026-12-21 kept the lab request's number on their bill ("Nasal Endoscopy ·
     * LAB-2026/0001"), a request that no longer exists. Their line now reads as any procedure's ("Nasal Endoscopy ·
     * CONS-2026/0005") and the invoice note loses the lab number. Only words change: no amount, no payment. With $dry
     * nothing is written. Returns [['invoice', 'what' => line|note, 'from', 'to']].
     */
    public static function tidyMovedNotes(int $bid, bool $dry = false): array
    {
        $out = [];
        $notes_done = [];
        $moved = PatientProcedure::where('business_id', $bid)->whereNotNull('from_lab_ref')->whereNotNull('transaction_id')->orderBy('id')->get();
        foreach ($moved as $p) {
            $tx = Transaction::where('business_id', $bid)->where('id', $p->transaction_id)->first();
            if (! $tx) {
                continue;
            }
            $cref = $p->consultation_id ? \App\Consultation::where('id', $p->consultation_id)->value('ref_no') : null;
            $old = $p->name.' · '.$p->from_lab_ref;
            $new = self::lineNote($p->name, $cref);
            $sl = \App\TransactionSellLine::where('transaction_id', $tx->id)->where('sell_line_note', $old)->orderBy('id')->first();
            if ($sl) {
                $out[] = ['invoice' => $tx->invoice_no, 'what' => 'line', 'from' => $old, 'to' => $new];
                if (! $dry) {
                    $sl->update(['sell_line_note' => $new]);
                }
            }
            $suffix = ' · '.$p->from_lab_ref;
            $note = (string) $tx->additional_notes;
            if (! isset($notes_done[$tx->id]) && str_ends_with($note, $suffix) && str_contains($note, $p->name)) {
                $notes_done[$tx->id] = true;
                $to = substr($note, 0, -strlen($suffix));
                $out[] = ['invoice' => $tx->invoice_no, 'what' => 'note', 'from' => $note, 'to' => $to];
                if (! $dry) {
                    $tx->update(['additional_notes' => $to]);
                }
            }
        }

        return $out;
    }

    /**
     * Moves a lab test that is a procedure over to the procedures (call inside a transaction). With $dry nothing is
     * written. Returns what was (or would be) done: ['procedure' => name, 'moved' => [...], 'deleted_requests' => n].
     */
    public static function moveLabTest(int $bid, int $lab_test_id, int $user_id, bool $dry = false): array
    {
        $test = LabTest::forBusiness($bid)->whereNull('shared_id')->findOrFail($lab_test_id);
        $s = self::matchShared((string) $test->name);
        $gone = [];
        $out = ['test' => $test->name, 'procedure' => $s ? self::sharedName($s).' (shared list)' : $test->name.' (own)', 'fee' => (float) $test->fee, 'moved' => [], 'deleted_requests' => 0];
        $lines = LabRequestLine::where('lab_test_id', $test->id)->whereHas('labRequest', fn ($q) => $q->where('business_id', $bid))->with('labRequest')->orderBy('id')->get();

        if (! $dry) {
            $row = $s ? ClinicProcedure::forBusiness($bid)->where('shared_id', $s->id)->orderBy('id')->first() : null;
            if (! $row) {
                $row = ClinicProcedure::create(['business_id' => $bid, 'shared_id' => $s->id ?? null, 'name' => $test->name, 'code' => $test->code,
                    'specialty' => $s->specialty ?? null, 'fee' => (float) $test->fee, 'is_active' => (bool) $test->is_active, 'created_by' => $user_id]);
            } elseif (! $row->is_active && $test->is_active) {
                $row->update(['is_active' => 1, 'fee' => (float) $row->fee > 0 ? $row->fee : (float) $test->fee]);
            }
            $lab_sv = ClinicServices::findBySku($bid, ClinicServices::GENERIC_SKU['lab']);
            $proc_sv = ClinicServices::generic($bid, 'procedure', $user_id);
        }

        foreach ($lines as $l) {
            $r = $l->labRequest;
            $findings = trim(implode("\n", array_filter([trim((string) $l->result_value), trim((string) $l->result_notes)])));
            $item = ['ref' => $r->ref_no, 'patient' => $r->contact_id, 'fee' => (float) $l->fee, 'invoice' => $r->transaction_id, 'findings' => $findings !== ''];
            $out['moved'][] = $item;
            if ($dry) {
                if (! isset($gone[$r->id]) && LabRequestLine::where('lab_request_id', $r->id)->where('lab_test_id', '!=', $test->id)->doesntExist()) {
                    $gone[$r->id] = true;
                    $out['deleted_requests']++;
                }
                continue;
            }
            PatientProcedure::create([
                'business_id' => $bid, 'consultation_id' => $r->consultation_id, 'visit_id' => $r->visit_id, 'contact_id' => $r->contact_id,
                'clinic_procedure_id' => $row->id, 'name' => $l->test_name, 'fee' => (float) $l->fee, 'transaction_id' => $r->transaction_id,
                'findings' => $findings !== '' ? $findings : null, 'done_by' => $l->resulted_by ?: $r->requested_by,
                'done_at' => $l->resulted_at ?: ($r->requested_at ?: $r->created_at), 'from_lab_request_id' => $r->id, 'from_lab_ref' => $r->ref_no,
            ]);
            // its bill line becomes "Procedures" (same price, same invoice: what was paid stays paid)
            if ($r->transaction_id && $lab_sv) {
                $sl = \App\TransactionSellLine::where('transaction_id', $r->transaction_id)->where('variation_id', $lab_sv->id)
                    ->where('sell_line_note', 'like', $l->test_name.' · %')->where('unit_price', (float) $l->fee)->orderBy('id')->first();
                if ($sl) {
                    // and reads as a procedure's line does: its name and the consultation (not the lab request, gone)
                    $cref = $r->consultation_id ? \App\Consultation::where('id', $r->consultation_id)->value('ref_no') : null;
                    $sl->update(['product_id' => $proc_sv->product_id, 'variation_id' => $proc_sv->id, 'sell_line_note' => self::lineNote($l->test_name, $cref)]);
                }
            }
            $l->delete();
            $left = LabRequestLine::where('lab_request_id', $r->id)->count();
            $vc = $r->transaction_id ? VisitCharge::where('business_id', $bid)->where('reference_id', $r->transaction_id)->where('charge_type', 'lab')->first() : null;
            if ($left === 0) {
                // nothing left for the lab: the request leaves the lab's list; its files go with the consultation
                if ($r->consultation_id) {
                    \App\ClinicAttachment::where('attachable_type', 'lab_request')->where('attachable_id', $r->id)->update(['attachable_type' => 'consultation', 'attachable_id' => $r->consultation_id]);
                }
                $r->delete();
                $out['deleted_requests']++;
                if ($vc) {
                    $vc->update(['charge_type' => 'procedure', 'reference_type' => 'patient_procedure', 'description' => __('procedures.bill_note', ['name' => $l->test_name])]);
                }
                if ($r->transaction_id) {
                    Transaction::where('id', $r->transaction_id)->where('additional_notes', 'like', '%'.$r->ref_no.'%')
                        // every procedure the request held, on its invoice (one request could hold two)
                        ->update(['additional_notes' => __('procedures.bill_note', ['name' => PatientProcedure::where('from_lab_request_id', $r->id)->orderBy('id')->pluck('name')->unique()->implode(', ')])]);
                }
            } elseif ($vc) {
                // the request keeps real tests: the bill index is split
                $part = min((float) $l->fee, (float) $vc->amount);
                $vc->update(['amount' => $vc->amount - $part, 'patient_owes' => max(0, $vc->patient_owes - $part)]);
                VisitCharge::create(['business_id' => $bid, 'visit_id' => $vc->visit_id, 'admission_id' => $vc->admission_id, 'contact_id' => $vc->contact_id,
                    'charge_type' => 'procedure', 'reference_id' => $vc->reference_id, 'reference_type' => 'patient_procedure',
                    'description' => __('procedures.bill_note', ['name' => $l->test_name]), 'amount' => $part, 'insurance_covered' => 0,
                    'patient_owes' => $part, 'is_paid' => $vc->is_paid, 'created_by' => $user_id]);
            }
        }

        if (! $dry) {
            // the lab no longer offers it (and the statistics no longer count it as a lab test)
            if (Schema::hasTable('health_indicator_mappings')) {
                DB::table('health_indicator_mappings')->where('business_id', $bid)->whereIn('kind', ['lab_test', 'lab_discipline'])->where('ref_id', $test->id)->delete();
            }
            $test->update(['is_active' => 0]);
            $test->delete();
        }

        return $out;
    }
}
