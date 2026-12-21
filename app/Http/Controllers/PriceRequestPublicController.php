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
