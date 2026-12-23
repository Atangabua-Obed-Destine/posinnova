<?php

namespace App\Http\Controllers;

use App\Business;
use App\SubscriptionPayment;
use App\System;
use App\Utils\FapshiClient;
use App\Utils\SubscriptionPay;
use Illuminate\Http\Request;
use Modules\Superadmin\Entities\Package;

/**
 * PosInnova: a business pays its subscription by Mobile Money (start, the page it comes back to, the receipt), Fapshi's
 * webhook, and the administrator's screen: keys, fee, and every payment. The rules are in App\Utils\SubscriptionPay.
 */
class SubscriptionPayController extends Controller
{
    private function guard()
    {
        if (! auth()->user()->can('superadmin.access_package_subscriptions')) {
            abort(403, 'Unauthorized action.');
        }
    }

    private function mine($ref): SubscriptionPayment
    {
        $this->guard();
        $q = SubscriptionPayment::where('external_id', (string) $ref);
        if (! auth()->user()->can('superadmin')) {
            $q->where('business_id', session('user.business_id'));
        }

        return $q->firstOrFail();
    }

    // ------------------------------------------------------------------ the business

    public function start(Request $request, $package)
    {
        $this->guard();
        $plan = Package::active()->find($package);
        $r = $plan ? SubscriptionPay::start($plan, (int) session('user.business_id'), auth()->user(), $request->input('code')) : ['ok' => false, 'message' => __('superadmin::lang.not_allowed_for_package')];
        if ($r['ok']) {
            return redirect()->away($r['link']);
        }
        if (! empty($r['payment'])) {
            return redirect(SubscriptionPay::pageUrl($r['payment']))->with('status', ['success' => 0, 'msg' => $r['message']]);
        }

        return ($plan ? redirect()->action([\Modules\Superadmin\Http\Controllers\SubscriptionController::class, 'pay'], [$plan->id]) : redirect('subscription'))
            ->with('status', ['success' => 0, 'msg' => $r['message']]);
    }

    /** Where Fapshi sends the payer back, and where he finds the payment again. */
    public function show($ref)
    {
        $p = $this->mine($ref);
        SubscriptionPay::sync($p, 8);

        return view('subscription_pay.show', ['p' => $p->load(['package', 'subscription', 'business'])]);
    }

    /** The page asks every few seconds while the phone is confirming. */
    public function status($ref)
    {
        $p = $this->mine($ref);

        return response()->json(['status' => SubscriptionPay::sync($p, 9), 'open' => $p->isOpen()]);
    }

    public function receipt(Request $request, $ref)
    {
        $p = $this->mine($ref);
        abort_unless($p->status === 'successful', 404);
        $lang = in_array($request->input('lang'), ['en', 'fr'], true) ? $request->input('lang') : (app()->getLocale() === 'fr' ? 'fr' : 'en');
        app()->setLocale($lang);
        $s = [];
        foreach (['invoice_business_name', 'email', 'invoice_business_landmark', 'invoice_business_city', 'invoice_business_state', 'invoice_business_country'] as $k) {
            $s[$k] = SubscriptionPay::ownWord($k);
        }

        return view('subscription_pay.receipt', ['p' => $p->load(['package', 'subscription', 'business', 'user']), 'lang' => $lang, 'seller' => $s]);
    }

    /** Fapshi calls this once per payment; its body is never believed. */
    public function webhook(Request $request)
    {
        return response()->json(['ok' => SubscriptionPay::webhook($request->all(), $request->header('x-wh-secret'))]);
    }

    // ------------------------------------------------------------------ the administrator

