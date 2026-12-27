<?php

namespace App\Http\Controllers;

use App\Business;
use App\HotelRoomType;
use App\HotelSitePhoto;
use App\Utils\BusinessHost;
use App\Utils\Hotel;
use App\Utils\HotelException;
use App\Utils\HotelSite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** PosInnova: Hotel setup > Website: the photos, the words and the switch of the hotel's own site (App\Utils\HotelSite). */
class HotelSiteSetupController extends HotelBaseController
{
    /** What the tab needs. */
    public static function data($biz): array
    {
        $b = Business::find($biz);

        return [
            'b' => $b, 's' => HotelSite::settings($biz), 'ready' => (bool) $b->slug && HotelSite::readyToOpen($biz), 'open' => HotelSite::available($b),
            'address' => $b->slug ? (BusinessHost::domainCovered($b->custom_domain ?? '') ? HotelSite::url($b) : url('h/'.$b->slug)) : null,
            'photos' => HotelSite::photos($biz)->groupBy('section'), 'modules' => HotelSite::modules($biz),
            'categories' => DB::table('categories')->where('business_id', $biz)->where('category_type', 'product')->whereNull('deleted_at')->where('parent_id', 0)->orderBy('id')->pluck('name', 'id'),
            'pay' => \App\Utils\HotelWhatsApp::cfg($biz)['wa_pay_info'], 'loc' => HotelSite::location($biz),
        ];
    }

    private function tab()
    {
        return redirect()->action([HotelSetupController::class, 'index'], ['tab' => 'website']);
    }

    public function save(Request $request)
    {
        $this->guard('hotel.setup');
        $biz = $this->biz();

        return $this->attempt(function () use ($request, $biz) {
            $text = fn ($k, $n) => mb_substr(trim(strip_tags((string) $request->input($k))), 0, $n);
            $link = function ($k) use ($text) {
                $v = $text($k, 300);

                return $v === '' ? '' : (preg_match('#^https?://#i', $v) ? $v : 'https://'.$v);
            };
            $place = fn ($k, $max) => is_numeric($v = str_replace(',', '.', $text($k, 20))) && abs((float) $v) <= $max ? (string) (float) $v : '';
            $mine = DB::table('categories')->where('business_id', $biz)->pluck('id')->all();
            $cats = fn ($k) => array_values(array_intersect(array_map('intval', (array) $request->input($k, [])), $mine));
            $values = [
                'accent' => preg_match('/^#[0-9a-f]{6}$/i', (string) $request->input('accent')) ? strtolower($request->input('accent')) : HotelSite::DEFAULTS['accent'],
                'phone' => $text('phone', 40), 'whatsapp' => $text('whatsapp', 40), 'email' => filter_var($text('email', 120), FILTER_VALIDATE_EMAIL) ?: '', 'address' => $text('address', 200),
                'lat' => $place('lat', 90), 'lng' => $place('lng', 180), 'map' => $link('map'), 'facebook' => $link('facebook'), 'instagram' => $link('instagram'),
                'has' => array_values(array_intersect(array_keys(HotelSite::HAS), (array) $request->input('has', []))),
                'food_categories' => $cats('food_categories'), 'bar_categories' => $cats('bar_categories'),
                'show_gym' => $request->boolean('show_gym') ? 1 : 0, 'show_pressing' => $request->boolean('show_pressing') ? 1 : 0, 'show_free' => $request->boolean('show_free') ? 1 : 0,
                'hold_hours' => max(0, min(168, (int) $request->input('hold_hours', 24))),
            ];
            foreach (['headline' => 90, 'lead' => 240, 'about' => 900] as $k => $n) {
                $values += [$k.'_en' => $text($k.'_en', $n), $k.'_fr' => $text($k.'_fr', $n)];
            }
            foreach (['food', 'bar', 'gym', 'pressing'] as $k) {
                $values[$k.'_hours'] = $text($k.'_hours', 80);
            }
            HotelSite::save($biz, $values);
            \App\Utils\HotelBooks::follow($biz, auth()->id());
            // the same words as the WhatsApp booking chat: how the guest pays in advance
            Hotel::saveSettings($biz, ['wa_pay_info' => $text('wa_pay_info', 400)]);

            foreach (HotelRoomType::where('business_id', $biz)->get() as $t) {
                $in = (array) $request->input('room.'.$t->id, []);
                if (! $in) {
                    continue;
                }
                $w = fn ($k, $n) => mb_substr(trim(strip_tags((string) ($in[$k] ?? ''))), 0, $n);
                $t->site = array_filter([
                    'about_en' => $w('about_en', 400), 'about_fr' => $w('about_fr', 400), 'beds_en' => $w('beds_en', 60), 'beds_fr' => $w('beds_fr', 60),
                    'size' => (int) ($in['size'] ?? 0) ?: '', 'has' => array_values(array_intersect(array_keys(HotelSite::ROOM_HAS), (array) ($in['has'] ?? []))), 'hide' => empty($in['hide']) ? '' : 1,
                ], fn ($v) => $v !== '' && $v !== []);
                $t->save();
            }
        }, __('hsite.set_saved'), $this->tab());
    }

