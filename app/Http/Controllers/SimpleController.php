<?php

namespace App\Http\Controllers;

use App\Transaction;
use App\Utils\Ai\BusinessAssistant;
use App\Utils\BusinessHost;
use App\Utils\PhoneShop;
use App\Utils\PlanLevel;
use App\Utils\SubscriptionPay;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;

/** PosInnova: the shop on a telephone (App\Utils\PhoneShop): one page, and short JSON answers for what is done on it. */
class SimpleController extends Controller
{
    private PhoneShop $shop;

    public function __construct(PhoneShop $shop)
    {
        $this->shop = $shop;
    }

    private function bid(): int
    {
        return (int) session('user.business_id');
    }

    private function guardShop(): void
    {
        abort_unless(PhoneShop::usable(auth()->user(), $this->bid()) && $this->shop->location(auth()->user(), $this->bid()), 403, 'Unauthorized action.');
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $bid = $this->bid();
        if (! PhoneShop::usable($user, $bid) || ! $this->shop->location($user, $bid)) {
            return redirect('/home?full=1');
        }
        Cookie::queue(Cookie::forget('pi_view'));
        try {
            PhoneShop::any($bid, $user->id);   // ready before the first sale
        } catch (\Throwable $e) {
            \Log::warning('Phone shop, getting ready: '.$e->getMessage());
        }
        $locs = $this->shop->locations($user, $bid);
        $methods = $this->shop->methods($bid, $this->shop->location($user, $bid));
        $can = fn ($p) => $user->can($p) ? 1 : 0;
        $boot = [
            'url' => url('/simple'), 'home' => url('/'), 'token' => csrf_token(), 'lang' => app()->getLocale() === 'fr' ? 'fr' : 'en',
            'shop' => (string) session('business.name'), 'cur' => session('currency.symbol') ?: 'FCFA', 'me' => $user->id, 'name' => (string) $user->first_name,
            'momo' => $methods['momo'] ? 1 : 0, 'locs' => count($locs) > 1 ? array_map(fn ($id, $n) => ['id' => $id, 'n' => $n], array_keys($locs), $locs) : [],
            'may' => [
                'sell' => $can('sell.create'), 'less' => $user->can('edit_product_discount_from_pos_screen') || $user->can('edit_product_price_from_pos_screen') ? 1 : 0,
                'paid' => $can('sell.payments'), 'spend' => \App\Utils\ExpenseAssistant::available($user, $bid) ? 1 : 0, 'buy' => \App\Utils\PurchaseAssistant::available($user, $bid) ? 1 : 0,
                'add' => $can('product.create'), 'edit' => $can('product.update'), 'cost' => $can('view_purchase_price'),
                'count' => \App\Utils\StockCheckAssistant::canCorrect($user) ? 1 : 0, 'helper' => $can('user.create'), 'ai' => BusinessAssistant::available($user, $bid) ? 1 : 0,
                'plan' => $user->can('superadmin.access_package_subscriptions') && PlanLevel::installed() ? 1 : 0,
            ],
            'plan' => $this->plan($user, $bid), 'note' => session('status.msg') ? ['ok' => (bool) session('status.success'), 'msg' => strip_tags((string) session('status.msg'))] : null,
            'W' => \Illuminate\Support\Arr::except(__('simple'), ['receipt_words', 'walk_in']), 'state' => $this->shop->state($user, $bid),
        ];

        return response()->view('simple.index', ['boot' => $boot])->header('Cache-Control', 'no-store');
    }

    /** The line about the subscription: its last days, or its end. */
    private function plan($user, $bid): ?array
    {
        try {
            if (! PlanLevel::installed()) {
                return null;
            }
            $st = SubscriptionPay::standing($bid);
            $pays = $user->can('superadmin.access_package_subscriptions');
            if ($st['ended']) {
                return ['ended' => 1, 'msg' => __($pays ? 'simple.plan_ended' : 'simple.plan_ended_helper'), 'go' => $pays ? 1 : 0];
            }
            $b = $pays ? SubscriptionPay::bubbleOn($user, $bid) : null;
            if (! empty($b['plan'])) {
                return ['ended' => 0, 'go' => 1, 'msg' => trans_choice($b['trial'] ? 'simple.plan_trial' : 'simple.plan_soon', max(0, (int) $st['days']), ['n' => max(0, (int) $st['days']), 'date' => $st['end']->format('d/m/Y')])];
            }
        } catch (\Throwable $e) {
            \Log::warning('Phone shop, plan: '.$e->getMessage());
        }

        return null;
    }

    /** The figures again; also gives a new key to a page left open for long. */
    public function data()
    {
        $this->guardShop();

        return response()->json(['ok' => true, 'token' => csrf_token(), 'state' => $this->shop->state(auth()->user(), $this->bid())])->header('Cache-Control', 'no-store');
    }

