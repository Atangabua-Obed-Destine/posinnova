<?php

namespace App\Http\Controllers;

use App\Business;
use App\Utils\PriceRequests as PR;
use Illuminate\Http\Request;

/**
 * PosInnova: the page a supplier opens from the link in a price request (/q/{token}). No login: the token is
 * the supplier's own. They see the business's list, never the other suppliers' answers, and answer until
 * the deadline.
 */
class PriceRequestPublicController extends Controller
{
    protected function supplier($token)
    {
        $s = PR::byToken($token);
        if (! $s || $s->request->status === 'cancelled' && ! $s->answered_at) {
            abort(404);
        }
        $lang = request()->input('lang');
        if (! in_array($lang, ['en', 'fr'], true)) {
            $lang = session('rfq_lang') ?: ($s->request->lang ?: 'fr');
        } else {
            session(['rfq_lang' => $lang]);
        }
        app()->setLocale($lang);

        return $s;
    }

    public function show($token)
    {
        $s = $this->supplier($token);
        PR::opened($s);
        $pr = $s->request;
        $business = Business::with('currency')->find($pr->business_id);
        $location = $pr->location_id ? \App\BusinessLocation::find($pr->location_id) : null;
        $lines = $pr->lines()->get();
        $answers = $s->answers()->get();

        return response()
            ->view('price_request.public', compact('s', 'pr', 'business', 'location', 'lines', 'answers'))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    // ------------------------------------------------------------------ the open link (/q/o/{open_token})

    protected function openRequest($open)
    {
        $pr = PR::byOpenToken($open);
        if (! $pr) {
            abort(404);
        }
        $lang = request()->input('lang');
        if (! in_array($lang, ['en', 'fr'], true)) {
            $lang = session('rfq_lang') ?: ($pr->lang ?: 'fr');
        } else {
            session(['rfq_lang' => $lang]);
        }
        app()->setLocale($lang);

        return $pr;
    }

    /** The cookie that brings a supplier back to their own page on the same phone. */
    protected static function cookieName(\App\PriceRequest $pr)
    {
        return 'rfq_j'.$pr->id;
    }

    /** "Who are you?": name and phone, then the supplier's own page. On the same phone, straight back to it. */
    public function join(Request $request, $open)
    {
        $pr = $this->openRequest($open);
        $mine = PR::byToken((string) $request->cookie(self::cookieName($pr)));
        if ($mine && (int) $mine->price_request_id === (int) $pr->id) {
            return redirect()->to($mine->link());
        }
        $business = Business::with('currency')->find($pr->business_id);
        $lines = $pr->lines()->get(['name', 'quantity', 'unit_name']);

        return response()
            ->view('price_request.join', compact('pr', 'business', 'lines'))
            ->header('X-Robots-Tag', 'noindex, nofollow')
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function joinPost(Request $request, $open)
    {
        $pr = $this->openRequest($open);
        if (trim((string) $request->input('website')) !== '') {   // a robot filled the hidden field
            return redirect()->to(url('q/o/'.$open));
        }
        $res = PR::join($pr, $request->only(['name', 'phone', 'email']));
        if (! $res['ok']) {
            return redirect()->to(url('q/o/'.$open))->withInput()->with('rfq_errors', $res['errors'])->with('rfq_known', ! empty($res['known']));
        }
        $s = $res['supplier'];

        return redirect()->to($s->link().'?welcome=1')->withCookie(cookie(self::cookieName($pr), $s->token, 60 * 24 * 90, '/q'));
    }

    public function answer(Request $request, $token)
    {
        $s = $this->supplier($token);
        $res = PR::answer($s, $request->all(), $request->file('attachment'));
        if (! $res['ok']) {
            return redirect()->to(url('q/'.$token))->withInput()->with('rfq_errors', $res['errors']);
        }

        return redirect()->to(url('q/'.$token).'#done')->with('rfq_done', $request->boolean('decline') ? 'declined' : 'answered');
    }
}
