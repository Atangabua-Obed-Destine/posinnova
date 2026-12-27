<?php

namespace App\Http\Controllers;

use App\Contact;
use App\HallBooking;
use App\Utils\HallException;
use App\Utils\HallMoney;
use App\Utils\Halls;
use App\Utils\HallWhatsApp;
use App\Utils\Util;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PosInnova halls: the calendar, a new booking, its page (dates, extras, money, bill), its papers. Rules in App\Utils\Halls and HallMoney. */
class HallController extends HallBaseController
{
    const LISTS = ['next', 'waiting', 'past', 'cancelled'];

    // ------------------------------------------------------------------ the calendar and the lists

    public function index(Request $request)
    {
        $this->guard('halls.view', 'halls.book', 'halls.manage');
        $bid = $this->biz();
        try {
            $m = Carbon::createFromFormat('!Y-m', (string) $request->input('m', now()->format('Y-m')));
        } catch (\Throwable $e) {
            $m = now()->startOfMonth();
        }
        $halls = Halls::halls($bid);
        $hall = $halls->firstWhere('id', (int) $request->input('hall'));
        $from = $m->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
        $to = $m->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
        $days = [];
        foreach (HallBooking::where('business_id', $bid)->whereIn('status', Halls::KEEP)->when($hall, fn ($q) => $q->where('hall_id', $hall->id))
            ->where('starts_at', '<=', $to)->where('ends_at', '>=', $from)->with(['hall', 'contact', 'times'])->orderBy('starts_at')->get() as $b) {
            if ($b->status === 'held' && $b->hold_until && $b->hold_until->lte(now())) {
                continue; // ended a moment ago: the hour's work has not passed yet
            }
            $on = $b->status === 'closed' ? collect(range(0, max(0, (int) $b->days - 1)))->map(fn ($i) => $b->starts_at->copy()->addDays($i)) : $b->times->pluck('starts_at');
            foreach ($on as $d) {
                $days[$d->format('Y-m-d')][] = $b;
            }
        }
        $mine = fn () => HallBooking::where('business_id', $bid)->where('ends_at', '>=', now())->orderBy('starts_at');

        return view('halls.index', ['m' => $m, 'from' => $from, 'to' => $to, 'days' => $days, 'halls' => $halls, 'hall' => $hall, 'colors' => $this->colors($halls),
            'next' => $this->rows($mine()->where('status', 'confirmed')->limit(6)),
            'waiting' => $this->rows($mine()->whereIn('status', ['request', 'held'])->limit(12)),
            'ready' => $halls->contains(fn ($h) => $h->from() !== null), 'book' => auth()->user()->can('halls.book') || $this->manage(), 'manage' => $this->manage()]);
    }

    public function bookings(Request $request)
    {
        $this->guard('halls.view', 'halls.book', 'halls.manage');
        $tab = in_array($request->input('tab'), self::LISTS, true) ? $request->input('tab') : 'next';
        $say = trim((string) $request->input('q'));
        $q = HallBooking::where('business_id', $this->biz())->where('slot', '!=', 'closed');
        if ($say !== '') {
            $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $say).'%';
            $q->where(fn ($x) => $x->where('ref_no', 'like', $like)->orWhere('title', 'like', $like)->orWhere('phone', 'like', $like)
                ->orWhereHas('contact', fn ($c) => $c->where('name', 'like', $like)->orWhere('mobile', 'like', $like)))->orderByDesc('starts_at');
        } elseif ($tab === 'next') {
            $q->where('status', 'confirmed')->where('ends_at', '>=', now())->orderBy('starts_at');
        } elseif ($tab === 'waiting') {
            $q->whereIn('status', ['request', 'quote', 'held'])->where('ends_at', '>=', now())->orderByRaw("FIELD(status, 'request', 'held', 'quote')")->orderBy('starts_at');
        } elseif ($tab === 'past') {
            $q->where(fn ($x) => $x->where('status', 'done')->orWhere(fn ($y) => $y->whereIn('status', ['quote', 'request', 'held', 'confirmed'])->where('ends_at', '<', now())))->orderByDesc('starts_at');
        } else {
            $q->where('status', 'cancelled')->orderByDesc('cancelled_at');
        }
        $page = $q->with(['hall', 'contact'])->paginate(30)->withQueryString();
        $sums = HallMoney::sums($page->pluck('id')->all());

