<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Utils\BusinessUtil;
use App\Utils\BusinessHost;
use App\Utils\LoginBusiness;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use App\Rules\ReCaptcha;


class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * All Utils instance.
     */
    protected $businessUtil;

    protected $moduleUtil;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(BusinessUtil $businessUtil, ModuleUtil $moduleUtil)
    {
        $this->middleware('guest')->except('logout');
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;
    }

    public function showLoginForm()
    {
        // the business this computer remembers (its own page was opened here): its look, only its staff
        $biz = LoginBusiness::resolve(request());
        // on the main address, a business with its own sub-address ready signs in there (its own app, its own address)
        if ($biz && ! BusinessHost::business(request()) && ($own = BusinessHost::url($biz['slug'], 'login'))) {
            return redirect()->away($own);
        }

        return $biz ? view('auth.login_business', ['biz' => $biz]) : view('auth.login');
    }

    /** A business's own sign-in page, /b/{slug}; an unknown or switched-off one falls back to the plain page. */
    public function showBusinessLogin($slug)
    {
        $biz = LoginBusiness::bySlug($slug);
        $host = BusinessHost::business(request());
        if (! $biz || ($host && $host['slug'] !== $biz['slug'])) {
            return redirect('/login');   // unknown, or another business's page on a business's own sub-address
        }
        if (! $host && ($own = BusinessHost::url($biz['slug'], 'login'))) {
            return redirect()->away($own);   // it has its own sub-address
        }
        LoginBusiness::remember($biz['slug']);

        return view('auth.login_business', ['biz' => $biz]);
    }

    /**
     * Change authentication from email to username
     *
     * @return void
     */
    public function username()
    {
        return 'username';
    }

    /** On a business's own page (the form's hidden "b") only that business's staff sign in. */
    protected function credentials(Request $request)
    {
        $credentials = $request->only($this->username(), 'password');
        if ($host = BusinessHost::business($request)) {
            $credentials['business_id'] = $host['id'];   // a business's own sub-address: only its staff
        } elseif ($request->filled('b') && ($biz = LoginBusiness::bySlug($request->input('b')))) {
            $credentials['business_id'] = $biz['id'];
        }

        return $credentials;
    }

    public function logout()
    {
        $this->businessUtil->activityLog(auth()->user(), 'logout');
        $slug = optional(optional(auth()->user())->business)->slug;

        request()->session()->flush();
        \Auth::logout();

        // back to the business's own sign-in page (on its own sub-address, that is simply /login)
        if (BusinessHost::business(request())) {
            return redirect('/login');
        }

        return $slug && LoginBusiness::bySlug($slug) ? redirect()->route('business.login', $slug) : redirect('/login');
    }

    /**
     * The user has been authenticated.
     * Check if the business is active or not.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  mixed  $user
     * @return mixed
     */
    protected function authenticated(Request $request, $user)
    {
        // PosInnova: a sign-in is a sign-in only when the person gets in
        $why = ! $user->business->is_active ? 'business' : ($user->status != 'active' || ! $user->allow_login ? 'user' : null);
        if ($why) {
            \App\Utils\AuditTrail::signInRefused($user, $why);
        } else {
            \App\Utils\AuditTrail::signedIn($user, 'form');
            session(['audit_day' => date('Y-m-d')]);
        }

        if (! $user->business->is_active) {
            \Auth::logout();

            return redirect('/login')
              ->with(
                  'status',
                  ['success' => 0, 'msg' => __('lang_v1.business_inactive')]
              );
        } elseif ($user->status != 'active') {
            \Auth::logout();

            return redirect('/login')
              ->with(
                  'status',
                  ['success' => 0, 'msg' => __('lang_v1.user_inactive')]
              );
        } elseif (! $user->allow_login) {
            \Auth::logout();

            return redirect('/login')
                ->with(
                    'status',
                    ['success' => 0, 'msg' => __('lang_v1.login_not_allowed')]
                );
        } elseif (($user->user_type == 'user_customer') && ! $this->moduleUtil->hasThePermissionInSubscription($user->business_id, 'crm_module')) {
            \Auth::logout();

            return redirect('/login')
                ->with(
                    'status',
                    ['success' => 0, 'msg' => __('lang_v1.business_dont_have_crm_subscription')]
                );
        }
    }

    protected function redirectTo()
    {
        $user = \Auth::user();
        // PosInnova: the staff of a Business Lite, on a phone (session('business') is not there yet at sign-in: /home sends them on)
        if (\App\Utils\PhoneShop::staySignedIn($user->business_id) && request()->cookie('pi_view') !== 'full') {
            return '/home';
        }
        if (! $user->can('dashboard.data') && $user->can('sell.create')) {
            return '/pos/create';
        }

        if ($user->user_type == 'user_customer') {
            return 'contact/contact-dashboard';
        }

        return '/home';
    }

    public function validateLogin(Request $request)
    {
        // a shop that signed up with its telephone number as the user name may type it with spaces or +237 (App\Utils\SignUp);
        // done first, so that wrong tries are counted for the same name however it is typed
        if (is_string($request->input($this->username()))) {
            $request->merge([$this->username() => \App\Utils\SignUp::signInName($request->input($this->username()))]);
        }
        if(config('constants.enable_recaptcha')){
            $this->validate($request, [
                $this->username() => 'required|string',
                'password' => 'required|string',
                'g-recaptcha-response' => ['required', new ReCaptcha]
            ]);
        }else{
            $this->validate($request, [
                $this->username() => 'required|string',
                'password' => 'required|string',
            ]);
        }
       
    }

}
