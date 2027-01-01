<?php

namespace App\Utils;

use App\ClinicProcedure;
use App\Contact;
use App\DentalFile;
use App\DentalItem;
use App\DentalMark;
use App\DentalWork;
use App\PatientDetail;
use App\User;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the dentist.
 *
 *  - The chart: what is seen on each tooth (dental_marks), with the numbers every dentist uses (11 to 48, milk teeth 51 to 85).
 *    Red: needs care. Blue: treated. Nothing is erased: a mark ends, and says why.
 *  - The plan (dental_items): a treatment of the clinic's price list on a tooth, in the order it will be done. It goes on the
 *    bill when the patient agrees, before or after it is done; the cashier sees it as any procedure.
 *  - What was done each day (dental_works). A root canal takes several visits: it is finished only when it is said so, and
 *    then the chart follows by itself (a tooth taken out is missing, a filled one is filled).
 *  - Before anything that bleeds or an injection: a few questions are asked once, and again after six months.
 *
 * In the menu as soon as the clinic has dental treatments with a price in "Procedures we do".
 */
class DentalCare
{
    const NEED = ['caries', 'broken', 'abscess', 'loose', 'watch'];

    const FIXED = ['filled', 'root', 'crown', 'bridge', 'implant'];

    const GONE = ['missing', 'unerupted'];

    /** States that are written on a part of the tooth. */
    const ON_SURFACE = ['caries', 'broken', 'filled'];

    /** Towards the middle, chewing side, away from the middle, cheek side, tongue side. */
    const SURFACES = ['M', 'O', 'D', 'V', 'L'];

    const HEALTH = ['bleeds', 'thinner', 'heart', 'diabetes', 'pregnant', 'numb'];

    const HEALTH_DAYS = 180;

    const NUMB = ['none', 'lido', 'lidoadr', 'arti', 'other'];

    /** Shared code => what the tooth is afterwards. Every other act leaves the chart as it is. */
    const AFTER = ['DEXT' => 'missing', 'DEXTM' => 'missing', 'DEXTS' => 'missing', 'DFILL' => 'filled', 'DFILLA' => 'filled', 'DFILLG' => 'filled', 'DROOTF' => 'root', 'DROOTP' => 'root', 'DROOTM' => 'root',
        'DPULPO' => 'root', 'DCROWN' => 'crown', 'DBRIDGE' => 'bridge', 'DIMPL' => 'implant'];

    /** Acts on the whole mouth or a jaw: one line, no tooth needed. */
    const MOUTH = ['DSCALE', 'DFLUOR', 'DPART', 'DFULL', 'DREPAIR', 'DABSC', 'DSPLINT', 'DBRACE', 'DSPACE', 'DWHITE'];

    /** The questions before care are needed first. */
    const BLEEDS = ['DEXT', 'DEXTM', 'DEXTS', 'DSCALE', 'DABSC', 'DIMPL', 'DROOTF', 'DROOTP', 'DROOTM', 'DPULPO'];

    /** What can be done on a place without a tooth. */
    const NO_TOOTH = ['DIMPL', 'DBRIDGE', 'DPART', 'DFULL', 'DREPAIR', 'DSPACE', 'DABSC', 'DXRAY'];

