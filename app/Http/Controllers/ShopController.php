<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\OnlineShop;
use App\ShopOrder;
use App\Utils\Shop;
use App\Utils\ShopPay;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * PosInnova online shop, the staff's side: the orders (answer, prepare, ready, ring up) and, for the owner,
 * each branch's shop link, QR poster and Mobile Money (Fapshi) keys.
 */
class ShopController extends Controller
{
    private function bid()
    {
        return (int) request()->session()->get('user.business_id');
    }

    private function locs()
    {
        $p = auth()->user()->permitted_locations();

        return $p === 'all' ? null : array_map('intval', (array) $p);
    }

    private function order($id)
    {
        abort_unless(Shop::canHandle(), 403);
        $o = ShopOrder::where('business_id', $this->bid())->findOrFail((int) $id);
        $locs = $this->locs();
        abort_if($locs !== null && ! in_array((int) $o->location_id, $locs, true), 403);

        return $o;
    }

    // ------------------------------------------------------------------ orders

    const TABS = [
        'new' => ['new'],
        'preparing' => ['accepted'],
        'ready' => ['ready'],
        'done' => ['collected'],
        'closed' => ['declined', 'cancelled'],
    ];

    public function index(Request $request)
    {
        abort_unless(Shop::canHandle(), 403);
        $bid = $this->bid();
        $tab = array_key_exists($request->input('tab'), self::TABS) ? $request->input('tab') : 'new';
        $q = ShopOrder::where('business_id', $bid)->withCount('lines');
        if (($locs = $this->locs()) !== null) {
            $q->whereIn('location_id', $locs ?: [0]);
        }
        if ($request->filled('location_id')) {
            $q->where('location_id', (int) $request->input('location_id'));
        }
        $counts = [];
        foreach (self::TABS as $k => $st) {
            $counts[$k] = (clone $q)->whereIn('status', $st)->when(in_array($k, ['done', 'closed'], true), fn ($w) => $w->where('updated_at', '>', now()->subDays(30)))->count();
        }
        $search = trim((string) $request->input('q'));
        $list = (clone $q)->whereIn('status', self::TABS[$tab])
            ->when($search !== '', function ($w) use ($search) {
                $digits = preg_replace('/\D+/', '', $search);
                $w->where(function ($x) use ($search, $digits) {
                    $x->where('customer_name', 'like', '%'.$search.'%');
                    if ($digits !== '') {
                        $x->orWhere('number', (int) ltrim($digits, '0') ?: 0)->orWhere('wa', 'like', '%'.$digits.'%');
                    }
                });
            })
            ->orderBy(in_array($tab, ['done', 'closed'], true) ? 'updated_at' : 'id', in_array($tab, ['done', 'closed'], true) ? 'desc' : 'asc')
            ->paginate(30)->withQueryString();
        $shops = OnlineShop::where('business_id', $bid)->with('location')->get();
        $data = compact('tab', 'counts', 'list', 'shops', 'search');
        if ($request->ajax()) {
            return view('shop.admin.partials.order_list', $data);
        }

        return view('shop.admin.orders', $data);
    }

    public function show($id)
    {
        $o = $this->order($id);
        ShopPay::syncOrder($o);
        if (! $o->seen_at) {
            $o->forceFill(['seen_at' => now()])->save();
        }
        $o->load(['lines', 'shop', 'payments']);
        $stock = \App\Utils\Shop::liveItems($o->shop, $o->lines->pluck('variation_id')->all());
        $sale = $o->transaction_id ? \App\Transaction::where('business_id', $o->business_id)->find($o->transaction_id) : null;
        $branch = BusinessLocation::where('id', $o->location_id)->value('name');
        $before = ShopOrder::where('business_id', $o->business_id)->where('wa', $o->wa)->where('id', '<>', $o->id)->where('status', 'collected')->count();

        return view('shop.admin.show', compact('o', 'stock', 'sale', 'branch', 'before'));
    }

    private function back(ShopOrder $o, $err, $ok)
    {
        if (request()->ajax()) {
            return response()->json(['ok' => $err === null, 'message' => $err ?? $ok]);
        }

        return redirect()->to(url('online-shop/orders/'.$o->id))->with('status', ['success' => $err === null ? 1 : 0, 'msg' => $err ?? $ok]);
    }

    public function accept(Request $request, $id)
    {
        $o = $this->order($id);

        return $this->back($o, Shop::accept($o, (array) $request->input('given', []), $request->input('staff_note'), auth()->id()), __('shop.ok_accepted'));
    }

    public function decline(Request $request, $id)
    {
        $o = $this->order($id);

        return $this->back($o, Shop::decline($o, $request->input('reason'), auth()->id()), __('shop.ok_declined'));
    }

