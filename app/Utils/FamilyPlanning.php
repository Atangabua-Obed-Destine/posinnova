<?php

namespace App\Utils;

use App\Contact;
use App\DeliveryRecord;
use App\FpVisit;
use App\User;
use App\WardStockMove;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: the family planning clinic.
 *
 * A visit starts a method, re-supplies it (pills, a re-injection, condoms), checks it, removes it (implant, IUD),
 * stops it, or is advice only. Before a method is started the client is screened: pregnancy ruled out (the WHO
 * checklist or a test), blood pressure, breastfeeding and weeks since a birth, and the main conditions of the WHO
 * medical eligibility criteria (2015): a "category 4" condition refuses the method, a "category 3" one is asked first.
 *
 * From the visits each client's state is kept in fp_clients: the method in use, the next appointment (pills run out,
 * the next injection, the IUD check), when an implant or an IUD must come out. The board lists who comes this week,
 * who is late (still within the grace time of the method), who is lost to follow-up, whose implant or IUD is due out,
 * and mothers who chose a method in the care after birth that is not yet recorded here.
 *
 * Reminders by WhatsApp never say what the appointment is for: her phone may be read by someone else.
 */
class FamilyPlanning
{
    /**
     * group; unit (what qty counts) with max/default; days per unit (pills) or every (injections, days); years (implant, IUD);
     * grace: days late still within the method's protection; cyp: couple-years of protection per unit (USAID factors);
     * preg_first: pregnancy ruled out before it is started. men: may be given to a man.
     */
    const METHODS = [
        'coc' => ['group' => 'pill', 'unit' => 'cycle', 'max' => 13, 'default' => 3, 'days' => 28, 'grace' => 7, 'preg_first' => true, 'cyp' => 1 / 15],
        'pop' => ['group' => 'pill', 'unit' => 'cycle', 'max' => 13, 'default' => 3, 'days' => 28, 'grace' => 7, 'preg_first' => true, 'cyp' => 1 / 15],
        'dmpa_im' => ['group' => 'injection', 'unit' => 'dose', 'max' => 1, 'default' => 1, 'every' => 91, 'grace' => 28, 'preg_first' => true, 'cyp' => 0.25],
        'dmpa_sc' => ['group' => 'injection', 'unit' => 'dose', 'max' => 4, 'default' => 1, 'every' => 91, 'grace' => 28, 'preg_first' => true, 'cyp' => 0.25],
        'net_en' => ['group' => 'injection', 'unit' => 'dose', 'max' => 1, 'default' => 1, 'every' => 56, 'grace' => 14, 'preg_first' => true, 'cyp' => 1 / 6],
        'implant_3' => ['group' => 'implant', 'years' => 3, 'preg_first' => true, 'cyp' => 2.5],
        'implant_5' => ['group' => 'implant', 'years' => 5, 'preg_first' => true, 'cyp' => 3.8],
        'iud' => ['group' => 'iud', 'years' => 12, 'check' => 42, 'preg_first' => true, 'cyp' => 4.6],
        'condom_m' => ['group' => 'barrier', 'unit' => 'piece', 'max' => 500, 'default' => 30, 'come' => 90, 'grace' => 30, 'cyp' => 1 / 120, 'men' => true],
        'condom_f' => ['group' => 'barrier', 'unit' => 'piece', 'max' => 200, 'default' => 10, 'come' => 90, 'grace' => 30, 'cyp' => 1 / 120],
        'lam' => ['group' => 'natural', 'cyp' => 0.25],
        'sdm' => ['group' => 'natural', 'cyp' => 1.5],
        'ecp' => ['group' => 'emergency', 'unit' => 'dose', 'max' => 2, 'default' => 1, 'cyp' => 1 / 20],
        'tubal' => ['group' => 'permanent', 'cyp' => 10, 'preg_first' => true],
        'vasectomy' => ['group' => 'permanent', 'cyp' => 10, 'men' => true, 'only_men' => true],
    ];

    const GROUPS = ['pill', 'injection', 'implant', 'iud', 'barrier', 'natural', 'emergency', 'permanent'];

    const ACTIONS = ['start', 'resupply', 'check', 'remove', 'stop', 'counsel'];

    const PREG = ['checklist', 'test_neg', 'not_sure', 'pregnant'];

    const CONDITIONS = ['migraine_aura', 'clot', 'heart_stroke', 'breast_cancer', 'liver', 'diabetes_comp', 'bleeding', 'pid', 'sepsis', 'smoker', 'enzyme_meds'];

    const SIDE = ['none', 'spotting', 'no_periods', 'heavy_bleeding', 'headache', 'weight', 'mood', 'pain', 'other'];

    const REASONS = ['wants_child', 'side_effects', 'partner', 'expired', 'switch', 'menopause', 'other'];

    const END = ['moved', 'elsewhere', 'died', 'other'];

    /** "comes this week" */
    const SOON = 7;

    /** lost to follow-up: listed until a year after the date */
    const LOST_DAYS = 365;

    /** implant/IUD: listed from 60 days before it must come out, until two years after */
    const REMOVE_AHEAD = 60;

    // ------------------------------------------------------------------ who, where

