<?php

namespace App\Utils;

use App\Business;
use App\BusinessLocation;
use App\ChannelLink;
use App\Contact;
use App\OnlineShop;
use App\ShopOrder;
use App\ShopOrderLine;
use App\Transaction;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PosInnova online shop (module `shop`): a branch's products at /shop/{slug} and on a QR code in the shop,
 * for businesses not on E-Ride yet. The same product choices as E-Ride (ChannelCatalog), so moving to
 * E-Ride later changes nothing for the staff.
 *
 *  - The customer finds products (search first, categories), fills a basket and sends it with a name and a
 *    WhatsApp number: no account. Prices are taken from the catalogue again on the server, never from the
 *    phone. Stock is not held: the shop checks the shelf.
 *  - The shop accepts first (it may give less of an item, or none), or declines with a reason.
 *  - Then the customer pays: Mobile Money into the business's own Fapshi account (ShopPay), or at the counter.
 *  - "Ring up" fills the POS cart like an E-Ride order; the saved sale closes the order (collected).
 *  - Pickup only.
 */
class Shop
{
    const MODULE = 'shop';

    // ------------------------------------------------------------------ switching on

    /** The module, read from the database (the session copy can be old). */
    public static function moduleOn($business_id)
    {
        $m = DB::table('business')->where('id', $business_id)->value('enabled_modules');
        $m = is_array($m) ? $m : (json_decode((string) $m, true) ?: []);

        return in_array(self::MODULE, $m, true);
    }

    /** For menus and pages: the module in this session. */
    public static function on()
    {
        return in_array(self::MODULE, (array) (session('business.enabled_modules') ?: []), true);
    }

    public static function canHandle($user = null)
    {
        $user = $user ?: auth()->user();

        return $user && self::on() && ($user->can('shop.orders') || $user->can('superadmin'));
    }

    public static function canSetUp($user = null)
    {
        $user = $user ?: auth()->user();

        return $user && self::on() && $user->can('business_settings.access');
    }

    /** The shop of a public link: switched on, module on, business active. */
    public static function bySlug($slug)
    {
        $s = OnlineShop::where('slug', (string) $slug)->first();
        if (! $s || ! $s->is_active || ! self::moduleOn($s->business_id)) {
            return null;
        }
        if (! DB::table('business')->where('id', $s->business_id)->value('is_active')) {
            return null;
        }
        if (! BusinessLocation::where('id', $s->location_id)->where('business_id', $s->business_id)->where('is_active', 1)->exists()) {
            return null;
        }

        return $s;
    }

    /** The branch's shop row, made (switched off) when first needed. */
    public static function forLocation($business_id, $location_id)
    {
        $s = OnlineShop::where('business_id', $business_id)->where('location_id', $location_id)->first();
        if ($s) {
            return $s;
        }
        $loc = BusinessLocation::where('business_id', $business_id)->findOrFail($location_id);

        return OnlineShop::create([
            'business_id' => $business_id, 'location_id' => $loc->id, 'slug' => self::freeSlug($business_id, $loc),
            'is_active' => false, 'catalogue' => 'all', 'phone' => $loc->mobile ?: null,
        ]);
    }

    /** The business's web name; a second branch adds its own name. */
    public static function freeSlug($business_id, $loc, $wish = null)
    {
        $b = Business::find($business_id);
        $base = Str::slug((string) ($wish ?: ($b->slug ?: $b->name)));
        if ($wish === null && OnlineShop::where('business_id', $business_id)->exists()) {
            $base = Str::slug(($b->slug ?: $b->name).' '.$loc->name);
        }
        $base = substr($base !== '' ? $base : 'shop', 0, 50);
        $slug = $base;
        $n = 2;
        while (OnlineShop::where('slug', $slug)->exists() || in_array($slug, ['o', 'img', 'items'], true)) {
            $slug = $base.'-'.$n++;
        }

        return $slug;
    }

