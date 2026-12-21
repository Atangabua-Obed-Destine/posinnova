<?php

namespace App\Http\Controllers;

use App\Business;
use App\OnlineShop;
use App\ShopOrder;
use App\Utils\BusinessHost;
use App\Utils\Shop;
use App\Utils\ShopPay;
use Illuminate\Http\Request;

/**
 * PosInnova online shop, the customer's side: /shop/{slug} (also the QR code in the shop). No account:
 * the order's own link (a long token) is how the customer follows it.
 */
class ShopPublicController extends Controller
{
    private function shop($slug)
    {
        $s = Shop::bySlug($slug);
        abort_unless($s, 404);
        $this->lang();

        return $s;
    }

    /** French unless the customer chose English (or the phone asks for English first). */
    private function lang($forced = null)
    {
        $lang = request()->input('lang');
        if (in_array($lang, ['en', 'fr'], true)) {
            session(['shop_lang' => $lang]);
        } else {
            $lang = session('shop_lang') ?: ($forced ?: (str_starts_with(strtolower((string) request()->header('Accept-Language')), 'en') ? 'en' : 'fr'));
        }
        app()->setLocale($lang);

        return $lang;
    }

    private function page($view, array $data)
    {
        return response()->view($view, $data)->header('Referrer-Policy', 'same-origin');
    }

    /** /shop on a business's own address: its shop (the first branch's when there are several). */
    public function home(Request $request)
    {
        $biz = BusinessHost::business($request);
        abort_unless($biz, 404);
        $shops = OnlineShop::where('business_id', $biz['id'])->where('is_active', 1)->orderBy('id')->get()->filter(fn ($s) => Shop::bySlug($s->slug));
        abort_if($shops->isEmpty(), 404);

        return redirect()->to(url('shop/'.$shops->first()->slug));
    }

    public function show($slug)
    {
        $s = $this->shop($slug);
        $business = Business::find($s->business_id);
        $location = $s->location;
        $others = OnlineShop::where('business_id', $s->business_id)->where('is_active', 1)->where('id', '<>', $s->id)->with('location')->get();

        return $this->page('shop.public.index', compact('s', 'business', 'location', 'others'));
    }

    public function items($slug)
    {
        $s = $this->shop($slug);

        return response()->json(Shop::catalogue($s))->header('Cache-Control', 'public, max-age=30');
    }

    public function img($slug, $variation)
    {
        $s = Shop::bySlug($slug);
        abort_unless($s, 404);
        $path = Shop::thumb($s, (int) $variation);
        abort_unless($path, 404);

        return response()->file($path, ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'public, max-age=604800']);
    }

    public function order(Request $request, $slug)
    {
        $s = $this->shop($slug);
        $lang = app()->getLocale();
        $res = Shop::place($s, $request->all(), $request->ip(), $lang);
        if (! $res['ok']) {
            return response()->json(['ok' => false, 'errors' => $res['errors'], 'problems' => $res['problems'] ?? []], 422);
        }
        $o = $res['order'];

        return response()->json(['ok' => true, 'number' => $o->number, 'token' => $o->token, 'url' => url('shop/'.$s->slug.'/o/'.$o->token)]);
    }

    private function myOrder($slug, $token)
    {
        $s = Shop::bySlug($slug) ?: OnlineShop::where('slug', (string) $slug)->first();
        abort_unless($s, 404);
        $o = ShopOrder::where('shop_id', $s->id)->where('token', (string) $token)->first();
        abort_unless($o, 404);
        $this->lang($o->lang);
        $o->setRelation('shop', $s);

        return $o;
    }

    public function track(Request $request, $slug, $token)
    {
        $o = $this->myOrder($slug, $token);
        if ($request->boolean('paid')) {
            ShopPay::syncOrder($o, true);   // back from the payment page: ask Fapshi now
        }
        $s = $o->shop;
        $business = Business::find($s->business_id);
        $lines = $o->lines;

        return $this->page('shop.public.track', ['o' => $o, 's' => $s, 'business' => $business, 'location' => $s->location, 'lines' => $lines, 'st' => Shop::statusFor($o)])
            ->header('X-Robots-Tag', 'noindex, nofollow');
    }

    public function status($slug, $token)
    {
        $o = $this->myOrder($slug, $token);
        ShopPay::syncOrder($o);

        return response()->json(Shop::statusFor($o));
    }

    public function cancel($slug, $token)
    {
        $o = $this->myOrder($slug, $token);
        $ok = Shop::cancelByCustomer($o);

        return redirect()->to(url('shop/'.$slug.'/o/'.$token))->with('shop_msg', $ok ? __('shop.t_cancelled_ok') : __('shop.t_cancel_no'));
    }

    public function pay($slug, $token)
    {
        $o = $this->myOrder($slug, $token);
        $res = ShopPay::start($o);
        if (! $res['ok']) {
            return redirect()->to(url('shop/'.$slug.'/o/'.$token))->with('shop_msg', $res['message']);
        }

        return redirect()->away($res['link']);
    }

    /** Fapshi's webhook (set in the business's Fapshi account). */
    public function webhook(Request $request, $code)
    {
        ShopPay::webhook($code, (array) $request->json()->all());

        return response()->json(['ok' => true]);
    }
}