    public static function ready(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('fp_visits');
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'maternity');
    }

    public static function mayRecord($user): bool
    {
        return (bool) $user && ($user->can('delivery.record') || $user->can('antenatal.create') || $user->can('consultation.create'));
    }

    public static function mayView($user): bool
    {
        return self::mayRecord($user) || ((bool) $user && $user->can('antenatal.view'));
    }

    /** The reminders in the bubble: the maternity staff (doctors see the board, not the reminders). */
    public static function mayRemind($user): bool
    {
        return (bool) $user && ($user->can('delivery.record') || $user->can('antenatal.create'));
    }

    public static function mayManage($user): bool
    {
        return (bool) $user && ($user->can('ward.manage') || $user->can('business_settings.access'));
    }

    public static function unit(string $method): ?string
    {
        return self::METHODS[$method]['unit'] ?? null;
    }

    public static function group(?string $method): ?string
    {
        return $method ? (self::METHODS[$method]['group'] ?? null) : null;
    }

    public static function isLarc(?string $method): bool
    {
        return in_array(self::group($method), ['implant', 'iud'], true);
    }

    /** "Depo-Provera (injection, 3 months)" */
    public static function label(?string $method): string
    {
        return $method ? __('fp.m_'.$method) : '';
    }

    // ------------------------------------------------------------------ the client

    public static function visits($business_id, $contact_id)
    {
        return FpVisit::where('business_id', $business_id)->where('contact_id', $contact_id)->with(['recordedBy', 'struckBy'])
            ->orderBy('visit_at')->orderBy('id')->get();
    }

    public static function live($visits)
    {
        return collect($visits)->filter(fn ($v) => ! $v->struck_at)->values();
    }

    /** Where she stands after these visits (oldest first). */
    public static function compute($live): array
    {
        $s = ['method' => null, 'since' => null, 'next_due' => null, 'removal_due' => null, 'status' => 'none', 'last' => null];
        foreach ($live as $v) {
            $s['last'] = $v->visit_at;
            switch ($v->action) {
                case 'start':
                    if ($v->method === 'ecp') {
                        if (! $s['method']) {
                            $s['next_due'] = $v->next_due;
                        }
                        break;
                    }
                    $s = array_merge($s, ['method' => $v->method, 'since' => $v->visit_at->copy()->startOfDay(), 'next_due' => $v->next_due, 'removal_due' => $v->removal_due, 'status' => 'active']);
                    break;
                case 'resupply':
                    if (! $s['method']) { // began elsewhere: her first visit here
                        $s = array_merge($s, ['method' => $v->method, 'since' => $v->visit_at->copy()->startOfDay(), 'status' => 'active', 'removal_due' => $v->removal_due]);
                    }
                    $s['next_due'] = $v->next_due;
                    break;
                case 'check':
                    if ($v->next_due || self::group($s['method']) === 'iud') {
                        $s['next_due'] = $v->next_due;
                    }
                    break;
                case 'remove':
                case 'stop':
                    $s = array_merge($s, ['method' => null, 'since' => null, 'next_due' => $v->next_due, 'removal_due' => null, 'status' => 'stopped']);
                    break;
                case 'counsel':
                    if ($v->next_due) {
                        $s['next_due'] = $v->next_due;
                    }
                    break;
            }
        }

        return $s;
    }

    /** Keeps fp_clients up to date; a visit after the follow-up was ended brings her back. */
    public static function refresh($business_id, $contact_id): void
    {
        $live = self::live(self::visits($business_id, $contact_id));
        $s = self::compute($live);
        $row = DB::table('fp_clients')->where('business_id', $business_id)->where('contact_id', $contact_id)->first();
        $vals = ['method' => $s['method'], 'method_since' => optional($s['since'])->toDateString(), 'next_due' => optional($s['next_due'])->toDateString(),
            'removal_due' => optional($s['removal_due'])->toDateString(), 'status' => $s['status'] === 'active' ? 'active' : 'stopped',
            'last_visit_at' => $s['last'], 'updated_at' => now()];
        if ($row && $row->ended_at && $s['last'] && $s['last']->gte(Carbon::parse($row->ended_at)->startOfSecond())) {
            $vals += ['ended_at' => null, 'end_reason' => null, 'end_note' => null, 'ended_by' => null];
        }
        if ($row) {
            DB::table('fp_clients')->where('id', $row->id)->update($vals);
        } elseif ($live->isNotEmpty()) {
            DB::table('fp_clients')->insert($vals + ['business_id' => $business_id, 'contact_id' => $contact_id, 'created_at' => now()]);
        }
    }

    public static function client($business_id, $contact_id)
    {
        return DB::table('fp_clients')->where('business_id', $business_id)->where('contact_id', $contact_id)->first();
    }

    /**
     * How her next appointment stands today: upcoming | soon | late (within the grace time) | lost | null.
     * Returns ['state', 'days' (to the date, negative once passed), 'date'].
     */
    public static function dueState($client, ?Carbon $today = null): ?array
    {
        if (! $client || ! $client->next_due || $client->ended_at) {
            return null;
        }
        $today = ($today ?: today())->copy()->startOfDay();
        $date = Carbon::parse($client->next_due)->startOfDay();
        $days = (int) round(($date->getTimestamp() - $today->getTimestamp()) / 86400);
        $grace = (int) (self::METHODS[$client->method]['grace'] ?? 14);
        $state = $days > self::SOON ? 'upcoming' : ($days >= 0 ? 'soon' : ($days >= -$grace ? 'late' : ($days >= -self::LOST_DAYS ? 'lost' : null)));

        return $state ? ['state' => $state, 'days' => $days, 'date' => $date] : null;
    }

    /** Implant/IUD to take out: ['days', 'date'] from 60 days before until two years after. */
    public static function removalState($client, ?Carbon $today = null): ?array
    {
        if (! $client || ! $client->removal_due || $client->ended_at || $client->status !== 'active') {
            return null;
        }
        $today = ($today ?: today())->copy()->startOfDay();
        $date = Carbon::parse($client->removal_due)->startOfDay();
        $days = (int) round(($date->getTimestamp() - $today->getTimestamp()) / 86400);

        return $days <= self::REMOVE_AHEAD && $days >= -730 ? ['days' => $days, 'date' => $date] : null;
    }

    /** Her last birth here (before $at). */
    public static function lastBirth($business_id, $contact_id, ?Carbon $at = null): ?DeliveryRecord
    {
        $at = $at ?: now();

        return DeliveryRecord::where('business_id', $business_id)->where('mother_contact_id', $contact_id)->where('delivery_date', '<=', $at)
            ->orderByDesc('delivery_date')->first();
    }

    /** first (never used a modern method) | new_here (used one elsewhere) | continuing */
    public static function kind($business_id, $contact_id, $usedBefore, ?int $except = null): string
    {
        $here = FpVisit::where('business_id', $business_id)->where('contact_id', $contact_id)->whereNull('struck_at')
            ->whereIn('action', ['start', 'resupply'])->where('method', '!=', 'ecp')->when($except, fn ($q) => $q->where('id', '!=', $except))->exists();
        if ($here) {
            return 'continuing';
        }

        return $usedBefore ? 'new_here' : 'first';
    }

    // ------------------------------------------------------------------ reading a form

    /** [values, error]. Flat fields (the "looks unusual" window carries only flat fields). */
    public static function read(array $in): array
    {
        $num = fn ($k) => isset($in[$k]) && trim((string) $in[$k]) !== '' ? str_replace(',', '.', trim((string) $in[$k])) : null;
        $v = ['action' => (string) ($in['action'] ?? '')];
        if (! in_array($v['action'], self::ACTIONS, true)) {
            return [$v, __('fp.err_action')];
        }
        $m = (string) ($in['method'] ?? '');
        $v['method'] = isset(self::METHODS[$m]) ? $m : null;
        if ($m !== '' && ! $v['method']) {
            return [$v, __('fp.err_method')];
        }
        $q = $num('qty');
        if ($q !== null) {
            if (! is_numeric($q) || (float) $q <= 0) {
                return [$v, __('fp.err_qty')];
            }
            $v['qty'] = (float) $q;
        }
        foreach (['bp_systolic' => [60, 260], 'bp_diastolic' => [30, 180], 'weight' => [20, 250], 'weeks_pp' => [0, 520]] as $k => [$lo, $hi]) {
            $x = $num($k);
            if ($x === null) {
                continue;
            }
            if (! is_numeric($x) || (float) $x < $lo || (float) $x > $hi) {
                return [$v, __('fp.err_range', ['what' => __('fp.f_'.$k), 'min' => $lo, 'max' => $hi])];
            }
            $v[$k] = $k === 'weight' ? round((float) $x, 1) : (int) round((float) $x);
        }
        if (isset($v['bp_systolic']) !== isset($v['bp_diastolic']) || (isset($v['bp_systolic']) && $v['bp_diastolic'] >= $v['bp_systolic'])) {
            return [$v, __('fp.err_bp')];
        }
        $p = (string) ($in['pregnancy'] ?? '');
        if ($p !== '') {
            if (! in_array($p, self::PREG, true)) {
                return [$v, __('fp.err_method')];
            }
            $v['pregnancy'] = $p;
        }
        if (isset($in['breastfeeding']) && in_array((string) $in['breastfeeding'], ['0', '1'], true)) {
            $v['breastfeeding'] = $in['breastfeeding'] === '1';
        }
        if (isset($in['used_before']) && in_array((string) $in['used_before'], ['0', '1'], true)) {
            $v['used_before'] = $in['used_before'] === '1';
        }
        $v['conditions'] = array_values(array_filter(self::CONDITIONS, fn ($c) => (string) ($in['c_'.$c] ?? '') === '1'));
        $v['side_effects'] = array_values(array_filter(self::SIDE, fn ($c) => (string) ($in['s_'.$c] ?? '') === '1'));
        $r = (string) ($in['reason'] ?? '');
        $v['reason'] = in_array($r, self::REASONS, true) ? $r : null;
        $v['consent'] = (string) ($in['consent'] ?? '') === '1';
        $v['old_removed'] = (string) ($in['old_removed'] ?? '') === '1';
        $d = trim((string) ($in['next_due'] ?? ''));
        if ($d !== '') {
            try {
                $v['next_due'] = Carbon::createFromFormat('Y-m-d', $d)->startOfDay();
            } catch (\Throwable $e) {
                return [$v, __('fp.err_date')];
            }
        }
        $note = trim((string) ($in['note'] ?? ''));
        $v['note'] = $note !== '' ? mb_substr($note, 0, 255) : null;

        return [$v, null];
    }

    // ------------------------------------------------------------------ is it safe for her (WHO MEC, the main conditions)

    /**
     * ['refuse' => [why], 'warn' => [why]] for starting $method. $ctx: age, sex, bp_systolic, bp_diastolic, conditions,
     * breastfeeding, weeks_pp.
     */
    public static function mec(string $method, array $ctx): array
    {
        $g = self::group($method);
        $c = array_flip($ctx['conditions'] ?? []);
        $has = fn ($k) => isset($c[$k]);
        $sys = $ctx['bp_systolic'] ?? null;
        $dia = $ctx['bp_diastolic'] ?? null;
        $bpHigh = $sys !== null && ($sys >= 160 || $dia >= 100);
        $bpRaised = $sys !== null && ! $bpHigh && ($sys >= 140 || $dia >= 90);
        $age = $ctx['age'] ?? null;
        $bf = $ctx['breastfeeding'] ?? null;
        $w = $ctx['weeks_pp'] ?? null;
        $no = [];
        $ask = [];
        $t = fn ($k, $r = []) => __('fp.mec_'.$k, $r);
        if ($method === 'coc') {
            foreach (['clot', 'heart_stroke', 'migraine_aura', 'breast_cancer', 'liver', 'diabetes_comp'] as $k) {
                if ($has($k)) {
                    $no[] = $t($k);
                }
            }
            if ($bpHigh) {
                $no[] = $t('bp_high', ['bp' => $sys.'/'.$dia]);
            } elseif ($bpRaised) {
                $ask[] = $t('bp_raised', ['bp' => $sys.'/'.$dia]);
            }
            if ($has('smoker') && $age !== null && $age >= 35) {
                $no[] = $t('smoker35');
            }
            if ($w !== null && $bf && $w < 6) {
                $no[] = $t('bf6');
            } elseif ($w !== null && $bf && $w < 26) {
                $ask[] = $t('bf6m');
            } elseif ($w !== null && $bf === false && $w < 3) {
                $no[] = $t('pp3');
            } elseif ($w !== null && $bf === false && $w < 6) {
                $ask[] = $t('pp6');
            }
            if ($has('enzyme_meds')) {
                $ask[] = $t('enzyme');
            }
        } elseif (in_array($g, ['pill', 'injection', 'implant'], true)) {
            if ($has('breast_cancer')) {
                $no[] = $t('breast_cancer');
            }
            if ($has('liver')) {
                $ask[] = $t('liver');
            }
            if ($has('clot')) {
                $ask[] = $t('clot3');
            }
            if ($g === 'injection') {
                if ($bpHigh) {
                    $ask[] = $t('bp_high3', ['bp' => $sys.'/'.$dia]);
                }
                foreach (['heart_stroke', 'diabetes_comp'] as $k) {
                    if ($has($k)) {
                        $ask[] = $t($k.'3');
                    }
                }
            }
            if ($g !== 'pill' && $has('bleeding')) {
                $ask[] = $t('bleeding3');
            }
            if ($g !== 'injection' && $has('enzyme_meds')) {
                $ask[] = $t('enzyme');
            }
        } elseif ($g === 'iud') {
            foreach (['pid', 'bleeding', 'sepsis'] as $k) {
                if ($has($k)) {
                    $no[] = $t($k.'_iud');
                }
            }
            if ($w !== null && $w < 4 && ! ($ctx['within48'] ?? false)) {
                $ask[] = $t('iud_pp');
            }
        } elseif ($g === 'permanent') {
            if ($age !== null && $age < 25) {
                $ask[] = $t('young', ['age' => $age]);
            }
        } elseif ($method === 'lam') {
            if ($bf !== true || $w === null || $w >= 26) {
                $no[] = $t('lam');
            }
        }

        return ['refuse' => $no, 'warn' => $ask];
    }

    /** What must be true before saving: a refusal (string) or null. Fills $v['action'] (a start of the same method = a re-supply). */
    public static function refusal($business_id, Contact $c, array &$v, ?Carbon $at = null): ?string
    {
        $at = $at ?: now();
        $cur = self::compute(self::live(self::visits($business_id, $c->id)));
        $sex = Registers::sex($c);
        $m = $v['method'] ?? null;
        $a = $v['action'];
        if (optional($c->patientDetails)->deceased_at) {
            return __('fp.err_deceased');
        }
        if (in_array($a, ['start', 'resupply'], true) && ! $m) {
            return __('fp.err_choose_method');
        }
        if ($a === 'start' && $m && $m === $cur['method'] && ! self::isLarc($m) && self::group($m) !== 'permanent' && self::unit($m)) {
            $v['action'] = $a = 'resupply';
        }
        if ($m && $sex === 'M' && empty(self::METHODS[$m]['men'])) {
            return __('fp.err_men');
        }
        if ($m && $sex === 'F' && ! empty(self::METHODS[$m]['only_men'])) {
            return __('fp.err_only_men');
        }
        if ($a === 'start' && $m && self::isLarc($cur['method']) && ! in_array(self::group($m), ['barrier', 'emergency'], true) && empty($v['old_removed'])) {
            return __('fp.err_larc_in', ['method' => self::label($cur['method']), 'date' => optional($cur['since'])->format('d/m/Y')]);
        }
        if ($a === 'start' && $m && $cur['method'] === $m && self::group($m) === 'permanent') {
            return __('fp.err_already', ['method' => self::label($m)]);
        }
        if ($a === 'resupply') {
            if (! self::unit($m)) {
                return __('fp.err_no_resupply', ['method' => self::label($m)]);
            }
            if ($cur['method'] && $cur['method'] !== $m && $m !== 'condom_m' && $m !== 'condom_f') {
                return __('fp.err_other_method', ['method' => self::label($cur['method'])]);
            }
            if (! $cur['method'] && $cur['last'] && ! in_array(self::group($m), ['barrier', 'emergency'], true)) {
                return __('fp.err_start_first');
            }
            // more than the grace time late for an injection: pregnancy ruled out again
            $client = (object) ['next_due' => optional($cur['next_due'])->toDateString(), 'method' => $cur['method'], 'ended_at' => null];
            $due = self::dueState($client, $at->copy());
            if (self::group($m) === 'injection' && $due && $due['state'] === 'lost' && ! in_array($v['pregnancy'] ?? null, ['checklist', 'test_neg'], true)) {
                return __('fp.err_late_preg', ['weeks' => (int) floor(-$due['days'] / 7)]);
            }
        }
        if (in_array($a, ['remove'], true)) {
            if (! self::isLarc($cur['method'])) {
                return __('fp.err_nothing_out');
            }
            $v['method'] = $cur['method'];
        }
        if ($a === 'stop') {
            if (! $cur['method']) {
                return __('fp.err_no_method');
            }
            if (self::isLarc($cur['method'])) {
                return __('fp.err_stop_larc');
            }
            $v['method'] = $cur['method'];
        }
        if (in_array($a, ['remove', 'stop'], true) && empty($v['reason'])) {
            return __('fp.err_reason');
        }
        if ($a === 'check' && ! $cur['method']) {
            return __('fp.err_no_method');
        }
        if ($a === 'check') {
            $v['method'] = $cur['method'];
        }
        if ($a === 'start') {
            $mm = self::METHODS[$m];
            if (! empty($mm['preg_first']) && $sex !== 'M') {
                if (($v['pregnancy'] ?? null) === 'pregnant') {
                    return __('fp.err_pregnant');
                }
                if (! in_array($v['pregnancy'] ?? null, ['checklist', 'test_neg'], true)) {
                    return __('fp.err_preg_unknown');
                }
            }
            if ($mm['group'] === 'permanent' && empty($v['consent'])) {
                return __('fp.err_consent');
            }
            $mec = self::mec($m, self::context($business_id, $c, $v, $at));
            if ($mec['refuse']) {
                return __('fp.err_mec', ['method' => self::label($m), 'why' => implode(' · ', $mec['refuse'])]);
            }
        }
        if (($v['next_due'] ?? null) && ($v['next_due']->lte($at->copy()->startOfDay()) || $v['next_due']->gt($at->copy()->addYears(5)))) {
            return __('fp.err_next');
        }
        if (isset($v['qty']) && $m && ($u = self::unit($m)) && $v['qty'] > (self::METHODS[$m]['max'] ?? 0)) {
            return __('fp.err_qty_max', ['max' => self::METHODS[$m]['max'], 'unit' => trans_choice('fp.u_'.$u, 2)]);
        }

        return null;
    }

    /** What the screening knows: typed now, else from her file and her last birth here. */
    public static function context($business_id, Contact $c, array $v, ?Carbon $at = null): array
    {
        $at = $at ?: now();
        $b = self::lastBirth($business_id, $c->id, $at);

        return ['age' => Registers::age($c, $at), 'sex' => Registers::sex($c), 'bp_systolic' => $v['bp_systolic'] ?? null, 'bp_diastolic' => $v['bp_diastolic'] ?? null,
            'conditions' => $v['conditions'] ?? [], 'breastfeeding' => $v['breastfeeding'] ?? null,
            'weeks_pp' => $v['weeks_pp'] ?? ($b && $b->delivery_date->gt($at->copy()->subYears(2)) ? (int) floor($b->delivery_date->diffInDays($at) / 7) : null),
            'within48' => $b && $b->delivery_date->gt($at->copy()->subHours(48))];
    }

    /** The "looks unusual" questions (category 3): asked first, saved with the reason. */
    public static function unusual($business_id, Contact $c, array $v, ?Carbon $at = null): array
    {
        if ($v['action'] !== 'start' || empty($v['method'])) {
            return [];
        }
        $mec = self::mec($v['method'], self::context($business_id, $c, $v, $at));

        return array_map(fn ($w) => Unusual::warning('fp_mec', __('fp.w_mec', ['method' => self::label($v['method']), 'why' => $w])), $mec['warn']);
    }

    /** [next_due, removal_due] for a method given at $at. */
    public static function dates(string $method, ?float $qty, Carbon $at, array $ctx = []): array
    {
        $m = self::METHODS[$method];
        $d = $at->copy()->startOfDay();
        $qty = $qty ?: ($m['default'] ?? 1);
        switch ($m['group']) {
            case 'pill':
                return [$d->copy()->addDays((int) round($qty * $m['days'])), null];
            case 'injection':
                return [$d->copy()->addDays((int) round($m['every'] * ($method === 'dmpa_sc' ? $qty : 1))), null];
            case 'implant':
                return [null, $d->copy()->addYears($m['years'])];
            case 'iud':
                return [$d->copy()->addDays($m['check']), $d->copy()->addYears($m['years'])];
            case 'barrier':
                return [$d->copy()->addDays($m['come']), null];
        }
        if ($method === 'lam') {
            $w = $ctx['weeks_pp'] ?? null;

            return [$w !== null && $w < 26 ? $d->copy()->addWeeks(26 - $w) : null, null];
        }

        return [null, null];
    }

    /** What to tell her (a back-up method for the first days of a hormonal method). */
    public static function advice(FpVisit $v): ?string
    {
        if ($v->action !== 'start' || ! $v->method) {
            return null;
        }
        if (in_array($v->method, ['coc', 'dmpa_im', 'dmpa_sc', 'net_en', 'implant_3', 'implant_5'], true) && ! $v->postpartum48) {
            return __('fp.adv_backup', ['days' => 7]);
        }
        if ($v->method === 'pop' && ! $v->postpartum48) {
            return __('fp.adv_backup', ['days' => 2]);
        }
        if ($v->method === 'vasectomy') {
            return __('fp.adv_vasectomy');
        }
        if ($v->method === 'ecp') {
            return __('fp.adv_ecp');
        }

        return null;
    }

    // ------------------------------------------------------------------ saving

    /** Writes the visit and keeps her state. $v as read() (after refusal()). */
    public static function record($business_id, Contact $c, array $v, $user_id, ?Carbon $at = null, array $extra = []): FpVisit
    {
        $at = $at ?: now();
        $ctx = self::context($business_id, $c, $v, $at);
        $m = $v['method'] ?? null;
        [$next, $out] = [null, null];
        if ($m && in_array($v['action'], ['start', 'resupply'], true)) {
            $qty = self::unit($m) ? ($v['qty'] ?? (self::METHODS[$m]['default'] ?? 1)) : null;
            $v['qty'] = $qty;
            [$next, $out] = self::dates($m, $qty, $at, $ctx);
            if ($v['action'] === 'resupply') {
                $cur = self::compute(self::live(self::visits($business_id, $c->id)));
                $out = $cur['method'] === $m ? $cur['removal_due'] : $out;
            }
        }
        if (! empty($v['next_due'])) {
            $next = $v['next_due'];
        }
        if ($v['action'] === 'check' && self::group($m) === 'iud' && empty($v['next_due'])) {
            $next = null; // the IUD check is done
        }
        $b = self::lastBirth($business_id, $c->id, $at);
        $pp48 = $v['action'] === 'start' && $m && $m !== 'ecp' && $b && $b->delivery_date->gt($at->copy()->subHours(48));

        return DB::transaction(function () use ($business_id, $c, $v, $user_id, $at, $extra, $m, $next, $out, $b, $pp48, $ctx) {
            $kind = in_array($v['action'], ['start', 'resupply'], true) && $m !== 'ecp' ? self::kind($business_id, $c->id, $v['used_before'] ?? false) : null;
            $visit = FpVisit::create($extra + [
                'business_id' => $business_id, 'contact_id' => $c->id, 'visit_at' => $at, 'action' => $v['action'], 'method' => $m, 'client_kind' => $kind,
                'qty' => $v['qty'] ?? null, 'next_due' => $next, 'removal_due' => $out, 'postpartum48' => (bool) $pp48,
                'delivery_record_id' => $b && $b->delivery_date->gt($at->copy()->subYear()) ? $b->id : null,
                'bp_systolic' => $v['bp_systolic'] ?? null, 'bp_diastolic' => $v['bp_diastolic'] ?? null, 'weight' => $v['weight'] ?? null,
                'pregnancy' => $v['pregnancy'] ?? null, 'breastfeeding' => $v['breastfeeding'] ?? null, 'weeks_pp' => $v['weeks_pp'] ?? $ctx['weeks_pp'],
                'conditions' => $v['conditions'] ?: null, 'side_effects' => $v['side_effects'] ?: null, 'reason' => $v['reason'] ?? null,
                'old_removed' => ! empty($v['old_removed']), 'consent' => ! empty($v['consent']), 'note' => $v['note'] ?? null, 'recorded_by' => $user_id,
            ]);
            self::refresh($business_id, $c->id);

            return $visit;
        });
    }

    /** Only the one who wrote it; what was given from the cupboard is crossed out with it (refused once paid). */
    public static function strikeRefusal(FpVisit $v, $user, string $why): ?string
    {
        if ($v->struck_at) {
            return __('fp.err_struck');
        }
        if ((int) $v->recorded_by !== (int) optional($user)->id) {
            return __('fp.err_strike_who');
        }
        if (mb_strlen(trim($why)) < 3) {
            return __('fp.err_strike_why');
        }

        return null;
    }

    public static function strike(FpVisit $v, $user, string $why): void
    {
        DB::transaction(function () use ($v, $user, $why) {
            if ($v->stock_token && class_exists(WardStockMove::class)) {
                $mv = WardStockMove::where('token', $v->stock_token)->whereNull('voided_at')->first();
                if ($mv) {
                    WardStock::void($mv, $why, $user->id); // throws when it cannot (paid)
                }
            }
            $v->update(['struck_at' => now(), 'struck_by' => $user->id, 'struck_reason' => mb_substr(trim($why), 0, 255)]);
            self::refresh($v->business_id, $v->contact_id);
        });
    }

    /** No more reminders (moved, followed elsewhere, died, other + a note). A refusal or null. */
    public static function end($business_id, $contact_id, string $reason, $note, $user_id): ?string
    {
        if (! in_array($reason, self::END, true)) {
            return __('fp.err_end_reason');
        }
        $note = trim((string) $note);
        if ($reason === 'other' && mb_strlen($note) < 3) {
            return __('fp.err_end_note');
        }
        if (! self::client($business_id, $contact_id)) {
            return __('fp.err_no_client');
        }
        DB::table('fp_clients')->where('business_id', $business_id)->where('contact_id', $contact_id)
            ->update(['ended_at' => now(), 'end_reason' => $reason, 'end_note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'ended_by' => $user_id, 'updated_at' => now()]);

        return null;
    }

    // ------------------------------------------------------------------ the board, the bubble

    public static function board($business_id, ?Carbon $today = null): array
    {
        $today = ($today ?: today())->copy()->startOfDay();
        $out = ['today' => [], 'soon' => [], 'late' => [], 'lost' => [], 'remove' => [], 'chosen' => []];
        if (! self::ready()) {
            return $out;
        }
        $rows = DB::table('fp_clients')->where('business_id', $business_id)->whereNull('ended_at')
            ->where(fn ($q) => $q->whereNotNull('next_due')->orWhereNotNull('removal_due'))->get();
        $people = Contact::whereIn('id', $rows->pluck('contact_id')->all() ?: [0])->with('patientDetails')->get()->keyBy('id');
        foreach ($rows as $r) {
            $c = $people->get($r->contact_id);
            if (! $c || Registers::dead($c)) {
                continue;
            }
            $x = (object) ['client' => $r, 'contact' => $c, 'due' => self::dueState($r, $today), 'out' => self::removalState($r, $today)];
            if ($x->due && $x->due['state'] !== 'upcoming') {
                $out[$x->due['state']][] = $x;
            }
            if ($x->out) {
                $out['remove'][] = $x;
            }
        }
        usort($out['soon'], fn ($a, $b) => $a->due['days'] <=> $b->due['days']);
        usort($out['late'], fn ($a, $b) => $a->due['days'] <=> $b->due['days']);
        usort($out['lost'], fn ($a, $b) => $b->due['days'] <=> $a->due['days']);
        usort($out['remove'], fn ($a, $b) => $a->out['days'] <=> $b->out['days']);
        $out['today'] = FpVisit::where('business_id', $business_id)->whereNull('struck_at')->whereBetween('visit_at', [$today, $today->copy()->endOfDay()])
            ->with('contact')->orderByDesc('visit_at')->get()->all();
        $out['chosen'] = self::chosenAfterBirth($business_id);

        return $out;
    }

    /** Postnatal: the postnatal method codes, as a method here when it says which one. */
    const FROM_POSTNATAL = ['lam' => 'lam', 'injection' => 'dmpa_im', 'iud' => 'iud', 'tubal' => 'tubal', 'condoms' => 'condom_m', 'pills' => null, 'implant' => null, 'other' => null];

    /** Mothers who chose a method in the care after birth (last 90 days) with no method started here since. */
    public static function chosenAfterBirth($business_id): array
    {
        if (! Postnatal::ready()) {
            return [];
        }
        $rows = DB::table('postnatal_checks')->where('business_id', $business_id)->where('who', 'mother')->whereNull('struck_at')
            ->whereNotNull('fp_method')->whereNotIn('fp_method', ['none'])->where('observed_at', '>=', now()->subDays(90))
            ->orderBy('observed_at')->get(['contact_id', 'fp_method', 'observed_at', 'delivery_record_id']);
        $last = [];
        foreach ($rows as $r) {
            $last[$r->contact_id] = $r;
        }
        $out = [];
        foreach ($last as $cid => $r) {
            $since = Carbon::parse($r->observed_at)->subDays(7);
            $done = FpVisit::where('business_id', $business_id)->where('contact_id', $cid)->whereNull('struck_at')->where('action', 'start')
                ->where('method', '!=', 'ecp')->where('visit_at', '>=', $since)->exists();
            $ended = DB::table('fp_clients')->where('business_id', $business_id)->where('contact_id', $cid)->whereNotNull('ended_at')->exists();
            $c = Contact::with('patientDetails')->find($cid);
            if (! $done && ! $ended && $c && ! Registers::dead($c)) {
                $out[] = (object) ['contact' => $c, 'choice' => $r->fp_method, 'method' => self::FROM_POSTNATAL[$r->fp_method] ?? null, 'at' => Carbon::parse($r->observed_at)];
            }
        }

        return $out;
    }

    /** The bubble: [['key' => fplate|fpout, 'count', 'names', 'url']] */
    public static function forProvider($business_id): array
    {
        $b = self::board($business_id);
        $o = [];
        $late = array_merge($b['late'], array_filter($b['lost'], fn ($x) => $x->due['days'] >= -60));
        if ($late) {
            $o[] = ['key' => 'fplate', 'count' => count($late), 'names' => implode(', ', array_slice(array_map(fn ($x) => $x->contact->name, $late), 0, 3)), 'url' => url('family-planning').'#fp_late'];
        }
        $outs = array_filter($b['remove'], fn ($x) => $x->out['days'] <= 30);
        if ($outs) {
            $o[] = ['key' => 'fpout', 'count' => count($outs), 'names' => implode(', ', array_slice(array_map(fn ($x) => $x->contact->name, $outs), 0, 3)), 'url' => url('family-planning').'#fp_remove'];
        }

        return $o;
    }

    /** The reminder: never what it is for. */
    public static function message(Contact $c, Carbon $date, ?string $place): string
    {
        // a date already past: "was on", come as soon as you can
        $key = $date->copy()->startOfDay()->lt(now()->startOfDay()) ? 'fp.wa_text_late' : 'fp.wa_text';

        return __($key, ['name' => $c->name, 'date' => $date->format('d/m/Y'), 'place' => $place ?: '']);
    }

    // ------------------------------------------------------------------ the cupboard

    public static function ward($business_id)
    {
        $id = (int) ClinicSettings::get($business_id, 'fp_ward_id');

        return $id ? \App\Ward::where('business_id', $business_id)->where('is_active', 1)->find($id) : null;
    }

    /** Words that find a method's item in the cupboard (to fill its quantity). */
    const ITEM_WORDS = ['coc' => 'microgynon|zinnia|novelle|combin|lofemenal', 'pop' => 'microlut|ovrette|progest|levonorgestrel 0[.,]03|excluton|desogestrel',
        'dmpa_im' => 'depo|dmpa.?im|medroxy', 'dmpa_sc' => 'sayana|dmpa.?sc', 'net_en' => 'noristerat|net.?en', 'implant_3' => 'implanon|etonogestrel',
        'implant_5' => 'jadelle|levoplant|sino', 'iud' => 'iud|diu|tcu|copper|cuivre', 'condom_m' => 'condom|pr[eé]servatif', 'condom_f' => 'femidom|female condom|pr[eé]servatif f[eé]minin',
        'ecp' => 'postinor|norlevo|levonorgestrel 1[.,]5|emergenc|urgence'];

    /** The cupboard's items for this method (variation ids). */
    public static function itemsFor(string $method, array $cupboard): array
    {
        $re = self::ITEM_WORDS[$method] ?? null;
        if (! $re) {
            return [];
        }
        $ids = [];
        foreach ($cupboard as $row) {
            if (preg_match('/'.$re.'/iu', (string) ($row['name'] ?? ''))) {
                $ids[] = (int) $row['v'];
            }
        }

        return $ids;
    }

    // ------------------------------------------------------------------ the month

    public static function monthly($business_id, $from, $to): array
    {
        $o = ['visits' => 0, 'clients' => 0, 'first' => 0, 'new_here' => 0, 'continuing' => 0, 'pp48' => 0, 'implant_in' => 0, 'implant_out' => 0,
            'iud_in' => 0, 'iud_out' => 0, 'injections' => 0, 'cycles' => 0, 'condoms' => 0, 'ecp' => 0, 'permanent' => 0, 'cyp' => 0.0,
            'by_method' => [], 'new_by_age' => ['lt15' => 0, '15_19' => 0, '20_24' => 0, '25p' => 0, 'unknown' => 0]];
        if (! self::ready()) {
            return $o;
        }
        $vs = FpVisit::where('business_id', $business_id)->whereNull('struck_at')->whereBetween('visit_at', [$from, $to])->with('contact.patientDetails')->get();
        $o['visits'] = $vs->count();
        $o['clients'] = $vs->pluck('contact_id')->unique()->count();
        $cont = [];
        foreach ($vs as $v) {
            $m = $v->method;
            $g = self::group($m);
            if (in_array($v->action, ['start', 'resupply'], true) && $m) {
                $o['by_method'][$m] = ($o['by_method'][$m] ?? 0) + 1;
                $mm = self::METHODS[$m];
                $o['cyp'] += isset($mm['unit']) ? (float) ($v->qty ?: 1) * $mm['cyp'] : ($v->action === 'start' ? $mm['cyp'] : 0);
                if ($g === 'injection') {
                    $o['injections']++;
                } elseif ($g === 'pill') {
                    $o['cycles'] += (int) $v->qty;
                } elseif ($g === 'barrier') {
                    $o['condoms'] += (int) $v->qty;
                }
            }
            if ($v->action === 'start') {
                $o['implant_in'] += $g === 'implant' ? 1 : 0;
                $o['iud_in'] += $g === 'iud' ? 1 : 0;
                $o['ecp'] += $m === 'ecp' ? 1 : 0;
                $o['permanent'] += $g === 'permanent' ? 1 : 0;
                $o['pp48'] += $v->postpartum48 ? 1 : 0;
            }
            if ($v->action === 'remove' || ($v->action === 'start' && $v->old_removed)) {
                $was = $v->action === 'remove' ? $m : null;
                if ($v->action === 'start') { // the one in place before this visit
                    $before = self::compute(self::live(FpVisit::where('business_id', $business_id)->where('contact_id', $v->contact_id)->where(fn ($q) => $q->where('visit_at', '<', $v->visit_at)->orWhere(fn ($w) => $w->where('visit_at', $v->visit_at)->where('id', '<', $v->id)))->orderBy('visit_at')->orderBy('id')->get()));
                    $was = $before['method'];
                }
                $o['implant_out'] += self::group($was) === 'implant' ? 1 : 0;
                $o['iud_out'] += self::group($was) === 'iud' ? 1 : 0;
            }
            if ($v->client_kind === 'first') {
                $o['first']++;
                $age = Registers::age($v->contact, $v->visit_at);
                $band = $age === null ? 'unknown' : ($age < 15 ? 'lt15' : ($age < 20 ? '15_19' : ($age < 25 ? '20_24' : '25p')));
                $o['new_by_age'][$band]++;
            } elseif ($v->client_kind === 'new_here') {
                $o['new_here']++;
            } elseif ($v->client_kind === 'continuing') {
                $cont[$v->contact_id] = true;
            }
        }
        $o['continuing'] = count($cont);
        $o['cyp'] = round($o['cyp'], 1);

        return $o;
    }
}
