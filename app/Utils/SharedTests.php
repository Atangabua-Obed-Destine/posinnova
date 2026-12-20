<?php

namespace App\Utils;

use App\ClinicOutsideTest;
use App\ImagingRequest;
use App\LabRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PosInnova: the laboratory tests and imaging exams every hospital shares (database/data/shared_tests.php).
 *
 *  - The list is the same for everyone. A hospital ticks what it does and sets its price: its own row in
 *    lab_tests / imaging_catalogue, linked by shared_id. It may change the name, normal range and turnaround,
 *    and add tests of its own that are not on the list (shared_id null).
 *  - At the consultation the doctor sees what the hospital does, and can find anything else on the list. He then
 *    says either "done elsewhere" (a slip: App\Utils\OutsideTests) or "we do it here, it is just not set up yet".
 *  - "Not set up yet": the test is offered from now on, but waits for its price (price_pending). Its requests go to
 *    the lab / imaging as usual, marked "price not set", and are billed when the hospital sets the price
 *    (setPrice). If the hospital does not do it after all (notDoneHere), the waiting requests become slips for
 *    another facility, unless the work was already started.
 *  - The person who manages the list sees "set the price" in the activity bubble (items()).
 */
class SharedTests
{
    public const KINDS = ['lab', 'imaging'];

    public const LAB_CATEGORIES = ['haematology', 'parasitology', 'serology', 'biochemistry', 'hormones', 'urine', 'bacteriology', 'pathology'];

    public const MODALITIES = ['xray', 'fluoroscopy', 'ultrasound', 'ct', 'mri', 'cardio', 'mammography'];

    /** The statistics' lab discipline of each category (health_indicator_mappings kind lab_discipline). */
    public const DISCIPLINE = ['haematology' => 'haematology', 'parasitology' => 'parasitology', 'serology' => 'serology',
        'biochemistry' => 'biochemistry', 'hormones' => 'biochemistry', 'urine' => 'other_lab', 'bacteriology' => 'bacteriology', 'pathology' => 'other_lab'];

    public const FEE_MAX = 100000000;

    public static function available(): bool
    {
        static $on = null;

        return $on ??= Schema::hasTable('shared_lab_tests') && Schema::hasColumn('lab_tests', 'price_pending');
    }

    public static function table(string $kind): string
    {
        return $kind === 'imaging' ? 'imaging_catalogue' : 'lab_tests';
    }

    public static function sharedTable(string $kind): string
    {
        return $kind === 'imaging' ? 'shared_imaging_exams' : 'shared_lab_tests';
    }

    /** Who manages the hospital's list of that kind. */
    public static function canManage(string $kind, $user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && $user->can($kind === 'imaging' ? 'imaging.manage_catalogue' : 'lab_test.manage_catalogue');
    }

    /** Who may ask for that kind at the consultation. */
    public static function canAsk(string $kind, $user = null): bool
    {
        $user = $user ?? auth()->user();

        return $user && $user->can($kind === 'imaging' ? 'imaging_request.create' : 'lab_request.create');
    }

    /** Is the imaging section of this hospital switched on (Clinic settings). */
    public static function imagingOn(int $bid): bool
    {
        return ClinicSettings::sectionOn($bid, 'imaging');
    }

    // ------------------------------------------------------------------ the shared list itself

    /** Loads database/data/shared_tests.php into the shared tables (by code; never deletes). */
    public static function sync(): array
    {
        $data = require base_path('database/data/shared_tests.php');
        $now = now();
        $n = ['lab' => 0, 'imaging' => 0];
        foreach ($data['lab'] as $i => $r) {
            [$code, $en, $fr, $cat, $unit, $range, $options, $tags, $kw] = $r;
            DB::table('shared_lab_tests')->updateOrInsert(['code' => $code], [
                'name_en' => $en, 'name_fr' => $fr, 'category' => $cat, 'unit' => $unit ?: null, 'normal_range' => $range ?: null,
                'result_options' => $options ?: null, 'tags' => $tags ?: null, 'kw' => $kw ?: null, 'sort' => $i, 'is_active' => 1,
                'updated_at' => $now, 'created_at' => $now,
            ]);
            $n['lab']++;
        }
        foreach ($data['imaging'] as $i => $r) {
            [$code, $en, $fr, $mod, $kw] = $r;
            DB::table('shared_imaging_exams')->updateOrInsert(['code' => $code], [
                'name_en' => $en, 'name_fr' => $fr, 'modality' => $mod, 'kw' => $kw ?: null, 'sort' => $i, 'is_active' => 1,
                'updated_at' => $now, 'created_at' => $now,
            ]);
            $n['imaging']++;
        }

        return $n;
    }

