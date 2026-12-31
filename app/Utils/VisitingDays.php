<?php

namespace App\Utils;

use App\ClinicAppointment;
use App\ClinicDoctorDayOff;
use App\ClinicDoctorHour;
use App\ClinicVisitWait;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: the days a doctor consults, the only place that says so.
 *
 * A block of hours (ClinicDoctorHour) comes back every week, or belongs to a specialist who
 * comes rarely: "2nd and 4th Wednesday", "3rd Friday and the Saturday after", "first Monday of
 * February, May, August, November", or chosen dates. A day off removes the day in every case.
 *
 * Patients book online up to the clinic's number of days ahead; a specialist's next ONLINE_VISITS
 * visits can be booked however far they are, or the one day in three months could never be booked.
 *
 * People who ask for a specialist while no place is open are kept (ClinicVisitWait) and told
 * when the day comes near; a booking made long before is reminded a week ahead.
 */
class VisitingDays
{
    const ONLINE_VISITS = 2;

    /** How far ahead a visit is looked for. */
    const LOOK = 370;

    /** Days before a visit when people must be told, and a booking older than this is reminded early. */
    const TELL = 7;

    const LAST = 'L';

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ?? (self::$ready = Schema::hasTable('clinic_visit_waits'));
    }

    /* ---------------- which days ---------------- */

    public static function fits($h, Carbon $d): bool
    {
        if (($h->repeats ?? 'week') === 'date') {
            return $h->on_date && Carbon::parse($h->on_date)->toDateString() === $d->toDateString();
        }
        if ((int) $h->weekday !== $d->dayOfWeekIso) {
            return false;
        }
        if (($h->repeats ?? 'week') !== 'month') {
            return true;
        }
        // "3rd Friday and Saturday": the Saturday is the one after the 3rd Friday
        $base = $d->copy()->subDays(max(0, (int) $h->weekday - (int) ($h->anchor ?: $h->weekday)));
        $months = self::split($h->months);
        if ($months && ! in_array((string) $base->month, $months, true)) {
            return false;
        }
        $weeks = self::split($h->weeks);

        return in_array((string) (int) ceil($base->day / 7), $weeks, true)
            || (in_array(self::LAST, $weeks, true) && $base->day + 7 > $base->daysInMonth);
    }

    public static function split($v): array
    {
        return array_values(array_filter(array_map('trim', explode(',', (string) $v)), 'strlen'));
    }

    public static function hours($business_id, $doctor_id): Collection
    {
        return ClinicDoctorHour::forBusiness($business_id)->where('user_id', $doctor_id)->orderBy('start_time')->get();
    }

    /** The blocks of a day, a day off not looked at. */
    public static function blocks($business_id, $doctor_id, $date): Collection
    {
        $d = Carbon::parse($date)->startOfDay();

        return ClinicDoctorHour::forBusiness($business_id)->where('user_id', $doctor_id)->where('weekday', $d->dayOfWeekIso)
            ->orderBy('start_time')->get()->filter(fn ($h) => self::fits($h, $d))->values();
    }

    private static function offs($business_id, $doctor_id): array
    {
        return ClinicDoctorDayOff::forBusiness($business_id)->where('user_id', $doctor_id)
            ->whereDate('date', '>=', Carbon::today()->toDateString())->get()
            ->mapWithKeys(fn ($o) => [Carbon::parse($o->date)->toDateString() => true])->all();
    }

    /** The coming visits of a doctor who does not come every week: Carbon days, today included. */
    public static function visits($business_id, $doctor_id, int $max = 3, ?Collection $hours = null): array
    {
        $hours = ($hours ?? self::hours($business_id, $doctor_id))->filter(fn ($h) => $h->isVisit());

        return $hours->isEmpty() ? [] : self::daysOf($hours, self::offs($business_id, $doctor_id), $max);
    }

    /** The days on which one of these blocks falls. */
    public static function daysOf($hours, array $offs = [], int $max = 3, int $look = self::LOOK): array
    {
        $out = [];
        for ($i = 0, $d = Carbon::today(); $i <= $look && count($out) < $max; $i++, $d = $d->copy()->addDay()) {
            if (empty($offs[$d->toDateString()]) && collect($hours)->contains(fn ($h) => self::fits($h, $d))) {
                $out[] = $d;
            }
        }

        return $out;
    }

    /** May a patient book this day online? */
    public static function openOnline($business_id, $doctor_id, $date): bool
    {
        $date = Carbon::parse($date)->startOfDay();
        if ($date->lt(Carbon::today())) {
            return false;
        }
        if ($date->lte(Carbon::today()->addDays((int) ClinicSettings::get($business_id, 'appointments_days_ahead')))) {
            return true;
        }

        return collect(self::visits($business_id, $doctor_id, self::ONLINE_VISITS))->contains(fn ($d) => $d->isSameDay($date));
    }

    /** The next days a patient can book online, with a free place: [[date Carbon, free int], ...]. */
    public static function onlineDays($business_id, $doctor_id, int $max): array
    {
        $hours = self::hours($business_id, $doctor_id);
        if ($hours->isEmpty()) {
            return [];
        }
        $offs = self::offs($business_id, $doctor_id);
        $ahead = max(1, (int) ClinicSettings::get($business_id, 'appointments_days_ahead'));
        $notice = (int) ClinicSettings::get($business_id, 'appointments_min_notice_hours');
        $far = self::visits($business_id, $doctor_id, self::ONLINE_VISITS, $hours);
        $days = self::daysOf($hours, $offs, $ahead + 1, $ahead);
        foreach ($far as $d) {
            if ($d->gt(Carbon::today()->addDays($ahead))) {
                $days[] = $d;
            }
        }
        $out = [];
        foreach ($days as $d) {
            if (count($out) >= $max) {
                break;
            }
            if (! ClinicAppointments::dayHasRoom($business_id, $doctor_id, $d)) {
                continue;
            }
            $free = collect(ClinicAppointments::slots($business_id, $doctor_id, $d, $notice))->where('state', 'free')->count();
            if ($free) {
                $out[] = ['date' => $d, 'free' => $free];
            }
        }

        return $out;
    }

    /* ---------------- in words ---------------- */

    /** "Every Friday", "2nd and 4th Wednesday", "3rd Friday, in February and May", "12 March 2027". */
    public static function words($h): string
    {
        if ($h->repeats === 'date') {
            return Carbon::parse($h->on_date)->locale(app()->getLocale())->isoFormat('dddd D MMMM YYYY');
        }
        $day = __('clinic.weekday_'.$h->weekday);
        if ($h->repeats !== 'month') {
            return $day;
        }
        $n = self::join(array_map(fn ($w) => __('visiting.nth_'.$w), self::split($h->weeks)));
        $anchor = (int) ($h->anchor ?: $h->weekday);
        $t = $anchor === (int) $h->weekday ? __('visiting.nth_day', ['n' => $n, 'day' => app()->getLocale() === 'fr' ? mb_strtolower($day) : $day])
            : __('visiting.day_after', ['day' => $day, 'n' => $n, 'first' => app()->getLocale() === 'fr' ? mb_strtolower(__('clinic.weekday_'.$anchor)) : __('clinic.weekday_'.$anchor)]);
        $months = self::split($h->months);

        return $months ? __('visiting.in_months', ['what' => $t, 'months' => self::join(array_map(fn ($m) => self::month($m), $months))]) : $t;
    }

    public static function month($m, bool $short = false): string
    {
        return Carbon::create(2027, (int) $m, 1)->locale(app()->getLocale())->isoFormat($short ? 'MMM' : 'MMMM');
    }

    public static function join(array $a): string
    {
        $last = array_pop($a);

        return $a ? implode(', ', $a).' '.__('visiting.and').' '.$last : (string) $last;
    }

    public static function dayWords(Carbon $d): string
    {
        return $d->copy()->locale(app()->getLocale())->isoFormat($d->year === Carbon::today()->year ? 'dddd D MMMM' : 'dddd D MMMM YYYY');
    }

    /* ---------------- writing hours ---------------- */

    /**
     * The blocks a form asks for (not saved), or a refusal in words.
     *
     * @return array [ClinicDoctorHour[]|null, string|null]
     */
    public static function read($business_id, $doctor_id, array $in): array
    {
        $start = (string) ($in['start_time'] ?? '');
        $end = (string) ($in['end_time'] ?? '');
        $step = (int) ($in['slot_minutes'] ?? 20);
        $repeats = in_array($in['repeats'] ?? 'week', ['week', 'month', 'date'], true) ? ($in['repeats'] ?? 'week') : 'week';
        if (! preg_match('/^\d{2}:\d{2}$/', $start) || ! preg_match('/^\d{2}:\d{2}$/', $end) || $end <= $start || $step < 5 || $step > 240) {
            return [null, __('visiting.err_time')];
        }
        $base = ['business_id' => $business_id, 'user_id' => $doctor_id, 'start_time' => $start.':00', 'end_time' => $end.':00',
            'slot_minutes' => $step, 'repeats' => $repeats, 'weeks' => null, 'months' => null, 'anchor' => null, 'on_date' => null];
        $new = [];
        if ($repeats === 'date') {
            $dates = [];
            foreach (array_slice((array) ($in['dates'] ?? []), 0, 30) as $x) {
                if (trim((string) $x) === '') {
                    continue;
                }
                if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $x) || ! checkdate((int) substr($x, 5, 2), (int) substr($x, 8, 2), (int) substr($x, 0, 4))) {
                    return [null, __('visiting.err_dates')];
                }
                $d = Carbon::parse($x)->startOfDay();
                if ($d->lt(Carbon::today()) || $d->gt(Carbon::today()->addDays(self::LOOK))) {
                    return [null, __('visiting.err_date_far', ['date' => self::dayWords($d)])];
                }
                $dates[$d->toDateString()] = $d;
            }
            if (! $dates) {
                return [null, __('visiting.err_dates')];
            }
            foreach ($dates as $k => $d) {
                $new[] = new ClinicDoctorHour(['weekday' => $d->dayOfWeekIso, 'on_date' => $k] + $base);
            }
        } else {
            $days = array_values(array_unique(array_intersect(array_map('intval', (array) ($in['weekdays'] ?? [])), range(1, 7))));
            sort($days);
            if (! $days) {
                return [null, __('visiting.err_days')];
            }
            if ($repeats === 'month') {
                $weeks = array_values(array_intersect(['1', '2', '3', '4', self::LAST], array_map('strval', (array) ($in['weeks'] ?? []))));
                if (! $weeks) {
                    return [null, __('visiting.err_weeks')];
                }
                $months = array_values(array_unique(array_intersect(array_map('intval', (array) ($in['months'] ?? [])), range(1, 12))));
                sort($months);
                $base['weeks'] = implode(',', $weeks);
                $base['months'] = $months && count($months) < 12 ? implode(',', $months) : null;
            }
            // days that follow each other are one visit, counted on its first day
            $anchor = null;
            foreach ($days as $i => $w) {
                $anchor = $i && $days[$i - 1] === $w - 1 ? $anchor : $w;
                $new[] = new ClinicDoctorHour(['weekday' => $w, 'anchor' => $repeats === 'month' ? $anchor : null] + $base);
            }
        }
        // a time already covered on one of these days
        $old = self::hours($business_id, $doctor_id)->filter(fn ($h) => substr($h->start_time, 0, 5) < $end && substr($h->end_time, 0, 5) > $start);
        if ($old->isNotEmpty()) {
            for ($i = 0, $d = Carbon::today(); $i <= self::LOOK; $i++, $d = $d->copy()->addDay()) {
                if (collect($new)->contains(fn ($h) => self::fits($h, $d)) && $old->contains(fn ($h) => self::fits($h, $d))) {
                    return [null, __('clinic.appt_hours_overlap', ['day' => $repeats === 'week' ? __('clinic.weekday_'.$d->dayOfWeekIso) : self::dayWords($d)])];
                }
            }
        }

        return [$new, null];
    }

    /* ---------------- people waiting ---------------- */

    /** Doctors who do not come every week, and those somebody waits for: [id => name]. */
    public static function doctors($business_id, ?int $only = null): array
    {
        $ids = ClinicDoctorHour::forBusiness($business_id)->whereIn('repeats', ['month', 'date'])
            ->where(fn ($q) => $q->whereNull('on_date')->orWhereDate('on_date', '>=', Carbon::today()->toDateString()))->distinct()->pluck('user_id')
            ->merge(ClinicVisitWait::forBusiness($business_id)->where('status', 'waiting')->distinct()->pluck('doctor_id'))->unique()->all();

        return array_filter(array_intersect_key(ClinicQueue::doctors($business_id), array_flip($ids)), fn ($id) => ! $only || $id === $only, ARRAY_FILTER_USE_KEY);
    }

    public static function any($business_id): bool
    {
        return self::ready() && (ClinicDoctorHour::forBusiness($business_id)->whereIn('repeats', ['month', 'date'])->exists()
            || ClinicVisitWait::forBusiness($business_id)->where('status', 'waiting')->exists());
    }

    /** Booked on this day long before it, and not told again yet. */
    public static function early($business_id, $doctor_id, Carbon $day): Collection
    {
        return ClinicAppointment::forBusiness($business_id)->where('status', 'confirmed')->where('doctor_id', $doctor_id)
            ->whereDate('date', $day->toDateString())->with(['patient.patientDetails', 'doctor'])->orderBy('start_time')->get()
            ->filter(fn ($a) => self::longBefore($a))->values();
    }

    public static function longBefore(ClinicAppointment $a): bool
    {
        return $a->created_at && $a->created_at->copy()->startOfDay()->diffInDays($a->date, false) >= 2 * self::TELL;
    }

    /**
     * @return array [ClinicVisitWait|null, string|null]
     */
    public static function wait($business_id, $doctor_id, array $in, $user_id): array
    {
        if (! isset(ClinicQueue::doctors($business_id)[(int) $doctor_id])) {
            return [null, __('clinic.choose_doctor')];
        }
        $contact = ! empty($in['contact_id']) ? \App\Contact::where('business_id', $business_id)->onlyPatients()->find((int) $in['contact_id']) : null;
        $name = $contact ? $contact->name : trim((string) ($in['name'] ?? ''));
        $phone = trim((string) ($in['phone'] ?? '')) ?: ($contact ? (string) $contact->mobile : '');
        if (mb_strlen($name) < 2) {
            return [null, __('visiting.err_who')];
        }
        if (strlen(preg_replace('/\D+/', '', $phone)) < 8) {
            return [null, __('visiting.err_phone')];
        }
        if ($contact && ($why = Deceased::refusal((int) $business_id, $contact->id))) {
            return [null, $why];
        }
        $digits = substr(preg_replace('/\D+/', '', $phone), -9);
        $same = ClinicVisitWait::forBusiness($business_id)->where('status', 'waiting')->where('doctor_id', $doctor_id)->get()
            ->first(fn ($w) => $contact ? $w->contact_id == $contact->id
                : substr(preg_replace('/\D+/', '', (string) $w->phone), -9) === $digits && mb_strtolower($w->name) === mb_strtolower($name));
        if ($same) {
            return [null, __('visiting.err_twice', ['name' => $name])];
        }

        return [ClinicVisitWait::create([
            'business_id' => $business_id, 'doctor_id' => (int) $doctor_id, 'contact_id' => optional($contact)->id,
            'name' => mb_substr($name, 0, 150), 'phone' => mb_substr($phone, 0, 40), 'note' => mb_substr(trim((string) ($in['note'] ?? '')), 0, 300) ?: null,
            'created_by' => $user_id,
        ]), null];
    }

    /** A booking was made: this person no longer waits for that doctor. */
    public static function booked(ClinicAppointment $a, ?int $wait_id = null): void
    {
        if (! self::ready() || (! $a->contact_id && ! $wait_id)) {
            return;
        }
        ClinicVisitWait::forBusiness($a->business_id)->where('status', 'waiting')->where('doctor_id', $a->doctor_id)
            ->where(fn ($q) => $wait_id ? $q->where('id', $wait_id) : $q->where('contact_id', $a->contact_id))
            ->update(['status' => 'booked', 'appointment_id' => $a->id, 'contact_id' => $a->contact_id, 'updated_at' => now()]);
    }

    /** The WhatsApp message to somebody who waits, about the next day. */
    public static function waitLink(ClinicVisitWait $w, Carbon $day, string $doctor, ?string $specialty): ?string
    {
        return ClinicAppointments::whatsappLink($w->business_id, $w->phone, __('visiting.wa_wait', [
            'name' => $w->name, 'clinic' => \App\Business::where('id', $w->business_id)->value('name'),
            'doctor' => $doctor.($specialty ? ' ('.$specialty.')' : ''), 'date' => self::dayWords($day),
        ]));
    }

    /** What is left to do before a visit: people to tell of it, bookings to remind. */
    public static function todo($business_id, $doctor_id, Carbon $day, ?Collection $waits = null): array
    {
        $waits = $waits ?? ClinicVisitWait::forBusiness($business_id)->where('status', 'waiting')->where('doctor_id', $doctor_id)->get();
        $near = Carbon::today()->diffInDays($day, false) <= self::TELL;

        return [
            'tell' => $waits->filter(fn ($w) => ! $w->told_for || ! $w->told_for->isSameDay($day))->count(),
            'remind' => $near && $day->gt(Carbon::tomorrow()) ? self::early($business_id, $doctor_id, $day)->whereNull('early_told_at')->count() : 0,
        ];
    }

    /** For the bubble: a specialist comes within a week and people are still to be told. */
    public static function alerts($business_id): array
    {
        $out = [];
        foreach (self::doctors($business_id) as $id => $name) {
            $day = self::visits($business_id, $id, 1)[0] ?? null;
            if (! $day || Carbon::today()->diffInDays($day, false) > self::TELL) {
                continue;
            }
            $t = self::todo($business_id, $id, $day);
            if ($t['tell'] + $t['remind']) {
                $out[] = ['key' => 'visit'.$id.'_'.$day->format('Ymd'), 'title' => trans_choice('visiting.al_tell', $t['tell'] + $t['remind'], ['n' => $t['tell'] + $t['remind'], 'doctor' => $name, 'date' => self::dayWords($day)]),
                    'urgent' => $day->lte(Carbon::today()->addDays(2)), 'url' => url('clinic/appointments/visiting').'#d'.$id];
            }
        }

        return $out;
    }
}
