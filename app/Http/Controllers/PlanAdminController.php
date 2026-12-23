<?php

namespace App\Http\Controllers;

use App\Business;
use App\PlanQuote;
use App\PlanRequest;
use App\System;
use App\Utils\BusinessTypes;
use App\Utils\ModuleUtil;
use App\Utils\PlanLevel;
use App\Utils\PlanQuoteException;
use App\Utils\PlanQuotes;
use App\Utils\SubscriptionPay;
use Illuminate\Http\Request;

/**
 * PosInnova, administrator: the people who ask for Business Plus, their quotations, what they paid, setting them up and
 * starting the plan (App\Utils\PlanQuotes); and the switch that makes the landing page the front page.
 */
class PlanAdminController extends Controller
{
    const TABS = ['open', 'new', 'quoted', 'won', 'live', 'lost', 'all'];

    public function index(Request $request)
    {
        $show = in_array($request->input('show'), self::TABS, true) ? $request->input('show') : 'open';
        $rows = PlanRequest::with(['quotes.payments', 'business:id,name'])->orderByDesc('id');
        if ($show === 'open') {
            $rows->whereIn('status', ['new', 'talking', 'quoted', 'won']);
        } elseif ($show === 'new') {
            $rows->whereIn('status', ['new', 'talking']);
        } elseif ($show !== 'all') {
            $rows->where('status', $show);
        }
        if (($find = trim((string) $request->input('q'))) !== '') {
            $rows->where(fn ($w) => $w->where('name', 'like', "%$find%")->orWhere('person', 'like', "%$find%")->orWhere('phone', 'like', "%$find%")
                ->orWhereHas('quotes', fn ($x) => $x->where('number', 'like', "%$find%")));
        }

        return view('plans.index', ['rows' => $rows->paginate(25)->withQueryString(), 'show' => $show, 'find' => $find, 'waiting' => PlanQuotes::waiting(),
            'landing' => PlanController::landingOn(), 'lite' => PlanController::liteOffer(),
            'open_free' => SubscriptionPay::publicPlans()->filter(fn ($p) => (float) $p->price <= 0)->values()]);
    }

    public function create()
    {
        return view('plans.create');
    }

    /** Someone who called or came to the office. */
    public function store(Request $request)
    {
        $d = $request->validate(['name' => 'required|string|max:150', 'person' => 'required|string|max:100', 'phone' => 'required|string|max:30', 'email' => 'nullable|email|max:150', 'city' => 'nullable|string|max:100',
            'business_type' => 'required|string|max:20', 'branches' => 'nullable|integer|min:1|max:999', 'users' => 'nullable|integer|min:1|max:9999', 'needs' => 'nullable|array', 'message' => 'nullable|string|max:2000', 'lang' => 'required|in:en,fr']);
        $r = PlanQuotes::ask($d, $d['lang'], 'admin');
        $r->update(['status' => $r->status === 'new' ? 'talking' : $r->status, 'seen_at' => now()]);

        return redirect()->action([self::class, 'show'], [$r->id]);
    }

    public function show(Request $request, $id)
    {
        $r = PlanRequest::with(['quotes.payments', 'quotes.subscription', 'business'])->findOrFail($id);
        if ($r->status === 'new') {
            $r->update(['status' => 'talking', 'seen_at' => now()]);   // seen: it leaves the bubble
        }
        $q = $r->quotes->first(fn ($x) => $x->status === 'accepted') ?: $r->quotes->first();

        return view('plans.show', ['r' => $r, 'q' => $q, 'modules' => $this->plusModules(), 'unused' => $r->business_id ? PlanQuotes::unusedLite($r->business_id) : 0,
            'matches' => $q && $q->status === 'accepted' && ! $r->business_id ? $this->matches($r) : collect()]);
    }

    /** Businesses this could be: created since the request, or with the same name. */
    private function matches(PlanRequest $r)
    {
        return Business::where(fn ($w) => $w->where('created_at', '>=', $r->created_at)->orWhere('name', 'like', '%'.$r->name.'%'))->orderByDesc('id')->limit(30)->get(['id', 'name', 'created_at']);
    }

    private function plusModules(): array
    {
        return array_map(fn ($m) => $m['name'], array_intersect_key((new ModuleUtil())->availableModules(), array_flip(PlanLevel::PLUS_MODULES)));
    }

    public function update(Request $request, $id)
    {
        $r = PlanRequest::findOrFail($id);
        $d = ['notes' => mb_substr(trim((string) $request->input('notes')), 0, 4000) ?: null];
        if ($request->input('to') === 'lost' && ! in_array($r->status, ['won', 'live'], true)) {
            $d['status'] = 'lost';
        } elseif ($request->input('to') === 'talking' && $r->status === 'lost') {
            $d['status'] = $r->quotes()->where('status', 'sent')->exists() ? 'quoted' : 'talking';
        }
        $r->update($d);

        return back()->with('status', ['success' => 1, 'msg' => __('plans.saved')]);
    }

