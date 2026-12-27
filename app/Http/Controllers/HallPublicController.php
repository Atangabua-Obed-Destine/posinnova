<?php

namespace App\Http\Controllers;

use App\Business;
use App\BusinessLocation;
use App\HallBooking;
use App\Utils\HallException;
use App\Utils\Halls;
use App\Utils\HallWeb;
use App\Utils\HotelException;
use App\Utils\HotelSite;
use Illuminate\Http\Request;

/** PosInnova halls: the page where anybody asks for a date, and the customer's own page of a booking (its quotation, then its confirmation), opened by its secret link. Nothing here reads the session's business. */
class HallPublicController extends Controller
{
    private function booking($token): HallBooking
    {
        $b = HallBooking::where('token', $token)->whereNotNull('contact_id')->with(['hall', 'contact', 'times'])->firstOrFail();
        abort_unless(Halls::enabled($b->business_id), 404);

        return $b;
    }

    public function show(Request $request, $token)
    {
        $b = $this->booking($token);

        return HallController::paperView($b, in_array($b->status, ['confirmed', 'done'], true) ? 'booking' : 'quote', $request->input('lang'), true);
    }

    /** "I agree with this quotation": the desk is told; the advance is still what confirms the date. */
    public function accept($token)
    {
        $b = $this->booking($token);
        if (in_array($b->status, ['quote', 'held'], true) && ! $b->accepted_at && $b->starts_at->gt(now())) {
            $b->update(['accepted_at' => now()]);
            Halls::log($b, 'accepted', [], null);
        }

        return redirect()->to('hall/'.$b->token);
    }

    // ------------------------------------------------------------------ asking for a date

    private function house(Request $request, $slug): Business
    {
        $b = Business::where('slug', $slug)->first();
        // the house looks at its page before opening it
        $own = $b && auth()->check() && auth()->user()->business_id == $b->id && auth()->user()->can('halls.setup') && Halls::enabled($b->id) && HallWeb::halls($b->id)->isNotEmpty();
        if (! $b || (! HallWeb::available($b) && ! $own)) {
            abort(404);
        }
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

    public function ask(Request $request, $slug)
    {
        $b = $this->house($request, $slug);
        $s = Halls::settings($b->id);
        $hotel = \App\Utils\Hotel::enabled($b->id) && HotelSite::available($b);
        $hex = $hotel ? (string) HotelSite::settings($b->id)['accent'] : '#101828';
        $hex = preg_match('/^#[0-9a-f]{6}$/i', $hex) ? $hex : '#101828';
        $light = 0.299 * hexdec(substr($hex, 1, 2)) + 0.587 * hexdec(substr($hex, 3, 2)) + 0.114 * hexdec(substr($hex, 5, 2)) > 150;

        return view('halls.ask', ['b' => $b, 's' => $s, 'lang' => app()->getLocale(), 'halls' => HallWeb::halls($b->id), 'slots' => Halls::slots($b->id), 'photos' => HallWeb::photos($b->id), 'open' => HallWeb::available($b),
            'extras' => Halls::extras($b->id)->filter(fn ($x) => (float) $x->price > 0)->values(), 'loc' => BusinessLocation::find($s['location_id']), 'accent' => $hex, 'on' => $light ? '#17130b' : '#ffffff', 'url' => HallWeb::url($b),
            'home' => $hotel ? url('h/'.$b->slug) : url('hall/book/'.$b->slug), 'logo' => $b->logo && is_file(public_path('uploads/business_logos/'.$b->logo)) ? asset('uploads/business_logos/'.$b->logo) : null]);
    }

    public function free(Request $request, $slug)
    {
        $b = $this->house($request, $slug);
        try {
            return response()->json(['ok' => true, 'halls' => HallWeb::free($b->id, $request->only(['date', 'slot', 'days', 'from', 'to']))]);
        } catch (HallException $e) {
            return response()->json(['ok' => false, 'msg' => $e->getMessage()]);
        }
    }

    public function send(Request $request, $slug)
    {
        $b = $this->house($request, $slug);
        $back = fn ($msg) => redirect()->to('hall/book/'.$b->slug)->withInput($request->except(['_token', 'website']))->with('hall_error', $msg);
        if ($request->filled('website') || ! HallWeb::available($b)) { // the trap: a person does not see that box
            return $back(__('halls.w_again'));
        }
        try {
            $x = HallWeb::ask($b, $request->only(['hall_id', 'date', 'slot', 'days', 'from', 'to', 'guests', 'event', 'name', 'phone', 'extras', 'note']));
        } catch (HallException|HotelException $e) {
            return $back($e->getMessage());
        } catch (\Throwable $e) {
            \Log::emergency('Hall request: '.$e->getFile().':'.$e->getLine().' '.$e->getMessage());

            return $back(__('halls.w_again'));
        }

        return redirect()->to('hall/'.$x->token);
    }
}
