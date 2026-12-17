<?php

namespace App\Utils;

use App\WardMedicine;
use Carbon\Carbon;

/**
 * PosInnova hospital: from what the doctor wrote ("3 times daily (TDS)", "q8h", "2 fois par jour", "1-0-1", "SOS",
 * "stat"...) to the hours a dose is due. What cannot be read for certain is never guessed: the medicine is then
 * "to complete" and the nurse sets its hours (App\Utils\MedicineChart).
 */
class MedicineTimes
{
    /** The hours of the hospital's medicine rounds, changed in Clinic settings. */
    const DEFAULTS = ['1' => '08:00', '2' => '08:00, 20:00', '3' => '06:00, 14:00, 22:00', '4' => '00:00, 06:00, 12:00, 18:00', 'night' => '21:00'];

    const WORDS = ['once' => 1, 'one' => 1, 'une' => 1, 'un' => 1, 'two' => 2, 'twice' => 2, 'deux' => 2, 'three' => 3, 'thrice' => 3, 'trois' => 3, 'four' => 4, 'quatre' => 4,
        'five' => 5, 'cinq' => 5, 'six' => 6, 'seven' => 7, 'sept' => 7, 'eight' => 8, 'huit' => 8, 'ten' => 10, 'dix' => 10, 'twelve' => 12, 'douze' => 12];

    /**
     * ['kind' => times|once|prn|unset, 'times' => ['06:00', ...], 'every_days' => 1, 'gap' => hours (prn), 'days' => how long or null].
     */
    public static function read($frequency, $dosage, $duration, array $hours): array
    {
        $out = ['kind' => 'unset', 'times' => [], 'every_days' => 1, 'gap' => null, 'days' => self::days($duration) ?? self::daysIn($frequency)];
        // the frequency first; when the doctor put everything in one box ("1 at night", "stat") the dose says it
        foreach ([$frequency, $dosage] as $text) {
            $r = self::readOne(self::plain($text), $hours);
            if ($r) {
                return array_merge($out, $r);
            }
        }
        if (preg_match('/\b(single dose|dose unique|stat)\b/', self::plain($duration))) {
            $out['kind'] = 'once';
        }

        return $out;
    }

    private static function plain($text): string
    {
        $t = ' '.ClinicAllergies::norm($text).' ';
        // b.d / t.d.s / q.8.h -> bd / tds / q8h, but 2.5 stays 2.5
        $t = preg_replace('/(?<=[a-z0-9])\.(?=[a-z])|(?<=[a-z])\.(?=[a-z0-9 ])/', '', $t);

        return preg_replace('/\s+/', ' ', $t);
    }

