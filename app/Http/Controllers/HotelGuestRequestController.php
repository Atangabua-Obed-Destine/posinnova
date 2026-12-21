<?php

namespace App\Http\Controllers;

use App\HotelGuestRequest;
use App\HotelReservation;
use App\Utils\Hotel;
use App\Utils\HotelWhatsApp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * PosInnova hotel: what guests ask for over WhatsApp (towels, cleaning, laundry, food, late check-out,
 * one more night, a message), for the staff who do it: done or refused, and the guest is told on
 * WhatsApp. Also the ratings guests gave after their stay (managers), and the deposit proofs.
 */
class HotelGuestRequestController extends HotelBaseController
{
    /** The person deals with some requests (or reads the ratings). */
    private function gate()
    {
        if (! Hotel::enabled($this->biz())) {
            abort(404);
        }
        $u = auth()->user();
        $kinds = HotelWhatsApp::kindsFor($u, $this->biz());
        if (! $kinds && ! $u->can('hotel.manager')) {
            abort(403, __('messages.unauthorized_action'));
        }

        return $kinds;
    }

    private function request($id, array $kinds)
    {
        return HotelGuestRequest::forBusiness($this->biz())->whereIn('kind', $kinds ?: ['-'])->findOrFail($id);
    }

    public function index(Request $request)
    {
        $kinds = $this->gate();
        $biz = $this->biz();
        $u = auth()->user();
        $tab = in_array($request->input('tab'), ['open', 'done', 'ratings'], true) ? $request->input('tab') : 'open';
        if ($tab === 'ratings' && ! $u->can('hotel.manager')) {
            $tab = 'open';
        }
        $open = HotelWhatsApp::openFor($u, $biz, 200);
        $done = $tab === 'done' ? HotelGuestRequest::forBusiness($biz)->whereIn('kind', $kinds ?: ['-'])->where('status', '!=', 'open')
            ->where('done_at', '>=', now()->subDays(7))->with(['room', 'contact', 'reservation'])->orderByDesc('done_at')->limit(200)->get() : collect();
        $ratings = $tab === 'ratings' ? HotelReservation::where('business_id', $biz)->whereNotNull('wa_rating')->with(['contact', 'room'])
            ->orderByDesc('wa_rated_at')->limit(200)->get() : collect();
        $avg = $tab === 'ratings' ? HotelReservation::where('business_id', $biz)->whereNotNull('wa_rating')->where('wa_rated_at', '>=', now()->subDays(90))
            ->selectRaw('AVG(wa_rating) a, COUNT(*) n')->first() : null;
        $users = \App\User::where('business_id', $biz)->get()->keyBy('id');
        $window = [];
        foreach ($open->pluck('wa_number')->filter()->unique() as $n) {
            $window[$n] = \App\Utils\ClinicWhatsApp::canReply($biz, $n);
        }

        return view('hotel.requests', [
            'tab' => $tab, 'open' => $open, 'done' => $done, 'ratings' => $ratings, 'avg' => $avg, 'users' => $users, 'window' => $window,
            'ready' => HotelWhatsApp::ready($biz), 'is_manager' => $u->can('hotel.manager'),
            'can_desk' => $u->can('hotel.front_desk') || $u->can('hotel.reservations'),
        ]);
    }

    /** Done or refused; the guest is told (the typed words, else the usual ones). */
    public function finish(Request $request, $id)
    {
        $kinds = $this->gate();
        $r = $this->request($id, $kinds);
        $status = $request->input('status') === 'refused' ? 'refused' : 'done';
        [$ok, $msg] = HotelWhatsApp::finish($r, $status, mb_substr((string) $request->input('answer'), 0, 480), auth()->id());

        return redirect()->action([self::class, 'index'])->with('status', ['success' => $ok ? 1 : 0, 'msg' => $msg])->withFragment($ok ? '' : 'hr'.$r->id);
    }

    /** A message to the guest, the request staying open (a question back, "on our way"). */
    public function reply(Request $request, $id)
    {
        $kinds = $this->gate();
        $r = $this->request($id, $kinds);
        $text = trim((string) $request->input('text'));
        if ($text === '' || $r->status !== 'open') {
            return redirect()->action([self::class, 'index'])->with('status', ['success' => 0, 'msg' => __('hotelwa.req_reply_empty')]);
        }
        $sent = HotelWhatsApp::sayToGuest($this->biz(), $r->wa_number, mb_substr($text, 0, 1000),
            ['contact_id' => $r->contact_id, 'reservation_id' => $r->reservation_id, 'created_by' => auth()->id()]);
        if ($sent) {
            $r->answer = mb_substr($text, 0, 500);
            $r->save();
        }

        return redirect()->action([self::class, 'index'])->withFragment('hr'.$r->id)
            ->with('status', ['success' => $sent ? 1 : 0, 'msg' => $sent ? __('hotelwa.req_reply_sent') : __('hotelwa.req_done_not_sent')]);
    }

    /** The picture a guest sent with a message. */
    public function media($id)
    {
        $kinds = $this->gate();
        $r = $this->request($id, $kinds);
        $path = (string) (((array) $r->data)['media'] ?? '');

        return $this->file($path);
    }

    /** The deposit proof (screenshot) of a WhatsApp booking. */
    public function proof($id)
    {
        $this->guard('hotel.view', 'hotel.front_desk', 'hotel.reservations');
        $res = $this->reservation($id);

        return $this->file((string) $res->wa_pay_media);
    }

    private function file($path)
    {
        $biz = $this->biz();
        if ($path === '' || ! str_starts_with($path, 'hotel_wa/'.$biz.'/') || str_contains($path, '..') || ! Storage::disk('local')->exists($path)) {
            abort(404);
        }

        return response()->file(Storage::disk('local')->path($path), ['Cache-Control' => 'private, no-store']);
    }

    /** A manager has read a rating (it leaves the bubble). */
    public function ratingSeen($id)
    {
        $this->guard('hotel.manager');
        $res = $this->reservation($id);
        $res->wa_rating_seen_at = now();
        $res->save();

        return redirect()->action([self::class, 'index'], ['tab' => 'ratings'])->with('status', ['success' => 1, 'msg' => __('hotelwa.rating_seen_ok')]);
    }

    /** WhatsApp messages for one stay: on or off (the front desk asked the guest). */
    public function optIn(Request $request, $id)
    {
        $this->guard('hotel.reservations', 'hotel.front_desk');
        $res = $this->reservation($id);
        HotelWhatsApp::setOptIn($res, $request->boolean('on'));

        return redirect()->back()->with('status', ['success' => 1, 'msg' => $res->wa_opt_in ? __('hotelwa.optin_on_ok') : __('hotelwa.optin_off_ok')]);
    }
}
