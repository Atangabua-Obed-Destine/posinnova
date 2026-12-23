<?php

namespace App\Http\Controllers;

use App\Business;
use App\PlanQuote;
use App\SubscriptionPayment;
use App\System;
use App\Utils\BusinessTypes;
use App\Utils\PlanLevel;
use App\Utils\PlanQuoteException;
use App\Utils\PlanQuotes;
use App\Utils\SubscriptionPay;
use Illuminate\Http\Request;

/**
 * PosInnova, open to everyone: the landing page, asking a quotation for Business Plus, and the quotation itself, which
 * its client opens by its link (or as a PDF), accepts or refuses, and pays. The rules are in App\Utils\PlanQuotes.
 */
class PlanController extends Controller
{
    const LANDING = 'pi_landing';   // system property: the landing page is the site's front page

    public static function landingOn(): bool
    {
        return PlanLevel::installed() && (int) System::getProperty(self::LANDING) === 1;
    }

    /** What the public pages say about prices: from the plans on sale, never typed twice. */
    public static function liteOffer(): ?array
    {
        $plans = PlanLevel::litePlans();
        if ($plans->isEmpty()) {
            return null;
        }
        $month = $plans->first(fn ($p) => $p->interval === 'months' && (int) $p->interval_count === 1);
        $year = $plans->first(fn ($p) => $p->interval === 'years' && (int) $p->interval_count === 1);
        $any = $month ?: $year ?: $plans->first();

        return ['month' => $month, 'year' => $year, 'any' => $any, 'trial' => (int) $any->trial_days, 'branches' => (int) $any->location_count, 'users' => (int) $any->user_count,
            'products' => (int) $any->product_count, 'invoices' => (int) $any->invoice_count,
            'saving' => $month && $year ? max(0, (float) $month->price * 12 - (float) $year->price) : 0];
    }

    /** English or French: chosen on the page, else the one of last time, the user's, or the telephone's. */
    private function language(Request $request, ?string $own = null): string
    {
        $ok = ['fr', 'en'];
        if (in_array($request->input('lang'), $ok, true)) {
            $lang = $request->input('lang');
            session(['site_lang' => $lang]);
        } else {
            $lang = $own ?: session('site_lang') ?: (in_array(session('user.language'), $ok, true) ? session('user.language') : $request->getPreferredLanguage($ok));
        }
        app()->setLocale($lang);

        return $lang;
    }

    public function landing(Request $request)
    {
        $this->language($request);

        return view('site.home', ['lite' => self::liteOffer(), 'landing' => true]);
    }

    /** The administrator looks at the page before it becomes the front page. */
    public function preview(Request $request)
    {
        return $this->landing($request);
    }

    // ------------------------------------------------------------------ asking

    public function ask(Request $request)
    {
        $this->language($request);
        $own = $this->ownBusiness();
        $type = in_array($request->input('type'), BusinessTypes::TYPES, true) ? $request->input('type') : null;

        return view('site.ask', ['own' => $own, 'type' => $type ?: ($own ? $own['type'] : null), 'sent' => session('plan_asked')]);
    }

    /** Signed in: the business asks for itself. @return ?array{id:int, name:string, type:string, person:string, phone:string, email:string, city:string, branches:int, users:int} */
    private function ownBusiness(): ?array
    {
        $u = auth()->user();
        if (! $u || ! $u->business_id || ! ($b = Business::find($u->business_id))) {
            return null;
        }
        $l = $b->locations()->first();

        return ['id' => $b->id, 'name' => $b->name, 'type' => BusinessTypes::clean($b->business_type), 'person' => trim($u->first_name.' '.$u->last_name), 'phone' => (string) optional($l)->mobile,
            'email' => (string) $u->email, 'city' => (string) optional($l)->city, 'branches' => $b->locations()->count(), 'users' => (new \App\Utils\ModuleUtil())->countUsers($b->id)];
    }

    public function store(Request $request)
    {
        $this->language($request);
        if (trim((string) $request->input('website')) !== '') {
            return redirect()->action([self::class, 'ask'])->with('plan_asked', ['name' => '']);   // a robot filled the hidden box
        }
        $d = $request->validate([
            'name' => 'required|string|max:150', 'person' => 'required|string|max:100', 'phone' => ['required', 'string', 'max:30', 'regex:/^[\d\s+().\/-]{8,30}$/'],
            'email' => 'nullable|email|max:150', 'city' => 'required|string|max:100', 'business_type' => 'required|string|max:20', 'branches' => 'nullable|integer|min:1|max:999',
            'users' => 'nullable|integer|min:1|max:9999', 'needs' => 'nullable|array|max:20', 'needs.*' => 'string|max:20', 'message' => 'nullable|string|max:2000',
        ], ['*.required' => __('plans.f_required'), 'phone.regex' => __('plans.f_phone_bad'), 'email.email' => __('plans.f_email_bad')]);
        if (strlen(PlanLevel::phoneKey($d['phone'])) < 8) {
            return back()->withInput()->withErrors(['phone' => __('plans.f_phone_bad')]);
        }
        $own = $this->ownBusiness();
        PlanQuotes::ask($d, app()->getLocale(), $own ? 'app' : 'page', $own ? $own['id'] : null);

        return redirect()->action([self::class, 'ask'])->with('plan_asked', ['name' => $d['name'], 'phone' => $d['phone'], 'own' => (bool) $own]);
    }