    private static function readOne(string $t, array $hours): ?array
    {
        if (trim($t) === '') {
            return null;
        }
        $num = '(\d{1,2}|'.implode('|', array_keys(self::WORDS)).')';
        $n = fn ($x) => ctype_digit((string) $x) ? (int) $x : (self::WORDS[$x] ?? 0);
        $prn = (bool) preg_match('/\b(prn|sos|(when|if|as) (needed|necessary|required)|si besoin|au besoin|si necessaire|en cas de|(if|for|si|when) (pain|fever|douleurs?|fievre|vomiting|vomissements?|convulsions?|fits))\b/', $t);

        $r = null;
        if (preg_match('/\b(week|weekly|semaine|hebdo|month|monthly|mois)\b/', $t)) {
            // once a week; more than that or monthly is set by hand
            if (preg_match('/\b(once|one|1|une|1x|1 ?x) ?(time|x|fois)? ?(a|per|par|every|\/)? ?(week|semaine)\b|^ ?weekly ?$|\bonce weekly\b|\b(every|chaque|tous les|toutes les) (week|semaines?)\b/', $t)) {
                $r = ['times' => self::list($hours, '1'), 'every_days' => 7];
            } else {
                return ['kind' => 'unset'];
            }
        } elseif (preg_match('/\b(alternate days?|every other day|every (2|two|second) days?|(un|1) jour sur (deux|2)|tous les (2|deux) jours)\b/', $t)) {
            $r = ['times' => self::list($hours, '1'), 'every_days' => 2];
        } elseif (preg_match('/\b(every|each|toutes les|tous les|chaque|q|aux?) ?'.$num.' ?-?(h|hr|hrs|hour|hours|heure|heures|hourly|hrly)\b/', $t, $m)
            || preg_match('/\b(?<x>)(?<y>)'.$num.' ?-?(hourly|hrly|horaire)\b/', $t, $m)
            || preg_match('/\b(?<x>)(?<y>)(\d{1,2}) ?h(?:eures?)? ?\/ ?\d{1,2} ?h/', $t, $m) || preg_match('/(?<x>)(?<y>)\/ ?(\d{1,2}) ?h\b/', $t, $m)) {
            $h = $n(isset($m['x']) ? $m[3] : $m[2]);
            $r = self::everyHours($h, $hours);
            if (! $r) {
                return ['kind' => 'unset'];
            }
            $r['gap'] = $h;
        } elseif (preg_match('/\b(hourly|every hour|toutes les heures|chaque heure)\b/', $t)) {
            $r = self::everyHours(1, $hours) + ['gap' => 1];
        } elseif (preg_match('/(?<![\d.])([0-3])\s?[-–]\s?([0-3])\s?[-–]\s?([0-3])(?:\s?[-–]\s?([0-3]))?(?![\d.])/u', $t, $m)) {
            // 1-0-1: morning, midday, evening (and night)
            $p = array_map('intval', array_slice($m, 1));
            $k = count(array_filter($p));
            if ($k === 0) {
                return null;
            }
            $r = ['times' => self::list($hours, $k === 1 && end($p) ? 'night' : (string) $k)];
            if ($k === 1 && count($p) >= 3 && $p[1]) {
                $r['times'] = ['12:00'];
            }
        } elseif (preg_match('/\b'.$num.' ?(x|times?|fois)(?! ?\d| ?(for|pendant|\d))\b/', $t, $m) || preg_match('/(?<![a-z])x ?(\d)\b(?! ?\/ ?7| ?(days?|jours?|j|d)\b)/', $t, $m)
            || preg_match('/\b(\d) ?\/ ?(day|jour|j|d|24 ?h?)\b/', $t, $m)) {
            $k = $n($m[1]);
            $r = $k >= 1 && $k <= 4 ? ['times' => self::list($hours, $k === 1 && self::atNight($t) ? 'night' : (string) $k)] : (in_array($k, [6, 8, 12], true) ? self::everyHours(intdiv(24, $k), $hours) : null);
            if (! $r) {
                return ['kind' => 'unset'];
            }
        } elseif (preg_match('/\b(qds|qid|quater)\b/', $t)) {
            $r = ['times' => self::list($hours, '4')];
        } elseif (preg_match('/\b(tds|tid|ter|thrice)\b/', $t) || preg_match('/\b(morning|matin)\b.*\b(noon|midday|afternoon|midi)\b.*\b(evening|night|soir)\b/', $t)) {
            $r = ['times' => self::list($hours, '3')];
        } elseif (preg_match('/\b(bd|bid|bds|twice)\b/', $t) || preg_match('/\b(morning|matin)\b.*\b(evening|night|soir)\b/', $t)) {
            $r = ['times' => self::list($hours, '2')];
        } elseif (self::atNight($t)) {
            $r = ['times' => self::list($hours, 'night')];
        } elseif (preg_match('/\b(once daily|once a day|daily|od|qd|every day|each day|tous les jours|chaque jour|par jour|quotidien(ne)?|mane|morning|matin)\b/', $t)) {
            $r = ['times' => self::list($hours, '1')];
        }

        if ($prn) {
            $gap = $r['gap'] ?? (! empty($r['times']) ? min(6, intdiv(24, max(1, count($r['times'])))) : 4);

            return ['kind' => 'prn', 'times' => [], 'gap' => (float) $gap];
        }
        if ($r && ! empty($r['times'])) {
            return ['kind' => 'times', 'times' => $r['times'], 'every_days' => $r['every_days'] ?? 1, 'gap' => null];
        }
        if (preg_match('/\b(stat|immediate(ly)?|immediat(ement)?|tout de suite|now|single dose|one dose|once only|dose unique|maintenant)\b|^ ?once ?$/', $t)) {
            return ['kind' => 'once'];
        }

        return null;
    }

