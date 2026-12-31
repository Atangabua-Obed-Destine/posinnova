<?php

namespace App\Http\Controllers;

use App\Campaign;
use App\CampaignKit;
use App\CampaignPerson;
use App\Contact;
use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\CampaignKits as Kits;
use App\Utils\Campaigns as Camp;
use App\Utils\Registers as R;
use App\Utils\WardStock;
use App\Variation;
use Illuminate\Http\Request;

/** Health campaigns: prepared, printed, typed, followed, reported (App\Utils\Campaigns). */
class CampaignController extends Controller
{
    use RegisterPages;

    private function open($ok): int
    {
        $mods = session('business.enabled_modules', []);
        $business_id = (int) session('user.business_id');
        abort_unless(is_array($mods) && in_array('hospital', $mods) && Camp::on($business_id), 404);
        abort_unless($ok, 403, 'Unauthorized action.');

        return $business_id;
    }

    private function campaign($id, $ok): Campaign
    {
        return Camp::find($this->open($ok), $id);
    }

    public function index()
    {
        $business_id = $this->open(Camp::mayEnter());
        $list = Campaign::forBusiness($business_id)->with('lead')->withCount(['people', 'people as came_count' => fn ($q) => $q->whereNotNull('contact_id')])->orderByDesc('starts_on')->orderByDesc('id')->paginate(30);

        return view('campaigns.index', ['list' => $list, 'wait' => Camp::toCome($business_id, Camp::mayHiv())->whereNull('contact_id')->whereNull('outcome')->count()]);
    }

    private function form($business_id, ?Campaign $c, ?Campaign $like = null)
    {
        return view('campaigns.form', ['c' => $c, 'like' => $like, 's' => $c ? $c->only(['name', 'place', 'partner', 'team', 'lead_id', 'target', 'names', 'tests', 'questions', 'ages', 'words', 'slip_words']) : Camp::start($business_id, $like),
            'used' => $c ? Camp::used($c) : [], 'users' => \App\User::forDropdown($business_id, false), 'keepers' => count(R::hivPeople($business_id)), ]);
    }

    public function create(Request $request)
    {
        $business_id = $this->open(Camp::mayManage());

        return $this->form($business_id, null, $request->input('like') ? Camp::find($business_id, $request->input('like')) : null);
    }

    public function store(Request $request)
    {
        $business_id = $this->open(Camp::mayManage());

        return $this->answer(function (&$go) use ($business_id, $request) {
            $c = Camp::save($business_id, $request->all(), auth()->id());
            $go = url('campaigns/'.$c->id);

            return __('campaign.ok_made', ['no' => $c->number]);
        });
    }

    public function edit($id)
    {
        $c = $this->campaign($id, Camp::mayManage());
        abort_if((bool) $c->closed_at, 404);

        return $this->form($c->business_id, $c);
    }

    public function update(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayManage());