    /** Opens the website to everybody, or closes it. */
    public function open(Request $request)
    {
        $this->guard('hotel.setup');
        $biz = $this->biz();
        $on = $request->boolean('on');

        return $this->attempt(function () use ($biz, $on) {
            if ($on && ! Business::where('id', $biz)->value('slug')) {
                throw new HotelException(__('hsite.set_no_slug'));
            }
            if ($on && ! HotelSite::readyToOpen($biz)) {
                throw new HotelException(__('hsite.set_not_ready'));
            }
            HotelSite::save($biz, ['on' => $on ? 1 : 0]);
        }, __($on ? 'hsite.set_opened' : 'hsite.set_closed'), $this->tab());
    }

    /** One or several photos of a part of the hotel. */
    public function addPhotos(Request $request)
    {
        $this->guard('hotel.setup');
        $biz = $this->biz();

        return $this->attempt(function () use ($request, $biz) {
            $section = in_array($request->input('section'), HotelSitePhoto::SECTIONS, true) ? $request->input('section') : 'place';
            $type = $section === 'room' ? HotelRoomType::where('business_id', $biz)->findOrFail($request->input('room_type_id'))->id : null;
            $files = array_filter((array) $request->file('photos'));
            if (! $files) {
                throw new HotelException(__('hsite.e_photo'));
            }
            $n = 0;
            foreach (array_slice($files, 0, 12) as $f) {
                if (! $f->isValid()) {
                    throw new HotelException(__('hsite.e_photo_big'));
                }
                HotelSite::addPhoto($biz, $f->getRealPath(), $section, $type, auth()->id());
                $n++;
            }

            return $n;
        }, fn ($n) => $n > 1 ? __('hsite.set_photos_ok', ['n' => $n]) : __('hsite.set_photo_ok'), $this->tab()->withFragment('hs_photos'));
    }

    /** What the photo shows, which one comes first, or away with it. */
    public function photo(Request $request, $id)
    {
        $this->guard('hotel.setup');
        $biz = $this->biz();
        $p = HotelSitePhoto::where('business_id', $biz)->findOrFail($id);
        $gone = $request->input('do') === 'remove';

        return $this->attempt(function () use ($request, $p, $biz, $gone) {
            if ($gone) {
                HotelSite::removePhoto($p);

                return;
            }
            if ($request->input('do') === 'first') {
                $p->sort = 1;
                HotelSitePhoto::where('business_id', $biz)->where('section', $p->section)->where('id', '!=', $p->id)->orderBy('sort')->orderBy('id')->get()
                    ->each(fn ($x, $i) => $x->update(['sort' => $i + 2]));
            } else {
                $p->says_en = mb_substr(trim(strip_tags((string) $request->input('says_en'))), 0, 160) ?: null;
                $p->says_fr = mb_substr(trim(strip_tags((string) $request->input('says_fr'))), 0, 160) ?: null;
            }
            $p->save();
        }, $gone ? __('hsite.set_photo_gone') : __('hsite.set_saved'), $this->tab()->withFragment('hs_photos'));
    }
}
