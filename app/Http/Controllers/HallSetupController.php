<?php

namespace App\Http\Controllers;

use App\BusinessLocation;
use App\Hall;
use App\HallBooking;
use App\HallExtra;
use App\HallLine;
use App\HotelSitePhoto;
use App\Utils\ClinicWhatsApp;
use App\Utils\Halls;
use App\Utils\HotelException;
use App\Utils\HotelSite;
use Illuminate\Http\Request;

/** PosInnova halls, set-up: the halls and their prices, what can be added, the rules of the money, the words of the papers. */
class HallSetupController extends HallBaseController
{
    public function index()
    {
        $this->guard('halls.setup');
        $bid = $this->biz();
        $acc = ClinicWhatsApp::account($bid);

        return view('halls.setup', ['s' => Halls::settings($bid), 'halls' => Halls::halls($bid, true), 'extras' => Halls::extras($bid, true), 'slots' => Halls::slots($bid),
            'photos' => \App\Utils\HallWeb::photos($bid), 'biz' => \App\Business::find($bid), 'locations' => BusinessLocation::where('business_id', $bid)->pluck('name', 'id'), 'waReady' => $acc && $acc->ready(), 'hotel' => \App\Utils\Hotel::enabled($bid)]);
    }

    /** One hall, new or changed. */
    public function hall(Request $request)
    {
        $this->guard('halls.setup');
        $bid = $this->biz();
        $name = trim(strip_tags((string) $request->input('name')));
        if ($name === '') {
            return redirect()->back()->withInput()->with('status', ['success' => 0, 'msg' => __('halls.e_name')]);
        }
        $h = $request->filled('id') ? Hall::where('business_id', $bid)->findOrFail($request->input('id')) : new Hall(['business_id' => $bid, 'sort_order' => (int) Hall::where('business_id', $bid)->max('sort_order') + 1]);
        $prices = [];
        foreach (array_keys(Halls::SLOTS) as $k) {
            $p = $this->num($request->input("price.$k"));
            $w = $this->num($request->input("weekend.$k"));
            if ($p > 0) {
                $prices[$k] = array_filter(['p' => $p, 'w' => $w > 0 ? $w : null]);
            }
        }
        $h->fill(['name' => mb_substr($name, 0, 120), 'capacity' => max(0, min(100000, (int) $request->input('capacity'))), 'about' => mb_substr(trim(strip_tags((string) $request->input('about'))), 0, 1000) ?: null,
            'prices' => $prices, 'caution' => max(0, $this->num($request->input('caution')) ?: 0), 'before_minutes' => $this->minutes($request->input('before')), 'after_minutes' => $this->minutes($request->input('after')),
            'is_active' => $request->boolean('is_active') || ! $h->exists, 'on_site' => $request->boolean('on_site')]);
        $h->save();
        \App\Utils\HotelBooks::follow($bid, auth()->id()); // the halls' own income account, when the books are open

        return redirect()->action([self::class, 'index'])->with('status', ['success' => 1, 'msg' => __('halls.ok_hall', ['name' => $h->name])]);
    }

    /** Typed in hours: 1.5 is an hour and a half. At most a day. */
    private function minutes($hours): int
    {
        return (int) round(max(0, min(24, (float) str_replace(',', '.', (string) $hours))) * 60);
    }

    public function removeHall($id)
    {
        $this->guard('halls.setup');
        $h = Hall::where('business_id', $this->biz())->findOrFail($id);
        if (HallBooking::where('hall_id', $h->id)->exists()) { // its bookings stay readable
            $h->update(['is_active' => 0]);

            return redirect()->back()->with('status', ['success' => 1, 'msg' => __('halls.ok_hall_off', ['name' => $h->name])]);
        }
        HotelSitePhoto::where('business_id', $h->business_id)->where('hall_id', $h->id)->get()->each(fn ($p) => HotelSite::removePhoto($p));
        $h->delete();

        return redirect()->back()->with('status', ['success' => 1, 'msg' => __('halls.ok_hall_gone', ['name' => $h->name])]);
    }

    /** Photos of a hall, for the page where people ask for a date and for the hotel's website. */
    public function addPhotos(Request $request)
    {
        $this->guard('halls.setup');
        $h = Hall::where('business_id', $this->biz())->findOrFail($request->input('hall_id'));

        return $this->attempt(function () use ($request, $h) {
            $files = array_filter((array) $request->file('photos'), fn ($f) => $f && $f->isValid());
            if (! $files) {
                throw new HotelException(__('hsite.e_photo'));
            }
            foreach (array_slice($files, 0, 12) as $f) {
                HotelSite::addPhoto($h->business_id, $f->getRealPath(), 'hall', null, auth()->id(), [], $h->id);
            }
        }, __('halls.ok_saved'), fn () => redirect()->to(url('halls/setup').'#hl_online'));
    }

