<?php

namespace App\Http\Controllers;

use App\EdutrustPay\DailyFigures;
use App\EdutrustPay\Indicators\Breakdown;
use App\EdutrustPay\Indicators\Catalogue;
use App\EdutrustPay\Indicators\Engine;
use App\Utils\Oversight;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * PosInnova: a hospital's statistics for any run of dates, for the people allowed (App\Utils\Oversight): the
 * diocesan console links straight here (plain links, ?start_date=YYYY-MM-DD&end_date=YYYY-MM-DD).
 *
 *   /oversight                                       the hospitals this person may open
 *   /oversight/{business}                            one hospital: its data sets and pages
 *   /oversight/{business}/statistics/{dataset}       a data set (RMA, MEDS, CHS...) computed for the dates
 *   /oversight/{business}/activity                   patients, day by day (if the hospital allows)
 *   /oversight/{business}/stock?date=YYYY-MM-DD      essential drugs at the close of a day (if allowed)
 *   /oversight/{business}/money                      money in and out, day by day (if allowed)
 *
 * Counts only: nobody is named. Not allowed: the usual "unauthorized" page.
 */
class OversightController extends Controller
{
    private function hospital(int $business, string $scope)
    {
        $user = auth()->user();
        abort_unless(Oversight::may($user, $business, $scope), 403, __('messages.unauthorized_action'));

        return DB::table('business')->where('id', $business)->first(['id', 'name', 'logo']);
    }

    private function grantFor(int $business)
    {
        $u = auth()->user();
        $can = fn ($s) => Oversight::may($u, $business, $s);

        return ['activity' => $can('activity'), 'stock' => $can('stock'), 'money' => $can('money')];
    }

    public function index()
    {
        $user = auth()->user();
        $hospitals = Oversight::isOverseer($user) ? Oversight::grantsOf($user)
            : collect(Oversight::may($user, (int) $user->business_id, 'statistics') ? [(object) ['business_id' => $user->business_id, 'business_name' => DB::table('business')->where('id', $user->business_id)->value('name')]] : []);

        return view('oversight.index', compact('hospitals'));
    }

    public function hospitalPage(Request $request, $business)
    {
        $b = $this->hospital((int) $business, 'statistics');
        [$d1, $d2, $soFar, $why] = Oversight::dates($b->id, $request->input('start_date'), $request->input('end_date'));
        $cat = Catalogue::forBusiness($b->id);
        $datasets = $cat ? collect($cat['datasets'])->map(fn ($d) => ['code' => $d['code'], 'name' => $d['name_'.(app()->getLocale() === 'fr' ? 'fr' : 'en')] ?? $d['code']])->all() : [];
        Oversight::log($b->id, auth()->user(), 'hospital');

        return view('oversight.hospital', ['b' => $b, 'datasets' => $datasets, 'd1' => $d1, 'd2' => $d2, 'why' => $why, 'pages' => $this->grantFor($b->id)]);
    }

    /** A data set computed for the dates, with the same rules as the monthly report, laid out by section. */
    public function statistics(Request $request, $business, $dataset)
    {
        $b = $this->hospital((int) $business, 'statistics');
        $ds = Catalogue::dataset($b->id, (string) $dataset);
        abort_unless($ds, 404);
        [$d1, $d2, $soFar, $why] = Oversight::dates($b->id, $request->input('start_date'), $request->input('end_date'));
        $sections = [];
        if (! $why) {
            $engine = Engine::between($b->id, $d1, $d2);
            $typed = $this->typedOver($b->id, $ds['code'], $d1, $d2);
            $fr = app()->getLocale() === 'fr';
            foreach ($ds['indicators'] as $ind) {
                $res = $engine->evaluate($ind);
                if ($res['mode'] === 'manual') {
                    $t = $typed['values'][$ind['code']] ?? null;
                    $res['typed'] = $typed['whole'] && ($ind['value_type'] ?? 'integer') === 'integer' ? $t : null;
                }
                $sec = $ind['section_'.($fr ? 'fr' : 'en')] ?? ($ind['section_en'] ?? '');
                $sections[$sec][] = ['ind' => $ind, 'name' => $ind['name_'.($fr ? 'fr' : 'en')] ?? $ind['code'], 'res' => $res,
                    'grid' => Breakdown::of($ind) !== null && ! empty($res['by']) ? Breakdown::grid($ind) : null];
            }
            Oversight::log($b->id, auth()->user(), 'statistics', $ds['code'], $d1, $d2);
        }

        return view('oversight.statistics', ['b' => $b, 'ds' => $ds, 'd1' => $d1, 'd2' => $d2, 'soFar' => $soFar, 'why' => $why, 'sections' => $sections,
            'months' => $why ? [] : $this->typedOver($b->id, $ds['code'], $d1, $d2)['months']]);
    }

    /**
     * Lines typed by hand each month cannot be worked out for a part of a month: over whole months they are added
     * up (integers); otherwise left out ("typed monthly").
     */
    private function typedOver(int $bid, string $dataset, string $d1, string $d2): array
    {
        $whole = $d1 === Carbon::parse($d1)->startOfMonth()->toDateString() && $d2 === Carbon::parse($d2)->endOfMonth()->toDateString();
        $months = [];
        for ($m = Carbon::parse($d1)->startOfMonth(); $m->toDateString() <= $d2; $m->addMonth()) {
            $months[] = $m->format('Y-m');
        }
        $values = [];
        if ($whole) {
            $rows = DB::table('health_indicator_entries')->where('business_id', $bid)->where('dataset', $dataset)->whereIn('period', $months)->whereNotNull('value')->get(['indicator', 'value']);
            foreach ($rows as $r) {
                if (is_numeric($r->value)) {
                    $values[$r->indicator] = ($values[$r->indicator] ?? 0) + (int) $r->value;
                }
            }
        }

        return ['whole' => $whole, 'months' => $months, 'values' => $values];
    }

