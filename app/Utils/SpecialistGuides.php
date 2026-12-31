<?php

namespace App\Utils;

use App\Business;
use App\SpecialistGuide;
use App\SpecialistGuideLine;
use App\SpecialistGuidePlace;
use App\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PosInnova: which specialist, in which hospital, on which days: the poster of a group of hospitals as a page.
 *
 *  - The superadmin makes a guide and names the accounts that keep it.
 *  - They type the hospitals and their services; a hospital needs nothing of ours to be there.
 *  - A hospital on this system may join with the code of its place (its own yes): the doctors of its public
 *    page are then shown with their real days, and take the place of what was typed for the same service.
 *  - The public page (/guide/{slug}) needs no account and shows nothing about any patient.
 */
class SpecialistGuides
{
    /** key => what a speciality looks like in small letters without accents; the first that fits wins (names: sguide.s_*). */
    const SERVICES = [
        'cardiology' => '/cardio|heart/',
        'gynaecology' => '/gyn|obstet/',
        'ent' => '/\bent\b|\borl\b|otorhino|ear, nose/',
        'orthopaedics' => '/ortho|trauma/',
        'eye' => '/\beye|ophtal|ophthal|optom|optic/',
        'dental' => '/dent|stomato/',
        'physiotherapy' => '/physio|kinesi/',
        'neurosurgery' => '/neuro.*(chir|surg)/',
        'paediatric_surgery' => '/(pa?ediatr|infantil).*(chir|surg)|(chir|surg).*(pa?ediatr|infantil)/',
        'paediatrics' => '/pa?ediatr/',
        'internal' => '/intern/',
        'urology' => '/\burolog/',
        'mental' => '/psych|mental/',
        'sickle_cell' => '/sickle|drepano/',
        'icu' => '/\bicu\b|intensive|intensif|reanim/',
        'neurology' => '/neurolog/',
        'diabetes' => '/diabet|endocrin/',
        'kidney' => '/nephro|kidney|dialys/',
        'digestive' => '/gastro|hepat|digest/',
        'lungs' => '/pneumo|pulmo|chest/',
        'cancer' => '/oncolog|cancer/',
        'skin' => '/dermato|skin/',
        'joints' => '/rheumat|rhumat/',
        'nutrition' => '/nutri|diet/',
        'imaging' => '/radiolog|imag|scan|ultraso|echograph/',
        'maternity' => '/matern|midwi|sage-femme|antenat|prenat/',
        'emergency' => '/emergenc|urgence/',
        'surgery' => '/surg|chirurg/',
        'general' => '/general/',
    ];

    const KINDS = ['week', 'month', 'months', 'date', 'always', 'call', 'ask'];

    /** After this many days, who keeps the guide is asked whether a line is still right. */
    const STALE = 90;

    const KEEP = 600;

