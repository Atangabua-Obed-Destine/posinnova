<?php

namespace App\Utils;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Fapshi's collection API (https://docs.fapshi.com), HTTP only: no decision about money here.
 * A sandbox key starts with FAK_TEST_: the key itself says which host to call.
 */
class FapshiClient
{
    const MINIMUM = 100;           // Fapshi refuses less

    const LINK_HOURS = 24;         // an unpaid link dies after a day

    private string $user;

    private string $key;

    private string $env;

    public function __construct(string $user, string $key, ?string $env = null)
    {
        $this->user = $user;
        $this->key = $key;
        $this->env = $env ?: self::environment($key);
    }

    public static function environment(string $key): string
    {
        return str_starts_with($key, 'FAK_TEST_') ? 'sandbox' : 'live';
    }

    public function env(): string
    {
        return $this->env;
    }

    private function http()
    {
        return Http::timeout(20)->acceptJson()->asJson()->withHeaders(['apiuser' => $this->user, 'apikey' => $this->key]);
    }

    private function url(string $path): string
    {
        return rtrim((string) config($this->env === 'live' ? 'constants.fapshi_live_url' : 'constants.fapshi_sandbox_url'), '/').$path;
    }

    /** -> {message, link, transId} */
    public function initiate(array $payload): Response
    {
        return $this->http()->post($this->url('/initiate-pay'), $payload);
    }

    /** The link stops taking money. 400 when it was already expired or paid. */
    public function expire(string $trans): Response
    {
        return $this->http()->post($this->url('/expire-pay'), ['transId' => $trans]);
    }

    /** -> status CREATED | PENDING | SUCCESSFUL | FAILED | EXPIRED, amount, externalId, medium. 6 calls a minute per payment. */
    public function status(string $trans): Response
    {
        return $this->http()->get($this->url('/payment-status/'.urlencode($trans)));
    }

    /** Changes nothing: proves the keys. 403 = this server's address is not allowed on the account. */
    public function balance(): Response
    {
        return $this->http()->get($this->url('/balance'));
    }
}