    public function ready($id)
    {
        $o = $this->order($id);

        return $this->back($o, Shop::ready($o), __('shop.ok_ready'));
    }

    public function cancel(Request $request, $id)
    {
        $o = $this->order($id);

        return $this->back($o, Shop::cancelByShop($o, $request->input('reason')), __('shop.ok_cancelled'));
    }

    public function refunded(Request $request, $id)
    {
        $o = $this->order($id);

        return $this->back($o, Shop::refunded($o, $request->input('ref')), __('shop.ok_refunded'));
    }

    /** "Ring up" on the POS: the cart, or why not. */
    public function cart(Request $request, $id)
    {
        $o = $this->order($id);
        abort_unless(auth()->user()->can('sell.create'), 403);
        ShopPay::syncOrder($o);
        $why = Shop::ringRefusal($o->business_id, $o->id, $o->location_id);
        if ($why !== null) {
            return response()->json(['ok' => false, 'message' => $why, 'location_id' => (int) $o->location_id]);
        }

        return response()->json(['ok' => true, 'cart' => Shop::forRingUp($o->fresh(['lines', 'shop']), auth()->id())]);
    }

    // ------------------------------------------------------------------ the owner's settings

    private function setUp()
    {
        abort_unless(Shop::canSetUp(), 403);
    }

    public function settings()
    {
        $this->setUp();
        $bid = $this->bid();
        $locations = BusinessLocation::where('business_id', $bid)->where('is_active', 1)->orderBy('id')->get();
        $shops = OnlineShop::where('business_id', $bid)->get()->keyBy('location_id');
        $pay_types = [];
        $guess = [];
        $util = new \App\Utils\Util();
        foreach ($locations as $loc) {
            $pay_types[$loc->id] = $util->payment_types($loc);
            $guess[$loc->id] = ChannelController::guessMobileMoney($pay_types[$loc->id]);
        }
        $counts = [];
        foreach ($shops as $s) {
            try {
                $counts[$s->id] = count(Shop::catalogue($s)['items']);
            } catch (\Throwable $e) {
                $counts[$s->id] = null;
            }
        }
        $eride = in_array('eride', (array) (session('business.enabled_modules') ?: []), true);
        $cats = \Illuminate\Support\Facades\DB::table('categories')->where('business_id', $bid)->whereNull('deleted_at')->where('category_type', 'product')
            ->where('parent_id', 0)->orderBy('name')->get(['id', 'name']);
        $blocked = \App\Utils\ChannelCatalog::blockedCategories($bid);
        $never = \Illuminate\Support\Facades\DB::table('channel_products as cp')->join('products as p', 'p.id', '=', 'cp.product_id')
            ->where('cp.business_id', $bid)->where('cp.never', 1)->orderBy('p.name')->get(['p.id', 'p.name', 'p.sku']);

        return view('shop.admin.settings', compact('locations', 'shops', 'pay_types', 'guess', 'counts', 'eride', 'cats', 'blocked', 'never'));
    }

    public function save(Request $request, $location_id)
    {
        $this->setUp();
        $bid = $this->bid();
        $s = Shop::forLocation($bid, (int) $location_id);
        $slug = Str::lower(trim((string) $request->input('slug', $s->slug)));
        if ($why = Shop::slugProblem($slug, $s->id)) {
            return redirect()->to(url('online-shop/settings').'#shop'.$s->location_id)->with('status', ['success' => 0, 'msg' => $why]);
        }
        $pay_online = $request->boolean('pay_online');
        $s->fill([
            'slug' => $slug,
            'is_active' => $request->boolean('is_active'),
            'paused' => $request->boolean('paused'),
            'catalogue' => $request->input('catalogue') === 'chosen' ? 'chosen' : 'all',
            'welcome' => Str::limit(trim((string) $request->input('welcome')), 300, '') ?: null,
            'pickup_note' => Str::limit(trim((string) $request->input('pickup_note')), 300, '') ?: null,
            'phone' => Str::limit(trim((string) $request->input('phone')), 30, '') ?: null,
            'show_low' => $request->boolean('show_low'),
            'max_open' => max(1, min(20, (int) $request->input('max_open', 3))),
            'pay_online' => $pay_online,
            'pay_method' => Str::limit((string) $request->input('pay_method'), 40, '') ?: null,
        ]);
        $user = trim((string) $request->input('fapshi_user'));
        $key = trim((string) $request->input('fapshi_key'));
        $keys_changed = false;
        if ($request->boolean('fapshi_forget')) {
            $s->fapshi = null;
            $s->fapshi_ok_at = null;
            $s->pay_online = false;
        } elseif ($user !== '' || $key !== '') {
            // a blank key keeps the one stored (it is never shown again)
            $old = (array) ($s->fapshi ?: []);
            $s->fapshi = ['api_user' => $user !== '' ? $user : ($old['api_user'] ?? ''), 'api_key' => $key !== '' ? $key : ($old['api_key'] ?? '')];
            $s->fapshi_ok_at = null;
            $keys_changed = true;
        }
        if (! $s->fapshi_code) {
            $s->fapshi_code = Str::lower(Str::random(20));
        }
        $s->save();
        Shop::forget($s);
        $msg = __('shop.ok_saved');
        if ($keys_changed || ($pay_online && ! $s->fapshi_ok_at && ! empty($s->fapshi))) {
            $t = ShopPay::test($s);
            $msg .= ' '.$t['message'];
            if (! $t['ok']) {
                return redirect()->to(url('online-shop/settings').'#shop'.$s->location_id)->with('status', ['success' => 0, 'msg' => $msg]);
            }
        }
        if ($pay_online && ! $s->fapshiReady()) {
            $msg .= ' '.__('shop.fp_needed');
        }

        return redirect()->to(url('online-shop/settings').'#shop'.$s->location_id)->with('status', ['success' => 1, 'msg' => $msg]);
    }