    public function removePhoto($id)
    {
        $this->guard('halls.setup');
        HotelSite::removePhoto(HotelSitePhoto::where('business_id', $this->biz())->where('section', 'hall')->findOrFail($id));

        return redirect()->to(url('halls/setup').'#hl_online')->with('status', ['success' => 1, 'msg' => __('halls.ok_saved')]);
    }

    public function usual()
    {
        $this->guard('halls.setup');
        Halls::addUsualExtras($this->biz());

        return redirect()->to(url('halls/setup').'#hl_extras')->with('status', ['success' => 1, 'msg' => __('halls.ok_usual')]);
    }

    public function extras(Request $request)
    {
        $this->guard('halls.setup');
        $bid = $this->biz();
        foreach ((array) $request->input('extras', []) as $id => $row) {
            $x = HallExtra::where('business_id', $bid)->find($id);
            if (! $x) {
                continue;
            }
            if (! empty($row['gone'])) { // bookings already made keep their line
                HallLine::where('extra_id', $x->id)->exists() ? $x->update(['is_active' => 0]) : $x->delete();
                continue;
            }
            $x->fill($this->extraTyped($row, $x->name));
            $x->is_active = ! empty($row['on']) && (float) $x->price > 0;
            $x->save();
        }
        $new = (array) $request->input('new', []);
        if (trim((string) ($new['name'] ?? '')) !== '') {
            $x = new HallExtra($this->extraTyped($new, '') + ['business_id' => $bid, 'sort_order' => (int) HallExtra::where('business_id', $bid)->max('sort_order') + 1]);
            $x->is_active = (float) $x->price > 0;
            $x->save();
        }

        return redirect()->to(url('halls/setup').'#hl_extras')->with('status', ['success' => 1, 'msg' => __('halls.ok_saved')]);
    }

    private function extraTyped(array $row, string $was): array
    {
        $q = trim((string) ($row['quantity'] ?? ''));

        return ['name' => mb_substr(trim(strip_tags((string) ($row['name'] ?? ''))) ?: $was, 0, 120), 'per' => in_array($row['per'] ?? '', HallExtra::PER, true) ? $row['per'] : 'event',
            'price' => max(0, $this->num($row['price'] ?? '') ?: 0), 'quantity' => $q === '' ? null : max(0, (int) $q)];
    }

    public function settings(Request $request)
    {
        $this->guard('halls.setup');
        $bid = $this->biz();
        $in = $request->only(['pay_how', 'terms_en', 'terms_fr', 'tpl_confirmed', 'tpl_reminder', 'prefix', 'location_id']);
        foreach (['pay_how' => 500, 'terms_en' => 4000, 'terms_fr' => 4000] as $k => $max) {
            if (array_key_exists($k, $in)) {
                $in[$k] = mb_substr(trim(strip_tags((string) $in[$k])), 0, $max);
            }
        }
        foreach (['advance_pct' => 100, 'keep_pct' => 100, 'hold_days' => 90, 'balance_days' => 60, 'free_days' => 365] as $k => $max) {
            if ($request->filled($k)) {
                $in[$k] = max($k === 'hold_days' ? 1 : 0, min($max, (int) $request->input($k)));
            }
        }
        $slots = [];
        foreach (Halls::SLOTS as $k => $t) {
            $v = [substr((string) $request->input("slot.$k.0"), 0, 5), substr((string) $request->input("slot.$k.1"), 0, 5)];
            if ($k !== 'hours' && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v[0]) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $v[1]) && $v !== $t) {
                $slots[$k] = $v;
            }
        }
        $in['slots'] = $slots;
        $in['weekend'] = array_values(array_intersect(range(1, 7), array_map('intval', (array) $request->input('weekend', []))));
        foreach (['send_confirmed', 'send_reminder', 'web'] as $k) {
            $in[$k] = $request->boolean($k) ? 1 : 0;
        }
        foreach (['tpl_confirmed', 'tpl_reminder'] as $k) {
            if (isset($in[$k])) {
                $in[$k] = mb_substr(preg_replace('/[^a-z0-9_]/', '', strtolower((string) $in[$k])), 0, 60);
            }
        }
        if (isset($in['prefix'])) {
            $in['prefix'] = mb_substr(preg_replace('/[^A-Za-z0-9\-\/]/', '', (string) $in['prefix']), 0, 8);
        }
        if (isset($in['location_id']) && ! BusinessLocation::where('business_id', $bid)->where('id', $in['location_id'])->exists()) {
            unset($in['location_id']);
        }
        Halls::saveSettings($bid, $in);

        return redirect()->action([self::class, 'index'])->with('status', ['success' => 1, 'msg' => __('halls.ok_saved')]);
    }
}