    private static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ?? (self::$ready = Schema::hasTable('specialist_guides'));
    }

    /* ---------------- who ---------------- */

    public static function mayKeep($user, SpecialistGuide $g): bool
    {
        return $user && ($user->can('superadmin') || in_array((int) $user->id, array_map('intval', (array) $g->managers), true));
    }

    public static function kept($user): Collection
    {
        return ! $user || ! self::ready() ? collect() : SpecialistGuide::orderBy('name')->get()->filter(fn ($g) => self::mayKeep($user, $g))->values();
    }

    /** May this person put their hospital in a guide? (who may change the hospital's settings) */
    public static function mayJoin($user, $business_id): bool
    {
        return $user && (int) $user->business_id === (int) $business_id && $user->can('clinic_settings.manage') && self::hospital($business_id);
    }

    private static function hospital($business_id): bool
    {
        $mods = Business::where('id', $business_id)->value('enabled_modules');

        return in_array('hospital', is_array($mods) ? $mods : (json_decode((string) $mods, true) ?: []), true);
    }

    /* ---------------- names ---------------- */

    public static function plain($s): string
    {
        return trim(preg_replace('/\s+/', ' ', mb_strtolower(Str::ascii((string) $s))));
    }

    /** The service a speciality belongs to, or null. */
    public static function serviceOf(?string $words): ?string
    {
        $w = self::plain($words);
        foreach ($w === '' ? [] : self::SERVICES as $k => $re) {
            if (preg_match($re, $w)) {
                return $k;
            }
        }

        return null;
    }

    public static function serviceName(string $service, ?string $own = null): string
    {
        return $service === 'own' ? (string) $own : __('sguide.s_'.$service);
    }

    public static function services(): array
    {
        $o = [];
        foreach (array_keys(self::SERVICES) as $k) {
            $o[$k] = __('sguide.s_'.$k);
        }
        uasort($o, fn ($a, $b) => strcmp(self::plain($a), self::plain($b)));

        return $o;
    }

    /** A number to dial: +237..., or null. */
    public static function dial(?string $phone): ?string
    {
        $n = preg_replace('/\D+/', '', (string) $phone);
        $n = preg_replace('/^00/', '', $n);
        if (strlen($n) === 9 && in_array($n[0], ['2', '6'], true)) {
            $n = '237'.$n;
        }

        return strlen($n) >= 8 ? '+'.$n : null;
    }

    public static function whatsapp(?string $phone, string $text): ?string
    {
        $n = self::dial($phone);

        return $n ? 'https://wa.me/'.ltrim($n, '+').'?text='.rawurlencode($text) : null;
    }

    /* ---------------- days ---------------- */

    /** The blocks of a typed line, as VisitingDays reads them. */
    public static function blocks($line): array
    {
        if ($line->kind === 'date') {
            return array_map(fn ($d) => (object) ['repeats' => 'date', 'on_date' => $d, 'weekday' => 0], VisitingDays::split($line->dates));
        }
        if (! in_array($line->kind, ['week', 'month'], true)) {
            return [];
        }
        $out = [];
        $anchor = null;
        $days = array_map('intval', VisitingDays::split($line->days));
        foreach ($days as $i => $w) {
            $anchor = $i && $days[$i - 1] === $w - 1 ? $anchor : $w;
            $out[] = (object) ['repeats' => $line->kind, 'weekday' => $w, 'anchor' => $anchor, 'weeks' => $line->weeks, 'months' => $line->months, 'on_date' => null];
        }

        return $out;
    }

    private static function day(int $w, bool $inside = false): string
    {
        $d = __('clinic.weekday_'.$w);

        return $inside && app()->getLocale() === 'fr' ? mb_strtolower($d) : $d;
    }

    /** "Every day", "Monday to Friday", "Wednesday, Friday and Saturday". */
    public static function daysWords(array $days, bool $inside = false): string
    {
        $days = array_values(array_unique(array_map('intval', $days)));
        sort($days);
        if (count($days) === 7) {
            return __($inside ? 'sguide.every_day_in' : 'sguide.every_day');
        }
        $n = count($days);
        $t = $n > 2 && $days[$n - 1] - $days[0] === $n - 1 ? __('sguide.day_to_day', ['a' => self::day($days[0], true), 'b' => self::day($days[$n - 1], true)])
            : VisitingDays::join(array_map(fn ($w) => self::day($w, true), $days));

        return $inside ? $t : Str::ucfirst($t);
    }

    /** The days in words, without the times. */
    public static function words($line): string
    {
        $months = array_map(fn ($m) => VisitingDays::month($m), VisitingDays::split($line->months));
        $in = fn ($t) => $months ? __('visiting.in_months', ['what' => $t, 'months' => VisitingDays::join($months)]) : $t;
        switch ($line->kind) {
            case 'week':
                return self::daysWords(VisitingDays::split($line->days));
            case 'month':
                $n = VisitingDays::join(array_map(fn ($w) => __('visiting.nth_'.$w), VisitingDays::split($line->weeks)));

                return $in(__('sguide.nth_days', ['n' => $n, 'days' => self::daysWords(VisitingDays::split($line->days), true)]));
            case 'months':
                return __('sguide.only_months', ['months' => VisitingDays::join($months)]);
            case 'date':
                $d = array_filter(VisitingDays::split($line->dates), fn ($x) => $x >= today()->toDateString());

                return $d ? Str::ucfirst(VisitingDays::join(array_map(fn ($x) => VisitingDays::dayWords(Carbon::parse($x)), array_slice(array_values($d), 0, 4)))) : __('sguide.no_date');
        }

        return __('sguide.k_'.$line->kind);
    }

    public static function times(?string $from, ?string $to): ?string
    {
        $f = fn ($t) => ltrim(substr((string) $t, 0, 2), '0') === '' ? '0'.substr($t, 2, 3) : ltrim(substr($t, 0, 5), '0');

        return $from ? ($to ? $f($from).' – '.$f($to) : __('sguide.from_time', ['t' => $f($from)])) : null;
    }

    /** The next day of a line (Carbon), or null. */
    public static function next($line): ?Carbon
    {
        $b = self::blocks($line);

        return $b ? (VisitingDays::daysOf($b, [], 1)[0] ?? null) : null;
    }

    /** "February", for a service that comes in chosen months. */
    public static function nextMonth($line): ?string
    {
        $m = array_map('intval', VisitingDays::split($line->months));
        for ($i = 0; $m && $i < 12; $i++) {
            $d = today()->startOfMonth()->addMonthsNoOverflow($i);
            if (in_array($d->month, $m, true)) {
                return $d->locale(app()->getLocale())->isoFormat('MMMM YYYY');
            }
        }

        return null;
    }

    /* ---------------- the hospitals on this system ---------------- */

    /** Is the public page of this hospital open, so that its doctors may be shown? */
    public static function shows($business_id): bool
    {
        $b = $business_id ? Business::find($business_id) : null;

        return $b && $b->slug && $b->is_active && \App\Http\Controllers\ClinicPublicController::available($b);
    }

    /**
     * The doctors of its public page: [[service, own, doctor, id, words[], times, next, url], ...], kept a few minutes.
     * Only what the public page of the hospital already says.
     */
    public static function live($business_id): array
    {
        return Cache::remember('sguide_live_'.$business_id.'_'.app()->getLocale(), self::KEEP, function () use ($business_id) {
            if (! self::shows($business_id)) {
                return [];
            }
            $b = Business::find($business_id);
            $doctors = \App\Http\Controllers\ClinicPublicController::doctorsShown($business_id);
            $spec = ClinicDoctors::specialties(array_keys($doctors));
            $out = [];
            foreach ($doctors as $id => $name) {
                $hours = VisitingDays::hours($business_id, $id)->filter(fn ($h) => $h->repeats !== 'date' || Carbon::parse($h->on_date)->gte(today()));
                if ($hours->isEmpty()) {
                    continue;
                }
                $says = $hours->groupBy(fn ($h) => implode('|', [$h->repeats, $h->weeks, $h->months, substr($h->start_time, 0, 5), substr($h->end_time, 0, 5)]))
                    ->map(function ($g) {
                        $h = $g->first();
                        $l = (object) ['kind' => $h->repeats, 'days' => $g->pluck('weekday')->unique()->sort()->implode(','), 'weeks' => $h->weeks, 'months' => $h->months,
                            'dates' => $g->pluck('on_date')->filter()->map(fn ($d) => Carbon::parse($d)->toDateString())->sort()->implode(',')];

                        return ['days' => self::words($l), 'times' => self::times(substr($h->start_time, 0, 5), substr($h->end_time, 0, 5)), 'on' => $l->days, 'kind' => $h->repeats];
                    })->values()->all();
                $open = VisitingDays::onlineDays($business_id, $id, 1)[0]['date'] ?? null;
                $s = self::serviceOf($spec[$id] ?? null) ?? (empty($spec[$id]) ? 'general' : 'own');
                $out[] = ['service' => $s, 'own' => $s === 'own' ? $spec[$id] : null, 'doctor' => $name, 'id' => (int) $id, 'says' => $says, 'next' => optional($open)->toDateString(),
                    'url' => route('clinic-public.doctor', [$b->slug, $id])];
            }

            return $out;
        });
    }

    public static function forget($business_id): void
    {
        foreach (['en', 'fr'] as $l) {
            Cache::forget('sguide_live_'.$business_id.'_'.$l);
        }
    }

    /* ---------------- the page ---------------- */

    /**
     * Everything the public page says: [service => ['name', 'rows' => [...]]], by name of service.
     * A row: place, doctor, says [[days, times]], next (Carbon), next_words, today, phone, wa, map, book, note, live.
     */
    public static function page(SpecialistGuide $g): array
    {
        $out = [];
        $today = today();
        $put = function (string $service, ?string $own, array $row) use (&$out) {
            $k = $service === 'own' ? 'own_'.self::plain($own) : $service;
            $out[$k] = $out[$k] ?? ['key' => Str::slug($k), 'name' => self::serviceName($service, $own), 'rows' => []];
            $out[$k]['rows'][] = $row + ['service' => $service, 'own' => $own];
        };
        foreach ($g->places()->with('lines')->get() as $p) {
            $live = $p->business_id ? self::live($p->business_id) : [];
            $has = [];
            $base = ['place' => $p->name, 'town' => $p->town, 'map' => $p->map_url, 'pid' => $p->id, 'bid' => $p->business_id];
            foreach ($live as $x) {
                $has[$x['service'].($x['own'] ? self::plain($x['own']) : '')] = true;
                $next = $x['next'] ? Carbon::parse($x['next']) : null;
                $put($x['service'], $x['own'], $base + ['doctor' => $x['doctor'], 'doctor_id' => $x['id'] ?? null, 'says' => $x['says'], 'next' => $next, 'next_words' => $next ? VisitingDays::dayWords($next) : null,
                    'today' => $next && $next->isSameDay($today), 'phone' => $p->phone, 'wa' => $p->whatsapp, 'book' => $x['url'], 'note' => null, 'live' => true]);
            }
            foreach ($p->lines as $l) {
                if (isset($has[$l->service.($l->own_name ? self::plain($l->own_name) : '')])) {
                    continue; // the hospital says it itself
                }
                $next = self::next($l);
                $put($l->service, $l->own_name, $base + ['doctor' => null, 'says' => [['days' => self::words($l), 'times' => self::times($l->from_time, $l->to_time)]], 'next' => $next,
                    'next_words' => $next ? VisitingDays::dayWords($next) : ($l->kind === 'months' ? self::nextMonth($l) : null), 'today' => $l->kind === 'always' || ($next && $next->isSameDay($today)),
                    'phone' => $l->phone ?: $p->phone, 'wa' => $l->phone ? null : $p->whatsapp, 'book' => null, 'note' => $l->note, 'live' => false, 'kind' => $l->kind]);
            }
        }
        foreach ($out as &$s) {
            usort($s['rows'], fn ($a, $b) => [self::plain($a['place']), self::plain($a['doctor'])] <=> [self::plain($b['place']), self::plain($b['doctor'])]);
        }
        unset($s);
        uasort($out, fn ($a, $b) => strcmp(self::plain($a['name']), self::plain($b['name'])));

        return $out;
    }

    /* ---------------- writing ---------------- */

    private static function text($v, int $max): ?string
    {
        return is_scalar($v) && trim((string) $v) !== '' ? mb_substr(trim((string) $v), 0, $max) : null;
    }

    private static function phoneWrong(?string $p): bool
    {
        return $p !== null && ! self::dial($p);
    }

    /** Made or changed. Who keeps it, and its address, are the superadmin's. */
    public static function save(array $in, User $by, ?SpecialistGuide $g = null, $logo = null): SpecialistGuide
    {
        $e = [];
        $row = ['name' => self::text($in['name'] ?? null, 150), 'subtitle' => self::text($in['subtitle'] ?? null, 200), 'about' => self::text($in['about'] ?? null, 2000),
            'phone' => self::text($in['phone'] ?? null, 40), 'colour' => preg_match('/^#[0-9a-f]{6}$/i', (string) ($in['colour'] ?? '')) ? strtolower($in['colour']) : '#0e7490',
            'is_public' => ! empty($in['is_public'])];
        if (mb_strlen((string) $row['name']) < 3) {
            $e['name'] = __('sguide.e_name');
        }
        if (self::phoneWrong($row['phone'])) {
            $e['phone'] = __('sguide.e_phone');
        }
        if ($by->can('superadmin')) {
            $slug = Str::slug((string) (self::text($in['slug'] ?? null, 80) ?: $row['name']));
            if ($slug === '' || SpecialistGuide::where('slug', $slug)->when($g, fn ($q) => $q->where('id', '!=', $g->id))->exists()) {
                $e['slug'] = __('sguide.e_slug');
            }
            $row['slug'] = mb_substr($slug, 0, 80);
            $names = array_values(array_unique(array_filter(preg_split('/[\s,;]+/', (string) ($in['managers'] ?? '')))));
            $users = User::whereIn('username', $names)->where('status', 'active')->get(['id', 'username']);
            $gone = array_udiff($names, $users->pluck('username')->all(), 'strcasecmp');
            if ($gone) {
                $e['managers'] = __('sguide.e_managers', ['who' => implode(', ', $gone)]);
            }
            $row['managers'] = $users->pluck('id')->map(fn ($i) => (int) $i)->values()->all();
        }
        if ($logo && (! $logo->isValid() || ! in_array($logo->guessExtension(), ['png', 'jpg', 'jpeg', 'webp'], true) || $logo->getSize() > 2 * 1024 * 1024)) {
            $e['logo'] = __('sguide.e_logo');
        }
        if ($e) {
            throw TheatreException::items($e);
        }
        if ($logo) {
            $row['logo'] = 'guide_'.Str::lower(Str::random(16)).'.'.$logo->guessExtension();
            $logo->move(public_path('uploads/business_logos'), $row['logo']);
        }
        if (! $g) {
            return SpecialistGuide::create($row + ['created_by' => $by->id]);
        }
        $g->update($row);

        return $g;
    }

    private static function code(): string
    {
        do {
            $c = '';
            for ($i = 0; $i < 8; $i++) {
                $c .= 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'[random_int(0, 30)];
            }
        } while (SpecialistGuidePlace::where('code', $c)->exists());

        return $c;
    }

    public static function savePlace(SpecialistGuide $g, array $in, ?SpecialistGuidePlace $p = null): SpecialistGuidePlace
    {
        $e = [];
        $row = ['name' => self::text($in['name'] ?? null, 150), 'town' => self::text($in['town'] ?? null, 100), 'phone' => self::text($in['phone'] ?? null, 40),
            'whatsapp' => self::text($in['whatsapp'] ?? null, 40), 'map_url' => self::text($in['map_url'] ?? null, 500)];
        if (mb_strlen((string) $row['name']) < 3) {
            $e['name'] = __('sguide.e_place');
        } elseif (self::placeNamed($g, $row['name'], $row['town'], $p ? $p->id : null)) {
            $e['name'] = __('sguide.e_place_twice');
        }
        foreach (['phone', 'whatsapp'] as $k) {
            if (self::phoneWrong($row[$k])) {
                $e[$k] = __('sguide.e_phone');
            }
        }
        if ($row['map_url'] && ! preg_match('#^https://[^\s"<>]+$#i', $row['map_url'])) {
            $e['map_url'] = __('sguide.e_map');
        }
        if ($e) {
            throw TheatreException::items($e);
        }
        if ($p) {
            $p->update($row);

            return $p;
        }

        return SpecialistGuidePlace::create($row + ['guide_id' => $g->id, 'code' => self::code(), 'checked_on' => today()]);
    }

    private static function placeNamed(SpecialistGuide $g, ?string $name, ?string $town, ?int $not = null): ?SpecialistGuidePlace
    {
        return $g->places()->get()->first(fn ($x) => $x->id !== $not && self::plain($x->name) === self::plain($name) && ($town === null || $x->town === null || self::plain($x->town) === self::plain($town)));
    }

    /** What a line says, read and checked: [row, errors by field]. */
    private static function read(array $in): array
    {
        $e = [];
        $service = (string) ($in['service'] ?? '');
        $own = self::text($in['own_name'] ?? null, 100);
        if ($service === 'own') {
            $own === null ? $e['own_name'] = __('sguide.e_own') : null;
        } elseif (! isset(self::SERVICES[$service])) {
            $e['service'] = __('sguide.e_service');
        }
        $kind = (string) ($in['kind'] ?? '');
        if (! in_array($kind, self::KINDS, true)) {
            $e['kind'] = __('sguide.e_kind');
        }
        $pick = function ($v, array $ok) {
            return array_values(array_intersect($ok, array_map('strval', array_filter((array) $v, 'is_scalar'))));
        };
        $n = fn ($a, $b) => array_map('strval', range($a, $b));
        $row = ['service' => $service, 'own_name' => $service === 'own' ? $own : null, 'kind' => $kind, 'days' => null, 'weeks' => null, 'months' => null, 'dates' => null,
            'from_time' => null, 'to_time' => null, 'phone' => self::text($in['phone'] ?? null, 40), 'note' => self::text($in['note'] ?? null, 200)];
        if (in_array($kind, ['week', 'month'], true)) {
            $row['days'] = implode(',', $pick($in['days'] ?? [], $n(1, 7))) ?: null;
            $row['days'] ?: $e['days'] = __('visiting.err_days');
        }
        if ($kind === 'month') {
            $row['weeks'] = implode(',', $pick($in['weeks'] ?? [], ['1', '2', '3', '4', VisitingDays::LAST])) ?: null;
            $row['weeks'] ?: $e['weeks'] = __('visiting.err_weeks');
        }
        if (in_array($kind, ['month', 'months'], true)) {
            $m = $pick($in['months'] ?? [], $n(1, 12));
            $row['months'] = $m && ($kind === 'months' || count($m) < 12) ? implode(',', $m) : null;
            if ($kind === 'months' && ! $m) {
                $e['months'] = __('sguide.e_months');
            }
        }
        if ($kind === 'date') {
            $d = [];
            foreach (array_filter((array) ($in['dates'] ?? [])) as $x) {
                if (! is_string($x) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) || ! checkdate((int) substr($x, 5, 2), (int) substr($x, 8, 2), (int) substr($x, 0, 4))) {
                    $e['dates'] = __('visiting.err_dates');
                } elseif ($x >= today()->toDateString() && $x <= today()->addDays(VisitingDays::LOOK)->toDateString()) {
                    $d[$x] = $x;
                }
            }
            ksort($d);
            $row['dates'] = implode(',', array_slice($d, 0, 30)) ?: null;
            $row['dates'] ?: $e['dates'] = __('sguide.e_dates');
        }
        if (! in_array($kind, ['always', 'call', 'ask'], true)) {
            foreach (['from_time', 'to_time'] as $k) {
                $t = self::text($in[$k] ?? null, 8);
                if ($t !== null && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d/', $t)) {
                    $e['from_time'] = __('sguide.e_time');
                } else {
                    $row[$k] = $t === null ? null : substr($t, 0, 5);
                }
            }
            if (($row['to_time'] && ! $row['from_time']) || ($row['to_time'] && $row['to_time'] <= $row['from_time'])) {
                $e['from_time'] = __('sguide.e_time');
            }
        }
        if (self::phoneWrong($row['phone'])) {
            $e['phone'] = __('sguide.e_phone');
        }

        return [$row, $e];
    }

    /** The same service twice at one hospital is allowed (morning and evening, two rhythms); exactly the same line is not. */
    public static function saveLine(SpecialistGuidePlace $p, array $in, ?SpecialistGuideLine $l = null): SpecialistGuideLine
    {
        [$row, $e] = self::read($in);
        if ($e) {
            throw TheatreException::items($e);
        }
        $same = $p->lines()->get()->first(fn ($x) => (! $l || $x->id !== $l->id) && $x->service === $row['service'] && self::plain($x->own_name) === self::plain($row['own_name'])
            && collect(['kind', 'days', 'weeks', 'months', 'dates', 'from_time'])->every(fn ($k) => (string) $x->$k === (string) $row[$k]));
        if ($same) {
            throw TheatreException::items(['service' => __('sguide.e_line_twice')]);
        }
        $l ? $l->update($row) : $l = SpecialistGuideLine::create($row + ['guide_id' => $p->guide_id, 'place_id' => $p->id]);
        $p->update(['checked_on' => today()]);

        return $l;
    }

    public static function stale(SpecialistGuidePlace $p): bool
    {
        return $p->lines->isNotEmpty() && (! $p->checked_on || $p->checked_on->lt(today()->subDays(self::STALE)));
    }

    public static function removePlace(SpecialistGuidePlace $p): void
    {
        DB::transaction(function () use ($p) {
            $p->lines()->delete();
            $p->delete();
        });
    }

    /* ---------------- a hospital joins, or leaves ---------------- */

    public static function join($business_id, ?string $code, User $by): SpecialistGuidePlace
    {
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $code));

        return DB::transaction(function () use ($business_id, $code, $by) {
            $p = $code === '' ? null : SpecialistGuidePlace::where('code', $code)->whereNull('business_id')->lockForUpdate()->first();
            if (! $p) {
                throw TheatreException::items(['code' => __('sguide.e_code')]);
            }
            if (SpecialistGuidePlace::where('guide_id', $p->guide_id)->where('business_id', $business_id)->exists()) {
                throw TheatreException::items(['code' => __('sguide.e_already')]);
            }
            $p->update(['business_id' => $business_id, 'joined_by' => $by->id, 'joined_at' => now(), 'code' => null]);
            self::forget($business_id);

            return $p;
        });
    }

    /** The typed lines come back; a new code is needed to join again. */
    public static function leave(SpecialistGuidePlace $p): void
    {
        self::forget($p->business_id);
        $p->update(['business_id' => null, 'joined_by' => null, 'joined_at' => null, 'code' => self::code()]);
    }

    /* ---------------- a whole table at once ---------------- */

    const COLUMNS = ['service', 'hospital', 'town', 'phone', 'whatsapp', 'days', 'weeks', 'months', 'from', 'to', 'when', 'note'];

    private static function dayNumbers(string $s): ?array
    {
        $s = self::plain($s);
        if ($s === '') {
            return [];
        }
        if (preg_match('/^(daily|every ?day|tous les jours|chaque jour)$/', $s)) {
            return range(1, 7);
        }
        $names = ['mon' => 1, 'lun' => 1, 'tue' => 2, 'mar' => 2, 'wed' => 3, 'mer' => 3, 'thu' => 4, 'jeu' => 4, 'fri' => 5, 'ven' => 5, 'sat' => 6, 'sam' => 6, 'sun' => 7, 'dim' => 7];
        $out = [];
        foreach (preg_split('/\s*(?:,|;|&|\/|\+|\band\b|\bet\b)\s*/', $s, -1, PREG_SPLIT_NO_EMPTY) as $part) {
            $ends = array_map(fn ($x) => $names[substr(trim($x), 0, 3)] ?? null, preg_split('/\s*(?:-|–|\bto\b|\bau?\b)\s*/', $part, -1, PREG_SPLIT_NO_EMPTY));
            if (! $ends || in_array(null, $ends, true) || count($ends) > 2 || end($ends) < $ends[0]) {
                return null;
            }
            $out = array_merge($out, range($ends[0], end($ends)));
        }
        $out = array_values(array_unique($out));
        sort($out);

        return $out;
    }

    private static function monthNumbers(string $s): ?array
    {
        $out = [];
        $names = ['jan' => 1, 'feb' => 2, 'fev' => 2, 'mar' => 3, 'apr' => 4, 'avr' => 4, 'may' => 5, 'mai' => 5, 'jun' => 6, 'juin' => 6, 'jul' => 7, 'juil' => 7, 'aug' => 8, 'aou' => 8, 'sep' => 9, 'oct' => 10, 'nov' => 11, 'dec' => 12];
        foreach (preg_split('/\s*(?:,|;|&|\/|\+|\band\b|\bet\b|\s)\s*/', self::plain($s), -1, PREG_SPLIT_NO_EMPTY) as $x) {
            $m = ctype_digit($x) && $x >= 1 && $x <= 12 ? (int) $x : ($names[substr($x, 0, 4)] ?? $names[substr($x, 0, 3)] ?? null);
            if (! $m) {
                return null;
            }
            $out[$m] = $m;
        }
        ksort($out);

        return array_values($out);
    }

    private static function weekNumbers(string $s): ?array
    {
        $out = [];
        foreach (preg_split('/\s*(?:,|;|&|\/|\+|\band\b|\bet\b|\s)\s*/', self::plain($s), -1, PREG_SPLIT_NO_EMPTY) as $x) {
            $w = preg_match('/^([1-4])(st|nd|rd|th|er|e|eme)?$/', $x, $m) ? $m[1] : (in_array($x, ['l', 'last', 'dernier'], true) ? VisitingDays::LAST : null);
            if (! $w) {
                return null;
            }
            $out[$w] = $w;
        }

        return array_values($out);
    }

    private static function hour(string $s): ?string
    {
        return preg_match('/^(\d{1,2})(?:[:h.](\d{2})?)?\s*(am|pm)?$/', self::plain($s), $m) && ($h = (int) $m[1] + (($m[3] ?? '') === 'pm' && $m[1] < 12 ? 12 : 0) - (($m[3] ?? '') === 'am' && (int) $m[1] === 12 ? 12 : 0)) < 24
            ? sprintf('%02d:%02d', $h, (int) ($m[2] ?? 0)) : null;
    }

    /**
     * A table pasted from Excel, or the text of a CSV file, in the order of COLUMNS. All of it, or nothing:
     * each wrong line is said. A line that is there already is left alone.
     *
     * @return array [lines added, hospitals added, lines already there]
     */
    public static function import(SpecialistGuide $g, string $text): array
    {
        $rows = array_values(array_filter(preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', trim($text, "\r\n"))), fn ($l) => trim($l, " \t,;") !== ''));
        if (! $rows) {
            throw TheatreException::items(['table' => __('sguide.e_empty')]);
        }
        if (count($rows) > 1000) {
            throw TheatreException::items(['table' => __('sguide.e_many')]);
        }
        $sep = collect(["\t", ';', ','])->first(fn ($x) => substr_count($rows[0], $x) >= 2) ?? "\t";
        $wrong = [];
        $good = [];
        foreach ($rows as $i => $line) {
            $c = array_pad(array_map('trim', str_getcsv($line, $sep)), count(self::COLUMNS), '');
            if ($i === 0 && in_array(self::plain($c[0]), ['service', 'specialty', 'specialite'], true)) {
                continue;
            }
            $c = array_combine(self::COLUMNS, array_slice($c, 0, count(self::COLUMNS)));
            $w = [];
            mb_strlen($c['service']) < 2 ? $w[] = __('sguide.e_service') : null;
            mb_strlen($c['hospital']) < 3 ? $w[] = __('sguide.e_place') : null;
            $days = self::dayNumbers($c['days']);
            $weeks = self::weekNumbers($c['weeks']);
            $months = self::monthNumbers($c['months']);
            $times = array_map(fn ($k) => $c[$k] === '' ? '' : self::hour($c[$k]), ['from', 'to']);
            foreach (['days' => $days, 'weeks' => $weeks, 'months' => $months] as $k => $v) {
                $v === null ? $w[] = __('sguide.e_cell', ['what' => __('sguide.c_'.$k), 'v' => $c[$k]]) : null;
            }
            in_array(null, $times, true) ? $w[] = __('sguide.e_time') : null;
            $when = self::plain($c['when']);
            $kind = preg_match('#24 ?/ ?7|24 ?h|always|toujours#', $when) ? 'always' : (preg_match('/on call|sur appel|astreinte/', $when) ? 'call' : ($when !== '' ? null
                : ($days ? ($weeks || $months ? 'month' : 'week') : ($months ? 'months' : 'ask'))));
            $kind === null ? $w[] = __('sguide.e_cell', ['what' => __('sguide.c_when'), 'v' => $c['when']]) : null;
            $kind === 'month' && ! $weeks ? $w[] = __('sguide.e_need_weeks') : null;
            $service = self::serviceOf($c['service']);
            [$row, $e] = self::read(['service' => $service ?? 'own', 'own_name' => $c['service'], 'kind' => $kind ?? 'ask', 'days' => $days, 'weeks' => $weeks, 'months' => $months,
                'from_time' => $times[0], 'to_time' => $times[1], 'phone' => $c['phone'], 'note' => $c['note']]);
            $w = array_unique(array_merge($w, array_values(array_diff_key($e, ['weeks' => 1]))));
            if (self::phoneWrong($c['whatsapp'] ?: null)) {
                $w[] = __('sguide.e_phone');
            }
            $w ? $wrong[] = __('sguide.e_row', ['n' => $i + 1, 'why' => implode(' ', array_unique($w))]) : $good[] = [$c, $row];
        }
        if ($wrong || ! $good) {
            throw TheatreException::items(['table' => implode("\n", array_slice($wrong, 0, 12)) ?: __('sguide.e_empty')]);
        }

        return DB::transaction(function () use ($g, $good) {
            $n = [0, 0, 0];
            foreach ($good as [$c, $row]) {
                $p = self::placeNamed($g, $c['hospital'], $c['town'] ?: null);
                if (! $p) {
                    $p = SpecialistGuidePlace::create(['guide_id' => $g->id, 'name' => mb_substr($c['hospital'], 0, 150), 'town' => self::text($c['town'], 100), 'phone' => $row['phone'],
                        'whatsapp' => self::text($c['whatsapp'], 40), 'code' => self::code(), 'checked_on' => today()]);
                    $n[1]++;
                } elseif (! $p->phone && $row['phone']) {
                    $p->update(['phone' => $row['phone']]);
                }
                // the number of the hospital is not written again on each line
                $row['phone'] = $row['phone'] && self::dial($row['phone']) !== self::dial($p->phone) ? $row['phone'] : null;
                $there = $p->lines()->get()->contains(fn ($x) => $x->service === $row['service'] && self::plain($x->own_name) === self::plain($row['own_name'])
                    && collect(['kind', 'days', 'weeks', 'months', 'from_time', 'to_time'])->every(fn ($k) => (string) $x->$k === (string) $row[$k]));
                if ($there) {
                    $n[2]++;
                    continue;
                }
                SpecialistGuideLine::create($row + ['guide_id' => $g->id, 'place_id' => $p->id]);
                $n[0]++;
            }

            return $n;
        });
    }
}
