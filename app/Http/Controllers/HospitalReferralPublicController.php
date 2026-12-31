<?php

namespace App\Http\Controllers;

use App\HospitalReferral;
use App\Http\Controllers\Concerns\RegisterPages;
use App\Utils\HospitalReferrals as Ref;
use Illuminate\Http\Request;

/** The page of the link sent to a hospital that is not on this system (App\Utils\HospitalReferrals). */
class HospitalReferralPublicController extends Controller
{
    use RegisterPages;

    private function referral(Request $request, string $token): HospitalReferral
    {
        $r = Ref::byToken($token);
        $ok = ['en', 'fr'];
        $lang = in_array($request->input('lang'), $ok, true) ? $request->input('lang') : (session('site_lang') ?: $request->getPreferredLanguage($ok));
        session(['site_lang' => $lang]);
        app()->setLocale($lang);
        abort_unless((bool) $r, 404);

        return $r;
    }

    private function opened(HospitalReferral $r): bool
    {
        return session('ref_open_'.$r->id) === $r->code && now()->timestamp - (int) session('ref_open_at_'.$r->id) < 3600;
    }

    public function show(Request $request, $token)
    {
        $r = $this->referral($request, $token);

        return response()->view('referrals.public', ['r' => $r, 'st' => Ref::state($r), 'opened' => $this->opened($r) && ! $r->cancelled_at])->header('Cache-Control', 'no-store')->header('Referrer-Policy', 'no-referrer');
    }

    public function open(Request $request, $token)
    {
        $r = $this->referral($request, $token);

        return $this->answer(function () use ($r, $request) {
            Ref::opens($r, $request->input('code'));
            session(['ref_open_'.$r->id => $r->code, 'ref_open_at_'.$r->id => now()->timestamp]);

            return __('refer.ok_opened');
        });
    }

    public function act(Request $request, $token, $what)
    {
        $r = $this->referral($request, $token);
        abort_if(in_array($what, ['came', 'answer'], true) && ! $this->opened($r), 403);

        return $this->answer(function () use ($r, $request, $what) {
            switch ($what) {
                case 'time':
                    Ref::giveByLink($r, $request->all());

                    return __('refer.ok_time', ['place' => $r->from->name]);
                case 'decline':
                    Ref::decline($r, $request->input('reason'), null);

                    return __('refer.ok_declined', ['place' => $r->from->name]);
                case 'came':
                    $r->update(['came_at' => $r->came_at ?: now(), 'declined_at' => null, 'declined_reason' => null]);

                    return __('refer.ok_came', ['place' => $r->from->name]);
                case 'answer':
                    Ref::answerByLink($r, $request->all());

                    return __('refer.ok_answered', ['place' => $r->from->name]);
            }
        });
    }
}
