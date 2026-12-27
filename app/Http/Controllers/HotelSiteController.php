<?php

namespace App\Http\Controllers;

use App\Business;
use App\HotelReservation;
use App\Utils\Hotel;
use App\Utils\HotelException;
use App\Utils\HotelFolio;
use App\Utils\HotelSite;
use App\Utils\HotelWhatsApp;
use Illuminate\Http\Request;

/** PosInnova: a hotel's website, open to everybody: /h/{slug}, and the hotel's own domain name. Nothing here reads the session's business. */
class HotelSiteController extends Controller
{
    private function hotel(Request $request, $slug): Business
    {
        $b = Business::where('slug', $slug)->first();
        // the hotel looks at its page before opening it
        $own = $b && auth()->check() && auth()->user()->business_id == $b->id && auth()->user()->can('hotel.setup') && Hotel::enabled($b->id);
        if (! $b || (! HotelSite::available($b) && ! $own)) {
            abort(404);
        }
        // on a hotel's own domain name only that hotel is shown
        $here = \App\Utils\BusinessHost::customSlugOf($request);
        if ($here !== null && $here !== $b->slug) {
            abort(404);
        }
        $ok = ['fr', 'en'];
        $lang = in_array($request->input('lang'), $ok, true) ? $request->input('lang') : (session('site_lang') ?: $request->getPreferredLanguage($ok));
        if ($request->filled('lang')) {
            session(['site_lang' => $lang]);
        }
        app()->setLocale($lang);

        return $b;
    }

    private function common(Business $b): array
    {
        $s = HotelSite::settings($b->id);
        $loc = HotelSite::location($b->id);
        $phone = $s['phone'] ?: optional($loc)->mobile;
        $wa = preg_replace('/\D+/', '', (string) ($s['whatsapp'] ?: $phone));

        return ['b' => $b, 's' => $s, 'loc' => $loc, 'phone' => $phone, 'wa' => strlen($wa) === 9 ? '237'.$wa : $wa, 'email' => $s['email'] ?: optional($loc)->email,
            'address' => $s['address'] ?: implode(', ', array_filter([optional($loc)->landmark, optional($loc)->city])), 'city' => optional($loc)->city ?: '',
            'hs' => Hotel::settings($b->id), 'logo' => $b->logo && is_file(public_path('uploads/business_logos/'.$b->logo)) ? asset('uploads/business_logos/'.$b->logo) : null,
            'base' => url('h/'.$b->slug), 'open' => HotelSite::available($b)];
    }

    public function show(Request $request, $slug)
    {
        $b = $this->hotel($request, $slug);
        $s = HotelSite::settings($b->id);
        $photos = HotelSite::photos($b->id);

        return response()->view('hotel_site.home', $this->common($b) + [
            'photos' => $photos->groupBy('section'), 'rooms' => HotelSite::rooms($b->id),
            'food' => $s['show_food'] ? HotelSite::menu($b->id, (array) $s['food_categories']) : collect(), 'bar' => $s['show_bar'] ? HotelSite::menu($b->id, (array) $s['bar_categories']) : collect(),
            'gym' => $s['show_gym'] ? HotelSite::gym($b->id) : collect(), 'pressing' => $s['show_pressing'] ? HotelSite::pressing($b->id) : ['services' => collect(), 'items' => collect()],
            'halls' => \App\Utils\HallWeb::available($b) ? \App\Utils\HallWeb::halls($b->id) : collect(), 'hall_photos' => \App\Utils\HallWeb::photos($b->id),
            'today' => Hotel::hotelDay($b->id), 'landing' => true,
        ]);
    }

    /** What is free for those dates (JSON). */
    public function free(Request $request, $slug)
    {
        $b = $this->hotel($request, $slug);
        try {
            return response()->json(['ok' => true] + HotelSite::free($b->id, $request->input('from'), $request->input('to'), (int) $request->input('people', 1)));
        } catch (HotelException $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()]);
        }
    }

    public function book(Request $request, $slug)
    {
        $b = $this->hotel($request, $slug);
        if ($request->filled('website')) { // the trap: a person does not see that box
            return response()->json(['ok' => false, 'msg' => __('hsite.e_again')], 422);
        }
        try {
            $res = HotelSite::book($b, $request->only(['room_type_id', 'arrival', 'departure', 'people', 'plan', 'name', 'phone', 'time', 'note']));
        } catch (HotelException $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Log::emergency('Hotel site booking: '.$e->getFile().':'.$e->getLine().' '.$e->getMessage());

            return response()->json(['ok' => false, 'msg' => __('hsite.e_again')], 500);
        }

        return response()->json(['ok' => true, 'to' => url('h/'.$b->slug.'/r/'.$res->web_token)]);
    }

    private function booking(Business $b, $token): HotelReservation
    {
        return HotelReservation::where('business_id', $b->id)->where('web_token', $token)->with(['roomType', 'room'])->firstOrFail();
    }

    /** The guest's own page of a booking. */
    public function reservation(Request $request, $slug, $token)
    {
        $b = $this->hotel($request, $slug);
        $res = $this->booking($b, $token);
        $night = (new HotelFolio())->nightCost($res);
        $deposit = HotelSite::deposit($b->id, $night, $res->nights());

        return view('hotel_site.booking', $this->common($b) + ['res' => $res, 'night' => $night, 'total' => $night * $res->nights(), 'deposit' => $deposit,
            'paid' => (float) \App\HotelFolioLine::where('reservation_id', $res->id)->where('kind', 'payment')->whereNull('voided_at')->sum('amount'),
            'how' => trim((string) HotelWhatsApp::cfg($b->id)['wa_pay_info'])]);
    }

    /** "I have paid": the reference of the Mobile Money payment, for the front desk to check. */
    public function paid(Request $request, $slug, $token)
    {
        $b = $this->hotel($request, $slug);
        $res = $this->booking($b, $token);
        $ref = trim(mb_substr(strip_tags((string) $request->input('ref')), 0, 100));
        if (! in_array($res->status, ['tentative', 'confirmed'], true) || mb_strlen($ref) < 4) {
            return back()->with('hs', ['bad' => __('hsite.e_ref')]);
        }
        $res->wa_pay_ref = $ref;
        $res->wa_pay_at = now();
        $res->save();

        return back()->with('hs', ['good' => __('hsite.ref_ok')]);
    }

    /** The guest gives up a booking the hotel has not confirmed yet. */
    public function cancel(Request $request, $slug, $token)
    {
        $b = $this->hotel($request, $slug);
        $res = $this->booking($b, $token);
        if ($res->status !== 'tentative') {
            return back()->with('hs', ['bad' => __('hsite.e_cancel')]);
        }
        Hotel::cancel($res, null, __('hsite.by_guest'));

        return back()->with('hs', ['good' => __('hsite.cancel_ok')]);
    }

    /** What the pressing charges, what the bar serves: the page is one, these are only its short addresses. */
    public function part(Request $request, $slug, $part)
    {
        return redirect(url('h/'.$slug).'#'.$part);
    }
}
