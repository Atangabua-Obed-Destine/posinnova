<?php

namespace App\Http\Controllers;

use App\EdutrustPay\Indicators\Catalogue;
use App\EdutrustPay\Indicators\Fetcher;
use App\EdutrustPay\Indicators\Month;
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
    public static function allowed(): bool
    {
        $u = auth()->user();
        if (! $u) {
            return false;
        }

        return $u->can('superadmin') || $u->can('health_indicators.manage') || $u->can('edutrustpay.manage')
            || $u->hasRole('Admin#'.request()->session()->get('user.business_id'));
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
        $code = (string) $request->query('dataset', $cat['datasets'][0]['code']);
        $dataset = collect($cat['datasets'])->firstWhere('code', $code) ?? $cat['datasets'][0];
        $month = Month::build($bid, $period, $dataset);
        $confirmedBy = $month['confirmation'] && $month['confirmation']->confirmed_by
            ? DB::table('users')->where('id', $month['confirmation']->confirmed_by)->value(DB::raw("TRIM(CONCAT(COALESCE(first_name,''),' ',COALESCE(last_name,'')))"))
            : null;
        $staleList = $month['confirmation'] && $month['confirmation']->catalogue_version !== $cat['catalogue_version'];

        return view('health_indicators.index', $data + [
            'dataset' => $dataset,
            'month' => $month,
            'confirmedBy' => $confirmedBy,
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
        $bad = Month::saveEntries($bid, $period, $dataset, (array) $request->input('e', []), (int) auth()->id());
        $back = redirect()->action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']]);
        if ($bad) {
            return $back->with('status', ['success' => 0, 'msg' => __('hindicators.bad_numbers', ['codes' => implode(', ', $bad)])]);
        }
        if ($request->input('then') === 'confirm') {
            return $this->doConfirm($bid, $period, $dataset);
        }

        return $back->with('status', ['success' => 1, 'msg' => __('hindicators.saved')]);
    }

    private function doConfirm(int $bid, string $period, array $dataset)
    {
        $cat = Catalogue::forBusiness($bid);
        if ($period >= now()->format('Y-m')) {
            return redirect()->action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']])
                ->with('status', ['success' => 0, 'msg' => __('hindicators.month_not_over')]);
        }
        $m = Month::confirm($bid, $period, $dataset, $cat['catalogue_version'], (int) auth()->id());

        return redirect()->action([self::class, 'index'], ['period' => $period, 'dataset' => $dataset['code']])
            ->with('status', ['success' => 1, 'msg' => $m['complete'] ? __('hindicators.confirmed') : __('hindicators.confirmed_partial', ['n' => $m['missing']])]);
    }

    // ------------------------------------------------------------------ the list and the matching

    public function matching()
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        $used = Catalogue::tagsUsed($bid);
        $tests = DB::table('lab_tests')->where('business_id', $bid)->where('is_active', 1)->orderBy('category')->orderBy('name')->get(['id', 'name', 'code', 'category']);
        $roles = DB::table('roles')->where('business_id', $bid)->orderBy('name')->get(['id', 'name']);
        $map = DB::table('health_indicator_mappings')->where('business_id', $bid)->get()->groupBy('kind')
            ->map(fn ($g) => $g->pluck('tag', 'ref_id'));

        return view('health_indicators.matching', [
            'testTags' => array_values(array_unique(array_merge($used['lab_test'], ['malaria', 'hiv']))),
            'staffTags' => array_values(array_unique(array_merge(['doctor', 'nurse', 'midwife', 'lab', 'pharmacy'], $used['staff_role'], ['other']))),
            'tests' => $tests,
            'roles' => $roles,
            'map' => $map,
            'suggest' => self::suggest($tests, $roles),
        ]);
    }

    /** First guesses from names, shown until the hospital saves its own matching. */
    private static function suggest($tests, $roles): array
    {
        $out = ['lab_test' => [], 'staff_role' => []];
        foreach ($tests as $t) {
            $n = mb_strtolower($t->name.' '.$t->code);
            if (preg_match('/malaria|palu|tdr|rdt|goutte|thick film|plasmod/u', $n)) {
                $out['lab_test'][$t->id] = 'malaria';
            } elseif (preg_match('/\bhiv\b|\bvih\b|retro|sida/u', $n)) {
                $out['lab_test'][$t->id] = 'hiv';
            }
        }
        foreach ($roles as $r) {
            $n = mb_strtolower(preg_replace('/#\d+$/', '', $r->name));
            $out['staff_role'][$r->id] = preg_match('/doctor|médecin|medecin|physician|surgeon|chirurg/u', $n) ? 'doctor'
                : (preg_match('/midwi|sage/u', $n) ? 'midwife'
                : (preg_match('/nurse|infirm/u', $n) ? 'nurse'
                : (preg_match('/lab/u', $n) ? 'lab'
                : (preg_match('/pharm|dispens/u', $n) ? 'pharmacy' : 'other'))));
        }

        return $out;
    }

    public function saveMatching(Request $request)
    {
        $bid = $this->bid();
        abort_unless(self::canSetUp(), 403, __('messages.unauthorized_action'));
        DB::transaction(function () use ($bid, $request) {
            foreach (['lab_test' => 'lab_tests', 'staff_role' => 'roles'] as $kind => $table) {
                $ids = DB::table($table)->where('business_id', $bid)->pluck('id')->all();
                DB::table('health_indicator_mappings')->where('business_id', $bid)->where('kind', $kind)->delete();
                foreach ((array) $request->input($kind, []) as $id => $tag) {
                    $tag = trim((string) $tag);
                    if ($tag === '' || ! in_array((int) $id, $ids) || ! preg_match('/^[a-z0-9_]{1,60}$/', $tag)) {
                        continue;
                    }
                    DB::table('health_indicator_mappings')->insert(['business_id' => $bid, 'kind' => $kind, 'ref_id' => (int) $id, 'tag' => $tag, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
        });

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
        Catalogue::loadFile($bid, base_path('database/data/health_indicators_chs_monthly.json'));

        return redirect()->action([self::class, 'index'])->with('status', ['success' => 1, 'msg' => __('hindicators.starter_loaded')]);
    }
}