    public function settings(Request $request)
    {
        $s = SubscriptionPay::settings();
        $rows = SubscriptionPayment::with(['business:id,name', 'package:id,name', 'subscription:id,start_date,end_date', 'quote.request'])->where('environment', '!=', 'hand')->orderByDesc('id');
        $f = in_array($request->input('show'), ['paid', 'open', 'problem', 'failed'], true) ? $request->input('show') : 'all';
        if ($f !== 'all') {
            $rows->whereIn('status', ['paid' => ['successful'], 'open' => SubscriptionPayment::OPEN, 'problem' => ['problem'], 'failed' => ['failed', 'expired']][$f]);
        }
        $month = SubscriptionPayment::where('status', 'successful')->where('environment', 'live')->where('paid_at', '>=', now()->startOfMonth());
        $plans = SubscriptionPay::publicPlans();

        return view('subscription_pay.settings', [
            's' => $s, 'rows' => $rows->paginate(25)->withQueryString(), 'show' => $f,
            'env' => $s['api_key'] !== '' ? FapshiClient::environment($s['api_key']) : null,
            'francs' => SubscriptionPay::francs(), 'month' => ['n' => (clone $month)->count(), 'sum' => (clone $month)->sum('amount')],
            'problems' => SubscriptionPayment::where('status', 'problem')->whereNull('handled_at')->count(),
            'paid_plans' => $plans->where('price', '>', 0)->count(), 'free_plans' => $plans->filter(fn ($p) => (float) $p->price <= 0)->values(),
        ]);
    }

    /** Saving tests the keys at once: Mobile Money is only offered with keys Fapshi accepts. */
    public function save(Request $request)
    {
        $s = SubscriptionPay::settings();
        $before = [$s['api_user'], $s['api_key']];
        $s['api_user'] = mb_substr(trim((string) $request->input('api_user')), 0, 120);
        foreach (['api_key', 'webhook_secret'] as $k) {   // an empty box keeps what is stored
            $v = mb_substr(trim((string) $request->input($k)), 0, 200);
            if ($request->boolean($k.'_clear')) {
                $s[$k] = '';
            } elseif ($v !== '') {
                $s[$k] = $v;
            }
        }
        $s['fee_percent'] = round(min(20, max(0, (float) str_replace(',', '.', (string) $request->input('fee_percent', 0)))), 2);
        $s['fee_fixed'] = (int) min(5000, max(0, (float) $request->input('fee_fixed', 0)));
        $s['on'] = $request->boolean('on');
        if ([$s['api_user'], $s['api_key']] !== $before) {
            $s['ok_at'] = null;
        }
        SubscriptionPay::save($s);
        $msg = __('subpay.saved');
        $ok = 1;
        if ($s['api_user'] !== '' && $s['api_key'] !== '') {
            $t = $this->probe();
            $msg .= ' '.$t['msg'];
            $ok = $t['ok'] ? 1 : 0;
        } elseif ($s['on']) {
            $ok = 0;
            $msg = __('subpay.need_keys');
        }

        return redirect()->action([self::class, 'settings'])->with('status', ['success' => $ok, 'msg' => $msg]);
    }

    public function test()
    {
        return response()->json($this->probe());
    }

    /** @return array{ok:bool, msg:string} */
    private function probe(): array
    {
        $c = SubscriptionPay::client();
        if (! $c) {
            return ['ok' => false, 'msg' => __('subpay.need_keys')];
        }
        try {
            $r = $c->balance();
        } catch (\Throwable $e) {
            return ['ok' => false, 'msg' => __('subpay.test_down')];   // the network: what was accepted before stays accepted
        }
        $s = SubscriptionPay::settings();
        $s['ok_at'] = $r->successful() ? now()->toDateTimeString() : null;
        SubscriptionPay::save($s);
        if ($r->successful()) {
            return ['ok' => true, 'msg' => __($c->env() === 'live' ? 'subpay.test_ok_live' : 'subpay.test_ok_sandbox')];
        }

        return ['ok' => false, 'msg' => __($r->status() === 403 ? 'subpay.test_ip' : 'subpay.test_refused')];
    }

    public function check($id)
    {
        $p = SubscriptionPayment::findOrFail($id);
        $st = SubscriptionPay::sync($p);

        return back()->with('status', ['success' => in_array($st, ['failed', 'problem'], true) ? 0 : 1, 'msg' => __('subpay.st_'.$st)]);
    }

    /** Money that could not be used: the administrator says how it was settled (given back, plan given by hand). */
    public function handled(Request $request, $id)
    {
        $p = SubscriptionPayment::where('status', 'problem')->findOrFail($id);
        $note = mb_substr(trim((string) $request->input('note')), 0, 240);
        if ($note === '') {
            return back()->with('status', ['success' => 0, 'msg' => __('subpay.handled_need')]);
        }
        $p->update(['handled_at' => now(), 'handled_by' => auth()->id(), 'handled_note' => $note]);

        return back()->with('status', ['success' => 1, 'msg' => __('subpay.handled_ok')]);
    }
}
