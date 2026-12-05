<?php

namespace App\Http\Controllers;

use App\EdutrustPay\Indicators\Catalogue;
use App\EdutrustPay\Indicators\Fetcher;
use App\EdutrustPay\Indicators\Month;
use App\EdutrustPay\Indicators\Workflow;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Health indicators: the figures the diocesan health coordinator asks for each month.
 * PosInnova counts what it can from the hospital's own records; the rest is typed in;
 * the hospital checks the month and confirms it; confirmed months go with the monthly
 * report to the diocesan console (EdutrustPay). Admins, or staff given the permission.
 */
class HealthIndicatorController extends Controller
{
    /** Managers, and staff whose role was given a section to fill (they see only their sections). */
    public static function allowed(): bool
    {
        return self::access() !== null;
    }

    /** "manage", "fill" or null (Workflow::access). */
    public static function access(): ?string
    {
        static $memo = [];
        $u = auth()->user();
        $bid = (int) request()->session()->get('user.business_id');
        $k = ($u->id ?? 0).'|'.$bid;

        return array_key_exists($k, $memo) ? $memo[$k] : ($memo[$k] = Workflow::access($u, $bid));
    }

    private static function manages(): bool
    {
        return self::access() === Workflow::MANAGE;
    }

    /** In the menu only for a hospital that reports to a diocesan console, or already has a list (the page itself stays reachable). */
    public static function inMenu(): bool
    {
        if (! self::allowed()) {
            return false;
        }
        $bid = (int) request()->session()->get('user.business_id');

        return \App\EdutrustPay\Settings::resolve($bid) !== null
            || DB::table('health_indicator_catalogues')->where('business_id', $bid)->exists();
    }

    /** May change the list or the matching (not only fill the month). */
    private static function canSetUp(): bool
    {
        $u = auth()->user();

        return $u->can('superadmin') || $u->can('edutrustpay.manage') || $u->hasRole('Admin#'.request()->session()->get('user.business_id'));
    }

    private function bid(): int
    {
        abort_unless(self::allowed(), 403, __('messages.unauthorized_action'));

        return (int) request()->session()->get('user.business_id');
    }

    /** The month asked for, or last month; never a future month. */
    private static function period(?string $p): string
    {
        $last = now()->subMonthNoOverflow()->format('Y-m');
        if (! $p || ! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $p)) {
            return $last;
        }