    public function testKeys($location_id)
    {
        $this->setUp();
        $s = OnlineShop::where('business_id', $this->bid())->where('location_id', (int) $location_id)->firstOrFail();
        $t = ShopPay::test($s);

        return redirect()->to(url('online-shop/settings').'#shop'.$s->location_id)->with('status', ['success' => $t['ok'] ? 1 : 0, 'msg' => $t['message']]);
    }

    /** What is never shown online (shared with E-Ride): whole categories, and single products. */
    private function forgetAll($bid)
    {
        foreach (OnlineShop::where('business_id', $bid)->get() as $s) {
            Shop::forget($s);
        }
    }

    public function hideCategories(Request $request)
    {
        $this->setUp();
        $bid = $this->bid();
        $ids = \Illuminate\Support\Facades\DB::table('categories')->where('business_id', $bid)->whereIn('id', array_map('intval', (array) $request->input('categories', [])))->pluck('id')->all();
        \Illuminate\Support\Facades\DB::transaction(function () use ($bid, $ids) {
            \Illuminate\Support\Facades\DB::table('channel_category_blocks')->where('business_id', $bid)->whereNotIn('category_id', $ids ?: [0])->delete();
            foreach ($ids as $id) {
                \Illuminate\Support\Facades\DB::table('channel_category_blocks')->insertOrIgnore(['business_id' => $bid, 'category_id' => $id, 'created_at' => now(), 'updated_at' => now()]);
            }
        });
        $this->forgetAll($bid);

        return redirect()->to(url('online-shop/settings').'#sp_hidden')->with('status', ['success' => 1, 'msg' => __('shop.ok_saved')]);
    }

    public function hideProduct(Request $request)
    {
        $this->setUp();
        $bid = $this->bid();
        $p = \App\Product::where('business_id', $bid)->findOrFail((int) $request->input('product_id'));
        $never = $request->boolean('never');
        $row = \App\ChannelProduct::firstOrNew(['business_id' => $bid, 'product_id' => $p->id]);
        $row->never = $never;
        if ($never) {
            $row->publish = false;
        }
        $row->save();
        $this->forgetAll($bid);
        if ($request->ajax()) {
            return response()->json(['ok' => true]);
        }

        return redirect()->to(url('online-shop/settings').'#sp_hidden')->with('status', ['success' => 1, 'msg' => __('shop.ok_saved')]);
    }

    public function findProducts(Request $request)
    {
        $this->setUp();
        $q = trim((string) $request->input('q'));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }
        $rows = \App\Product::where('business_id', $this->bid())->where(function ($w) use ($q) {
            $w->where('name', 'like', '%'.$q.'%')->orWhere('sku', 'like', $q.'%');
        })->orderBy('name')->limit(15)->get(['id', 'name', 'sku']);

        return response()->json($rows->map(fn ($r) => ['id' => $r->id, 'text' => $r->name.($r->sku ? ' ('.$r->sku.')' : '')]));
    }

    /** The QR poster for the shop's door and shelves (A4 / A5). */
    public function poster(Request $request, $location_id)
    {
        $this->setUp();
        $s = OnlineShop::where('business_id', $this->bid())->where('location_id', (int) $location_id)->firstOrFail();
        $business = \App\Business::find($s->business_id);
        $lang = in_array($request->input('lang'), ['en', 'fr', 'both'], true) ? $request->input('lang') : 'both';

        return view('shop.admin.poster', compact('s', 'business', 'lang'));
    }
}
