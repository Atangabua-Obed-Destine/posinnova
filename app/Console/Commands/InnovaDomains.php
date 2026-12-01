<?php

namespace App\Console\Commands;

use App\Utils\BusinessHost;
use Illuminate\Console\Command;

/**
 * The businesses' own domain names, one line each: "domain [www.domain]" (the first name is the one the
 * business opens at). Read by the root script that gets their certificates and nginx sites
 * (posinnova-domain-certs on the server).
 */
class InnovaDomains extends Command
{
    protected $signature = 'innova:domains';

    protected $description = 'List every business own domain name (and its www. form) the server should serve';

    public function handle()
    {
        foreach (BusinessHost::wantedDomains() as $line) {
            $this->line($line);
        }

        return 0;
    }
}