    const MISSED_DAYS = 60;

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('dental_works') && ClinicProcedures::available();
    }

    public static function on($business_id): bool
    {
        return self::ready() && (ActBill::offers($business_id, 'dental') || DentalMark::forBusiness($business_id)->exists());
    }

    public static function mayWork($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && $u->can('dental.work');
    }

    public static function mayLook($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u && ($u->can('dental.work') || $u->can('consultation.view_all') || $u->can('consultation.view_own') || $u->can('consultation.create'));
    }

    // ------------------------------------------------------------------ teeth

    /** The rows as they are drawn, the patient's right on the left: [upper right, upper left, lower right, lower left]. */
    public static function rows(bool $milk): array
    {
        return $milk ? [[55, 54, 53, 52, 51], [61, 62, 63, 64, 65], [85, 84, 83, 82, 81], [71, 72, 73, 74, 75]]
            : [range(18, 11), range(21, 28), range(48, 41), range(31, 38)];
    }

    public static function valid(int $t): bool
    {
        $q = intdiv($t, 10);
        $n = $t % 10;

        return ($q >= 1 && $q <= 4 && $n >= 1 && $n <= 8) || ($q >= 5 && $q <= 8 && $n >= 1 && $n <= 5);
    }

    public static function isMilk(int $t): bool
    {
        return $t > 50;
    }

    /** "Upper right, first molar": the words of a tooth, for who does not know the numbers. */
    public static function toothWords(int $t): string
    {
        $q = intdiv($t, 10);
        $n = $t % 10;
        $milk = $q > 4;

        return __('dental.q_'.($milk ? $q - 4 : $q)).', '.($milk ? __('dental.milk_'.$n) : __('dental.n_'.$n));
    }

    /** What is typed ("36, 37") => teeth, or the one that does not exist (string). */
    public static function teeth($v)
    {
        $out = [];
        foreach (preg_split('/[^0-9]+/', is_scalar($v) ? (string) $v : '', -1, PREG_SPLIT_NO_EMPTY) as $t) {
            if (strlen($t) !== 2 || ! self::valid((int) $t)) {
                return mb_substr($t, 0, 10);
            }
            $out[(int) $t] = (int) $t;
        }

        return array_slice(array_values($out), 0, 32);
    }

    /** milk | adult | both: which teeth a patient of this age has. */
    public static function sets($contact_id, Collection $marks): array
    {
        $dob = PatientDetail::where('contact_id', $contact_id)->value('date_of_birth');
        $y = $dob ? Carbon::parse($dob)->age : null;
        $milk = ($y !== null && $y < 13) || $marks->contains(fn ($m) => self::isMilk($m->tooth));
        $adult = $y === null || $y >= 5 || $marks->contains(fn ($m) => ! self::isMilk($m->tooth));

        return array_keys(array_filter(['adult' => $adult, 'milk' => $milk]));
    }

    // ------------------------------------------------------------------ the chart

    public static function marks($business_id, $contact_id): Collection
    {
        return DentalMark::forBusiness($business_id)->where('contact_id', $contact_id)->whereNull('ended_at')->orderBy('id')->get();
    }

    public static function kind(string $state): string
    {
        return in_array($state, self::NEED, true) ? 'need' : (in_array($state, self::GONE, true) ? 'gone' : 'fixed');
    }

    /** "Caries (chewing side)" */
    public static function markWords(DentalMark $m): string
    {
        return __('dental.s_'.$m->state).($m->surfaces ? ' ('.collect(str_split($m->surfaces))->map(fn ($s) => __('dental.su_'.$s))->implode(', ').')' : '');
    }

    private static function patient($business_id, $contact_id): Contact
    {
        $p = Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->findOrFail((int) $contact_id);
        if ($why = Deceased::refusal((int) $business_id, $p->id)) {
            throw new Stop($why);
        }

        return $p;
    }

    /** $in: teeth, state, surfaces[], note; act, price, price_why, step: what is planned for it at the same time. */
    public static function mark($business_id, $contact_id, array $in, User $by): string
    {
        $p = self::patient($business_id, $contact_id);
        $err = $ask = [];
        $teeth = self::teeth($in['teeth'] ?? '');
        $state = Registers::one($in, 'state', array_merge(self::NEED, self::FIXED, self::GONE));
        $act = ! empty($in['act']);
        if (is_string($teeth)) {
            $err['teeth'] = __('dental.e_tooth', ['n' => $teeth]);
        } elseif (! $teeth && $state) {
            $err['teeth'] = __('dental.e_teeth');
        }
        if (! $state && ! $act) {
            $err['state'] = __('dental.e_state');
        }
        $on = implode('', array_values(array_intersect(self::SURFACES, (array) ($in['surfaces'] ?? []))));
        $plan = null;
        if ($act && ! isset($err['teeth'])) {
            try {
                // (a tooth being said missing now has nothing left to treat but what fills the place)
                $plan = self::readPlan($business_id, $p->id, $in, $by, $state === 'missing' ? $teeth : []);
            } catch (Stop $e) {
                if ($e->ask) {
                    $ask = $e->ask;
                } else {
                    $err += $e->items ?: ['act' => $e->getMessage()];
                }
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        $live = self::marks($business_id, $p->id)->groupBy('tooth');
        if ($state && $state !== 'missing') {
            $gone = array_filter($teeth, fn ($t) => ($live[$t] ?? collect())->contains('state', 'missing'));
            if ($gone && ! in_array($state, ['implant', 'bridge'], true)) {
                $ask[] = __('dental.a_was_missing', ['n' => implode(', ', $gone)]);
            }
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return ActBill::alone($p->id, function () use ($business_id, $p, $teeth, $state, $on, $in, $by, $live, $plan) {
            foreach ($state ? $teeth : [] as $t) {
                $had = $live[$t] ?? collect();
                $same = $had->firstWhere('state', $state);
                $surf = in_array($state, self::ON_SURFACE, true) ? $on : '';
                if ($same) {
                    $same->update(['surfaces' => $surf ?: $same->surfaces, 'note' => Registers::text($in, 'note', 190) ?: $same->note]);
                    continue;
                }
                foreach ($had as $m) {
                    if ($state === 'missing' || in_array($m->state, self::GONE, true)) {
                        self::end($m, 'over', $by->id);
                    }
                }
                DentalMark::create(['business_id' => $business_id, 'contact_id' => $p->id, 'tooth' => $t, 'state' => $state, 'surfaces' => $surf ?: null, 'note' => Registers::text($in, 'note', 190), 'created_by' => $by->id]);
            }
            if ($plan) {
                self::savePlan($business_id, $p->id, $plan, $by);
            }

            return __($plan ? ($state ? 'dental.ok_mark_plan' : 'dental.ok_plan') : 'dental.ok_mark');
        });
    }

    private static function end(DentalMark $m, string $why, $user_id, $item_id = null): void
    {
        $m->update(['ended_at' => now(), 'ended_by' => $user_id, 'ended_why' => $why, 'ended_item_id' => $item_id]);
    }

    /** No longer so, or written by mistake. */
    public static function unmark($business_id, $contact_id, $id, string $why, User $by): void
    {
        $m = DentalMark::forBusiness($business_id)->where('contact_id', $contact_id)->whereNull('ended_at')->findOrFail((int) $id);
        self::end($m, $why === 'mistake' ? 'mistake' : 'over', $by->id);
    }

    // ------------------------------------------------------------------ the plan

    public static function code(ClinicProcedure $a): string
    {
        static $codes = null;
        $codes ??= DB::table('shared_procedures')->where('specialty', 'dental')->pluck('code', 'id')->all();

        return $a->shared_id ? (string) ($codes[$a->shared_id] ?? '') : '';
    }

    private static function readPlan($business_id, $contact_id, array $in, User $by, array $going = []): array
    {
        $err = [];
        $teeth = self::teeth($in['teeth'] ?? '');
        $a = ClinicProcedure::forBusiness($business_id)->where('is_active', 1)->where('specialty', 'dental')->find((int) ($in['act'] ?? 0));
        if (! $a) {
            throw Stop::items(['act' => __('dental.e_act')]);
        }
        if (is_string($teeth)) {
            throw Stop::items(['teeth' => __('dental.e_tooth', ['n' => $teeth])]);
        }
        $code = self::code($a);
        if (! $teeth && $code !== '' && ! in_array($code, self::MOUTH, true)) {
            $err['teeth'] = __('dental.e_teeth');
        }
        $price = null;
        if (trim((string) ($in['price'] ?? '')) !== '') {
            $v = ActBill::price($in['price']);
            if ($v === null) {
                $err['price'] = __('dental.e_price');
            } elseif (abs($v - (float) $a->fee) >= 0.01) {
                $why = Registers::text($in, 'price_why', 190);
                if (! PatientPrice::canSet($by)) {
                    $err['price'] = __('dental.e_price_who');
                } elseif (mb_strlen((string) $why) < 3) {
                    $err['price_why'] = __('dental.e_price_why');
                } else {
                    $price = [$v, $why];
                }
            }
        }
        if ($teeth && $code !== '' && ! in_array($code, self::NO_TOOTH, true)) {
            $gone = self::marks($business_id, $contact_id)->where('state', 'missing')->pluck('tooth')->merge($going)->unique()->intersect($teeth);
            if ($gone->isNotEmpty()) {
                $err['teeth'] = __('dental.e_gone', ['n' => $gone->implode(', ')]);
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        // one line for each tooth, each with its price; an act on the mouth is one line with the teeth it is for
        $lines = ! $teeth ? [null] : (in_array($code, self::MOUTH, true) ? [implode(', ', $teeth)] : array_map('strval', $teeth));
        if (empty($in['sure'])) {
            $twice = self::items($business_id, $contact_id)->filter(fn ($i) => self::open($i) && (int) $i->clinic_procedure_id === (int) $a->id && in_array($i->teeth, $lines, true));
            if ($twice->isNotEmpty()) {
                throw Stop::ask([__('dental.a_twice', ['act' => self::itemWords($twice->first())])]);
            }
        }

        return ['act' => $a, 'lines' => $lines, 'price' => $price, 'step' => (int) (Registers::one($in, 'step', ['1', '2', '3']) ?: 2), 'note' => Registers::text($in, 'plan_note', 190)];
    }

    private static function savePlan($business_id, $contact_id, array $plan, User $by): array
    {
        return array_map(fn ($t) => DentalItem::create(['business_id' => $business_id, 'contact_id' => $contact_id, 'clinic_procedure_id' => $plan['act']->id, 'teeth' => $t, 'step' => $plan['step'],
            'price' => $plan['price'] ? $plan['price'][0] : (float) $plan['act']->fee, 'price_why' => $plan['price'][1] ?? null, 'note' => $plan['note'], 'created_by' => $by->id]), $plan['lines']);
    }

    /** Every line of a patient's plan. A treatment said done elsewhere (in the consultation, on the visit) is done here too. */
    public static function items($business_id, $contact_id): Collection
    {
        self::settle($business_id, $contact_id);

        return DentalItem::forBusiness($business_id)->where('contact_id', $contact_id)->with(['act', 'procedure.transaction', 'works.by'])->orderBy('step')->orderBy('id')->get();
    }

    private static function settle($business_id, $contact_id = null): void
    {
        foreach (DentalItem::forBusiness($business_id)->when($contact_id, fn ($q) => $q->where('contact_id', $contact_id))->whereNull('done_at')->whereNull('dropped_at')->whereNotNull('patient_procedure_id')
            ->whereHas('procedure', fn ($q) => $q->whereNotNull('done_at')->whereNull('struck_at'))->with(['procedure', 'act'])->get() as $i) {
            DB::transaction(function () use ($i) {
                $i->update(['done_at' => $i->procedure->done_at, 'done_by' => $i->procedure->done_by]);
                self::follow($i, self::AFTER[self::code($i->act)] ?? null, $i->done_by);
            });
        }
    }

    public static function open(DentalItem $i): bool
    {
        return ! $i->done_at && ! $i->dropped_at;
    }

    public static function pay(DentalItem $i): string
    {
        return ActBill::pay($i->procedure);
    }

    public static function itemWords(DentalItem $i): string
    {
        return ClinicProcedures::displayName($i->act).($i->teeth ? ' ('.$i->teeth.')' : '');
    }

    private static function item($business_id, $contact_id, $id): DentalItem
    {
        return DentalItem::forBusiness($business_id)->where('contact_id', $contact_id)->with(['act', 'procedure.transaction'])->findOrFail((int) $id);
    }

    /** The patient agrees: these lines go on the bill. */
    public static function bill($business_id, $contact_id, array $ids, User $by): int
    {
        $p = self::patient($business_id, $contact_id);
        $ids = array_filter(array_map('intval', $ids));
        if (! $ids) {
            throw Stop::items(['items' => __('dental.e_pick')]);
        }

        return ActBill::alone($p->id, function () use ($business_id, $p, $ids, $by) {
            $n = 0;
            foreach (self::items($business_id, $p->id)->whereIn('id', $ids) as $i) {
                if ($i->dropped_at || self::pay($i) !== 'none') {
                    continue;
                }
                self::charge($i, $by, (bool) $i->done_at);
                $n++;
            }
            if (! $n) {
                throw new Stop(__('dental.e_billed'));
            }

            return $n;
        });
    }

    private static function charge(DentalItem $i, User $by, bool $done, ?string $findings = null): void
    {
        if ($i->procedure && ! $i->procedure->struck_at) {
            ActBill::off($i->procedure, __('procedures.refunded_reason'), $by->id);   // (its money went back: a new bill)
        }
        $price = abs($i->price - (float) $i->act->fee) >= 0.01 ? [$i->price, $i->price_why ?: __('dental.price_then')] : null;
        $x = ActBill::bill($i->act, $i->contact_id, $by->id, $done, $i->teeth, 1, $price, $findings);
        $i->update(['patient_procedure_id' => $x->id]);
        $i->setRelation('procedure', $x);
    }

    /** Not wanted any more: off the plan, and off the bill when nothing was paid. */
    public static function drop($business_id, $contact_id, $id, array $in, User $by): void
    {
        $i = self::item($business_id, $contact_id, $id);
        $why = Registers::text($in, 'why_drop', 190);
        if (mb_strlen((string) $why) < 3) {
            throw Stop::items(['why_drop' => __('dental.e_why')]);
        }
        if (! self::open($i)) {
            throw new Stop(__('dental.e_over'));
        }
        ActBill::alone($i->contact_id, function () use ($i, $why, $by) {
            ActBill::off($i->procedure, $why, $by->id);
            $i->update(['dropped_at' => now(), 'dropped_by' => $by->id, 'dropped_why' => $why]);
        });
    }

    // ------------------------------------------------------------------ before care

    public static function file($business_id, $contact_id): DentalFile
    {
        return DentalFile::forBusiness($business_id)->where('contact_id', $contact_id)->first() ?: new DentalFile(['business_id' => $business_id, 'contact_id' => $contact_id]);
    }

    /** The questions that are asked to this patient (pregnant: a woman who can be). */
    public static function questions($contact_id): array
    {
        $d = PatientDetail::where('contact_id', $contact_id)->first();
        $y = $d && $d->date_of_birth ? Carbon::parse($d->date_of_birth)->age : 30;

        return array_values(array_filter(self::HEALTH, fn ($k) => $k !== 'pregnant' || ($d && $d->sex === 'F' && $y >= 11 && $y <= 55)));
    }

    public static function asked(DentalFile $f): bool
    {
        return $f->health_at && $f->health_at->gte(now()->subDays(self::HEALTH_DAYS));
    }

    public static function health($business_id, $contact_id, array $in, User $by): void
    {
        $p = self::patient($business_id, $contact_id);
        $err = $a = [];
        foreach (self::questions($p->id) as $k) {
            $a[$k] = Registers::one($in, 'h_'.$k, ['no', 'yes']);
            if (! $a[$k]) {
                $err['h_'.$k] = __('theatre.e_answer');
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        self::file($business_id, $p->id)->fill(['health' => $a, 'health_note' => Registers::text($in, 'health_note', 300), 'health_at' => now(), 'health_by' => $by->id])->save();
    }

    /** What to be careful about: [words]. */
    public static function risks(DentalFile $f): array
    {
        return array_values(array_map(fn ($k) => __('dental.r_'.$k), array_keys(array_filter((array) $f->health, fn ($v) => $v === 'yes'))));
    }

    /** Last pressure of today or yesterday, when it is too high for an extraction. */
    private static function pressure($business_id, $contact_id): ?string
    {
        $v = \App\Visit::where('business_id', $business_id)->where('contact_id', $contact_id)->whereNotNull('vitals_bp_systolic')->where('visit_date', '>=', today()->subDay()->toDateString())->orderByDesc('id')->first();

        return $v && ($v->vitals_bp_systolic >= 180 || $v->vitals_bp_diastolic >= 110) ? $v->vitals_bp_systolic.'/'.$v->vitals_bp_diastolic : null;
    }

    // ------------------------------------------------------------------ what was done today

    /** $in: item (a line of the plan, or "note"), did, numb, numb_n, finished (yes | no), after, next_on, next_why, sure, why. */
    public static function work($business_id, $contact_id, array $in, User $by): string
    {
        $p = self::patient($business_id, $contact_id);

        return ActBill::alone($p->id, function () use ($business_id, $p, $in, $by) {
            $err = $ask = [];
            $file = self::file($business_id, $p->id);
            $live = self::marks($business_id, $p->id);
            $did = Registers::text($in, 'did', 2000);
            $i = null;
            if (($in['item'] ?? '') !== 'note') {
                $i = self::items($business_id, $p->id)->filter(fn ($x) => self::open($x))->firstWhere('id', (int) ($in['item'] ?? 0));
                if (! $i) {
                    $err['item'] = __('dental.e_what');
                }
            } elseif (! $did) {
                $err['did'] = __('dental.e_did');
            }
            $end = $i ? Registers::one($in, 'finished', ['yes', 'no']) : 'no';
            if (! $end) {
                $err['finished'] = __('theatre.e_answer');
            }
            $numb = Registers::one($in, 'numb', self::NUMB) ?: 'none';
            $n = $numb === 'none' ? null : ActBill::num($in, 'numb_n', 0.5, 12, $err, __('dental.f_numb_n'), 1);
            $next = null;
            if (trim((string) ($in['next_on'] ?? '')) !== '') {
                $next = BloodBank::date($in['next_on']);
                if (! $next || $next->lte(today()) || $next->gt(today()->addYear())) {
                    $err['next_on'] = __('dental.e_next');
                }
            }
            $code = $i ? self::code($i->act) : '';
            $bleeds = in_array($code, self::BLEEDS, true) || $numb !== 'none';
            if ($i && $bleeds && ! self::asked($file)) {
                $err['item'] = __('dental.e_health');
            }
            $teeth = $i ? (array) self::teeth($i->teeth) : [];
            if ($i && $teeth && $code !== '' && ! in_array($code, self::NO_TOOTH, true) && ($gone = $live->where('state', 'missing')->pluck('tooth')->intersect($teeth))->isNotEmpty()) {
                $err['item'] = __('dental.e_gone', ['n' => $gone->implode(', ')]);
            }
            if ($err) {
                throw Stop::items($err);
            }
            $after = $i && $end === 'yes' && $teeth ? (self::AFTER[$code] ?? ($code === '' ? Registers::one($in, 'after', array_merge(self::FIXED, ['missing'])) : null)) : null;
            if ($bleeds) {
                if ($r = self::risks($file)) {
                    $ask[] = __('dental.a_risk', ['what' => implode(', ', $r)]);
                }
                if ($bp = self::pressure($business_id, $p->id)) {
                    $ask[] = __('dental.a_bp', ['bp' => $bp]);
                }
                $al = ClinicAllergies::summary($p->patientDetails);
                if ($numb !== 'none' && preg_match('/caine|xylo|an(a)?esth/i', (string) $al['text'])) {
                    $ask[] = __('dental.a_allergy', ['what' => $al['text']]);
                }
            }
            $why = (bool) $ask;
            if ($i && ActBill::unpaidFirst($business_id, self::pay($i))) {
                $ask[] = __('dental.a_unpaid');
            }
            if ($after === 'missing') {
                $ask[] = __('dental.a_out', ['n' => implode(', ', $teeth), 'words' => implode('; ', array_map([self::class, 'toothWords'], $teeth))]);
            }
            if ($ask && empty($in['sure'])) {
                throw Stop::ask($ask, $why);
            }
            if ($why && mb_strlen((string) Registers::text($in, 'why', 180)) < 3) {
                throw Stop::ask($ask, true);
            }
            $w = DentalWork::create(['business_id' => $business_id, 'contact_id' => $p->id, 'item_id' => optional($i)->id, 'worked_at' => now(), 'worked_by' => $by->id, 'did' => $did, 'numb' => $numb, 'numb_n' => $n,
                'finished' => $i && $end === 'yes', 'after' => $after, 'why_anyway' => $why ? Registers::text($in, 'why', 180) : null]);
            if ($w->finished) {
                $i->update(['done_at' => now(), 'done_by' => $by->id]);
                if (self::pay($i) === 'none') {
                    self::charge($i, $by, true, $did);
                } else {
                    $i->procedure->update(['done_at' => now(), 'done_by' => $by->id, 'findings' => $did ?: $i->procedure->findings, 'visit_id' => optional(ActBill::visit($business_id, $p->id))->id ?: $i->procedure->visit_id]);
                }
                self::follow($i, $after, $by->id);
            }
            // came today: no longer expected
            $file->fill(['next_on' => $next ?: ($file->next_on && $file->next_on->gt(today()) ? $file->next_on : null)]);
            $file->next_why = $file->next_on ? ($next ? Registers::text($in, 'next_why', 150) : $file->next_why) : null;
            $file->save();

            return __($w->finished ? (self::pay($i) === 'due' ? 'dental.ok_done_due' : 'dental.ok_done') : 'dental.ok_work');
        });
    }

    /** The chart after a treatment is finished. */
    private static function follow(DentalItem $i, ?string $after, $user_id): void
    {
        $teeth = self::teeth($i->teeth);
        if (! $after || ! is_array($teeth)) {
            return;
        }
        foreach ($teeth as $t) {
            foreach (DentalMark::forBusiness($i->business_id)->where('contact_id', $i->contact_id)->where('tooth', $t)->whereNull('ended_at')->get() as $m) {
                if ($after === 'missing' || in_array($m->state, self::NEED, true) || in_array($m->state, self::GONE, true) || $m->state === $after) {
                    self::end($m, 'treated', $user_id, $i->id);
                }
            }
            DentalMark::create(['business_id' => $i->business_id, 'contact_id' => $i->contact_id, 'tooth' => $t, 'state' => $after, 'item_id' => $i->id, 'created_by' => $user_id]);
        }
    }

    public static function works($business_id, $contact_id): Collection
    {
        return DentalWork::forBusiness($business_id)->where('contact_id', $contact_id)->with(['by', 'item.act'])->orderByDesc('worked_at')->orderByDesc('id')->get();
    }

    public static function mayStrike(DentalWork $w, $u = null): bool
    {
        return ! $w->struck_at && ActBill::mayStrike($w->worked_by, $w->created_at, $u ?: auth()->user());
    }

    /** Written by mistake: the treatment is to be done again, the chart is as before. The bill stays, for the cashier or the plan. */
    public static function strike($business_id, $contact_id, $id, array $in, User $by): void
    {
        $w = DentalWork::forBusiness($business_id)->where('contact_id', $contact_id)->findOrFail((int) $id);
        $why = Registers::text($in, 'why_strike', 190);
        if (mb_strlen((string) $why) < 3) {
            throw Stop::items(['why_strike' => __('dental.e_why')]);
        }
        if (! self::mayStrike($w, $by)) {
            throw new Stop(__('dental.e_strike_who'));
        }
        ActBill::alone($w->contact_id, function () use ($w, $why, $by) {
            $w->update(['struck_at' => now(), 'struck_by' => $by->id, 'struck_why' => $why]);
            $i = $w->finished && $w->item_id ? self::item($w->business_id, $w->contact_id, $w->item_id) : null;
            if (! $i || ! $i->done_at) {
                return;
            }
            $i->update(['done_at' => null, 'done_by' => null]);
            if ($i->procedure && ! $i->procedure->struck_at) {
                $i->procedure->update(['done_at' => null, 'done_by' => null, 'visit_id' => null, 'booked_at' => $i->procedure->booked_at ?: $i->procedure->created_at, 'booked_by' => $i->procedure->booked_by ?: $by->id]);
            }
            DentalMark::where('item_id', $i->id)->whereNull('ended_at')->get()->each(fn ($m) => self::end($m, 'mistake', $by->id));
            DentalMark::where('ended_item_id', $i->id)->get()->each(fn ($m) => $m->update(['ended_at' => null, 'ended_by' => null, 'ended_why' => null, 'ended_item_id' => null]));
        });
    }

    // ------------------------------------------------------------------ who is to come

    public static function next($business_id, $contact_id, array $in): void
    {
        $f = self::file($business_id, self::patient($business_id, $contact_id)->id);
        $d = trim((string) ($in['next_on'] ?? '')) === '' ? null : BloodBank::date($in['next_on']);
        if (trim((string) ($in['next_on'] ?? '')) !== '' && (! $d || $d->lt(today()) || $d->gt(today()->addYear()))) {
            throw Stop::items(['next_on' => __('dental.e_next')]);
        }
        $f->fill(['next_on' => $d, 'next_why' => $d ? Registers::text($in, 'next_why', 150) : null])->save();
    }

    private static function alive($q)
    {
        return $q->whereHas('patient', fn ($w) => $w->whereDoesntHave('patientDetails', fn ($d) => $d->whereNotNull('deceased_at')));
    }

    public static function today($business_id): Collection
    {
        return self::alive(DentalFile::forBusiness($business_id)->whereDate('next_on', today()->toDateString()))->with('patient.patientDetails')->get();
    }

    public static function missed($business_id): Collection
    {
        return self::alive(DentalFile::forBusiness($business_id)->whereBetween('next_on', [today()->subDays(self::MISSED_DAYS)->toDateString(), today()->subDay()->toDateString()]))->with('patient.patientDetails')->orderByDesc('next_on')->get();
    }

    /** Patients with something still to be done: [patient, n, first line, paid]. Those who paid first. */
    public static function waiting($business_id, int $limit = 60): Collection
    {
        self::settle($business_id);

        return DentalItem::forBusiness($business_id)->whereNull('done_at')->whereNull('dropped_at')->where('created_at', '>=', now()->subYear())->whereHas('patient', fn ($w) => $w->whereDoesntHave('patientDetails', fn ($d) => $d->whereNotNull('deceased_at')))
            ->with(['patient.patientDetails', 'act', 'procedure.transaction'])->orderBy('step')->orderBy('id')->get()->groupBy('contact_id')
            ->map(fn ($l) => ['patient' => $l[0]->patient, 'n' => $l->count(), 'what' => $l->take(3)->map(fn ($i) => self::itemWords($i))->implode(', '), 'paid' => $l->contains(fn ($i) => in_array(self::pay($i), ['paid', 'partial'], true)), 'at' => $l->max('created_at')])
            ->sortByDesc(fn ($x) => ($x['paid'] ? '1' : '0').$x['at'])->values()->take($limit);
    }

    public static function reminder(DentalFile $f, string $clinic): ?string
    {
        return $f->patient && $f->patient->mobile && $f->next_on ? SpecialistGuides::whatsapp($f->patient->mobile, __($f->next_on->lt(today()) ? 'dental.wa_missed' : 'dental.wa_next', ['name' => ClinicFamily::firstName($f->patient->name), 'clinic' => $clinic, 'date' => $f->next_on->format('d/m/Y')])) : null;
    }

    public static function alerts($business_id, User $user): array
    {
        if (! self::mayWork($user)) {
            return [];
        }
        $out = [];
        // only for who works there: the doctors of other services are not called
        if (! DentalWork::forBusiness($business_id)->where('worked_by', $user->id)->exists()) {
            return [];
        }
        if ($n = self::today($business_id)->count()) {
            $out[] = ['key' => 'dent'.today()->format('md').$n, 'urgent' => false, 'url' => url('dental'), 'title' => trans_choice('dental.al_today', $n, ['n' => $n])];
        }
        if ($n = self::missed($business_id)->where('next_on', '>=', today()->subDays(7))->count()) {
            $out[] = ['key' => 'dentm'.$n, 'urgent' => false, 'url' => url('dental').'#missed', 'title' => trans_choice('dental.al_missed', $n, ['n' => $n])];
        }

        return $out;
    }

    // ------------------------------------------------------------------ the numbers

    public static function figures($business_id, Carbon $from, Carbon $to): array
    {
        self::settle($business_id);
        $r = [$from->copy()->startOfDay(), $to->copy()->endOfDay()];
        $w = DentalWork::forBusiness($business_id)->whereNull('struck_at')->whereBetween('worked_at', $r)->get();
        $done = DentalItem::forBusiness($business_id)->whereBetween('done_at', $r)->with(['act', 'procedure.transaction'])->get();
        $firsts = $w->pluck('contact_id')->unique();
        $old = DentalWork::forBusiness($business_id)->whereNull('struck_at')->where('worked_at', '<', $r[0])->whereIn('contact_id', $firsts)->distinct()->pluck('contact_id');
        $out = fn ($milk) => $done->filter(fn ($i) => (self::AFTER[self::code($i->act)] ?? '') === 'missing')->sum(fn ($i) => count(array_filter((array) self::teeth($i->teeth), fn ($t) => self::isMilk($t) === $milk)));

        return ['patients' => $firsts->count(), 'new' => $firsts->diff($old)->count(), 'visits' => $w->unique(fn ($x) => $x->contact_id.$x->worked_at->toDateString())->count(), 'out' => $out(false), 'out_milk' => $out(true), 'numb' => (float) $w->sum('numb_n'),
            'acts' => $done->groupBy('clinic_procedure_id')->map(fn ($l) => ['name' => ClinicProcedures::displayName($l[0]->act), 'n' => $l->count(), 'amount' => $l->filter(fn ($i) => self::pay($i) !== 'none')->sum('price')])->sortByDesc('n')->values()->all(),
            'by' => $done->groupBy('done_by')->map(fn ($l, $u) => ['name' => trim((string) optional(User::find($u))->user_full_name), 'n' => $l->count()])->sortByDesc('n')->values()->all()];
    }
}
