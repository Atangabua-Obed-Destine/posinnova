<?php

namespace App\Utils;

use App\Campaign;
use App\CampaignPerson;
use App\CareCase;
use App\Contact;
use App\HivTest;
use App\PatientDetail;
use App\Utils\Registers as R;
use App\Utils\TheatreException as Stop;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova hospital: health campaigns: free tests given outside the hospital.
 *
 * The work is done on paper: forms with a number are printed, filled in on the day, and typed in afterwards (or at once,
 * where there is Internet). Each person keeps a slip with the number, the same for everybody, so that carrying one says
 * nothing. Reception finds the form again with the number.
 *
 * HIV: the results are in hiv_tests, never in campaign_people, and only the people who keep the HIV register
 * (App\Utils\Registers::may('hiv')) type them, see them, and see who is asked to come because of them. One quick test that
 * reacts is "to confirm", never "positive".
 */
class Campaigns
{
    /** What is ready-made: test => kind. A campaign may add its own: sign (negative / positive), look (nothing seen / to be seen), num (a number with limits). */
    const TESTS = ['hiv' => 'hiv', 'bp' => 'bp', 'sugar' => 'sugar', 'bmi' => 'bmi', 'muac' => 'muac', 'malaria' => 'sign', 'hepb' => 'sign', 'hepc' => 'sign', 'syphilis' => 'sign', 'eyes' => 'look', 'teeth' => 'look', 'breast' => 'look'];

    const FIRST = ['hiv', 'bp', 'sugar'];

    const OWN = ['sign', 'look', 'num'];

    const NAMES = ['none', 'optional', 'required'];

    /** Ready-made questions => kind. */
    const QUESTIONS = ['before' => 'yes_no', 'known_bp' => 'yes_no', 'known_sugar' => 'yes_no', 'pregnant' => 'yes_no', 'smokes' => 'yes_no', 'area' => 'text', 'job' => 'text'];

    const ASK = ['yes_no', 'choice', 'text'];

    const UNITS = ['g' => ['g/L', 1, 2], 'mg' => ['mg/dL', 100, 0], 'mmol' => ['mmol/L', 5.55, 1]];

    /** They will not come here, and why. */
    const OUTCOMES = ['elsewhere', 'refused', 'not_found', 'dead'];

    const CALLS = ['coming', 'no_answer', 'wrong', 'other'];

    /** The papers, and how many numbers may be printed at once. */
    const AT_ONCE = ['form' => 300, 'list' => 1500, 'slips' => 1000];

    const ON_LIST = 15;

    /** Letters of the check at the end of a number: none that looks like a figure. */
    const LETTERS = 'ABCDEFGHJKLMNPRSTUVWXYZ';

    const MAX_NUMBERS = 20000;

    protected static $ready = null;

    public static function ready(): bool
    {
        return self::$ready ??= Schema::hasTable('campaigns');
    }

    public static function on($business_id): bool
    {
        return self::ready() && ClinicSettings::sectionOn($business_id, 'campaigns');
    }

    // ------------------------------------------------------------------ who may

    public static function mayManage($u = null): bool
    {
        return ($u ?: auth()->user())->can('campaign.manage');
    }

    public static function mayEnter($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('campaign.enter') || $u->can('campaign.manage');
    }

    /** Receives a person who comes with a slip: reception, and those who work on campaigns. */
    public static function mayReceive($u = null): bool
    {
        $u = $u ?: auth()->user();

        return $u->can('visit.create') || self::mayEnter($u);
    }

    /** The HIV part of the forms: only those named in Clinic settings. */
    public static function mayHiv($u = null): bool
    {
        return R::may('hiv', $u);
    }

    public static function find($business_id, $id): Campaign
    {
        return Campaign::forBusiness($business_id)->findOrFail((int) $id);
    }

    public static function person(Campaign $c, $id): CampaignPerson
    {
        return CampaignPerson::where('campaign_id', $c->id)->findOrFail((int) $id)->setRelation('campaign', $c);
    }

    // ------------------------------------------------------------------ the campaign

    public static function state(Campaign $c): string
    {
        return $c->closed_at ? 'closed' : ($c->starts_on->gt(today()) ? 'coming' : ($c->ends_on->gte(today()) ? 'now' : 'after'));
    }

    /** The name of a test, in the words of whoever reads. */
    public static function testName(array $t): string
    {
        return ! empty($t['name']) ? $t['name'] : __('campaign.t_'.$t['k']);
    }

    public static function questionName(array $q): string
    {
        return ! empty($q['name']) ? $q['name'] : __('campaign.q_'.$q['k']);
    }

    public static function save($business_id, array $in, $user_id, ?Campaign $c = null): Campaign
    {
        if ($c && $c->closed_at) {
            throw new Stop(__('campaign.e_closed'));
        }
        $err = $ask = [];
        $name = R::text($in, 'name', 150);
        if (! $name) {
            $err['name'] = __('campaign.e_name');
        }
        $from = BloodBank::date($in['starts_on'] ?? null);
        $to = BloodBank::date($in['ends_on'] ?? null) ?: $from;
        if (! $from) {
            $err['starts_on'] = __('reg.e_date_needed');
        } elseif ($to->lt($from)) {
            $err['ends_on'] = __('campaign.e_ends');
        } elseif ($to->diffInDays($from) > 366) {
            $err['ends_on'] = __('campaign.e_long');
        }
        $names = R::one($in, 'names', self::NAMES);
        if (! $names) {
            $err['names'] = __('theatre.e_answer');
        }
        $tests = self::readTests($in, $err, $c);
        $questions = self::readQuestions($in, $err, $c);
        $ages = self::readAges($in['ages'] ?? '');
        if (! $ages) {
            $err['ages'] = __('campaign.e_ages');
        }
        $target = self::count($in, 'target', 1, self::MAX_NUMBERS, $err);
        $lead = ($in['lead_id'] ?? null) ? \App\User::where('business_id', $business_id)->where('id', (int) $in['lead_id'])->value('id') : null;
        if ($err) {
            throw Stop::items($err);
        }
        if (in_array('hiv', array_column($tests, 'k'), true)) {
            if (! R::hivPeople($business_id)) {
                $ask[] = __('campaign.a_no_keeper');
            }
            if ($names === 'required') {
                $ask[] = __('campaign.a_hiv_names');
            }
        }
        if ($c && $c->people()->where(fn ($q) => $q->where('seen_on', '<', $from->toDateString())->orWhere('seen_on', '>', $to->toDateString()))->exists()) {
            $ask[] = __('campaign.a_days_out');
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }
        $row = ['name' => $name, 'place' => R::text($in, 'place', 190), 'starts_on' => $from->toDateString(), 'ends_on' => $to->toDateString(), 'partner' => R::text($in, 'partner', 190), 'target' => $target, 'lead_id' => $lead,
            'team' => R::text($in, 'team', 1000), 'names' => $names, 'tests' => $tests, 'questions' => $questions, 'ages' => $ages, 'words' => R::text($in, 'words', 600), 'slip_words' => R::text($in, 'slip_words', 300), ];
        if ($c) {
            $c->update($row);

            return $c;
        }

        return DB::transaction(function () use ($business_id, $row, $user_id) {
            DB::table('business')->where('id', $business_id)->lockForUpdate()->value('id');

            return Campaign::create($row + ['business_id' => $business_id, 'number' => R::number($business_id, 'campaigns', 'CAM'), 'code' => self::nextCode(Campaign::forBusiness($business_id)->pluck('code')->all()), 'created_by' => $user_id]);
        });
    }