    // ------------------------------------------------------------------ writing the quotation

    public function quoteForm($id, $quote = null)
    {
        $r = PlanRequest::with('business')->findOrFail($id);
        $q = $quote ? PlanQuote::where('request_id', $r->id)->findOrFail($quote) : null;
        if ($q && ! in_array($q->status, ['draft', 'sent'], true)) {
            return redirect()->action([self::class, 'show'], [$r->id])->with('status', ['success' => 0, 'msg' => __('plans.q_locked')]);
        }

        return view('plans.quote', ['r' => $r, 'q' => $q, 'modules' => $this->plusModules(), 'start' => $q ? null : $this->starting($r), 'unused' => $r->business_id ? PlanQuotes::unusedLite($r->business_id) : 0]);
    }

    /** A new quotation begins with the lines and prices of the last one written, and what this client asked for. */
    private function starting(PlanRequest $r): array
    {
        $last = PlanQuote::orderByDesc('id')->first();
        $t = fn ($k) => __('plans.line_'.$k, [], $r->lang);
        $lines = $last && $last->lang === $r->lang ? array_map(fn ($l) => ['price' => $l['price']] + $l, $last->lines)
            : [['what' => $t('setup'), 'qty' => 1, 'price' => 0, 'every' => 'once'], ['what' => $t('training'), 'qty' => 1, 'price' => 0, 'every' => 'once'], ['what' => $t('year'), 'qty' => 1, 'price' => 0, 'every' => 'period']];
        $need = (array) $r->needs;
        $mods = array_values(array_intersect(PlanLevel::PLUS_MODULES, array_merge($need, BusinessTypes::EXTRA_MODULES[BusinessTypes::clean($r->business_type)] ?? [])));

        return ['lines' => $lines, 'modules' => $mods, 'interval' => $last ? $last->interval : 'years', 'copied' => (bool) ($last && $last->lang === $r->lang)];
    }

    public function quoteSave(Request $request, $id, $quote = null)
    {
        $r = PlanRequest::findOrFail($id);
        $q = $quote ? PlanQuote::where('request_id', $r->id)->findOrFail($quote) : null;
        try {
            $q = PlanQuotes::write($r, $request->all(), auth()->user(), $q);
            if ($request->input('then') === 'send') {
                PlanQuotes::send($q);
            }
        } catch (PlanQuoteException $e) {
            return back()->withInput()->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
        }

        return redirect()->action([self::class, 'show'], [$r->id])->with('status', ['success' => 1, 'msg' => __($q->status === 'sent' ? 'plans.q_ready' : 'plans.saved')]);
    }

    public function quoteDelete($id, $quote)
    {
        PlanQuote::where('request_id', $id)->where('status', 'draft')->findOrFail($quote)->delete();

        return back()->with('status', ['success' => 1, 'msg' => __('plans.q_deleted')]);
    }

    // ------------------------------------------------------------------ after the yes

    public function pay(Request $request, $id, $quote)
    {
        $q = PlanQuote::where('request_id', $id)->findOrFail($quote);
        try {
            PlanQuotes::payByHand($q, PlanQuotes::num($request->input('amount')), (string) $request->input('medium'), $request->input('note'), auth()->user());
        } catch (PlanQuoteException $e) {
            return back()->withInput()->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => __('plans.pay_saved')]);
    }

    /** The business was made by hand: this request is about it. */
    public function link(Request $request, $id)
    {
        $r = PlanRequest::findOrFail($id);
        $b = Business::findOrFail((int) $request->input('business_id'));
        abort_if($r->status === 'live', 404);
        $r->update(['business_id' => $b->id]);

        return back()->with('status', ['success' => 1, 'msg' => __('plans.linked', ['name' => $b->name])]);
    }

    public function unlink($id)
    {
        $r = PlanRequest::where('status', '!=', 'live')->findOrFail($id);
        $r->update(['business_id' => null]);

        return back();
    }

    public function start($id, $quote)
    {
        $r = PlanRequest::with('business')->findOrFail($id);
        $q = PlanQuote::where('request_id', $r->id)->findOrFail($quote);
        if (! $r->business) {
            return back()->with('status', ['success' => 0, 'msg' => __('plans.start_no_business')]);
        }
        try {
            PlanQuotes::start($q, $r->business, auth()->user());
        } catch (PlanQuoteException $e) {
            return back()->with('status', ['success' => 0, 'msg' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => __('plans.started', ['name' => $r->business->name])]);
    }

    // ------------------------------------------------------------------ the site

    public function landing(Request $request)
    {
        System::addProperty(PlanController::LANDING, $request->boolean('on') ? 1 : 0);

        return back()->with('status', ['success' => 1, 'msg' => __($request->boolean('on') ? 'plans.landing_on' : 'plans.landing_off')]);
    }
}
