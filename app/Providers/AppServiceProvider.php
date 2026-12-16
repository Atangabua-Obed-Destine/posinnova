<?php

namespace App\Providers;

use App\System;
use App\Utils\ModuleUtil;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Support\Facades\Storage;
use League\Flysystem\Filesystem;
use Spatie\Dropbox\Client as DropboxClient;
use Spatie\FlysystemDropbox\DropboxAdapter;

use Laravel\Passport\Console\ClientCommand;
use Laravel\Passport\Console\InstallCommand;
use Laravel\Passport\Console\KeysCommand;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Bootstrap any application services.
     *
     * @return void
     */
    public function boot()
    {
        ini_set('memory_limit', '-1');
        set_time_limit(0);

        // PosInnova: product and price changes go to the activity log, whatever screen makes them.
        foreach ([\App\Product::class, \App\Variation::class, \App\VariationGroupPrice::class, \App\VariationUnitPrice::class] as $audited) {
            $audited::observe(\App\Observers\ProductChangeObserver::class);
        }

        // PosInnova: the activity log says what exactly changed and where it was done from (App\Utils\AuditTrail)
        foreach (array_merge([\App\Contact::class, \App\User::class], \App\Observers\AuditFieldsObserver::SETUP) as $audited) {
            $audited::observe(\App\Observers\AuditFieldsObserver::class);
        }
        \Spatie\Activitylog\Models\Activity::creating(function ($a) {
            try {
                $a->properties = collect($a->properties)->put('ctx', \App\Utils\AuditTrail::context());
            } catch (\Throwable $e) {
                // the line matters more than where it came from
            }
        });
        \App\Utils\AuditSweep::listen();   // whatever no screen logs
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, fn ($e) => \App\Utils\AuditTrail::failedLogin($e));
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\PasswordReset::class,
            fn ($e) => $e->user instanceof \App\User ? \App\Utils\AuditLog::write($e->user, 'password_changed', '', ['how' => 'link'], $e->user->business_id) : null);

        // PosInnova accounting: sales, purchases, expenses and payments post to the ledger
        // of a business that has Accounting switched on (App\Ledger\LedgerObserver).
        \App\Transaction::observe(\App\Ledger\LedgerObserver::class);
        \App\TransactionPayment::observe(\App\Ledger\LedgerObserver::class);
        \App\AccountTransaction::observe(\App\Ledger\LedgerObserver::class);

        // PosInnova live sales lists: the moment a sale becomes final (new, or a draft finalized later)
        \App\Transaction::saving(function ($t) {
            static $has_column = null;
            if ($t->type !== 'sell' || $t->status !== 'final' || ! empty($t->finalized_at) || ($t->exists && ! $t->isDirty('status'))) {
                return;
            }
            if ($has_column === null) { // once per request, and only when a sale becomes final
                $has_column = \Illuminate\Support\Facades\Schema::hasColumn('transactions', 'finalized_at');
            }
            if ($has_column) {
                $t->finalized_at = now();
            }
        });

        if (config('app.debug')) {
            error_reporting(E_ALL & ~E_USER_DEPRECATED);
        } else {
            error_reporting(0);
        }

        //force https
        $url = parse_url(config('app.url'));

        if ($url['scheme'] == 'https') {
            \URL::forceScheme('https');
        }

        // When behind a proxy / Cloudflare Tunnel, generate URLs using the
        // request's actual host & scheme so assets work on both LAN
        // (http://localhost/...) and the public tunnel (https://*.trycloudflare.com/...).
        if ($this->app->runningInConsole() === false) {
            $request = request();
            $host = $request->getHttpHost();
            if (! empty($host)) {
                // AppServiceProvider boots before TrustProxies, so $request->isSecure()
                // can't be trusted yet. Look at the forwarded-proto header directly,
                // and treat anything that isn't a local hostname as HTTPS by default.
                $fwdProto = $request->headers->get('X-Forwarded-Proto');
                $cfVisitor = $request->headers->get('Cf-Visitor');
                $isLocal = in_array($host, ['localhost', '127.0.0.1'], true)
                    || preg_match('/^(localhost|127\.0\.0\.1|192\.168\.|10\.|172\.(1[6-9]|2\d|3[0-1])\.)/', $host);
                // *.localhost (a business's sub-address on a developer's PC) is local too
                $isLocal = $isLocal || str_ends_with(strtolower(explode(':', $host)[0]), '.localhost');

                if ($fwdProto === 'https' || ($cfVisitor && str_contains($cfVisitor, '"https"')) || ! $isLocal) {
                    $scheme = 'https';
                } else {
                    $scheme = $request->getScheme();
                }
                $base = rtrim($request->getBaseUrl(), '/');
                \URL::forceRootUrl($scheme.'://'.$host.$base);
                if ($scheme === 'https') {
                    \URL::forceScheme('https');
                }
            }
        }

        if (request()->has('lang')) {
            \App::setLocale(request()->get('lang'));
        }

        //In Laravel 5.6, Blade will double encode special characters by default. If you would like to maintain the previous behavior of preventing double encoding, you may add Blade::withoutDoubleEncoding() to your AppServiceProvider boot method.
        Blade::withoutDoubleEncoding();

        //Laravel 5.6 uses Bootstrap 4 by default. Shift did not update your front-end resources or dependencies as this could impact your UI. If you are using Bootstrap and wish to continue using Bootstrap 3, you should add Paginator::useBootstrapThree() to your AppServiceProvider boot method.
        Paginator::useBootstrapThree();

        \Illuminate\Pagination\Paginator::useBootstrap();

        // Dropbox service provider
        Storage::extend('dropbox', function ($app, $config) {
            $adapter = new DropboxAdapter(new DropboxClient(
                $config['authorization_token']
            ));
 
            return new FilesystemAdapter(
                new Filesystem($adapter, $config),
                $adapter,
                $config
            );
        });


        $asset_v = config('constants.asset_version', 1);
        View::share('asset_v', $asset_v);
        // PosInnova: vendor.js (8.6 MB) / vendor.css change rarely: their own version, so a deploy that only
        // touches the app's scripts does not make every browser download them again.
        View::share('vendor_v', config('constants.vendor_asset_version', $asset_v));

        // Share the list of modules enabled in sidebar
        View::composer(
            ['*'],
            function ($view) {
                $enabled_modules = ! empty(session('business.enabled_modules')) ? session('business.enabled_modules') : [];

                $__is_pusher_enabled = isPusherEnabled();

                if (! Auth::check()) {
                    $__is_pusher_enabled = false;
                }

                $view->with('enabled_modules', $enabled_modules);
                $view->with('__is_pusher_enabled', $__is_pusher_enabled);
            }
        );

        View::composer(
            ['layouts.*'],
            function ($view) {
                if (isAppInstalled()) {
                    $keys = ['additional_js', 'additional_css'];
                    $__system_settings = System::getProperties($keys, true);

                    //Get js,css from modules
                    $moduleUtil = new ModuleUtil;
                    $module_additional_script = $moduleUtil->getModuleData('get_additional_script');
                    $additional_views = [];
                    $additional_html = '';
                    foreach ($module_additional_script as $key => $value) {
                        if (! empty($value['additional_js'])) {
                            if (isset($__system_settings['additional_js'])) {
                                $__system_settings['additional_js'] .= $value['additional_js'];
                            } else {
                                $__system_settings['additional_js'] = $value['additional_js'];
                            }
                        }
                        if (! empty($value['additional_css'])) {
                            if (isset($__system_settings['additional_css'])) {
                                $__system_settings['additional_css'] .= $value['additional_css'];
                            } else {
                                $__system_settings['additional_css'] = $value['additional_css'];
                            }
                        }
                        if (! empty($value['additional_html'])) {
                            $additional_html .= $value['additional_html'];
                        }
                        if (! empty($value['additional_views'])) {
                            $additional_views = array_merge($additional_views, $value['additional_views']);
                        }
                    }

                    $view->with('__additional_views', $additional_views);
                    $view->with('__additional_html', $additional_html);
                    $view->with('__system_settings', $__system_settings);
                }
            }
        );

        //This will fix "Specified key was too long; max key length is 767 bytes issue during migration"
        Schema::defaultStringLength(191);

        //Blade directive to format number into required format.
        Blade::directive('num_format', function ($expression) {
            return "number_format($expression, session('business.currency_precision', 2), session('currency')['decimal_separator'], session('currency')['thousand_separator'])";
        });

        //Blade directive to format quantity values into required format.
        Blade::directive('format_quantity', function ($expression) {
            return "number_format($expression, session('business.quantity_precision', 2), session('currency')['decimal_separator'], session('currency')['thousand_separator'])";
        });

        //Blade directive to return appropiate class according to transaction status
        Blade::directive('transaction_status', function ($status) {
            return "<?php if($status == 'ordered'){
                echo 'bg-aqua';
            }elseif($status == 'pending'){
                echo 'bg-red';
            }elseif ($status == 'received') {
                echo 'bg-light-green';
            }?>";
        });

        //Blade directive to return appropiate class according to transaction status
        Blade::directive('payment_status', function ($status) {
            return "<?php if($status == 'partial'){
                echo 'bg-aqua';
            }elseif($status == 'due'){
                echo 'bg-yellow';
            }elseif ($status == 'paid') {
                echo 'bg-light-green';
            }elseif ($status == 'overdue') {
                echo 'bg-red';
            }elseif ($status == 'partial-overdue') {
                echo 'bg-red';
            }?>";
        });

        //Blade directive to display help text.
        Blade::directive('show_tooltip', function ($message) {
            return "<?php
                if(session('business.enable_tooltip')){
                    echo '<i class=\"fa fa-info-circle text-info hover-q no-print \" aria-hidden=\"true\" 
                    data-container=\"body\" data-toggle=\"popover\" data-placement=\"auto bottom\" 
                    data-content=\"' . $message . '\" data-html=\"true\" data-trigger=\"hover\"></i>';
                }
                ?>";
        });

        //Blade directive to convert.
        Blade::directive('format_date', function ($date) {
            if (! empty($date)) {
                return "\Carbon::createFromTimestamp(strtotime($date))->format(session('business.date_format'))";
            } else {
                return null;
            }
        });

        //Blade directive to convert.
        Blade::directive('format_time', function ($date) {
            if (! empty($date)) {
                $time_format = 'h:i A';
                if (session('business.time_format') == 24) {
                    $time_format = 'H:i';
                }

                return "\Carbon::createFromTimestamp(strtotime($date))->format('$time_format')";
            } else {
                return null;
            }
        });

        Blade::directive('format_datetime', function ($date) {
            if (! empty($date)) {
                $time_format = 'h:i A';
                if (session('business.time_format') == 24) {
                    $time_format = 'H:i';
                }

                return "\Carbon::createFromTimestamp(strtotime($date))->format(session('business.date_format') . ' ' . '$time_format')";
            } else {
                return null;
            }
        });

        //Blade directive to format currency.
        Blade::directive('format_currency', function ($number) {
            return '<?php 
            $formated_number = "";
            if (session("business.currency_symbol_placement") == "before") {
                $formated_number .= session("currency")["symbol"] . " ";
            } 
            $formated_number .= number_format((float) '.$number.', session("business.currency_precision", 2) , session("currency")["decimal_separator"], session("currency")["thousand_separator"]);

            if (session("business.currency_symbol_placement") == "after") {
                $formated_number .= " " . session("currency")["symbol"];
            }
            echo $formated_number; ?>';
        });

        $this->registerCommands();
    }

    /**
     * Register any application services.
     *
     * @return void
     */
    public function register()
    {
        // The EdutrustPay reporting contract (diocesan console), see app/EdutrustPay.
        \App\EdutrustPay\ContractAutoload::register();
    }

    /**
     * Register commands.
     *
     * @return void
     */
    protected function registerCommands()
    {
        $this->commands([
            InstallCommand::class,
            ClientCommand::class,
            KeysCommand::class,
        ]);
    }
}