    /** A web name the owner typed: letters, digits and dashes, not taken by another shop. */
    public static function slugProblem($slug, $shop_id)
    {
        if (! preg_match('/^[a-z0-9](?:[a-z0-9-]{1,48}[a-z0-9])$/', $slug)) {
            return __('shop.err_slug');
        }
        if (OnlineShop::where('slug', $slug)->where('id', '<>', $shop_id)->exists()) {
            return __('shop.err_slug_taken');
        }

        return null;
    }

    // ------------------------------------------------------------------ the catalogue

    /** The ChannelCatalog view of the branch (no E-Ride link needed). */
    private static function pseudoLink(OnlineShop $s)
    {
        $l = new ChannelLink();
        $l->business_id = $s->business_id;
        $l->location_id = $s->location_id;

        return $l;
    }

    public static function forget(OnlineShop $s)
    {
        Cache::forget('shop_cat_'.$s->id);
    }

    /**
     * What the customer's phone gets: [items, categories]. Kept a minute (a busy shop does not rebuild it
     * for every customer). An item: i variation, n name, u unit, p price, c category, s stock (o ok, l low,
     * x out), m picture version ('' = none).
     */
    public static function catalogue(OnlineShop $s)
    {
        return Cache::remember('shop_cat_'.$s->id, 60, function () use ($s) {
            $items = ChannelCatalog::items(self::pseudoLink($s), null, $s->catalogue !== 'chosen');
            $pics = DB::table('products')->whereIn('id', array_unique(array_column($items, 'product_id')) ?: [0])
                ->whereNotNull('image')->where('image', '<>', '')->pluck('image', 'id')->all();
            $out = [];
            $cats = [];
            foreach ($items as $it) {
                if ($it['price'] <= 0) {
                    continue;   // no price, nothing to order
                }
                $name = $it['name'].($it['variation_name'] ? ' — '.$it['variation_name'] : '');
                $state = 'o';
                if ($it['track_stock']) {
                    $q = (float) $it['qty_available'];
                    $low = max((float) $it['low_stock_threshold'], 3.0);
                    $state = $q <= 0 ? 'x' : ($s->show_low && $q <= $low ? 'l' : 'o');
                }
                $cat = $it['category'];
                if ($cat) {
                    $cats[$cat['id']] = $cat['name'];
                }
                $pic = $pics[$it['product_id']] ?? null;
                $out[] = [
                    'i' => $it['variation_id'], 'n' => $name, 'u' => (string) $it['unit'], 'p' => $it['price'],
                    'c' => $cat ? $cat['id'] : 0, 's' => $state, 'k' => (string) $it['sku'],
                    'm' => $pic ? substr(md5($pic), 0, 8) : '',
                ];
            }
            usort($out, fn ($a, $b) => strcasecmp($a['n'], $b['n']));
            asort($cats, SORT_NATURAL | SORT_FLAG_CASE);
            $c = [];
            foreach ($cats as $id => $n) {
                $c[] = ['i' => (int) $id, 'n' => $n];
            }

            return ['items' => $out, 'cats' => $c, 'at' => now()->toIso8601String()];
        });
    }

    /** One item as it is sold now (not cached): price, unit, stock. Null when not on the shop. */
    public static function liveItems(OnlineShop $s, array $vids)
    {
        return ChannelCatalog::items(self::pseudoLink($s), $vids, $s->catalogue !== 'chosen');
    }