    public function activity(Request $request, $business)
    {
        $b = $this->hospital((int) $business, 'activity');
        [$d1, $d2, $soFar, $why] = Oversight::dates($b->id, $request->input('start_date'), $request->input('end_date'));
        $days = [];
        $totals = [];
        $notifiable = [];
        if (! $why && \App\EdutrustPay\HealthFigures::type($b->id) === 'clinic') {
            $days = DailyFigures::daysBetween($b->id, ['patients'], $d1, $d2);
            foreach ($days as $d) {
                foreach (['outpatients', 'admissions', 'deliveries', 'deaths', 'maternal_deaths', 'emergencies', 'referrals_out'] as $k) {
                    $totals[$k] = ($totals[$k] ?? 0) + (int) $d[$k];
                }
                foreach ($d['notifiable'] as $n) {
                    $notifiable[$n['disease']] = ($notifiable[$n['disease']] ?? 0) + $n['cases'];
                }
            }
            Oversight::log($b->id, auth()->user(), 'activity', null, $d1, $d2);
        }

        return view('oversight.activity', compact('b', 'd1', 'd2', 'soFar', 'why', 'days', 'totals', 'notifiable'));
    }

    public function money(Request $request, $business)
    {
        $b = $this->hospital((int) $business, 'money');
        [$d1, $d2, $soFar, $why] = Oversight::dates($b->id, $request->input('start_date'), $request->input('end_date'));
        $days = [];
        $in = $out = 0.0;
        if (! $why) {
            $days = DailyFigures::daysBetween($b->id, ['money'], $d1, $d2);
            foreach ($days as $d) {
                $in += (float) (string) $d['money_in'];
                $out += (float) (string) $d['money_out'];
            }
            Oversight::log($b->id, auth()->user(), 'money', null, $d1, $d2);
        }

        return view('oversight.money', compact('b', 'd1', 'd2', 'soFar', 'why', 'days', 'in', 'out'));
    }

    /** Essential drugs at the close of a day (?date=, or the console's end_date). */
    public function stock(Request $request, $business)
    {
        $b = $this->hospital((int) $business, 'stock');
        $date = $request->input('date') ?: $request->input('end_date');
        $today = now(DailyFigures::timezone($b->id))->toDateString();
        $why = null;
        if (! $date) {
            $date = $today;
        } elseif (! preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $date) || ! checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4)) || $date < '2000-01-01') {
            $why = __('oversight.err_dates');
        }
        $soFar = ! $why && $date >= $today;
        if ($soFar) {
            $date = $today;
        }
        $items = $why ? [] : (new DailyFigures($b->id, substr($date, 0, 7)))->stockAt($date);
        if (! $why) {
            Oversight::log($b->id, auth()->user(), 'stock', null, $date, $date);
        }

        return view('oversight.stock', compact('b', 'date', 'soFar', 'why', 'items'));
    }

    // ------------------------------------------------------------------ the hospital grants access

    public function grant(Request $request)
    {
        abort_unless(EdutrustPayController::allowed(), 403, __('messages.unauthorized_action'));
        $bid = (int) $request->session()->get('user.business_id');
        $why = Oversight::grant($bid, (string) $request->input('username'), (array) $request->input('scopes', []), (int) auth()->id());

        return redirect()->back()->with('status', ['success' => $why ? 0 : 1, 'msg' => $why ?: __('oversight.granted')]);
    }

    public function revoke(Request $request, $id)
    {
        abort_unless(EdutrustPayController::allowed(), 403, __('messages.unauthorized_action'));
        $ok = Oversight::revoke((int) $request->session()->get('user.business_id'), (int) $id, (int) auth()->id());

        return redirect()->back()->with('status', ['success' => $ok ? 1 : 0, 'msg' => __($ok ? 'oversight.revoked' : 'messages.something_went_wrong')]);
    }

    // ------------------------------------------------------------------ the superadmin creates the accounts

    public function accounts()
    {
        $home = Oversight::homeBusinessId();
        $users = $home ? \App\User::where('business_id', $home)->orderBy('first_name')->get() : collect();
        $grants = Oversight::available() ? DB::table('oversight_grants as g')->join('business as b', 'b.id', '=', 'g.business_id')->whereNull('g.revoked_at')
            ->get(['g.user_id', 'b.name'])->groupBy('user_id') : collect();

        return view('oversight.accounts', compact('users', 'grants'));
    }

    public function createAccount(Request $request)
    {
        $in = $request->only(['first_name', 'last_name', 'username', 'email', 'password', 'language']);
        if ($why = Oversight::accountRefusal($in)) {
            return redirect()->back()->withInput($request->except('password'))->with('status', ['success' => 0, 'msg' => $why]);
        }
        $u = Oversight::createAccount($in);

        return redirect()->back()->with('status', ['success' => 1, 'msg' => __('oversight.account_made', ['u' => $u->username])]);
    }

    public function toggleAccount($id)
    {
        $home = Oversight::homeBusinessId();
        $u = \App\User::where('business_id', $home)->findOrFail($id);
        $u->status = $u->status === 'active' ? 'inactive' : 'active';
        $u->save();

        return redirect()->back()->with('status', ['success' => 1, 'msg' => __($u->status === 'active' ? 'oversight.account_on' : 'oversight.account_off', ['u' => $u->username])]);
    }
}