        return $this->answer(function (&$go) use ($c, $request) {
            Camp::save($c->business_id, $request->all(), auth()->id(), $c);
            $go = url('campaigns/'.$c->id);

            return __('reg.ok_saved');
        });
    }

    public function show($id)
    {
        $c = $this->campaign($id, Camp::mayEnter())->load(['kits', 'lead']);
        $keeper = Camp::mayHiv();
        $need = Camp::toCome($c->business_id, $keeper, $c);

        return view('campaigns.show', ['c' => $c, 'keeper' => $keeper, 'n' => ['typed' => $c->people()->whereNotNull('typed_at')->count(), 'hiv' => $keeper && $c->has('hiv') ? Camp::hivOf($c)->count() : null, 'need' => (clone $need)->count(), 'came' => (clone $need)->whereNotNull('contact_id')->count(),
            'open' => (clone $need)->whereNull('contact_id')->whereNull('outcome')->count(), 'soon' => (clone $need)->where('urgent', 1)->whereNull('contact_id')->whereNull('outcome')->count()], 'missing' => Camp::missing($c), 'balance' => Kits::balance($c, R::mayCount('hiv')),
            'serves' => Kits::serves($c), 'places' => Kits::mayStock() ? \App\BusinessLocation::forDropdown($c->business_id) : collect(), ]);
    }

    /** close | delete | unused | end | print */
    public function act(Request $request, $id, $what)
    {
        $c = $this->campaign($id, in_array($what, ['close', 'delete', 'end'], true) ? Camp::mayManage() : Camp::mayEnter());
        $in = $request->all();

        return $this->answer(function (&$go) use ($c, $what, $in) {
            switch ($what) {
                case 'close':
                    Camp::close($c, $in, auth()->id());

                    return __($c->closed_at ? 'campaign.ok_closed' : 'campaign.ok_open');
                case 'delete':
                    Camp::delete($c);
                    $go = url('campaigns');

                    return __('campaign.ok_deleted');
                case 'unused':
                    $n = Camp::unused($c, $in);

                    return trans_choice(empty($in['undo']) ? 'campaign.ok_unused' : 'campaign.ok_unused_undo', $n, ['n' => $n]);
                case 'end':
                    Camp::saveEnd($c, $in);

                    return __('reg.ok_saved');
                case 'print':
                    $paper = R::one($in, 'what', array_keys(Camp::AT_ONCE)) ?: 'form';
                    [$from, $to] = Camp::printed($c, $in, $paper);
                    $go = url('campaigns/'.$c->id.'/paper/'.$paper).'?'.http_build_query(['from' => $from, 'to' => $to, 'lang' => R::one($in, 'lang', ['en', 'fr']), 'per' => R::one($in, 'per', [1, 2])]);

                    return __('campaign.ok_print');
            }
            abort(404);
        });
    }

    public function kitAdd(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayManage() || Kits::mayStock());

        return $this->answer(function () use ($c, $request) {
            Kits::add($c, $request->all(), auth()->user());

            return __('reg.ok_saved');
        });
    }

    /** settle | remove */
    public function kitAct(Request $request, $id, $kid, $what)
    {
        $c = $this->campaign($id, Camp::mayManage() || Kits::mayStock());
        $k = CampaignKit::where('campaign_id', $c->id)->findOrFail($kid);
        abort_unless(in_array($what, ['settle', 'remove'], true), 404);

        return $this->answer(function () use ($c, $k, $what, $request) {
            Kits::$what($k, $c, $request->all(), auth()->user());

            return __('reg.ok_saved');
        });
    }

    /** Products of the stock, for the list to search in. */
    public function products(Request $request)
    {
        $business_id = $this->open(Kits::mayStock());
        $q = trim((string) $request->input('q'));
        $loc = (int) $request->input('location_id');
        $l = Variation::with('product')->whereHas('product', fn ($p) => $p->where('business_id', $business_id)->where('is_inactive', 0)->where('type', '!=', 'modifier')->where('type', '!=', 'combo'))
            ->where(fn ($w) => $w->where('sub_sku', 'like', "%$q%")->orWhereHas('product', fn ($p) => $p->where('name', 'like', "%$q%")))->limit(25)->get();

        return response()->json(['results' => $l->map(fn ($v) => ['id' => $v->id, 'text' => WardStock::name($v).($loc && $v->product->enable_stock ? ' ('.WardStock::qty(max(0, WardStock::atPharmacy($loc, $v->id))).')' : '')])]);
    }

    // ------------------------------------------------------------------ typing

    public function type(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayEnter());
        abort_if((bool) $c->closed_at, 404);

        return view('campaigns.type', ['c' => $c, 'p' => null, 'hiv' => Camp::mayHiv() && $c->has('hiv'), 'next' => Camp::next($c, (int) $request->input('after')), 'day' => \App\Utils\BloodBank::date($request->input('day')), 'missing' => Camp::missing($c),
            'last' => $c->people()->whereNotNull('typed_at')->where('typed_by', auth()->id())->orderByDesc('typed_at')->orderByDesc('id')->limit(5)->get(), 'n' => $c->people()->whereNotNull('typed_at')->count(), ]);
    }

    public function write(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayEnter());

        return $this->answer(function (&$go) use ($c, $request) {
            [$p, $care] = Camp::write($c, $request->all(), auth()->user());
            $go = url('campaigns/'.$c->id.'/type').'?'.http_build_query(['after' => $p->form_no, 'day' => $p->seen_on->toDateString()]);
            $msg = __('campaign.ok_typed', ['no' => Camp::slip($c, $p->form_no)]);

            return $care ? [$msg.' '.__($p->urgent ? 'campaign.care_soon' : 'campaign.care', ['tests' => implode(', ', $care)])] : $msg;
        });
    }

    /** The part kept apart (HIV), typed by those who keep that register. */
    public function apart(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayHiv());
        abort_if($c->closed_at || ! $c->has('hiv'), 404);

        return view('campaigns.apart', ['c' => $c, 'next' => Camp::next($c, (int) $request->input('after'), true), 'day' => \App\Utils\BloodBank::date($request->input('day')), 'n' => Camp::hivOf($c)->count()]);
    }

    public function writeApart(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayHiv());
        abort_unless($c->has('hiv'), 404);

        return $this->answer(function (&$go) use ($c, $request) {
            [$p, $care] = Camp::write($c, $request->all(), auth()->user(), null, true);
            $go = url('campaigns/'.$c->id.'/apart').'?'.http_build_query(['after' => $p->form_no, 'day' => $p->seen_on->toDateString()]);
            $msg = __('campaign.ok_typed', ['no' => Camp::slip($c, $p->form_no)]);

            return $care ? [$msg.' '.__('campaign.to_confirm')] : $msg;
        });
    }

    // ------------------------------------------------------------------ the people

    public function people(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayEnter());
        $keeper = Camp::mayHiv() && $c->has('hiv');
        $q = trim((string) $request->input('q'));
        $x = Camp::readSlip($c->business_id, $q);
        $list = $c->people()->with($keeper ? ['patient', 'hiv'] : ['patient'])->when($q !== '', fn ($w) => $w->where(fn ($o) => $o->where('form_no', $x ? $x[1] : (ctype_digit($q) ? (int) $q : 0))->orWhere('name', 'like', "%$q%")->orWhere('phone', 'like', "%$q%")))->orderByDesc('form_no')->paginate(50)->appends(['q' => $q]);
        $list->each(fn ($p) => $p->setRelation('campaign', $c));

        return view('campaigns.people', ['c' => $c, 'list' => $list, 'q' => $q, 'keeper' => $keeper]);
    }

    public function person($id, $pid)
    {
        $c = $this->campaign($id, Camp::mayEnter());
        abort_if((bool) $c->closed_at, 404);

        return view('campaigns.type', ['c' => $c, 'p' => Camp::person($c, $pid), 'hiv' => Camp::mayHiv() && $c->has('hiv'), 'next' => null, 'day' => null, 'missing' => null, 'last' => collect(), 'n' => 0]);
    }

    public function change(Request $request, $id, $pid)
    {
        $c = $this->campaign($id, Camp::mayEnter());
        $p = Camp::person($c, $pid);

        return $this->answer(function (&$go) use ($c, $p, $request) {
            Camp::write($c, $request->all(), auth()->user(), $p);
            $go = url('campaigns/'.$c->id.'/people');

            return __('reg.ok_saved');
        });
    }

    /** call | reopen | undo | remove */
    public function personAct(Request $request, $id, $pid, $what)
    {
        $c = $this->campaign($id, Camp::mayEnter() || Camp::mayHiv());
        $p = Camp::person($c, $pid);

        return $this->answer(function (&$go) use ($c, $p, $what, $request) {
            switch ($what) {
                case 'call':
                    Camp::call($p, $request->all(), auth()->user());
                    break;
                case 'reopen':
                    Camp::reopen($p);
                    break;
                case 'undo':
                    Camp::undoArrive($p);
                    break;
                case 'remove':
                    Camp::remove($p, $request->all(), auth()->user());
                    $go = url('campaigns/'.$c->id.'/people');
                    break;
                default:
                    abort(404);
            }

            return __('reg.ok_saved');
        });
    }

    /** Those asked to come. */
    public function follow(Request $request)
    {
        $business_id = $this->open(Camp::mayEnter() || Camp::mayHiv());
        $keeper = Camp::mayHiv();
        $show = R::one($request->all(), 'show', array_merge(['wait', 'soon', 'came', 'ended'], $keeper ? ['confirm'] : [])) ?: 'wait';
        $only = $request->input('campaign') ? Camp::find($business_id, $request->input('campaign')) : null;
        if ($show === 'confirm') {
            $list = Camp::toConfirm($business_id);
        } else {
            $list = Camp::toCome($business_id, $keeper, $only)->with($keeper ? ['campaign', 'patient', 'hiv'] : ['campaign', 'patient'])
                ->when($show === 'came', fn ($q) => $q->whereNotNull('contact_id')->orderByDesc('arrived_at'), fn ($q) => $q->whereNull('contact_id'))
                ->when($show === 'ended', fn ($q) => $q->whereNotNull('outcome')->orderByDesc('outcome_on'))
                ->when(in_array($show, ['wait', 'soon'], true), fn ($q) => $q->whereNull('outcome')->when($show === 'soon', fn ($w) => $w->where('urgent', 1))->orderByDesc('urgent')->orderByDesc('seen_on'))
                ->orderBy('campaign_people.id')->paginate(50)->appends($request->only('show', 'campaign'));
        }

        return view('campaigns.follow', ['list' => $list, 'show' => $show, 'keeper' => $keeper, 'only' => $only, 'business' => \App\Business::find($business_id), 'camps' => Campaign::forBusiness($business_id)->orderByDesc('id')->limit(60)->pluck('name', 'id'), 'who' => \App\User::forDropdown($business_id, false)]);
    }

    // ------------------------------------------------------------------ reception: somebody comes with a slip

    public function slip(Request $request)
    {
        $business_id = $this->open(Camp::mayReceive());
        $code = trim((string) $request->input('code'));
        $x = $code !== '' ? Camp::bySlip($business_id, $code) : null;
        $same = $x && $x[2] && ! $x[2]->contact_id && $x[2]->phone
            ? Contact::where('business_id', $business_id)->onlyPatients()->with('patientDetails')->where('mobile', 'like', '%'.substr(preg_replace('/\D/', '', $x[2]->phone), -8))->limit(6)->get() : collect();

        return view('campaigns.slip', ['code' => $code, 'x' => $x, 'same' => $same]);
    }

    public function arrive(Request $request)
    {
        $business_id = $this->open(Camp::mayReceive());

        return $this->answer(function (&$go) use ($business_id, $request) {
            $x = Camp::readSlip($business_id, $request->input('code'));
            if (! $x) {
                throw new \App\Utils\TheatreException(__('campaign.e_slip'));
            }
            $who = Camp::arrive($x[0], $x[1], $request->all(), auth()->user());
            $u = auth()->user();
            $go = url($u->can('visit.create') ? 'visits/create?contact_id='.$who->id : ($u->can('patient.view') ? 'patients/'.$who->id : 'campaigns/slip'));

            return __('campaign.ok_came', ['name' => $who->name]);
        });
    }

    // ------------------------------------------------------------------ papers and report

    public function printing($id)
    {
        $c = $this->campaign($id, Camp::mayEnter());
        abort_if((bool) $c->closed_at, 404);

        return view('campaigns.print', ['c' => $c]);
    }

    public function paper(Request $request, $id, $what)
    {
        $c = $this->campaign($id, Camp::mayEnter());
        abort_unless(isset(Camp::AT_ONCE[$what]), 404);
        $business = $this->language($request);
        $from = max(1, min(Camp::MAX_NUMBERS, (int) $request->input('from', 1)));
        $to = max($from, min(Camp::MAX_NUMBERS, $from + Camp::AT_ONCE[$what] - 1, (int) $request->input('to', $from)));
        $phone = optional(\App\BusinessLocation::where('business_id', $c->business_id)->where('is_active', 1)->orderBy('id')->first())->mobile;

        return view('campaigns.paper_'.$what, ['c' => $c, 'business' => $business, 'from' => $from, 'to' => $to, 'per' => $request->input('per') == 1 ? 1 : 2, 'phone' => $phone]);
    }

    public function report($id)
    {
        $c = $this->campaign($id, Camp::mayManage() || R::mayCount('hiv') || auth()->user()->can('registers.figures'))->load(['kits', 'lead']);

        return view('campaigns.report', $this->numbers($c));
    }

    public function reportPaper(Request $request, $id)
    {
        $c = $this->campaign($id, Camp::mayManage() || R::mayCount('hiv') || auth()->user()->can('registers.figures'))->load(['kits', 'lead']);
        $business = $this->language($request);

        return view('campaigns.paper_report', $this->numbers($c) + ['business' => $business]);
    }

    private function numbers(Campaign $c): array
    {
        $hiv = R::mayCount('hiv');

        return ['c' => $c, 'hiv' => $hiv, 'x' => Camp::figures($c, $hiv), 'balance' => Kits::balance($c, $hiv), 'value' => Kits::value($c)];
    }

    /** One line for each form, for Excel; no name. The HIV column only for those who keep that register. */
    public function lines($id)
    {
        $c = $this->campaign($id, Camp::mayManage());
        $l = Camp::lines($c, Camp::mayHiv());

        return response()->streamDownload(function () use ($l) {
            $o = fopen('php://output', 'w');
            fwrite($o, "\xEF\xBB\xBF");
            foreach ($l as $r) {
                fputcsv($o, $r, ';');
            }
            fclose($o);
        }, preg_replace('/[^A-Za-z0-9]+/', '-', $c->number).'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