    /**
     * What a hospital's own test or scan can be found by when typed in a list: its name, code and group, and - when it
     * is linked to the shared list - the shared names in both languages and their search words (a French doctor's
     * "paludisme" finds the clinic's "Malaria RDT").
     */
    public static function findText($row, string $kind): string
    {
        static $shared = [];
        $t = $row->name.' '.$row->code.' '.($kind === 'imaging' ? $row->modality : $row->category);
        if (! empty($row->shared_id)) {
            if (! isset($shared[$kind])) {
                $shared[$kind] = Schema::hasTable(self::sharedTable($kind))
                    ? DB::table(self::sharedTable($kind))->get(['id', 'name_en', 'name_fr', 'kw'])->keyBy('id')->all() : [];
            }
            if ($s = $shared[$kind][$row->shared_id] ?? null) {
                $t .= ' '.$s->name_en.' '.$s->name_fr.' '.$s->kw;
            }
        }

        return self::norm($t);
    }

    /** For comparing names: lower case, no accents, letters and digits only. */
    public static function norm($s): string
    {
        $s = mb_strtolower(trim((string) $s));
        $s = strtr($s, ['à' => 'a', 'â' => 'a', 'ä' => 'a', 'é' => 'e', 'è' => 'e', 'ê' => 'e', 'ë' => 'e', 'î' => 'i', 'ï' => 'i',
            'ô' => 'o', 'ö' => 'o', 'ù' => 'u', 'û' => 'u', 'ü' => 'u', 'ç' => 'c', 'œ' => 'oe', 'æ' => 'ae']);

        return trim(preg_replace('/[^a-z0-9]+/', ' ', $s));
    }

    /**
     * Links a hospital's existing tests to the shared list when the name (English or French, with or without the
     * bracketed short name) or the code says which one it is, and only one. Returns how many were linked.
     */
    public static function linkExisting(?int $bid = null): int
    {
        $linked = 0;
        foreach (self::KINDS as $kind) {
            $by = [];
            foreach (DB::table(self::sharedTable($kind))->get() as $s) {
                $names = [$s->name_en, $s->name_fr, $s->code, preg_replace('/\s*\(.*\)\s*/', ' ', $s->name_en), preg_replace('/\s*\(.*\)\s*/', ' ', $s->name_fr)];
                if (preg_match_all('/\(([^)]+)\)/', $s->name_en.' '.$s->name_fr, $m)) {
                    $names = array_merge($names, $m[1]);
                }
                foreach (array_unique(array_filter(array_map([self::class, 'norm'], $names))) as $k) {
                    $by[$k][$s->id] = true;
                }
            }
            $rows = DB::table(self::table($kind))->whereNull('shared_id')->whereNull('deleted_at')
                ->when($bid, fn ($q) => $q->where('business_id', $bid))->get(['id', 'business_id', 'name', 'code']);
            $taken = DB::table(self::table($kind))->whereNotNull('shared_id')->whereNull('deleted_at')
                ->when($bid, fn ($q) => $q->where('business_id', $bid))->get(['business_id', 'shared_id'])
                ->mapWithKeys(fn ($r) => [$r->business_id.'|'.$r->shared_id => true])->all();
            foreach ($rows as $r) {
                $hits = [];
                foreach ([self::norm($r->name), self::norm($r->code)] as $k) {
                    if ($k !== '' && isset($by[$k])) {
                        $hits += $by[$k];
                    }
                }
                if (count($hits) !== 1) {
                    continue;
                }
                $sid = (int) array_key_first($hits);
                if (isset($taken[$r->business_id.'|'.$sid])) {
                    continue;   // the hospital already has a row for it: leave this one as its own
                }
                DB::table(self::table($kind))->where('id', $r->id)->update(['shared_id' => $sid]);
                $taken[$r->business_id.'|'.$sid] = true;
                $linked++;
            }
        }

        return $linked;
    }