    public function find(Request $request)
    {
        $this->guardShop();

        return response()->json(['ok' => true, 'products' => $this->shop->products(auth()->user(), $this->bid(), $this->shop->location(auth()->user(), $this->bid()), (string) $request->input('q'))]);
    }

    public function week()
    {
        $this->guardShop();
        abort_unless(PhoneShop::boss(auth()->user()), 403, 'Unauthorized action.');

        return response()->json(['ok' => true, 'week' => $this->shop->week(auth()->user(), $this->bid(), $this->shop->location(auth()->user(), $this->bid()))]);
    }

    /** The receipt of one of the sales shown on the page. */
    public function receipt($id)
    {
        $this->guardShop();
        $user = auth()->user();
        $t = Transaction::where('business_id', $this->bid())->where('type', 'sell')->where('status', 'final')
            ->whereIn('location_id', array_keys($this->shop->locations($user, $this->bid())))
            ->when(! PhoneShop::boss($user), fn ($q) => $q->where('created_by', $user->id))->findOrFail($id);

        return response()->json($this->shop->sold($user, $t));
    }

    /** Did the sale with this key get through? (asked when the answer was lost) */
    public function status(Request $request)
    {
        $this->guardShop();
        $t = $this->shop->byKey($this->bid(), mb_substr((string) $request->input('key'), 0, 60));

        return response()->json($t && (int) $t->created_by === (int) auth()->id() ? $this->shop->sold(auth()->user(), $t) + ['state' => $this->shop->state(auth()->user(), $this->bid())] : ['ok' => false]);
    }

    /** Everything that is saved from the page: sale, spend, buy, paid, product, undo, helper. */
    public function save(Request $request, $what)
    {
        $this->guardShop();
        $user = auth()->user();
        $bid = $this->bid();
        $d = $request->except('_token');
        $do = [
            'sale' => fn () => $this->shop->sell($user, $bid, $d),
            'spend' => fn () => $this->shop->spend($user, $bid, $d),
            'buy' => fn () => $this->shop->buy($user, $bid, $d),
            'paid' => fn () => $this->shop->paid($user, $bid, $d),
            'product' => fn () => $this->shop->product($user, $bid, $d),
            'undo' => fn () => $this->shop->undo($user, $bid, (string) ($d['kind'] ?? ''), (int) ($d['id'] ?? 0)),
            'helper' => fn () => $this->shop->helper($user, $bid, $d),
        ][$what];
        $r = $what === 'sale' ? $do() : $this->once((string) ($d['key'] ?? ''), $do);   // a sale keeps its own key, with the sale
        if (! empty($r['ok'])) {
            $r['state'] = $this->shop->state($user, $bid);
        }

        return response()->json($r);
    }

    /** The same thing sent twice (the answer was lost, a second tap) is done once: the first answer is given again. */
    private function once(string $key, callable $do): array
    {
        if (! preg_match('/^[A-Za-z0-9-]{10,60}$/', $key)) {
            return ['ok' => false, 'msg' => __('simple.e_wrong')];
        }
        $k = 'pi_simple:'.auth()->id().':'.$key;
        if (! Cache::add($k, 'busy', now()->addMinutes(3))) {
            $had = Cache::get($k);

            return is_array($had) ? $had : ['ok' => false, 'busy' => true, 'msg' => __('simple.e_busy')];
        }
        try {
            $r = $do();
        } catch (\Throwable $e) {
            Cache::forget($k);
            throw $e;
        }
        if (! empty($r['ok'])) {
            Cache::put($k, $r, now()->addHours(6));
        } else {
            Cache::forget($k);
        }

        return $r;
    }

    public function lang(Request $request)
    {
        $lang = $request->input('lang') === 'fr' ? 'fr' : 'en';
        $user = auth()->user();
        $user->language = $lang;
        $user->save();
        session(['user.language' => $lang]);

        return response()->json(['ok' => true]);
    }

    public function place(Request $request)
    {
        $this->guardShop();
        $id = (int) $request->input('id');
        abort_unless(isset($this->shop->locations(auth()->user(), $this->bid())[$id]), 403, 'Unauthorized action.');
        session(['pi_simple_loc' => $id]);

        return response()->json(['ok' => true]);
    }

    /** "All the menus": the full version, for half a day; then the phone opens here again. */
    public function full(Request $request)
    {
        $to = (string) $request->input('to');
        $to = preg_match('#^[a-z0-9][a-z0-9/_-]*$#i', $to) ? $to : (auth()->user()->can('dashboard.data') || ! auth()->user()->can('sell.create') ? 'home' : 'pos/create');

        return redirect('/'.$to)->withCookie(cookie('pi_view', 'full', PhoneShop::FULL_FOR));
    }
}