        return $p > now()->format('Y-m') ? now()->format('Y-m') : $p;
    }

    public static function months(): array
    {
        $out = [];
        for ($i = 0; $i < 13; $i++) {
            $m = now()->startOfMonth()->subMonthsNoOverflow($i);
            $out[$m->format('Y-m')] = $m->locale(app()->getLocale())->isoFormat('MMMM YYYY');
        }

        return $out;
    }

    public function index(Request $request)
    {
        $bid = $this->bid();
        $cat = Catalogue::forBusiness($bid);
        $period = self::period($request->query('period'));
        $data = ['cat' => $cat, 'period' => $period, 'months' => self::months(), 'canSetUp' => self::canSetUp(), 'fr' => app()->getLocale() === 'fr'];
        if (! $cat) {
            return view('health_indicators.index', $data + ['dataset' => null]);
        }
        // a service sees only the reports and sections given to its role
        $mine = self::manages() ? null : Workflow::mySections(auth()->user(), $bid);
        if ($mine !== null) {
            $cat['datasets'] = array_values(array_filter($cat['datasets'], fn ($d) => isset($mine[$d['code']])));
            abort_unless($cat['datasets'], 403, __('messages.unauthorized_action'));
            $data['cat'] = $cat;
        }
        $code = (string) $request->query('dataset', $cat['datasets'][0]['code']);
        $dataset = collect($cat['datasets'])->firstWhere('code', $code) ?? $cat['datasets'][0];
        if ($mine !== null) {
            $dataset = Workflow::onlySections($dataset, $mine[$dataset['code']]);
        }
        $month = Month::build($bid, $period, $dataset);
        $sum = Workflow::summary($bid, $period)[$dataset['code']]['sections'] ?? [];
        $roleNames = DB::table('roles')->where('business_id', $bid)->pluck('name', 'id')->map(fn ($n) => preg_replace('/#\d+$/', '', $n));
        $userNames = DB::table('users')->where('business_id', $bid)->pluck(DB::raw("TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')))"), 'id');
        $confirmedBy = $month['confirmation'] && $month['confirmation']->confirmed_by
            ? DB::table('users')->where('id', $month['confirmation']->confirmed_by)->value(DB::raw("TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')))"))
            : null;
        $staleList = $month['confirmation'] && $month['confirmation']->catalogue_version !== $cat['catalogue_version'];
        // PosInnova (safety step 2): confirmed although something looked unusual: the warnings and the reason given
        $checkedDespite = null;
        if ($month['confirmation']) {
            $u = \App\Utils\Unusual::last($bid, 'health_indicators', $period.' '.$dataset['code']);
            if ($u && $u->created_at >= \Carbon\Carbon::parse($month['confirmation']->confirmed_at)->subMinute()) {
                $checkedDespite = ['warnings' => json_decode($u->warnings, true) ?: [], 'reason' => $u->reason];
            }
        }

        return view('health_indicators.index', $data + [
            'manages' => $mine === null,
            'sectionInfo' => $sum,
            'roleNames' => $roleNames,
            'userNames' => $userNames,
            'days' => ['services' => Workflow::dateOf($period, 'services'), 'confirm' => Workflow::dateOf($period, 'confirm'), 'due' => Workflow::dateOf($period, 'due')],
            'dataset' => $dataset,
            'month' => $month,
            'confirmedBy' => $confirmedBy,
            'checkedDespite' => $checkedDespite,
            'staleList' => $staleList,
            'statuses' => DB::table('health_indicator_confirmations')->where('business_id', $bid)->where('period', $period)->pluck('status', 'dataset'),
        ]);
    }

    public function save(Request $request)
    {
        $bid = $this->bid();
        $period = self::period($request->input('period'));
        $dataset = Catalogue::dataset($bid, (string) $request->input('dataset'));
        abort_unless($dataset, 404);
        if (! self::manages()) {
            // a service saves only the lines of its own sections, and never confirms
            $mine = Workflow::mySections(auth()->user(), $bid)[$dataset['code']] ?? [];
            abort_unless($mine, 403, __('messages.unauthorized_action'));
            $dataset = Workflow::onlySections($dataset, $mine);
            if ($request->input('then') === 'confirm') {
                $request->merge(['then' => '']);
            }
        }
        $before = DB::table('health_indicator_entries')->where(['business_id' => $bid, 'period' => $period, 'dataset' => $dataset['code']])
            ->get()->mapWithKeys(fn ($e) => [$e->indicator => [$e->value, $e->by_json, $e->reason]])->all();
        $bad = Month::saveEntries($bid, $period, $dataset, (array) $request->input('e', []), (int) auth()->id());
        $after = DB::table('health_indicator_entries')->where(['business_id' => $bid, 'period' => $period, 'dataset' => $dataset['code']])
            ->get()->mapWithKeys(fn ($e) => [$e->indicator => [$e->value, $e->by_json, $e->reason]])->all();
        // a section whose lines changed is open again (its service says "done" once more)
        $changed = [];
        foreach ($dataset['indicators'] as $i) {
            if (($before[$i['code']] ?? null) != ($after[$i['code']] ?? null)) {
                $changed[Workflow::sectionOf($i)] = true;
            }
        }
        Workflow::reopen($bid, $period, $dataset['code'], array_keys($changed));
        $back = redirect()->action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']]);
        if ($bad) {
            return $back->with('status', ['success' => 0, 'msg' => __('hindicators.bad_numbers', ['codes' => implode(', ', $bad)])]);
        }
        if ($request->input('then') === 'confirm') {
            return $this->doConfirm($request, $bid, $period, $dataset);
        }
        // "this section is done" / "open it again": saved first, so nothing typed is lost
        if (preg_match('/^(done|undo):([a-f0-9]{32})$/', (string) $request->input('then'), $m)) {
            $section = collect($dataset['indicators'])->map(fn ($i) => Workflow::sectionOf($i))->unique()->first(fn ($x) => md5($x) === $m[2]);
            if ($section !== null) {
                $m[1] === 'done' ? Workflow::markDone($bid, $period, $dataset['code'], $section, (int) auth()->id()) : Workflow::reopen($bid, $period, $dataset['code'], [$section]);

                return redirect()->to(action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']]).'#hi_s_'.$m[2])
                    ->with('status', ['success' => 1, 'msg' => __($m[1] === 'done' ? 'hindicators.section_marked_done' : 'hindicators.section_reopened')]);
            }
        }

        return $back->with('status', ['success' => 1, 'msg' => __('hindicators.saved')]);
    }

    private function doConfirm(Request $request, int $bid, string $period, array $dataset)
    {
        abort_unless(self::manages(), 403, __('messages.unauthorized_action'));
        Workflow::forget($bid, $period);
        $cat = Catalogue::forBusiness($bid);
        if ($period >= now()->format('Y-m')) {
            return redirect()->action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']])
                ->with('status', ['success' => 0, 'msg' => __('hindicators.month_not_over')]);
        }
        // PosInnova (safety step 2): what looks unusual is shown first, and confirmed only once checked
        $built = Month::build($bid, $period, $dataset);
        $warnings = \App\EdutrustPay\Indicators\Checks::forConfirm($bid, $period, $dataset, $built);
        if (! \App\Utils\Unusual::cleared($request, $warnings)) {
            return \App\Utils\Unusual::ask($warnings, '#hi_form', ['then' => 'confirm'], __('hindicators.w_title'), __('hindicators.w_intro'),
                action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']]));
        }
        $m = Month::confirm($bid, $period, $dataset, $cat['catalogue_version'], (int) auth()->id(), $built);
        \App\Utils\Unusual::record($bid, 'health_indicators', $period.' '.$dataset['code'], $warnings, $request->input('unusual_reason'));

        return redirect()->action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']])
            ->with('status', ['success' => 1, 'msg' => $m['complete'] ? __('hindicators.confirmed') : __('hindicators.confirmed_partial', ['n' => $m['missing']])]);
    }

    // ------------------------------------------------------------------ the month-end workflow

    /** Close the month: every report and section, who fills it, what is left, what is done; the dates. */
    public function month(Request $request)
    {
        $bid = $this->bid();
        abort_unless(self::manages(), 403, __('messages.unauthorized_action'));
        $period = self::period($request->query('period'));
        $cat = Catalogue::forBusiness($bid);
        if (! $cat) {
            return redirect()->action([self::class, 'index']);
        }

        return view('health_indicators.month', [
            'period' => $period, 'months' => self::months(), 'fr' => app()->getLocale() === 'fr',
            'sum' => Workflow::summary($bid, $period),
            'roleNames' => DB::table('roles')->where('business_id', $bid)->pluck('name', 'id')->map(fn ($n) => preg_replace('/#\d+$/', '', $n)),
            'userNames' => DB::table('users')->where('business_id', $bid)->pluck(DB::raw("TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')))"), 'id'),
            'days' => ['services' => Workflow::dateOf($period, 'services'), 'confirm' => Workflow::dateOf($period, 'confirm'), 'due' => Workflow::dateOf($period, 'due')],
            'canSetUp' => self::canSetUp(),
        ]);
    }

    /** Who fills what: each section of each report given to one or more roles (guessed from names at first). */
    public function assign()
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $cat = Catalogue::forBusiness($bid);
        if (! $cat) {
            return redirect()->action([self::class, 'index']);
        }
        $roles = DB::table('roles')->where('business_id', $bid)->orderBy('name')->get(['id', 'name'])
            ->map(fn ($r) => (object) ['id' => (int) $r->id, 'name' => preg_replace('/#\d+$/', '', $r->name)]);
        $saved = Workflow::assignments($bid);
        $sections = [];
        foreach ($cat['datasets'] as $d) {
            foreach ($d['indicators'] as $i) {
                $s = Workflow::sectionOf($i);
                $sections[$d['code']][$s] ??= ['section_en' => $i['section_en'] ?? '', 'section_fr' => $i['section_fr'] ?? '', 'lines' => 0, 'typed' => 0];
                $sections[$d['code']][$s]['lines']++;
                $sections[$d['code']][$s]['typed'] += ($i['rule']['kind'] ?? 'none') === 'none' ? 1 : 0;
            }
        }
        $guess = [];
        if (! $saved) {
            foreach ($sections as $code => $secs) {
                foreach ($secs as $s => $x) {
                    $guess[$code][$s] = self::guessRoles($s.' '.$code, $roles);
                }
            }
        }

        return view('health_indicators.assign', ['cat' => $cat, 'sections' => $sections, 'roles' => $roles, 'saved' => $saved, 'guess' => $guess, 'fr' => app()->getLocale() === 'fr']);
    }

    /** Roles whose names fit the kind of section (maternity -> midwives, laboratory -> the lab, medicines -> pharmacy...). */
    private static function guessRoles(string $section, $roles): array
    {
        $want = preg_match('/antenatal|deliver|obstetric|newborn|matern|stillbirth|III\./iu', $section) ? '/midwi|sage|matern|obst|gyn/u'
            : (preg_match('/laborator|VI\.1/iu', $section) ? '/lab/u'
            : (preg_match('/MEDS|tracer|antimalarial supplies|VII\./iu', $section) ? '/pharm|dispens|store|magasin/u'
            : (preg_match('/money|receipts|expenses|VIII\./iu', $section) ? '/account|compta|cash|financ|caiss/u'
            : (preg_match('/staff|IX\./iu', $section) ? '/admin|hr|human|personnel|manager/u'
            : (preg_match('/services working|II\.3/iu', $section) ? '/admin|manager|director|direct/u'
            : '/doctor|médecin|medecin|record|statist|data|nurse|infirm/u')))));

        return $roles->filter(fn ($r) => preg_match($want, mb_strtolower($r->name)))->pluck('id')->values()->all();
    }

    public function saveAssign(Request $request)
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $cat = Catalogue::forBusiness($bid);
        abort_unless($cat, 404);
        $roleIds = DB::table('roles')->where('business_id', $bid)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $known = [];
        foreach ($cat['datasets'] as $d) {
            foreach ($d['indicators'] as $i) {
                $known[$d['code']][Workflow::sectionOf($i)] = true;
            }
        }
        $rows = [];
        foreach ((array) $request->input('a', []) as $code => $secs) {
            foreach ((array) $secs as $key => $ids) {
                // sections travel as md5 keys (titles have dots and spaces); map them back
                $section = collect(array_keys($known[$code] ?? []))->first(fn ($s) => md5($s) === $key);
                if ($section === null) {
                    continue;
                }
                foreach ((array) $ids as $rid) {
                    if (in_array((int) $rid, $roleIds, true)) {
                        $rows[$code.'|'.$section.'|'.$rid] = ['business_id' => $bid, 'dataset' => $code, 'section' => $section, 'role_id' => (int) $rid, 'created_at' => now(), 'updated_at' => now()];
                    }
                }
            }
        }
        DB::transaction(function () use ($bid, $rows) {
            DB::table('health_indicator_assignments')->where('business_id', $bid)->delete();
            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('health_indicator_assignments')->insert($chunk);
            }
        });
        Workflow::forget($bid, now()->subMonthNoOverflow()->format('Y-m'));

        return redirect()->action([self::class, 'assign'])->with('status', ['success' => 1, 'msg' => __('hindicators.assign_saved')]);
    }

    // ------------------------------------------------------------------ the list and the matching

    public function matching()
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $uses = Catalogue::tagUses($bid);
        $tests = DB::table('lab_tests')->where('business_id', $bid)->where('is_active', 1)->whereNull('deleted_at')->orderBy('category')->orderBy('name')->get(['id', 'name', 'code', 'category']);
        $roles = DB::table('roles')->where('business_id', $bid)->orderBy('name')->get(['id', 'name']);
        $procedures = \Schema::hasTable('procedures') ? DB::table('procedures')->where('business_id', $bid)->whereNull('deleted_at')->orderBy('name')->get(['id', 'name', 'category']) : collect();
        $rows = DB::table('health_indicator_mappings')->where('business_id', $bid)->get();
        $map = $rows->groupBy('kind')->map(fn ($g) => $g->groupBy('ref_id')->map(fn ($x) => $x->pluck('tag')->all()));
        $byTag = $rows->groupBy('kind')->map(fn ($g) => $g->groupBy('tag')->map(fn ($x) => $x->pluck('ref_id')->map(fn ($v) => (int) $v)->all()));

        // medicines and services, per tag: what is matched, else first guesses from the names
        $productTags = [];
        foreach ($uses['product'] as $tag => $lines) {
            $ids = $byTag['product'][$tag] ?? [];
            $guessed = false;
            if (! $ids && ! isset($map['product'])) {
                $ids = self::guessProducts($bid, $tag);
                $guessed = (bool) $ids;
            }
            $productTags[$tag] = ['lines' => $lines, 'guessed' => $guessed,
                'items' => $ids ? DB::table('products')->where('business_id', $bid)->whereIn('id', $ids)->orderBy('name')->get(['id', 'name']) : collect()];
        }
        // money headings, per heading
        $accounts = collect();
        $accountTags = [];
        if ($uses['account'] && \Schema::hasTable('chart_of_accounts')) {
            $accounts = DB::table('chart_of_accounts')->where('business_id', $bid)->whereNull('deleted_at')->where('is_active', 1)
                ->whereIn('class_number', [6, 7])->orderBy('account_code')->get(['id', 'account_code', 'account_name', 'account_name_fr', 'class_number']);
            foreach ($uses['account'] as $tag => $lines) {
                $ids = $byTag['account'][$tag] ?? [];
                $guessed = false;
                if (! $ids && ! isset($map['account'])) {
                    $ids = self::guessAccounts($accounts, $tag);
                    $guessed = (bool) $ids;
                }
                $accountTags[$tag] = ['lines' => $lines, 'ids' => $ids, 'guessed' => $guessed];
            }
        }

        return view('health_indicators.matching', [
            'uses' => $uses,
            'testTags' => array_values(array_unique(array_merge(array_keys($uses['lab_test']), $uses['lab_test'] ? [] : ['malaria', 'hiv']))),
            'disciplineTags' => array_keys($uses['lab_discipline']),
            'staffTags' => array_values(array_unique(array_merge($uses['staff_role'] ? array_keys($uses['staff_role']) : ['doctor', 'nurse', 'midwife', 'lab', 'pharmacy'], ['other']))),
            'tests' => $tests,
            'roles' => $roles,
            'procedures' => $procedures,
            'productTags' => $productTags,
            'accounts' => $accounts,
            'accountTags' => $accountTags,
            'map' => $map,
            'suggest' => self::suggest($tests, $roles, array_keys($uses['lab_test']), array_keys($uses['lab_discipline']), $uses['staff_role'] ? array_keys($uses['staff_role']) : []),
        ]);
    }

    /** Products search for the matching page (select2). */
    public function matchingProducts(Request $request)
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $q = trim((string) $request->query('q', ''));
        $rows = DB::table('products')->where('business_id', $bid)->where('is_inactive', 0)
            ->when($q !== '', fn ($x) => $x->where(fn ($w) => $w->where('name', 'like', '%'.$q.'%')->orWhere('sku', 'like', '%'.$q.'%')))
            ->orderBy('name')->limit(30)->get(['id', 'name', 'sku']);

        return response()->json(['results' => $rows->map(fn ($p) => ['id' => $p->id, 'text' => $p->name.($p->sku ? ' ('.$p->sku.')' : '')])->values()]);
    }

    /** Keywords for the product tags the starter lists use; tracer medicines are guessed from the words of their tag. */
    const PRODUCT_WORDS = [
        'act' => ['artem', 'asaq', 'coartem', 'lumef', 'amodiaq', 'piperaq'],
        'asaq' => ['asaq', 'amodiaq'],
        'al' => ['lumef', 'coartem'],
        'dhap' => ['dihydroart', 'piperaq', 'cotecxin'],
        'antimalarial_injectable' => ['artesunate inj', 'artesun', 'quinine inj', 'artemether inj'],
        'minor_surgery' => ['sutur', 'pansement', 'dressing', 'incision', 'circonc', 'circumc'],
        'sp_iptp' => ['sulfadox', 'fansidar', 'maloxine'],
        'llin' => ['moustiquaire', 'mosquito net', 'milda', 'llin', 'bed net'],
    ];

    private static function guessProducts(int $bid, string $tag): array
    {
        $q = DB::table('products')->where('business_id', $bid)->where('is_inactive', 0);
        if (isset(self::PRODUCT_WORDS[$tag])) {
            $q->where(function ($w) use ($tag) {
                foreach (self::PRODUCT_WORDS[$tag] as $word) {
                    $w->orWhere('name', 'like', '%'.$word.'%');
                }
            });
        } elseif (str_starts_with($tag, 'tracer.')) {
            // the first real word (6 letters is enough for amoxicillin / amoxicilline) and the first number
            $words = preg_split('/[_.]+/', substr($tag, 7));
            $name = collect($words)->first(fn ($w) => preg_match('/^[a-z]{4,}$/', $w) && ! in_array($w, ['tablet', 'injectable', 'syrup', 'capsule', 'blisters', 'ampoules', 'tests', 'free'], true));
            $num = collect($words)->first(fn ($w) => preg_match('/^\d+$/', $w));
            if (! $name) {
                return [];
            }
            $q->where('name', 'like', '%'.substr($name, 0, 6).'%');
            if ($num) {
                $q->where('name', 'like', '%'.$num.'%');
            }
        } else {
            return [];
        }

        return $q->limit(8)->pluck('id')->map(fn ($v) => (int) $v)->all();
    }

    const ACCOUNT_WORDS = [
        'rec.consultation_ticket' => ['consult'], 'rec.hospitalisation' => ['hospitali', 'admission', 'bed'], 'rec.delivery' => ['accouch', 'deliver', 'matern'],
        'rec.laboratory' => ['labo'], 'rec.ultrasound' => ['echo', 'échogr', 'ultrasound'], 'rec.xray' => ['radio', 'x-ray', 'xray'], 'rec.dental' => ['dent', 'stomato'],
        'rec.ophthalmology' => ['ophtal', 'eye'], 'rec.surgery' => ['chirurg', 'surg', 'theatre'], 'rec.morgue' => ['morgue', 'mortuar'], 'rec.pharmacy' => ['pharm', 'médicament', 'medicine', 'drug'],
        'exp.salaries_facility' => ['salai', 'salar', 'wage'], 'exp.medicines_reagents' => ['médicament', 'medicine', 'drug', 'réactif', 'reagent'],
        'exp.running_costs' => ['eau', 'water', 'électr', 'electri', 'fourniture', 'supplies'], 'exp.investments' => ['invest', 'équipement', 'equipment'],
    ];

    private static function guessAccounts($accounts, string $tag): array
    {
        $words = self::ACCOUNT_WORDS[$tag] ?? [];
        $class = str_starts_with($tag, 'rec.') ? 7 : 6;

        return $accounts->filter(function ($a) use ($words, $class) {
            $n = mb_strtolower($a->account_name.' '.$a->account_name_fr);

            return (int) $a->class_number === $class && collect($words)->contains(fn ($w) => mb_strpos($n, $w) !== false);
        })->pluck('id')->map(fn ($v) => (int) $v)->values()->all();
    }

    /** First guesses from names, shown until the hospital saves its own matching. */
    private static function suggest($tests, $roles, array $testTags = [], array $disciplines = [], array $staffTags = []): array
    {
        $out = ['lab_test' => [], 'lab_discipline' => [], 'staff_role' => []];
        $has = fn ($t) => ! $testTags || in_array($t, $testTags, true);
        foreach ($tests as $t) {
            $n = mb_strtolower($t->name.' '.$t->code.' '.$t->category);
            $tags = [];
            if (preg_match('/malaria|palu|plasmod/u', $n)) {
                $rdt = preg_match('/tdr|rdt|rapid|rapide/u', $n);
                $micro = preg_match('/goutte|thick|smear|microsc|\bge\b/u', $n);
                foreach ([$has('malaria') ? 'malaria' : null, $has('malaria_test') ? 'malaria_test' : null, $rdt && $has('malaria_rdt') ? 'malaria_rdt' : null, $micro && $has('malaria_microscopy') ? 'malaria_microscopy' : null] as $x) {
                    if ($x) {
                        $tags[] = $x;
                    }
                }
            } elseif (preg_match('/\bhiv\b|\bvih\b|retro|sida/u', $n) && $has('hiv')) {
                $tags[] = 'hiv';
            } elseif (preg_match('/\bfbc\b|\bnfs\b|full blood|numération|hemogram|hémogramme|cbc/u', $n) && $has('fbc')) {
                $tags[] = 'fbc';
            }
            if (preg_match('/\bhb\b|h[ée]moglob|haemoglob|hemoglob|\bhgb\b/u', $n) && $has('hb')) {
                $tags[] = 'hb';
            }
            if ($tags) {
                $out['lab_test'][$t->id] = array_values(array_intersect($tags, $testTags ?: $tags));
            }
            if ($disciplines) {
                $d = preg_match('/biochim|biochem|glyc|urée|uree|creat|transamin|lipid|chem/u', $n) ? 'biochemistry'
                    : (preg_match('/h[ée]mato|nfs|fbc|blood count|hemogram|groupe sanguin|blood group|esr|vs\b/u', $n) ? 'haematology'
                    : (preg_match('/s[ée]ro|widal|hiv|vih|hbs|hcv|vdrl|tpha|elisa|rapid|tdr/u', $n) ? 'serology'
                    : (preg_match('/parasit|goutte|thick|malaria|palu|selle|stool|kop/u', $n) ? 'parasitology'
                    : (preg_match('/bact[ée]rio|culture|ecbu|gram|zn|bk\b|ziehl/u', $n) ? 'bacteriology' : 'other_lab'))));
                if (in_array($d, $disciplines, true)) {
                    $out['lab_discipline'][$t->id] = $d;
                }
            }
        }
        foreach ($roles as $r) {
            $n = mb_strtolower(preg_replace('/#\d+$/', '', $r->name));
            if ($staffTags) {
                $g = preg_match('/sp[ée]cialist|gyn|p[ée]diatr|chirurg|surgeon|anesth/u', $n) ? 'specialist'
                    : (preg_match('/doctor|médecin|medecin|physician/u', $n) ? 'gp'
                    : (preg_match('/midwi|sage/u', $n) ? 'midwife'
                    : (preg_match('/aide|assistant/u', $n) && preg_match('/nurs|infirm|soign/u', $n) ? 'nurse_aide'
                    : (preg_match('/nurse|infirm/u', $n) ? 'nurse_general'
                    : (preg_match('/lab/u', $n) ? 'lab_tech'
                    : (preg_match('/pharmac/u', $n) ? 'pharmacist'
                    : (preg_match('/dispens|commis|clerk/u', $n) ? 'pharmacy_clerk'
                    : (preg_match('/dent/u', $n) ? 'dentist'
                    : (preg_match('/kin[ée]|physio/u', $n) ? 'physiotherapist' : 'non_clinical')))))))));
                $out['staff_role'][$r->id] = in_array($g, $staffTags, true) ? $g : 'other';
            } else {
                $out['staff_role'][$r->id] = preg_match('/doctor|médecin|medecin|physician|surgeon|chirurg/u', $n) ? 'doctor'
                    : (preg_match('/midwi|sage/u', $n) ? 'midwife'
                    : (preg_match('/nurse|infirm/u', $n) ? 'nurse'
                    : (preg_match('/lab/u', $n) ? 'lab'
                    : (preg_match('/pharm|dispens/u', $n) ? 'pharmacy' : 'other'))));
            }
        }

        return $out;
    }

    public function saveMatching(Request $request)
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $ok = fn ($tag) => is_string($tag) && preg_match('/^[a-z][a-z0-9_.-]{0,47}$/', $tag);
        $rows = [];
        $add = function (string $kind, $id, $tag) use (&$rows, $bid, $ok) {
            if ($ok($tag)) {
                $rows[$kind.'|'.(int) $id.'|'.$tag] = ['business_id' => $bid, 'kind' => $kind, 'ref_id' => (int) $id, 'tag' => $tag, 'created_at' => now(), 'updated_at' => now()];
            }
        };
        $own = fn (string $table) => DB::table($table)->where('business_id', $bid)->pluck('id')->map(fn ($v) => (int) $v)->all();
        $kinds = [];
        if ($request->has('lab_test_sent')) {
            $ids = $own('lab_tests');
            foreach ((array) $request->input('lab_test', []) as $id => $tags) {
                foreach ((array) $tags as $tag) {
                    in_array((int) $id, $ids, true) && $add('lab_test', $id, $tag);
                }
            }
            foreach ((array) $request->input('lab_discipline', []) as $id => $tag) {
                in_array((int) $id, $ids, true) && $add('lab_discipline', $id, $tag);
            }
            $kinds = array_merge($kinds, ['lab_test', 'lab_discipline']);
        }
        if ($request->has('staff_role_sent')) {
            $ids = $own('roles');
            foreach ((array) $request->input('staff_role', []) as $id => $tag) {
                in_array((int) $id, $ids, true) && $add('staff_role', $id, $tag);
            }
            $kinds[] = 'staff_role';
        }
        if ($request->has('procedure_sent') && \Schema::hasTable('procedures')) {
            $ids = $own('procedures');
            foreach ((array) $request->input('procedure', []) as $id => $size) {
                $size === 'minor' && in_array((int) $id, $ids, true) && $add('procedure', $id, 'minor');
            }
            $kinds[] = 'procedure';
        }
        if ($request->has('product_sent')) {
            $ids = $own('products');
            foreach ((array) $request->input('product', []) as $tag => $list) {
                foreach ((array) $list as $id) {
                    in_array((int) $id, $ids, true) && $add('product', $id, (string) $tag);
                }
            }
            $kinds[] = 'product';
        }
        if ($request->has('account_sent') && \Schema::hasTable('chart_of_accounts')) {
            $ids = $own('chart_of_accounts');
            foreach ((array) $request->input('account', []) as $tag => $list) {
                foreach ((array) $list as $id) {
                    in_array((int) $id, $ids, true) && $add('account', $id, (string) $tag);
                }
            }
            $kinds[] = 'account';
        }
        DB::transaction(function () use ($bid, $kinds, $rows) {
            if ($kinds) {
                DB::table('health_indicator_mappings')->where('business_id', $bid)->whereIn('kind', $kinds)->delete();
            }
            foreach (array_chunk(array_values($rows), 500) as $chunk) {
                DB::table('health_indicator_mappings')->insert($chunk);
            }
        });

        // PosInnova (safety step 2): a product matched to two tracer lines is counted in both. Saved all the same
        // (the matching is not a report), said here, and asked again when the month is confirmed.
        $doubles = [];
        if (in_array('product', $kinds, true) && ($cat = Catalogue::forBusiness($bid))) {
            $fr = app()->getLocale() === 'fr';
            $name = fn ($ind) => ($fr ? ($ind['name_fr'] ?? null) : null) ?: ($ind['name_en'] ?? $ind['code']);
            foreach ($cat['datasets'] as $d) {
                foreach (\App\EdutrustPay\Indicators\Checks::doubleTracers($bid, $d['indicators'], $name) as $w) {
                    $doubles[$w['code']] = $w['text'];
                }
            }
        }
        if ($doubles) {
            return redirect()->action([self::class, 'matching'])->with('status', ['success' => 0,
                'msg' => __('hindicators.matching_saved').' '.__('hindicators.w_check').' '.implode(' · ', array_slice(array_values($doubles), 0, 3))]);
        }

        return redirect()->action([self::class, 'matching'])->with('status', ['success' => 1, 'msg' => __('hindicators.matching_saved')]);
    }

    /** Gets this hospital's list from the diocesan console now (it is also fetched every night). */
    public function refresh(Fetcher $fetcher)
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $r = $fetcher->fetch($bid);

        return back()->with('status', ['success' => $r['ok'] ? 1 : 0, 'msg' => $r['ok'] ? __('hindicators.list_updated') : __('hindicators.list_failed', ['why' => $r['message']])]);
    }

    /** Loads the starter list that comes with PosInnova (to try it before the console sends one). */
    public function starter()
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $cat = Catalogue::forBusiness($bid);
        if ($cat && $cat['source'] === 'console') {
            return back()->with('status', ['success' => 0, 'msg' => __('hindicators.starter_not_over_console')]);
        }
        // the Ministry's RMA 2 (contract 1.7) or the short CHS demonstration list
        $file = request()->input('which') === 'rma2' ? 'health_indicators_rma2_2026.json' : 'health_indicators_chs_monthly.json';
        Catalogue::loadFile($bid, base_path('database/data/'.$file));

        return redirect()->action([self::class, 'index'])->with('status', ['success' => 1, 'msg' => __('hindicators.starter_loaded')]);
    }
}