    public static function sharedName($s, ?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'fr' ? $s->name_fr : $s->name_en;
    }

    public static function otherName($s, ?string $locale = null): string
    {
        return ($locale ?? app()->getLocale()) === 'fr' ? $s->name_en : $s->name_fr;
    }

    /** "Haematology", "Ultrasound"... in the reader's language. */
    public static function groupLabel(string $kind, ?string $group): string
    {
        if (! $group) {
            return __('shared_tests.cat_other');
        }
        $key = 'shared_tests.'.($kind === 'imaging' ? 'mod_' : 'cat_').$group;
        $t = __($key);

        return $t === $key ? ucfirst($group) : $t;
    }

    // ------------------------------------------------------------------ the hospital's rows

    /** The hospital's row for a shared entry, or null. */
    public static function rowFor(int $bid, string $kind, int $sid)
    {
        return DB::table(self::table($kind))->where('business_id', $bid)->where('shared_id', $sid)->whereNull('deleted_at')->orderBy('id')->first();
    }

    /**
     * The hospital's row for a shared entry; made (switched off, no price) when it has none yet, with the
     * statistics' tags of a lab test. Names in the language of the person who makes it; the hospital can rename.
     */
    public static function ensureRow(int $bid, string $kind, int $sid, ?int $user_id = null): int
    {
        if ($row = self::rowFor($bid, $kind, $sid)) {
            return (int) $row->id;
        }
        $s = DB::table(self::sharedTable($kind))->where('id', $sid)->first();
        if (! $s) {
            throw new \InvalidArgumentException('shared test '.$sid);
        }
        $now = now();
        $base = ['business_id' => $bid, 'shared_id' => $sid, 'name' => self::sharedName($s), 'code' => $s->code, 'fee' => 0,
            'is_active' => 0, 'price_pending' => 0, 'created_by' => $user_id, 'created_at' => $now, 'updated_at' => $now];
        if ($kind === 'lab') {
            $id = DB::table('lab_tests')->insertGetId($base + ['category' => self::groupLabel('lab', $s->category),
                'unit' => $s->unit, 'normal_range' => $s->normal_range, 'result_options' => $s->result_options]);
            self::addStatisticsTags($bid, $id, $s);
        } else {
            $id = DB::table('imaging_catalogue')->insertGetId($base + ['modality' => self::groupLabel('imaging', $s->modality)]);
        }

        return (int) $id;
    }

    /** The health statistics know a shared lab test at once: its tags and its discipline (when none set yet). */
    public static function addStatisticsTags(int $bid, int $row_id, $s): void
    {
        if (! Schema::hasTable('health_indicator_mappings')) {
            return;
        }
        $now = now();
        $rows = [];
        if (! DB::table('health_indicator_mappings')->where('business_id', $bid)->where('kind', 'lab_test')->where('ref_id', $row_id)->exists()) {
            foreach (array_filter(array_map('trim', explode(',', (string) $s->tags))) as $tag) {
                $rows[] = ['business_id' => $bid, 'kind' => 'lab_test', 'ref_id' => $row_id, 'tag' => $tag, 'created_at' => $now, 'updated_at' => $now];
            }
        }
        $d = self::DISCIPLINE[$s->category] ?? null;
        if ($d && ! DB::table('health_indicator_mappings')->where('business_id', $bid)->where('kind', 'lab_discipline')->where('ref_id', $row_id)->exists()) {
            $rows[] = ['business_id' => $bid, 'kind' => 'lab_discipline', 'ref_id' => $row_id, 'tag' => $d, 'created_at' => $now, 'updated_at' => $now];
        }
        if ($rows) {
            DB::table('health_indicator_mappings')->insert($rows);
        }
    }

