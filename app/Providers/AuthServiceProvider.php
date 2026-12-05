<?php

namespace App\Providers;

use Illuminate\Foundation\Support\Providers\AuthServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Gate;

class AuthServiceProvider extends ServiceProvider
{
    /**
     * The policy mappings for the application.
     *
     * @var array
     */
    protected $policies = [
        'App\Model' => 'App\Policies\ModelPolicy',
    ];

    /**
     * Register any authentication / authorization services.
     *
     * @return void
     */
    public function boot()
    {
        $this->registerPolicies();

        Gate::before(function ($user, $ability) {
            if (in_array($ability, ['superadmin',
                'manage_modules', ])) {
                $administrator_list = config('constants.administrator_usernames');

                // PosInnova: the platform rights come from the configured usernames ONLY, never from a role or a
                // direct permission of the same name: a role given "superadmin" made its holders platform
                // superadmins (sign in as anyone). The permission package's own check is switched off
                // (config/permission.php) because it ran before this one; it is registered below instead.
                $username = strtolower(trim((string) $user->username));

                return $username !== '' && in_array($username, array_map('trim', explode(',', strtolower((string) $administrator_list))), true);
            }
            if ($user->hasRole('Admin#'.$user->business_id)) {
                return true;
            }
            // what the permission package registered itself before (PermissionRegistrar::registerPermissions)
            if (method_exists($user, 'checkPermissionTo')) {
                return $user->checkPermissionTo($ability) ?: null;
            }

            return null;
        });
    }
}
