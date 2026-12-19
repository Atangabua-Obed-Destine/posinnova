<?php

namespace App\Utils;

use App\Contact;
use App\DeliveryRecord;
use App\NewbornResus as Resus;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova maternity: a newborn who did not breathe at birth, helped to breathe as "Helping Babies Breathe" (the
 * American Academy of Pediatrics / WHO course taught in Cameroon's maternities) teaches.
 *
 *  - Dry and rub the baby at once; clear the mouth only when needed; not breathing → bag and mask within the Golden
 *    Minute (60 seconds after the birth); check the heart rate; under 100: improve the ventilation; under 60 after
 *    good ventilation: chest compressions (3 to 1) and adrenaline where it is done. When there is no heart rate after
 *    10 minutes of good ventilation, stopping may be decided.
 *  - Written while it happens (a clock started at the birth fills the times) or after, from memory or the paper.
 *  - A baby who lives is watched more closely after (the postnatal checks every 30 minutes for 6 hours) and the doctor
 *    is told. A baby who never had a heart beat is a fresh stillbirth; one who had and died, a neonatal death.
 *  - A record entered by mistake is crossed out with a reason, never deleted.
 */
class NewbornResus
{
    const TIMES = ['dried_s', 'suction_s', 'vent_s', 'breath_s', 'compress_s', 'adrenaline_s', 'outcome_s'];

    const OUTCOMES = ['breathing', 'special', 'referred', 'died'];

    const GOLDEN = 60;

    public static function ready(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('newborn_resus');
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

    /** Who may be named as having helped the baby: the staff. */
    public static function staff($business_id): array
    {
        return \App\User::forDropdown($business_id, false)->toArray();
    }

    /** "1:30" → 90 seconds; "3" → 3 minutes; "" → null; false when it cannot be read. */
    public static function seconds($x)
    {
        $x = trim((string) $x);
        if ($x === '') {
            return null;
        }
        if (preg_match('/^(\d{1,2})\s*[:h\']\s*(\d{1,2})$/u', $x, $m)) {
            return (int) $m[2] < 60 ? (int) $m[1] * 60 + (int) $m[2] : false;
        }
        if (preg_match('/^\d{1,2}$/', $x)) {
            return (int) $x * 60;
        }

        return false;
    }

    /** 90 → "1:30" */
    public static function clock(?int $s): string
    {
        return $s === null ? '' : intdiv($s, 60).':'.sprintf('%02d', $s % 60);
    }

    /** Reads the form: [values, refusal]. */
    public static function read(array $in): array
    {
        $v = [];
        foreach (self::TIMES as $k) {
            $s = self::seconds($in[$k] ?? '');
            if ($s === false) {
                return [[], __('resus.err_time', ['what' => __('resus.t_'.$k)])];
            }
            if ($s !== null && $s > 3600) {
                return [[], __('resus.err_time_long', ['what' => __('resus.t_'.$k)])];
            }
            $v[$k] = $s;
        }
        $hr = [];
        foreach ((array) ($in['hr_t'] ?? []) as $i => $t) {
            $b = trim((string) (($in['hr_v'] ?? [])[$i] ?? ''));
            if (trim((string) $t) === '' && $b === '') {
                continue;
            }
            $s = self::seconds($t);
            if ($s === false || $s === null || $s > 3600) {
                return [[], __('resus.err_time', ['what' => __('resus.t_hr')])];
            }
            if (! ctype_digit($b) || (int) $b > 250) {
                return [[], __('resus.err_hr')];
            }
            $hr[] = [$s, (int) $b];
        }
        usort($hr, fn ($a, $b) => $a[0] <=> $b[0]);
        $v['hr'] = $hr;
        foreach (['apgar_1', 'apgar_5', 'apgar_10'] as $k) {
            $x = trim((string) ($in[$k] ?? ''));
            if ($x !== '' && (! ctype_digit($x) || (int) $x > 10)) {
                return [[], __('resus.err_apgar')];
            }
            $v[$k] = $x === '' ? null : (int) $x;
        }
        $vm = trim((string) ($in['vent_min'] ?? ''));
        if ($vm !== '' && (! ctype_digit($vm) || (int) $vm > 60)) {
            return [[], __('resus.err_vent_min')];
        }
        $v['vent_min'] = $vm === '' ? null : (int) $vm;
        $v['meconium'] = ! empty($in['meconium']);
        $v['oxygen'] = ! empty($in['oxygen']);
        $v['hr_ever'] = in_array($in['hr_ever'] ?? null, ['yes', 'no'], true) ? $in['hr_ever'] === 'yes' : null;
        $v['adrenaline_dose'] = mb_substr(trim((string) ($in['adrenaline_dose'] ?? '')), 0, 40) ?: null;
        $v['outcome'] = in_array($in['outcome'] ?? null, self::OUTCOMES, true) ? $in['outcome'] : null;
        $v['done_by'] = ctype_digit((string) ($in['done_by'] ?? '')) ? (int) $in['done_by'] : null;
        $v['helpers'] = mb_substr(trim((string) ($in['helpers'] ?? '')), 0, 190) ?: null;
        $v['note'] = mb_substr(trim((string) ($in['note'] ?? '')), 0, 500) ?: null;

        return [$v, null];
    }

    /** Why it cannot be recorded, or null. */
    public static function refusal($business_id, ?DeliveryRecord $d, Contact $mother, array $v, Carbon $born): ?string
    {
        if (! $v['outcome']) {
            return __('resus.err_outcome');
        }
        if (! $v['done_by'] || ! array_key_exists($v['done_by'], self::staff($business_id))) {
            return __('resus.err_who');
        }
        if ($born->gt(now()->addMinutes(2))) {
            return __('resus.err_future');
        }
        if ($born->lt(now()->subDays(7))) {
            return __('resus.err_old');
        }
        if ($d && ($d->baby_outcome ?? 'alive') === 'stillbirth_macerated') {
            return __('resus.err_macerated');
        }
        if ($d && self::forDelivery($d->id)) {
            return __('resus.err_twice');
        }
        if (! $d && Resus::where('business_id', $business_id)->where('mother_contact_id', $mother->id)->whereNull('struck_at')->whereBetween('born_at', [$born->copy()->subHours(2), $born->copy()->addHours(2)])->exists()) {
            return __('resus.err_twice');
        }
        if ($v['vent_s'] === null && $v['vent_min']) {
            return __('resus.err_vent_when');
        }
        if ($v['compress_s'] !== null && $v['vent_s'] === null) {
            return __('resus.err_compress_alone');
        }
        if ($v['compress_s'] !== null && $v['vent_s'] !== null && $v['compress_s'] < $v['vent_s']) {
            return __('resus.err_compress_before');
        }
        $beats = array_filter($v['hr'], fn ($h) => $h[1] > 0);
        if ($v['hr_ever'] === false && ($beats || $v['breath_s'] !== null || ($v['apgar_1'] ?? 0) > 0 || ($v['apgar_5'] ?? 0) > 0)) {
            return __('resus.err_alive');
        }
        if ($v['outcome'] === 'died' && $v['hr_ever'] === null) {
            return __('resus.err_hr_ever');
        }
        if ($v['outcome'] !== 'died' && $v['hr_ever'] === false) {
            return __('resus.err_alive_outcome');
        }
        $last = max(array_merge(array_filter([$v['dried_s'], $v['suction_s'], $v['vent_s'], $v['breath_s'], $v['compress_s'], $v['adrenaline_s']], fn ($x) => $x !== null), array_column($v['hr'], 0), [0]));
        if ($v['outcome_s'] !== null && $v['outcome_s'] < $last) {
            return __('resus.err_outcome_time', ['time' => self::clock($last)]);
        }

        return null;
    }

    /** "Have you checked?" */
    public static function unusual(array $v): array
    {
        $w = [];
        $slow = array_filter($v['hr'], fn ($h) => $h[1] < 60);
        if ($v['compress_s'] !== null && $v['hr'] && ! $slow) {
            $w[] = Unusual::warning('resus_compress', __('resus.w_compress'), false);
        }
        if ($v['adrenaline_s'] !== null && $v['compress_s'] === null) {
            $w[] = Unusual::warning('resus_adrenaline', __('resus.w_adrenaline'), false);
        }
        $vent = $v['vent_min'] ?? ($v['vent_s'] !== null && $v['outcome_s'] !== null ? (int) floor(($v['outcome_s'] - $v['vent_s']) / 60) : null);
        if ($v['outcome'] === 'died' && $v['hr_ever'] === false && $vent !== null && $vent < 10) {
            $w[] = Unusual::warning('resus_stopped', __('resus.w_stopped', ['min' => $vent]), true);
        }
        if ($v['outcome'] === 'died' && ($v['apgar_5'] ?? 0) >= 7) {
            $w[] = Unusual::warning('resus_apgar', __('resus.w_apgar'), true);
        }
        if ($v['outcome'] === 'died' && $v['breath_s'] !== null) {
            $w[] = Unusual::warning('resus_breathed', __('resus.w_breathed'), false);
        }

        return $w;
    }

    public static function forDelivery($delivery_id): ?Resus
    {
        return self::ready() ? Resus::where('delivery_record_id', $delivery_id)->whereNull('struck_at')->orderByDesc('id')->first() : null;
    }

    /** Records it; the birth record learns that the baby needed help (closer checks after). */
    public static function record($business_id, ?DeliveryRecord $d, Contact $mother, array $v, Carbon $born, int $user_id, array $warnings = []): Resus
    {
        return DB::transaction(function () use ($business_id, $d, $mother, $v, $born, $user_id, $warnings) {
            $r = Resus::create(['business_id' => $business_id, 'delivery_record_id' => optional($d)->id, 'mother_contact_id' => $mother->id,
                'baby_contact_id' => optional($d)->baby_contact_id, 'born_at' => $born->copy()->second(0), 'meconium' => $v['meconium'],
                'dried_s' => $v['dried_s'], 'suction_s' => $v['suction_s'], 'vent_s' => $v['vent_s'], 'vent_min' => $v['vent_min'], 'breath_s' => $v['breath_s'],
                'hr' => $v['hr'] ?: null, 'hr_ever' => $v['hr_ever'] ?? ($v['outcome'] !== 'died' ? true : null), 'compress_s' => $v['compress_s'], 'adrenaline_s' => $v['adrenaline_s'],
                'adrenaline_dose' => $v['adrenaline_dose'], 'oxygen' => $v['oxygen'], 'apgar_1' => $v['apgar_1'], 'apgar_5' => $v['apgar_5'], 'apgar_10' => $v['apgar_10'],
                'outcome' => $v['outcome'], 'outcome_s' => $v['outcome_s'], 'done_by' => $v['done_by'], 'helpers' => $v['helpers'],
                'warnings' => $warnings ? array_column($warnings, 'text') : null, 'note' => $v['note'], 'recorded_by' => $user_id]);
            if ($d) {
                self::markDelivery($d);
            }

            return $r;
        });
    }

    /** The birth record says whether the baby needed help (from the records still standing). */
    public static function markDelivery(DeliveryRecord $d): void
    {
        if (! Schema::hasColumn('delivery_records', 'needed_help')) {
            return;
        }
        $r = self::forDelivery($d->id);
        DeliveryRecord::where('id', $d->id)->update(['needed_help' => $r && $r->outcome !== 'died' ? 1 : 0]);
        // the Apgar scores the birth record does not have yet (each on its own)
        $fresh = DeliveryRecord::find($d->id);
        $fill = array_filter(['apgar_1min' => $r && $fresh && $fresh->apgar_1min === null ? $r->apgar_1 : null, 'apgar_5min' => $r && $fresh && $fresh->apgar_5min === null ? $r->apgar_5 : null], fn ($x) => $x !== null);
        if ($fill) {
            DeliveryRecord::where('id', $d->id)->update($fill);
        }
    }

    /** A resuscitation written before the birth record (from the labour ward): joined to it when the birth is recorded. */
    public static function attach(DeliveryRecord $d): void
    {
        if (! self::ready()) {
            return;
        }
        $born = Carbon::parse($d->delivery_date);
        $r = Resus::where('business_id', $d->business_id)->where('mother_contact_id', $d->mother_contact_id)->whereNull('delivery_record_id')->whereNull('struck_at')
            ->whereBetween('born_at', [$born->copy()->subHours(3), $born->copy()->addHours(3)])->orderBy('id')->first();
        if ($r && ! self::forDelivery($d->id)) {
            $r->update(['delivery_record_id' => $d->id, 'baby_contact_id' => $d->baby_contact_id]);
            self::markDelivery($d);
        }
    }

    /** Only the one who wrote it, with a reason. */
    public static function strikeRefusal(Resus $r, $user, string $why): ?string
    {
        if ($r->struck_at) {
            return __('resus.err_struck');
        }
        if ((int) $r->recorded_by !== (int) optional($user)->id) {
            return __('resus.err_strike_who');
        }
        if (mb_strlen(trim($why)) < 3) {
            return __('resus.err_strike_why');
        }

        return null;
    }

    public static function strike(Resus $r, $user, string $why): void
    {
        DB::transaction(function () use ($r, $user, $why) {
            $r->update(['struck_at' => now(), 'struck_by' => $user->id, 'struck_reason' => mb_substr(trim($why), 0, 255)]);
            if ($r->delivery_record_id && ($d = DeliveryRecord::find($r->delivery_record_id))) {
                self::markDelivery($d);
            }
        });
    }

    /** The Golden Minute: bag and mask begun within 60 seconds. */
    public static function golden(Resus $r): ?bool
    {
        return $r->vent_s === null ? null : $r->vent_s <= self::GOLDEN;
    }

    /** What the record says, in order: [[seconds, words], ...]. */
    public static function timeline(Resus $r): array
    {
        $t = [];
        foreach (['dried_s', 'suction_s', 'vent_s', 'breath_s', 'compress_s', 'adrenaline_s'] as $k) {
            if ($r->$k !== null) {
                $t[] = [$r->$k, __('resus.t_'.$k).($k === 'adrenaline_s' && $r->adrenaline_dose ? ' ('.$r->adrenaline_dose.')' : '')];
            }
        }
        foreach ((array) $r->hr as $h) {
            $t[] = [$h[0], __('resus.hr_line', ['n' => $h[1]])];
        }
        if ($r->outcome_s !== null) {
            $t[] = [$r->outcome_s, __('resus.o_'.$r->outcome)];
        }
        usort($t, fn ($a, $b) => $a[0] <=> $b[0]);

        return $t;
    }

    /** What to do now for a baby who lives (the message after saving). */
    public static function after(Resus $r): string
    {
        return $r->outcome === 'died' ? __('resus.after_died') : __('resus.after_'.$r->outcome);
    }

    /** For the doctor: a baby helped to breathe in the last day who lives (to examine). */
    public static function forDoctor($business_id, $user_id, $seen): array
    {
        if (! self::ready()) {
            return [];
        }
        $out = [];
        foreach (Resus::where('business_id', $business_id)->whereNull('struck_at')->where('outcome', '!=', 'died')->where('created_at', '>=', now()->subHours(24))
            ->with('mother')->orderByDesc('id')->limit(10)->get() as $r) {
            $key = 'nrs'.$r->id;
            if (isset($seen[$key])) {
                continue;
            }
            $out[] = ['key' => $key, 'kind' => 'resus', 'urgent' => true, 'icon' => 'fa-baby',
                'title' => __('resus.al_title', ['name' => optional($r->mother)->name]),
                'sub' => implode(' · ', array_filter([__('resus.o_'.$r->outcome), $r->apgar_5 !== null ? 'Apgar 5 min: '.$r->apgar_5 : null, $r->born_at->format('H:i')]))];
        }

        return $out;
    }

    public static function openUrl($business_id, string $key): ?string
    {
        if (! preg_match('/^nrs(\d+)$/', $key, $m)) {
            return null;
        }

        return Resus::where('business_id', $business_id)->whereKey((int) $m[1])->exists() ? url('newborn-resus/'.$m[1]) : null;
    }

    /** The month's figures. */
    public static function monthly($business_id, $from, $to): array
    {
        $o = ['helped' => 0, 'bag' => 0, 'golden' => 0, 'lived' => 0, 'died' => 0, 'fresh_sb' => 0, 'compress' => 0];
        if (! self::ready()) {
            return $o;
        }
        foreach (Resus::where('business_id', $business_id)->whereNull('struck_at')->whereBetween('born_at', [$from, $to])->get() as $r) {
            $o['helped']++;
            if ($r->vent_s !== null) {
                $o['bag']++;
                if ($r->vent_s <= self::GOLDEN) {
                    $o['golden']++;
                }
            }
            if ($r->outcome === 'died') {
                $o['died']++;
                if ($r->hr_ever === false) {
                    $o['fresh_sb']++;
                }
            } else {
                $o['lived']++;
            }
            if ($r->compress_s !== null) {
                $o['compress']++;
            }
        }

        return $o;
    }
}