    /**
     * The setup page: every shared entry with the hospital's row (or none), in list order, plus the hospital's
     * own tests that are not on the list.
     *
     * @return array{shared: \Illuminate\Support\Collection, own: \Illuminate\Support\Collection}
     */
    public static function board(int $bid, string $kind): array
    {
        $rows = DB::table(self::table($kind).' as r')->leftJoin('users as u', 'u.id', '=', 'r.asked_by')
            ->where('r.business_id', $bid)->whereNull('r.deleted_at')
            ->select('r.*', 'u.first_name as asked_first', 'u.last_name as asked_last')->orderBy('r.name')->get();
        $mine = $rows->whereNotNull('shared_id')->groupBy('shared_id')->map->first();
        $group = $kind === 'imaging' ? 'modality' : 'category';
        $order = array_flip($kind === 'imaging' ? self::MODALITIES : self::LAB_CATEGORIES);
        $shared = DB::table(self::sharedTable($kind))->where('is_active', 1)->orderBy('sort')->get()
            ->map(function ($s) use ($mine) {
                $s->row = $mine->get($s->id);

                return $s;
            })
            ->sortBy(fn ($s) => sprintf('%03d-%05d', $order[$s->$group] ?? 999, $s->sort))->values();

        return ['shared' => $shared, 'own' => $rows->whereNull('shared_id')->values()];
    }

    /**
     * What the hospital does not offer yet, for the doctor's search: shared entries without an offered row, and the
     * hospital's own tests that are switched off. Each word typed must be found (name in either language, code,
     * search words).
     *
     * @return list<array{key: string, name: string, other: string, group: string, note: ?string}>
     */
    public static function search(int $bid, string $kind, string $q, int $limit = 15): array
    {
        $words = array_slice(array_filter(explode(' ', self::norm($q)), fn ($w) => mb_strlen($w) >= 2 || ctype_digit($w)), 0, 6);
        if (! $words) {
            return [];
        }
        $offered = DB::table(self::table($kind))->where('business_id', $bid)->whereNull('deleted_at')->where('is_active', 1)
            ->whereNotNull('shared_id')->pluck('shared_id')->all();
        $out = [];
        $shared = DB::table(self::sharedTable($kind))->where('is_active', 1)->whereNotIn('id', $offered ?: [0])->orderBy('sort')->get();
        foreach ($shared as $s) {
            $hay = ' '.self::norm($s->name_en.' '.$s->name_fr.' '.$s->code.' '.$s->kw).' ';
            if (self::matches($hay, $words)) {
                $out[] = ['key' => 's'.$s->id, 'name' => self::sharedName($s), 'other' => self::otherName($s),
                    'group' => self::groupLabel($kind, $kind === 'imaging' ? $s->modality : $s->category), 'note' => null];
            }
        }
        $own = DB::table(self::table($kind))->where('business_id', $bid)->whereNull('deleted_at')->where('is_active', 0)->whereNull('shared_id')->get();
        foreach ($own as $r) {
            $hay = ' '.self::norm($r->name.' '.$r->code.' '.($kind === 'imaging' ? $r->modality : $r->category)).' ';
            if (self::matches($hay, $words)) {
                $out[] = ['key' => 'o'.$r->id, 'name' => $r->name, 'other' => '',
                    'group' => (string) ($kind === 'imaging' ? $r->modality : $r->category), 'note' => __('shared_tests.search_switched_off')];
            }
        }
        // names that start with what was typed first
        usort($out, fn ($a, $b) => (int) (! str_starts_with(self::norm($a['name']), $words[0])) <=> (int) (! str_starts_with(self::norm($b['name']), $words[0])));

        return array_slice($out, 0, $limit);
    }

    private static function matches(string $hay, array $words): bool
    {
        foreach ($words as $w) {
            if (! str_contains($hay, ' '.$w)) {
                return false;
            }
        }

        return true;
    }

    // ------------------------------------------------------------------ the doctor's picks at the consultation