    private static function atNight($t): bool
    {
        return (bool) preg_match('/\b(nocte|at night|every night|bedtime|hs|noct|le soir|au coucher|every evening|in the evening|chaque soir)\b/', $t);
    }

    /** Every $h hours: only what gives the same hours each day. 24, 48, 72 h = once, every 1, 2, 3 days. */
    private static function everyHours($h, array $hours): ?array
    {
        if (in_array($h, [24, 48, 72], true)) {
            return ['times' => self::list($hours, '1'), 'every_days' => intdiv($h, 24)];
        }
        if (! in_array($h, [1, 2, 3, 4, 6, 8, 12], true)) {
            return null;
        }
        $n = intdiv(24, $h);
        if ($n <= 4) {
            return ['times' => self::list($hours, (string) $n)];
        }
        $from = $h === 4 ? 2 : 0; // 02, 06, 10, 14, 18, 22

        return ['times' => array_map(fn ($i) => sprintf('%02d:00', $from + $i * $h), range(0, $n - 1))];
    }

    /** "5 days", "x 5/7", "1 week", "10 jours", "un mois": the number of days, null when not said. */
    public static function days($duration): ?int
    {
        $t = self::plain($duration);
        $num = '(\d{1,3}|'.implode('|', array_keys(self::WORDS)).')';
        $n = fn ($x) => ctype_digit((string) $x) ? (int) $x : (self::WORDS[$x] ?? 0);
        if (preg_match('/(\d{1,2}) ?\/ ?7\b/', $t, $m)) {
            return (int) $m[1] ?: null;
        }
        if (preg_match('/(\d{1,2}) ?\/ ?52\b/', $t, $m)) {
            return 7 * (int) $m[1] ?: null;
        }
        if (preg_match('/\b'.$num.' ?-?(days?|jours?|jrs?|j|d|nights?|nuits?)\b/', $t, $m)) {
            return $n($m[1]) ?: null;
        }
        if (preg_match('/\b'.$num.' ?(weeks?|wks?|semaines?|sem)\b/', $t, $m)) {
            return 7 * $n($m[1]) ?: null;
        }
        if (preg_match('/\b'.$num.' ?(months?|mois)\b/', $t, $m)) {
            return 30 * $n($m[1]) ?: null;
        }
        if (preg_match('/^ ?(\d{1,2}) ?$/', $t, $m)) {
            return (int) $m[1] ?: null;
        }

        return null;
    }

    /** The duration written in the frequency box: "3 times daily for 5 days", "TDS x 5/7". */
    private static function daysIn($frequency): ?int
    {
        return preg_match('/\b(?:for|x|pendant|pdt) ?(\w+ ?(?:days?|jours?|weeks?|semaines?|\/ ?7))(?!\w)/', self::plain($frequency), $m) ? self::days($m[1]) : null;
    }

    private static function list(array $hours, string $k): array
    {
        return self::clean($hours[$k] ?? self::DEFAULTS[$k]) ?: self::clean(self::DEFAULTS[$k]);
    }

