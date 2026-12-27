<?php

namespace App\Utils;

use App\Admission;
use App\DeliveryRecord;
use App\PostnatalCheck;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: care after the birth, the mother and each baby (WHO postnatal care, as Cameroonian maternities do it).
 *
 *  - The first hours: the mother every 15 minutes in the first hour, every 30 minutes in the second, then every 4 hours
 *    (bleeding, the uterus, blood pressure: haemorrhage after birth kills most); the baby at 1 hour, then every 6 hours.
 *    Due and late on the board and in the midwife's bubble while she is still here (the first day; not once discharged).
 *  - The visits: day 3 (48 h to day 5), day 7 (day 5 to 15), week 6 (day 35 to 56). Due, then missed: the mother is
 *    called (her phone, a WhatsApp message ready).
 *  - Danger signs call the doctor and tell the midwife at once. The mother: heavy bleeding, a soft uterus, blood pressure
 *    160/110 or a top number under 90, pulse 120, fever 39, severe headache or blurred vision, very low mood. The baby (the
 *    young-infant signs): not feeding, convulsions, breathing 60 or more, chest indrawing, temperature 37.5 or more or
 *    under 35.5, moving only when stimulated, heart under 100 or over 180, redness spreading from the cord, yellow palms
 *    or soles, any yellowness in the first day. Warnings (told once): smelly lochia, an infected wound, mastitis, calf
 *    pain, low mood, no urine 6 h after the birth, fever 38; the baby feeding poorly, cold (under 36.5), a red cord,
 *    yellow body, sticky eyes, skin pustules, more than a tenth of the birth weight lost.
 *  - Twins: one mother (her checks on the first record of the birth), each baby on its own record.
 *  - A check entered by mistake is crossed out with a reason, never deleted.
 */
class Postnatal
{
    /** Mother: choices */
    const M_CHOICE = ['uterus' => ['firm', 'soft'], 'bleeding' => ['light', 'normal', 'heavy'], 'lochia' => ['normal', 'foul'], 'wound' => ['ok', 'painful', 'infected', 'open'],
        'breasts' => ['ok', 'engorged', 'cracked', 'mastitis'], 'urine' => ['yes', 'no'], 'mood' => ['ok', 'low', 'very_low'],
        'fp_method' => ['none', 'lam', 'pills', 'injection', 'implant', 'iud', 'tubal', 'condoms', 'other'], ];

    const M_BOOL = ['headache', 'calf', 'iron'];

    const M_NUM = ['bp_systolic' => [50, 260], 'bp_diastolic' => [20, 180], 'pulse' => [30, 220], 'temperature' => [33, 43]];

    /** Baby */
    const B_CHOICE = ['feeding' => ['well', 'poorly', 'not'], 'activity' => ['normal', 'weak'], 'cord' => ['clean', 'wet', 'red', 'spreading'],
        'jaundice' => ['none', 'face', 'body', 'palms'], 'eyes' => ['ok', 'discharge'], 'skin' => ['ok', 'pustules'], ];

    const B_BOOL = ['convulsions', 'indrawing', 'vit_k', 'eye_care', 'cord_care', 'bf_first_hour', 'skin_to_skin'];

    /** given at birth: shown as done once ticked */
    const B_GIVEN = ['vit_k', 'eye_care', 'cord_care', 'bf_first_hour', 'skin_to_skin'];

    const B_NUM = ['weight' => [0.4, 7], 'temperature' => [30, 43], 'resp_rate' => [10, 140], 'pulse' => [50, 250]];

    /** The visits after going home: [from hour, to hour, due day] */
    const VISITS = ['day3' => [48, 120, 3], 'day7' => [120, 360, 7], 'week6' => [840, 1344, 42]];

    const END = ['done', 'moved', 'elsewhere', 'mother_died', 'baby_died', 'other'];

    const ALERT_HOURS = 24;

    /** Followed (reminders of missed visits) until two weeks after the last visit's time */
    const FOLLOW_H = 1344 + 336;

