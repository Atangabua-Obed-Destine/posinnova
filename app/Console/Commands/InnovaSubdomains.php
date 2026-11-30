<?php

namespace App\Console\Commands;

use App\Utils\BusinessHost;
use Illuminate\Console\Command;

/**
 * The sub-addresses ({web name}.{BUSINESS_SUBDOMAINS}) the server's certificate should cover, one per
 * line. Read by the root script that extends the certificate (posinnova-subdomain-certs on the server).
 */
class InnovaSubdomains extends Command
{
    protected $signature = 'innova:subdomains';

    protected $description = 'List every business sub-address the certificate should cover';

    public function handle()
    {
        foreach (BusinessHost::wanted() as $name) {
            $this->line($name);
        }

        return 0;
    }
}