    /** A1 … A9, B1 … Z9, then AA1 …; without letters that look like figures. */
    public static function nextCode(array $had): string
    {
        $l = str_split(self::LETTERS);
        foreach (array_merge([''], $l) as $a) {
            foreach ($l as $b) {
                for ($n = 1; $n <= 9; $n++) {
                    if (! in_array($a.$b.$n, $had, true)) {
                        return $a.$b.$n;
                    }
                }
            }
        }

        throw new Stop(__('messages.something_went_wrong'));
    }

    protected static function limit($v): ?float
    {
        $v = str_replace([',', ' '], ['.', ''], trim((string) $v));

        return is_numeric($v) && $v >= 0 && $v < 1000000 ? round((float) $v, 2) : null;
    }

    /** The tests chosen, with what may be set for each; a test that has results cannot go. */
    protected static function readTests(array $in, array &$err, ?Campaign $c): array
    {
        $used = $c ? self::used($c) : [];
        $out = [];
        foreach (array_keys(self::TESTS) as $k) {
            if (! in_array($k, (array) ($in['tests'] ?? []), true)) {
                continue;
            }
            $t = ['k' => $k, 'kind' => self::TESTS[$k]];
            $had = $c ? $c->test($k) : null;
            if ($k === 'hiv') {
                $t['steps'] = (int) ($in['hiv_steps'] ?? 1) === 3 ? 3 : 1;
            } elseif ($k === 'bp') {
                $t['sys'] = (int) (self::limit($in['bp_sys'] ?? '') ?: 140);
                $t['dia'] = (int) (self::limit($in['bp_dia'] ?? '') ?: 90);
                if ($t['sys'] < 100 || $t['sys'] > 200 || $t['dia'] < 60 || $t['dia'] > 130) {
                    $err['bp_sys'] = __('campaign.e_bp_limits');
                }
            } elseif ($k === 'sugar') {
                $unit = isset(self::UNITS[$in['sugar_unit'] ?? '']) ? $in['sugar_unit'] : 'g';
                if ($had && in_array('sugar', $used, true)) {
                    $unit = $had['unit'];   // the results typed are in this unit
                }
                $t['unit'] = $unit;
                [$fast, $any] = self::sugarLimits($unit);
                $t['fast'] = self::limit($in['sugar_fast'] ?? '') ?: $fast;
                $t['any'] = self::limit($in['sugar_any'] ?? '') ?: $any;
                [$lo, $hi] = [round(0.8 * self::UNITS[$unit][1], 2), round(4 * self::UNITS[$unit][1], 2)];
                if ($t['fast'] < $lo || $t['fast'] > $hi || $t['any'] < $lo || $t['any'] > $hi) {
                    $err['sugar_fast'] = __('campaign.e_sugar_limits', ['unit' => self::UNITS[$unit][0]]);
                }
            }
            $out[] = $t;
        }
        // the campaign's own: they keep their key, so that the results stay with them
        $n = 0;
        foreach (array_slice((array) ($in['own'] ?? []), 0, 10) as $o) {
            $name = mb_substr(trim((string) ($o['name'] ?? '')), 0, 60);
            if ($name === '') {
                continue;
            }
            $kind = R::one((array) $o, 'kind', self::OWN);
            $k = preg_match('/^x\d{1,2}$/', (string) ($o['k'] ?? '')) && $c && $c->test($o['k']) ? $o['k'] : null;
            if (! $kind) {
                $err['own'] = __('campaign.e_own_kind', ['name' => $name]);

                continue;
            }
            if ($k && in_array($k, $used, true)) {
                $kind = $c->test($k)['kind'];
            }
            $t = ['k' => $k, 'kind' => $kind, 'name' => $name];
            if ($kind === 'num') {
                $t += ['unit' => mb_substr(trim((string) ($o['unit'] ?? '')), 0, 12), 'low' => self::limit($o['low'] ?? ''), 'high' => self::limit($o['high'] ?? '')];
                if ($t['low'] !== null && $t['high'] !== null && $t['low'] >= $t['high']) {
                    $err['own'] = __('campaign.e_own_limits', ['name' => $name]);
                }
            }
            $out[] = $t;
        }
        $keys = array_merge($used, array_filter(array_column($out, 'k')));
        foreach ($out as &$t) {
            if (! $t['k']) {
                while (in_array('x'.(++$n), $keys, true) || ($c && $c->test('x'.$n))) {
                }
                $t['k'] = 'x'.$n;
                $keys[] = $t['k'];
            }
        }
        unset($t);
        if ($gone = array_diff($used, array_column($out, 'k'))) {
            $err['tests'] = __('campaign.e_test_used', ['tests' => implode(', ', array_map(fn ($k) => self::testName($c->test($k) ?: ['k' => $k]), $gone))]);
        }
        if (! $out && empty($err['tests']) && empty($err['own'])) {
            $err['tests'] = __('campaign.e_tests');
        }

        return $out;
    }

    /** Fasting, then at any moment: 1.26 and 2.00 g/L. @return float[] */
    public static function sugarLimits(string $unit): array
    {
        return ['g' => [1.26, 2.0], 'mg' => [126, 200], 'mmol' => [7.0, 11.1]][$unit];
    }

    /** The tests of this campaign that have at least one result. */
    public static function used(Campaign $c): array
    {
        $out = [];
        foreach ($c->tests as $t) {
            $has = $t['k'] === 'hiv' ? self::hivOf($c)->exists() : $c->people()->whereNotNull('results')->whereRaw("JSON_CONTAINS_PATH(results, 'one', ?)", ['$.'.$t['k']])->exists();
            if ($has) {
                $out[] = $t['k'];
            }
        }

        return $out;
    }

    protected static function readQuestions(array $in, array &$err, ?Campaign $c): array
    {
        $out = [];
        foreach (self::QUESTIONS as $k => $kind) {
            if (in_array($k, (array) ($in['questions'] ?? []), true)) {
                $out[] = ['k' => $k, 'kind' => $kind];
            }
        }
        $n = 0;
        $mine = fn ($k) => $c && collect($c->questions)->contains('k', $k);
        $keys = array_column(array_slice((array) ($in['ownq'] ?? []), 0, 10), 'k');
        foreach (array_slice((array) ($in['ownq'] ?? []), 0, 10) as $o) {
            $name = mb_substr(trim((string) ($o['name'] ?? '')), 0, 120);
            if ($name === '') {
                continue;
            }
            $kind = R::one((array) $o, 'kind', self::ASK);
            if (! $kind) {
                $err['ownq'] = __('campaign.e_own_kind', ['name' => $name]);

                continue;
            }
            $k = preg_match('/^y\d{1,2}$/', (string) ($o['k'] ?? '')) && $mine($o['k']) ? $o['k'] : null;
            while (! $k) {
                $try = 'y'.(++$n);
                $k = in_array($try, $keys, true) || $mine($try) ? null : $try;
            }
            $q = ['k' => $k, 'kind' => $kind, 'name' => $name];
            if ($kind === 'choice') {
                $q['opts'] = array_values(array_unique(array_slice(array_filter(array_map(fn ($x) => mb_substr(trim($x), 0, 40), preg_split('/[,;\n]+/', (string) ($o['opts'] ?? '')))), 0, 10)));
                if (count($q['opts']) < 2) {
                    $err['ownq'] = __('campaign.e_choices', ['name' => $name]);
                }
            }
            $out[] = $q;
        }

        return $out;
    }