    public static function ready(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('postnatal_checks');
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'maternity');
    }

    public static function mayRecord($user): bool
    {
        return (bool) $user && ($user->can('delivery.record') || $user->can('nursing.chart_vitals'));
    }

    public static function mayView($user): bool
    {
        return self::mayRecord($user) || ((bool) $user && ($user->can('antenatal.view') || $user->can('consultation.create')));
    }

    // ------------------------------------------------------------------ the birth

    /** The records of one birth (twins: one per baby), first first. */
    public static function births(DeliveryRecord $d)
    {
        return DeliveryRecord::where('business_id', $d->business_id)->where('mother_contact_id', $d->mother_contact_id)
            ->whereBetween('delivery_date', [$d->delivery_date->copy()->subHours(6), $d->delivery_date->copy()->addHours(6)])
            ->with(['baby.patientDetails'])->orderBy('delivery_date')->orderBy('id')->get();
    }

    /** The record that carries the mother's checks and the follow-up. */
    public static function main(DeliveryRecord $d): DeliveryRecord
    {
        return self::births($d)->first() ?: $d;
    }

    /** The babies to follow: born alive. */
    public static function babies($births)
    {
        return collect($births)->filter(fn ($d) => ! $d->baby_outcome || $d->baby_outcome === 'alive')->values();
    }

    public static function stage(Carbon $born, Carbon $at): string
    {
        $h = ($at->getTimestamp() - $born->getTimestamp()) / 3600;
        if ($h < 48) {
            return 'early';
        }
        foreach (self::VISITS as $k => [$from, $to]) {
            if ($h >= $from && $h < $to) {
                return $k;
            }
        }

        return 'other';
    }

    /** Still followed: not ended, not past the last visit. */
    public static function open(DeliveryRecord $main, ?Carbon $now = null): bool
    {
        $now = $now ?: now();

        return ! $main->pnc_ended_at && ! $main->deleted_at && $main->delivery_date->copy()->addHours(self::FOLLOW_H)->gt($now);
    }

    /** Still here in the first day: the hourly checks are due (not once discharged). */
    public static function here(DeliveryRecord $main, ?Carbon $now = null): bool
    {
        $now = $now ?: now();
        if (! self::open($main, $now) || $main->delivery_date->diffInMinutes($now, false) >= 24 * 60) {
            return false;
        }
        if ($main->admission_id) {
            return Admission::where('id', $main->admission_id)->where('status', 'active')->exists();
        }

        return true;
    }

    // ------------------------------------------------------------------ a form

    /** The values of a form, checked: [values, error or null]. */
    public static function read(string $who, array $in): array
    {
        [$choice, $bool, $num] = $who === 'mother' ? [self::M_CHOICE, self::M_BOOL, self::M_NUM] : [self::B_CHOICE, self::B_BOOL, self::B_NUM];
        $v = [];
        foreach ($num as $f => [$lo, $hi]) {
            $x = trim(str_replace(',', '.', (string) ($in[$f] ?? '')));
            if ($x === '') {
                continue;
            }
            if ($f === 'weight' && is_numeric($x) && (float) $x >= 300) {
                $x = (string) ((float) $x / 1000); // written in grams (3200)
            }
            if (! is_numeric($x) || (float) $x < $lo || (float) $x > $hi) {
                return [[], __('postnatal.err_range', ['what' => __('postnatal.f_'.$f), 'min' => $lo, 'max' => $hi])];
            }
            $v[$f] = $f === 'weight' ? round((float) $x, 3) : ($f === 'temperature' ? round((float) $x, 1) : (int) round((float) $x));
        }
        foreach ($choice as $f => $opts) {
            $x = trim((string) ($in[$f] ?? ''));
            if ($x === '') {
                continue;
            }
            if (! in_array($x, $opts, true)) {
                return [[], __('postnatal.err_value', ['what' => __('postnatal.f_'.$f)])];
            }
            $v[$f] = $x;
        }
        foreach ($bool as $f) {
            $x = (string) ($in[$f] ?? '');
            if ($x === '1' || $x === '0') {
                $v[$f] = $x === '1';
            }
        }
        if (isset($v['bp_systolic'], $v['bp_diastolic']) && $v['bp_diastolic'] >= $v['bp_systolic']) {
            return [[], __('postnatal.err_bp')];
        }
        if (! $v && trim((string) ($in['note'] ?? '')) === '') {
            return [[], __('postnatal.err_empty')];
        }

        return [$v, null];
    }

    /** Why this check cannot be saved, or null. */
    public static function refusal(DeliveryRecord $main, ?DeliveryRecord $baby, string $who, Carbon $at): ?string
    {
        if ($main->pnc_ended_at) {
            return __('postnatal.err_ended');
        }
        if ($at->gt(now()->addMinutes(2))) {
            return __('postnatal.err_future');
        }
        if ($at->lt($main->delivery_date->copy()->subMinutes(5))) {
            return __('postnatal.err_before');
        }
        if ($who === 'baby' && (! $baby || ($baby->baby_outcome && $baby->baby_outcome !== 'alive'))) {
            return __('postnatal.err_no_baby');
        }

        return null;
    }

    /** A warning to confirm (Unusual): a weight far from the birth weight. */
    public static function unusual(?DeliveryRecord $baby, array $v): array
    {
        if (! $baby || empty($v['weight']) || ! $baby->baby_weight) {
            return [];
        }
        $bw = (float) $baby->baby_weight;
        if (abs($v['weight'] - $bw) / $bw > 0.2) {
            return [Unusual::warning('pnc_weight', __('postnatal.w_weight', ['now' => self::kg($v['weight']), 'birth' => self::kg($bw)]))];
        }

        return [];
    }

    public static function kg($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 3, '.', ''), '0'), '.');
    }

    public static function record(DeliveryRecord $d, string $who, array $v, ?string $note, int $user_id, ?Carbon $at = null): PostnatalCheck
    {
        $at = ($at ?: now())->copy()->second(0);

        $c = PostnatalCheck::create($v + ['business_id' => $d->business_id, 'delivery_record_id' => $d->id, 'who' => $who,
            'contact_id' => $who === 'mother' ? $d->mother_contact_id : $d->baby_contact_id, 'stage' => self::stage($d->delivery_date, $at),
            'observed_at' => $at, 'note' => ($n = trim((string) $note)) !== '' ? mb_substr($n, 0, 255) : null, 'recorded_by' => $user_id]);
        WoundCare::fromPostnatal($c, $c->contact_id); // after a caesarean, the wound is seen once for both

        return $c;
    }

    // ------------------------------------------------------------------ what a check says

    /**
     * Each sign [level danger|warn, text], keyed so the same sign at the next check is not new.
     * $born: the birth (age-dependent signs); $bw: the birth weight (kg).
     */
    public static function signs($c, ?Carbon $born = null, ?float $bw = null): array
    {
        $o = [];
        $d = function ($k, $t, $v = []) use (&$o) { $o[$k] = ['level' => 'danger', 'text' => __('postnatal.s_'.$t, $v)]; };
        $w = function ($k, $t, $v = []) use (&$o) { $o[$k] = ['level' => 'warn', 'text' => __('postnatal.s_'.$t, $v)]; };
        $temp = $c->temperature !== null && (float) $c->temperature > 0 ? (float) $c->temperature : null;
        $t1 = $temp !== null ? rtrim(rtrim(number_format($temp, 1, '.', ''), '0'), '.') : null;
        $ageH = $born && $c->observed_at ? ($c->observed_at->getTimestamp() - $born->getTimestamp()) / 3600 : null;
        if ($c->who === 'mother') {
            if ($c->bleeding === 'heavy') {
                $d('bleeding', 'bleeding');
            }
            if ($c->uterus === 'soft') {
                $d('uterus', 'uterus');
            }
            $bp = $c->bp_systolic ? $c->bp_systolic.($c->bp_diastolic ? '/'.$c->bp_diastolic : '') : '–/'.$c->bp_diastolic;
            if ($c->bp_systolic || $c->bp_diastolic) {
                if ($c->bp_systolic >= 160 || $c->bp_diastolic >= 110) {
                    $d('bp', 'bp_severe', ['v' => $bp]);
                } elseif ($c->bp_systolic && $c->bp_systolic < 90) {
                    $d('bp', 'bp_low', ['v' => $bp]);
                } elseif ($c->bp_systolic >= 140 || $c->bp_diastolic >= 90) {
                    $w('bp', 'bp_high', ['v' => $bp]);
                }
            }
            if ($c->pulse) {
                if ($c->pulse >= 120) {
                    $d('pulse', 'pulse_high', ['v' => $c->pulse]);
                } elseif ($c->pulse > 100) {
                    $w('pulse', 'pulse_fast', ['v' => $c->pulse]);
                }
            }
            if ($temp !== null) {
                if ($temp >= 39) {
                    $d('temp', 'fever_high', ['v' => $t1]);
                } elseif ($temp >= 38) {
                    $w('temp', 'fever', ['v' => $t1]);
                } elseif ($temp < 35) {
                    $w('temp', 'temp_low', ['v' => $t1]);
                }
            }
            if ($c->headache) {
                $d('headache', 'headache');
            }
            if ($c->mood === 'very_low') {
                $d('mood', 'mood_very_low');
            } elseif ($c->mood === 'low') {
                $w('mood', 'mood_low');
            }
            if ($c->lochia === 'foul') {
                $w('lochia', 'lochia');
            }
            if (in_array($c->wound, ['infected', 'open'], true)) {
                $w('wound', 'wound_'.$c->wound);
            }
            if ($c->breasts === 'mastitis') {
                $w('breasts', 'mastitis');
            }
            if ($c->calf) {
                $w('calf', 'calf');
            }
            if ($c->urine === 'no' && $ageH !== null && $ageH >= 6) {
                $w('urine', 'no_urine');
            }

            return $o;
        }
        // the baby
        if ($temp !== null) {
            if ($temp >= 37.5) {
                $d('temp', 'b_fever', ['v' => $t1]);
            } elseif ($temp < 35.5) {
                $d('temp', 'b_cold_severe', ['v' => $t1]);
            } elseif ($temp < 36.5) {
                $w('temp', 'b_cold', ['v' => $t1]);
            }
        }
        if ($c->resp_rate && $c->resp_rate >= 60) {
            $d('rr', 'b_breathing', ['v' => $c->resp_rate]);
        }
        if ($c->pulse && ($c->pulse < 100 || $c->pulse > 180)) {
            $d('pulse', 'b_heart', ['v' => $c->pulse]);
        }
        if ($c->feeding === 'not') {
            $d('feeding', 'b_not_feeding');
        } elseif ($c->feeding === 'poorly') {
            $w('feeding', 'b_feeding_poorly');
        }
        if ($c->activity === 'weak') {
            $d('activity', 'b_weak');
        }
        if ($c->convulsions) {
            $d('convulsions', 'b_convulsions');
        }
        if ($c->indrawing) {
            $d('indrawing', 'b_indrawing');
        }
        if ($c->cord === 'spreading') {
            $d('cord', 'b_cord_spreading');
        } elseif ($c->cord === 'red') {
            $w('cord', 'b_cord_red');
        }
        if ($c->jaundice === 'palms') {
            $d('jaundice', 'b_jaundice_palms');
        } elseif (in_array($c->jaundice, ['face', 'body'], true) && $ageH !== null && $ageH < 24) {
            $d('jaundice', 'b_jaundice_early');
        } elseif ($c->jaundice === 'body') {
            $w('jaundice', 'b_jaundice_body');
        }
        if ($c->eyes === 'discharge') {
            $w('eyes', 'b_eyes');
        }
        if ($c->skin === 'pustules') {
            $w('skin', 'b_pustules');
        }
        if ($c->weight && $bw && $bw > 0 && ($bw - (float) $c->weight) / $bw > 0.1) {
            $w('weight', 'b_weight_loss', ['pct' => (int) round(($bw - (float) $c->weight) / $bw * 100), 'v' => self::kg($c->weight)]);
        }

        return $o;
    }

    /** The standing check before this one (same person). */
    public static function before(PostnatalCheck $c): ?PostnatalCheck
    {
        return PostnatalCheck::where('delivery_record_id', $c->delivery_record_id)->where('who', $c->who)->whereNull('struck_at')->where('id', '!=', $c->id)
            ->where(fn ($q) => $q->where('observed_at', '<', $c->observed_at)->orWhere(fn ($q) => $q->where('observed_at', $c->observed_at)->where('id', '<', $c->id)))
            ->orderByDesc('observed_at')->orderByDesc('id')->first();
    }

    /** The signs of this check that were not there at the one before (a worse level counts as new), dangers first. */
    public static function worries(PostnatalCheck $c, ?PostnatalCheck $before, ?Carbon $born = null, ?float $bw = null): array
    {
        $now = self::signs($c, $born, $bw);
        $was = $before ? self::signs($before, $born, $bw) : [];
        $out = [];
        foreach ($now as $k => $s) {
            if (! isset($was[$k]) || ($was[$k]['level'] === 'warn' && $s['level'] === 'danger')) {
                $out[] = $s;
            }
        }
        usort($out, fn ($a, $b) => ($a['level'] === 'danger' ? 0 : 1) <=> ($b['level'] === 'danger' ? 0 : 1));

        return $out;
    }

    public static function birthWeight(PostnatalCheck $c): ?float
    {
        return $c->who === 'baby' && $c->delivery && $c->delivery->baby_weight ? (float) $c->delivery->baby_weight : null;
    }

    public static function tellNow(PostnatalCheck $c): ?string
    {
        $x = self::worries($c, self::before($c), optional($c->delivery)->delivery_date, self::birthWeight($c));

        return $x ? __('postnatal.tell_now', ['what' => implode(' · ', array_column($x, 'text'))]) : null;
    }

    // ------------------------------------------------------------------ what is due

    /** The checks still standing of a person of this birth, oldest first. */
    public static function checks(DeliveryRecord $d, string $who)
    {
        return PostnatalCheck::where('delivery_record_id', $d->id)->where('who', $who)->with(['recordedBy', 'struckBy'])->orderBy('observed_at')->orderBy('id')->get();
    }

    public static function live($checks)
    {
        return collect($checks)->whereNull('struck_at')->values();
    }

    /** Minutes to the next check, from the age of the last one (or from the birth). */
    private static function every(string $who, float $ageMin): int
    {
        if ($who === 'baby') {
            return $ageMin < 60 ? 60 : 360;
        }

        return $ageMin < 60 ? 15 : ($ageMin < 120 ? 30 : 240);
    }

    /** Minutes in words: "36 min", "6 h", "6 h 40". */
    public static function span(int $min): string
    {
        if ($min < 90) {
            return __('postnatal.n_min', ['n' => $min]);
        }
        $h = intdiv($min, 60); $m = $min % 60;

        return $m ? __('postnatal.n_h_min', ['h' => $h, 'm' => sprintf('%02d', $m)]) : __('postnatal.n_h', ['n' => $h]);
    }

    /** The words of a due() chip. */
    public static function dueText(array $d): string
    {
        if ($d['state'] === 'late') {
            return __('postnatal.due_late', ['min' => self::span($d['min'])]);
        }

        return $d['state'] === 'now' ? __('postnatal.due_now') : __('postnatal.due_later', ['time' => $d['at']->format('H:i'), 'min' => self::span($d['min'])]);
    }

    /** The next hourly check while she is here: ['at', 'state' later|now|late, 'min', 'every'] or null. */
    public static function due(DeliveryRecord $main, DeliveryRecord $d, string $who, $live, ?Carbon $now = null): ?array
    {
        $now = $now ?: now();
        if (! self::here($main, $now)) {
            return null;
        }
        $born = $d->delivery_date;
        $last = collect($live)->last();
        $from = $last ? $last->observed_at : $born;
        $ageMin = max(0, ($from->getTimestamp() - $born->getTimestamp()) / 60);
        // a baby helped to breathe at birth (App\Utils\NewbornResus): looked at after 15 minutes, then every 30 for 6 hours
        $resus = $who === 'baby' && ! empty($d->needed_help);
        if (! $last) {
            $every = $who === 'baby' ? ($resus ? 15 : 60) : 15;
        } else {
            $every = self::every($who, $ageMin);
            if ($resus && $ageMin < 360) {
                $every = min($every, 30);
            }
            // danger signs at the last check: seen again soon, whatever the hour
            $bw = $who === 'baby' && $d->baby_weight ? (float) $d->baby_weight : null;
            if (collect(self::signs($last, $born, $bw))->contains(fn ($s) => $s['level'] === 'danger')) {
                $every = min($every, $who === 'baby' ? 30 : 15);
            }
        }
        $at = $from->copy()->addMinutes($every);
        if ($at->gt($born->copy()->addDay())) {
            return null; // the first day is over: the visits take over
        }
        $late = $every <= 30 ? 5 : 30;
        if ($at->gt($now)) {
            return ['at' => $at, 'state' => 'later', 'min' => (int) ceil(($at->getTimestamp() - $now->getTimestamp()) / 60), 'every' => $every];
        }
        $past = (int) floor(($now->getTimestamp() - $at->getTimestamp()) / 60);

        return ['at' => $at, 'state' => $past > $late ? 'late' : 'now', 'min' => $past, 'every' => $every];
    }

    /**
     * The visits after the first days: [stage => ['due' => date, 'from', 'to', 'state' done|upcoming|due|missed, 'at' => when seen]].
     * Seen = any standing check of the mother or of a baby of this birth in the window.
     */
    public static function visits(DeliveryRecord $main, $allLive, ?Carbon $now = null): array
    {
        $now = $now ?: now();
        $born = $main->delivery_date;
        $o = [];
        foreach (self::VISITS as $k => [$from, $to, $day]) {
            $f = $born->copy()->addHours($from); $t = $born->copy()->addHours($to);
            $seen = collect($allLive)->first(fn ($c) => $c->observed_at->gte($f) && $c->observed_at->lt($t));
            $state = $seen ? 'done' : ($now->lt($f) ? 'upcoming' : ($now->lt($t) ? 'due' : 'missed'));
            if (! $seen && $main->pnc_ended_at && $state !== 'missed') {
                $state = 'ended';
            }
            $o[$k] = ['due' => $born->copy()->addDays($day)->startOfDay(), 'from' => $f, 'to' => $t, 'state' => $state, 'at' => $seen ? $seen->observed_at : null];
        }

        return $o;
    }

    // ------------------------------------------------------------------ the board

    /**
     * What the board shows: ['early' => [...], 'due' => [...], 'missed' => [...]], each {main, births, mother, babies,
     * level, signs, dues, visits}. Early: born in the last 2 days. Due/missed: a visit to come or not made.
     */
    public static function board($business_id, ?Carbon $now = null): array
    {
        $now = $now ?: now();
        $out = ['early' => [], 'due' => [], 'missed' => []];
        if (! self::ready()) {
            return $out;
        }
        $recs = DeliveryRecord::where('business_id', $business_id)->whereNull('pnc_ended_at')->where('delivery_date', '>=', $now->copy()->subHours(self::FOLLOW_H + 12))
            ->where('delivery_date', '<=', $now)->with(['mother.patientDetails', 'baby'])->orderBy('delivery_date')->orderBy('id')->get();
        $checks = PostnatalCheck::whereIn('delivery_record_id', $recs->pluck('id'))->whereNull('struck_at')->orderBy('observed_at')->orderBy('id')->get()->groupBy('delivery_record_id');
        $done = [];
        foreach ($recs as $r) {
            if (isset($done[$r->id])) {
                continue;
            }
            $births = $recs->filter(fn ($x) => $x->mother_contact_id === $r->mother_contact_id && abs($x->delivery_date->getTimestamp() - $r->delivery_date->getTimestamp()) <= 6 * 3600)->values();
            foreach ($births as $b) {
                $done[$b->id] = true;
            }
            $main = $births->first();
            if (! self::open($main, $now)) {
                continue;
            }
            $mLive = ($checks[$main->id] ?? collect())->where('who', 'mother')->values();
            $all = $mLive;
            $babies = [];
            foreach (self::babies($births) as $b) {
                $bLive = ($checks[$b->id] ?? collect())->where('who', 'baby')->values();
                $all = $all->merge($bLive);
                $last = $bLive->last();
                $babies[] = (object) ['d' => $b, 'last' => $last, 'due' => self::due($main, $b, 'baby', $bLive, $now),
                    'signs' => $last ? array_values(self::signs($last, $b->delivery_date, $b->baby_weight ? (float) $b->baby_weight : null)) : []];
            }
            $mLast = $mLive->last();
            $mSigns = $mLast ? array_values(self::signs($mLast, $main->delivery_date)) : [];
            $signs = array_merge($mSigns, ...array_map(fn ($b) => $b->signs, $babies));
            $x = (object) ['main' => $main, 'births' => $births, 'mother' => (object) ['last' => $mLast, 'due' => self::due($main, $main, 'mother', $mLive, $now), 'signs' => $mSigns],
                'babies' => $babies, 'signs' => $signs, 'level' => collect($signs)->contains(fn ($s) => $s['level'] === 'danger') ? 'danger' : ($signs ? 'warn' : 'ok'),
                'visits' => self::visits($main, $all, $now), 'hours' => (int) floor($main->delivery_date->diffInMinutes($now) / 60)];
            if ($main->delivery_date->gte($now->copy()->subHours(48))) {
                $out['early'][] = $x;
            } elseif (collect($x->visits)->contains(fn ($v) => $v['state'] === 'due')) {
                $out['due'][] = $x;
            } else {
                // the last visit whose time has passed was not made (and none made after it)
                $past = collect($x->visits)->filter(fn ($v) => $v['state'] === 'missed' || $v['state'] === 'done')->last();
                if ($past && $past['state'] === 'missed') {
                    $out['missed'][] = $x;
                }
            }
        }
        // danger first, then a check due or late, then warnings
        $rank = function ($x) {
            if ($x->level === 'danger') {
                return 0;
            }
            $due = collect(array_merge([$x->mother->due], array_map(fn ($b) => $b->due, $x->babies)))->contains(fn ($d) => $d && $d['state'] !== 'later');

            return $due ? 1 : ($x->level === 'warn' ? 2 : 3);
        };
        usort($out['early'], fn ($a, $b) => [$rank($a), $a->main->delivery_date] <=> [$rank($b), $b->main->delivery_date]);

        return $out;
    }

    /** The midwife's bubble: hourly checks due or late; visits missed. [items] */
    public static function forMidwife($business_id): array
    {
        $b = self::board($business_id);
        $o = [];
        $due = 0; $late = 0; $names = [];
        foreach ($b['early'] as $x) {
            $ds = array_filter(array_merge([$x->mother->due], array_map(fn ($y) => $y->due, $x->babies)), fn ($d) => $d && $d['state'] !== 'later');
            if ($ds) {
                $due++;
                $late += collect($ds)->contains(fn ($d) => $d['state'] === 'late') ? 1 : 0;
                $names[] = optional($x->main->mother)->name;
            }
        }
        if ($due) {
            $o[] = ['key' => 'pncdue', 'urgent' => true, 'due' => $due, 'late' => $late, 'names' => implode(', ', array_slice(array_filter($names), 0, 3)), 'url' => url('postnatal')];
        }
        if ($b['missed']) {
            $o[] = ['key' => 'pncmiss', 'urgent' => false, 'missed' => count($b['missed']), 'names' => implode(', ', array_slice(array_filter(array_map(fn ($x) => optional($x->main->mother)->name, $b['missed'])), 0, 3)), 'url' => url('postnatal').'#pnc_missed'];
        }

        return $o;
    }

    /**
     * The doctor's alerts (WardCare::forDoctor): the latest check of each mother and baby of the last day when it brought
     * something new. For the admitting doctor of her stay when she is in a bed, else every doctor.
     */
    public static function forDoctor($business_id, $user_id, $seen): array
    {
        if (! self::on($business_id)) {
            return [];
        }
        $rows = PostnatalCheck::where('business_id', $business_id)->whereNull('struck_at')->where('observed_at', '>=', now()->subHours(self::ALERT_HOURS))
            ->with(['delivery.mother', 'delivery.baby'])->orderBy('observed_at')->orderBy('id')->get()->groupBy(fn ($c) => $c->delivery_record_id.$c->who);
        $out = [];
        foreach ($rows as $list) {
            $last = $list->last();
            $d = $last->delivery;
            if (! $d || isset($seen['pnc'.$last->id]) || $d->pnc_ended_at) {
                continue;
            }
            $main = $last->who === 'mother' ? $d : self::main($d);
            $doc = $main->admission_id ? Admission::where('id', $main->admission_id)->where('status', 'active')->value('admitting_doctor_id') : null;
            if ($doc && (int) $doc !== (int) $user_id) {
                continue;
            }
            $x = self::worries($last, self::before($last), $d->delivery_date, self::birthWeight($last));
            if (! $x) {
                continue;
            }
            $name = $last->who === 'mother' ? optional($d->mother)->name : __('postnatal.baby_of', ['name' => optional($d->mother)->name]);
            $out[] = ['key' => 'pnc'.$last->id, 'kind' => 'postnatal', 'urgent' => collect($x)->contains(fn ($s) => $s['level'] === 'danger'), 'icon' => $last->who === 'mother' ? 'fa-female' : 'fa-baby',
                'title' => __('postnatal.al_title', ['name' => $name]), 'sub' => implode(' · ', array_column($x, 'text')).' · '.$last->observed_at->format('H:i')];
        }

        return $out;
    }

    public static function openUrl($business_id, string $key): ?string
    {
        if (! preg_match('/^pnc(\d+)$/', $key, $m)) {
            return null;
        }
        $c = PostnatalCheck::where('business_id', $business_id)->find((int) $m[1]);
        if (! $c || ! $c->delivery) {
            return null;
        }

        return url('postnatal/'.self::main($c->delivery)->id);
    }

    // ------------------------------------------------------------------ mistakes, the end

    public static function strikeRefusal(PostnatalCheck $c, $user, $reason): ?string
    {
        if ($c->struck_at) {
            return __('postnatal.err_strike_done');
        }
        if ((int) $c->recorded_by !== (int) $user->id && ! $user->hasRole('Admin#'.$c->business_id)) {
            return __('postnatal.err_strike_who');
        }
        if (mb_strlen(trim((string) $reason)) < 3) {
            return __('postnatal.err_strike_reason');
        }

        return null;
    }

    public static function strike(PostnatalCheck $c, $user, $reason): void
    {
        $c->forceFill(['struck_at' => now(), 'struck_by' => $user->id, 'struck_reason' => mb_substr(trim((string) $reason), 0, 191)])->save();
        WoundCare::postnatalStruck($c);
    }

    /** The follow-up ends (all visits made, moved, followed elsewhere, a death): the reminders stop. */
    public static function end(DeliveryRecord $main, string $reason, $note, int $user_id): ?string
    {
        if ($main->pnc_ended_at) {
            return __('postnatal.err_ended');
        }
        if (! in_array($reason, self::END, true)) {
            return __('postnatal.err_end_reason');
        }
        $note = trim((string) $note);
        if ($reason === 'other' && mb_strlen($note) < 3) {
            return __('postnatal.err_end_note');
        }
        foreach (self::births($main) as $b) { // twins: the whole birth
            $b->forceFill(['pnc_ended_at' => now(), 'pnc_end_reason' => $reason, 'pnc_end_note' => $note !== '' ? mb_substr($note, 0, 255) : null, 'pnc_ended_by' => $user_id])->save();
        }
        $main->refresh();

        return null;
    }

    /** The message to the mother for a visit (it never says more than the visit). */
    public static function message(DeliveryRecord $main, string $stage, $business_name): string
    {
        $v = self::visits($main, collect());

        return __('postnatal.wa_text', ['name' => optional($main->mother)->name, 'visit' => __('postnatal.v_'.$stage), 'date' => $v[$stage]['due']->format('d/m/Y'), 'place' => $business_name]);
    }

    /** The vaccines of birth for this baby (the vaccination register): [vaccine label => given?], the ones switched off left out. */
    public static function birthVaccines($business_id, $contact_id): array
    {
        if (! $contact_id || ! Schema::hasTable('vaccinations')) {
            return [];
        }
        $given = DB::table('vaccinations')->where('business_id', $business_id)->where('contact_id', $contact_id)->whereNull('voided_at')->get(['vaccine', 'dose'])
            ->map(fn ($r) => $r->vaccine.'.'.$r->dose)->flip();
        $off = (array) Vaccines::off($business_id);
        $o = [];
        foreach (['bcg.1', 'opv.0', 'hepb0.1'] as $k) {
            if (in_array($k, $off, true)) {
                continue;
            }
            [$v, $n] = explode('.', $k);
            $o[Vaccines::name($v, (int) $n)] = isset($given[$k]);
        }

        return $o;
    }

    // ------------------------------------------------------------------ the monthly report

    /** For the Ministry's report: [mothers seen in 2 days, babies seen in 2 days, mothers seen at 6 weeks, postnatal contacts, family planning chosen]. */
    public static function monthly($business_id, $from, $to): array
    {
        if (! self::ready()) {
            return ['m2' => 0, 'b2' => 0, 'm6' => 0, 'contacts' => 0, 'fp' => 0];
        }
        $rows = DB::table('postnatal_checks as c')->join('delivery_records as d', 'd.id', '=', 'c.delivery_record_id')->where('c.business_id', $business_id)->whereNull('c.struck_at')
            ->whereNull('d.deleted_at')->whereBetween('c.observed_at', [$from, $to])->get(['c.delivery_record_id', 'c.who', 'c.stage', 'c.fp_method']);

        return [
            'm2' => $rows->where('who', 'mother')->where('stage', 'early')->pluck('delivery_record_id')->unique()->count(),
            'b2' => $rows->where('who', 'baby')->where('stage', 'early')->pluck('delivery_record_id')->unique()->count(),
            'm6' => $rows->where('who', 'mother')->where('stage', 'week6')->pluck('delivery_record_id')->unique()->count(),
            'contacts' => $rows->map(fn ($r) => $r->delivery_record_id.$r->who.$r->stage)->unique()->count(),
            'fp' => $rows->where('who', 'mother')->filter(fn ($r) => $r->fp_method && $r->fp_method !== 'none')->pluck('delivery_record_id')->unique()->count(),
        ];
    }
}
