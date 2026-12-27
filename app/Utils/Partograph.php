<?php

namespace App\Utils;

use App\LabourCheck;
use App\LabourWatch;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: watching a labour, the WHO (modified) partograph as Cameroonian labour wards use it.
 *
 *  - A watch per labour; each check keeps only what the midwife measured (the baby's heart, the waters, moulding, the
 *    cervix, the head, contractions, oxytocin and drugs, the mother's pulse, blood pressure, temperature and urine).
 *  - Active phase from 4 cm. The alert line starts at the first point of the active phase and rises 1 cm an hour; the
 *    action line is 4 hours to its right. A point right of the alert line: slow progress (the doctor is told); at or
 *    right of the action line: the doctor must decide now.
 *  - Danger signs call the doctor and tell the midwife at once: the baby's heart under 110 or over 160, moulding +++,
 *    more than 5 contractions in 10 minutes, blood pressure 160/110 or more (or a top number under 90), pulse 120 or
 *    more (or under 60), the action line. Warnings too (told once): meconium or blood in the waters, weak contractions
 *    in the active phase, 140/90, fever, protein or acetone ++, the alert line.
 *  - Timers: latent phase over 8 hours, waters broken over 18 hours, full dilatation without birth over 2 hours (a
 *    first baby) or 1 hour.
 *  - Checks every 30 minutes (every 15 at full dilatation), the cervix every 4 hours: due, then late on the board and in
 *    the midwife's bubble.
 *  - A check entered by mistake is crossed out with a reason (shown struck through), never deleted.
 */
class Partograph
{
    const ACTIVE_CM = 4;

    const EVERY = 30;

    const EVERY_FULL = 15;

    const VE_EVERY = 240;

    const LATE_AFTER = 5;

    const LATENT_MAX_H = 8;

    const MEMBRANES_H = 18;

    const ALERT_HOURS = 12;

    const LIQUOR = ['I', 'C', 'M', 'B', 'A'];

    /** form field => column */
    const FIELDS = ['fhr' => 'fhr', 'liquor' => 'liquor', 'moulding' => 'moulding', 'dilatation' => 'dilatation', 'descent' => 'descent',
        'contractions' => 'contractions', 'contraction_sec' => 'contraction_sec', 'oxytocin' => 'oxytocin', 'drugs' => 'drugs', 'pulse' => 'pulse',
        'bp_systolic' => 'bp_systolic', 'bp_diastolic' => 'bp_diastolic', 'temperature' => 'temperature', 'urine_protein' => 'urine_protein',
        'urine_acetone' => 'urine_acetone', 'urine_ml' => 'urine_ml', ];

    /** Numbers the form accepts: [min, max] */
    const RANGE = ['fhr' => [50, 240], 'moulding' => [0, 3], 'dilatation' => [0, 10], 'descent' => [0, 5], 'contractions' => [0, 10],
        'contraction_sec' => [1, 3], 'pulse' => [30, 220], 'bp_systolic' => [50, 260], 'bp_diastolic' => [20, 180], 'temperature' => [33, 43], 'urine_ml' => [0, 3000], ];

    const PLUS = ['0', '+', '++', '+++'];

    public static function ready(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('labour_checks');
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'maternity');
    }

    public static function mayRecord($user): bool
    {
        return (bool) $user && $user->can('delivery.record');
    }

    public static function mayView($user): bool
    {
        return (bool) $user && ($user->can('delivery.record') || $user->can('antenatal.view') || $user->can('consultation.create'));
    }

    /** The checks still standing, oldest first. */
    public static function live($checks)
    {
        return collect($checks)->whereNull('struck_at')->sortBy(fn ($c) => $c->observed_at->format('YmdHis').sprintf('%012d', $c->id))->values();
    }

    public static function checks(LabourWatch $w)
    {
        return LabourCheck::where('labour_watch_id', $w->id)->with(['recordedBy', 'struckBy'])->orderBy('observed_at')->orderBy('id')->get();
    }

    /** A first baby (the second stage may last longer). */
    public static function firstBaby(LabourWatch $w): bool
    {
        return $w->para !== null ? (int) $w->para === 0 : (int) $w->gravida === 1;
    }

    /** The start of the active phase: the first point at 4 cm or more ['at' => Carbon, 'cm' => float], or null. */
    public static function activeStart($live): ?array
    {
        $c = collect($live)->first(fn ($c) => $c->dilatation !== null && (float) $c->dilatation >= self::ACTIVE_CM);

        return $c ? ['at' => $c->observed_at->copy(), 'cm' => (float) $c->dilatation] : null;
    }

    /** When the alert line reaches $cm (the action line: 4 hours later). */
    public static function alertAt(array $start, float $cm): Carbon
    {
        return $start['at']->copy()->addSeconds((int) round(max(0, $cm - $start['cm']) * 3600));
    }

    /** Where a cervix point stands: latent | ok | alert | action | full. */
    public static function place($c, ?array $start): ?string
    {
        if (! $c || $c->dilatation === null) {
            return null;
        }
        $cm = (float) $c->dilatation;
        if ($cm >= 10) {
            return 'full';
        }
        if (! $start || $cm < self::ACTIVE_CM || $c->observed_at->lt($start['at'])) {
            return 'latent';
        }
        $alert = self::alertAt($start, $cm);
        if ($c->observed_at->gte($alert->copy()->addHours(4))) {
            return 'action';
        }

        return $c->observed_at->gt($alert) ? 'alert' : 'ok';
    }

    /** The first standing point at full dilatation (10 cm), or null. */
    public static function fullAt($live): ?Carbon
    {
        $c = collect($live)->first(fn ($c) => $c->dilatation !== null && (float) $c->dilatation >= 10);

        return $c ? $c->observed_at->copy() : null;
    }

    /**
     * What a check says, each sign [level danger|warn, text]: keyed so that the same sign at the next check is not new.
     * $start: the active phase (for the cervix and weak contractions).
     */
    public static function signs($c, ?array $start = null): array
    {
        $o = [];
        $d = function ($k, $t, $v = []) use (&$o) { $o[$k] = ['level' => 'danger', 'text' => __('labour.s_'.$t, $v)]; };
        $w = function ($k, $t, $v = []) use (&$o) { $o[$k] = ['level' => 'warn', 'text' => __('labour.s_'.$t, $v)]; };
        if ($c->fhr) {
            if ($c->fhr < 110) {
                $d('fhr', 'fhr_low', ['v' => $c->fhr]);
            } elseif ($c->fhr > 160) {
                $d('fhr', 'fhr_high', ['v' => $c->fhr]);
            }
        }
        if ($c->liquor === 'M') {
            $w('liquor', 'liquor_m');
        } elseif ($c->liquor === 'B') {
            $w('liquor', 'liquor_b');
        }
        if ((int) $c->moulding === 3) {
            $d('moulding', 'moulding');
        }
        if ($c->contractions !== null) {
            if ($c->contractions > 5) {
                $d('ctx', 'ctx_many', ['v' => $c->contractions]);
            } elseif ($c->contractions <= 2 && $start && $c->observed_at->gte($start['at'])) {
                $w('ctx', 'ctx_few', ['v' => $c->contractions]);
            }
        }
        $bp = $c->bp_systolic ? $c->bp_systolic.($c->bp_diastolic ? '/'.$c->bp_diastolic : '') : null;
        if ($c->bp_systolic || $c->bp_diastolic) {
            if ($c->bp_systolic >= 160 || $c->bp_diastolic >= 110) {
                $d('bp', 'bp_severe', ['v' => $bp ?: '–/'.$c->bp_diastolic]);
            } elseif ($c->bp_systolic && $c->bp_systolic < 90) {
                $d('bp', 'bp_low', ['v' => $bp]);
            } elseif ($c->bp_systolic >= 140 || $c->bp_diastolic >= 90) {
                $w('bp', 'bp_high', ['v' => $bp ?: '–/'.$c->bp_diastolic]);
            }
        }
        if ($c->pulse) {
            if ($c->pulse >= 120) {
                $d('pulse', 'pulse_high', ['v' => $c->pulse]);
            } elseif ($c->pulse < 60) {
                $d('pulse', 'pulse_low', ['v' => $c->pulse]);
            }
        }
        if ($c->temperature !== null && (float) $c->temperature > 0) {
            $t = rtrim(rtrim(number_format((float) $c->temperature, 1, '.', ''), '0'), '.');
            if ((float) $c->temperature >= 38) {
                $w('temp', 'fever', ['v' => $t]);
            } elseif ((float) $c->temperature < 35) {
                $w('temp', 'temp_low', ['v' => $t]);
            }
        }
        if (in_array($c->urine_protein, ['++', '+++'], true)) {
            $w('protein', 'protein', ['v' => $c->urine_protein]);
        }
        if (in_array($c->urine_acetone, ['++', '+++'], true)) {
            $w('acetone', 'acetone', ['v' => $c->urine_acetone]);
        }
        $place = self::place($c, $start);
        if ($place === 'action') {
            $d('line', 'action_line', ['cm' => self::cm($c->dilatation)]);
        } elseif ($place === 'alert') {
            $w('line', 'alert_line', ['cm' => self::cm($c->dilatation)]);
        }

        return $o;
    }

    public static function cm($v): string
    {
        return rtrim(rtrim(number_format((float) $v, 1, '.', ''), '0'), '.');
    }

    /** The standing check before this one, or null. */
    public static function before(LabourCheck $c): ?LabourCheck
    {
        return LabourCheck::where('labour_watch_id', $c->labour_watch_id)->whereNull('struck_at')->where('id', '!=', $c->id)
            ->where(fn ($q) => $q->where('observed_at', '<', $c->observed_at)->orWhere(fn ($q) => $q->where('observed_at', $c->observed_at)->where('id', '<', $c->id)))
            ->orderByDesc('observed_at')->orderByDesc('id')->first();
    }

    /**
     * What should make the doctor come at this check: its signs that were not there at the check before (the same
     * meconium again does not call twice; a worse level does). [['level' => , 'text' => ], ...], dangers first.
     */
    public static function worries(LabourCheck $c, ?array $start = null, ?LabourCheck $before = null): array
    {
        $now = self::signs($c, $start);
        $was = $before ? self::signs($before, $start) : [];
        $out = [];
        foreach ($now as $k => $s) {
            if (! isset($was[$k]) || ($was[$k]['level'] === 'warn' && $s['level'] === 'danger')) {
                $out[] = $s;
            }
        }
        usort($out, fn ($a, $b) => ($a['level'] === 'danger' ? 0 : 1) <=> ($b['level'] === 'danger' ? 0 : 1));

        return $out;
    }

    /** "Tell the doctor now: …" for the midwife after a save, or null. */
    public static function tellNow(LabourCheck $c, LabourWatch $w): ?string
    {
        $live = self::live(self::checks($w));
        $x = self::worries($c, self::activeStart($live), self::before($c));

        return $x ? __('labour.tell_now', ['what' => implode(' · ', array_column($x, 'text'))]) : null;
    }

    /**
     * The labour's own timers, now: latent phase too long, waters broken too long, full dilatation too long.
     * [key => ['level', 'text']]
     */
    public static function timers(LabourWatch $w, $live, ?Carbon $now = null): array
    {
        $now = $now ?: now();
        if ($w->status !== 'open' || CaesareanCare::operation($w)) {
            return [];
        }
        $o = [];
        $full = self::fullAt($live);
        $start = self::activeStart($live);
        if ($full) {
            $max = self::firstBaby($w) ? 120 : 60;
            if ($full->diffInMinutes($now, false) > $max) {
                $o['full'] = ['level' => 'danger', 'text' => __('labour.t_full', ['h' => $max / 60, 'time' => $full->format('H:i')])];
            }
        } elseif (! $start) {
            $first = collect($live)->first(fn ($c) => $c->dilatation !== null);
            $from = $first ? $first->observed_at : $w->started_at;
            if ($from && $from->diffInMinutes($now, false) > self::LATENT_MAX_H * 60) {
                $o['latent'] = ['level' => 'warn', 'text' => __('labour.t_latent', ['h' => (int) floor($from->diffInMinutes($now) / 60)])];
            }
        }
        if ($w->membranes_at && $w->membranes_at->diffInMinutes($now, false) > self::MEMBRANES_H * 60) {
            $o['waters'] = ['level' => 'warn', 'text' => __('labour.t_waters', ['h' => (int) floor($w->membranes_at->diffInMinutes($now) / 60)])];
        }

        return $o;
    }

    /**
     * When the next check is due: ['at', 'state' later|now|late, 'min', 'every', 've' => [at, state, min] or null].
     * The first check is due at once.
     */
    public static function due(LabourWatch $w, $live, ?Carbon $now = null): ?array
    {
        $now = $now ?: now();
        if ($w->status !== 'open' || CaesareanCare::operation($w)) { // in the theatre: her checks are not the labour ward's now
            return null;
        }
        $last = collect($live)->last();
        $full = self::fullAt($live);
        $every = $full ? self::EVERY_FULL : self::EVERY;
        $state = function (Carbon $at) use ($now) {
            $past = (int) floor(($now->getTimestamp() - $at->getTimestamp()) / 60);
            if ($at->gt($now)) {
                return ['at' => $at, 'state' => 'later', 'min' => (int) ceil(($at->getTimestamp() - $now->getTimestamp()) / 60)];
            }

            return ['at' => $at, 'state' => $past > self::LATE_AFTER ? 'late' : 'now', 'min' => max(0, $past)];
        };
        $out = $state($last ? $last->observed_at->copy()->addMinutes($every) : $w->started_at->copy()) + ['every' => $every, 've' => null];
        if (! $full) {
            $cx = collect($live)->filter(fn ($c) => $c->dilatation !== null)->last();
            $out['ve'] = $state($cx ? $cx->observed_at->copy()->addMinutes(self::VE_EVERY) : $w->started_at->copy());
        }

        return $out;
    }

    /** The values of a form, checked: [values, error or null]. */
    public static function read(array $in): array
    {
        $v = [];
        foreach (self::FIELDS as $f => $col) {
            $x = isset($in[$f]) ? trim(str_replace(',', '.', (string) $in[$f])) : '';
            if ($x === '') {
                continue;
            }
            if ($f === 'liquor') {
                if (! in_array($x, self::LIQUOR, true)) {
                    return [[], __('labour.err_value', ['what' => __('labour.f_liquor')])];
                }
                $v[$col] = $x;
            } elseif (in_array($f, ['urine_protein', 'urine_acetone'], true)) {
                if (! in_array($x, self::PLUS, true)) {
                    return [[], __('labour.err_value', ['what' => __('labour.f_'.$f)])];
                }
                $v[$col] = $x;
            } elseif (in_array($f, ['oxytocin', 'drugs'], true)) {
                $v[$col] = mb_substr($x, 0, $f === 'drugs' ? 191 : 40);
            } else {
                [$lo, $hi] = self::RANGE[$f];
                if (! is_numeric($x) || (float) $x < $lo || (float) $x > $hi) {
                    return [[], __('labour.err_range', ['what' => __('labour.f_'.$f), 'min' => $lo, 'max' => $hi])];
                }
                $v[$col] = $f === 'dilatation' ? round((float) $x * 2) / 2 : ($f === 'temperature' ? round((float) $x, 1) : (int) round((float) $x));
            }
        }
        if (isset($v['bp_systolic'], $v['bp_diastolic']) && $v['bp_diastolic'] >= $v['bp_systolic']) {
            return [[], __('labour.err_bp')];
        }
        if (! $v && trim((string) ($in['note'] ?? '')) === '') {
            return [[], __('labour.err_empty')];
        }

        return [$v, null];
    }

    /** Why this check cannot be saved against the ones already standing (the cervix does not close), or null. */
    public static function refusal(LabourWatch $w, array $v, Carbon $at): ?string
    {
        if ($w->status !== 'open') {
            return __('labour.err_closed');
        }
        if ($at->gt(now()->addMinutes(2))) {
            return __('labour.err_future');
        }
        if ($at->lt($w->started_at->copy()->subHours(1))) {
            return __('labour.err_before');
        }

        return null;
    }

    /** A warning to confirm (Unusual): the cervix smaller than at the check before. */
    public static function unusual(LabourWatch $w, array $v, Carbon $at): array
    {
        if (! isset($v['dilatation'])) {
            return [];
        }
        $prev = LabourCheck::where('labour_watch_id', $w->id)->whereNull('struck_at')->whereNotNull('dilatation')->where('observed_at', '<=', $at)
            ->orderByDesc('observed_at')->orderByDesc('id')->first();
        if ($prev && (float) $v['dilatation'] < (float) $prev->dilatation) {
            return [Unusual::warning('labour_cervix', __('labour.w_cervix', ['now' => self::cm($v['dilatation']), 'was' => self::cm($prev->dilatation), 'time' => $prev->observed_at->format('H:i')]))];
        }

        return [];
    }

    public static function record(LabourWatch $w, array $v, ?string $note, int $user_id, ?Carbon $at = null): LabourCheck
    {
        return LabourCheck::create($v + ['business_id' => $w->business_id, 'labour_watch_id' => $w->id, 'observed_at' => ($at ?: now())->copy()->second(0),
            'note' => ($n = trim((string) $note)) !== '' ? mb_substr($n, 0, 255) : null, 'recorded_by' => $user_id]);
    }

    /** Why this person may not cross out this check, or null. */
    public static function strikeRefusal(LabourCheck $c, $user, $reason): ?string
    {
        if ($c->struck_at) {
            return __('labour.err_strike_done');
        }
        if (optional($c->watch)->status !== 'open') {
            return __('labour.err_closed');
        }
        if ((int) $c->recorded_by !== (int) $user->id && ! $user->hasRole('Admin#'.$c->business_id)) {
            return __('labour.err_strike_who');
        }
        if (mb_strlen(trim((string) $reason)) < 3) {
            return __('labour.err_strike_reason');
        }

        return null;
    }

    public static function strike(LabourCheck $c, $user, $reason): void
    {
        DB::transaction(function () use ($c, $user, $reason) {
            // what was taken from the cupboard with it goes back (refused once paid: WardStockException)
            if (! empty($c->stock_token) && class_exists(\App\WardStockMove::class)) {
                $mv = \App\WardStockMove::where('token', $c->stock_token)->whereNull('voided_at')->first();
                if ($mv) {
                    WardStock::void($mv, (string) $reason, $user->id);
                }
            }
            $c->forceFill(['struck_at' => now(), 'struck_by' => $user->id, 'struck_reason' => mb_substr(trim($reason), 0, 191)])->save();
        });
    }

    // ------------------------------------------------------------------ the cupboard (oxytocin, drips, the delivery medicines)

    /** Who chooses the labour ward's cupboard. */
    public static function mayManage($user): bool
    {
        return (bool) $user && ($user->can('ward.manage') || $user->can('business_settings.access'));
    }

    /** The cupboard of the labour ward (Clinic settings), else the ward she is admitted in; null: not from stock. */
    public static function ward($business_id, $contact_id = null)
    {
        if (! WardStock::on($business_id)) {
            return null;
        }
        $id = (int) ClinicSettings::get($business_id, 'labour_ward_id');
        $w = $id ? \App\Ward::where('business_id', $business_id)->where('is_active', 1)->find($id) : null;
        if (! $w && $contact_id && ($a = WardCare::activeAdmission($business_id, $contact_id)) && $a->ward_id) {
            $w = \App\Ward::where('business_id', $business_id)->find($a->ward_id);
        }

        return $w;
    }

    /** Words that find the labour medicines and drips in a cupboard (shown first). */
    const ITEM_WORDS = 'oxytoc|syntocinon|misopro|cytotec|ergom|methergin|carbetocin|magnes|mgso|ringer|lactat|chlorure de sodium|sodium chlor|nacl|s[eé]rum|glucos|dextros|perfuseur|giving set|catheter|cath[eé]ter|canul|gant|glove|hydralaz|nifed|labetalol|ampicil|gentamic|metronid|vitamin k|vitamine k|t[eé]trac|chlorhex';

    /** The cupboard's usable items, the labour ones first: rows of WardStock::cupboard + 'labour' => bool. */
    public static function cupboard($ward): array
    {
        if (! $ward) {
            return [];
        }
        $rows = array_values(array_filter(WardStock::cupboard($ward), fn ($r) => $r['usable'] > 0));
        foreach ($rows as &$r) {
            $r['labour'] = (bool) preg_match('/'.self::ITEM_WORDS.'/iu', $r['name']);
            $r['uterotonic'] = (bool) preg_match('/oxytoc|syntocinon|misopro|cytotec|ergom|methergin|carbetocin/iu', $r['name']);
        }
        unset($r);
        usort($rows, fn ($a, $b) => [$b['uterotonic'], $b['labour'], $a['name']] <=> [$a['uterotonic'], $a['labour'], $b['name']]);

        return $rows;
    }

    /** The lines typed in a form (item_{variation} = quantity, how_{variation} = bill|free): [[v, qty, how], ...]. */
    public static function stockLines(array $in): array
    {
        $lines = [];
        foreach ($in as $k => $q) {
            if (preg_match('/^item_(\d+)$/', (string) $k, $m) && trim((string) $q) !== '' && (float) str_replace(',', '.', (string) $q) > 0) {
                $lines[] = ['v' => (int) $m[1], 'qty' => str_replace(',', '.', (string) $q), 'how' => ($in['how_'.$m[1]] ?? '') === 'free' ? 'free' : 'bill'];
            }
        }

        return $lines;
    }

    /** Ended without a birth here: referred, or closed (false labour, gone home). */
    public static function end(LabourWatch $w, string $how, $reason, int $user_id): ?string
    {
        if ($w->status !== 'open') {
            return __('labour.err_closed');
        }
        if (! in_array($how, ['referred', 'closed'], true)) {
            return __('labour.err_end_how');
        }
        $reason = trim((string) $reason);
        if (mb_strlen($reason) < 3) {
            return __('labour.err_end_reason');
        }
        $w->forceFill(['status' => $how, 'end_reason' => mb_substr($reason, 0, 255), 'ended_by' => $user_id, 'ended_at' => now()])->save();

        return null;
    }

    /** The birth was recorded (DeliveryController::store): the watch is over and points to it. */
    public static function delivered($business_id, $watch_id, $delivery_id, int $user_id): void
    {
        if (! self::ready() || ! $watch_id) {
            return;
        }
        LabourWatch::where('business_id', $business_id)->where('id', (int) $watch_id)->where('status', 'open')
            ->update(['status' => 'delivered', 'delivery_record_id' => $delivery_id, 'ended_by' => $user_id, 'ended_at' => now(), 'updated_at' => now()]);
    }

    /** The open watches of a business, with what the board needs. */
    public static function board($business_id)
    {
        if (! self::ready()) {
            return collect();
        }
        $watches = LabourWatch::where('business_id', $business_id)->where('status', 'open')->with(['mother.patientDetails', 'doctor'])->orderBy('started_at')->get();
        CaesareanCare::load($watches);
        $checks = LabourCheck::whereIn('labour_watch_id', $watches->pluck('id'))->whereNull('struck_at')->orderBy('observed_at')->orderBy('id')->get()->groupBy('labour_watch_id');

        return $watches->map(function ($w) use ($checks) {
            $live = $checks[$w->id] ?? collect();
            $start = self::activeStart($live);
            $last = $live->last();
            $cx = $live->filter(fn ($c) => $c->dilatation !== null)->last();
            $fhr = $live->filter(fn ($c) => $c->fhr)->last();
            $signs = $last ? self::signs($last, $start) : [];
            $timers = self::timers($w, $live);
            $all = array_merge(array_values($signs), array_values($timers));
            $level = collect($all)->contains(fn ($s) => $s['level'] === 'danger') ? 'danger' : ($all ? 'warn' : 'ok');

            return (object) ['w' => $w, 'live' => $live, 'last' => $last, 'cx' => $cx, 'fhr' => $fhr, 'place' => self::place($cx, $start),
                'signs' => $all, 'level' => $level, 'due' => self::due($w, $live), 'hours' => (int) floor($w->started_at->diffInMinutes(now()) / 60)];
        })->sortBy(fn ($x) => ['danger' => 0, 'warn' => 1, 'ok' => 2][$x->level].$x->w->started_at->format('YmdHis'))->values();
    }

    /** For the midwife's bubble: checks due now or late: {key, due, late, names, url} or null. */
    public static function forMidwife($business_id): ?array
    {
        $due = self::board($business_id)->filter(fn ($x) => $x->due && ($x->due['state'] !== 'later' || ($x->due['ve'] && $x->due['ve']['state'] === 'late')))->values();
        if ($due->isEmpty()) {
            return null;
        }
        $late = $due->filter(fn ($x) => $x->due['state'] === 'late' || ($x->due['ve'] && $x->due['ve']['state'] === 'late'))->count();

        return ['key' => 'lbrdue', 'due' => $due->count(), 'late' => $late, 'danger' => $due->contains(fn ($x) => $x->level === 'danger'),
            'names' => $due->take(3)->map(fn ($x) => optional($x->w->mother)->name)->filter()->implode(', '),
            'url' => $due->count() === 1 ? url('labour/'.$due->first()->w->id.'/check') : url('labour')];
    }

    /**
     * For the doctor's alerts (WardCare::forDoctor): the latest check of each open labour of the last 12 hours when it
     * brought something new, and the timers; for the doctor of the labour (or every doctor when none is named).
     */
    public static function forDoctor($business_id, $user_id, $seen): array
    {
        if (! self::ready() || ! ClinicSettings::sectionOn($business_id, 'maternity')) {
            return [];
        }
        $out = [];
        $watches = LabourWatch::where('business_id', $business_id)->where('status', 'open')->where(fn ($q) => $q->whereNull('doctor_id')->orWhere('doctor_id', $user_id))
            ->with('mother')->limit(30)->get();
        foreach ($watches as $w) {
            $live = self::live(LabourCheck::where('labour_watch_id', $w->id)->get());
            $start = self::activeStart($live);
            $last = $live->last();
            if ($last && $last->observed_at->gte(now()->subHours(self::ALERT_HOURS)) && ! isset($seen['lbr'.$last->id])) {
                $x = self::worries($last, $start, $live->count() > 1 ? $live[$live->count() - 2] : null);
                if ($x) {
                    $out[] = ['key' => 'lbr'.$last->id, 'kind' => 'labour', 'urgent' => true, 'icon' => 'fa-baby',
                        'title' => __('labour.al_title', ['name' => optional($w->mother)->name]),
                        'sub' => implode(' · ', array_column($x, 'text')).' · '.$last->observed_at->format('H:i')];
                }
            }
            foreach (self::timers($w, $live) as $k => $t) {
                $key = 'lbt'.$w->id.$k;
                if (! isset($seen[$key])) {
                    $out[] = ['key' => $key, 'kind' => 'labour', 'urgent' => $t['level'] === 'danger', 'icon' => 'fa-baby',
                        'title' => __('labour.al_title', ['name' => optional($w->mother)->name]), 'sub' => $t['text']];
                }
            }
        }

        return $out;
    }

    /** Where a doctor's alert leads: the labour's chart. */
    public static function openUrl($business_id, string $key): ?string
    {
        if (preg_match('/^lbr(\d+)$/', $key, $m)) {
            $w = LabourCheck::where('business_id', $business_id)->where('id', (int) $m[1])->value('labour_watch_id');
        } elseif (preg_match('/^lbt(\d+)[a-z]+$/', $key, $m)) {
            $w = LabourWatch::where('business_id', $business_id)->where('id', (int) $m[1])->value('id');
        }

        return ! empty($w) ? url('labour/'.$w) : null;
    }

    /** The next number: LAB-YYYY/0001. */
    public static function nextRef($business_id): string
    {
        $y = now()->format('Y');
        $n = LabourWatch::where('business_id', $business_id)->where('ref_no', 'like', 'LW-'.$y.'/%')->count() + 1;

        return 'LW-'.$y.'/'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}