    /**
     * Reads the tests and exams the doctor found in the whole list (lab_pick[] / imaging_pick[], "s12:out",
     * "o5:here") and turns them into the hospital's rows, added to what the form asks: lab_test_ids[] (and
     * lab_outside_ids[] for "done elsewhere"), the same for imaging. Rows are made switched off; "here" ones are
     * switched on by markAsked() inside the consultation's transaction.
     *
     * @return array{0: ?string, 1: array{lab: list<int>, imaging: list<int>}} [refusal, the rows asked "here"]
     */
    public static function resolvePicks(Request $r, int $bid, ?int $user_id = null): array
    {
        $here = ['lab' => [], 'imaging' => []];
        if (! self::available()) {
            return [null, $here];
        }
        $merge = [];
        foreach (self::KINDS as $kind) {
            $picks = array_values(array_unique(array_filter(array_map('strval', (array) $r->input($kind.'_pick', [])))));
            if (! $picks) {
                continue;
            }
            if ($kind === 'imaging' && ! self::imagingOn($bid)) {
                return [__('shared_tests.err_imaging_off'), $here];
            }
            if (count($picks) > 30) {
                return [__('shared_tests.err_too_many'), $here];
            }
            $ids = $outs = [];
            foreach ($picks as $p) {
                if (! preg_match('/^([so])(\d{1,9}):(out|here)$/', $p, $m)) {
                    return [__('shared_tests.err_pick'), $here];
                }
                [$all, $src, $num, $how] = $m;
                if ($how === 'here' && ! self::canAsk($kind)) {
                    return [__('shared_tests.err_cannot_ask'), $here];
                }
                if ($how === 'out' && ! (OutsideTests::available() && OutsideTests::canRequest())) {
                    return [__('shared_tests.err_cannot_out'), $here];
                }
                if ($src === 's') {
                    if (! DB::table(self::sharedTable($kind))->where('id', (int) $num)->where('is_active', 1)->exists()) {
                        return [__('shared_tests.err_pick'), $here];
                    }
                    $id = self::ensureRow($bid, $kind, (int) $num, $user_id);
                } else {
                    $id = (int) DB::table(self::table($kind))->where('business_id', $bid)->whereNull('deleted_at')->where('id', (int) $num)->value('id');
                    if (! $id) {
                        return [__('shared_tests.err_pick'), $here];
                    }
                }
                if (in_array($id, $ids, true)) {
                    return [__('shared_tests.err_twice'), $here];
                }
                $ids[] = $id;
                if ($how === 'out') {
                    $outs[] = $id;
                } else {
                    $here[$kind][] = $id;
                }
            }
            $f = $kind === 'imaging' ? 'imaging_catalogue_ids' : 'lab_test_ids';
            $o = $kind === 'imaging' ? 'imaging_outside_ids' : 'lab_outside_ids';
            $merge[$f] = array_values(array_unique(array_merge(array_map('intval', (array) $r->input($f, [])), $ids)));
            if ($outs) {
                $merge[$o] = array_values(array_unique(array_merge(array_map('intval', (array) $r->input($o, [])), $outs)));
            }
        }
        if ($merge) {
            $r->merge($merge);
        }

        return [null, $here];
    }

    /**
     * Picks sent back with the form (a save refused): what to show again.
     *
     * @return list<array{key: string, how: string, name: string, group: string}>
     */
    public static function describePicks(int $bid, string $kind, array $picks): array
    {
        $out = [];
        foreach (array_slice($picks, 0, 30) as $p) {
            if (! preg_match('/^([so])(\d{1,9}):(out|here)$/', (string) $p, $m)) {
                continue;
            }
            if ($m[1] === 's') {
                $s = DB::table(self::sharedTable($kind))->where('id', (int) $m[2])->first();
                if ($s) {
                    $out[] = ['key' => 's'.$s->id, 'how' => $m[3], 'name' => self::sharedName($s),
                        'group' => self::groupLabel($kind, $kind === 'imaging' ? $s->modality : $s->category)];
                }
            } else {
                $r = DB::table(self::table($kind))->where('business_id', $bid)->whereNull('deleted_at')->where('id', (int) $m[2])->first();
                if ($r) {
                    $out[] = ['key' => 'o'.$r->id, 'how' => $m[3], 'name' => $r->name, 'group' => (string) ($kind === 'imaging' ? $r->modality : $r->category)];
                }
            }
        }

        return $out;
    }