    /** "6, 14h, 22:00" -> ['06:00', '14:00', '22:00']; what is not an hour is dropped. */
    public static function clean($text): array
    {
        $out = [];
        foreach (is_array($text) ? $text : preg_split('/[,;\s]+/', (string) $text) as $p) {
            if (preg_match('/^(\d{1,2})(?:[:hH.](\d{2})?)?$/', trim((string) $p), $m)) {
                $h = (int) $m[1] === 24 ? 0 : (int) $m[1];
                $i = (int) ($m[2] ?? 0);
                if ($h <= 23 && $i <= 59) {
                    $out[] = sprintf('%02d:%02d', $h, $i);
                }
            }
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    /** How many hours this line of the settings holds. */
    public static function needs($k): int
    {
        return $k === 'night' ? 1 : (int) $k;
    }

    /** The hospital's hours, as set in Clinic settings. */
    public static function hours($business_id): array
    {
        return array_replace(self::DEFAULTS, array_filter((array) ClinicSettings::get($business_id, 'medicine_hours'))); // not array_merge: the keys are numbers
    }

    // ------------------------------------------------------------------ the doses

    /** Hours between two doses. */
    public static function interval(array $times, $every_days = 1): float
    {
        return $every_days > 1 ? 24.0 * $every_days : 24.0 / max(1, count($times));
    }

    /**
     * Hours to leave after the first dose before the next one of the round: a medicine asked for at 13:00 and due at 06, 14
     * and 22 is given at 13:00 then at 22:00, not twice in an hour.
     */
    public static function minGap(array $times, $every_days = 1): float
    {
        $i = self::interval($times, $every_days);

        return min($i, max(4.0, 0.4 * $i));
    }

    /** The doses due from $from to $until (both included), at most $max. starts_at is the first one, whatever its hour. */
    public static function between(WardMedicine $m, $from, $until, $max = 400): array
    {
        $start = $m->starts_at;
        $from = Carbon::parse($from);
        $until = Carbon::parse($until);
        foreach ([$m->ends_at, $m->stopped_at] as $end) {
            if ($end && $end->lt($until)) {
                $until = $end->copy();
            }
        }
        if (! in_array($m->kind, ['times', 'once'], true) || $start->gt($until)) {
            return [];
        }
        $out = $start->gte($from) ? [$start->copy()->startOfMinute()] : [];
        if ($m->kind === 'once') {
            return $out;
        }
        $times = $m->times ?: [];
        $every = max(1, (int) $m->every_days);
        $after = $start->copy()->addMinutes((int) round(60 * self::minGap($times, $every)));
        $day = $start->copy()->startOfDay();
        if ($from->gt($day)) { // straight to the first day that counts
            $day->addDays(intdiv($day->diffInDays($from->copy()->startOfDay()), $every) * $every);
        }
        for (; $day->lte($until) && count($out) < $max; $day->addDays($every)) {
            foreach ($times as $h) {
                $at = $day->copy()->setTimeFromTimeString($h);
                if ($at->gte($after) && $at->gte($from) && $at->lte($until)) {
                    $out[] = $at;
                }
            }
        }

        return array_slice($out, 0, $max);
    }

    /** When the last dose of $days days is due. */
    public static function endsAt(WardMedicine $m, $days): ?Carbon
    {
        if (! $days || $m->kind !== 'times' || ! $m->times) {
            return null;
        }
        $n = (int) ceil($days / max(1, (int) $m->every_days)) * count($m->times);
        $m = clone $m;
        $m->ends_at = $m->stopped_at = null;
        $l = self::between($m, $m->starts_at, $m->starts_at->copy()->addDays($days + 8), max(1, min(400, $n)));

        return $l ? end($l) : null;
    }

    /** The first dose of the round at or after $at, $gap hours at least after $last. */
    public static function nextRound(array $times, Carbon $at, ?Carbon $last = null, $gap = 0): Carbon
    {
        if ($last && $last->copy()->addMinutes((int) round(60 * $gap))->gt($at)) {
            $at = $last->copy()->addMinutes((int) round(60 * $gap));
        }
        for ($d = $at->copy()->startOfDay(), $i = 0; $i < 3; $i++, $d->addDay()) {
            foreach ($times as $h) {
                $x = $d->copy()->setTimeFromTimeString($h);
                if ($x->gte($at)) {
                    return $x;
                }
            }
        }

        return $at;
    }
}