    /** "0, 15, 25, 50" as it is kept, or null. */
    public static function readAges($v): ?string
    {
        $l = array_values(array_filter(preg_split('/[^0-9]+/', (string) $v), 'strlen'));
        $l = array_map('intval', $l ?: [0, 15, 25, 50]);
        $l = array_values(array_unique(array_merge([0], $l)));
        $ok = $l;
        sort($ok);

        return $ok === $l && count($l) <= 15 && max($l) <= 100 ? implode(',', $l) : null;
    }

    /** What a new campaign begins with: the last one, or what is usual. */
    public static function start($business_id, ?Campaign $like = null): array
    {
        $x = $like ?: Campaign::forBusiness($business_id)->orderByDesc('id')->first();
        if ($x) {
            return ['name' => $like ? $like->name : '', 'place' => $like ? $like->place : '', 'partner' => $like ? $like->partner : '', 'team' => $x->team, 'lead_id' => $x->lead_id, 'target' => $like ? $like->target : null, 'names' => $x->names, 'tests' => $x->tests, 'questions' => (array) $x->questions,
                'ages' => $x->ages, 'words' => $x->words, 'slip_words' => $x->slip_words, ];
        }

        return ['name' => '', 'place' => '', 'partner' => '', 'team' => '', 'lead_id' => auth()->id(), 'target' => null, 'names' => 'optional', 'tests' => array_map(fn ($k) => ['k' => $k, 'kind' => self::TESTS[$k]], self::FIRST),
            'questions' => [['k' => 'before', 'kind' => 'yes_no'], ['k' => 'area', 'kind' => 'text']], 'ages' => '0,15,25,50', 'words' => '', 'slip_words' => '', ];
    }

    public static function delete(Campaign $c): void
    {
        if ($c->people()->exists() || self::hivOf($c)->exists()) {
            throw new Stop(__('campaign.e_has_people'));
        }
        if ($c->kits()->exists()) {
            throw new Stop(__('campaign.e_has_kits'));
        }
        $c->delete();
    }

    public static function close(Campaign $c, array $in, $user_id): void
    {
        $ask = [];
        if (! $c->closed_at) {
            if ($c->ends_on->gte(today())) {
                $ask[] = __('campaign.a_not_over');
            }
            if ($n = self::missing($c)['n']) {
                $ask[] = trans_choice('campaign.a_missing', $n, ['n' => $n]);
            }
            if ($ask && empty($in['sure'])) {
                throw Stop::ask($ask);
            }
        }
        $c->update($c->closed_at ? ['closed_at' => null, 'closed_by' => null] : ['closed_at' => now(), 'closed_by' => $user_id]);
    }

    // ------------------------------------------------------------------ the numbers on the forms

    /** A1-0045-K */
    public static function slip(Campaign $c, int $n): string
    {
        $s = $c->code.'-'.str_pad((string) $n, 4, '0', STR_PAD_LEFT);

        return $s.'-'.self::check($c->code, $n);
    }

    /** The letter that shows a number was copied wrongly. */
    public static function check(string $code, int $n): string
    {
        $sum = 0;
        foreach (str_split($code.str_pad((string) $n, 5, '0', STR_PAD_LEFT)) as $i => $x) {
            $sum += ($i + 2) * (ctype_digit($x) ? (int) $x : ord($x) - 55);
        }

        return self::LETTERS[$sum % strlen(self::LETTERS)];
    }