    /**
     * "We do it here, not set up yet": the rows are offered from now on, waiting for their price. A row the hospital
     * has meanwhile switched on with a price is left as it is.
     */
    public static function markAsked(int $bid, array $here, ?int $user_id): void
    {
        foreach (self::KINDS as $kind) {
            $ids = array_map('intval', $here[$kind] ?? []);
            if (! $ids) {
                continue;
            }
            DB::table(self::table($kind))->where('business_id', $bid)->whereIn('id', $ids)
                ->where(fn ($q) => $q->where('is_active', 0)->orWhere('price_pending', 1))
                ->update(['is_active' => 1, 'price_pending' => 1, 'asked_by' => $user_id, 'asked_at' => now(), 'updated_at' => now()]);
        }
    }

    /** Lab test ids of this hospital still waiting for their price. */
    public static function pendingIds(int $bid, string $kind): array
    {
        if (! self::available()) {
            return [];
        }

        return DB::table(self::table($kind))->where('business_id', $bid)->whereNull('deleted_at')->where('price_pending', 1)
            ->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    // ------------------------------------------------------------------ the hospital sets the price, or says no

    /** Why this price cannot be set, or null. $free: the hospital does it for nothing. */
    public static function priceRefusal($fee, bool $free): ?string
    {
        if ($free) {
            return null;
        }
        if ($fee === null || $fee === '' || ! is_numeric($fee)) {
            return __('shared_tests.err_price');
        }
        if ((float) $fee <= 0) {
            return __('shared_tests.err_price_zero');
        }
        if ((float) $fee > self::FEE_MAX) {
            return __('shared_tests.err_price_max');
        }

        return null;
    }

    /**
     * The hospital sets the price of a test it does (and switches it on). Requests that waited for it get their
     * price and are billed. Call inside a transaction. Returns how many requests were billed.
     */
    public static function setPrice(int $bid, string $kind, int $row_id, float $fee, ?int $user_id): int
    {
        $t = self::table($kind);
        DB::table($t)->where('business_id', $bid)->where('id', $row_id)
            ->update(['fee' => $fee, 'is_active' => 1, 'price_pending' => 0, 'updated_at' => now()]);

        return self::releaseWaiting($bid, $kind, $row_id, $user_id);
    }

    /** Requests waiting for this row's price: priced and billed now that it has one. */
    public static function releaseWaiting(int $bid, string $kind, int $row_id, ?int $user_id): int
    {
        $billed = 0;
        $util = new HospitalBillingUtil();
        if ($kind === 'lab') {
            $fee = (float) DB::table('lab_tests')->where('id', $row_id)->value('fee');
            $reqs = LabRequest::where('business_id', $bid)->where('price_pending', 1)
                ->whereHas('lines', fn ($q) => $q->where('lab_test_id', $row_id))->lockForUpdate()->get();
            $pending = self::pendingIds($bid, 'lab');
            foreach ($reqs as $lr) {
                DB::table('lab_request_lines')->where('lab_request_id', $lr->id)->where('lab_test_id', $row_id)->update(['fee' => $fee, 'updated_at' => now()]);
                $lr->load('lines');
                if ($lr->lines->whereIn('lab_test_id', $pending)->isNotEmpty()) {
                    continue;   // another of its tests still has no price
                }
                $lr->price_pending = 0;
                $lr->save();
                $util->chargeLabRequest($lr, $user_id);
                $billed++;
            }
        } else {
            $fee = (float) DB::table('imaging_catalogue')->where('id', $row_id)->value('fee');
            $reqs = ImagingRequest::where('business_id', $bid)->where('price_pending', 1)->where('imaging_catalogue_id', $row_id)->lockForUpdate()->get();
            foreach ($reqs as $ir) {
                $ir->fee = $fee;
                $ir->price_pending = 0;
                $ir->save();
                $util->chargeImagingRequest($ir, $user_id);
                $billed++;
            }
        }

        return $billed;
    }

    /** Requests waiting for this row's price, with the patient: what the "to price" box lists. */
    public static function waiting(int $bid, string $kind, int $row_id)
    {
        if ($kind === 'lab') {
            return DB::table('lab_requests as r')->join('lab_request_lines as l', 'l.lab_request_id', '=', 'r.id')
                ->join('contacts as c', 'c.id', '=', 'r.contact_id')
                ->where('r.business_id', $bid)->whereNull('r.deleted_at')->where('r.price_pending', 1)->where('l.lab_test_id', $row_id)
                ->orderBy('r.requested_at')->get(['r.id', 'r.ref_no', 'r.status', 'r.requested_at', 'c.name as patient', 'l.result_value', 'l.resulted_at']);
        }

        return DB::table('imaging_requests as r')->join('contacts as c', 'c.id', '=', 'r.contact_id')
            ->where('r.business_id', $bid)->whereNull('r.deleted_at')->where('r.price_pending', 1)->where('r.imaging_catalogue_id', $row_id)
            ->orderBy('r.requested_at')->get(['r.id', 'r.ref_no', 'r.status', 'r.requested_at', 'c.name as patient']);
    }

    /** Why the hospital cannot say "we don't do it" now, or null: the lab already worked on a waiting request. */
    public static function notDoneRefusal(int $bid, string $kind, int $row_id): ?string
    {
        foreach (self::waiting($bid, $kind, $row_id) as $w) {
            if ($w->status !== 'pending' || ($kind === 'lab' && ($w->result_value !== null || $w->resulted_at !== null))) {
                return __('shared_tests.err_already_started', ['ref' => $w->ref_no, 'patient' => $w->patient]);
            }
        }

        return null;
    }

    /**
     * The hospital does not do this test after all: switched off, and each request waiting for it becomes a slip for
     * another facility (the patient is sent there; nothing billed). Call inside a transaction, after
     * notDoneRefusal(). Returns the slips made [id => slip_no].
     */
    public static function notDoneHere(int $bid, string $kind, int $row_id, ?int $user_id): array
    {
        $row = DB::table(self::table($kind))->where('business_id', $bid)->where('id', $row_id)->first();
        DB::table(self::table($kind))->where('business_id', $bid)->where('id', $row_id)
            ->update(['is_active' => 0, 'price_pending' => 0, 'updated_at' => now()]);
        $slips = [];
        $make = function ($req, string $name) use ($bid, $kind, $row_id, &$slips) {
            if (! OutsideTests::available()) {
                return;
            }
            $util = new Util();
            $count = $util->setAndGetReferenceCount('outside_slip', $bid);
            $slip = $util->generateReferenceNumber('outside_slip', $count, $bid, 'OUT-');
            $t = ClinicOutsideTest::create([
                'business_id' => $bid, 'contact_id' => $req->contact_id, 'visit_id' => $req->visit_id, 'consultation_id' => $req->consultation_id,
                'from_request' => $req->ref_no, 'slip_no' => $slip, 'kind' => $kind,
                'lab_test_id' => $kind === 'lab' ? $row_id : null, 'imaging_catalogue_id' => $kind === 'imaging' ? $row_id : null,
                'name' => mb_substr($name, 0, OutsideTests::NAME_MAX), 'clinical_notes' => $req->clinical_notes ? mb_substr($req->clinical_notes, 0, OutsideTests::NOTE_MAX) : null,
                'requested_by' => $req->requested_by, 'requested_at' => $req->requested_at ?? now(), 'fee' => 0, 'status' => 'awaited',
            ]);
            $slips[$t->id] = $slip;
        };
        if ($kind === 'lab') {
            $reqs = LabRequest::where('business_id', $bid)->where('price_pending', 1)
                ->whereHas('lines', fn ($q) => $q->where('lab_test_id', $row_id))->lockForUpdate()->get();
            $pending = self::pendingIds($bid, 'lab');
            foreach ($reqs as $lr) {
                $line = $lr->lines()->where('lab_test_id', $row_id)->first();
                $make($lr, $line->test_name ?? $row->name);
                $lr->lines()->where('lab_test_id', $row_id)->delete();
                $lr->load('lines');
                if ($lr->lines->isEmpty()) {
                    $lr->delete();
                } elseif ($lr->lines->whereIn('lab_test_id', $pending)->isEmpty()) {
                    $lr->price_pending = 0;
                    $lr->save();
                    (new HospitalBillingUtil())->chargeLabRequest($lr, $user_id);
                }
            }
        } else {
            $reqs = ImagingRequest::where('business_id', $bid)->where('price_pending', 1)->where('imaging_catalogue_id', $row_id)->lockForUpdate()->get();
            foreach ($reqs as $ir) {
                $make($ir, $ir->study_name ?: $row->name);
                $ir->delete();
            }
        }

        return $slips;
    }

    // ------------------------------------------------------------------ the activity bubble

    /** What this user may be shown, or null. */
    public static function activitySources($user, $business_id): ?array
    {
        if (! $user || ! self::available()) {
            return null;
        }
        $mods = session('business.enabled_modules');
        if (is_array($mods) && ! in_array('hospital', $mods)) {
            return null;
        }
        $src = ['lab' => self::canManage('lab', $user), 'imaging' => self::canManage('imaging', $user) && self::imagingOn((int) $business_id),
            'asked' => self::canAsk('lab', $user) || self::canAsk('imaging', $user),
            'prices' => PatientPrice::canReview($user)];   // prices changed for a patient, for the manager

        return in_array(true, $src, true) ? $src : null;
    }

    public static function activityItems($user, $business_id, array $src): array
    {
        $items = [];
        foreach (['lab', 'imaging'] as $kind) {
            if (empty($src[$kind])) {
                continue;
            }
            $rows = DB::table(self::table($kind).' as r')->leftJoin('users as u', 'u.id', '=', 'r.asked_by')
                ->where('r.business_id', $business_id)->whereNull('r.deleted_at')->where('r.price_pending', 1)
                ->orderBy('r.asked_at')->limit(10)->get(['r.id', 'r.name', 'r.asked_at', 'u.first_name', 'u.last_name']);
            foreach ($rows as $r) {
                $n = self::waiting((int) $business_id, $kind, (int) $r->id)->count();
                $items[] = [
                    'key' => 'stp'.$kind.$r->id, 'kind' => 'resume', 'group' => 'now', 'icon' => $kind === 'lab' ? 'fa-flask' : 'fa-x-ray', 'color' => '#b45309',
                    'title' => __('shared_tests.act_price_t', ['name' => $r->name]),
                    'sub' => __('shared_tests.act_price_s', ['who' => trim($r->first_name.' '.$r->last_name) ?: '—', 'n' => $n]),
                    'action' => 'link', 'label' => __('shared_tests.act_price_btn'), 'url' => url('clinic/tests-offered?kind='.$kind.'#stp_pending'),
                    'peek' => __('shared_tests.act_price_peek'),
                ];
            }
        }
        if (! empty($src['prices'])) {
            $items = array_merge($items, PatientPrice::activityItems($user, (int) $business_id));
        }
        // the doctor who asked: the hospital does not do it after all, the patient needs the slip (two days)
        if (! empty($src['asked']) && OutsideTests::available() && Schema::hasColumn('clinic_outside_tests', 'from_request')) {
            $rows = DB::table('clinic_outside_tests as t')->join('contacts as c', 'c.id', '=', 't.contact_id')
                ->where('t.business_id', $business_id)->where('t.requested_by', $user->id)->whereNotNull('t.from_request')
                ->where('t.status', 'awaited')->where('t.created_at', '>=', now()->subDays(2))
                ->orderByDesc('t.created_at')->limit(10)->get(['t.id', 't.name', 't.from_request', 'c.name as patient']);
            foreach ($rows as $t) {
                $items[] = [
                    'key' => 'stpout'.$t->id, 'kind' => 'resume', 'group' => 'unfinished', 'icon' => 'fa-share-square', 'color' => '#92400e',
                    'title' => __('shared_tests.act_out_t', ['name' => $t->name, 'patient' => $t->patient]),
                    'sub' => __('shared_tests.act_out_s', ['ref' => $t->from_request]),
                    'action' => 'link', 'label' => __('shared_tests.act_out_btn'), 'url' => url('clinic/outside-tests/'.$t->id),
                    'peek' => __('shared_tests.act_out_peek'),
                ];
            }
        }

        return $items;
    }
}
