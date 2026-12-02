<?php

namespace App\EdutrustPay;

/**
 * Loads the EdutrustPay reporting contract (packages/reporting-contract, copied
 * in from the EdutrustPay repository) without a composer change: the server
 * does not run composer on deploy, so the package is mapped here instead.
 */
class ContractAutoload
{
    private static bool $registered = false;

    public static function register(): void
    {
        if (self::$registered) {
            return;
        }
        self::$registered = true;
        $base = base_path('packages/reporting-contract/src/');
        spl_autoload_register(function (string $class) use ($base) {
            $prefix = 'EdutrustPay\\Contract\\';
            if (strncmp($class, $prefix, strlen($prefix)) !== 0) {
                return;
            }
            $file = $base.str_replace('\\', '/', substr($class, strlen($prefix))).'.php';
            if (is_file($file)) {
                require $file;
            }
        });
    }
}