        return view('halls.bookings', ['tab' => $tab, 'q' => $say, 'page' => $page, 'money' => $page->getCollection()->mapWithKeys(fn ($b) => [$b->id => HallMoney::figures($b, $sums[$b->id])]),
            'book' => auth()->user()->can('halls.book') || $this->manage()]);
    }

    /** Bookings with their figures. */
    private function rows($q)
    {
        $list = $q->with(['hall', 'contact'])->get();
        $sums = HallMoney::sums($list->pluck('id')->all());

        return $list->map(fn ($b) => ['b' => $b, 'f' => HallMoney::figures($b, $sums[$b->id])]);
    }

    private function colors($halls): array
    {
        $c = ['#1d4ed8', '#be185d', '#0f766e', '#b45309', '#6d28d9', '#0e7490', '#4d7c0f', '#b91c1c'];

        return $halls->values()->mapWithKeys(fn ($h, $i) => [$h->id => $c[$i % count($c)]])->all();
    }

    // ------------------------------------------------------------------ a new booking

    public function create(Request $request)
    {
        $this->guard('halls.book', 'halls.manage');
        $bid = $this->biz();
        $same = $request->filled('copy') ? HallBooking::where('business_id', $bid)->where('slot', '!=', 'closed')->with(['contact', 'lines'])->find($request->input('copy')) : null;

        return view('halls.create', $this->form($bid) + ['same' => $same, 'date' => preg_match('/^\d{4}-\d\d-\d\d$/', (string) $request->input('date')) ? $request->input('date') : '',
            'hall_id' => (int) ($request->input('hall') ?: optional($same)->hall_id), 'methods' => (new Util())->payment_types(null, false, $bid)]);
    }

    private function form($bid): array
    {
        return ['s' => Halls::settings($bid), 'halls' => Halls::halls($bid), 'extras' => Halls::extras($bid)->filter(fn ($x) => (float) $x->price > 0)->values(), 'slots' => Halls::slots($bid), 'manage' => $this->manage()];
    }

    /** What the form shows while it is filled: each hall free or not, its price (JSON). */
    public function check(Request $request)
    {
        $this->guard('halls.book', 'halls.manage');
        $bid = $this->biz();
        try {
            $w = Halls::windows($bid, $request->input('date'), $request->input('slot'), $request->input('days', 1), $request->input('from'), $request->input('to'));
        } catch (HallException $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()]);
        }
        $out = [];
        foreach (Halls::halls($bid) as $h) {
            $c = Halls::clashes($h, $w, $request->input('except'))->first();
            $out[$h->id] = ['price' => Halls::price($h, $request->input('slot'), $w), 'free' => ! $c, 'by' => $c ? ($c->status === 'closed' ? __('halls.st_closed') : $c->name()).' · '.Halls::when($c) : null];
        }

        return response()->json(['ok' => true, 'halls' => $out, 'days' => count($w), 'past' => $w[0][1]->lt(now())]);
    }

    public function store(Request $request)
    {
        $this->guard('halls.book', 'halls.manage');
        $bid = $this->biz();
        $now = $this->num($request->input('pay_now')) ?: 0;

        return $this->attempt(fn () => DB::transaction(function () use ($request, $bid, $now) {
            $b = Halls::create($bid, $this->typed($request) + ['name' => $request->input('name'), 'mobile' => $request->input('mobile'), 'contact_id' => $this->contactId($request), 'source' => $request->input('source'),
                'as' => $request->input('as') === 'hold' ? 'hold' : 'quote', 'hold_until' => $request->input('hold_until'), 'extras' => $this->extrasTyped($request),
                'discount' => $this->num($request->input('discount')), 'discount_why' => $request->input('discount_why')], auth()->id(), $this->manage());

            return $now > 0 ? (new HallMoney())->take($b, $now, $request->input('method'), 'advance', null, auth()->id()) : $b;
        }), function ($b) {
            if ($b->status === 'confirmed') {
                HallWhatsApp::send($b, 'confirmed', auth()->id());
            }

            return __('halls.ok_'.$b->status, ['ref' => $b->ref_no]);
        }, fn ($b) => redirect()->action([self::class, 'show'], [$b->id]));
    }

    /** Somebody already known, picked in the list: only a customer of this business. */
    private function contactId(Request $request)
    {
        $id = (int) $request->input('contact_id');

        return $id && Contact::where('business_id', $this->biz())->whereIn('type', ['customer', 'both'])->where('id', $id)->exists() ? $id : null;
    }

    private function typed(Request $request): array
    {
        $d = $request->only(['hall_id', 'date', 'slot', 'days', 'from', 'to', 'event', 'title', 'guests', 'note', 'team_note', 'lang']);
        foreach (['price', 'caution'] as $k) {
            if ($request->has($k)) {
                $d[$k] = $this->num($request->input($k)) ?? '';
            }
        }

        return $d;
    }

    private function extrasTyped(Request $request): array
    {
        return array_map(fn ($v) => $this->num($v) ?: 0, (array) $request->input('extras', []));
    }

    /** Customers by name or number, for the box of the form (JSON). */
    public function people(Request $request)
    {
        $this->guard('halls.book', 'halls.manage');
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 3) {
            return response()->json([]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';

        return response()->json(Contact::where('business_id', $this->biz())->whereIn('type', ['customer', 'both'])->where('is_default', 0)->where('contact_status', 'active')
            ->where(fn ($x) => $x->where('name', 'like', $like)->orWhere('mobile', 'like', $like))->orderBy('name')->limit(8)->get(['id', 'name', 'mobile']));
    }

    // ------------------------------------------------------------------ the booking

    public function show($id)
    {
        $this->guard('halls.view', 'halls.book', 'halls.manage');
        $b = $this->booking($id);
        $bid = $this->biz();

        return view('halls.show', $this->form($bid) + ['b' => $b, 'f' => HallMoney::figures($b), 'lines' => $b->lines()->get(), 'moves' => (new HallMoney())->lines($b), 'bills' => HallMoney::bills($b),
            'events' => $b->events()->with('user')->limit(60)->get(), 'keep' => $b->open() ? HallMoney::keeps($b) : 0, 'methods' => (new Util())->payment_types(null, false, $bid),
            'book' => auth()->user()->can('halls.book') || $this->manage(), 'wa' => $b->contact_id ? collect(HallWhatsApp::KINDS)->mapWithKeys(fn ($k) => [$k => HallWhatsApp::link($b, $k)])->all() : [],
            'taken' => in_array($b->status, ['request', 'quote'], true) ? Halls::clashes($b->hall, $b->times->map(fn ($t) => [$t->starts_at, $t->ends_at])->all(), $b->id)->first() : null,
            'rooms' => \App\Utils\Hotel::enabled($bid) && auth()->user()->can('hotel.reservations')]);
    }

    public function update(Request $request, $id)
    {
        $this->guard('halls.book', 'halls.manage');

        return $this->attempt(fn () => Halls::change($this->booking($id), $this->typed($request), auth()->id(), $this->manage()), __('halls.ok_saved'));
    }

    public function extras(Request $request, $id)
    {
        $this->guard('halls.book', 'halls.manage');

        return $this->attempt(fn () => Halls::setExtras($this->booking($id), $this->extrasTyped($request), auth()->id()), __('halls.ok_saved'));
    }

    public function discount(Request $request, $id)
    {
        $this->guard('halls.manage');

        return $this->attempt(fn () => Halls::discount($this->booking($id), $this->num($request->input('amount')) ?: 0, $request->input('why'), auth()->id()), __('halls.ok_saved'));
    }

    public function quote($id)
    {
        $this->guard('halls.book', 'halls.manage');

        return $this->attempt(fn () => Halls::quote($this->booking($id), auth()->id()), fn ($b) => __('halls.ok_quote', ['ref' => $b->ref_no]));
    }

    public function hold(Request $request, $id)
    {
        $this->guard('halls.book', 'halls.manage');

        return $this->attempt(fn () => Halls::hold($this->booking($id), $request->input('until'), auth()->id()), fn ($b) => __('halls.ok_held', ['ref' => $b->ref_no]));
    }

    /** Without the advance: a manager, with a reason. */
    public function confirm(Request $request, $id)
    {
        $this->guard('halls.manage');

        return $this->attempt(function () use ($request, $id) {
            if (trim((string) $request->input('why')) === '') {
                throw new HallException(__('halls.e_why'));
            }

            return Halls::confirm($this->booking($id), $request->input('why'), auth()->id());
        }, function ($b) {
            HallWhatsApp::send($b, 'confirmed', auth()->id());

            return __('halls.ok_confirmed', ['ref' => $b->ref_no]);
        });
    }

    public function money(Request $request, $id)
    {
        $this->guard('halls.book', 'halls.manage');
        $b = $this->booking($id);
        $was = $b->status;

        return $this->attempt(fn () => (new HallMoney())->take($b, $this->num($request->input('amount')) ?: 0, $request->input('method'), $request->input('part'), $request->input('note'), auth()->id()), function ($b) use ($was) {
            if ($b->status === 'confirmed' && $was !== 'confirmed') {
                HallWhatsApp::send($b, 'confirmed', auth()->id());

                return __('halls.ok_confirmed', ['ref' => $b->ref_no]);
            }

            return __('halls.ok_money');
        });
    }

    public function back(Request $request, $id)
    {
        $this->guard('halls.book', 'halls.manage');

        return $this->attempt(fn () => (new HallMoney())->giveBack($this->booking($id), $this->num($request->input('amount')) ?: 0, $request->input('method'), $request->input('part'), $request->input('note'), auth()->id(), $this->manage()), __('halls.ok_back'));
    }

    public function bill($id)
    {
        $this->guard('halls.book', 'halls.manage');

        return $this->attempt(fn () => (new HallMoney())->bill($this->booking($id), auth()->id()), __('halls.ok_done'));
    }

    public function charge(Request $request, $id)
    {
        $this->guard('halls.book', 'halls.manage');

        return $this->attempt(fn () => (new HallMoney())->charge($this->booking($id), $request->input('name'), $this->num($request->input('amount')) ?: 0, $request->boolean('from_caution'), auth()->id()), __('halls.ok_charge'));
    }

    public function cancel(Request $request, $id)
    {
        $this->guard('halls.book', 'halls.manage');
        $b = $this->booking($id);
        if ($b->status === 'closed') { // the hall is for hire again
            $this->guard('halls.manage');

            return $this->attempt(fn () => (new HallMoney())->cancel($b, __('halls.ok_opened'), null, auth()->id(), true), __('halls.ok_opened'), fn () => redirect()->action([self::class, 'index']));
        }

        return $this->attempt(fn () => (new HallMoney())->cancel($b, $request->input('why'), $this->num($request->input('keep')), auth()->id(), $this->manage()), fn ($x) => __('halls.ok_cancelled', ['ref' => $x->ref_no]));
    }

    public function undo(Request $request, $id)
    {
        $this->guard('halls.manage');

        return $this->attempt(fn () => (new HallMoney())->undoBill($this->booking($id), $request->input('why'), auth()->id()), __('halls.ok_undone'));
    }

    /** The hall is not for hire on some days. */
    public function close(Request $request)
    {
        $this->guard('halls.manage');

        return $this->attempt(fn () => Halls::close($this->biz(), $request->input('hall_id'), $request->input('from'), $request->input('to'), $request->input('why'), auth()->id()), __('halls.ok_closed'));
    }

    /** quote and booking: for the customer, in their language; sheet: for the team, without the prices. */
    public function paper(Request $request, $id, $kind)
    {
        $this->guard('halls.view', 'halls.book', 'halls.manage');
        $b = $this->booking($id);
        abort_if(! $b->contact_id, 404);

        return self::paperView($b, $kind, $request->input('lang'));
    }

    public static function paperView(HallBooking $b, $kind, $lang = null, bool $public = false)
    {
        $lang = in_array($lang, ['en', 'fr'], true) ? $lang : ($kind === 'sheet' ? app()->getLocale() : $b->lang);
        $lang = $lang === 'fr' ? 'fr' : 'en';
        app()->setLocale($lang);
        $s = Halls::settings($b->business_id);
        $biz = \App\Business::find($b->business_id);

        return view('halls.paper', ['b' => $b, 'kind' => $kind, 'public' => $public, 'f' => HallMoney::figures($b), 'lines' => $b->lines()->where('kind', 'extra')->get(), 's' => $s, 'biz' => $biz, 'lang' => $lang,
            'loc' => \App\BusinessLocation::find($s['location_id']), 'terms' => trim((string) ($s['terms_'.$lang] ?: $s['terms_'.($lang === 'fr' ? 'en' : 'fr')])),
            'logo' => $biz->logo && is_file(public_path('uploads/business_logos/'.$biz->logo)) ? asset('uploads/business_logos/'.$biz->logo) : null]);
    }
}