    /** A small picture of the product (320 px, kept in storage/app/shop_thumbs). Null when it has none. */
    public static function thumb(OnlineShop $s, $variation_id)
    {
        $file = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $s->business_id)->where('v.id', (int) $variation_id)->value('p.image');
        if (! $file) {
            return null;
        }
        $src = public_path('uploads/'.config('constants.product_img_path', 'img').'/'.$file);
        if (! is_file($src)) {
            return null;
        }
        $dir = storage_path('app/shop_thumbs');
        $out = $dir.'/'.md5($src.'|'.filesize($src).'|'.filemtime($src)).'.jpg';
        if (is_file($out)) {
            return $out;
        }
        if (! is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $info = @getimagesize($src);
        if (! $info || ! function_exists('imagecreatetruecolor') || ! in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP, IMAGETYPE_GIF], true)) {
            return null;
        }
        $img = match ($info[2]) {
            IMAGETYPE_PNG => @imagecreatefrompng($src),
            IMAGETYPE_WEBP => @imagecreatefromwebp($src),
            IMAGETYPE_GIF => @imagecreatefromgif($src),
            default => @imagecreatefromjpeg($src),
        };
        if (! $img) {
            return null;
        }
        $scale = min(1, 320 / max($info[0], $info[1]));
        $w = max(1, (int) round($info[0] * $scale));
        $h = max(1, (int) round($info[1] * $scale));
        $dst = imagecreatetruecolor($w, $h);
        imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
        imagecopyresampled($dst, $img, 0, 0, 0, 0, $w, $h, $info[0], $info[1]);
        imagejpeg($dst, $out, 78);
        imagedestroy($img);
        imagedestroy($dst);

        return $out;
    }

    // ------------------------------------------------------------------ the customer orders

    /**
     * A basket sent from the shop page. $in: name, phone, note, items [[i => variation, q => qty]], website (trap).
     *
     * @return array{ok:bool, order?:ShopOrder, errors?:array, problems?:array}
     */
    public static function place(OnlineShop $s, array $in, $ip = null, $lang = 'fr')
    {
        if (trim((string) ($in['website'] ?? '')) !== '') {
            return ['ok' => false, 'errors' => [__('shop.err_generic')]];   // a robot filled the hidden field
        }
        if ($s->paused) {
            return ['ok' => false, 'errors' => [__('shop.err_paused')]];
        }
        $errors = [];
        $name = trim(preg_replace('/\s+/', ' ', strip_tags((string) ($in['name'] ?? ''))));
        $phone = trim((string) ($in['phone'] ?? ''));
        $note = trim(strip_tags((string) ($in['note'] ?? '')));
        if (mb_strlen($name) < 2 || mb_strlen($name) > 120) {
            $errors['name'] = __('shop.err_name');
        }
        $wa = ClinicWhatsApp::waNumber($s->business_id, $phone);
        if (! $wa || strlen($wa) > 15) {
            $errors['phone'] = __('shop.err_phone');
        }
        if (mb_strlen($note) > 500) {
            $errors['note'] = __('shop.err_note');
        }
        $want = [];
        foreach ((array) ($in['items'] ?? []) as $row) {
            $vid = (int) ($row['i'] ?? 0);
            $q = (float) str_replace(',', '.', (string) ($row['q'] ?? 0));
            if ($vid > 0 && $q > 0) {
                $want[$vid] = min(999, ($want[$vid] ?? 0) + $q);
            }
        }
        if (! $want) {
            $errors['items'] = __('shop.err_empty');
        } elseif (count($want) > 100) {
            $errors['items'] = __('shop.err_too_many');
        }
        if ($errors) {
            return ['ok' => false, 'errors' => $errors];
        }
        $open = ShopOrder::where('shop_id', $s->id)->where('wa', $wa)->whereIn('status', ShopOrder::OPEN)->count();
        if ($open >= max(1, (int) $s->max_open)) {
            return ['ok' => false, 'errors' => ['phone' => __('shop.err_open_orders', ['n' => $open])]];
        }

        // Prices and stock as they are now, from the server.
        $live = self::liveItems($s, array_keys($want));
        $problems = [];
        $lines = [];
        foreach ($want as $vid => $q) {
            $it = $live[$vid] ?? null;
            if (! $it || $it['price'] <= 0) {
                $problems[] = ['i' => $vid, 'why' => 'gone'];

                continue;
            }
            $name_l = $it['name'].($it['variation_name'] ? ' — '.$it['variation_name'] : '');
            if ($it['track_stock'] && (float) $it['qty_available'] <= 0) {
                $problems[] = ['i' => $vid, 'why' => 'out', 'n' => $name_l];

                continue;
            }
            if ($it['track_stock'] && $q > (float) $it['qty_available']) {
                $problems[] = ['i' => $vid, 'why' => 'few', 'n' => $name_l, 'left' => (float) floor((float) $it['qty_available'])];

                continue;
            }
            $unit_id = (int) $it['unit_id'];
            $base_unit = (int) DB::table('products')->where('id', $it['product_id'])->value('unit_id');
            $lines[] = [
                'variation_id' => $vid, 'product_id' => $it['product_id'], 'name' => Str::limit($name_l, 250, ''),
                'unit_id' => $unit_id ?: null, 'unit' => $it['unit'] ? Str::limit($it['unit'], 60, '') : null,
                'sub_unit_id' => ($unit_id && $unit_id !== $base_unit) ? $unit_id : null,
                'qty' => $q, 'price' => (float) $it['price'],
            ];
        }
        if ($problems) {
            return ['ok' => false, 'errors' => ['items' => __('shop.err_changed')], 'problems' => $problems];
        }

        $order = DB::transaction(function () use ($s, $name, $phone, $wa, $note, $lines, $ip, $lang) {
            $shop = OnlineShop::where('id', $s->id)->lockForUpdate()->first();
            $number = (int) $shop->next_number;
            $shop->next_number = $number + 1;
            $shop->save();
            $o = ShopOrder::create([
                'business_id' => $s->business_id, 'shop_id' => $s->id, 'location_id' => $s->location_id, 'number' => $number,
                'token' => Str::random(40), 'customer_name' => $name, 'phone' => Str::limit($phone, 30, ''), 'wa' => $wa,
                'note' => $note !== '' ? $note : null, 'lang' => in_array($lang, ['en', 'fr'], true) ? $lang : 'fr', 'status' => 'new', 'pay_status' => 'unpaid',
                'items_total' => array_sum(array_map(fn ($l) => round($l['qty'] * $l['price']), $lines)), 'ip' => $ip,
            ]);
            foreach ($lines as $l) {
                ShopOrderLine::create($l + ['order_id' => $o->id]);
            }

            return $o;
        });

        return ['ok' => true, 'order' => $order];
    }

    /** The customer takes the order back: before the shop answers, or after while nothing was paid. */
    public static function cancelByCustomer(ShopOrder $o)
    {
        if (! $o->isOpen() || $o->pay_status !== 'unpaid' || ShopPay::busy($o)) {
            return false;
        }
        $o->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by_customer' => true])->save();

        return true;
    }

    // ------------------------------------------------------------------ the shop answers

    /**
     * Accept: $given = [line_id => quantity the shop gives] (missing = all asked; 0 = none).
     *
     * @return string|null why not
     */
    public static function accept(ShopOrder $o, array $given, $note, $user_id)
    {
        if ($o->status !== 'new') {
            return __('shop.err_not_new');
        }
        $total = 0;
        $sum = 0;
        foreach ($o->lines as $l) {
            $g = array_key_exists($l->id, $given) ? (float) str_replace(',', '.', (string) $given[$l->id]) : (float) $l->qty;
            $sum += round(max(0, min((float) $l->qty, $g)) * (float) $l->price);
        }
        if ($sum <= 0) {
            return __('shop.err_nothing_given');
        }
        DB::transaction(function () use ($o, $given, $note, $user_id, &$total) {
            foreach ($o->lines as $l) {
                $g = array_key_exists($l->id, $given) ? (float) str_replace(',', '.', (string) $given[$l->id]) : (float) $l->qty;
                $g = max(0, min((float) $l->qty, $g));
                $l->forceFill(['qty_given' => $g])->save();
                $total += round($g * (float) $l->price);
            }
            $o->forceFill([
                'status' => 'accepted', 'total' => $total, 'accepted_by' => $user_id, 'accepted_at' => now(),
                'staff_note' => trim((string) $note) !== '' ? Str::limit(trim(strip_tags((string) $note)), 300, '') : null,
                'seen_at' => $o->seen_at ?: now(),
            ])->save();
        });

        return null;
    }

    public static function decline(ShopOrder $o, $reason, $user_id)
    {
        if ($o->status !== 'new') {
            return __('shop.err_not_new');
        }
        $reason = trim(strip_tags((string) $reason));
        if ($reason === '') {
            return __('shop.err_reason');
        }
        $o->forceFill(['status' => 'declined', 'declined_at' => now(), 'decline_reason' => Str::limit($reason, 300, ''), 'accepted_by' => $user_id, 'seen_at' => $o->seen_at ?: now()])->save();

        return null;
    }

    public static function ready(ShopOrder $o)
    {
        if ($o->status !== 'accepted') {
            return __('shop.err_state');
        }
        $o->forceFill(['status' => 'ready', 'ready_at' => now()])->save();

        return null;
    }

    /** The shop stops an accepted order (the customer never came, …). Money paid becomes money to send back. */
    public static function cancelByShop(ShopOrder $o, $reason)
    {
        if (! in_array($o->status, ['accepted', 'ready'], true)) {
            return __('shop.err_state');
        }
        $reason = trim(strip_tags((string) $reason));
        if ($reason === '') {
            return __('shop.err_reason');
        }
        $o->forceFill([
            'status' => 'cancelled', 'cancelled_at' => now(), 'decline_reason' => Str::limit($reason, 300, ''),
            'pay_status' => $o->pay_status === 'paid' ? 'refund_due' : $o->pay_status,
        ])->save();

        return null;
    }

    public static function refunded(ShopOrder $o, $ref)
    {
        if ($o->pay_status !== 'refund_due') {
            return __('shop.err_state');
        }
        $o->forceFill(['pay_status' => 'refunded', 'refunded_at' => now(), 'refund_ref' => Str::limit(trim(strip_tags((string) $ref)), 80, '') ?: null])->save();

        return null;
    }

    // ------------------------------------------------------------------ the till

    /** Why this order cannot go on a sale at this location (null = it can). */
    public static function ringRefusal($business_id, $order_id, $location_id)
    {
        $o = ShopOrder::where('business_id', $business_id)->find((int) $order_id);
        if (! $o) {
            return __('shop.err_no_order');
        }
        if ($o->transaction_id || $o->status === 'collected') {
            return __('shop.err_rung', ['n' => $o->number]);
        }
        if (! in_array($o->status, ['accepted', 'ready'], true)) {
            return __('shop.err_ring_state', ['n' => $o->number]);
        }
        if ((int) $o->location_id !== (int) $location_id) {
            return __('shop.err_other_branch', ['branch' => (string) BusinessLocation::where('id', $o->location_id)->value('name')]);
        }

        return null;
    }

    /** The customer as a contact: found by phone, else made (named, with the WhatsApp number). */
    public static function contactFor(ShopOrder $o, $user_id)
    {
        if ($o->contact_id && ($c = Contact::where('business_id', $o->business_id)->find($o->contact_id))) {
            return $c;
        }
        $c = ChannelOrders::contactByPhone($o->business_id, $o->phone);
        if (! $c) {
            $c = (new ContactUtil())->createNewContact([
                'business_id' => $o->business_id, 'type' => 'customer', 'name' => $o->customer_name, 'first_name' => $o->customer_name,
                'mobile' => $o->phone, 'created_by' => $user_id,
            ])['data'];
        }
        $o->forceFill(['contact_id' => $c->id])->save();

        return $c;
    }

    /** What the POS cart gets ("Ring up"). */
    public static function forRingUp(ShopOrder $o, $user_id)
    {
        $c = self::contactFor($o, $user_id);
        $shop = $o->shop;
        $lines = [];
        foreach ($o->lines as $l) {
            $q = $l->qtyFinal();
            if ($q <= 0) {
                continue;
            }
            $lines[] = [
                'variation_id' => (int) $l->variation_id, 'quantity' => $q, 'sub_unit_id' => $l->sub_unit_id ? (int) $l->sub_unit_id : null,
                'unit_price_inc_tax' => (float) $l->price, 'total' => (int) $l->total(), 'name' => $l->name,
            ];
        }
        $note = __('shop.sale_note', ['n' => $o->number, 'name' => $o->customer_name, 'phone' => $o->phone], $o->lang ?: 'fr');
        if ($o->note) {
            $note .= "\n".$o->note;
        }

        return [
            'order_id' => $o->id, 'number' => $o->number, 'location_id' => (int) $o->location_id,
            'paid' => $o->isPaid(), 'paid_amount' => (float) $o->paid_amount,
            'pay_method' => $o->isPaid() ? ($shop->pay_method ?: null) : null,
            'contact_id' => $c->id, 'contact_text' => $c->name,
            'customer' => $o->customer_name, 'phone' => $o->phone,
            'lines' => $lines, 'sale_note' => $note, 'expected_total' => (int) round((float) $o->total),
        ];
    }

    /** After a POS sale is saved with a shop order on it (SellPosController@store, inside its transaction). */
    public static function afterSale(Transaction $t, $order_id)
    {
        if ($t->type !== 'sell' || $t->status !== 'final' || ! empty($t->is_suspend)) {
            return false;
        }
        $o = ShopOrder::where('business_id', $t->business_id)->lockForUpdate()->find((int) $order_id);
        if (! $o || $o->transaction_id || ! in_array($o->status, ['accepted', 'ready'], true)) {
            return false;
        }
        $o->forceFill(['status' => 'collected', 'collected_at' => now(), 'transaction_id' => $t->id, 'contact_id' => $o->contact_id ?: $t->contact_id])->save();

        return true;
    }

    /** The sale that closed an order was deleted: the order waits at the counter again. */
    public static function afterDelete($business_id, $transaction_id)
    {
        if (! \Illuminate\Support\Facades\Schema::hasTable('shop_orders')) {
            return;
        }
        ShopOrder::where('business_id', $business_id)->where('transaction_id', $transaction_id)->where('status', 'collected')
            ->update(['status' => 'ready', 'transaction_id' => null, 'collected_at' => null, 'ready_at' => DB::raw('COALESCE(ready_at, NOW())')]);
    }

    // ------------------------------------------------------------------ words

    public static function money($business_id, $amount)
    {
        $sym = DB::table('business as b')->join('currencies as c', 'c.id', '=', 'b.currency_id')->where('b.id', $business_id)->value('c.symbol') ?: 'FCFA';

        return number_format((float) $amount, 0, ',', ' ').' '.$sym;
    }

    /** The text of the staff's "Tell on WhatsApp" (wa.me) for each step. */
    public static function waText(ShopOrder $o, $kind)
    {
        $lang = $o->lang ?: 'fr';
        $biz = (string) Business::where('id', $o->business_id)->value('name');
        $p = ['name' => $o->customer_name, 'shop' => $biz, 'n' => $o->number, 'total' => self::money($o->business_id, $o->total), 'link' => $o->link(),
            'reason' => (string) $o->decline_reason, 'where' => (string) optional($o->shop)->pickup_note];

        return __('shop.wa_'.$kind, $p, $lang);
    }

    public static function waLink(ShopOrder $o, $kind)
    {
        return ClinicWhatsApp::manualLink($o->wa, self::waText($o, $kind));
    }

    /** What the customer's page shows (and asks for every few seconds). */
    public static function statusFor(ShopOrder $o)
    {
        $busy = ShopPay::busy($o);
        $pay = $o->shop && $o->shop->paysOnline() && in_array($o->status, ['accepted', 'ready'], true) && $o->pay_status === 'unpaid' && (float) $o->total >= ShopPay::MINIMUM;

        return [
            'status' => $o->status, 'pay_status' => $o->pay_status, 'total' => (int) round((float) $o->total),
            'can_pay' => $pay, 'paying' => $busy, 'can_cancel' => $o->isOpen() && $o->pay_status === 'unpaid' && ! $busy,
            'v' => md5($o->status.'|'.$o->pay_status.'|'.$o->updated_at.'|'.($busy ? 1 : 0)),
        ];
    }

    // ------------------------------------------------------------------ the activity bubble

    /** The branches whose orders this user handles, or null. */
    public static function bubbleOn($user, $business_id)
    {
        try {
            if (! $user || ! self::on() || ! ($user->can('shop.orders') || $user->can('superadmin'))) {
                return null;
            }
            $locs = OnlineShop::where('business_id', $business_id)->where('is_active', 1)->pluck('location_id')->map(fn ($x) => (int) $x)->all();
            $permitted = $user->permitted_locations();
            if ($permitted !== 'all') {
                $locs = array_values(array_intersect($locs, array_map('intval', (array) $permitted)));
            }

            return $locs ?: null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function bubble($user, $business_id, array $locs)
    {
        $items = [];
        $util = new Util();
        $many = count($locs) > 1;
        $names = $many ? BusinessLocation::whereIn('id', $locs)->pluck('name', 'id')->all() : [];
        $rows = ShopOrder::where('business_id', $business_id)->whereIn('location_id', $locs)
            ->where(function ($q) {
                $q->where('status', 'new')
                    ->orWhere(fn ($w) => $w->whereIn('status', ['accepted', 'ready'])->where('pay_status', 'paid'))
                    ->orWhere('pay_status', 'refund_due');
            })->withCount('lines')->orderBy('id')->limit(40)->get();
        $ring = $user->can('sell.create');
        foreach ($rows as $o) {
            $where = $many ? ' · '.($names[$o->location_id] ?? '') : '';
            $page = url('online-shop/orders/'.$o->id);
            if ($o->pay_status === 'refund_due') {
                $items[] = ['key' => 'sr'.$o->id, 'kind' => 'shop_refund', 'group' => 'now', 'id' => $o->id, 'icon' => 'fa-undo', 'color' => '#b42318',
                    'title' => __('shop.bub_refund', ['n' => $o->number, 'amount' => $util->num_f($o->paid_amount, true)]),
                    'sub' => $o->customer_name.' · '.$o->phone.$where, 'tag' => __('shop.bub_tag'),
                    'action' => 'link', 'label' => __('shop.bub_open'), 'url' => $page, 'peek' => __('shop.bub_peek_refund')];
            } elseif ($o->status === 'new') {
                $items[] = ['key' => 'sn'.$o->id, 'kind' => 'shop_new', 'group' => 'now', 'id' => $o->id, 'icon' => 'fa-shopping-basket', 'color' => '#0e7490',
                    'title' => __('shop.bub_new', ['n' => $o->number, 'name' => $o->customer_name]),
                    'sub' => trans_choice('shop.bub_items', $o->lines_count, ['n' => $o->lines_count]).' · '.$util->num_f($o->items_total, true).$where,
                    'tag' => __('shop.bub_tag'), 'action' => 'link', 'label' => __('shop.bub_answer'), 'url' => $page, 'peek' => __('shop.bub_peek_new')];
            } else {
                $items[] = ['key' => 'sp'.$o->id, 'kind' => 'shop_paid', 'group' => 'now', 'id' => $o->id, 'icon' => 'fa-mobile-alt', 'color' => '#067647',
                    'title' => __('shop.bub_paid', ['n' => $o->number, 'name' => $o->customer_name]),
                    'sub' => $util->num_f($o->paid_amount, true).' · '.__('shop.st_'.$o->status).$where, 'tag' => __('shop.bub_tag'),
                    'action' => 'link', 'label' => $ring ? __('shop.ring') : __('shop.bub_open'),
                    'url' => $ring ? url('pos/create').'?shop_order='.$o->id : $page, 'peek' => __('shop.bub_peek_paid')];
            }
        }

        return $items;
    }
}