    // ------------------------------------------------------------------ the quotation of one client

    private function find(string $token): PlanQuote
    {
        $q = PlanQuote::with(['request', 'payments'])->where('token', $token)->firstOrFail();
        // a draft is nobody's business yet
        abort_if($q->status === 'draft' && ! (auth()->check() && auth()->user()->can('superadmin')), 404);

        return $q;
    }

    public function quote(Request $request, $token)
    {
        $q = $this->find($token);
        $this->language($request, $q->lang);
        $back = $request->input('paid') ? $q->payments->firstWhere('external_id', (string) $request->input('paid')) : null;
        if ($back) {
            SubscriptionPay::sync($back, 8);
            $q->load('payments');
            $back->refresh();
        }
        if (! $q->opened_at && $q->status !== 'draft' && ! (auth()->check() && auth()->user()->can('superadmin'))) {
            $q->update(['opened_at' => now()]);
        }

        return view('site.quote', ['q' => $q, 'r' => $q->request, 'sums' => PlanQuotes::sums($q->lines, $q->discount), 'closed' => PlanQuotes::closed($q), 'back' => $back,
            'can_pay' => SubscriptionPay::ready(auth()->user()), 'seller' => self::seller()]);
    }

    /** The page asks while the telephone is confirming. */
    public function payStatus($token, $ref)
    {
        $p = SubscriptionPayment::where('quote_id', $this->find($token)->id)->where('external_id', (string) $ref)->firstOrFail();

        return response()->json(['status' => SubscriptionPay::sync($p, 9), 'open' => $p->isOpen()]);
    }

    public function answer(Request $request, $token)
    {
        $q = $this->find($token);
        $this->language($request, $q->lang);
        $yes = $request->input('answer') === 'yes';
        $name = trim((string) $request->input('name'));
        if (mb_strlen($name) < 3) {
            return redirect($this->here($q, $request).'#answer')->withInput()->with('plan_error', __('plans.a_name_need'));
        }
        try {
            PlanQuotes::answer($q, $yes, $name, $request->input('note'));
        } catch (PlanQuoteException $e) {
            return redirect($this->here($q, $request))->with('plan_error', $e->getMessage());
        }

        return redirect($this->here($q, $request))->with('plan_ok', __($yes ? 'plans.a_thanks_yes' : 'plans.a_thanks_no'));
    }

    public function pay(Request $request, $token)
    {
        $q = $this->find($token);
        $this->language($request, $q->lang);
        $amount = PlanQuotes::num($request->input('amount'));
        if ($amount <= 0) {
            $amount = $q->toPay();
        }
        $r = SubscriptionPay::startQuote($q, $amount, $q->answered_by ?: $q->request->person, auth()->user());

        return $r['ok'] ? redirect()->away($r['link']) : redirect($this->here($q, $request).'#pay')->with('plan_error', $r['message']);
    }

    public function pdf(Request $request, $token)
    {
        $q = $this->find($token);
        $lang = in_array($request->input('lang'), ['en', 'fr'], true) ? $request->input('lang') : $q->lang;
        app()->setLocale($lang);
        $html = view('site.quote_pdf', ['q' => $q, 'r' => $q->request, 'sums' => PlanQuotes::sums($q->lines, $q->discount), 'seller' => self::seller()])->render();
        $mpdf = $this->getMpdf();
        $mpdf->SetTitle($q->number);
        $mpdf->WriteHTML($html);

        return response($mpdf->Output('', 'S'), 200, ['Content-Type' => 'application/pdf', 'Content-Disposition' => 'inline; filename="'.$q->number.'.pdf"']);
    }

    private function here(PlanQuote $q, Request $request): string
    {
        return $q->url().(in_array($request->input('lang'), ['en', 'fr'], true) ? '?lang='.$request->input('lang') : '');
    }

    /** Who sells: the name and address of the superadmin settings, and the I-NNOVA support number and address. */
    public static function seller(): array
    {
        $s = [];
        foreach (['invoice_business_name', 'email', 'invoice_business_landmark', 'invoice_business_city', 'invoice_business_state', 'invoice_business_country'] as $k) {
            $s[$k] = SubscriptionPay::ownWord($k);
        }

        return ['name' => $s['invoice_business_name'] !== '' ? $s['invoice_business_name'] : 'I-NNOVA CMR',
            'address' => implode(', ', array_filter([$s['invoice_business_landmark'], $s['invoice_business_city'], $s['invoice_business_country']])),
            'email' => config('constants.innova_email'), 'phone' => config('constants.innova_phone'), 'whatsapp' => preg_replace('/\D/', '', (string) config('constants.innova_phone'))];
    }
}