    /** The number written on a form or a slip, however it is typed; null when it cannot be. @return array|null [Campaign, n] */
    public static function readSlip($business_id, $typed): ?array
    {
        $s = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $typed));
        if (! preg_match('/^([A-Z]{1,2}[1-9])(\d{1,5})([A-Z])$/', $s, $m) || self::check($m[1], (int) $m[2]) !== $m[3]) {
            return null;
        }
        $c = Campaign::forBusiness($business_id)->where('code', $m[1])->first();

        return $c && (int) $m[2] > 0 ? [$c, (int) $m[2]] : null;
    }

    /** What the typist wrote in the box of the number: 45, or A1-0045-K of this campaign. */
    protected static function formNo(Campaign $c, $typed): ?int
    {
        $s = trim((string) $typed);
        if (preg_match('/^\d{1,5}$/', $s)) {
            return (int) $s ?: null;
        }
        $x = self::readSlip($c->business_id, $s);

        return $x && $x[0]->id === $c->id ? $x[1] : null;
    }

    /** Papers asked for: from which number to which; remembers how far the numbers went. @return int[] [from, to] */
    public static function printed(Campaign $c, array $in, string $what): array
    {
        self::openOnly($c);
        $err = [];
        $from = self::count($in, 'from', 1, self::MAX_NUMBERS, $err);
        $to = self::count($in, 'to', 1, self::MAX_NUMBERS, $err);
        foreach (['from' => $from, 'to' => $to] as $k => $v) {
            if (! $v && empty($err[$k])) {
                $err[$k] = __('campaign.e_number');
            }
        }
        if (! $err && $to < $from) {
            $err['to'] = __('campaign.e_to');
        }
        $most = self::AT_ONCE[$what];
        if (! $err && $to - $from >= $most) {
            $err['to'] = __('campaign.e_at_once', ['n' => $most]);
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($what === 'list') {   // a page is always full
            $to = min(self::MAX_NUMBERS, $from + (int) ceil(($to - $from + 1) / self::ON_LIST) * self::ON_LIST - 1);
        }
        if ($what !== 'slips') {
            Campaign::where('id', $c->id)->where('printed_to', '<', $to)->update(['printed_to' => $to]);
        }

        return [$from, $to];
    }

    /** Printed, not typed and not said to be unused: [n, list of "12–15"]. */
    public static function missing(Campaign $c): array
    {
        if (! $c->printed_to) {
            return ['n' => 0, 'list' => [], 'first' => null];
        }
        $typed = $c->people()->whereNotNull('typed_at')->pluck('form_no')->all();
        $left = array_values(array_diff(range(1, $c->printed_to), $typed, array_map('intval', (array) $c->unused)));

        return ['n' => count($left), 'list' => self::ranges($left), 'first' => $left[0] ?? null];
    }

    public static function ranges(array $l): array
    {
        $out = [];
        $a = $z = null;
        foreach ($l as $x) {
            if ($z !== null && $x === $z + 1) {
                $z = $x;

                continue;
            }
            if ($a !== null) {
                $out[] = $a === $z ? (string) $a : $a.'–'.$z;
            }
            $a = $z = $x;
        }
        if ($a !== null) {
            $out[] = $a === $z ? (string) $a : $a.'–'.$z;
        }

        return $out;
    }

    /** These numbers were printed and not used (or lost); $undo: they were used after all. */
    public static function unused(Campaign $c, array $in): int
    {
        self::openOnly($c);
        $err = [];
        $from = self::count($in, 'from', 1, max(1, $c->printed_to), $err);
        $to = self::count($in, 'to', 1, max(1, $c->printed_to), $err) ?: $from;
        if (! $from && ! $err) {
            $err['from'] = __('campaign.e_number');
        }
        if ($from && $to && $to < $from) {
            $err['to'] = __('campaign.e_to');
        }
        if ($err) {
            throw Stop::items($err);
        }

        return DB::transaction(function () use ($c, $from, $to, $in) {
            $c = Campaign::where('id', $c->id)->lockForUpdate()->first();
            $these = range($from, $to);
            $had = array_map('intval', (array) $c->unused);
            $new = ! empty($in['undo']) ? array_diff($had, $these) : array_unique(array_merge($had, array_diff($these, $c->people()->pluck('form_no')->all())));
            sort($new);
            $c->update(['unused' => array_values($new)]);

            return abs(count($new) - count($had));
        });
    }

    protected static function openOnly(Campaign $c): void
    {
        if ($c->closed_at) {
            throw new Stop(__('campaign.e_closed'));
        }
    }

    // ------------------------------------------------------------------ typing a form

    /** The next number to type: the first missing after the last one typed, else the next after all. */
    public static function next(Campaign $c, ?int $after = null, bool $hiv = false): ?int
    {
        $q = $c->people();
        $typed = $hiv ? self::hivOf($c)->join('campaign_people as cp', 'cp.id', '=', 'hiv_tests.campaign_person_id')->pluck('cp.form_no')->all() : $q->whereNotNull('typed_at')->pluck('form_no')->all();
        $skip = array_flip(array_merge($typed, array_map('intval', (array) $c->unused)));
        for ($n = max(1, (int) $after + 1); $n <= self::MAX_NUMBERS; $n++) {
            if (! isset($skip[$n])) {
                return $n;
            }
        }

        return null;
    }

    /**
     * Writes a form. $only 'hiv': the part kept apart, typed on its own by those who keep the HIV register.
     *
     * @return array [CampaignPerson, words of what needs care]
     */
    public static function write(Campaign $c, array $in, $user, ?CampaignPerson $p = null, bool $only = false): array
    {
        self::openOnly($c);
        $err = $ask = [];
        $keeper = $c->has('hiv') && self::mayHiv($user);
        if ($only && ! $keeper) {
            throw new Stop(__('campaign.e_not_yours'));
        }
        $no = $p ? $p->form_no : self::formNo($c, $in['form_no'] ?? null);
        if (! $no || $no > self::MAX_NUMBERS) {
            $err['form_no'] = __('campaign.e_form_no');
        }
        $row = $p ?: ($no ? CampaignPerson::where('campaign_id', $c->id)->where('form_no', $no)->first() : null);
        if (! $p && $row && ($only ? $row->hiv()->exists() : $row->typed_at)) {
            $err['form_no'] = __('campaign.e_typed_already', ['no' => $no]);
        }
        $day = R::past($in, 'seen_on', $err, true);
        $sex = R::one($in, 'sex', ['M', 'F']);
        if (! $sex) {
            $err['sex'] = __('campaign.e_sex');
        }
        $months = self::readAge($in, $err);
        $data = ['seen_on' => optional($day)->toDateString(), 'sex' => $sex, 'age_months' => $months];
        $hiv = $keeper ? self::readHiv($c, $in, $err, $ask, $only) : null;
        $flags = [];
        $urgent = false;
        if (! $only) {
            $data['name'] = $c->names === 'none' ? null : R::text($in, 'name', 150);
            if ($c->names === 'required' && ! $data['name']) {
                $err['name'] = __('campaign.e_person_name');
            }
            $phone = $c->names === 'none' ? null : R::text($in, 'phone', 40);
            if ($phone && strlen(preg_replace('/\D/', '', $phone)) < 8) {
                $err['phone'] = __('campaign.e_phone');
            }
            $data['phone'] = $phone;
            $call = R::one($in, 'may_call', ['yes', 'no']);
            $data['may_call'] = $phone && $call ? $call === 'yes' : null;
            if ($phone && ! $call) {
                $err['may_call'] = __('campaign.e_may_call');
            }
            $results = [];
            foreach ($c->tests as $t) {
                if ($t['k'] !== 'hiv' && ($r = self::readResult($t, $in, $err, $ask)) !== null) {
                    $results[$t['k']] = $r;
                    if ($bad = self::flag($t, $r, $months)) {
                        $flags[] = $t['k'];
                        $urgent = $urgent || $bad === 2;
                    }
                }
            }
            $answers = [];
            foreach ((array) $c->questions as $q) {
                $v = $q['kind'] === 'yes_no' ? R::one((array) ($in['a'] ?? []), $q['k'], ['yes', 'no']) : ($q['kind'] === 'choice' ? R::one((array) ($in['a'] ?? []), $q['k'], $q['opts']) : R::text((array) ($in['a'] ?? []), $q['k'], 150));
                if ($v !== null) {
                    $answers[$q['k']] = $v;
                }
            }
            if ($sex === 'M' && ($answers['pregnant'] ?? null) === 'yes') {
                $err['a.pregnant'] = __('campaign.e_man_pregnant');
            }
            $refer = R::one($in, 'refer', ['yes', 'no']);
            $data += ['results' => $results ?: null, 'answers' => $answers ?: null, 'flags' => $flags ?: null, 'urgent' => $urgent, 'refer' => $refer ? $refer === 'yes' : null, 'note' => R::text($in, 'note', 300)];
            if (! $results && ! $hiv && ! ($row && $keeper && $row->hiv) && ! $err) {
                $ask[] = __($c->has('hiv') && ! $keeper ? 'campaign.a_nothing_but_hiv' : 'campaign.a_nothing');
            }
            if ($flags && $refer === 'no') {
                $ask[] = __('campaign.a_flag_no', ['tests' => implode(', ', array_map(fn ($k) => self::testName($c->test($k)), $flags))]);
            }
            if ($data['name'] && $no && ! $err && CampaignPerson::where('campaign_id', $c->id)->where('form_no', '!=', $no)->where('name', $data['name'])->where('sex', $sex)
                ->where(fn ($q) => $phone ? $q->where('phone', $phone)->orWhereNull('phone') : $q)->exists()) {
                $ask[] = __('campaign.a_same_name', ['name' => $data['name']]);
            }
        }
        if ($only && $hiv === null && empty($err['t1'])) {
            $err['t1'] = __('theatre.e_answer');
        }
        if ($err) {
            throw Stop::items($err);
        }
        if ($day->lt($c->starts_on) || $day->gt($c->ends_on)) {
            $ask[] = __('campaign.a_other_day', ['from' => $c->starts_on->format('d/m/Y'), 'to' => $c->ends_on->format('d/m/Y')]);
        }
        if ($row && ! $p && (($row->sex && $row->sex !== $sex) || ($row->age_months !== null && abs($row->age_months - $months) > 24))) {
            $ask[] = __('campaign.a_not_same', ['no' => $no]);   // the two parts of one number do not say the same person
        }
        if (! $p && $c->printed_to && $no > $c->printed_to) {
            $ask[] = __('campaign.a_not_printed', ['no' => $no, 'to' => $c->printed_to]);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        $row = DB::transaction(function () use ($c, $row, $no, $data, $hiv, $only, $user, $p, $in, $keeper) {
            if (in_array($no, array_map('intval', (array) $c->unused), true)) {
                $c->update(['unused' => array_values(array_diff(array_map('intval', $c->unused), [$no]))]);
            }
            if (! $only) {
                $data += ['typed_at' => $row && $row->typed_at ? $row->typed_at : now(), 'typed_by' => $row && $row->typed_by ? $row->typed_by : $user->id];
            }
            if ($row) {
                $row->update($data);
            } else {
                $row = CampaignPerson::create($data + ['business_id' => $c->business_id, 'campaign_id' => $c->id, 'form_no' => $no, 'created_by' => $user->id]);
            }
            if ($keeper) {
                self::keepHiv($c, $row->setRelation('campaign', $c), $hiv, $user, (bool) $p || $only);
            } else {   // the same person, put right: the part kept apart follows, unseen
                HivTest::where('campaign_person_id', $row->id)->update(['sex' => $row->sex, 'age' => intdiv((int) $row->age_months, 12), 'tested_on' => $row->seen_on->toDateString()]);
            }

            return $row;
        });
        $words = array_map(fn ($k) => self::testName($c->test($k)), $flags);
        if ($hiv && $hiv['result'] !== 'neg') {
            $words[] = self::testName($c->test('hiv'));
        }

        return [$row, $words];
    }

    protected static function readAge(array $in, array &$err): ?int
    {
        $v = trim((string) ($in['age'] ?? ''));
        $m = ($in['age_unit'] ?? 'y') === 'm';
        if (! preg_match('/^\d{1,3}$/', $v) || $v > ($m ? 60 : 110)) {
            $err['age'] = __($v === '' ? 'campaign.e_age' : 'campaign.e_age_range');

            return null;
        }

        return $m ? (int) $v : 12 * (int) $v;
    }

    /** A whole number within its limits, or an error on its field. */
    public static function count(array $in, string $f, int $min, int $max, array &$err): ?int
    {
        $v = self::num($in, $f, $min, $max, $err, __('campaign.f_'.$f));

        return $v === null ? null : (int) $v;
    }

    protected static function num(array $in, string $f, $min, $max, array &$err, string $what, int $dec = 0): ?float
    {
        $v = str_replace([',', ' '], ['.', ''], trim((string) ($in[$f] ?? '')));
        if ($v === '') {
            return null;
        }
        if (! is_numeric($v) || $v < $min || $v > $max) {
            $err[$f] = __('theatre.e_value', ['what' => $what, 'min' => $min, 'max' => $max]);

            return null;
        }

        return round((float) $v, $dec);
    }

    /** One test as it was typed; null when it was not done. */
    protected static function readResult(array $t, array $in, array &$err, array &$ask)
    {
        $k = $t['k'];
        $f = 'r_'.$k;
        switch ($t['kind']) {
            case 'sign':
                return R::one($in, $f, ['neg', 'pos']);
            case 'look':
                return R::one($in, $f, ['ok', 'see']);
            case 'num':
                return self::num($in, $f, 0, 1000000, $err, self::testName($t), 2);
            case 'muac':
                $v = self::num($in, $f, 5, 60, $err, self::testName($t), 1);   // cm

                return $v;
            case 'bp':
                $s = self::num($in, 'r_bp_sys', 50, 300, $err, __('campaign.sys'));
                $d = self::num($in, 'r_bp_dia', 20, 200, $err, __('campaign.dia'));
                if ($s === null && $d === null) {
                    return null;
                }
                if ($s === null || $d === null || $d >= $s) {
                    $err += [$s === null ? 'r_bp_sys' : 'r_bp_dia' => __($s === null || $d === null ? 'campaign.e_bp_both' : 'campaign.e_bp_order')];

                    return null;
                }

                return [(int) $s, (int) $d];
            case 'sugar':
                $x = self::UNITS[$t['unit']];
                $v = self::num($in, 'r_sugar', round(0.2 * $x[1], 1), round(8 * $x[1]), $err, self::testName($t).' ('.$x[0].')', $x[2]);
                if ($v === null) {
                    return null;
                }
                $fast = R::one($in, 'r_fasting', ['yes', 'no']);
                if (! $fast) {
                    $err['r_fasting'] = __('campaign.e_fasting');
                }

                return [$v, $fast === 'yes' ? 1 : 0];
            case 'bmi':
                $w = self::num($in, 'r_weight', 1, 300, $err, __('campaign.weight'), 1);
                $h = self::num($in, 'r_height', 40, 230, $err, __('campaign.height'));

                return $w === null && $h === null ? null : [$w, $h];
        }

        return null;
    }

    public static function bmi($r): ?float
    {
        return is_array($r) && ! empty($r[0]) && ! empty($r[1]) ? round($r[0] / (($r[1] / 100) ** 2), 1) : null;
    }

    /** 0: nothing, 1: to be seen at the hospital, 2: soon (very high pressure or sugar, very low sugar, a very thin child). */
    public static function flag(array $t, $r, ?int $months): int
    {
        switch ($t['kind']) {
            case 'sign':
                return $r === 'pos' ? 1 : 0;
            case 'look':
                return $r === 'see' ? 1 : 0;
            case 'num':
                return ($t['low'] ?? null) !== null && $r < $t['low'] || ($t['high'] ?? null) !== null && $r > $t['high'] ? 1 : 0;
            case 'bp':
                return $r[0] >= 180 || $r[1] >= 110 ? 2 : ($r[0] >= $t['sys'] || $r[1] >= $t['dia'] ? 1 : 0);
            case 'sugar':
                $g = $r[0] / self::UNITS[$t['unit']][1];   // in g/L

                return $g >= 3 || $g < 0.7 ? 2 : ($r[0] >= ($r[1] ? $t['fast'] : $t['any']) ? 1 : 0);
            case 'muac':   // the arm of a child from 6 months to 5 years: under 11.5 cm, under 12.5 cm
                return $months !== null && $months >= 6 && $months < 60 ? ($r < 11.5 ? 2 : ($r < 12.5 ? 1 : 0)) : 0;
            case 'bmi':
                $b = self::bmi($r);

                return $b !== null && $months !== null && $months >= 216 && ($b >= 30 || $b < 18.5) ? 1 : 0;
        }

        return 0;
    }

    /** A result in words: "170/100", "1.45 g/L, fasting". */
    public static function words(array $t, $r): string
    {
        if ($r === null) {
            return '';
        }
        switch ($t['kind']) {
            case 'sign':
                return __('campaign.r_'.$r);
            case 'look':
                return __('campaign.r_'.$r);
            case 'num':
                return trim((float) $r.' '.($t['unit'] ?? ''));
            case 'muac':
                return (float) $r.' cm';
            case 'bp':
                return $r[0].'/'.$r[1];
            case 'sugar':
                return (float) $r[0].' '.self::UNITS[$t['unit']][0].($r[1] ? ', '.__('campaign.fasting') : '');
            case 'bmi':
                $b = self::bmi($r);

                return trim(($r[0] ? (float) $r[0].' kg' : '').($r[1] ? ' · '.(int) $r[1].' cm' : '').($b ? ' · '.__('campaign.bmi_short').' '.$b : ''), ' ·');
        }

        return '';
    }

    public static function age(?int $months): string
    {
        return $months === null ? '' : ($months < 24 ? trans_choice('reg.n_months', $months, ['n' => $months]) : trans_choice('reg.n_years', intdiv($months, 12), ['n' => intdiv($months, 12)]));
    }

    // ------------------------------------------------------------------ HIV, kept apart

    /** The HIV tests of a campaign (cancelled ones left out). */
    public static function hivOf(Campaign $c)
    {
        return HivTest::where('hiv_tests.business_id', $c->business_id)->valid()->whereIn('hiv_tests.campaign_person_id', CampaignPerson::where('campaign_id', $c->id)->select('id'));
    }

    protected static function readHiv(Campaign $c, array $in, array &$err, array &$ask, bool $only): ?array
    {
        $steps = $c->test('hiv')['steps'] ?? 1;
        $t1 = R::one($in, 't1', ['neg', 'pos']);
        if (! $t1) {
            return null;
        }
        $t2 = $steps === 3 && $t1 === 'pos' ? R::one($in, 't2', ['neg', 'pos']) : null;
        $t3 = $t2 === 'pos' ? R::one($in, 't3', ['neg', 'pos']) : null;
        $result = $t1 === 'neg' ? 'neg' : (HivTesting::reading($t1, $t2, $t3) ?: 'react');
        $before = R::one($in, 'counselled', ['yes', 'no']);
        $told = R::one($in, 'told', ['yes', 'no']);
        if (! $told) {
            $err['told'] = __('theatre.e_answer');
        }
        if ($before === 'no') {
            $ask[] = __('campaign.a_not_counselled');
        }

        return ['t1' => $t1, 't2' => $t2, 't3' => $t3, 'result' => $result, 'counselled' => $before ? $before === 'yes' : null, 'told' => $told === 'yes'];
    }

    /** Into the register of HIV tests, with the number of the form and no name. */
    protected static function keepHiv(Campaign $c, CampaignPerson $p, ?array $h, $user, bool $mayRemove): void
    {
        $had = HivTest::where('campaign_person_id', $p->id)->first();
        if (! $h) {
            if ($had && $mayRemove && ! $had->voided_at) {
                $had->update(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => __('campaign.void_words'), 'campaign_person_id' => null]);
            }
            if ($had && ! $mayRemove && ! $had->voided_at) {
                $had->update(['sex' => $p->sex, 'age' => intdiv((int) $p->age_months, 12), 'tested_on' => $p->seen_on]);
            }

            return;
        }
        $row = ['sex' => $p->sex, 'age' => intdiv((int) $p->age_months, 12), 'tested_on' => $p->seen_on, 'point' => 'campaign', 'code' => self::slip($c, $p->form_no), 't1' => $h['t1'], 't2' => $h['t2'], 't3' => $h['t3'], 'result' => $h['result'], 'counselled' => $h['counselled'],
            'told_on' => $h['told'] ? ($had && $had->told_on ? $had->told_on : $p->seen_on) : null, 'told_by' => $h['told'] ? ($had && $had->told_by ? $had->told_by : $user->id) : null, 'again_on' => $h['result'] === 'unclear' ? $p->seen_on->copy()->addDays(14) : null,
            // only a complete positive result goes to the person's file; the others are confirmed at the hospital
            'contact_id' => $h['result'] === 'pos' ? $p->contact_id : null, ];
        $had ? $had->update($row + ['voided_at' => null, 'voided_by' => null, 'void_reason' => null]) : HivTest::create($row + ['business_id' => $c->business_id, 'campaign_person_id' => $p->id, 'created_by' => $user->id]);
    }

    // ------------------------------------------------------------------ a form typed twice or by mistake

    public static function remove(CampaignPerson $p, array $in, $user): void
    {
        self::openOnly($p->campaign);
        if ($p->contact_id) {
            throw new Stop(__('campaign.e_came_already'));
        }
        $hiv = HivTest::where('campaign_person_id', $p->id)->first();
        if ($hiv && ! self::mayHiv($user)) {
            throw new Stop(__('campaign.e_hiv_part'));
        }
        if (empty($in['sure'])) {
            throw Stop::ask([__('campaign.a_remove', ['no' => self::slip($p->campaign, $p->form_no)])]);
        }
        DB::transaction(function () use ($p, $hiv, $user) {
            $hiv && $hiv->update(['voided_at' => now(), 'voided_by' => $user->id, 'void_reason' => __('campaign.void_words'), 'campaign_person_id' => null]);
            $p->delete();
        });
    }

    // ------------------------------------------------------------------ those asked to come

    /** Who should come to the hospital, as far as this person may know. */
    public static function toCome($business_id, bool $keeper, ?Campaign $c = null)
    {
        return CampaignPerson::forBusiness($business_id)->when($c, fn ($q) => $q->where('campaign_id', $c->id))->where(fn ($w) => self::needs($w, $keeper));
    }

    protected static function needs($w, bool $keeper)
    {
        $w->whereNotNull('campaign_people.flags')->orWhere('campaign_people.refer', 1);
        if ($keeper) {
            $w->orWhereIn('campaign_people.id', HivTest::valid()->where('result', '!=', 'neg')->whereNotNull('campaign_person_id')->select('campaign_person_id'));
        }

        return $w;
    }

    /** Why they should come: [test in words, result], as far as this person may know. */
    public static function reasons(CampaignPerson $p, bool $keeper): array
    {
        $out = [];
        foreach ((array) $p->flags as $k) {
            if ($t = $p->campaign->test($k)) {
                $out[] = [self::testName($t), self::words($t, $p->results[$k] ?? null)];
            }
        }
        if ($keeper && $p->hiv && $p->hiv->result !== 'neg') {
            $out[] = [self::testName(['k' => 'hiv']), __('reg.r_'.$p->hiv->result)];
        }
        if (! $out && $p->refer) {
            $out[] = [__('campaign.asked_by_team'), (string) $p->note];
        }

        return $out;
    }

    public static function call(CampaignPerson $p, array $in, $user): void
    {
        $how = R::one($in, 'how', self::CALLS);
        $end = R::one($in, 'outcome', self::OUTCOMES);
        $note = R::text($in, 'note', 200);
        if (! $how && ! $end) {
            throw Stop::items(['how' => __('theatre.e_answer')]);
        }
        if ($how === 'other' && ! $note) {
            throw Stop::items(['note' => __('campaign.e_note')]);
        }
        $calls = (array) $p->calls;
        $calls[] = array_filter(['at' => now()->toDateTimeString(), 'by' => $user->id, 'how' => $how, 'end' => $end, 'note' => $note]);
        $p->update(['calls' => array_slice($calls, -30)] + ($end ? ['outcome' => $end, 'outcome_on' => today()->toDateString()] : []));
    }

    public static function reopen(CampaignPerson $p): void
    {
        $p->update(['outcome' => null, 'outcome_on' => null]);
    }

    /** The message ready to send. It says neither the test, nor the result, nor the name of the campaign. */
    public static function message(CampaignPerson $p, $business): ?string
    {
        return $p->may_call && $p->phone ? R::whatsapp($p->business_id, $p->phone, str_replace(' .', '.', __('campaign.wa', ['name' => $p->name ?: '', 'hospital' => $business->name, 'slip' => self::slip($p->campaign, $p->form_no)]))) : null;
    }

    // ------------------------------------------------------------------ somebody comes with a slip

    /** What reception sees: a form, or a number that was given and not typed yet. @return array|null [Campaign, n, CampaignPerson|null] */
    public static function bySlip($business_id, $typed): ?array
    {
        $x = self::readSlip($business_id, $typed);
        if (! $x) {
            return null;
        }

        return [$x[0], $x[1], CampaignPerson::where('campaign_id', $x[0]->id)->where('form_no', $x[1])->first()];
    }

    /** Joins the form to a patient file, chosen or made now. */
    public static function arrive(Campaign $c, int $no, array $in, $user): Contact
    {
        $p = CampaignPerson::where('campaign_id', $c->id)->where('form_no', $no)->first();
        if ($p && $p->contact_id) {
            throw new Stop(__('campaign.e_came_already'));
        }
        $err = [];
        $which = R::one($in, 'which', ['file', 'new']);
        $who = null;
        if (! $which) {
            $err['which'] = __('theatre.e_answer');
        } elseif ($which === 'file') {
            $who = R::patient($c->business_id, $in['contact_id'] ?? null);
            if (! $who) {
                $err['contact_id'] = __('reg.e_patient');
            }
        } else {
            $name = R::text($in, 'name', 150);
            $phone = R::text($in, 'phone', 40);
            $sex = R::one($in, 'sex', ['M', 'F']);
            $months = self::readAge($in, $err);
            if (! $name) {
                $err['name'] = __('campaign.e_person_name');
            }
            if (! $sex) {
                $err['sex'] = __('campaign.e_sex');
            }
        }
        if ($err) {
            throw Stop::items($err);
        }
        $ask = [];
        if ($who && $p && ((R::sex($who) && $p->sex && R::sex($who) !== $p->sex) || (R::born($who) && $p->age_months !== null && abs(R::born($who)->diffInMonths($p->seen_on) - $p->age_months) > 60))) {
            $ask[] = __('campaign.a_other_person', ['sex' => __('reg.sex_'.$p->sex), 'age' => self::age($p->age_months)]);
        }
        if ($which === 'new' && ($same = Contact::where('business_id', $c->business_id)->onlyPatients()->where('name', $name)->first())) {
            $ask[] = __('campaign.a_file_exists', ['name' => $same->name, 'line' => R::line($same->load('patientDetails'))]);
        }
        if ($ask && empty($in['sure'])) {
            throw Stop::ask($ask);
        }

        return DB::transaction(function () use ($c, $p, $no, $who, $user, $which, &$name, &$phone, &$sex, &$months) {
            if ($which === 'new') {
                $born = ($p ? $p->seen_on->copy() : today())->subMonths($months);
                $who = R::newPatient($c->business_id, ['name' => $name, 'phone' => $phone, 'sex' => $sex, 'born' => $born->toDateString()], $user->id);
                PatientDetail::where('contact_id', $who->id)->update(['dob_estimated' => 1, 'next_of_kin_phone' => null]);
            }
            $came = ['contact_id' => $who->id, 'arrived_at' => now(), 'arrived_by' => $user->id, 'outcome' => null, 'outcome_on' => null];
            if ($p) {
                $p->update($came);
            } else {   // the form is still in the pile: the number is kept, the rest is typed later
                $born = R::born($who);
                $p = CampaignPerson::create($came + ['business_id' => $c->business_id, 'campaign_id' => $c->id, 'form_no' => $no, 'seen_on' => $c->starts_on->min(today()), 'sex' => R::sex($who), 'age_months' => $born ? (int) $born->diffInMonths($c->starts_on->min(today())) : null, 'created_by' => $user->id]);
            }
            HivTest::where('campaign_person_id', $p->id)->valid()->where('result', 'pos')->update(['contact_id' => $who->id]);

            return Contact::find($who->id);
        });
    }

    /** The wrong file was chosen. */
    public static function undoArrive(CampaignPerson $p): void
    {
        HivTest::where('campaign_person_id', $p->id)->update(['contact_id' => null]);
        $p->update(['contact_id' => null, 'arrived_at' => null, 'arrived_by' => null]);
    }

    /** Came with something to confirm for HIV, and no test since: for those who keep the register. */
    public static function toConfirm($business_id)
    {
        return CampaignPerson::forBusiness($business_id)->with(['campaign', 'patient.patientDetails', 'hiv'])->whereNotNull('campaign_people.contact_id')->where('arrived_at', '>=', now()->subDays(180))
            ->whereIn('campaign_people.id', HivTest::where('business_id', $business_id)->valid()->whereIn('result', ['react', 'unclear'])->whereNotNull('campaign_person_id')->select('campaign_person_id'))
            ->whereNotExists(fn ($q) => $q->from('hiv_tests as h')->whereColumn('h.contact_id', 'campaign_people.contact_id')->whereNull('h.voided_at')->whereRaw('h.tested_on >= DATE(campaign_people.arrived_at)'))
            ->orderBy('arrived_at')->get();
    }

    // ------------------------------------------------------------------ the bubble

    /** What waits. Never a name, and nothing about HIV. */
    public static function alerts($business_id, $u): array
    {
        $out = [];
        $add = function ($key, $n, $word, $url, $urgent = false, $more = []) use (&$out) {
            if ($n) {
                $out[] = ['key' => $key.$n, 'title' => trans_choice('campaign.'.$word, $n, ['n' => $n] + $more), 'url' => url($url), 'urgent' => $urgent];
            }
        };
        $keeper = self::mayHiv($u);
        if (self::mayEnter($u)) {
            $soon = CampaignPerson::forBusiness($business_id)->where('urgent', 1)->whereNull('contact_id')->whereNull('outcome')->whereNull('calls')->where('seen_on', '>=', today()->subDays(60)->toDateString())->count();
            $add('cam_soon', $soon, 'al_soon', 'campaigns/follow?show=soon', true);
            foreach (Campaign::forBusiness($business_id)->whereNull('closed_at')->where('ends_on', '<', today()->subDays(2)->toDateString())->where('ends_on', '>=', today()->subDays(90)->toDateString())->where('printed_to', '>', 0)->orderByDesc('id')->limit(3)->get() as $c) {
                $add('cam_type'.$c->id.'_', self::missing($c)['n'], 'al_type', 'campaigns/'.$c->id, false, ['name' => $c->name]);
            }
        }
        if ($keeper) {
            $add('cam_c', self::toConfirm($business_id)->count(), 'al_quiet', 'campaigns/follow?show=confirm');
        }

        return $out;
    }

    // ------------------------------------------------------------------ the report

    /** Where each age group begins => its words. */
    public static function groups(Campaign $c): array
    {
        $l = array_map('intval', explode(',', $c->ages));
        $out = [];
        foreach ($l as $i => $a) {
            $out[$a] = isset($l[$i + 1]) ? ($l[$i + 1] - 1 === $a ? (string) $a : $a.'–'.($l[$i + 1] - 1)) : $a.' +';
        }

        return $out;
    }

    /** The numbers of a campaign, without names. HIV only when $hiv. */
    public static function figures(Campaign $c, bool $hiv): array
    {
        $all = $c->people()->get();
        $people = $all;
        $groups = self::groups($c);
        $of = function ($m) use ($groups) {
            $g = null;
            foreach (array_keys($groups) as $a) {
                if ($m !== null && intdiv($m, 12) >= $a) {
                    $g = $a;
                }
            }

            return $g;
        };
        $grid = function ($set) use ($groups, $of) {
            $x = [];
            foreach (array_keys($groups) as $a) {
                $x[$a] = ['M' => 0, 'F' => 0];
            }
            foreach ($set as $p) {
                $g = $of($p->age_months);
                if ($g !== null && $p->sex) {
                    $x[$g][$p->sex]++;
                }
            }

            return $x;
        };
        $tests = [];
        $tested = $hiv && $c->has('hiv') ? self::hivOf($c)->get()->keyBy('campaign_person_id') : collect();
        foreach ($c->tests as $t) {
            if ($t['k'] === 'hiv') {
                if (! $hiv) {
                    continue;
                }
                $done = $people->filter(fn ($p) => $tested->has($p->id));
                $bad = $done->filter(fn ($p) => $tested[$p->id]->result !== 'neg');
            } else {
                $done = $people->filter(fn ($p) => isset($p->results[$t['k']]));
                $bad = $people->filter(fn ($p) => in_array($t['k'], (array) $p->flags, true));
            }
            $tests[] = ['t' => $t, 'done' => $done->count(), 'bad' => $bad->count(), 'grid' => $grid($done), 'gridBad' => $grid($bad)];
        }
        $need = $people->filter(fn ($p) => $p->flags || $p->refer || ($tested->has($p->id) && $tested[$p->id]->result !== 'neg'));
        $x = ['people' => $all->count(), 'grid' => $grid($people), 'tests' => $tests, 'need' => $need->count(), 'came' => $need->whereNotNull('contact_id')->count(), 'cameAll' => $people->whereNotNull('contact_id')->count(),
            'ends' => $need->whereNull('contact_id')->whereNotNull('outcome')->countBy('outcome')->all(), 'open' => $need->whereNull('contact_id')->whereNull('outcome')->count(),
            'days' => $people->groupBy(fn ($p) => $p->seen_on->toDateString())->sortKeys()->map->count()->all(), 'groups' => $groups, 'hiv' => null, 'questions' => [], ];
        foreach ((array) $c->questions as $q) {
            $v = $people->map(fn ($p) => $p->answers[$q['k']] ?? null)->filter();
            $x['questions'][] = ['q' => $q, 'n' => $v->count(), 'by' => $q['kind'] === 'text' ? $v->map(fn ($s) => mb_convert_case(trim($s), MB_CASE_TITLE))->countBy()->sortDesc()->take(10)->all() : $v->countBy()->sortDesc()->all()];
        }
        if ($hiv && $c->has('hiv')) {
            $bad = $tested->where('result', '!=', 'neg');
            $files = $people->whereIn('id', $bad->keys())->whereNotNull('contact_id');
            $later = HivTest::where('business_id', $c->business_id)->valid()->whereIn('contact_id', $files->pluck('contact_id'))->where('tested_on', '>=', $c->starts_on->toDateString())->whereIn('result', ['pos', 'neg'])->get()->groupBy('contact_id');
            $care = CareCase::where('business_id', $c->business_id)->valid()->where('program', 'hiv')->whereIn('contact_id', $files->pluck('contact_id'))->get()->keyBy('contact_id');
            $pos = $files->filter(fn ($p) => $care->has($p->contact_id) || optional($later->get($p->contact_id))->contains('result', 'pos'));
            $x['hiv'] = ['tested' => $tested->count(), 'react' => $bad->count(), 'full' => $tested->where('result', 'pos')->count(), 'told' => $tested->whereNotNull('told_on')->count(), 'counselled' => $tested->where('counselled', 1)->count(), 'came' => $files->count(),
                'confirmed' => $pos->count(), 'notconf' => $files->filter(fn ($p) => ! $pos->contains('id', $p->id) && optional($later->get($p->contact_id))->contains('result', 'neg'))->count(), 'treated' => $pos->filter(fn ($p) => $care->has($p->contact_id) && $care[$p->contact_id]->treatment_on)->count(), ];
        }

        return $x;
    }

    /** What was spent, for the report only: [what, amount]. */
    public static function saveEnd(Campaign $c, array $in): void
    {
        self::openOnly($c);
        $l = $err = [];
        foreach (array_slice((array) ($in['costs'] ?? []), 0, 30) as $i => $x) {
            $what = mb_substr(trim((string) ($x['what'] ?? '')), 0, 120);
            $raw = trim((string) ($x['amount'] ?? ''));
            if ($what === '' && $raw === '') {
                continue;
            }
            $n = str_replace([' ', "\u{00A0}"], '', $raw);
            $n = preg_match('/^\d{1,3}([.,]\d{3})+$/', $n) ? preg_replace('/[.,]/', '', $n) : str_replace(',', '.', $n);   // 25.000 and 25,000 are thousands here
            if ($what === '' || ! is_numeric($n) || $n < 0 || $n > 1000000000) {
                $err['costs'] = __('campaign.e_cost', ['n' => $i + 1]);

                continue;
            }
            $l[] = ['what' => $what, 'amount' => round((float) $n, 2)];
        }
        if ($err) {
            throw Stop::items($err);
        }
        $c->update(['costs' => $l ?: null, 'remarks' => R::text($in, 'remarks', 3000)]);
    }

    /** One line for each form, for Excel: no name, no phone. */
    public static function lines(Campaign $c, bool $hiv): array
    {
        $tests = array_values(array_filter($c->tests, fn ($t) => $t['k'] !== 'hiv'));
        $withHiv = $hiv && $c->has('hiv');
        $head = array_merge([__('campaign.form_no'), __('campaign.day'), __('campaign.sex'), __('campaign.age_years')], array_map(fn ($q) => self::questionName($q), (array) $c->questions), array_map(fn ($t) => self::testName($t), $tests), $withHiv ? [self::testName(['k' => 'hiv'])] : [], [__('campaign.to_be_seen'), __('campaign.came')]);
        $tested = $withHiv ? self::hivOf($c)->get()->keyBy('campaign_person_id') : collect();
        $safe = fn ($v) => is_string($v) && preg_match('/^[=+\-@\t]/', $v) ? "'".$v : $v;   // never read as a formula
        $out = [array_map($safe, $head)];
        foreach ($c->people()->orderBy('form_no')->cursor() as $p) {
            $h = $tested->get($p->id);
            $row = [$p->form_no, $p->seen_on->format('d/m/Y'), $p->sex, $p->age_months === null ? '' : ($p->age_months < 24 ? round($p->age_months / 12, 1) : intdiv($p->age_months, 12))];
            foreach ((array) $c->questions as $q) {
                $a = $p->answers[$q['k']] ?? '';
                $row[] = $q['kind'] === 'yes_no' && $a ? __('reg.yn_'.$a) : $a;
            }
            foreach ($tests as $t) {
                $row[] = self::words($t, $p->results[$t['k']] ?? null);
            }
            if ($withHiv) {
                $row[] = $h ? __('reg.r_'.$h->result) : '';
            }
            $row[] = $p->flags || $p->refer || ($h && $h->result !== 'neg') ? __('reg.yn_yes') : '';
            $row[] = $p->contact_id ? __('reg.yn_yes') : '';
            $out[] = array_map($safe, $row);
        }

        return $out;
    }
}
